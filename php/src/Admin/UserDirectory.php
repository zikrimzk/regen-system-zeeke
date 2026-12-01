<?php
declare(strict_types=1);

namespace ReGen\Admin;

use PDO;
use ReGen\{AuditLogger, ConcurrentUpdate, Sanitizer};

/**
 * The searchable list of candidate accounts, saved segments and tags. The same validated filters drive
 * the list, the CSV export and segments, so a segment always means exactly what the list showed.
 */
final class UserDirectory
{
    public const PAGE = 25;
    public const EXPORT_LIMIT = 10000;
    public const MAX_TAGS = 10;
    private const ZONE = 'Asia/Kuala_Lumpur';
    private const SORTS = ['newest' => 'u.created_at DESC, u.id DESC', 'oldest' => 'u.created_at ASC, u.id ASC',
        'active' => 'last_active IS NULL, last_active DESC, u.id DESC', 'name' => 'u.first_name ASC, u.last_name ASC, u.id ASC'];

    public function __construct(private readonly PDO $db) {}

    public static function filters(array $input): array
    {
        $date = static fn($v): ?string => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $v) && checkdate((int) substr($v, 5, 2), (int) substr($v, 8, 2), (int) substr($v, 0, 4)) ? $v : null;
        $package = $input['package'] ?? '';
        $filters = [
            'q' => Sanitizer::cleanText(is_string($input['q'] ?? null) ? $input['q'] : '', false, 120),
            'status' => in_array($input['status'] ?? '', ['active', 'suspended', 'disabled'], true) ? $input['status'] : null,
            'verification' => in_array($input['verification'] ?? '', ['verified', 'unverified'], true) ? $input['verification'] : null,
            'tag' => is_string($input['tag'] ?? null) && $input['tag'] !== '' ? self::normalizeTag($input['tag']) : null,
            'package' => in_array($package, ['any', 'none'], true) ? $package : (is_scalar($package) && ctype_digit((string) $package) && (int) $package > 0 ? (string) (int) $package : null),
            'joinedFrom' => $date($input['joinedFrom'] ?? null),
            'joinedTo' => $date($input['joinedTo'] ?? null),
            'activity' => in_array($input['activity'] ?? '', ['active7', 'active30', 'inactive30', 'never'], true) ? $input['activity'] : null,
            'google' => ($input['google'] ?? '') === 'linked' ? 'linked' : null,
            'sort' => isset(self::SORTS[$input['sort'] ?? '']) ? $input['sort'] : 'newest',
        ];
        if ($filters['joinedFrom'] && $filters['joinedTo'] && $filters['joinedFrom'] > $filters['joinedTo']) [$filters['joinedFrom'], $filters['joinedTo']] = [$filters['joinedTo'], $filters['joinedFrom']];
        return $filters;
    }

    public static function normalizeTag(string $tag): ?string
    {
        $tag = mb_strtolower((string) preg_replace('/\s+/u', '-', trim($tag)));
        $tag = trim((string) preg_replace(['/[^\p{L}\p{N}-]+/u', '/-{2,}/'], ['', '-'], $tag), '-');
        return $tag === '' ? null : rtrim(mb_substr($tag, 0, 30), '-');
    }

    /** @return array{items:list<array>,total:int,page:int,pageSize:int} */
    public function search(array $filters, int $page = 1): array
    {
        [$where, $params] = $this->where($filters);
        $count = $this->db->prepare('SELECT COUNT(*) FROM users u WHERE ' . $where);
        $count->execute($params);
        $page = max(1, min(400, $page));
        $query = $this->db->prepare($this->select() . ' WHERE ' . $where . ' ORDER BY ' . self::SORTS[$filters['sort']] . ' LIMIT ' . self::PAGE . ' OFFSET ' . (($page - 1) * self::PAGE));
        $query->execute($params);
        return ['items' => array_map([self::class, 'present'], $query->fetchAll(PDO::FETCH_ASSOC)), 'total' => (int) $count->fetchColumn(), 'page' => $page, 'pageSize' => self::PAGE];
    }

    public function count(array $filters): int
    {
        [$where, $params] = $this->where($filters);
        $count = $this->db->prepare('SELECT COUNT(*) FROM users u WHERE ' . $where);
        $count->execute($params);
        return (int) $count->fetchColumn();
    }

    /** @return array{0:list<string>,1:list<list<string>>} */
    public function export(array $filters): array
    {
        [$where, $params] = $this->where($filters);
        $query = $this->db->prepare($this->select() . ' WHERE ' . $where . ' ORDER BY ' . self::SORTS[$filters['sort']] . ' LIMIT ' . self::EXPORT_LIMIT);
        $query->execute($params);
        $rows = array_map(static function (array $row): array {
            $u = self::present($row);
            return [(string) $u['id'], $u['firstName'], $u['lastName'], $u['email'], $u['phone'], $u['status'], $u['verified'] ? 'yes' : 'no',
                implode('; ', $u['packages']), implode('; ', $u['tags']), $u['createdAt'] . 'Z', $u['lastActiveAt'] ? $u['lastActiveAt'] . 'Z' : ''];
        }, $query->fetchAll(PDO::FETCH_ASSOC));
        return [['id', 'first_name', 'last_name', 'email', 'phone', 'status', 'verified', 'active_packages', 'tags', 'joined_utc', 'last_active_utc'], $rows];
    }

    /** @return list<array{tag:string,count:int}> */
    public function tags(): array
    {
        return array_map(static fn(array $row): array => ['tag' => $row['tag'], 'count' => (int) $row['n']],
            $this->db->query('SELECT tag, COUNT(*) AS n FROM user_tags GROUP BY tag ORDER BY n DESC, tag LIMIT 200')->fetchAll(PDO::FETCH_ASSOC));
    }

    /** @return list<array{id:int,name:string}> */
    public function packages(): array
    {
        return array_map(static fn(array $row): array => ['id' => (int) $row['id'], 'name' => $row['name']],
            $this->db->query('SELECT id, name FROM token_packages ORDER BY sort_order, name')->fetchAll(PDO::FETCH_ASSOC));
    }

    /** Replaces a user's tags. Returns the saved list. */
    public function setTags(int $userId, mixed $tags, int $actorId): array
    {
        if (!is_array($tags) || !array_is_list($tags)) throw new \DomainException('Send tags as a list.');
        $clean = array_values(array_unique(array_filter(array_map(static fn($t) => is_string($t) ? self::normalizeTag($t) : null, $tags))));
        if (count($clean) > self::MAX_TAGS) throw new \DomainException('Use up to ' . self::MAX_TAGS . ' tags per account.');
        $this->db->beginTransaction();
        try {
            $lock = $this->db->prepare('SELECT id FROM users WHERE id = ? FOR UPDATE');
            $lock->execute([$userId]);
            if (!$lock->fetchColumn()) throw new \OutOfBoundsException('User not found.');
            $read = $this->db->prepare('SELECT tag FROM user_tags WHERE user_id = ? ORDER BY tag');
            $read->execute([$userId]);
            $before = $read->fetchAll(PDO::FETCH_COLUMN);
            $this->db->prepare('DELETE FROM user_tags WHERE user_id = ?')->execute([$userId]);
            $insert = $this->db->prepare('INSERT INTO user_tags (user_id, tag, created_by) VALUES (?, ?, ?)');
            foreach ($clean as $tag) $insert->execute([$userId, $tag, $actorId]);
            sort($clean);
            if ($before !== $clean) (new AuditLogger($this->db))->log('admin.user_tags_updated', 'user', $userId, ['before' => ['tags' => $before], 'after' => ['tags' => $clean]], 'admin', $actorId);
            $this->db->commit();
            return $clean;
        } catch (\Throwable $error) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $error;
        }
    }

    /** @return list<array> */
    public function segments(bool $withCounts = true): array
    {
        $rows = $this->db->query('SELECT id, name, description, filters, version, updated_at FROM user_segments ORDER BY name LIMIT 100')->fetchAll(PDO::FETCH_ASSOC);
        return array_map(function (array $row) use ($withCounts): array {
            $filters = self::filters(json_decode((string) $row['filters'], true) ?: []);
            return ['id' => (int) $row['id'], 'name' => $row['name'], 'description' => $row['description'], 'filters' => $filters,
                'version' => (int) $row['version'], 'updatedAt' => $row['updated_at'], 'count' => $withCounts ? $this->count($filters) : null];
        }, $rows);
    }

    public function saveSegment(?int $id, array $body, int $actorId): int
    {
        $name = Sanitizer::cleanText((string) ($body['name'] ?? ''), false, 80);
        $description = Sanitizer::cleanText((string) ($body['description'] ?? ''), false, 300);
        if (mb_strlen($name) < 3) throw new \DomainException('Name the segment with at least 3 characters.');
        $filters = self::filters(is_array($body['filters'] ?? null) ? $body['filters'] : []);
        $meaningful = array_filter($filters, static fn($v, $k) => $k !== 'sort' && $v !== null && $v !== '', ARRAY_FILTER_USE_BOTH);
        if ($meaningful === []) throw new \DomainException('Choose at least one filter. A segment of every user is not useful.');
        $json = json_encode($filters, JSON_THROW_ON_ERROR);
        try {
            if ($id === null) {
                $this->db->prepare('INSERT INTO user_segments (name, description, filters, created_by, updated_by) VALUES (?, ?, ?, ?, ?)')->execute([$name, $description, $json, $actorId, $actorId]);
                $id = (int) $this->db->lastInsertId();
                (new AuditLogger($this->db))->log('admin.segment_created', 'user_segment', $id, ['name' => $name, 'filters' => $meaningful], 'admin', $actorId);
                return $id;
            }
            $this->db->beginTransaction();
            $read = $this->db->prepare('SELECT * FROM user_segments WHERE id = ? FOR UPDATE');
            $read->execute([$id]);
            $before = $read->fetch(PDO::FETCH_ASSOC);
            if (!$before) throw new \DomainException('This segment no longer exists.');
            if ((int) $before['version'] !== (int) ($body['version'] ?? -1)) throw new ConcurrentUpdate('Another administrator changed this segment. Reopen it to see the latest version.');
            $this->db->prepare('UPDATE user_segments SET name = ?, description = ?, filters = ?, version = version + 1, updated_by = ? WHERE id = ?')->execute([$name, $description, $json, $actorId, $id]);
            (new AuditLogger($this->db))->log('admin.segment_updated', 'user_segment', $id, [
                'before' => ['name' => $before['name'], 'filters' => self::describe(json_decode((string) $before['filters'], true) ?: [])],
                'after' => ['name' => $name, 'filters' => self::describe($filters)],
            ], 'admin', $actorId);
            $this->db->commit();
            return $id;
        } catch (\PDOException $error) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            if ((string) $error->getCode() === '23000') throw new \DomainException('A segment with this name already exists.');
            throw $error;
        } catch (\Throwable $error) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $error;
        }
    }

    public function deleteSegment(int $id, int $actorId): void
    {
        $read = $this->db->prepare('SELECT name FROM user_segments WHERE id = ?');
        $read->execute([$id]);
        $name = $read->fetchColumn();
        if ($name === false) throw new \DomainException('This segment no longer exists.');
        // A6: removing a segment would silently widen a promotion or campaign to every account.
        $used = $this->db->prepare("SELECT (SELECT COUNT(*) FROM promotions WHERE segment_id = ?) + (SELECT COUNT(*) FROM campaigns WHERE segment_id = ?)
            + (SELECT COUNT(*) FROM notification_campaigns WHERE segment_id = ? AND status = 'queued')");
        $used->execute([$id, $id, $id]);
        if ((int) $used->fetchColumn() > 0) throw new \DomainException('This segment is used by a promotion, announcement or broadcast that hasn’t finished. Change those first.');
        $this->db->prepare('DELETE FROM user_segments WHERE id = ?')->execute([$id]);
        (new AuditLogger($this->db))->log('admin.segment_deleted', 'user_segment', $id, ['name' => $name], 'admin', $actorId);
    }

    /** Whether one account currently belongs to a saved segment. A missing segment matches nobody. */
    public function inSegment(int $segmentId, int $userId): bool
    {
        $read = $this->db->prepare('SELECT filters FROM user_segments WHERE id = ?');
        $read->execute([$segmentId]);
        $json = $read->fetchColumn();
        if ($json === false) return false;
        [$where, $params] = $this->where(self::filters(json_decode((string) $json, true) ?: []));
        $query = $this->db->prepare("SELECT EXISTS(SELECT 1 FROM users u WHERE $where AND u.id = ?)");
        $query->execute([...$params, $userId]);
        return (bool) $query->fetchColumn();
    }

    /** SQL condition (on alias u) matching a segment's filters, for queries elsewhere. @return array{0:string,1:list<mixed>} */
    public function condition(array $filters): array
    {
        return $this->where(self::filters($filters));
    }

    /** Segment names by id, for labels. */
    public function segmentNames(): array
    {
        return array_map('strval', $this->db->query('SELECT id, name FROM user_segments')->fetchAll(PDO::FETCH_KEY_PAIR));
    }

    /** Filter values as text, for audit before/after. */
    private static function describe(array $filters): string
    {
        $parts = [];
        foreach (self::filters($filters) as $key => $value) if ($value !== null && $value !== '' && $key !== 'sort') $parts[] = $key . '=' . $value;
        return implode(', ', $parts);
    }

    private function select(): string
    {
        return "SELECT u.id, u.first_name, u.last_name, u.email, u.phone, u.account_status, u.email_verified_at, u.created_at,
            (SELECT MAX(s.last_seen_at) FROM account_sessions s WHERE s.user_id = u.id) AS last_active,
            (SELECT GROUP_CONCAT(DISTINCT g.package_name ORDER BY g.package_name SEPARATOR '\\n') FROM package_grants g
                WHERE g.user_id = u.id AND g.revoked_at IS NULL AND (g.expires_at IS NULL OR g.expires_at > UTC_TIMESTAMP())) AS packages,
            (SELECT GROUP_CONCAT(t.tag ORDER BY t.tag SEPARATOR '\\n') FROM user_tags t WHERE t.user_id = u.id) AS tags,
            EXISTS(SELECT 1 FROM user_identities i WHERE i.user_id = u.id AND i.provider = 'google') AS google_linked
            FROM users u";
    }

    /** @return array{0:string,1:list<mixed>} */
    private function where(array $f): array
    {
        $where = ['1 = 1'];
        $params = [];
        if ($f['q'] !== '') {
            $like = '%' . addcslashes($f['q'], '%_\\') . '%';
            $where[] = "(u.email LIKE ? OR CONCAT(u.first_name, ' ', u.last_name) LIKE ? OR u.phone LIKE ?" . (ctype_digit($f['q']) ? ' OR u.id = ?' : '') . ')';
            array_push($params, $like, $like, $like);
            if (ctype_digit($f['q'])) $params[] = (int) $f['q'];
        }
        if ($f['status']) { $where[] = 'u.account_status = ?'; $params[] = $f['status']; }
        if ($f['verification']) $where[] = $f['verification'] === 'verified' ? 'u.email_verified_at IS NOT NULL' : 'u.email_verified_at IS NULL';
        if ($f['tag']) { $where[] = 'EXISTS (SELECT 1 FROM user_tags t WHERE t.user_id = u.id AND t.tag = ?)'; $params[] = $f['tag']; }
        $active = 'g.user_id = u.id AND g.revoked_at IS NULL AND (g.expires_at IS NULL OR g.expires_at > UTC_TIMESTAMP())';
        if ($f['package'] === 'any') $where[] = "EXISTS (SELECT 1 FROM package_grants g WHERE $active)";
        elseif ($f['package'] === 'none') $where[] = "NOT EXISTS (SELECT 1 FROM package_grants g WHERE $active)";
        elseif ($f['package'] !== null) { $where[] = "EXISTS (SELECT 1 FROM package_grants g WHERE $active AND g.package_id = ?)"; $params[] = (int) $f['package']; }
        $zone = new \DateTimeZone(self::ZONE); $utc = new \DateTimeZone('UTC');
        if ($f['joinedFrom']) { $where[] = 'u.created_at >= ?'; $params[] = (new \DateTimeImmutable($f['joinedFrom'] . ' 00:00:00', $zone))->setTimezone($utc)->format('Y-m-d H:i:s'); }
        if ($f['joinedTo']) { $where[] = 'u.created_at < ?'; $params[] = (new \DateTimeImmutable($f['joinedTo'] . ' 00:00:00', $zone))->modify('+1 day')->setTimezone($utc)->format('Y-m-d H:i:s'); }
        $seen = 'SELECT 1 FROM account_sessions s WHERE s.user_id = u.id';
        if ($f['activity'] === 'active7') $where[] = "EXISTS ($seen AND s.last_seen_at >= UTC_TIMESTAMP() - INTERVAL 7 DAY)";
        if ($f['activity'] === 'active30') $where[] = "EXISTS ($seen AND s.last_seen_at >= UTC_TIMESTAMP() - INTERVAL 30 DAY)";
        if ($f['activity'] === 'inactive30') $where[] = "EXISTS ($seen) AND NOT EXISTS ($seen AND s.last_seen_at >= UTC_TIMESTAMP() - INTERVAL 30 DAY)";
        if ($f['activity'] === 'never') $where[] = "NOT EXISTS ($seen)";
        if ($f['google']) $where[] = "EXISTS (SELECT 1 FROM user_identities i WHERE i.user_id = u.id AND i.provider = 'google')";
        return [implode(' AND ', $where), $params];
    }

    public static function present(array $row): array
    {
        $split = static fn($value): array => $value === null || $value === '' ? [] : explode("\n", (string) $value);
        return ['id' => (int) $row['id'], 'firstName' => $row['first_name'], 'lastName' => $row['last_name'], 'email' => $row['email'],
            'phone' => (string) ($row['phone'] ?? ''), 'status' => $row['account_status'], 'verified' => $row['email_verified_at'] !== null,
            'createdAt' => (string) $row['created_at'], 'lastActiveAt' => $row['last_active'] ?? null,
            'packages' => $split($row['packages'] ?? null), 'tags' => $split($row['tags'] ?? null), 'google' => (bool) ($row['google_linked'] ?? false)];
    }
}
