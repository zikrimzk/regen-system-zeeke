<?php
declare(strict_types=1);
namespace ReGen;

use PDO;

/**
 * Price changes that apply at a set time (admin v3, phase A6): a package's price, or a feature's or template's price rule.
 * Due changes run from the mail worker and, cheaply, before store and pricing reads, so a sale starts on time even without cron.
 */
final class PriceSchedules
{
    public const TYPES = ['package', 'feature', 'template'];
    private const LOCK = 'kerjayaku-price-schedules';

    public function __construct(private readonly PDO $db) {}

    public function create(array $body, int $actorId): int
    {
        $type = $body['targetType'] ?? '';
        $key = (string) ($body['targetKey'] ?? '');
        if (!in_array($type, self::TYPES, true)) throw new \DomainException('Choose what to change: a package, a feature or a template.');
        $changes = match ($type) {
            'package' => $this->packageChanges($key, $body),
            'feature' => $this->ruleChanges($key, $body, isset(FeaturePricing::CATALOGUE[$key]) && !MochiPolicy::packageOnly($key), ['free', 'unlock', 'per_use', 'package_only']),
            'template' => $this->ruleChanges($key, $body, TemplateCatalog::valid($key), TemplatePricing::MODES),
        };
        if ($type === 'feature' && $changes['mode'] === 'per_use' && !FeaturePricing::CATALOGUE[$key][1]) throw new \DomainException('This feature cannot be paid per use.');
        $runAt = Promotions::utc($body['runAt'] ?? null);
        if ($runAt === null || strtotime($runAt . ' UTC') < time() + 60 || strtotime($runAt . ' UTC') > time() + 366 * 86400) throw new \DomainException('Choose a time at least a minute from now and within a year.');
        $note = Sanitizer::cleanText((string) ($body['note'] ?? ''), false, 300);
        $this->db->prepare('INSERT INTO price_schedules (target_type,target_key,changes,run_at,note,created_by) VALUES (?,?,?,?,?,?)')
            ->execute([$type, $key, json_encode($changes, JSON_THROW_ON_ERROR), $runAt, $note, $actorId]);
        $id = (int) $this->db->lastInsertId();
        (new AuditLogger($this->db))->log('admin.price_schedule_created', 'price_schedule', $id,
            ['target' => $type . ' ' . $key, 'changes' => $changes, 'runs at' => $runAt, 'note' => $note ?: null], 'admin', $actorId);
        return $id;
    }

    public function cancel(int $id, int $actorId): void
    {
        $update = $this->db->prepare("UPDATE price_schedules SET state='cancelled', result='Cancelled before it ran.' WHERE id=? AND state='scheduled'");
        $update->execute([$id]);
        if ($update->rowCount() !== 1) throw new ConcurrentUpdate('This change has already run or was cancelled.');
        (new AuditLogger($this->db))->log('admin.price_schedule_cancelled', 'price_schedule', $id, [], 'admin', $actorId);
    }

    /** Upcoming changes first, then the 30 most recent that ran, failed or were cancelled. */
    public function listing(): array
    {
        $select = 'SELECT s.*, CONCAT(a.first_name, \' \', a.last_name) AS created_by_name FROM price_schedules s LEFT JOIN admins a ON a.id = s.created_by';
        $upcoming = $this->db->query("$select WHERE s.state='scheduled' ORDER BY s.run_at, s.id LIMIT 100")->fetchAll();
        $history = $this->db->query("$select WHERE s.state<>'scheduled' ORDER BY COALESCE(s.applied_at, s.run_at) DESC, s.id DESC LIMIT 30")->fetchAll();
        $packages = $this->db->query('SELECT id, name FROM token_packages')->fetchAll(PDO::FETCH_KEY_PAIR);
        $present = fn(array $row): array => ['id' => (int) $row['id'], 'targetType' => $row['target_type'], 'targetKey' => $row['target_key'],
            'targetName' => $this->targetName($row['target_type'], $row['target_key'], $packages), 'changes' => json_decode((string) $row['changes'], true),
            'runAt' => $row['run_at'], 'state' => $row['state'], 'note' => $row['note'], 'result' => $row['result'], 'appliedAt' => $row['applied_at'],
            'createdBy' => $row['created_by_name']];
        return ['upcoming' => array_map($present, $upcoming), 'history' => array_map($present, $history)];
    }

    /** Apply every due change. Safe to call often: one runner at a time, and nothing to do is one indexed query. */
    public function applyDue(int $limit = 20): int
    {
        if (!$this->db->query("SELECT EXISTS(SELECT 1 FROM price_schedules WHERE state='scheduled' AND run_at<=UTC_TIMESTAMP())")->fetchColumn()) return 0;
        $lock = $this->db->prepare('SELECT GET_LOCK(?, 0)');
        $lock->execute([self::LOCK]);
        if ((int) $lock->fetchColumn() !== 1) return 0;
        $applied = 0;
        try {
            $due = $this->db->query("SELECT * FROM price_schedules WHERE state='scheduled' AND run_at<=UTC_TIMESTAMP() ORDER BY run_at, id LIMIT " . max(1, $limit))->fetchAll();
            foreach ($due as $row) {
                try {
                    $this->apply($row);
                    $this->finish((int) $row['id'], 'applied', 'Applied.');
                    $applied++;
                } catch (\Throwable $error) {
                    if ($this->db->inTransaction()) $this->db->rollBack();
                    $message = $error instanceof \DomainException || $error instanceof ConcurrentUpdate ? $error->getMessage() : 'The change could not be applied.';
                    if (!($error instanceof \DomainException || $error instanceof ConcurrentUpdate)) error_log('[price schedule] ' . $row['id'] . ' ' . $error::class);
                    $this->finish((int) $row['id'], 'failed', mb_substr($message, 0, 300));
                    (new AuditLogger($this->db))->log('admin.price_schedule_failed', 'price_schedule', (int) $row['id'], ['reason' => $message], 'system', null);
                }
            }
        } finally {
            $this->db->prepare('SELECT RELEASE_LOCK(?)')->execute([self::LOCK]);
        }
        return $applied;
    }

    private function apply(array $row): void
    {
        $actor = $row['created_by'] === null ? null : (int) $row['created_by'];
        if ($actor === null) throw new \DomainException('The administrator who scheduled this no longer exists.');
        $changes = json_decode((string) $row['changes'], true, 8, JSON_THROW_ON_ERROR);
        if ($row['target_type'] === 'feature') {
            $version = (new FeaturePricing($this->db))->all()[$row['target_key']]['version'] ?? 0;
            (new FeaturePricing($this->db))->save($row['target_key'], ['mode' => $changes['mode'], 'cost' => $changes['cost'], 'version' => $version], $actor);
            return;
        }
        if ($row['target_type'] === 'template') {
            $version = (new TemplatePricing($this->db))->all()[$row['target_key']]['version'] ?? 0;
            (new TemplatePricing($this->db))->save($row['target_key'], ['mode' => $changes['mode'], 'cost' => $changes['cost'], 'version' => $version], $actor);
            return;
        }
        $this->db->beginTransaction();
        $read = $this->db->prepare('SELECT id, name, price_minor, compare_price_minor FROM token_packages WHERE id=? FOR UPDATE');
        $read->execute([(int) $row['target_key']]);
        $before = $read->fetch();
        if (!$before) throw new \DomainException('The package no longer exists.');
        $compare = array_key_exists('comparePriceMinor', $changes) ? $changes['comparePriceMinor'] : $before['compare_price_minor'];
        if ($compare !== null && (int) $compare <= (int) $changes['priceMinor']) $compare = null;
        $this->db->prepare('UPDATE token_packages SET price_minor=?, compare_price_minor=?, version=version+1, updated_by=? WHERE id=?')
            ->execute([(int) $changes['priceMinor'], $compare, $actor, (int) $row['target_key']]);
        (new AuditLogger($this->db))->log('admin.price_schedule_applied', 'token_package', (int) $row['target_key'], [
            'schedule' => (int) $row['id'], 'package' => $before['name'],
            'before' => ['price (sen)' => (int) $before['price_minor'], 'original price (sen)' => $before['compare_price_minor'] === null ? null : (int) $before['compare_price_minor']],
            'after' => ['price (sen)' => (int) $changes['priceMinor'], 'original price (sen)' => $compare === null ? null : (int) $compare],
        ], 'admin', $actor);
        $this->db->commit();
        (new RealtimeEvents($this->db))->publish('store', 'users');
        (new RealtimeEvents($this->db))->publish('pricing', 'admin');
    }

    private function finish(int $id, string $state, string $result): void
    {
        $this->db->prepare('UPDATE price_schedules SET state=?, result=?, applied_at=UTC_TIMESTAMP() WHERE id=?')->execute([$state, $result, $id]);
    }

    private function packageChanges(string $key, array $body): array
    {
        $exists = $this->db->prepare('SELECT price_minor FROM token_packages WHERE id=?');
        $exists->execute([ctype_digit($key) ? (int) $key : 0]);
        if ($exists->fetchColumn() === false) throw new \DomainException('Choose an existing package.');
        $price = $body['priceMinor'] ?? null;
        if (!is_int($price) || $price < 0 || $price > 100000000) throw new \DomainException('Enter the new price.');
        $changes = ['priceMinor' => $price];
        if (array_key_exists('comparePriceMinor', $body)) {
            $compare = $body['comparePriceMinor'];
            if ($compare !== null && (!is_int($compare) || $compare <= $price || $compare > 100000000)) throw new \DomainException('The original price must be higher than the new price, or empty.');
            $changes['comparePriceMinor'] = $compare;
        }
        return $changes;
    }

    private function ruleChanges(string $key, array $body, bool $valid, array $modes): array
    {
        if (!$valid) throw new \DomainException('Choose an existing feature or template.');
        $mode = $body['mode'] ?? '';
        $cost = $body['cost'] ?? 0;
        if (!in_array($mode, $modes, true)) throw new \DomainException('Choose the new price rule.');
        $paid = in_array($mode, ['unlock', 'per_use', 'coin'], true);
        if ($paid && (!is_int($cost) || $cost < 1 || $cost > 10000)) throw new \DomainException('Set a Coin price from 1 to 10,000.');
        return ['mode' => $mode, 'cost' => $paid ? $cost : 0];
    }

    private function targetName(string $type, string $key, array $packages): string
    {
        return match ($type) {
            'package' => (string) ($packages[(int) $key] ?? 'Removed package'),
            'feature' => FeaturePricing::CATALOGUE[$key][0] ?? $key,
            default => TemplateCatalog::valid($key) ? TemplateCatalog::get($key)['name'] : $key,
        };
    }
}
