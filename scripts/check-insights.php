<?php
declare(strict_types=1);

/**
 * Admin v3 phase A10 checks: report periods in Malaysia time, route permissions, monitoring path masking,
 * and (with --integration) the overview, reports, traffic, exports and health checks on a disposable database.
 */

require dirname(__DIR__) . '/vendor/autoload.php';

use ReGen\AdminRoutes;
use ReGen\Admin\{Insights, Monitoring};

$assertions = 0;
$check = static function (bool $passed, string $message) use (&$assertions): void {
    $assertions++;
    if (!$passed) { fwrite(STDERR, "FAIL: $message\n"); exit(1); }
};
$throws = static function (callable $action, ?string $text = null): bool {
    try { $action(); return false; } catch (\DomainException $e) { return $text === null || str_contains($e->getMessage(), $text); }
};

// Periods: Malaysia dates become a UTC range
$p = Insights::period(['from' => '2026-11-01', 'to' => '2026-11-03']);
$check($p['start'] === '2026-10-31 16:00:00' && $p['end'] === '2026-11-03 16:00:00' && $p['days'] === ['2026-11-01', '2026-11-02', '2026-11-03'], 'Malaysia midnight is 16:00 UTC the day before');
$check(count(Insights::period([])['days']) === 30, 'Default period is the last 30 days');
$check($throws(fn() => Insights::period(['from' => '2026-11-05', 'to' => '2026-11-01']), 'start date'), 'Start after end is refused');
$check($throws(fn() => Insights::period(['from' => '2024-01-01', 'to' => '2026-11-01']), 'one year'), 'Over a year is refused');
$check($throws(fn() => Insights::period(['from' => '2026-02-30']), 'valid'), 'Impossible dates are refused');
$check(Insights::period(['from' => ['x']])['from'] === Insights::period([])['from'], 'Non-text dates fall back to the default');

// Paths in health never show ids or order references
$check(Monitoring::path('/api/resume/25/section/7') === '/api/resume/{id}/section/{id}', 'Numbers become {id}');
$check(Monitoring::path('/api/store/orders/RG-' . str_repeat('a1', 16) . '/status') === '/api/store/orders/{order}/status', 'Order references become {order}');

// Route permissions
$check(AdminRoutes::capabilities('/api/admin/insights/overview', 'GET') === ['overview.view'], 'Overview needs overview access');
$check(AdminRoutes::capabilities('/api/admin/insights/traffic', 'GET') === ['analytics.view'], 'Traffic needs analytics access');
foreach (['growth', 'revenue', 'usage', 'retention', 'care'] as $kind) {
    $check(AdminRoutes::capabilities("/api/admin/insights/$kind", 'GET') === ['reports.view'], "Report $kind needs report access");
    $check(AdminRoutes::capabilities("/api/admin/insights/$kind/export", 'GET') === ['reports.view', 'reports.export'], "Export $kind needs export access");
    $check(AdminRoutes::requiresStepUp("/api/admin/insights/$kind/export", 'GET'), "Export $kind needs a fresh code");
    $check(!AdminRoutes::requiresStepUp("/api/admin/insights/$kind", 'GET'), "Viewing $kind needs no fresh code");
}
$check(AdminRoutes::capabilities('/api/admin/insights/traffic/export', 'GET') === ['reports.view', 'reports.export'], 'Traffic export needs export access');
$check(AdminRoutes::capabilities('/api/admin/monitoring', 'GET') === ['operations.view'], 'Health needs operations access');
$check(AdminRoutes::capabilities('/api/admin/insights/secret', 'GET') === null, 'Unknown report has no rule');
$check(AdminRoutes::capabilities('/api/admin/insights/growth', 'POST') === null, 'Reports are read only');

if (!in_array('--integration', $argv, true)) {
    echo "Insights checks passed ($assertions assertions; unit only, no database).\n";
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
    $insights = new Insights($db);
    $all = ['overview.view', 'reports.view', 'reports.export', 'analytics.view', 'pricing.view', 'support.view', 'feedback.view', 'email.view', 'features.view', 'operations.view', 'maintenance.view'];

    // Empty data: every report renders with zeros, never errors
    $period = Insights::period([]);
    foreach (['growth', 'usage', 'retention', 'care', 'revenue'] as $kind) {
        $data = $insights->report($kind, $period, $all);
        $check(isset($data['period']) && $data['period']['from'] === $period['from'], "Empty $kind report renders");
    }
    $empty = $insights->report('growth', $period, $all);
    $check($empty['totals']['registrations'] === 0 && count($empty['daily']) === 30 && $empty['funnel'][0]['count'] === 0, 'Empty growth is all zeros with one row per day');
    $check($insights->report('retention', $period, $all)['cohorts'] === [], 'No cohorts without registrations');
    $check($insights->traffic($period)['totals']['conversion'] === null, 'No conversion without visitors');

    // Revenue needs pricing access
    $check($throws(fn() => $insights->report('revenue', $period, ['reports.view']), 'Pricing'), 'Revenue is refused without pricing access');
    $check($throws(fn() => $insights->report('secret', $period, $all)), 'Unknown report is refused');

    // Data: two accounts today (Malaysia), one a day earlier; activity, AI and downloads from the request trail
    $todayMy = (new DateTimeImmutable('now', new DateTimeZone('Asia/Kuala_Lumpur')))->format('Y-m-d');
    $at = static fn(string $myDate, string $time = '12:00:00'): string => (new DateTimeImmutable("$myDate $time", new DateTimeZone('Asia/Kuala_Lumpur')))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    $yesterday = (new DateTimeImmutable($todayMy))->modify('-1 day')->format('Y-m-d');
    $insert = $db->prepare("INSERT INTO users (first_name,last_name,email,password_hash,email_verified_at,created_at) VALUES ('A','B',?,'x',?,?)");
    $insert->execute(['one@check.test', $at($todayMy, '00:30:00'), $at($todayMy, '00:30:00')]); $one = (int) $db->lastInsertId();
    $insert->execute(['two@check.test', null, $at($todayMy, '09:00:00')]); $two = (int) $db->lastInsertId();
    $insert->execute(['three@check.test', null, $at($yesterday, '23:30:00')]); $three = (int) $db->lastInsertId();
    $trail = $db->prepare("INSERT INTO audit_logs (actor_type,actor_id,event_type,target_type,target_id,ip_hash,user_agent,metadata,created_at) VALUES ('user',?,?,'request',?,REPEAT('0',64),'check',?,?)");
    $log = static fn(int $user, string $path, string $method = 'POST', string $event = 'user.action_completed', int $ms = 120) => $trail->execute([$user, $event, $path, json_encode(['method' => $method, 'durationMs' => $ms]), $at($todayMy, '10:00:00')]);
    $log($one, '/api/resume/5/ai-suggest');
    $log($one, '/api/resume/5/ats-review');
    $log($one, '/api/resume/5/ats-review', 'GET'); // Reading a saved review is not a use
    $log($two, '/api/pdf/5/generate');
    $log($two, '/api/resume/5', 'GET', 'user.action_failed');
    $db->prepare("INSERT INTO resumes (user_id,title,created_at,updated_at) VALUES (?,?,?,?)")->execute([$one, 'Mine', $at($todayMy), $at($todayMy)]);

    $growth = $insights->report('growth', $period, $all);
    $byDay = array_column($growth['daily'], null, 'day');
    $check($byDay[$todayMy]['registrations'] === 2 && $byDay[$yesterday]['registrations'] === 1, 'Accounts land on their Malaysia day, not the UTC day');
    $check($growth['totals']['registrations'] === 3 && $growth['totals']['activeAccounts'] === 2, 'Registrations and distinct active accounts');
    $funnel = array_column($growth['funnel'], 'count', 'step');
    $check($funnel === ['registered' => 3, 'verified' => 1, 'resume' => 1, 'download' => 1, 'paid' => 0], 'Funnel counts each step once per account');

    $usage = $insights->report('usage', $period, $all);
    $check($usage['totals']['ai_refine'] === 1 && $usage['totals']['ai_review'] === 1 && $usage['totals']['ai'] === 2, 'AI uses count POST only');
    $check($usage['totals']['pdf_download'] === 1 && $usage['totals']['resume_create'] === 1, 'Downloads and resumes created');

    $overview = $insights->overview($all, 1);
    $check($overview['today']['registrations'] === 2 && $overview['today']['active'] === 2 && $overview['today']['aiUses'] === 2, 'Today uses Malaysia midnight');
    $check(count($overview['trends']['active']) === 14 && isset($overview['trends']['revenue'], $overview['paymentMode']), 'Fourteen-day trends with revenue for pricing access');
    $keys = array_column($overview['attention'], 'key');
    $check(in_array('serverErrors', $keys, true), 'Failed requests appear in attention');
    $limited = $insights->overview(['overview.view'], 1);
    $check(!isset($limited['today']['revenueMinor']) && !isset($limited['trends']['revenue']) && !isset($limited['today']['supportOpened']), 'Overview hides revenue and support without access');
    $check(array_diff(array_column($limited['attention'], 'key'), ['serverErrors', 'schemaMissing']) === [] && !in_array('serverErrors', array_column($limited['attention'], 'key'), true), 'Attention only lists what this admin can open');

    // Retention: a cohort whose later weeks have not happened yet shows null, not 0%
    $retention = $insights->report('retention', $period, $all);
    $check($retention['cohorts'] !== [] && end($retention['cohorts'])['weeks'][3] === null, 'Weeks still to come are empty, not zero');

    // Revenue: paid orders in the current mode, net of refunds
    $mode = $insights->overview($all, 1)['paymentMode'];
    $order = $db->prepare("INSERT INTO payment_orders (reference,user_id,package_id,package_version,package_name,benefits_json,request_key,link_expires_at,state,gateway_mode,currency,amount_minor,refunded_minor,created_at,paid_at) VALUES (?,?,NULL,1,'Pro','{}',UUID(),UTC_TIMESTAMP(),'paid',?,'MYR',?,?,?,?)");
    $order->execute(['RG-' . bin2hex(random_bytes(16)), $one, $mode, 2900, 900, $at($todayMy), $at($todayMy)]);
    $order->execute(['RG-' . bin2hex(random_bytes(16)), $two, $mode === 'live' ? 'sandbox' : 'live', 5000, 0, $at($todayMy), $at($todayMy)]);
    $revenue = $insights->report('revenue', $period, $all);
    $check($revenue['totals']['orders'] === 1 && $revenue['totals']['netMinor'] === 2000 && $revenue['totals']['refundedMinor'] === 900, 'Revenue counts only the current payment mode, net of refunds');
    $check(array_sum(array_column($revenue['daily'], 'netMinor')) === 2000, 'Daily revenue adds up to the total');
    $check(array_column($insights->report('growth', $period, $all)['funnel'], 'count', 'step')['paid'] === 1, 'Funnel counts a paid account');

    // Export rows
    [$headers, $rows] = $insights->exportRows('growth', $period, $all);
    $check($headers === ['day', 'registrations', 'active'] && count($rows) === 30, 'Growth export has one row per day');
    [$headers] = $insights->exportRows('retention', $period, $all);
    $check($headers[0] === 'Week starting', 'Retention export has cohort columns');

    // Health checks: every check has a known status, and paths are masked
    $health = (new Monitoring($db))->checks();
    $statuses = array_unique(array_column($health['checks'], 'status'));
    $check(array_diff($statuses, ['ok', 'warning', 'failed', 'unknown']) === [] && count($health['checks']) >= 15, 'Every health check has a known status');
    $errors = array_values(array_filter($health['checks'], static fn($c) => $c['key'] === 'errors'))[0];
    $check($errors['values']['count'] === 1 && $errors['values']['paths'][0]['path'] === '/api/resume/{id}', 'Failed requests are grouped with ids masked');
    $check(in_array($health['overall'], ['failed', 'warning'], true), 'Overall reflects the worst check');

    echo "Insights checks passed ($assertions assertions; disposable database $name dropped).\n";
} finally {
    $server->exec("DROP DATABASE IF EXISTS `$name`");
}
