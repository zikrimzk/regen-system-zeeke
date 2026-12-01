<?php
declare(strict_types=1);

namespace ReGen\Actions;

use ReGen\{AdminReportRepository, Http, InterfaceText, RateLimiter, Session};
use ReGen\Admin\{ActivityCatalogue, ActivityChain, ActivityLog};

/** Admin v3 phase A3: activity log search, details, export, integrity check and retention. */
trait AdminActivityActions
{
    private function activityRoutes(string $path, string $method): void
    {
        if (!str_starts_with($path, '/api/admin/audit/')) return;
        $log = new ActivityLog($this->db, InterfaceText::language());
        try {
            if ($path === '/api/admin/audit/entries' && $method === 'GET') {
                $before = isset($_GET['before']) && ctype_digit((string) $_GET['before']) ? (int) $_GET['before'] : null;
                $result = $log->search(ActivityLog::filters($_GET), $before);
                $modules = [];
                foreach (ActivityCatalogue::MODULES as $key => [$en, $ms]) $modules[] = ['key' => $key, 'label' => InterfaceText::language() === 'ms' ? $ms : $en];
                Http::json(['success' => true, ...$result, 'modules' => $modules, 'administrators' => $before === null ? $log->administrators() : null]);
            }
            if (preg_match('#^/api/admin/audit/entries/(\d+)$#D', $path, $match) && $method === 'GET') {
                $key = null;
                try { $key = ActivityChain::key($this->projectRoot); } catch (\RuntimeException) {}
                $entry = $log->detail((int) $match[1], $key);
                if ($entry === null) Http::json(['success' => false, 'message' => 'This entry no longer exists. It may have passed the retention period.'], 404);
                Http::json(['success' => true, 'entry' => $entry]);
            }
            if ($path === '/api/admin/audit/integrity' && $method === 'GET') {
                RateLimiter::enforce('activity-integrity', (string) Session::adminId(), 6, 600);
                session_write_close();
                Http::json(['success' => true, 'result' => ActivityChain::verify($this->db, ActivityChain::key($this->projectRoot))]);
            }
            if ($path === '/api/admin/audit/export' && $method === 'GET') {
                $filters = ActivityLog::filters($_GET);
                [$headers, $rows] = $log->export($filters);
                $this->audit->log('admin.activity_exported', 'report', 'activity', ['filters' => array_filter($filters, static fn($v) => $v !== null && $v !== ''), 'rows' => count($rows)]);
                header('Content-Type: text/csv; charset=utf-8');
                header('Content-Disposition: attachment; filename="kerjayaku-activity-' . gmdate('Ymd-His') . '.csv"');
                header('Cache-Control: no-store');
                echo AdminReportRepository::csv($headers, $rows);
                exit;
            }
            if ($path === '/api/admin/audit/retention') {
                if ($method === 'GET') {
                    $settings = $this->admins->settings();
                    Http::json(['success' => true, 'activityDays' => $settings['auditRetentionDays'], 'requestTrailDays' => $settings['requestTrailRetentionDays']]);
                }
                if ($method === 'PUT') {
                    $body = Http::jsonBody();
                    $before = $this->admins->settings();
                    $this->admins->updateRetention((int) ($body['activityDays'] ?? 0), (int) ($body['requestTrailDays'] ?? 0), Session::adminId());
                    $this->audit->log('admin.activity_retention_updated', 'settings', 'activity_retention', [
                        'before' => ['activity days' => $before['auditRetentionDays'], 'request record days' => $before['requestTrailRetentionDays']],
                        'after' => ['activity days' => (int) $body['activityDays'], 'request record days' => (int) $body['requestTrailDays']],
                    ]);
                    Http::json(['success' => true]);
                }
            }
        } catch (\DomainException $error) {
            Http::json(['success' => false, 'message' => $error->getMessage()], 422);
        }
    }
}
