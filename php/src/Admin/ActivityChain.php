<?php
declare(strict_types=1);

namespace ReGen\Admin;

use PDO;
use ReGen\Storage;

/**
 * Tamper evidence for the activity log. Each activity entry stores the previous entry's hash and
 * HMAC-SHA256(key, previous hash + its own content). The key lives in protected storage, outside the
 * database, so editing, inserting or deleting an entry in the middle of the log is detectable.
 * Request-trail rows are not chained.
 */
final class ActivityChain
{
    public const GENESIS = '0000000000000000000000000000000000000000000000000000000000000000';

    public static function hash(string $previous, array $row, string $key): string
    {
        return hash_hmac('sha256', $previous . "\n" . self::canonical($row), $key);
    }

    /** Stable text for a row, independent of how MySQL reorders or spaces the stored JSON. */
    public static function canonical(array $row): string
    {
        $metadata = $row['metadata'] ?? null;
        $metadata = is_string($metadata) ? json_decode($metadata, true) : $metadata;
        return json_encode([
            (string) $row['created_at'], (string) $row['actor_type'], $row['actor_id'] === null ? null : (int) $row['actor_id'],
            (string) $row['event_type'], $row['target_type'] === null ? null : (string) $row['target_type'],
            $row['target_id'] === null ? null : (string) $row['target_id'], (string) $row['ip_hash'],
            self::sortKeys($metadata), $row['request_id'] === null ? null : (string) $row['request_id'],
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR);
    }

    private static function sortKeys(mixed $value): mixed
    {
        if (!is_array($value)) return $value;
        if (!array_is_list($value)) ksort($value, SORT_STRING);
        return array_map([self::class, 'sortKeys'], $value);
    }

    public static function key(?string $root = null): string
    {
        $directory = Storage::root($root) . '/configuration';
        $path = $directory . '/activity-chain.key';
        if (!is_file($path)) {
            if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) throw new \RuntimeException('Activity key storage is not writable.');
            $handle = @fopen($path, 'x');
            if ($handle) { fwrite($handle, random_bytes(32)); fclose($handle); @chmod($path, 0600); }
        }
        $key = (string) file_get_contents($path);
        if (strlen($key) !== 32) throw new \RuntimeException('Activity key is invalid.');
        return $key;
    }

    /**
     * Checks chained entries from oldest to newest, in pages. Returns the first problem found, if any.
     * @return array{checked:int,firstId:?int,lastId:?int,brokenAt:?int,reason:?string}
     */
    public static function verify(PDO $db, string $key, int $limit = 200000): array
    {
        $checked = 0; $firstId = null; $lastId = null; $expectedPrev = null; $after = 0;
        $query = $db->prepare('SELECT id, actor_type, actor_id, event_type, target_type, target_id, ip_hash, metadata, created_at, request_id, chain_prev, chain_hash
            FROM audit_logs WHERE chain_hash IS NOT NULL AND id > ? ORDER BY id LIMIT 1000');
        while ($checked < $limit) {
            $query->execute([$after]);
            $rows = $query->fetchAll(PDO::FETCH_ASSOC);
            if (!$rows) break;
            foreach ($rows as $row) {
                $firstId ??= (int) $row['id'];
                if ($expectedPrev !== null && !hash_equals($expectedPrev, (string) $row['chain_prev'])) {
                    return ['checked' => $checked, 'firstId' => $firstId, 'lastId' => $lastId, 'brokenAt' => (int) $row['id'], 'reason' => 'missing_entry'];
                }
                if (!hash_equals(self::hash((string) $row['chain_prev'], $row, $key), (string) $row['chain_hash'])) {
                    return ['checked' => $checked, 'firstId' => $firstId, 'lastId' => $lastId, 'brokenAt' => (int) $row['id'], 'reason' => 'changed_entry'];
                }
                $expectedPrev = (string) $row['chain_hash'];
                $lastId = $after = (int) $row['id'];
                $checked++;
            }
        }
        // The newest entry must be the one the chain head points to; otherwise entries were removed from the end.
        $head = $db->query('SELECT last_id, last_hash FROM audit_chain WHERE id = 1')->fetch(PDO::FETCH_ASSOC);
        if ($head && $head['last_id'] !== null && $checked < $limit && ((int) $head['last_id'] !== $lastId || !hash_equals((string) $head['last_hash'], (string) $expectedPrev))) {
            return ['checked' => $checked, 'firstId' => $firstId, 'lastId' => $lastId, 'brokenAt' => (int) $head['last_id'], 'reason' => 'missing_latest'];
        }
        return ['checked' => $checked, 'firstId' => $firstId, 'lastId' => $lastId, 'brokenAt' => null, 'reason' => null];
    }
}
