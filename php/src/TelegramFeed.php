<?php
declare(strict_types=1);

namespace ReGen;

use PDO;

/** Turns new database records into Telegram messages, and writes the daily report. Times are Malaysia time. */
final class TelegramFeed
{
    public const ZONE = 'Asia/Kuala_Lumpur';
    private const PER_RUN = 30;
    private const LOOKBACK = 3 * 86400; // A worker that was down for longer does not flood the group.

    private int $now = 0;
    private array $settings = [];

    public function __construct(private readonly PDO $db, private readonly TelegramNotifier $notifier) {}

    public static function localTime(?string $utc, string $format = 'D, j M Y, g:i A'): string
    {
        if (!$utc) return '–';
        return (new \DateTimeImmutable($utc, new \DateTimeZone('UTC')))->setTimezone(new \DateTimeZone(self::ZONE))->format($format);
    }

    public static function money(int $minor, string $currency = 'MYR'): string
    {
        return ($currency === 'MYR' ? 'RM' : $currency . ' ') . number_format($minor / 100, 2);
    }

    /** Queues messages for records created since each type was switched on. Returns how many were new. */
    public function collect(?int $now = null): int
    {
        $this->now = $now ?? time();
        $this->settings = $this->notifier->settings();
        if (!$this->settings['enabled']) return 0;
        $queued = 0;
        foreach (TelegramNotifier::EVENTS as $event) {
            $since = $this->settings['since'][$event] ?? null;
            if (!$this->settings['events'][$event] || $since === null) continue;
            $from = max($since, gmdate('Y-m-d H:i:s', $this->now - self::LOOKBACK));
            try {
                $queued += $event === 'report' ? $this->scheduledReport($since) : $this->{$event}($from);
            } catch (\PDOException $error) {
                // One unreadable table must not silence the other types.
                error_log('[Telegram] ' . $event . ' could not be read. ' . $error->getCode());
            }
        }
        return $queued;
    }

    private function registration(string $from): int
    {
        $rows = $this->fresh("SELECT u.id,u.first_name,u.last_name,u.email,u.created_at,u.email_verified_at,
            EXISTS(SELECT 1 FROM user_identities i WHERE i.user_id=u.id AND i.provider='google') AS google,
            (SELECT COUNT(*) FROM users t WHERE t.id<=u.id) AS total
            FROM users u WHERE u.created_at>=?", "CONCAT('user:',u.id)", 'u.id', [$from]);
        return $this->each($rows, 'registration', fn(array $r): array => ['user:' . $r['id'], [
            '👤 <b>New user registration</b>', '',
            ...$this->person($r, $r['id']),
            self::line('Registered', self::localTime($r['created_at'])),
            self::line('Sign-up method', $r['google'] ? 'Google' : 'Email and password'),
            self::line('Email verified', $r['email_verified_at'] ? 'Yes' : 'Not yet'), '',
            self::line('Total users', number_format((int) $r['total'])),
        ]]);
    }

    private function onboarding(string $from): int
    {
        $rows = $this->fresh('SELECT o.user_id,o.answered_at,o.outcome,u.first_name,u.last_name,u.email
            FROM user_onboarding o JOIN users u ON u.id=o.user_id WHERE o.answered_at>=?', "CONCAT('onboarding:',o.user_id)", 'o.answered_at', [$from]);
        $answers = $this->db->prepare('SELECT q.title_en,a.option_label,a.detail FROM user_onboarding_answers a
            JOIN onboarding_questions q ON q.id=a.question_id WHERE a.user_id=? ORDER BY q.sort_order,q.id');
        return $this->each($rows, 'onboarding', function (array $r) use ($answers): array {
            $answers->execute([$r['user_id']]);
            $lines = ['📝 <b>Onboarding answered</b>', '', ...$this->person($r, $r['user_id']),
                self::line('Answered', self::localTime($r['answered_at'])),
                self::line('Free package step', match ($r['outcome']) {
                    'claimed' => 'Claimed', 'no_offer' => 'No offer was open', 'declined' => 'Skipped', default => 'Waiting to claim',
                })];
            foreach ($answers->fetchAll() as $index => $answer) {
                array_push($lines, '', '<b>' . ($index + 1) . '. ' . self::safe($answer['title_en']) . '</b>',
                    self::safe($answer['option_label'] . ($answer['detail'] !== '' ? ': ' . $answer['detail'] : '')));
            }
            return ['onboarding:' . $r['user_id'], $lines];
        });
    }

    private function payment(string $from): int
    {
        $rows = $this->fresh("SELECT p.*,u.first_name,u.last_name,u.email FROM payment_orders p LEFT JOIN users u ON u.id=p.user_id
            WHERE p.state='paid' AND p.paid_at>=?", "CONCAT('paid:',p.reference)", 'p.paid_at', [$from]);
        return $this->each($rows, 'payment', fn(array $r): array => ['paid:' . $r['reference'], [
            '💰 <b>Package purchased' . self::testTag($r) . '</b>', '',
            self::line('Package', $r['package_name']),
            self::line('Amount paid', self::money((int) $r['amount_minor'], $r['currency'])),
            ...((int) $r['discount_minor'] > 0 ? [self::line('Discount given', self::money((int) $r['discount_minor'], $r['currency']))] : []), '',
            ...$this->person($r, $r['user_id']),
            self::line('Paid', self::localTime($r['paid_at'])),
            self::line('Reference', $r['reference']),
        ]]);
    }

    private function paymentFailed(string $from): int
    {
        $rows = $this->fresh("SELECT p.*,u.first_name,u.last_name,u.email FROM payment_orders p LEFT JOIN users u ON u.id=p.user_id
            WHERE p.state IN ('failed','unavailable') AND p.created_at>=?", "CONCAT('unpaid:',p.reference)", 'p.id', [$from]);
        return $this->each($rows, 'paymentFailed', fn(array $r): array => ['unpaid:' . $r['reference'], [
            '⚠️ <b>' . ($r['state'] === 'failed' ? 'Payment failed' : 'Checkout could not start') . self::testTag($r) . '</b>', '',
            self::line('Package', $r['package_name']),
            self::line('Amount', self::money((int) $r['amount_minor'], $r['currency'])), '',
            ...$this->person($r, $r['user_id']),
            self::line('Checkout started', self::localTime($r['created_at'])),
            self::line('Reference', $r['reference']),
        ]]);
    }

    private function refund(string $from): int
    {
        // Refunds have no date column; existing ones are marked handled when this type is switched on.
        $rows = $this->fresh('SELECT p.*,u.first_name,u.last_name,u.email FROM payment_orders p LEFT JOIN users u ON u.id=p.user_id
            WHERE p.refunded_minor>0', "CONCAT('refund:',p.reference,':',p.refunded_minor)", 'p.id', []);
        return $this->each($rows, 'refund', fn(array $r): array => ['refund:' . $r['reference'] . ':' . $r['refunded_minor'], [
            '↩️ <b>Payment refunded' . self::testTag($r) . '</b>', '',
            self::line('Package', $r['package_name']),
            self::line('Refunded so far', self::money((int) $r['refunded_minor'], $r['currency']) . ' of ' . self::money((int) $r['amount_minor'], $r['currency'])), '',
            ...$this->person($r, $r['user_id']),
            self::line('Reference', $r['reference']),
        ]]);
    }

    private function claim(string $from): int
    {
        $rows = $this->fresh('SELECT c.id,c.user_id,c.created_at,k.name,k.claim_limit,u.first_name,u.last_name,u.email,
            (SELECT COUNT(*) FROM package_claims n WHERE n.package_id=c.package_id AND n.id<=c.id) AS used
            FROM package_claims c JOIN token_packages k ON k.id=c.package_id LEFT JOIN users u ON u.id=c.user_id WHERE c.created_at>=?',
            "CONCAT('claim:',c.id)", 'c.id', [$from]);
        return $this->each($rows, 'claim', fn(array $r): array => ['claim:' . $r['id'], [
            '🎁 <b>Free package claimed</b>', '',
            self::line('Package', $r['name']),
            self::line('Claims used', number_format((int) $r['used']) . ($r['claim_limit'] ? ' of ' . number_format((int) $r['claim_limit']) : '')), '',
            ...$this->person($r, $r['user_id']),
            self::line('Claimed', self::localTime($r['created_at'])),
        ]]);
    }

    private function ticket(string $from): int
    {
        $rows = $this->fresh('SELECT t.id,t.user_id,t.subject,t.category,t.priority,t.created_at,u.first_name,u.last_name,u.email
            FROM support_tickets t JOIN users u ON u.id=t.user_id WHERE t.created_at>=?', "CONCAT('ticket:',t.id)", 't.id', [$from]);
        return $this->each($rows, 'ticket', fn(array $r): array => ['ticket:' . $r['id'], [
            '🎫 <b>New support ticket #' . (int) $r['id'] . '</b>', '',
            self::line('Subject', $r['subject']),
            self::line('Category', self::words($r['category'])),
            self::line('Priority', self::words($r['priority'])), '',
            ...$this->person($r, $r['user_id']),
            self::line('Opened', self::localTime($r['created_at'])),
            ...self::adminLink('support'),
        ]]);
    }

    private function ticketReply(string $from): int
    {
        // The first message belongs to the new ticket itself.
        $rows = $this->fresh("SELECT m.id,m.created_at,t.id AS ticket_id,t.user_id,t.subject,u.first_name,u.last_name,u.email
            FROM support_messages m JOIN support_tickets t ON t.id=m.ticket_id JOIN users u ON u.id=t.user_id
            WHERE m.author_type='user' AND m.created_at>=? AND EXISTS(SELECT 1 FROM support_messages f WHERE f.ticket_id=m.ticket_id AND f.id<m.id)",
            "CONCAT('reply:',m.id)", 'm.id', [$from]);
        return $this->each($rows, 'ticketReply', fn(array $r): array => ['reply:' . $r['id'], [
            '💬 <b>New reply on ticket #' . (int) $r['ticket_id'] . '</b>', '',
            self::line('Subject', $r['subject']), '',
            ...$this->person($r, $r['user_id']),
            self::line('Replied', self::localTime($r['created_at'])),
            ...self::adminLink('support'),
        ]]);
    }

    /** Security monitor records: application failures, delivery problems and repeated sign-in failures. */
    private function error(string $from): int
    {
        $rows = $this->fresh('SELECT s.id,s.severity,s.title,s.details,s.created_at FROM security_incidents s WHERE s.created_at>=?'
            . ($this->settings['errorLevel'] === 'high' ? " AND s.severity IN ('high','critical')" : ''), "CONCAT('incident:',s.id)", 's.id', [$from]);
        return $this->each($rows, 'error', fn(array $r): array => ['incident:' . $r['id'], [
            '🚨 <b>System issue: ' . self::safe($r['title']) . '</b>', '',
            self::line('Severity', self::words($r['severity'])),
            self::line('Recorded', self::localTime($r['created_at'])), '',
            self::safe($r['details']),
            ...self::adminLink('security'),
        ]]);
    }

    /** The latest report time that has passed: tonight's, or last night's if the worker missed it. */
    private function scheduledReport(string $since): int
    {
        $local = (new \DateTimeImmutable('@' . $this->now))->setTimezone(new \DateTimeZone(self::ZONE));
        [$hour, $minute] = array_map('intval', explode(':', $this->settings['reportTime']));
        $due = $local->setTime($hour, $minute);
        if ($due > $local) $due = $due->modify('-1 day');
        if ($due->getTimestamp() < strtotime($since . ' UTC')) return 0;
        $date = $due->format('Y-m-d');
        $exists = $this->db->prepare('SELECT 1 FROM telegram_outbox WHERE dedupe_key=?');
        $exists->execute(['report:' . $date]);
        if ($exists->fetchColumn()) return 0;
        return (int) $this->notifier->queue('report', 'report:' . $date, $this->report($date, $this->now));
    }

    /** @return list<string> the figures for one Malaysian calendar day, up to $now. */
    public function report(string $date, ?int $now = null): array
    {
        $now ??= time();
        $day = new \DateTimeImmutable($date . ' 00:00:00', new \DateTimeZone(self::ZONE));
        $utc = static fn(\DateTimeImmutable $at): string => gmdate('Y-m-d H:i:s', $at->getTimestamp());
        $end = $day->modify('+1 day')->getTimestamp();
        $complete = $now >= $end;
        $today = [$utc($day), gmdate('Y-m-d H:i:s', $complete ? $end : $now + 1)];
        $before = [$utc($day->modify('-1 day')), $utc($day)];
        $month = [$utc($day->modify('first day of this month')), $today[1]];
        $query = function (string $sql, array $values = []): \PDOStatement {
            $statement = $this->db->prepare($sql);
            $statement->execute($values);
            return $statement;
        };
        $count = static fn(string $sql, array $values = []): int => (int) $query($sql, $values)->fetchColumn();
        $new = static fn(string $table, array $range, string $column = 'created_at', string $extra = ''): int =>
            $count('SELECT COUNT(*) FROM ' . $table . ' WHERE ' . $column . '>=? AND ' . $column . '<?' . $extra, $range);
        $sales = static fn(array $range): array => array_map('intval', $query("SELECT COUNT(*) AS orders,COALESCE(SUM(amount_minor),0) AS gross,
            COALESCE(SUM(refunded_minor),0) AS refunded FROM payment_orders WHERE state='paid' AND gateway_mode='live' AND paid_at>=? AND paid_at<?", $range)->fetch());
        $n = static fn(int $value): string => number_format($value);
        $versus = static fn(string $value, string $previous): string => $value . ' (previous day ' . $previous . ')';
        [$paid, $earlier, $monthly] = [$sales($today), $sales($before), $sales($month)];
        $until = $complete ? '11:59 PM' : (new \DateTimeImmutable('@' . $now))->setTimezone($day->getTimezone())->format('g:i A');

        $lines = [
            '📊 <b>Kerjayaku daily report</b>',
            '<b>' . $day->format('l, j F Y') . '</b>',
            'Period: 12:00 AM to ' . $until . ' (Malaysia time)', '',
            '👥 <b>Users</b>',
            self::line('New users', $versus($n($new('users', $today)), $n($new('users', $before)))),
            self::line('New and verified', $n($new('users', $today, 'created_at', ' AND email_verified_at IS NOT NULL'))),
            self::line('Signed in', $n($count("SELECT COUNT(DISTINCT target_id) FROM audit_logs WHERE event_type IN ('auth.login_success','auth.google_login_success') AND created_at>=? AND created_at<?", $today))),
            self::line('Onboarding answered', $n($new('user_onboarding', $today, 'answered_at'))),
            self::line('Total users', $n($count('SELECT COUNT(*) FROM users WHERE created_at<?', [$today[1]]))), '',
            '💰 <b>Sales (live payments)</b>',
            self::line('Paid transactions', $versus($n($paid['orders']), $n($earlier['orders']))),
            self::line('Sales', $versus(self::money($paid['gross']), self::money($earlier['gross']))),
            self::line('Refunded on these sales', self::money($paid['refunded'])),
        ];
        foreach ($query("SELECT package_name AS name,COUNT(*) AS orders,SUM(amount_minor) AS gross FROM payment_orders
            WHERE state='paid' AND gateway_mode='live' AND paid_at>=? AND paid_at<? GROUP BY package_name ORDER BY gross DESC LIMIT 5", $today)->fetchAll() as $row) {
            $lines[] = '  • ' . self::safe($row['name']) . ': ' . $n((int) $row['orders']) . ' · ' . self::money((int) $row['gross']);
        }
        array_push($lines,
            self::line('Failed or unavailable checkouts', $n($new('payment_orders', $today, 'created_at', " AND gateway_mode='live' AND state IN ('failed','unavailable')"))),
            self::line('Month to date', $n($monthly['orders']) . ' paid · ' . self::money($monthly['gross']) . ' · refunded ' . self::money($monthly['refunded'])));
        $test = $new('payment_orders', $today, 'paid_at', " AND state='paid' AND gateway_mode='sandbox'");
        if ($test) $lines[] = self::line('Test payments (not counted)', $n($test));
        array_push($lines, '', '🎁 <b>Free packages</b>',
            self::line('Claimed', $versus($n($new('package_claims', $today)), $n($new('package_claims', $before)))));
        foreach ($query('SELECT k.name,COUNT(*) AS claims FROM package_claims c JOIN token_packages k ON k.id=c.package_id
            WHERE c.created_at>=? AND c.created_at<? GROUP BY k.id,k.name ORDER BY claims DESC LIMIT 5', $today)->fetchAll() as $row) {
            $lines[] = '  • ' . self::safe($row['name']) . ': ' . $n((int) $row['claims']);
        }
        array_push($lines,
            self::line('All-time claims', $n($count('SELECT COUNT(*) FROM package_claims WHERE created_at<?', [$today[1]]))), '',
            '📄 <b>Documents</b>',
            self::line('New resumes', $n($new('resumes', $today))),
            self::line('New cover letters', $n($new('cover_letters', $today))), '',
            '🎫 <b>Support and feedback</b>',
            self::line('New tickets', $n($new('support_tickets', $today))),
            self::line('Resolved', $n($new('support_tickets', $today, 'resolved_at'))),
            self::line('Waiting for your team now', $n($count("SELECT COUNT(*) FROM support_tickets WHERE status IN ('open','in_progress')"))),
            self::line('New feedback', $n($new('user_feedback', $today))), '',
            '🛠 <b>System</b>',
            self::line('Issues recorded', $n($new('security_incidents', $today))),
            self::line('Issues still open now', $n($count("SELECT COUNT(*) FROM security_incidents WHERE status<>'resolved'"))),
            self::line('Emails needing attention', $n($count("SELECT COUNT(*) FROM email_outbox WHERE status IN ('failed','uncertain')"))));
        return $lines;
    }

    /** Rows not announced yet, oldest first. $key is the SQL form of the row's dedupe key. */
    private function fresh(string $sql, string $key, string $order, array $values): array
    {
        $query = $this->db->prepare($sql . ' AND NOT EXISTS(SELECT 1 FROM telegram_outbox sent WHERE sent.dedupe_key=' . $key . ') ORDER BY ' . $order . ' LIMIT ' . self::PER_RUN);
        $query->execute($values);
        return $query->fetchAll();
    }

    private function each(array $rows, string $event, callable $message): int
    {
        $queued = 0;
        foreach ($rows as $row) {
            [$key, $lines] = $message($row);
            $queued += (int) $this->notifier->queue($event, $key, $lines);
        }
        return $queued;
    }

    private function person(array $row, int|string|null $id): array
    {
        $name = trim(($row['first_name'] ?? '') . ' ' . ($row['last_name'] ?? ''));
        return [self::line('Name', $name !== '' ? $name : 'Deleted account'), self::line('User ID', $id === null ? '–' : '#' . $id),
            ...($this->settings['includeEmail'] && !empty($row['email']) ? [self::line('Email', $row['email'])] : [])];
    }

    private static function line(string $label, string $value): string
    {
        return '<b>' . $label . ':</b> ' . self::safe($value);
    }

    private static function safe(string $value): string
    {
        return htmlspecialchars(mb_substr($value, 0, 600), ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private static function words(string $value): string
    {
        return ucfirst(str_replace('_', ' ', $value));
    }

    private static function testTag(array $order): string
    {
        return $order['gateway_mode'] === 'sandbox' ? ' (TEST)' : '';
    }

    private static function adminLink(string $view): array
    {
        $base = (string) (Config::get('app.admin_url') ?: Config::get('app.url', ''));
        return str_starts_with($base, 'https://') ? ['', self::safe(rtrim($base, '/') . '/admin/' . $view)] : [];
    }
}
