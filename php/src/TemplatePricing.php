<?php
declare(strict_types=1);
namespace ReGen;

use PDO;

/**
 * Price of each resume template (admin v3, phase A5).
 *  - standard: follows the Basic/Premium collection rules of the account's packages (the default)
 *  - free:     anyone can use the design
 *  - coin:     package rules first; otherwise the design can be bought once with Coin and kept
 */
final class TemplatePricing
{
    public const MODES = ['standard', 'free', 'coin'];
    public const KEY_PREFIX = 'template:';

    public function __construct(private readonly PDO $db) {}

    /** @return array<string,array{mode:string,cost:int,version:int}> keyed by template id, every template included */
    public function all(): array
    {
        $rows = [];
        try {
            $rows = $this->db->query('SELECT template_id, mode, coin_cost, version FROM template_prices')->fetchAll(PDO::FETCH_UNIQUE);
        } catch (\PDOException) {
            // Before migration 035 every template follows the standard rules.
        }
        $result = [];
        foreach (TemplateCatalog::all() as $template) {
            $row = $rows[$template['id']] ?? null;
            $mode = in_array($row['mode'] ?? null, self::MODES, true) ? $row['mode'] : 'standard';
            $result[$template['id']] = ['mode' => $mode, 'cost' => $mode === 'coin' ? (int) $row['coin_cost'] : 0, 'version' => (int) ($row['version'] ?? 0)];
        }
        return $result;
    }

    /** Designs this account bought individually with Coin. @return list<string> */
    public function owned(int $userId): array
    {
        try {
            $q = $this->db->prepare("SELECT template_id FROM user_template_library WHERE user_id=? AND source='coin'");
            $q->execute([$userId]);
            return $q->fetchAll(PDO::FETCH_COLUMN);
        } catch (\PDOException) {
            return [];
        }
    }

    /** Shape the candidate Coin dialog understands (same fields as a feature price). */
    public function offer(string $id, ?int $userId = null): ?array
    {
        $price = $this->all()[$id] ?? null;
        if ($price === null || $price['mode'] !== 'coin') return null;
        $template = TemplateCatalog::get($id);
        $owned = $userId !== null && in_array($id, $this->owned($userId), true);
        return ['key' => self::KEY_PREFIX . $id, 'name' => $template['name'] . ' design', 'mode' => 'unlock', 'cost' => $price['cost'], 'version' => $price['version'],
            'unlocked' => $owned, 'credits' => 0, 'packageUnlocked' => false, 'packageUses' => 0, 'packageIncluded' => false,
            'accessState' => $owned ? 'unlocked' : 'token_fallback', 'accessAllowed' => true, 'template' => $id];
    }

    /** @return array<string,array> offers for every Coin-priced design, for the candidate price list */
    public function offers(int $userId): array
    {
        $offers = [];
        foreach ($this->all() as $id => $price) if ($price['mode'] === 'coin') $offers[self::KEY_PREFIX . $id] = $this->offer($id, $userId);
        return $offers;
    }

    public function save(string $id, array $body, int $actorId): void
    {
        if (!TemplateCatalog::valid($id)) throw new \DomainException('Choose an existing template.');
        $mode = $body['mode'] ?? '';
        $cost = $body['cost'] ?? 0;
        if (!in_array($mode, self::MODES, true)) throw new \DomainException('Choose standard rules, free, or a Coin price.');
        if ($mode === 'coin' && (!is_int($cost) || $cost < 1 || $cost > 10000)) throw new \DomainException('Set a Coin price from 1 to 10,000.');
        $this->db->beginTransaction();
        try {
            $this->db->prepare('INSERT IGNORE INTO template_prices (template_id) VALUES (?)')->execute([$id]);
            $read = $this->db->prepare('SELECT mode, coin_cost, version FROM template_prices WHERE template_id=? FOR UPDATE');
            $read->execute([$id]);
            $before = $read->fetch();
            if ((int) $before['version'] !== (int) ($body['version'] ?? -1)) throw new ConcurrentUpdate('This template price changed. Reopen it before saving.');
            $this->db->prepare('UPDATE template_prices SET mode=?, coin_cost=?, version=version+1, updated_by=? WHERE template_id=?')
                ->execute([$mode, $mode === 'coin' ? $cost : 0, $actorId, $id]);
            (new AuditLogger($this->db))->log('admin.template_price_updated', 'template', $id, [
                'before' => ['rule' => $before['mode'], 'coin' => (int) $before['coin_cost']],
                'after' => ['rule' => $mode, 'coin' => $mode === 'coin' ? $cost : 0],
            ], 'admin', $actorId);
            (new RealtimeEvents($this->db))->publish('templates', 'users');
            (new RealtimeEvents($this->db))->publish('pricing', 'admin');
            $this->db->commit();
        } catch (\Throwable $error) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $error;
        }
    }

    /** Buy one design with Coin. Idempotent per reference, like feature purchases. */
    public function purchase(int $userId, string $key, int $version, string $reference): array
    {
        $id = substr($key, strlen(self::KEY_PREFIX));
        if (!str_starts_with($key, self::KEY_PREFIX) || !TemplateCatalog::valid($id) || !preg_match('/^[a-zA-Z0-9-]{16,64}$/D', $reference)) {
            throw new \DomainException('Choose a design and a valid purchase reference.');
        }
        if (in_array('templates', (new FeatureBlocks($this->db))->keys($userId), true)) throw new \DomainException('Templates are turned off for your account. Contact Support for help.');
        $this->db->beginTransaction();
        try {
            $wallet = new BonusCreditService($this->db);
            $wallet->lock($userId);
            $q = $this->db->prepare('SELECT user_id, feature_key, price_version FROM token_access_purchases WHERE request_key=?');
            $q->execute([$reference]);
            if ($previous = $q->fetch()) {
                if ((int) $previous['user_id'] !== $userId || $previous['feature_key'] !== $key || (int) $previous['price_version'] !== $version) throw new \DomainException('That purchase reference is already in use.');
                $this->db->commit();
                return ['duplicate' => true, 'feature' => $key];
            }
            $q = $this->db->prepare('SELECT mode, coin_cost, version FROM template_prices WHERE template_id=? LOCK IN SHARE MODE');
            $q->execute([$id]);
            $price = $q->fetch();
            if (!$price || $price['mode'] !== 'coin') throw new \DomainException('This design is not sold individually. View packages to use it.');
            if ((int) $price['version'] !== $version) throw new ConcurrentUpdate('The price of this design changed. Review the current price before continuing.');
            if (in_array($id, $this->owned($userId), true)) {
                $this->db->commit();
                return ['duplicate' => true, 'feature' => $key];
            }
            $cost = (int) $price['coin_cost'];
            $available = (int) $wallet->balance($userId)['available'];
            if ($available < $cost) throw new \DomainException('This design costs ' . $cost . ' Coin. You have ' . $available . ' Coin available.');
            $wallet->adjust($userId, -$cost, 'Design: ' . TemplateCatalog::get($id)['name'], 'template_purchase', 'template:' . $reference);
            $this->db->prepare("INSERT INTO user_template_library (user_id, template_id, source) VALUES (?, ?, 'coin') ON DUPLICATE KEY UPDATE source='coin'")->execute([$userId, $id]);
            $this->db->prepare('INSERT INTO token_access_purchases (request_key,user_id,feature_key,mode,token_cost,price_version) VALUES (?,?,?,?,?,?)')
                ->execute([$reference, $userId, $key, 'unlock', $cost, $version]);
            (new AuditLogger($this->db))->log('store.template_purchased', 'template', $id, ['cost' => $cost], 'user', $userId);
            (new RealtimeEvents($this->db))->publish('wallet', 'user', $userId);
            (new RealtimeEvents($this->db))->publish('store', 'user', $userId);
            $this->db->commit();
            return ['duplicate' => false, 'feature' => $key];
        } catch (\Throwable $error) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $error;
        }
    }

    /** How many accounts bought each design, for the admin list. @return array<string,int> */
    public function ownerCounts(): array
    {
        try {
            return array_map('intval', $this->db->query("SELECT template_id, COUNT(*) FROM user_template_library WHERE source='coin' GROUP BY template_id")->fetchAll(PDO::FETCH_KEY_PAIR));
        } catch (\PDOException) {
            return [];
        }
    }
}
