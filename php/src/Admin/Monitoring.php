<?php
declare(strict_types=1);

namespace ReGen\Admin;

use PDO;
use ReGen\{EmailVerificationService, ManagedRealtime, MaintenanceService, SchemaReadiness, Storage};

/**
 * Admin v3 phase A10: one list of health checks, each ok / warning / failed / unknown, with the page that fixes it.
 * Paths are shown with numbers replaced by {id}; no account, message or document data appears here.
 */
final class Monitoring
{
    public function __construct(private readonly PDO $db) {}

    public function checks(): array
    {
        $checks = [];
        $add = static function (string $area, string $key, string $status, array $values = [], ?string $view = null) use (&$checks): void {
            $checks[] = ['area' => $area, 'key' => $key, 'status' => $status, 'values' => $values, 'view' => $view];
        };

        // Database and schema
        $start = microtime(true);
        $this->db->query('SELECT 1');
        $latency = round((microtime(true) - $start) * 1000, 1);
        $add('platform', 'database', $latency > 250 ? 'warning' : 'ok', ['ms' => $latency, 'size' => (int) $this->db->query('SELECT COALESCE(SUM(data_length+index_length),0) FROM information_schema.tables WHERE table_schema=DATABASE()')->fetchColumn()]);
        $missing = (new SchemaReadiness($this->db))->coreMissing();
        $add('platform', 'schema', $missing === [] ? 'ok' : 'failed', ['missing' => array_slice($missing, 0, 12), 'count' => count($missing)]);
        $storage = Storage::directory('cache');
        $free = @disk_free_space($storage); $total = @disk_total_space($storage);
        $share = $free !== false && $total ? $free / $total : null;
        $add('platform', 'storage', !is_writable($storage) ? 'failed' : ($share === null ? 'unknown' : ($share < 0.02 ? 'failed' : ($share < 0.1 ? 'warning' : 'ok'))), ['free' => $free === false ? null : (int) $free, 'share' => $share === null ? null : round($share * 100)]);
        $add('platform', 'runtime', version_compare(PHP_VERSION, '8.2', '<') ? 'warning' : 'ok', ['php' => PHP_VERSION, 'memory' => ini_get('memory_limit'), 'load' => function_exists('sys_getloadavg') ? (sys_getloadavg() ?: null) : null]);

        // Background work
        $worker = $this->db->query("SELECT updated_at FROM operations_settings WHERE setting_key='mail_worker'")->fetchColumn() ?: null;
        $age = $worker ? (int) round((time() - strtotime($worker . ' UTC')) / 60) : null;
        $add('jobs', 'worker', $age === null ? 'failed' : ($age > 120 ? 'failed' : ($age > 15 ? 'warning' : 'ok')), ['minutes' => $age, 'at' => $worker], 'deliverylog');
        $overdue = (int) $this->db->query("SELECT COUNT(*) FROM price_schedules WHERE state='scheduled' AND run_at < UTC_TIMESTAMP() - INTERVAL 15 MINUTE")->fetchColumn();
        $failedSchedules = (int) $this->db->query("SELECT COUNT(*) FROM price_schedules WHERE state='failed' AND applied_at > UTC_TIMESTAMP() - INTERVAL 7 DAY")->fetchColumn();
        $add('jobs', 'schedules', $failedSchedules ? 'warning' : ($overdue ? 'warning' : 'ok'), ['overdue' => $overdue, 'failed' => $failedSchedules], 'schedules');
        $waiting = (int) $this->db->query("SELECT COUNT(*) FROM notification_campaigns WHERE status='queued' AND (scheduled_at IS NULL OR scheduled_at < UTC_TIMESTAMP() - INTERVAL 15 MINUTE) AND created_at < UTC_TIMESTAMP() - INTERVAL 15 MINUTE")->fetchColumn();
        $add('jobs', 'broadcasts', $waiting ? 'warning' : 'ok', ['waiting' => $waiting], 'broadcasts');

        // Email
        $mail = EmailVerificationService::fromConfig();
        $outbox = array_map('intval', $this->db->query('SELECT status, COUNT(*) FROM email_outbox GROUP BY status')->fetchAll(PDO::FETCH_KEY_PAIR));
        $pending = ($outbox['pending'] ?? 0) + ($outbox['sending'] ?? 0);
        $add('email', 'mailConfig', $mail->configured() ? 'ok' : ($pending ? 'failed' : 'warning'), ['pending' => $pending], 'email');
        $failedMail = ($outbox['failed'] ?? 0) + ($outbox['uncertain'] ?? 0);
        $lastDay = array_map('intval', $this->db->query("SELECT status, COUNT(*) FROM email_delivery_logs WHERE created_at > UTC_TIMESTAMP() - INTERVAL 1 DAY GROUP BY status")->fetchAll(PDO::FETCH_KEY_PAIR));
        $add('email', 'mailDelivery', $failedMail > 0 || ($lastDay['failed'] ?? 0) > ($lastDay['accepted'] ?? 0) && ($lastDay['failed'] ?? 0) > 0 ? 'warning' : 'ok', ['attention' => $failedMail, 'accepted' => $lastDay['accepted'] ?? 0, 'failed' => $lastDay['failed'] ?? 0], 'deliverylog');

        // Payments and live updates
        $payments = (new SchemaReadiness($this->db))->payments();
        $stuck = (int) $this->db->query("SELECT COUNT(*) FROM payment_orders WHERE state='creating' AND created_at < UTC_TIMESTAMP() - INTERVAL 1 HOUR")->fetchColumn();
        $configured = $payments['configured'];
        $add('payments', 'payments', !$payments['schemaReady'] ? 'failed' : ($stuck ? 'warning' : ($configured === false ? 'warning' : ($configured === null ? 'unknown' : 'ok'))), ['mode' => $payments['mode'], 'stuck' => $stuck, 'configured' => $configured], 'sales');
        $confirmed = $this->db->query("SELECT MAX(created_at) FROM audit_logs WHERE event_type='store.hitpay_payment_confirmed'")->fetchColumn() ?: null;
        $add('payments', 'lastPayment', 'ok', ['at' => $confirmed], 'sales');
        $realtime = (new ManagedRealtime($this->db))->status();
        $add('platform', 'realtime', $realtime['state'] === 'retrying' ? 'warning' : 'ok', ['state' => $realtime['state'], 'lastSuccessAt' => $realtime['lastSuccessAt']]);

        // Requests: errors and slow responses in the last 24 hours
        $errors = $this->db->query("SELECT target_id, COUNT(*) AS c FROM audit_logs WHERE event_type IN ('user.action_failed','admin.action_failed','guest.action_failed') AND created_at > UTC_TIMESTAMP() - INTERVAL 1 DAY GROUP BY target_id ORDER BY c DESC LIMIT 20")->fetchAll();
        $grouped = [];
        foreach ($errors as $row) { $path = self::path((string) $row['target_id']); $grouped[$path] = ($grouped[$path] ?? 0) + (int) $row['c']; }
        arsort($grouped);
        $errorCount = array_sum($grouped);
        $requests = (int) $this->db->query("SELECT COUNT(*) FROM audit_logs WHERE event_type IN ('user.action_completed','admin.action_completed') AND created_at > UTC_TIMESTAMP() - INTERVAL 1 DAY")->fetchColumn();
        $rate = $requests + $errorCount ? $errorCount / ($requests + $errorCount) : 0;
        $add('requests', 'errors', $errorCount === 0 ? 'ok' : ($rate > 0.02 ? 'failed' : 'warning'), ['count' => $errorCount, 'rate' => round($rate * 100, 2), 'paths' => array_map(static fn($p, $c) => ['path' => $p, 'count' => $c], array_keys(array_slice($grouped, 0, 5, true)), array_slice($grouped, 0, 5, true))]);
        $durations = $this->db->query("SELECT target_id, CAST(JSON_UNQUOTE(JSON_EXTRACT(metadata,'$.durationMs')) AS UNSIGNED) AS ms FROM audit_logs WHERE event_type='user.action_completed' AND created_at > UTC_TIMESTAMP() - INTERVAL 1 DAY ORDER BY id DESC LIMIT 5000")->fetchAll();
        $ms = array_map(static fn(array $r): int => (int) $r['ms'], $durations);
        sort($ms);
        $p95 = $ms ? $ms[(int) floor(0.95 * (count($ms) - 1))] : null;
        $slow = [];
        foreach ($durations as $r) { $path = self::path((string) $r['target_id']); $slow[$path][] = (int) $r['ms']; }
        $slowest = [];
        foreach ($slow as $path => $values) { sort($values); if (count($values) >= 3) $slowest[$path] = $values[(int) floor(0.95 * (count($values) - 1))]; }
        arsort($slowest);
        $add('requests', 'speed', $p95 === null ? 'unknown' : ($p95 > 3000 ? 'failed' : ($p95 > 1200 ? 'warning' : 'ok')), ['p95' => $p95, 'requests' => count($ms), 'paths' => array_map(static fn($p, $v) => ['path' => $p, 'p95' => $v], array_keys(array_slice($slowest, 0, 5, true)), array_slice($slowest, 0, 5, true))]);

        // Service state that changes what people can do
        $maintenance = (new MaintenanceService($this->db))->status();
        $add('service', 'maintenance', $maintenance['state'] === 'active' ? 'warning' : 'ok', ['state' => $maintenance['state'], 'startsAt' => $maintenance['startsAt'], 'endsAt' => $maintenance['endsAt']], 'maintenance');
        $downtime = $this->db->query('SELECT feature_key FROM feature_downtimes WHERE cancelled_at IS NULL AND starts_at<=UTC_TIMESTAMP() AND (ends_at IS NULL OR ends_at>UTC_TIMESTAMP())')->fetchAll(PDO::FETCH_COLUMN);
        $off = $this->db->query('SELECT feature_key FROM feature_controls WHERE enabled=0 OR visible=0')->fetchAll(PDO::FETCH_COLUMN);
        $names = \ReGen\FeaturePolicy::FEATURES;
        $add('service', 'features', $downtime || $off ? 'warning' : 'ok', ['downtime' => array_map(static fn($k) => $names[$k] ?? $k, $downtime), 'off' => array_map(static fn($k) => $names[$k] ?? $k, $off)], 'features');

        $order = ['failed' => 0, 'warning' => 1, 'unknown' => 2, 'ok' => 3];
        $summary = array_count_values(array_column($checks, 'status'));
        return ['checkedAt' => gmdate('Y-m-d H:i:s'), 'checks' => $checks, 'summary' => ['failed' => $summary['failed'] ?? 0, 'warning' => $summary['warning'] ?? 0, 'ok' => $summary['ok'] ?? 0, 'unknown' => $summary['unknown'] ?? 0],
            'overall' => array_reduce($checks, static fn(string $carry, array $c): string => $order[$c['status']] < $order[$carry] ? $c['status'] : $carry, 'ok')];
    }

    /** /api/resume/25/section → /api/resume/{id}/section */
    public static function path(string $path): string
    {
        return preg_replace('#/\d+(?=/|$)#', '/{id}', preg_replace('#/RG-[a-f0-9]{32}#', '/{order}', $path) ?? $path) ?? $path;
    }
}
