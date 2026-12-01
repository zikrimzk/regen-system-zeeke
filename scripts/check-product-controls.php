<?php
declare(strict_types=1);

/**
 * Admin v3 phase A8 checks: feature downtime windows with history, Malay messages, dependency information,
 * before/after logging, and Malay maintenance wording.
 * With --integration, a disposable database is created from schema.sql and dropped afterwards.
 */

require dirname(__DIR__) . '/vendor/autoload.php';

use ReGen\{ConcurrentUpdate, FeaturePolicy, MaintenanceController, MaintenanceService};

$assertions = 0;
$check = static function (bool $passed, string $message) use (&$assertions): void {
    $assertions++;
    if (!$passed) { fwrite(STDERR, "FAIL: $message\n"); exit(1); }
};
$throws = static function (callable $action, string $class = \DomainException::class, ?string $text = null): bool {
    try { $action(); return false; } catch (\Throwable $e) { return $e instanceof $class && ($text === null || str_contains($e->getMessage(), $text)); }
};

// Messages and dependencies
$feature = ['name' => 'PDF downloads', 'message' => 'PDFs are paused.', 'messageMs' => 'PDF dijeda.', 'downtime' => null];
$check(FeaturePolicy::messageFor($feature, 'ms') === 'PDF dijeda.' && FeaturePolicy::messageFor($feature, 'en') === 'PDFs are paused.', 'Feature message in each language');
$check(FeaturePolicy::messageFor([...$feature, 'messageMs' => ''], 'ms') === 'PDFs are paused.', 'Missing Malay falls back to English');
$check(FeaturePolicy::messageFor([...$feature, 'downtime' => ['message' => 'Upgrading PDFs until 3 pm.', 'messageMs' => '']], 'en') === 'Upgrading PDFs until 3 pm.', 'A downtime message overrides the feature message');
$check(FeaturePolicy::messageFor(['name' => 'PDF downloads', 'message' => '', 'messageMs' => '', 'downtime' => null], 'ms') === 'PDF downloads tidak tersedia buat sementara waktu.', 'Standard message in Malay');
$dependents = FeaturePolicy::dependents('resume_editor');
$check(in_array('ai_assist', $dependents, true) && in_array('pdf_download', $dependents, true) && !in_array('support', $dependents, true), 'Features that need resume editing are listed');
foreach (FeaturePolicy::NEEDS as $key => $needs) foreach ($needs as $need) $check(isset(FeaturePolicy::FEATURES[$key], FeaturePolicy::FEATURES[$need]), "Dependency $key → $need uses real features");
$state = ['title' => 'Back soon', 'message' => 'We are upgrading.', 'titleMs' => 'Kembali tidak lama lagi', 'messageMs' => 'Kami sedang menaik taraf.'];
$check(MaintenanceController::localised($state, 'ms') === ['title' => 'Kembali tidak lama lagi', 'message' => 'Kami sedang menaik taraf.', 'language' => 'ms'], 'Maintenance wording in Malay');
$check(MaintenanceController::localised([...$state, 'messageMs' => ''], 'ms')['language'] === 'en', 'Half-written Malay falls back to English');

if (!in_array('--integration', $argv, true)) {
    echo "Product control checks passed ($assertions assertions; unit only, no database).\n";
    exit(0);
}

$env = [];
foreach (file(dirname(__DIR__) . '/.env', FILE_IGNORE_NEW_LINES) ?: [] as $line) if (preg_match('/^([A-Z_]+)="?(.*?)"?\s*$/', $line, $m)) $env[$m[1]] = $m[2];
$dsn = 'mysql:host=' . ($env['DB_HOST'] ?? '127.0.0.1') . ';port=' . ($env['DB_PORT'] ?? '3306');
$options = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC];
$name = 'kerjayaku_check_' . bin2hex(random_bytes(4));
$server = new PDO($dsn, $env['DB_USER'] ?? 'root', $env['DB_PASS'] ?? '', $options);
$server->exec("CREATE DATABASE `$name`");
try {
    $boot = new PDO("$dsn;dbname=$name;charset=utf8mb4", $env['DB_USER'] ?? 'root', $env['DB_PASS'] ?? '', [...$options, PDO::MYSQL_ATTR_MULTI_STATEMENTS => true]);
    $boot->exec((string) file_get_contents(dirname(__DIR__) . '/database/schema.sql'));
    $boot = null;
    $db = new PDO("$dsn;dbname=$name;charset=utf8mb4", $env['DB_USER'] ?? 'root', $env['DB_PASS'] ?? '', [...$options, PDO::MYSQL_ATTR_INIT_COMMAND => "SET time_zone='+00:00'"]);
    $db->exec("INSERT INTO admins (first_name,last_name,email,password_hash,role,status,must_change_password) VALUES ('Aina','Admin','aina@check.test','x','super_admin','active',0)");
    $admin = (int) $db->lastInsertId();
    $iso = static fn(int $offset): string => gmdate('Y-m-d\TH:i:s\Z', time() + $offset);
    $fresh = static fn(): array => (new FeaturePolicy($db))->all();

    // Availability and before/after logging
    $policy = new FeaturePolicy($db);
    $check($fresh()['pdf_download']['available'] && $fresh()['pdf_download']['version'] === 0, 'Features start available');
    $policy->save('pdf_download', ['enabled' => false, 'visible' => true, 'message' => 'PDFs are paused.', 'messageMs' => 'PDF dijeda.', 'version' => 0], $admin);
    $pdf = $fresh()['pdf_download'];
    $check(!$pdf['available'] && $pdf['messageMs'] === 'PDF dijeda.' && $pdf['version'] === 1, 'Turning off a feature saves both messages');
    $log = json_decode((string) $db->query("SELECT metadata FROM audit_logs WHERE event_type='admin.feature_updated' ORDER BY id DESC LIMIT 1")->fetchColumn(), true);
    $check(($log['before']['enabled'] ?? null) === true && ($log['after']['enabled'] ?? null) === false, 'Feature change logged before and after');
    $check($throws(fn() => $policy->save('pdf_download', ['enabled' => true, 'visible' => true, 'version' => 0], $admin), ConcurrentUpdate::class), 'Version conflicts detected');
    $policy->save('pdf_download', ['enabled' => true, 'visible' => true, 'message' => '', 'messageMs' => '', 'version' => 1], $admin);

    // Downtime windows
    $check($throws(fn() => $policy->scheduleDowntime('pdf_download', ['startsAt' => $iso(-3600)], $admin), \DomainException::class, 'past'), 'Downtime cannot start in the past');
    $check($throws(fn() => $policy->scheduleDowntime('pdf_download', ['startsAt' => $iso(7200), 'endsAt' => $iso(3600)], $admin), \DomainException::class, 'end after'), 'End must follow start');
    $check($throws(fn() => $policy->scheduleDowntime('nope', [], $admin)), 'Unknown features rejected');
    $now = $policy->scheduleDowntime('pdf_download', ['startsAt' => null, 'endsAt' => $iso(3600), 'message' => 'Upgrading PDFs.', 'messageMs' => 'Menaik taraf PDF.'], $admin);
    $pdf = $fresh()['pdf_download'];
    $check(!$pdf['available'] && $pdf['inDowntime'] && $pdf['downtime']['id'] === $now && FeaturePolicy::messageFor($pdf, 'ms') === 'Menaik taraf PDF.', 'Downtime starting now makes the feature unavailable with its own message');
    $check($throws(fn() => $policy->scheduleDowntime('pdf_download', ['startsAt' => $iso(1800), 'endsAt' => $iso(5400)], $admin), \DomainException::class, 'overlaps'), 'Overlapping windows rejected');
    $later = $policy->scheduleDowntime('pdf_download', ['startsAt' => $iso(7200), 'endsAt' => $iso(10800)], $admin);
    $open = $policy->scheduleDowntime('ai_review', ['startsAt' => $iso(86400)], $admin);
    $check($throws(fn() => $policy->scheduleDowntime('ai_review', ['startsAt' => $iso(90000), 'endsAt' => $iso(95000)], $admin), \DomainException::class, 'overlaps'), 'A window without an end blocks later ones');
    $review = $fresh()['ai_review'];
    $check($review['available'] && !$review['inDowntime'] && $review['nextDowntime']['id'] === $open && $review['scheduledCount'] === 1, 'Future downtime is shown but not active');
    $check($fresh()['pdf_download']['scheduledCount'] === 1 && $fresh()['pdf_download']['nextDowntime']['id'] === $later, 'Next window listed while one runs');
    $check($policy->endDowntime($now, $admin) === 'ended' && $fresh()['pdf_download']['available'], 'Ending a running window restores the feature');
    $check($policy->endDowntime($later, $admin) === 'cancelled' && $fresh()['pdf_download']['nextDowntime'] === null, 'Cancelling an upcoming window');
    $check($throws(fn() => $policy->endDowntime($later, $admin), ConcurrentUpdate::class) && $throws(fn() => $policy->endDowntime($now, $admin), ConcurrentUpdate::class), 'Finished windows cannot be ended again');
    $history = $policy->downtimes('pdf_download');
    $states = array_column($history['past'], 'state', 'id');
    $check($history['current'] === [] && $states[$now] === 'ended' && $states[$later] === 'cancelled' && $history['past'][0]['createdBy'] === 'Aina Admin', 'History keeps ended and cancelled windows');
    $events = $db->query("SELECT event_type, COUNT(*) FROM audit_logs WHERE event_type LIKE 'admin.feature_downtime_%' GROUP BY event_type")->fetchAll(PDO::FETCH_KEY_PAIR);
    $check(($events['admin.feature_downtime_scheduled'] ?? 0) === 3 && ($events['admin.feature_downtime_ended'] ?? 0) === 1 && ($events['admin.feature_downtime_cancelled'] ?? 0) === 1, 'Every downtime action recorded');
    $db->exec("UPDATE feature_downtimes SET starts_at = UTC_TIMESTAMP() - INTERVAL 1 MINUTE WHERE id=$open");
    $check(!$fresh()['ai_review']['available'] && $fresh()['ai_review']['downtime']['endsAt'] === null, 'A scheduled window starts on time and runs until ended');
    // Migration 038 moves legacy windows into the new table; afterwards the old columns are never read.
    $db->exec("UPDATE feature_controls SET downtime_start = UTC_TIMESTAMP() - INTERVAL 1 MINUTE, downtime_end = UTC_TIMESTAMP() + INTERVAL 1 HOUR WHERE feature_key='pdf_download'");
    $db->exec("INSERT INTO feature_controls (feature_key, downtime_start, downtime_end, version) VALUES ('support', UTC_TIMESTAMP() - INTERVAL 1 MINUTE, NULL, 1)");
    $check($fresh()['pdf_download']['available'] && $fresh()['support']['available'], 'Old single-window columns are ignored after migration 038');

    // Maintenance in Malay
    $maintenance = new MaintenanceService($db);
    $status = $maintenance->status();
    $body = ['mode' => 'off', 'title' => 'Back soon', 'message' => 'We are upgrading Kerjayaku.', 'version' => $status['version']];
    $check($throws(fn() => $maintenance->save([...$body, 'titleMs' => 'Kembali tidak lama lagi'], $admin), \DomainException::class, 'Malay'), 'Malay title and message go together');
    $saved = $maintenance->save([...$body, 'titleMs' => 'Kembali tidak lama lagi', 'messageMs' => 'Kami sedang menaik taraf Kerjayaku.'], $admin);
    $check($saved['titleMs'] === 'Kembali tidak lama lagi' && MaintenanceController::localised($saved, 'ms')['message'] === 'Kami sedang menaik taraf Kerjayaku.', 'Malay maintenance wording saved and used');
    $scheduled = $maintenance->save([...$body, 'mode' => 'scheduled', 'startsAt' => gmdate('Y-m-d\TH:i:s.000\Z', time() + 3600), 'version' => $saved['version']], $admin);
    $check($scheduled['state'] === 'scheduled' && $scheduled['titleMs'] === '', 'Scheduling accepts browser times; clearing the Malay version is allowed');
    $log = json_decode((string) $db->query("SELECT metadata FROM audit_logs WHERE event_type='admin.maintenance_updated' ORDER BY id DESC LIMIT 1")->fetchColumn(), true);
    $check(($log['before']['mode'] ?? '') === 'off' && ($log['after']['mode'] ?? '') === 'scheduled' && ($log['before']['Malay version'] ?? null) === true, 'Maintenance logged before and after');

    echo "Product control checks passed ($assertions assertions; disposable database $name dropped).\n";
} finally {
    $server->exec("DROP DATABASE IF EXISTS `$name`");
}
