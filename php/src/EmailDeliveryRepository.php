<?php
declare(strict_types=1);

namespace ReGen;

use PDO;
use Throwable;

final class EmailDeliveryRepository
{
    public function __construct(private readonly PDO $db)
    {
    }

    public function record(string $purpose, string $recipient, string $transport, bool $delivered): void
    {
        try {
            $statement = $this->db->prepare(
                'INSERT INTO email_delivery_logs
                    (purpose, recipient_hash, recipient_mask, transport, status, request_id)
                 VALUES (?, ?, ?, ?, ?, ?)'
            );
            $statement->execute([
                mb_substr($purpose, 0, 50),
                hash('sha256', mb_strtolower(trim($recipient))),
                self::mask($recipient),
                mb_substr($transport, 0, 20),
                $delivered ? 'accepted' : 'failed',
                mb_substr((string) ($_SERVER['REGEN_REQUEST_ID'] ?? ''), 0, 40) ?: null,
            ]);
        } catch (Throwable $error) {
            error_log('[Email Delivery Log Error] ' . $error::class);
        }
    }

    /** @return list<array<string,mixed>> */
    public function recent(int $limit = 50): array
    {
        $statement = $this->db->query(
            'SELECT id, purpose, recipient_mask, transport, status, request_id, created_at
             FROM email_delivery_logs ORDER BY id DESC LIMIT ' . max(1, min(200, $limit))
        );
        return $statement->fetchAll() ?: [];
    }

    /**
     * A7: filtered, paged delivery history. An exact address is matched by its hash, so addresses are never stored or
     * searched in plain text. Dates are Malaysia calendar days.
     */
    public function search(array $input, int $page = 1, int $pageSize = 25): array
    {
        $where = ['1=1'];
        $params = [];
        $purpose = is_string($input['purpose'] ?? null) && preg_match('/^[a-z_]{2,50}$/D', $input['purpose']) ? $input['purpose'] : null;
        if ($purpose !== null) { $where[] = 'purpose = ?'; $params[] = $purpose; }
        $status = in_array($input['status'] ?? '', ['accepted', 'failed'], true) ? $input['status'] : null;
        if ($status !== null) { $where[] = 'status = ?'; $params[] = $status; }
        $zone = new \DateTimeZone('Asia/Kuala_Lumpur');
        foreach (['from' => '>=', 'to' => '<'] as $key => $operator) {
            $day = $input[$key] ?? null;
            if (!is_string($day) || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $day) || !checkdate((int) substr($day, 5, 2), (int) substr($day, 8, 2), (int) substr($day, 0, 4))) continue;
            $start = new \DateTimeImmutable($day . ' 00:00:00', $zone);
            if ($key === 'to') $start = $start->modify('+1 day');
            $where[] = "created_at $operator ?";
            $params[] = $start->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        }
        $email = is_string($input['email'] ?? null) ? trim($input['email']) : '';
        if ($email !== '') {
            if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) throw new \DomainException('Enter a full email address to find its deliveries.');
            $where[] = 'recipient_hash = ?';
            $params[] = hash('sha256', mb_strtolower($email));
        }
        $sql = implode(' AND ', $where);
        $count = $this->db->prepare("SELECT COUNT(*) FROM email_delivery_logs WHERE $sql");
        $count->execute($params);
        $total = (int) $count->fetchColumn();
        $page = max(1, min($page, max(1, (int) ceil($total / $pageSize))));
        $rows = $this->db->prepare("SELECT id, purpose, recipient_mask, transport, status, created_at FROM email_delivery_logs WHERE $sql ORDER BY id DESC LIMIT $pageSize OFFSET " . (($page - 1) * $pageSize));
        $rows->execute($params);
        $day = $this->db->query("SELECT status, COUNT(*) FROM email_delivery_logs WHERE created_at >= UTC_TIMESTAMP() - INTERVAL 1 DAY GROUP BY status")->fetchAll(\PDO::FETCH_KEY_PAIR);
        return ['items' => $rows->fetchAll(), 'total' => $total, 'page' => $page, 'pageSize' => $pageSize,
            'purposes' => $this->db->query('SELECT DISTINCT purpose FROM email_delivery_logs ORDER BY purpose')->fetchAll(\PDO::FETCH_COLUMN),
            'lastDay' => ['accepted' => (int) ($day['accepted'] ?? 0), 'failed' => (int) ($day['failed'] ?? 0)]];
    }

    /** Masked address for display. */
    public static function masked(string $email): string
    {
        return self::mask($email);
    }

    private static function mask(string $email): string
    {
        $email = mb_strtolower(trim($email));
        if (!str_contains($email, '@')) return 'invalid';
        [$local, $domain] = explode('@', $email, 2);
        return mb_substr($local, 0, 1) . str_repeat('*', min(6, max(2, mb_strlen($local) - 1))) . '@' . $domain;
    }
}
