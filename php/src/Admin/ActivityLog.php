<?php
declare(strict_types=1);

namespace ReGen\Admin;

use PDO;
use ReGen\{DeviceContext, Sanitizer};

/** Reads the audit log as readable activity: filters, names, sentences, details and CSV export. */
final class ActivityLog
{
    public const PAGE = 50;
    public const EXPORT_LIMIT = 10000;
    private const COUNT_CAP = 10000;
    private const ZONE = 'Asia/Kuala_Lumpur';
    private const TRAIL = ['admin.action_completed', 'admin.action_denied', 'admin.action_failed', 'admin.request',
        'user.action_completed', 'user.action_denied', 'user.action_failed', 'user.request',
        'guest.action_completed', 'guest.action_denied', 'guest.action_failed', 'guest.request'];

    public function __construct(private readonly PDO $db, private readonly string $language = 'en') {}

    /** Validated filters, safe to echo back to the page and to put in the address bar. */
    public static function filters(array $input): array
    {
        $date = static fn($value): ?string => is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value) && checkdate((int) substr($value, 5, 2), (int) substr($value, 8, 2), (int) substr($value, 0, 4)) ? $value : null;
        $id = static fn($value): ?int => is_scalar($value) && ctype_digit((string) $value) && (int) $value > 0 && (int) $value < 2147483647 ? (int) $value : null;
        $filters = [
            'view' => ($input['view'] ?? '') === 'requests' ? 'requests' : 'activity',
            'from' => $date($input['from'] ?? null),
            'to' => $date($input['to'] ?? null),
            'actor' => in_array($input['actor'] ?? '', ['admin', 'user', 'guest', 'system'], true) ? $input['actor'] : null,
            'actorId' => $id($input['actorId'] ?? null),
            'module' => isset(ActivityCatalogue::MODULES[$input['module'] ?? '']) ? $input['module'] : null,
            'result' => in_array($input['result'] ?? '', ActivityCatalogue::RESULTS, true) ? $input['result'] : null,
            'targetType' => is_string($input['targetType'] ?? null) && preg_match('/^[a-z_]{2,50}$/D', $input['targetType']) ? $input['targetType'] : null,
            'targetId' => is_scalar($input['targetId'] ?? null) && preg_match('/^[A-Za-z0-9_.:\/-]{1,100}$/D', (string) $input['targetId']) ? (string) $input['targetId'] : null,
            'request' => is_string($input['request'] ?? null) && preg_match('/^[a-f0-9]{8,32}$/D', $input['request']) ? $input['request'] : null,
            'q' => Sanitizer::cleanText(is_string($input['q'] ?? null) ? $input['q'] : '', false, 80),
        ];
        if ($filters['from'] && $filters['to'] && $filters['from'] > $filters['to']) [$filters['from'], $filters['to']] = [$filters['to'], $filters['from']];
        return $filters;
    }

    /** @return array{items:list<array>,total:int,totalCapped:bool,nextBefore:?int,filters:array} */
    public function search(array $filters, ?int $before = null): array
    {
        [$where, $params] = $this->where($filters);
        $count = $this->db->prepare('SELECT COUNT(*) FROM (SELECT 1 FROM audit_logs WHERE ' . $where . ' LIMIT ' . (self::COUNT_CAP + 1) . ') AS capped');
        $count->execute($params);
        $total = (int) $count->fetchColumn();
        if ($before !== null) { $where .= ' AND id < ?'; $params[] = $before; }
        $query = $this->db->prepare('SELECT id, actor_type, actor_id, event_type, target_type, target_id, metadata, created_at, request_id, chain_hash
            FROM audit_logs WHERE ' . $where . ' ORDER BY id DESC LIMIT ' . (self::PAGE + 1));
        $query->execute($params);
        $rows = $query->fetchAll(PDO::FETCH_ASSOC);
        $more = count($rows) > self::PAGE;
        $rows = array_slice($rows, 0, self::PAGE);
        $items = $this->present($rows);
        return ['items' => $items, 'total' => min($total, self::COUNT_CAP), 'totalCapped' => $total > self::COUNT_CAP,
            'nextBefore' => $more && $rows ? (int) end($rows)['id'] : null, 'filters' => $filters];
    }

    /** Full details of one entry, including changes, device and chain check. */
    public function detail(int $id, ?string $chainKey): ?array
    {
        $query = $this->db->prepare('SELECT * FROM audit_logs WHERE id = ?');
        $query->execute([$id]);
        $row = $query->fetch(PDO::FETCH_ASSOC);
        if (!$row) return null;
        $item = $this->present([$row])[0];
        $metadata = json_decode((string) $row['metadata'], true) ?: [];
        $client = $metadata['client'] ?? DeviceContext::fromUserAgent((string) $row['user_agent']);
        unset($metadata['client']);
        [$changes, $rest] = self::changes($metadata);
        $related = 0;
        if ($row['request_id'] ?? $metadata['requestId'] ?? null) {
            $count = $this->db->prepare('SELECT COUNT(*) FROM audit_logs WHERE request_id = ? AND id <> ?');
            $count->execute([$row['request_id'] ?? $metadata['requestId'], $id]);
            $related = (int) $count->fetchColumn();
        }
        $integrity = 'unchained';
        if ($row['chain_hash'] !== null && $chainKey !== null) {
            $integrity = hash_equals(ActivityChain::hash((string) $row['chain_prev'], $row, $chainKey), (string) $row['chain_hash']) ? 'verified' : 'changed';
        }
        return [...$item, 'createdAtUtc' => $row['created_at'], 'requestId' => $row['request_id'] ?? ($metadata['requestId'] ?? null),
            'relatedCount' => $related, 'changes' => $changes, 'details' => $rest, 'integrity' => $integrity,
            'device' => array_filter(['browser' => trim(($client['browser'] ?? '') . ' ' . ($client['browserVersion'] ?? '')), 'system' => trim(($client['operatingSystem'] ?? '') . ' ' . ($client['osVersion'] ?? '')),
                'device' => $client['device'] ?? null, 'language' => $client['language'] ?? null]),
            'networkRef' => substr((string) $row['ip_hash'], 0, 12)];
    }

    /** @return array{0:list<string>,1:list<list<string>>} */
    public function export(array $filters): array
    {
        [$where, $params] = $this->where($filters);
        $query = $this->db->prepare('SELECT id, actor_type, actor_id, event_type, target_type, target_id, metadata, created_at, request_id, chain_hash
            FROM audit_logs WHERE ' . $where . ' ORDER BY id DESC LIMIT ' . self::EXPORT_LIMIT);
        $query->execute($params);
        $rows = [];
        foreach (array_chunk($query->fetchAll(PDO::FETCH_ASSOC), 500) as $chunk) {
            foreach ($this->present($chunk) as $item) {
                $rows[] = [(string) $item['id'], $item['time'], $item['createdAt'] . 'Z', $item['actor']['type'], (string) ($item['actor']['id'] ?? ''), $item['actor']['label'],
                    $item['sentence'], $item['module'], $item['result'], $item['event'], (string) ($item['target']['type'] ?? ''), (string) ($item['target']['id'] ?? ''), (string) ($item['requestId'] ?? '')];
            }
        }
        return [['id', 'time_myt', 'time_utc', 'actor_type', 'actor_id', 'actor', 'activity', 'module', 'result', 'event', 'target_type', 'target_id', 'request_id'], $rows];
    }

    /** @return list<array{id:int,name:string}> administrators, for the "who" filter */
    public function administrators(): array
    {
        return array_map(static fn(array $row): array => ['id' => (int) $row['id'], 'name' => trim($row['first_name'] . ' ' . $row['last_name'])],
            $this->db->query('SELECT id, first_name, last_name FROM admins ORDER BY first_name, last_name')->fetchAll(PDO::FETCH_ASSOC));
    }

    /** @return array{0:string,1:list<mixed>} */
    private function where(array $filters): array
    {
        $where = [];
        $params = [];
        $in = static function (array $values) use (&$params): string { array_push($params, ...$values); return implode(',', array_fill(0, max(1, count($values)), '?')); };
        $trail = $in(self::TRAIL);
        $where[] = ($filters['view'] === 'requests' ? 'event_type IN (' : 'event_type NOT IN (') . $trail . ')';
        $zone = new \DateTimeZone(self::ZONE);
        $utc = new \DateTimeZone('UTC');
        if ($filters['from']) { $where[] = 'created_at >= ?'; $params[] = (new \DateTimeImmutable($filters['from'] . ' 00:00:00', $zone))->setTimezone($utc)->format('Y-m-d H:i:s'); }
        if ($filters['to']) { $where[] = 'created_at < ?'; $params[] = (new \DateTimeImmutable($filters['to'] . ' 00:00:00', $zone))->modify('+1 day')->setTimezone($utc)->format('Y-m-d H:i:s'); }
        if ($filters['actor'] === 'system') { $where[] = "actor_type NOT IN ('admin','user','guest')"; }
        elseif ($filters['actor']) { $where[] = 'actor_type = ?'; $params[] = $filters['actor']; }
        if ($filters['actorId']) { $where[] = 'actor_id = ?'; $params[] = $filters['actorId']; }
        if ($filters['module'] && $filters['view'] === 'activity') {
            if ($filters['module'] === 'other') { $where[] = 'event_type NOT IN (' . $in(ActivityCatalogue::knownEvents()) . ')'; }
            else { $where[] = 'event_type IN (' . $in(ActivityCatalogue::eventsFor($filters['module'])) . ')'; }
        }
        if ($filters['result']) {
            $patterns = ['failed' => "(event_type LIKE '%\\_failed' OR event_type LIKE '%\\_error')", 'denied' => "(event_type LIKE '%\\_denied' OR event_type LIKE '%\\_rejected' OR event_type LIKE '%\\_blocked')"];
            $unknown = $filters['result'] === 'success' ? 'NOT ' . $patterns['failed'] . ' AND NOT ' . $patterns['denied'] : $patterns[$filters['result']];
            $known = ActivityCatalogue::eventsWithResult($filters['result']);
            $where[] = '(event_type IN (' . $in($known) . ') OR (event_type NOT IN (' . $in(ActivityCatalogue::knownEvents()) . ') AND ' . $unknown . '))';
        }
        if ($filters['targetType']) { $where[] = 'target_type = ?'; $params[] = $filters['targetType']; }
        if ($filters['targetId'] !== null) { $where[] = 'target_id = ?'; $params[] = $filters['targetId']; }
        if ($filters['request']) { $where[] = "(request_id = ? OR JSON_UNQUOTE(JSON_EXTRACT(metadata, '$.requestId')) COLLATE utf8mb4_unicode_ci = ?)"; array_push($params, $filters['request'], $filters['request']); }
        if ($filters['q'] !== '') {
            $like = '%' . addcslashes($filters['q'], '%_\\') . '%';
            $where[] = "(event_type LIKE ? OR target_id = ?
                OR (actor_type = 'user' AND actor_id IN (SELECT id FROM users WHERE CONCAT(first_name, ' ', last_name) LIKE ? OR email LIKE ?))
                OR (actor_type = 'admin' AND actor_id IN (SELECT id FROM admins WHERE CONCAT(first_name, ' ', last_name) LIKE ? OR email LIKE ?))
                OR (target_type = 'user' AND target_id IN (SELECT CAST(id AS CHAR) COLLATE utf8mb4_unicode_ci FROM users WHERE CONCAT(first_name, ' ', last_name) LIKE ? OR email LIKE ?)))";
            array_push($params, $like, $filters['q'], $like, $like, $like, $like, $like, $like);
        }
        return [implode(' AND ', $where), $params];
    }

    /** Adds names, sentences, module and outcome to raw rows. Names are fetched in one query per kind. */
    private function present(array $rows): array
    {
        $ids = ['admin' => [], 'user' => [], 'admin_role' => [], 'token_package' => [], 'campaign' => [], 'user_segment' => []];
        foreach ($rows as $row) {
            if (isset($ids[$row['actor_type']]) && $row['actor_id']) $ids[$row['actor_type']][] = (int) $row['actor_id'];
            $targetKind = ($row['target_type'] ?? '') === 'admin_account' ? 'admin' : ($row['target_type'] ?? '');
            if (isset($ids[$targetKind]) && ctype_digit((string) $row['target_id'])) $ids[$targetKind][] = (int) $row['target_id'];
        }
        $names = [];
        foreach (['admin' => "SELECT id, CONCAT(first_name, ' ', last_name) FROM admins", 'user' => "SELECT id, CONCAT(first_name, ' ', last_name) FROM users",
                     'admin_role' => 'SELECT id, name FROM admin_roles', 'token_package' => 'SELECT id, name FROM token_packages', 'campaign' => 'SELECT id, title FROM campaigns', 'user_segment' => 'SELECT id, name FROM user_segments'] as $kind => $sql) {
            $list = array_values(array_unique($ids[$kind]));
            if (!$list) continue;
            try {
                $query = $this->db->prepare($sql . ' WHERE id IN (' . implode(',', array_fill(0, count($list), '?')) . ')');
                $query->execute($list);
                foreach ($query->fetchAll(PDO::FETCH_NUM) as [$id, $name]) $names[$kind][(int) $id] = trim((string) $name);
            } catch (\PDOException) {
                // A missing optional table (older install) only loses friendly names.
            }
        }
        $ms = $this->language === 'ms';
        $zone = new \DateTimeZone(self::ZONE);
        return array_map(function (array $row) use ($names, $ms, $zone): array {
            $info = ActivityCatalogue::describe((string) $row['event_type']);
            $metadata = json_decode((string) ($row['metadata'] ?? ''), true) ?: [];
            $actor = $this->actorLabel($row, $names, $ms);
            $target = $this->targetLabel($row, $names, $metadata, $ms);
            $sentence = strtr($ms ? $info['ms'] : $info['en'], ['{actor}' => $actor, '{target}' => $target ?? ($ms ? 'item' : 'item')]);
            $sentence = mb_strtoupper(mb_substr($sentence, 0, 1)) . mb_substr($sentence, 1);
            $time = (new \DateTimeImmutable((string) $row['created_at'], new \DateTimeZone('UTC')))->setTimezone($zone);
            $item = [
                'id' => (int) $row['id'], 'event' => $row['event_type'], 'sentence' => $sentence, 'module' => $info['module'], 'result' => $info['result'],
                'createdAt' => (string) $row['created_at'], 'time' => $time->format('Y-m-d H:i:s'),
                'actor' => ['type' => $row['actor_type'], 'id' => $row['actor_id'] === null ? null : (int) $row['actor_id'], 'label' => $actor],
                'target' => $row['target_type'] === null ? null : ['type' => $row['target_type'], 'id' => $row['target_id'], 'label' => $target],
                'requestId' => $row['request_id'] ?? ($metadata['requestId'] ?? null), 'chained' => $row['chain_hash'] !== null,
            ];
            if (ActivityCatalogue::isRequestTrail((string) $row['event_type'])) {
                $item['request'] = ['method' => $metadata['method'] ?? null, 'status' => $metadata['status'] ?? null, 'durationMs' => $metadata['durationMs'] ?? null];
            }
            return $item;
        }, $rows);
    }

    private function actorLabel(array $row, array $names, bool $ms): string
    {
        $id = $row['actor_id'] === null ? null : (int) $row['actor_id'];
        return match ($row['actor_type']) {
            'admin' => $id ? ($names['admin'][$id] ?? ($ms ? 'Pentadbir #' : 'Administrator #') . $id) : ($ms ? 'Pentadbir' : 'An administrator'),
            'user' => $id ? ($names['user'][$id] ?? ($ms ? 'Pengguna #' : 'User #') . $id . ($ms ? ' (dipadam)' : ' (deleted)')) : ($ms ? 'Pengguna' : 'A user'),
            'guest' => $ms ? 'Pelawat' : 'A visitor',
            default => $ms ? 'Sistem' : 'The system',
        };
    }

    private function targetLabel(array $row, array $names, array $metadata, bool $ms): ?string
    {
        $type = $row['target_type'];
        $id = (string) ($row['target_id'] ?? '');
        if ($type === null) return null;
        $number = ctype_digit($id) ? (int) $id : null;
        $named = $number !== null ? ($names[$type][$number] ?? null) : null;
        return match ($type) {
            'admin' => $named ?? ($ms ? 'pentadbir #' : 'administrator #') . $id,
            'user' => $named ?? ($ms ? 'pengguna #' : 'user #') . $id,
            'admin_role' => $named ?? ($metadata['name'] ?? null) ?? ($ms ? 'peranan #' : 'role #') . $id,
            'token_package' => $named ?? ($ms ? 'pakej #' : 'package #') . $id,
            'campaign' => $named ? '“' . $named . '”' : '#' . $id,
            'user_segment' => $named ?? ($metadata['name'] ?? null) ?? ($ms ? 'segmen #' : 'segment #') . $id,
            'ticket', 'support_ticket' => ($ms ? 'tiket #' : 'ticket #') . $id,
            'feedback' => ($ms ? 'maklum balas #' : 'feedback #') . $id,
            'incident' => ($ms ? 'insiden #' : 'incident #') . $id,
            'route' => $id,
            'admin_account' => $number !== null ? ($names['admin'][$number] ?? ($ms ? 'pentadbir #' : 'administrator #') . $id) : ($ms ? 'akaun yang tidak dikenali' : 'an unrecognised account'),
            default => $id === '' ? str_replace('_', ' ', $type) : $id,
        };
    }

    /**
     * Splits metadata into before/after changes and other facts.
     * @return array{0:list<array{field:string,before:string,after:string}>,1:list<array{label:string,value:string}>}
     */
    public static function changes(array $metadata): array
    {
        $changes = [];
        $text = static fn($value): string => $value === null ? '—' : (is_bool($value) ? ($value ? 'yes' : 'no') : (is_array($value) ? implode(', ', array_map(static fn($v) => is_scalar($v) ? (string) $v : json_encode($v), $value)) : (string) $value));
        if (is_array($metadata['before'] ?? null) && is_array($metadata['after'] ?? null)) {
            $before = $metadata['before']; $after = $metadata['after'];
            foreach (array_unique([...array_keys($before), ...array_keys($after)]) as $field) {
                if (($before[$field] ?? null) == ($after[$field] ?? null)) continue;
                $changes[] = ['field' => (string) $field, 'before' => mb_substr($text($before[$field] ?? null), 0, 300), 'after' => mb_substr($text($after[$field] ?? null), 0, 300)];
            }
            unset($metadata['before'], $metadata['after']);
        }
        foreach (['added' => 'after', 'removed' => 'before'] as $key => $side) {
            if (!is_array($metadata[$key] ?? null) || $metadata[$key] === []) continue;
            $changes[] = ['field' => $key === 'added' ? 'permissions added' : 'permissions removed', 'before' => $side === 'before' ? $text($metadata[$key]) : '—', 'after' => $side === 'after' ? $text($metadata[$key]) : '—'];
            unset($metadata[$key]);
        }
        if (array_key_exists('roleBefore', $metadata) && array_key_exists('roleAfter', $metadata)) {
            if ($metadata['roleBefore'] !== $metadata['roleAfter']) $changes[] = ['field' => 'role', 'before' => $text($metadata['roleBefore']), 'after' => $text($metadata['roleAfter'])];
            unset($metadata['roleBefore'], $metadata['roleAfter']);
        }
        $rest = [];
        foreach ($metadata as $key => $value) {
            if ($value === null || $value === [] || $value === '') continue;
            $rest[] = ['label' => trim(strtolower((string) preg_replace('/(?<!^)[A-Z]/', ' $0', str_replace('_', ' ', (string) $key)))), 'value' => mb_substr($text($value), 0, 500)];
        }
        return [$changes, $rest];
    }
}
