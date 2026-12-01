<?php
declare(strict_types=1);
namespace ReGen;

use PDO;
use ReGen\Admin\UserDirectory;

/**
 * Coupons (with a code) and automatic offers (without one) for paid package checkout (admin v3, phase A6).
 *
 * One promotion applies per order: a code the candidate entered, otherwise the best automatic offer they qualify for.
 * Limits count paid orders and checkouts that are still open, so an abandoned checkout frees its place when its link expires.
 */
final class Promotions
{
    public const STATUSES = ['draft', 'active', 'paused', 'archived'];
    public const DISCOUNTS = ['none', 'percent', 'fixed'];
    /** HitPay's smallest charge, in sen; a discount never takes a price below it. */
    public const MIN_CHARGE = 30;
    private const COUNTED = "(o.state='paid' OR (o.state IN ('creating','pending','failed') AND o.link_expires_at>UTC_TIMESTAMP()))";
    private const PAGE_SIZE = 20;

    public function __construct(private readonly PDO $db) {}

    /** Codes are case-insensitive and stored in capitals. Empty means "no code". */
    public static function code(mixed $value): ?string
    {
        if ($value === null || $value === '') return null;
        if (!is_string($value)) throw new \DomainException('Enter a valid code.');
        $code = strtoupper(trim($value));
        if (!preg_match('/^[A-Z0-9][A-Z0-9-]{2,31}$/D', $code)) throw new \DomainException('Codes use 3 to 32 letters, numbers or hyphens.');
        return $code;
    }

    /** What a promotion takes off a price, never going below the minimum charge. */
    public static function discount(array $promotion, int $price): int
    {
        $value = (int) $promotion['discount_value'];
        $off = match ($promotion['discount_type']) {
            'percent' => intdiv($price * $value, 100),
            'fixed' => $value,
            default => 0,
        };
        return max(0, min($off, $price - self::MIN_CHARGE));
    }

    public static function live(array $row, ?int $now = null): bool
    {
        $now ??= time();
        return $row['status'] === 'active'
            && (!$row['starts_at'] || strtotime($row['starts_at'] . ' UTC') <= $now)
            && (!$row['ends_at'] || strtotime($row['ends_at'] . ' UTC') > $now);
    }

    public static function state(array $row): string
    {
        if ($row['status'] !== 'active') return $row['status'];
        if ($row['starts_at'] && strtotime($row['starts_at'] . ' UTC') > time()) return 'scheduled';
        if ($row['ends_at'] && strtotime($row['ends_at'] . ' UTC') <= time()) return 'ended';
        return 'live';
    }

    /** Admin list with results: paid redemptions, revenue after refunds, discount given and open checkouts. */
    public function listing(int $page = 1, string $kind = 'all'): array
    {
        $where = match ($kind) { 'codes' => ' WHERE p.code IS NOT NULL', 'offers' => ' WHERE p.code IS NULL', default => '' };
        $total = (int) $this->db->query('SELECT COUNT(*) FROM promotions p' . $where)->fetchColumn();
        $page = max(1, min($page, max(1, (int) ceil($total / self::PAGE_SIZE))));
        $paid = "FROM promotion_redemptions r JOIN payment_orders o ON o.id=r.order_id WHERE r.promotion_id=p.id AND o.state='paid'";
        $rows = $this->db->query("SELECT p.*,
            (SELECT COUNT(*) $paid) AS paid_count,
            (SELECT COALESCE(SUM(o.amount_minor-o.refunded_minor),0) $paid) AS revenue_minor,
            (SELECT COALESCE(SUM(r.discount_minor),0) $paid) AS discount_given_minor,
            (SELECT COUNT(*) FROM promotion_redemptions r JOIN payment_orders o ON o.id=r.order_id WHERE r.promotion_id=p.id AND o.state<>'paid' AND " . self::COUNTED . ") AS open_count
            FROM promotions p$where ORDER BY p.id DESC LIMIT " . self::PAGE_SIZE . ' OFFSET ' . (($page - 1) * self::PAGE_SIZE))->fetchAll();
        $segments = (new UserDirectory($this->db))->segmentNames();
        return ['items' => array_map(fn(array $row): array => $this->present($row, $segments), $rows), 'total' => $total, 'page' => $page, 'pageSize' => self::PAGE_SIZE];
    }

    /** Active and scheduled promotions, for linking from a campaign. */
    public function choices(): array
    {
        return array_map(static fn(array $row): array => ['id' => (int) $row['id'], 'name' => $row['name'], 'code' => $row['code'], 'state' => self::state($row)],
            $this->db->query("SELECT id, name, code, status, starts_at, ends_at FROM promotions WHERE status IN ('draft','active','paused') ORDER BY id DESC LIMIT 200")->fetchAll());
    }

    public function find(int $id): ?array
    {
        $query = $this->db->prepare('SELECT * FROM promotions WHERE id=?');
        $query->execute([$id]);
        return $query->fetch() ?: null;
    }

    public function save(?int $id, array $body, int $actorId): int
    {
        $data = $this->validate($body);
        $this->db->beginTransaction();
        try {
            $before = null;
            if ($id === null) {
                $columns = implode(',', array_keys($data));
                $this->db->prepare("INSERT INTO promotions ($columns,created_by,updated_by) VALUES (" . implode(',', array_fill(0, count($data) + 2, '?')) . ')')
                    ->execute([...array_values($data), $actorId, $actorId]);
                $id = (int) $this->db->lastInsertId();
            } else {
                $read = $this->db->prepare('SELECT * FROM promotions WHERE id=? FOR UPDATE');
                $read->execute([$id]);
                $before = $read->fetch();
                if (!$before) throw new \OutOfBoundsException('Promotion not found.');
                if ((int) $before['version'] !== (int) ($body['version'] ?? -1)) throw new ConcurrentUpdate('Another administrator changed this promotion. Reopen it to see the latest version.');
                $used = $this->usage($id);
                if ($used > 0 && $before['code'] !== $data['code']) throw new \DomainException('This code has already been used, so it cannot be changed. Create a new promotion instead.');
                if ($data['total_limit'] !== null && $data['total_limit'] < $used) throw new \DomainException('The total limit cannot be lower than the ' . $used . ' uses so far.');
                $assignments = implode('=?,', array_keys($data)) . '=?';
                $this->db->prepare("UPDATE promotions SET $assignments,version=version+1,updated_by=? WHERE id=?")->execute([...array_values($data), $actorId, $id]);
            }
            (new AuditLogger($this->db))->log($before ? 'admin.promotion_updated' : 'admin.promotion_created', 'promotion', $id,
                ['before' => $before ? $this->describe($before) : null, 'after' => $this->describe($data)], 'admin', $actorId);
            $this->db->commit();
        } catch (\PDOException $error) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            if ((string) $error->getCode() === '23000') throw new \DomainException('Another promotion already uses this code.');
            throw $error;
        } catch (\Throwable $error) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $error;
        }
        (new RealtimeEvents($this->db))->publish('store', 'users');
        return $id;
    }

    /**
     * The price for one package and one account: with the code they entered, or with the best automatic offer.
     * With $lock (inside checkout's transaction) the chosen promotion rows are locked so limits cannot be overrun.
     * @return array{promotion:?array,listPriceMinor:int,priceMinor:int,discountMinor:int,bonusTokens:int,extraDays:int}
     */
    public function quote(int $userId, array $package, ?string $code, bool $lock = false): array
    {
        $list = (int) TokenStore::promotion($package)['display_price_minor'];
        $none = ['promotion' => null, 'listPriceMinor' => $list, 'priceMinor' => $list, 'discountMinor' => 0, 'bonusTokens' => 0, 'extraDays' => 0];
        if ($list < self::MIN_CHARGE || !empty($package['claim_enabled'])) {
            if ($code !== null) throw new \DomainException('Codes can only be used on paid packages.');
            return $none;
        }
        $suffix = $lock ? ' ORDER BY id FOR UPDATE' : ' ORDER BY id';
        if ($code !== null) {
            $query = $this->db->prepare('SELECT * FROM promotions WHERE code=?' . ($lock ? ' FOR UPDATE' : ''));
            $query->execute([$code]);
            $promotion = $query->fetch();
            if (!$promotion || $promotion['status'] === 'draft') throw new \DomainException('This code isn’t valid. Check it and try again.');
            $reason = $this->ineligible($promotion, $userId, (int) $package['id']);
            if ($reason !== null) throw new \DomainException($reason);
            return $this->priced($promotion, $list);
        }
        $best = $none;
        $candidates = $this->db->query("SELECT * FROM promotions WHERE code IS NULL AND status='active'
            AND (starts_at IS NULL OR starts_at<=UTC_TIMESTAMP()) AND (ends_at IS NULL OR ends_at>UTC_TIMESTAMP())" . $suffix)->fetchAll();
        foreach ($candidates as $promotion) {
            if ($this->ineligible($promotion, $userId, (int) $package['id']) !== null) continue;
            $priced = $this->priced($promotion, $list);
            // Lowest price wins; on a tie, more bonus Coin, then more days.
            if ($best['promotion'] === null || [$priced['priceMinor'], -$priced['bonusTokens'], -$priced['extraDays']] < [$best['priceMinor'], -$best['bonusTokens'], -$best['extraDays']]) $best = $priced;
        }
        return $best;
    }

    /** Automatic offers for a candidate's package list. Packages without one are left unchanged. */
    public function decorate(?int $userId, array $items): array
    {
        if ($userId === null || !$this->db->query("SELECT EXISTS(SELECT 1 FROM promotions WHERE code IS NULL AND status='active')")->fetchColumn()) return $items;
        foreach ($items as &$item) {
            $quote = $this->quote($userId, $item, null);
            if ($quote['promotion'] !== null) $item['offer'] = self::offer($quote);
        }
        return $items;
    }

    /** Candidate-facing shape of a quote. Never includes limits, segments or other accounts' data. */
    public static function offer(array $quote): array
    {
        $promotion = $quote['promotion'];
        return ['name' => $promotion['name'], 'code' => $promotion['code'], 'listPriceMinor' => $quote['listPriceMinor'], 'priceMinor' => $quote['priceMinor'],
            'discountMinor' => $quote['discountMinor'], 'bonusTokens' => $quote['bonusTokens'], 'extraDays' => $quote['extraDays'], 'endsAt' => $promotion['ends_at']];
    }

    /** Called by checkout, in its transaction, after the order row exists. */
    public function recordRedemption(array $quote, int $orderId, int $userId): void
    {
        if ($quote['promotion'] === null) return;
        $this->db->prepare('INSERT INTO promotion_redemptions (promotion_id,user_id,order_id,discount_minor,bonus_tokens,extra_days) VALUES (?,?,?,?,?,?)')
            ->execute([(int) $quote['promotion']['id'], $userId, $orderId, $quote['discountMinor'], $quote['bonusTokens'], $quote['extraDays']]);
    }

    /** The package snapshot an order grants, with the promotion's bonus Coin and extra days added. */
    public static function snapshot(array $snapshot, array $quote): array
    {
        $snapshot['bonus_tokens'] = (int) ($snapshot['bonus_tokens'] ?? 0) + $quote['bonusTokens'];
        if ($quote['extraDays'] > 0 && $snapshot['validity_days'] !== null) $snapshot['validity_days'] = (int) $snapshot['validity_days'] + $quote['extraDays'];
        return $snapshot;
    }

    /** Paid orders plus checkouts still open. */
    public function usage(int $promotionId, ?int $userId = null): int
    {
        $query = $this->db->prepare('SELECT COUNT(*) FROM promotion_redemptions r JOIN payment_orders o ON o.id=r.order_id WHERE r.promotion_id=?'
            . ($userId === null ? '' : ' AND r.user_id=?') . ' AND ' . self::COUNTED);
        $query->execute($userId === null ? [$promotionId] : [$promotionId, $userId]);
        return (int) $query->fetchColumn();
    }

    /** Null when the account can use the promotion on this package; otherwise the reason, in words a candidate understands. */
    private function ineligible(array $promotion, int $userId, int $packageId): ?string
    {
        if ($promotion['status'] !== 'active') return 'This code is no longer available.';
        if ($promotion['starts_at'] && strtotime($promotion['starts_at'] . ' UTC') > time()) return 'This code isn’t active yet.';
        if ($promotion['ends_at'] && strtotime($promotion['ends_at'] . ' UTC') <= time()) return 'This code has ended.';
        $packages = $promotion['package_ids'] === null ? null : json_decode((string) $promotion['package_ids'], true);
        if (is_array($packages) && !in_array($packageId, array_map('intval', $packages), true)) return 'This code can’t be used on this package.';
        if ($promotion['segment_id'] !== null && !(new UserDirectory($this->db))->inSegment((int) $promotion['segment_id'], $userId)) return 'This code isn’t available for your account.';
        if ($promotion['first_purchase_only']) {
            $paid = $this->db->prepare("SELECT EXISTS(SELECT 1 FROM payment_orders WHERE user_id=? AND state='paid')");
            $paid->execute([$userId]);
            if ($paid->fetchColumn()) return 'This code is only for your first purchase.';
        }
        if ($promotion['total_limit'] !== null && $this->usage((int) $promotion['id']) >= (int) $promotion['total_limit']) return 'This code has been fully used.';
        if ($this->usage((int) $promotion['id'], $userId) >= (int) $promotion['per_user_limit']) return 'You’ve already used this code.';
        return null;
    }

    private function priced(array $promotion, int $list): array
    {
        $off = self::discount($promotion, $list);
        return ['promotion' => $promotion, 'listPriceMinor' => $list, 'priceMinor' => $list - $off, 'discountMinor' => $off,
            'bonusTokens' => (int) $promotion['bonus_tokens'], 'extraDays' => (int) $promotion['extra_days']];
    }

    private function validate(array $body): array
    {
        $name = Sanitizer::cleanText((string) ($body['name'] ?? ''), false, 80);
        if (mb_strlen($name) < 3) throw new \DomainException('Name the promotion with at least 3 characters. Candidates see this name.');
        $code = self::code($body['code'] ?? null);
        $status = $body['status'] ?? 'draft';
        if (!in_array($status, self::STATUSES, true)) throw new \DomainException('Choose a valid status.');
        $type = $body['discountType'] ?? 'none';
        if (!in_array($type, self::DISCOUNTS, true)) throw new \DomainException('Choose a discount type.');
        $int = static fn(string $key, int $min, int $max, ?int $default = 0): ?int => ($body[$key] ?? null) === null || ($body[$key] ?? null) === ''
            ? $default : (is_int($body[$key]) && $body[$key] >= $min && $body[$key] <= $max ? $body[$key] : throw new \DomainException("Check the value for $key."));
        $value = $type === 'none' ? 0 : ($type === 'percent' ? $int('discountValue', 1, 90) : $int('discountValue', 1, 10000000));
        if ($type !== 'none' && $value < 1) throw new \DomainException($type === 'percent' ? 'Choose 1% to 90% off.' : 'Enter an amount off.');
        $bonus = $int('bonusTokens', 0, 10000);
        $days = $int('extraDays', 0, 3650);
        if ($value === 0 && $bonus === 0 && $days === 0) throw new \DomainException('Give at least one benefit: a discount, bonus Coin or extra days.');
        $packages = $body['packageIds'] ?? null;
        if ($packages !== null) {
            if (!is_array($packages) || $packages === [] || count($packages) > 50 || array_filter($packages, static fn($id) => !is_int($id) || $id < 1)) throw new \DomainException('Choose the packages this applies to, or all packages.');
            $packages = array_values(array_unique($packages));
            sort($packages);
            $found = $this->db->prepare('SELECT COUNT(*) FROM token_packages WHERE id IN (' . implode(',', array_fill(0, count($packages), '?')) . ')');
            $found->execute($packages);
            if ((int) $found->fetchColumn() !== count($packages)) throw new \DomainException('One of the chosen packages no longer exists.');
        }
        $segment = $body['segmentId'] ?? null;
        if ($segment !== null) {
            $exists = $this->db->prepare('SELECT EXISTS(SELECT 1 FROM user_segments WHERE id=?)');
            $exists->execute([is_int($segment) ? $segment : 0]);
            if (!$exists->fetchColumn()) throw new \DomainException('Choose an existing segment, or everyone.');
        }
        $dates = [];
        foreach (['startsAt', 'endsAt'] as $key) $dates[] = self::utc($body[$key] ?? null);
        if ($dates[0] && $dates[1] && $dates[1] <= $dates[0]) throw new \DomainException('The promotion must end after it starts.');
        $total = $int('totalLimit', 1, 1000000, null);
        $perUser = $int('perUserLimit', 1, 100, 1);
        return ['name' => $name, 'code' => $code, 'status' => $status, 'discount_type' => $type, 'discount_value' => $value, 'bonus_tokens' => $bonus,
            'extra_days' => $days, 'package_ids' => $packages === null ? null : json_encode($packages, JSON_THROW_ON_ERROR), 'segment_id' => $segment,
            'first_purchase_only' => (int) (($body['firstPurchaseOnly'] ?? false) === true), 'starts_at' => $dates[0], 'ends_at' => $dates[1],
            'total_limit' => $total, 'per_user_limit' => $perUser];
    }

    /** ISO-8601 UTC (with or without milliseconds) to a MySQL UTC datetime. */
    public static function utc(mixed $value): ?string
    {
        if ($value === null || $value === '') return null;
        if (!is_string($value) || !preg_match('/^(\d{4}-\d{2}-\d{2})T(\d{2}:\d{2}:\d{2})(?:\.\d{1,3})?Z$/D', $value, $m)) throw new \DomainException('Choose a valid date and time.');
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $m[1] . ' ' . $m[2], new \DateTimeZone('UTC'));
        if (!$date || $date->format('Y-m-d H:i:s') !== $m[1] . ' ' . $m[2]) throw new \DomainException('Choose a valid date and time.');
        return $date->format('Y-m-d H:i:s');
    }

    /** Readable summary for the activity log's before/after. */
    private function describe(array $row): array
    {
        $benefit = match ($row['discount_type']) { 'percent' => $row['discount_value'] . '% off', 'fixed' => 'RM ' . number_format((int) $row['discount_value'] / 100, 2) . ' off', default => null };
        return array_filter(['name' => $row['name'], 'code' => $row['code'] ?? 'automatic offer', 'status' => $row['status'], 'discount' => $benefit,
            'bonus Coin' => (int) $row['bonus_tokens'] ?: null, 'extra days' => (int) $row['extra_days'] ?: null,
            'packages' => $row['package_ids'] === null ? 'all' : implode(', ', json_decode((string) $row['package_ids'], true)),
            'segment' => $row['segment_id'], 'first purchase only' => (bool) $row['first_purchase_only'], 'starts' => $row['starts_at'], 'ends' => $row['ends_at'],
            'total limit' => $row['total_limit'], 'per account' => (int) $row['per_user_limit']], static fn($v) => $v !== null && $v !== false);
    }

    private function present(array $row, array $segments): array
    {
        return ['id' => (int) $row['id'], 'name' => $row['name'], 'code' => $row['code'], 'status' => $row['status'], 'state' => self::state($row),
            'discountType' => $row['discount_type'], 'discountValue' => (int) $row['discount_value'], 'bonusTokens' => (int) $row['bonus_tokens'], 'extraDays' => (int) $row['extra_days'],
            'packageIds' => $row['package_ids'] === null ? null : array_map('intval', json_decode((string) $row['package_ids'], true)),
            'segmentId' => $row['segment_id'] === null ? null : (int) $row['segment_id'], 'segmentName' => $row['segment_id'] === null ? null : ($segments[(int) $row['segment_id']] ?? null),
            'firstPurchaseOnly' => (bool) $row['first_purchase_only'], 'startsAt' => $row['starts_at'], 'endsAt' => $row['ends_at'],
            'totalLimit' => $row['total_limit'] === null ? null : (int) $row['total_limit'], 'perUserLimit' => (int) $row['per_user_limit'], 'version' => (int) $row['version'],
            'paidCount' => (int) $row['paid_count'], 'openCount' => (int) $row['open_count'], 'revenueMinor' => (int) $row['revenue_minor'], 'discountGivenMinor' => (int) $row['discount_given_minor']];
    }
}
