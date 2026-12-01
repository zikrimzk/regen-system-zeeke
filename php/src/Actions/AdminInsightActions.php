<?php
declare(strict_types=1);

namespace ReGen\Actions;

use ReGen\{AdminAccess, AdminReportRepository, Http, Session};
use ReGen\Admin\{Insights, Monitoring};

/** Admin v3 phase A10: overview, reports, traffic and monitoring. */
trait AdminInsightActions
{
    private function adminInsightRoutes(string $path, string $method): void
    {
        if ($method !== 'GET' || !preg_match('#^/api/admin/(?:insights|monitoring)(?:/|$)#', $path)) return;
        try {
            $insights = new Insights($this->db);
            $can = (new AdminAccess($this->db))->capabilities($this->admins->findById(Session::adminId()) ?? []);
            if ($path === '/api/admin/insights/overview') Http::json(['success' => true, ...$insights->overview($can, Session::adminId())]);
            if ($path === '/api/admin/insights/traffic') Http::json(['success' => true, ...$insights->traffic(Insights::period($_GET))]);
            if ($path === '/api/admin/monitoring') Http::json(['success' => true, ...(new Monitoring($this->db))->checks()]);
            if (preg_match('#^/api/admin/insights/(growth|revenue|usage|retention|care|traffic)/export$#D', $path, $m)) {
                $period = Insights::period($_GET);
                [$headers, $rows] = $insights->exportRows($m[1], $period, $can);
                $this->audit->log('admin.report_exported', 'report', $m[1], ['from' => $period['from'], 'to' => $period['to'], 'rows' => count($rows)]);
                header('Content-Type: text/csv; charset=utf-8');
                header('Content-Disposition: attachment; filename="kerjayaku-' . $m[1] . '-' . $period['from'] . '-' . $period['to'] . '.csv"');
                echo AdminReportRepository::csv($headers, $rows);
                exit;
            }
            if (preg_match('#^/api/admin/insights/(growth|revenue|usage|retention|care)$#D', $path, $m)) Http::json(['success' => true, ...$insights->report($m[1], Insights::period($_GET), $can)]);
        } catch (\DomainException $error) {
            Http::json(['success' => false, 'message' => $error->getMessage()], 422);
        }
    }
}
