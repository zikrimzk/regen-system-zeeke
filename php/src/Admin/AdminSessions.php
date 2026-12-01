<?php
declare(strict_types=1);

namespace ReGen\Admin;

use PDO;
use ReGen\AuditLogger;
use ReGen\RateLimiter;

/**
 * Server-side record of each administrator sign-in. The browser session holds a random key whose hash
 * must match an unrevoked row on every request, so revoking a row ends that session immediately.
 */
final class AdminSessions
{
    public function __construct(private readonly PDO $db) {}

    public function start(int $adminId, string $key, string $userAgent): void
    {
        $this->db->prepare('INSERT INTO admin_sessions (admin_id, key_hash, ip_hash, user_agent, created_at, last_seen_at) VALUES (?, ?, ?, ?, UTC_TIMESTAMP(), UTC_TIMESTAMP())')
            ->execute([$adminId, hash('sha256', $key), hash('sha256', RateLimiter::clientIdentity()), mb_substr($userAgent, 0, 255)]);
    }

    /** True while the row is unrevoked; refreshes last_seen at most once a minute. */
    public function active(int $adminId, string $key): bool
    {
        $query = $this->db->prepare('SELECT id, last_seen_at FROM admin_sessions WHERE admin_id = ? AND key_hash = ? AND revoked_at IS NULL');
        $query->execute([$adminId, hash('sha256', $key)]);
        $row = $query->fetch();
        if (!$row) return false;
        if (strtotime($row['last_seen_at'] . ' UTC') < time() - 60) {
            $this->db->prepare('UPDATE admin_sessions SET last_seen_at = UTC_TIMESTAMP() WHERE id = ?')->execute([$row['id']]);
        }
        return true;
    }

    /** @return list<array<string,mixed>> */
    public function list(int $adminId, ?string $currentKey = null): array
    {
        $query = $this->db->prepare("SELECT id, key_hash, user_agent, created_at, last_seen_at FROM admin_sessions
            WHERE admin_id = ? AND revoked_at IS NULL AND last_seen_at > UTC_TIMESTAMP() - INTERVAL 1 DAY ORDER BY last_seen_at DESC LIMIT 20");
        $query->execute([$adminId]);
        $current = $currentKey === null ? null : hash('sha256', $currentKey);
        return array_map(static fn(array $row): array => [
            'id' => (int) $row['id'], 'device' => self::device((string) $row['user_agent']),
            'createdAt' => $row['created_at'], 'lastSeenAt' => $row['last_seen_at'], 'current' => $row['key_hash'] === $current,
        ], $query->fetchAll());
    }

    public function revoke(int $sessionId, int $adminId, int $actorId, string $reason): bool
    {
        $update = $this->db->prepare('UPDATE admin_sessions SET revoked_at = UTC_TIMESTAMP(), revoked_reason = ? WHERE id = ? AND admin_id = ? AND revoked_at IS NULL');
        $update->execute([$reason, $sessionId, $adminId]);
        $done = $update->rowCount() === 1;
        if ($done) (new AuditLogger($this->db))->log('admin.session_revoked', 'admin', $adminId, ['sessionId' => $sessionId, 'reason' => $reason], 'admin', $actorId);
        return $done;
    }

    public function revokeAll(int $adminId, string $reason, ?string $exceptKey = null): int
    {
        $sql = 'UPDATE admin_sessions SET revoked_at = UTC_TIMESTAMP(), revoked_reason = ? WHERE admin_id = ? AND revoked_at IS NULL';
        $params = [$reason, $adminId];
        if ($exceptKey !== null) { $sql .= ' AND key_hash <> ?'; $params[] = hash('sha256', $exceptKey); }
        $update = $this->db->prepare($sql);
        $update->execute($params);
        return $update->rowCount();
    }

    public function end(string $key, string $reason = 'signed_out'): void
    {
        $this->db->prepare('UPDATE admin_sessions SET revoked_at = UTC_TIMESTAMP(), revoked_reason = ? WHERE key_hash = ? AND revoked_at IS NULL')
            ->execute([$reason, hash('sha256', $key)]);
    }

    /** A short, non-identifying description such as "Chrome on Windows". */
    public static function device(string $agent): string
    {
        $browser = match (true) {
            str_contains($agent, 'Edg/') => 'Edge', str_contains($agent, 'OPR/') => 'Opera',
            str_contains($agent, 'Firefox/') => 'Firefox', str_contains($agent, 'Chrome/') => 'Chrome',
            str_contains($agent, 'Safari/') => 'Safari', default => 'Browser',
        };
        $system = match (true) {
            str_contains($agent, 'Windows') => 'Windows', str_contains($agent, 'iPhone') || str_contains($agent, 'iPad') => 'iOS',
            str_contains($agent, 'Android') => 'Android', str_contains($agent, 'Mac OS') => 'macOS',
            str_contains($agent, 'Linux') => 'Linux', default => 'unknown system',
        };
        return $browser . ' on ' . $system;
    }

    /**
     * Allowlist entries are single IPv4/IPv6 addresses or CIDR ranges, comma or newline separated.
     * An empty list allows any network.
     */
    public static function networkAllowed(?string $allowlist, string $ip): bool
    {
        $entries = self::parseNetworks($allowlist);
        if ($entries === []) return true;
        $address = @inet_pton($ip);
        if ($address === false) return false;
        foreach ($entries as $entry) {
            [$network, $bits] = str_contains($entry, '/') ? explode('/', $entry, 2) : [$entry, null];
            $base = @inet_pton($network);
            if ($base === false || strlen($base) !== strlen($address)) continue;
            $bits = $bits === null ? strlen($base) * 8 : (int) $bits;
            $bytes = intdiv($bits, 8);
            if (substr($base, 0, $bytes) !== substr($address, 0, $bytes)) continue;
            $rest = $bits % 8;
            if ($rest === 0) return true;
            $mask = (0xff << (8 - $rest)) & 0xff;
            if ((ord($base[$bytes]) & $mask) === (ord($address[$bytes]) & $mask)) return true;
        }
        return false;
    }

    /** @return list<string> */
    public static function parseNetworks(?string $allowlist): array
    {
        $entries = array_values(array_filter(array_map('trim', preg_split('/[\s,]+/', (string) $allowlist) ?: [])));
        foreach ($entries as $entry) {
            [$network, $bits] = str_contains($entry, '/') ? explode('/', $entry, 2) : [$entry, null];
            $base = @inet_pton($network);
            $max = $base === false ? 0 : strlen($base) * 8;
            if ($base === false || ($bits !== null && (!ctype_digit($bits) || (int) $bits > $max || (int) $bits < ($max === 32 ? 8 : 16)))) {
                throw new \DomainException('Use IP addresses or ranges such as 203.0.113.10 or 203.0.113.0/24.');
            }
        }
        return $entries;
    }
}
