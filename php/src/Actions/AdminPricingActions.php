<?php
declare(strict_types=1);

namespace ReGen\Actions;

use ReGen\{ConcurrentUpdate, FeatureBlocks, FeaturePricing, Http, RateLimiter, Session, TemplateCatalog, TemplatePricing};
use ReGen\Admin\AccessTools;

/** Admin v3 phase A5: template prices, access check, per-user feature access and blocks. */
trait AdminPricingActions
{
    private function adminPricingRoutes(string $path, string $method): void
    {
        if (!preg_match('#^/api/admin/(?:pricing/(?:templates|check)|users/\d+/(?:feature-access|blocks))#', $path)) return;
        $actor = Session::adminId();
        try {
            if ($method === 'GET') (new \ReGen\PriceSchedules($this->db))->applyDue(5);
            if ($path === '/api/admin/pricing/templates' && $method === 'GET') {
                $pricing = new TemplatePricing($this->db);
                $prices = $pricing->all();
                $owners = $pricing->ownerCounts();
                $items = array_map(static fn(array $t): array => ['id' => $t['id'], 'name' => $t['name'], 'tier' => $t['tier'], 'photo' => (bool) ($t['photo'] ?? false),
                    ...$prices[$t['id']], 'owners' => $owners[$t['id']] ?? 0], TemplateCatalog::all());
                Http::json(['success' => true, 'items' => $items, 'gallery' => (new FeaturePricing($this->db))->all()['templates']]);
            }
            if (preg_match('#^/api/admin/pricing/templates/([a-z0-9-]{2,40})$#D', $path, $m) && $method === 'PUT') {
                (new TemplatePricing($this->db))->save($m[1], Http::jsonBody(), $actor);
                Http::json(['success' => true]);
            }
            if ($path === '/api/admin/pricing/check' && $method === 'GET') {
                $userId = filter_var($_GET['userId'] ?? null, FILTER_VALIDATE_INT);
                if (!$userId) Http::json(['success' => false, 'message' => 'Choose an account to check.'], 422);
                $result = (new AccessTools($this->db))->explain($userId);
                if ($result === null) Http::json(['success' => false, 'message' => 'This account no longer exists.'], 404);
                Http::json(['success' => true, ...$result]);
            }
            if (preg_match('#^/api/admin/users/(\d+)/feature-access$#D', $path, $m) && $method === 'POST') {
                RateLimiter::enforce('admin-feature-access', (string) $actor, 60, 600);
                Http::json(['success' => true, 'grantId' => (new AccessTools($this->db))->give((int) $m[1], Http::jsonBody(), $actor)], 201);
            }
            if (preg_match('#^/api/admin/users/(\d+)/blocks$#D', $path, $m)) {
                $blocks = new FeatureBlocks($this->db);
                if ($method === 'GET') Http::json(['success' => true, 'items' => $blocks->list((int) $m[1]), 'blockable' => array_map(static fn(string $k): array => ['key' => $k, 'name' => FeaturePricing::CATALOGUE[$k][0]], FeatureBlocks::blockable())]);
                if ($method === 'POST') { $blocks->block((int) $m[1], Http::jsonBody(), $actor); Http::json(['success' => true, 'items' => $blocks->list((int) $m[1])], 201); }
            }
            if (preg_match('#^/api/admin/users/(\d+)/blocks/([a-z_]{2,50})$#D', $path, $m) && $method === 'DELETE') {
                $blocks = new FeatureBlocks($this->db);
                $blocks->unblock((int) $m[1], $m[2], $actor);
                Http::json(['success' => true, 'items' => $blocks->list((int) $m[1])]);
            }
        } catch (ConcurrentUpdate $error) {
            Http::json(['success' => false, 'message' => $error->getMessage()], 409);
        } catch (\OutOfBoundsException $error) {
            Http::json(['success' => false, 'message' => 'This account no longer exists.'], 404);
        } catch (\DomainException $error) {
            Http::json(['success' => false, 'message' => $error->getMessage()], 422);
        }
    }
}
