<?php
declare(strict_types=1);

namespace ReGen\Admin;

use PDO;
use ReGen\{AuditLogger, BonusCreditService, EntitlementRules, FeatureBlocks, FeaturePricing, PackageAccess, RealtimeEvents, Sanitizer, TemplateAccess, TemplateCatalog, TemplatePricing};

/** Per-user access tools for administrators: give one feature to one person, and explain what someone can use. */
final class AccessTools
{
    public function __construct(private readonly PDO $db) {}

    /**
     * Gives one feature to one account as a manual grant, so it follows exactly the same rules as a package
     * (limit, reset, expiry) and can be revoked from the account's packages like any other grant.
     */
    public function give(int $userId, array $body, int $actorId): int
    {
        $key = (string) ($body['feature'] ?? '');
        if (!isset(FeaturePricing::CATALOGUE[$key])) throw new \DomainException('Choose a feature to give.');
        $uses = $body['uses'] ?? null;
        $features = PackageAccess::cleanFeatures([$key => $uses]);
        $rules = EntitlementRules::clean(isset($body['reset']) && $body['reset'] !== null ? [$key => ['reset' => $body['reset']]] : [], $features);
        $days = $body['days'] ?? null;
        if ($days !== null && (!is_int($days) || $days < 1 || $days > 3650)) throw new \DomainException('Choose 1 to 3,650 days, or no expiry.');
        $tiers = $key === 'templates' ? PackageAccess::cleanTemplateTiers($body['templateTiers'] ?? ['basic', 'premium']) : null;
        $reason = Sanitizer::cleanText((string) ($body['reason'] ?? ''), false, 300);
        if (mb_strlen($reason) < 5) throw new \DomainException('Explain why this access is given, in at least 5 characters.');
        $reference = (string) ($body['reference'] ?? '');
        if (!preg_match('/^[a-zA-Z0-9-]{16,64}$/D', $reference)) throw new \DomainException('Send a valid request reference.');
        $this->db->beginTransaction();
        try {
            (new BonusCreditService($this->db))->lock($userId);
            $exists = $this->db->prepare('SELECT id, user_id FROM package_grants WHERE request_key=?');
            $exists->execute(['manual-' . $reference]);
            if ($old = $exists->fetch()) {
                if ((int) $old['user_id'] !== $userId) throw new \DomainException('That request reference is already in use.');
                $this->db->commit();
                return (int) $old['id'];
            }
            $user = $this->db->prepare('SELECT id FROM users WHERE id=?');
            $user->execute([$userId]);
            if (!$user->fetchColumn()) throw new \OutOfBoundsException('User not found.');
            $expiry = $days === null ? null : gmdate('Y-m-d H:i:s', time() + $days * 86400);
            $name = 'Manual access: ' . FeaturePricing::CATALOGUE[$key][0];
            $this->db->prepare('INSERT INTO package_grants (user_id, package_id, package_name, expires_at, request_key, reason, granted_by, credited_tokens) VALUES (?, NULL, ?, ?, ?, ?, ?, 0)')
                ->execute([$userId, $name, $expiry, 'manual-' . $reference, $reason, $actorId]);
            $grantId = (int) $this->db->lastInsertId();
            $this->db->prepare('INSERT INTO package_entitlements (grant_id, feature_key, included_uses, template_tiers, reset_period) VALUES (?, ?, ?, ?, ?)')
                ->execute([$grantId, $key, $features[$key], $tiers === null ? null : json_encode($tiers, JSON_THROW_ON_ERROR), $rules[$key]['reset'] ?? null]);
            (new AuditLogger($this->db))->log('admin.feature_access_given', 'user', $userId, [
                'feature' => $key, 'uses' => $features[$key] ?? 'unlimited', 'reset' => $rules[$key]['reset'] ?? null, 'until' => $expiry, 'reason' => $reason, 'grantId' => $grantId,
            ], 'admin', $actorId);
            foreach (['store', 'pricing'] as $topic) (new RealtimeEvents($this->db))->publish($topic, 'user', $userId);
            $this->db->commit();
            return $grantId;
        } catch (\Throwable $error) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $error;
        }
    }

    /** Everything an administrator needs to answer "why can or can't this person use X?". */
    public function explain(int $userId): ?array
    {
        $user = $this->db->prepare("SELECT id, first_name, last_name, email, account_status FROM users WHERE id=?");
        $user->execute([$userId]);
        $row = $user->fetch(PDO::FETCH_ASSOC);
        if (!$row) return null;
        $prices = (new FeaturePricing($this->db))->all($userId);
        $templates = (new TemplateAccess($this->db))->catalogue($userId, null, $prices['templates']);
        $summary = [];
        foreach ($templates['items'] as $id => $decision) {
            $summary[] = ['id' => $id, 'name' => TemplateCatalog::get($id)['name'], 'tier' => TemplateCatalog::get($id)['tier'], 'allowed' => $decision['allowed'], 'state' => $decision['state'], 'label' => $decision['label'], 'cost' => $decision['cost']];
        }
        return [
            'user' => ['id' => (int) $row['id'], 'name' => trim($row['first_name'] . ' ' . $row['last_name']), 'email' => $row['email'], 'status' => $row['account_status']],
            'features' => array_values(array_map(static fn(array $p): array => [
                'key' => $p['key'], 'name' => $p['name'], 'allowed' => $p['accessAllowed'], 'state' => $p['accessState'], 'mode' => $p['mode'], 'cost' => $p['cost'],
                'packageName' => $p['packageName'], 'usesLeft' => $p['packageUses'], 'unlimited' => $p['packageUnlocked'], 'credits' => $p['credits'],
                'resetsAt' => $p['packageResetsAt'], 'requires' => $p['requires'],
            ], $prices)),
            'templates' => $summary,
            'grants' => (new PackageAccess($this->db))->grants($userId, 1, 50, false, true),
            'blocks' => (new FeatureBlocks($this->db))->list($userId),
            'wallet' => (new BonusCreditService($this->db))->balance($userId),
            'boughtDesigns' => (new TemplatePricing($this->db))->owned($userId),
        ];
    }
}
