<?php
declare(strict_types=1);

namespace ReGen\Admin;

use PDO;
use ReGen\{AdminReportRepository, HitPay, MaintenanceService, SupportConfiguration, SupportSla};

/**
 * Admin v3 phase A10: the overview, business reports and traffic. All days are Malaysia calendar days; times are
 * stored in UTC. Activity counts come from the request trail (user.action_completed), so they reach back only as far
 * as its retention (90 days by default). Nothing here exposes message text or document content.
 */
final class Insights
{
    public const REPORTS = ['growth', 'revenue', 'usage', 'retention', 'care'];
    private const DAY = "DATE(%s + INTERVAL 8 HOUR)";
    /** Request-trail paths for product actions. */
    private const ACTIONS = [
        'ai_assist' => "target_id LIKE '%/ai-assist'",
        'ai_refine' => "target_id LIKE '/api/resume/%/ai-suggest'",
        'ai_cover_letter' => "target_id LIKE '/api/cover-letters/%/ai-suggest'",
        'ai_review' => "(target_id LIKE '%/ats-review' AND JSON_UNQUOTE(JSON_EXTRACT(metadata,'$.method'))='POST')",
        'pdf_download' => "(target_id LIKE '/api/pdf/%/generate' OR target_id LIKE '/api/cover-letters/%/pdf')",
    ];

    public function __construct(private readonly PDO $db) {}

    /** The payment mode whose orders count as real; sandbox installs report their test payments, labelled as such. */
    private static function mode(): string
    {
        return HitPay::available() ? HitPay::mode() : 'live';
    }

    /** Malaysia dates to a UTC range. Defaults to the last 30 days; at most 366 days. */
    public static function period(array $input): array
    {
        $zone = new \DateTimeZone('Asia/Kuala_Lumpur');
        $today = new \DateTimeImmutable('today', $zone);
        $parse = static function ($value, \DateTimeImmutable $fallback) use ($zone): \DateTimeImmutable {
            if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value)) return $fallback;
            $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value, $zone);
            if (!$date || $date->format('Y-m-d') !== $value) throw new \DomainException('Choose valid report dates.');
            return $date;
        };
        $to = $parse($input['to'] ?? null, $today);
        $from = $parse($input['from'] ?? null, $to->modify('-29 days'));
        if ($from > $to) throw new \DomainException('The start date must be on or before the end date.');
        if ($from->diff($to)->days > 365) throw new \DomainException('Choose a period of up to one year.');
        $utc = new \DateTimeZone('UTC');
        $days = [];
        for ($d = $from; $d <= $to; $d = $d->modify('+1 day')) $days[] = $d->format('Y-m-d');
        return ['from' => $from->format('Y-m-d'), 'to' => $to->format('Y-m-d'), 'start' => $from->setTimezone($utc)->format('Y-m-d H:i:s'),
            'end' => $to->modify('+1 day')->setTimezone($utc)->format('Y-m-d H:i:s'), 'days' => $days];
    }

    /** What needs attention, today's numbers and short trends. Only sections the administrator may see. */
    public function overview(array $can, int $adminId): array
    {
        $has = static fn(string $c): bool => in_array($c, $can, true);
        $attention = [];
        $add = static function (string $key, string $level, int $count, string $view, array $values = []) use (&$attention): void {
            if ($count > 0) $attention[] = ['key' => $key, 'level' => $level, 'count' => $count, 'view' => $view, 'values' => $values];
        };
        if ($has('support.view')) {
            $sla = (new SupportConfiguration($this->db))->get()['sla'];
            $add('supportBreached', 'critical', (int) $this->db->query('SELECT COUNT(*) FROM support_tickets t WHERE ' . SupportSla::breachedSql($sla))->fetchColumn(), 'support');
            $add('supportNeedsReply', 'warning', (int) $this->db->query("SELECT COUNT(*) FROM support_tickets t WHERE t.status IN ('open','in_progress') AND (SELECT m.author_type FROM support_messages m WHERE m.ticket_id=t.id AND m.internal_note=0 ORDER BY m.id DESC LIMIT 1)='user'")->fetchColumn(), 'support');
            $mine = $this->db->prepare("SELECT COUNT(*) FROM support_tickets WHERE assigned_admin_id=? AND status IN ('open','in_progress')");
            $mine->execute([$adminId]);
            $add('supportMine', 'info', (int) $mine->fetchColumn(), 'support');
        }
        if ($has('feedback.view')) $add('feedbackNew', 'info', (int) $this->db->query("SELECT COUNT(*) FROM user_feedback WHERE status='new'")->fetchColumn(), 'feedback');
        if ($has('email.view')) {
            $add('emailFailed', 'warning', (int) $this->db->query("SELECT COUNT(*) FROM email_outbox WHERE status IN ('failed','uncertain')")->fetchColumn(), 'deliverylog');
            $worker = $this->db->query("SELECT updated_at FROM operations_settings WHERE setting_key='mail_worker'")->fetchColumn();
            $pending = (int) $this->db->query("SELECT COUNT(*) FROM email_outbox WHERE status='pending' AND available_at<=UTC_TIMESTAMP()")->fetchColumn();
            if ($pending > 0 && (!$worker || strtotime($worker . ' UTC') < time() - 1800)) $add('emailStuck', 'warning', $pending, 'deliverylog');
        }
        if ($has('pricing.view')) {
            $add('scheduleFailed', 'warning', (int) $this->db->query("SELECT COUNT(*) FROM price_schedules WHERE state='failed' AND applied_at > UTC_TIMESTAMP() - INTERVAL 7 DAY")->fetchColumn(), 'schedules');
            $add('checkoutStuck', 'warning', (int) $this->db->query("SELECT COUNT(*) FROM payment_orders WHERE state='creating' AND created_at < UTC_TIMESTAMP() - INTERVAL 1 HOUR")->fetchColumn(), 'sales');
        }
        if ($has('system.view')) {
            $maintenance = (new MaintenanceService($this->db))->status();
            if (in_array($maintenance['state'], ['active', 'scheduled'], true)) $add('maintenance' . ucfirst($maintenance['state']), $maintenance['state'] === 'active' ? 'critical' : 'info', 1, 'maintenance', ['date' => $maintenance['state'] === 'active' ? $maintenance['endsAt'] : $maintenance['startsAt']]);
        }
        if ($has('features.view')) $add('featureDowntime', 'warning', (int) $this->db->query('SELECT COUNT(DISTINCT feature_key) FROM feature_downtimes WHERE cancelled_at IS NULL AND starts_at<=UTC_TIMESTAMP() AND (ends_at IS NULL OR ends_at>UTC_TIMESTAMP())')->fetchColumn(), 'features');
        if ($has('operations.view')) {
            $add('schemaMissing', 'critical', count((new \ReGen\SchemaReadiness($this->db))->coreMissing()), 'health');
            $add('serverErrors', 'warning', (int) $this->db->query("SELECT COUNT(*) FROM audit_logs WHERE event_type IN ('user.action_failed','admin.action_failed') AND created_at > UTC_TIMESTAMP() - INTERVAL 1 DAY")->fetchColumn(), 'health');
        }
        $order = ['critical' => 0, 'warning' => 1, 'info' => 2];
        usort($attention, static fn(array $a, array $b): int => $order[$a['level']] <=> $order[$b['level']]);

        $period = self::period(['from' => (new \DateTimeImmutable('today', new \DateTimeZone('Asia/Kuala_Lumpur')))->modify('-13 days')->format('Y-m-d')]);
        $today = end($period['days']);
        $registrations = $this->daily("SELECT {day} AS day, COUNT(*) FROM users WHERE created_at>=? AND created_at<? GROUP BY day", 'created_at', $period);
        $active = $this->daily("SELECT {day} AS day, COUNT(DISTINCT actor_id) FROM audit_logs WHERE event_type='user.action_completed' AND created_at>=? AND created_at<? GROUP BY day", 'created_at', $period);
        $result = ['attention' => $attention, 'today' => ['registrations' => $registrations[$today] ?? 0, 'active' => $active[$today] ?? 0],
            'trends' => ['registrations' => $this->series($registrations, $period), 'active' => $this->series($active, $period)], 'period' => array_diff_key($period, ['start' => 1, 'end' => 1])];
        if ($has('pricing.view')) {
            $mode = self::mode();
            $revenue = $this->daily("SELECT {day} AS day, COALESCE(SUM(amount_minor-refunded_minor),0) FROM payment_orders WHERE state='paid' AND gateway_mode=" . $this->db->quote($mode) . " AND paid_at>=? AND paid_at<? GROUP BY day", 'paid_at', $period);
            $result['today']['revenueMinor'] = $revenue[$today] ?? 0;
            $result['trends']['revenue'] = $this->series($revenue, $period);
            $result['paymentMode'] = $mode;
        }
        if ($has('support.view')) {
            $opened = $this->daily("SELECT {day} AS day, COUNT(*) FROM support_tickets WHERE created_at>=? AND created_at<? GROUP BY day", 'created_at', $period);
            $result['today']['supportOpened'] = $opened[$today] ?? 0;
        }
        $ai = $this->daily("SELECT {day} AS day, COUNT(*) FROM audit_logs WHERE event_type='user.action_completed' AND created_at>=? AND created_at<? AND (" . implode(' OR ', array_intersect_key(self::ACTIONS, array_flip(['ai_assist', 'ai_refine', 'ai_cover_letter', 'ai_review']))) . ') GROUP BY day', 'created_at', $period);
        $result['today']['aiUses'] = $ai[$today] ?? 0;
        return $result;
    }

    public function report(string $kind, array $period, array $can): array
    {
        return match ($kind) {
            'growth' => $this->growth($period),
            'revenue' => in_array('pricing.view', $can, true) ? $this->revenue($period) : throw new \DomainException('Revenue needs access to Pricing.'),
            'usage' => $this->usage($period),
            'retention' => $this->retention($period),
            'care' => $this->care($period),
            default => throw new \DomainException('Choose a report.'),
        };
    }

    private function growth(array $p): array
    {
        $registrations = $this->daily("SELECT {day} AS day, COUNT(*) FROM users WHERE created_at>=? AND created_at<? GROUP BY day", 'created_at', $p);
        $active = $this->daily("SELECT {day} AS day, COUNT(DISTINCT actor_id) FROM audit_logs WHERE event_type='user.action_completed' AND created_at>=? AND created_at<? GROUP BY day", 'created_at', $p);
        $distinct = $this->db->prepare("SELECT COUNT(DISTINCT actor_id) FROM audit_logs WHERE event_type='user.action_completed' AND created_at>=? AND created_at<?");
        $distinct->execute([$p['start'], $p['end']]);
        // Funnel for people who registered in the period.
        $cohort = "FROM users u WHERE u.created_at>=? AND u.created_at<?";
        $steps = [
            'registered' => "SELECT COUNT(*) $cohort",
            'verified' => "SELECT COUNT(*) $cohort AND u.email_verified_at IS NOT NULL",
            'resume' => "SELECT COUNT(*) $cohort AND EXISTS(SELECT 1 FROM resumes r WHERE r.user_id=u.id)",
            'download' => "SELECT COUNT(*) $cohort AND EXISTS(SELECT 1 FROM audit_logs a WHERE a.event_type='user.action_completed' AND a.actor_type='user' AND a.actor_id=u.id AND " . str_replace('target_id', 'a.target_id', self::ACTIONS['pdf_download']) . ')',
            // Only payments in the current mode: test payments are not purchases.
            'paid' => "SELECT COUNT(*) $cohort AND EXISTS(SELECT 1 FROM payment_orders o WHERE o.user_id=u.id AND o.state='paid' AND o.gateway_mode=" . $this->db->quote(self::mode()) . ')',
        ];
        $funnel = [];
        foreach ($steps as $key => $sql) { $q = $this->db->prepare($sql); $q->execute([$p['start'], $p['end']]); $funnel[] = ['step' => $key, 'count' => (int) $q->fetchColumn()]; }
        $total = array_sum($registrations);
        return ['period' => $this->public($p), 'totals' => ['registrations' => $total, 'activeAccounts' => (int) $distinct->fetchColumn(),
            'averageDailyActive' => count($p['days']) ? round(array_sum($active) / count($p['days']), 1) : 0, 'verifiedShare' => $total ? round(100 * $funnel[1]['count'] / max(1, $funnel[0]['count'])) : 0],
            'daily' => array_map(fn(string $d): array => ['day' => $d, 'registrations' => $registrations[$d] ?? 0, 'active' => $active[$d] ?? 0], $p['days']),
            'funnel' => $funnel, 'trailLimited' => $this->trailLimited($p)];
    }

    private function revenue(array $p): array
    {
        $mode = self::mode();
        $where = "state='paid' AND gateway_mode=" . $this->db->quote($mode) . " AND currency='MYR' AND paid_at>=? AND paid_at<?";
        $daily = $this->db->prepare(str_replace('{day}', sprintf(self::DAY, 'paid_at'), "SELECT {day} AS day, COUNT(*) AS orders, SUM(amount_minor) AS gross, SUM(refunded_minor) AS refunded FROM payment_orders WHERE $where GROUP BY day"));
        $daily->execute([$p['start'], $p['end']]);
        $byDay = [];
        foreach ($daily->fetchAll() as $row) $byDay[$row['day']] = $row;
        $totals = $this->db->prepare("SELECT COUNT(*) AS orders, COALESCE(SUM(amount_minor),0) AS gross, COALESCE(SUM(refunded_minor),0) AS refunded, COALESCE(SUM(discount_minor),0) AS discount, SUM(promotion_id IS NOT NULL) AS promoted FROM payment_orders WHERE $where");
        $totals->execute([$p['start'], $p['end']]);
        $t = array_map('intval', $totals->fetch());
        $packages = $this->db->prepare("SELECT package_name AS name, COUNT(*) AS orders, SUM(amount_minor-refunded_minor) AS net FROM payment_orders WHERE $where GROUP BY package_name ORDER BY net DESC LIMIT 10");
        $packages->execute([$p['start'], $p['end']]);
        $promotions = $this->db->prepare("SELECT p.name, p.code, COUNT(*) AS orders, SUM(o.amount_minor-o.refunded_minor) AS net, SUM(o.discount_minor) AS discount FROM payment_orders o JOIN promotions p ON p.id=o.promotion_id WHERE " . str_replace(['state=', 'gateway_mode=', 'currency=', 'paid_at'], ['o.state=', 'o.gateway_mode=', 'o.currency=', 'o.paid_at'], $where) . ' GROUP BY p.id ORDER BY orders DESC LIMIT 10');
        $promotions->execute([$p['start'], $p['end']]);
        $buyers = $this->db->prepare("SELECT COUNT(DISTINCT user_id) FROM payment_orders WHERE $where");
        $buyers->execute([$p['start'], $p['end']]);
        $net = $t['gross'] - $t['refunded'];
        return ['period' => $this->public($p), 'mode' => $mode, 'totals' => ['orders' => $t['orders'], 'grossMinor' => $t['gross'], 'refundedMinor' => $t['refunded'], 'netMinor' => $net,
            'averageMinor' => $t['orders'] ? intdiv($net, $t['orders']) : 0, 'discountMinor' => $t['discount'], 'promotedOrders' => $t['promoted'], 'buyers' => (int) $buyers->fetchColumn()],
            'daily' => array_map(static fn(string $d): array => ['day' => $d, 'orders' => (int) ($byDay[$d]['orders'] ?? 0), 'netMinor' => (int) (($byDay[$d]['gross'] ?? 0) - ($byDay[$d]['refunded'] ?? 0))], $p['days']),
            'packages' => array_map(static fn(array $r): array => ['name' => $r['name'], 'orders' => (int) $r['orders'], 'netMinor' => (int) $r['net']], $packages->fetchAll()),
            'promotions' => array_map(static fn(array $r): array => ['name' => $r['name'], 'code' => $r['code'], 'orders' => (int) $r['orders'], 'netMinor' => (int) $r['net'], 'discountMinor' => (int) $r['discount']], $promotions->fetchAll())];
    }

    private function usage(array $p): array
    {
        $cases = [];
        foreach (self::ACTIONS as $key => $condition) $cases[] = "SUM($condition) AS `$key`";
        $q = $this->db->prepare('SELECT ' . sprintf(self::DAY, 'created_at') . ' AS day, ' . implode(', ', $cases) . " FROM audit_logs WHERE event_type='user.action_completed' AND created_at>=? AND created_at<? AND (" . implode(' OR ', self::ACTIONS) . ') GROUP BY day');
        $q->execute([$p['start'], $p['end']]);
        $byDay = [];
        foreach ($q->fetchAll() as $row) $byDay[$row['day']] = $row;
        $totals = array_fill_keys(array_keys(self::ACTIONS), 0);
        $daily = [];
        foreach ($p['days'] as $d) {
            $row = ['day' => $d];
            foreach (self::ACTIONS as $key => $_) { $row[$key] = (int) ($byDay[$d][$key] ?? 0); $totals[$key] += $row[$key]; }
            $row['ai'] = $row['ai_assist'] + $row['ai_refine'] + $row['ai_cover_letter'] + $row['ai_review'];
            $daily[] = $row;
        }
        // Documents created: counted from the documents themselves (some are created by the server, not a request).
        $resumes = $this->daily('SELECT {day} AS day, COUNT(*) FROM resumes WHERE created_at>=? AND created_at<? GROUP BY day', 'created_at', $p);
        $letters = $this->daily('SELECT {day} AS day, COUNT(*) FROM cover_letters WHERE created_at>=? AND created_at<? GROUP BY day', 'created_at', $p);
        foreach ($daily as &$row) { $row['resume_create'] = $resumes[$row['day']] ?? 0; $row['cover_letter_create'] = $letters[$row['day']] ?? 0; }
        unset($row);
        $totals['resume_create'] = array_sum($resumes);
        $totals['cover_letter_create'] = array_sum($letters);
        $templates = $this->db->prepare('SELECT template_id AS id, COUNT(*) AS selections FROM template_selection_events WHERE created_at>=? AND created_at<? GROUP BY template_id ORDER BY selections DESC LIMIT 10');
        $templates->execute([$p['start'], $p['end']]);
        $catalogue = array_column(\ReGen\TemplateCatalog::all(), 'name', 'id');
        $coin = $this->db->prepare('SELECT feature_key AS feature, COUNT(*) AS purchases, SUM(token_cost) AS coin FROM token_access_purchases WHERE created_at>=? AND created_at<? GROUP BY feature_key ORDER BY coin DESC LIMIT 10');
        $coin->execute([$p['start'], $p['end']]);
        $names = array_map(static fn(array $c): string => $c[0], \ReGen\FeaturePricing::CATALOGUE);
        return ['period' => $this->public($p), 'totals' => $totals + ['ai' => $totals['ai_assist'] + $totals['ai_refine'] + $totals['ai_cover_letter'] + $totals['ai_review']], 'daily' => $daily,
            'templates' => array_map(static fn(array $r): array => ['id' => $r['id'], 'name' => $catalogue[$r['id']] ?? $r['id'], 'selections' => (int) $r['selections']], $templates->fetchAll()),
            'coin' => array_map(static fn(array $r): array => ['feature' => $r['feature'], 'name' => str_starts_with($r['feature'], 'template:') ? ($catalogue[substr($r['feature'], 9)] ?? $r['feature']) : ($names[$r['feature']] ?? $r['feature']), 'purchases' => (int) $r['purchases'], 'coin' => (int) $r['coin']], $coin->fetchAll()),
            'trailLimited' => $this->trailLimited($p)];
    }

    /** Weekly cohorts by registration week (Monday start, Malaysia time): share active in each following week. */
    private function retention(array $p): array
    {
        $week = static fn(string $column): string => "FLOOR(DATEDIFF(DATE($column + INTERVAL 8 HOUR), '1970-01-05') / 7)";
        $users = $this->db->prepare('SELECT id, ' . $week('created_at') . ' AS wk FROM users WHERE created_at>=? AND created_at<?');
        $users->execute([$p['start'], $p['end']]);
        $cohorts = [];
        foreach ($users->fetchAll() as $u) $cohorts[(int) $u['wk']][] = (int) $u['id'];
        $active = [];
        if ($cohorts) {
            $q = $this->db->prepare("SELECT actor_id, " . $week('created_at') . " AS wk FROM audit_logs WHERE event_type='user.action_completed' AND actor_type='user' AND created_at>=? GROUP BY actor_id, wk");
            $q->execute([$p['start']]);
            foreach ($q->fetchAll() as $row) $active[(int) $row['actor_id']][(int) $row['wk']] = true;
        }
        $current = (int) floor((new \DateTimeImmutable('today', new \DateTimeZone('Asia/Kuala_Lumpur')))->diff(new \DateTimeImmutable('1970-01-05', new \DateTimeZone('Asia/Kuala_Lumpur')))->days / 7);
        ksort($cohorts);
        $rows = [];
        foreach ($cohorts as $wk => $ids) {
            $cells = [];
            for ($n = 1; $n <= 4; $n++) {
                if ($wk + $n > $current) { $cells[] = null; continue; } // That week has not happened yet.
                $cells[] = (int) round(100 * count(array_filter($ids, static fn(int $id): bool => isset($active[$id][$wk + $n]))) / count($ids));
            }
            $rows[] = ['week' => (new \DateTimeImmutable('1970-01-05'))->modify('+' . ($wk * 7) . ' days')->format('Y-m-d'), 'size' => count($ids), 'weeks' => $cells];
        }
        return ['period' => $this->public($p), 'cohorts' => $rows, 'trailLimited' => $this->trailLimited($p)];
    }

    private function care(array $p): array
    {
        $legacy = (new AdminReportRepository($this->db))->summary(['start' => $p['start'], 'end' => $p['end'], 'from' => $p['from'], 'to' => $p['to']]);
        $sla = (new SupportConfiguration($this->db))->get()['sla'];
        $q = $this->db->prepare('SELECT created_at, priority, status, first_response_at, resolved_at FROM support_tickets WHERE created_at>=? AND created_at<?');
        $q->execute([$p['start'], $p['end']]);
        $first = ['met' => 0, 'late' => 0]; $resolve = ['met' => 0, 'late' => 0]; $minutes = [];
        foreach ($q->fetchAll() as $t) {
            $s = SupportSla::state($t, $sla);
            if (in_array($s['first'], ['met', 'late'], true)) $first[$s['first']]++;
            if (in_array($s['resolve'], ['met', 'late'], true) && !in_array($t['status'], SupportSla::OPEN, true)) $resolve[$s['resolve']]++;
            if ($t['first_response_at']) $minutes[] = (strtotime($t['first_response_at'] . ' UTC') - strtotime($t['created_at'] . ' UTC')) / 60;
        }
        sort($minutes);
        $responses = $this->daily('SELECT {day} AS day, COUNT(*) FROM user_feedback WHERE created_at>=? AND created_at<? GROUP BY day', 'created_at', $p);
        $median = $minutes ? $minutes[intdiv(count($minutes), 2)] : null;
        return ['period' => $this->public($p), 'satisfaction' => array_map(static fn($v) => $v === null ? null : (float) $v, $legacy['satisfaction']), 'ratings' => $legacy['ratings'], 'areas' => $legacy['areas'],
            'daily' => array_map(static fn(string $d): array => ['day' => $d, 'responses' => $responses[$d] ?? 0], $p['days']),
            'support' => ['opened' => (int) $legacy['support']['opened'], 'unresolved' => (int) $legacy['support']['unresolved'], 'medianFirstReplyMinutes' => $median === null ? null : (int) round($median),
                'firstReplyMet' => $first['met'] + $first['late'] ? (int) round(100 * $first['met'] / ($first['met'] + $first['late'])) : null,
                'resolutionMet' => $resolve['met'] + $resolve['late'] ? (int) round(100 * $resolve['met'] / ($resolve['met'] + $resolve['late'])) : null]];
    }

    /** Landing page traffic and how many visitors registered. */
    public function traffic(array $p): array
    {
        $q = $this->db->prepare('SELECT day, page_views, visitors FROM landing_daily WHERE day>=? AND day<=?');
        $q->execute([$p['from'], $p['to']]);
        $views = [];
        foreach ($q->fetchAll() as $r) $views[$r['day']] = $r;
        $sources = [];
        try {
            $s = $this->db->prepare('SELECT source, medium, campaign, SUM(page_views) AS views, SUM(visitors) AS visitors FROM landing_source_daily WHERE day>=? AND day<=? GROUP BY source, medium, campaign ORDER BY visitors DESC, views DESC LIMIT 50');
            $s->execute([$p['from'], $p['to']]);
            $sources = array_map(static fn(array $r): array => ['source' => (string) $r['source'], 'medium' => (string) $r['medium'], 'campaign' => (string) $r['campaign'], 'views' => (int) $r['views'], 'visitors' => (int) $r['visitors']], $s->fetchAll());
        } catch (\Throwable) { /* Migration 043 not applied yet: show the totals without sources. */ }
        $registrations = $this->daily("SELECT {day} AS day, COUNT(*) FROM users WHERE created_at>=? AND created_at<? GROUP BY day", 'created_at', $p);
        $daily = array_map(static fn(string $d): array => ['day' => $d, 'views' => (int) ($views[$d]['page_views'] ?? 0), 'visitors' => (int) ($views[$d]['visitors'] ?? 0), 'registrations' => $registrations[$d] ?? 0], $p['days']);
        $visitors = array_sum(array_column($daily, 'visitors'));
        $reg = array_sum(array_column($daily, 'registrations'));
        return ['period' => $this->public($p), 'sources' => $sources, 'daily' => $daily, 'totals' => ['views' => array_sum(array_column($daily, 'views')), 'visitors' => $visitors, 'registrations' => $reg,
            'conversion' => $visitors ? round(100 * $reg / $visitors, 1) : null]];
    }

    /** Rows for CSV export. */
    public function exportRows(string $kind, array $period, array $can): array
    {
        $data = $kind === 'traffic' ? $this->traffic($period) : $this->report($kind, $period, $can);
        if ($kind === 'retention') return [['Week starting', 'Accounts', 'Week 1 %', 'Week 2 %', 'Week 3 %', 'Week 4 %'], array_map(static fn(array $r): array => [$r['week'], $r['size'], ...array_map(static fn($v) => $v ?? '', $r['weeks'])], $data['cohorts'])];
        $rows = $data['daily'];
        $headers = array_keys($rows[0] ?? ['day' => '']);
        return [$headers, array_map(static fn(array $r): array => array_values($r), $rows)];
    }

    private function daily(string $sql, string $column, array $p): array
    {
        $q = $this->db->prepare(str_replace('{day}', sprintf(self::DAY, $column), $sql));
        $q->execute([$p['start'], $p['end']]);
        return array_map('intval', $q->fetchAll(PDO::FETCH_KEY_PAIR));
    }

    private function series(array $byDay, array $p): array
    {
        return array_map(static fn(string $d): array => ['day' => $d, 'value' => $byDay[$d] ?? 0], $p['days']);
    }

    private function public(array $p): array
    {
        return ['from' => $p['from'], 'to' => $p['to']];
    }

    /** True when the period starts before the request trail's retention, so activity counts are incomplete. */
    private function trailLimited(array $p): bool
    {
        $days = (int) ((new \ReGen\AdminRepository($this->db))->settings()['requestTrailRetentionDays'] ?? 90);
        return strtotime($p['start'] . ' UTC') < time() - $days * 86400;
    }
}
