<?php
declare(strict_types=1);
namespace ReGen;

use PDO;
use ReGen\Admin\UserDirectory;

/**
 * Broadcasts (admin v3, phase A7): one message to many accounts, in the Notifications inbox and optionally by email.
 *
 * Each account gets the English or Malay version in its own language. A segment narrows the audience. Delivery is done
 * in batches by the notification worker; email still follows each account's preferences and the global email rules.
 */
final class EmailBroadcasts
{
    public const AUDIENCES = ['active', 'verified'];
    private const PAGE_SIZE = 15;

    public function __construct(private readonly PDO $db) {}

    /** How many accounts a broadcast reaches, and how many of them will also get an email. */
    public function estimate(string $audience, ?int $segmentId): array
    {
        if (!in_array($audience, self::AUDIENCES, true)) throw new \DomainException('Choose who receives it.');
        [$where, $params] = $this->audienceSql($audience, $segmentId);
        $count = $this->db->prepare("SELECT COUNT(*) FROM users u WHERE $where");
        $count->execute($params);
        // Announcement email needs a verified address and a saved opt-in, and the global rule must allow it.
        $email = 0;
        if ((new NotificationService($this->db))->policy()['announcement']) {
            $query = $this->db->prepare("SELECT COUNT(*) FROM users u JOIN notification_preferences p ON p.user_id=u.id
                WHERE $where AND u.email_verified_at IS NOT NULL AND p.announcement_email=1 AND p.consent_updated_at IS NOT NULL");
            $query->execute($params);
            $email = (int) $query->fetchColumn();
        }
        return ['recipients' => (int) $count->fetchColumn(), 'emails' => $email];
    }

    public function create(array $body, int $actorId): int
    {
        $title = Sanitizer::cleanText((string) ($body['title'] ?? ''), false, 180);
        $message = Sanitizer::cleanText((string) ($body['body'] ?? ''), true, 10000);
        if (mb_strlen($title) < 3 || mb_strlen($message) < 5) throw new \DomainException('Write a title and a message in English.');
        $titleMs = Sanitizer::cleanText((string) ($body['titleMs'] ?? ''), false, 180);
        $messageMs = Sanitizer::cleanText((string) ($body['bodyMs'] ?? ''), true, 10000);
        if (($titleMs === '') !== ($messageMs === '')) throw new \DomainException('Write both the Malay title and message, or leave both empty.');
        $audience = $body['audience'] ?? '';
        $segment = $body['segmentId'] ?? null;
        if ($segment !== null && !is_int($segment)) throw new \DomainException('Choose an existing segment, or everyone.');
        $estimate = $this->estimate(is_string($audience) ? $audience : '', $segment);
        if ($estimate['recipients'] === 0) throw new \DomainException('No accounts match this audience.');
        if (!is_bool($body['sendEmail'] ?? null)) throw new \DomainException('Choose whether to send email too.');
        $scheduled = Promotions::utc($body['scheduledAt'] ?? null);
        if ($scheduled !== null && (strtotime($scheduled . ' UTC') < time() + 60 || strtotime($scheduled . ' UTC') > time() + 90 * 86400)) throw new \DomainException('Choose a send time at least a minute from now and within 90 days.');
        if (($body['confirm'] ?? null) !== true) throw new \DomainException('Confirm the audience before sending.');
        $this->db->prepare('INSERT INTO notification_campaigns (title,body,title_ms,body_ms,audience,segment_id,send_email,scheduled_at,max_user_id,created_by) VALUES (?,?,?,?,?,?,?,?,(SELECT COALESCE(MAX(id),0) FROM users),?)')
            ->execute([$title, $message, $titleMs ?: null, $messageMs ?: null, $audience, $segment, (int) $body['sendEmail'], $scheduled, $actorId]);
        $id = (int) $this->db->lastInsertId();
        (new AuditLogger($this->db))->log('admin.broadcast_created', 'broadcast', $id, ['title' => $title, 'audience' => $audience, 'segment' => $segment,
            'email' => $body['sendEmail'], 'Malay version' => $titleMs !== '', 'scheduled for' => $scheduled, 'estimated recipients' => $estimate['recipients']], 'admin', $actorId);
        return $id;
    }

    /** Only a broadcast that has not started can be cancelled. */
    public function cancel(int $id, int $actorId): void
    {
        $update = $this->db->prepare("UPDATE notification_campaigns SET status='cancelled', cancelled_at=UTC_TIMESTAMP(), cancelled_by=? WHERE id=? AND status='queued' AND last_user_id=0 AND recipient_count=0");
        $update->execute([$actorId, $id]);
        if ($update->rowCount() !== 1) throw new ConcurrentUpdate('This broadcast has already started or finished, so it can no longer be cancelled.');
        (new AuditLogger($this->db))->log('admin.broadcast_cancelled', 'broadcast', $id, [], 'admin', $actorId);
    }

    /** History with delivery results per broadcast: inbox messages, read, and email outcome. */
    public function listing(int $page = 1): array
    {
        $total = (int) $this->db->query('SELECT COUNT(*) FROM notification_campaigns')->fetchColumn();
        $page = max(1, min($page, max(1, (int) ceil($total / self::PAGE_SIZE))));
        $rows = $this->db->query("SELECT c.*, CONCAT(a.first_name,' ',a.last_name) AS created_by_name FROM notification_campaigns c LEFT JOIN admins a ON a.id=c.created_by
            ORDER BY c.id DESC LIMIT " . self::PAGE_SIZE . ' OFFSET ' . (($page - 1) * self::PAGE_SIZE))->fetchAll();
        $segments = (new UserDirectory($this->db))->segmentNames();
        $items = [];
        foreach ($rows as $row) {
            $prefix = 'campaign:' . $row['id'] . ':%';
            $read = $this->db->prepare('SELECT COUNT(*) AS delivered, SUM(read_at IS NOT NULL) AS opened FROM user_notifications WHERE dedupe_key LIKE ?');
            $read->execute([$prefix]);
            $inbox = $read->fetch();
            $mail = $this->db->prepare('SELECT o.status, COUNT(*) FROM email_outbox o JOIN user_notifications n ON n.id=o.notification_id WHERE n.dedupe_key LIKE ? GROUP BY o.status');
            $mail->execute([$prefix]);
            $emails = array_map('intval', $mail->fetchAll(PDO::FETCH_KEY_PAIR));
            $items[] = ['id' => (int) $row['id'], 'title' => $row['title'], 'body' => $row['body'], 'titleMs' => $row['title_ms'], 'bodyMs' => $row['body_ms'],
                'audience' => $row['audience'], 'segmentName' => $row['segment_id'] === null ? null : ($segments[(int) $row['segment_id']] ?? null),
                'sendEmail' => (bool) $row['send_email'], 'state' => self::state($row), 'scheduledAt' => $row['scheduled_at'], 'createdAt' => $row['created_at'],
                'createdBy' => $row['created_by_name'], 'cancelledAt' => $row['cancelled_at'], 'recipients' => (int) $row['recipient_count'],
                'delivered' => (int) $inbox['delivered'], 'read' => (int) $inbox['opened'],
                'emails' => ['queued' => ($emails['pending'] ?? 0) + ($emails['sending'] ?? 0), 'accepted' => $emails['accepted'] ?? 0,
                    'failed' => ($emails['failed'] ?? 0) + ($emails['uncertain'] ?? 0), 'skipped' => $emails['skipped'] ?? 0]];
        }
        return ['items' => $items, 'total' => $total, 'page' => $page, 'pageSize' => self::PAGE_SIZE];
    }

    public static function state(array $row): string
    {
        if ($row['status'] === 'cancelled' || $row['status'] === 'completed') return $row['status'] === 'completed' ? 'sent' : 'cancelled';
        if ($row['scheduled_at'] !== null && strtotime($row['scheduled_at'] . ' UTC') > time()) return 'scheduled';
        return (int) $row['recipient_count'] > 0 || (int) $row['last_user_id'] > 0 ? 'sending' : 'queued';
    }

    /** Title and message in the account's language, falling back to English. */
    public static function textFor(array $campaign, ?string $language): array
    {
        return $language === 'ms' && !empty($campaign['title_ms']) ? [$campaign['title_ms'], $campaign['body_ms']] : [$campaign['title'], $campaign['body']];
    }

    /** @return array{0:string,1:list<mixed>} */
    private function audienceSql(string $audience, ?int $segmentId): array
    {
        $where = "u.account_status='active'" . ($audience === 'verified' ? ' AND u.email_verified_at IS NOT NULL' : '');
        if ($segmentId === null) return [$where, []];
        $read = $this->db->prepare('SELECT filters FROM user_segments WHERE id=?');
        $read->execute([$segmentId]);
        $filters = $read->fetchColumn();
        if ($filters === false) throw new \DomainException('Choose an existing segment, or everyone.');
        [$segment, $params] = (new UserDirectory($this->db))->condition(json_decode((string) $filters, true) ?: []);
        return [$where . ' AND ' . $segment, $params];
    }
}
