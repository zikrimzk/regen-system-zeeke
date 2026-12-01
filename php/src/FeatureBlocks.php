<?php
declare(strict_types=1);
namespace ReGen;

use PDO;

/**
 * Per-user feature blocks (admin v3, phase A5). A block turns one feature off for one account,
 * whatever packages or Coin the account has. Mochi has its own per-account switch, so it is not listed here.
 */
final class FeatureBlocks
{
    public const EXCLUDED = ['mochi_coach', 'mochi_play', 'mochi_chat'];

    public function __construct(private readonly PDO $db) {}

    public static function blockable(): array
    {
        return array_values(array_diff(array_keys(FeaturePricing::CATALOGUE), self::EXCLUDED));
    }

    /** @return list<string> */
    public function keys(int $userId): array
    {
        try {
            $q = $this->db->prepare('SELECT feature_key FROM user_feature_blocks WHERE user_id=? AND (expires_at IS NULL OR expires_at>UTC_TIMESTAMP())');
            $q->execute([$userId]);
            return $q->fetchAll(PDO::FETCH_COLUMN);
        } catch (\PDOException) {
            return []; // Before migration 035 no account has blocks.
        }
    }

    /** @return list<array> */
    public function list(int $userId): array
    {
        $q = $this->db->prepare("SELECT b.feature_key, b.reason, b.expires_at, b.created_at, CONCAT(a.first_name,' ',a.last_name) AS created_by_name
            FROM user_feature_blocks b LEFT JOIN admins a ON a.id=b.created_by WHERE b.user_id=? AND (b.expires_at IS NULL OR b.expires_at>UTC_TIMESTAMP()) ORDER BY b.created_at DESC");
        $q->execute([$userId]);
        return array_map(static fn(array $row): array => ['key' => $row['feature_key'], 'name' => FeaturePricing::CATALOGUE[$row['feature_key']][0] ?? $row['feature_key'],
            'reason' => $row['reason'], 'expiresAt' => $row['expires_at'], 'createdAt' => $row['created_at'], 'createdBy' => $row['created_by_name']], $q->fetchAll());
    }

    public function block(int $userId, array $body, int $actorId): void
    {
        $key = (string) ($body['feature'] ?? '');
        if (!in_array($key, self::blockable(), true)) throw new \DomainException('Choose a feature that can be turned off for one account.');
        $reason = Sanitizer::cleanText((string) ($body['reason'] ?? ''), false, 300);
        if (mb_strlen($reason) < 5) throw new \DomainException('Explain why the feature is turned off, in at least 5 characters.');
        $days = $body['days'] ?? null;
        if ($days !== null && (!is_int($days) || $days < 1 || $days > 3650)) throw new \DomainException('Choose 1 to 3,650 days, or leave it until removed.');
        $expires = $days === null ? null : gmdate('Y-m-d H:i:s', time() + $days * 86400);
        $exists = $this->db->prepare('SELECT id FROM users WHERE id=?');
        $exists->execute([$userId]);
        if (!$exists->fetchColumn()) throw new \OutOfBoundsException('User not found.');
        $this->db->prepare('INSERT INTO user_feature_blocks (user_id,feature_key,reason,expires_at,created_by) VALUES (?,?,?,?,?)
            ON DUPLICATE KEY UPDATE reason=VALUES(reason),expires_at=VALUES(expires_at),created_by=VALUES(created_by),created_at=UTC_TIMESTAMP()')
            ->execute([$userId, $key, $reason, $expires, $actorId]);
        (new AuditLogger($this->db))->log('admin.feature_blocked', 'user', $userId, ['feature' => $key, 'reason' => $reason, 'until' => $expires], 'admin', $actorId);
        (new RealtimeEvents($this->db))->publish('pricing', 'user', $userId);
    }

    public function unblock(int $userId, string $key, int $actorId): void
    {
        $q = $this->db->prepare('DELETE FROM user_feature_blocks WHERE user_id=? AND feature_key=?');
        $q->execute([$userId, $key]);
        if ($q->rowCount() !== 1) throw new \DomainException('This feature is not turned off for the account.');
        (new AuditLogger($this->db))->log('admin.feature_unblocked', 'user', $userId, ['feature' => $key], 'admin', $actorId);
        (new RealtimeEvents($this->db))->publish('pricing', 'user', $userId);
    }
}
