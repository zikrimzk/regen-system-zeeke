<?php
declare(strict_types=1);

namespace ReGen\Actions;

use ReGen\{ConcurrentUpdate, FeaturePricing, Http, MochiPolicy, PriceSchedules, Promotions, RateLimiter, Session, TemplateCatalog, TemplatePricing};
use ReGen\Admin\UserDirectory;

/** Admin v3 phase A6: coupons and automatic offers, and scheduled price changes. */
trait AdminPromotionActions
{
    private function adminPromotionRoutes(string $path, string $method): void
    {
        if (!preg_match('#^/api/admin/(?:promotions|price-schedules)(?:/|$)#', $path)) return;
        $actor = Session::adminId();
        try {
            if ($path === '/api/admin/promotions') {
                $promotions = new Promotions($this->db);
                if ($method === 'GET') {
                    $kind = in_array($_GET['kind'] ?? '', ['codes', 'offers'], true) ? $_GET['kind'] : 'all';
                    Http::json(['success' => true, ...$promotions->listing((int) ($_GET['page'] ?? 1), $kind),
                        'packages' => $this->db->query('SELECT id, name, price_minor, currency, active, claim_enabled FROM token_packages ORDER BY sort_order, id')->fetchAll(),
                        'segments' => array_map(static fn(array $s): array => ['id' => $s['id'], 'name' => $s['name']], (new UserDirectory($this->db))->segments(false))]);
                }
                if ($method === 'POST') {
                    RateLimiter::enforce('admin-promotion-save', (string) $actor, 60, 600);
                    Http::json(['success' => true, 'id' => $promotions->save(null, Http::jsonBody(), $actor)], 201);
                }
            }
            if (preg_match('#^/api/admin/promotions/(\d+)$#D', $path, $m) && $method === 'PUT') {
                RateLimiter::enforce('admin-promotion-save', (string) $actor, 60, 600);
                Http::json(['success' => true, 'id' => (new Promotions($this->db))->save((int) $m[1], Http::jsonBody(), $actor)]);
            }
            if ($path === '/api/admin/price-schedules') {
                $schedules = new PriceSchedules($this->db);
                if ($method === 'GET') {
                    $schedules->applyDue(5);
                    $features = [];
                    foreach ((new FeaturePricing($this->db))->all() as $key => $price) {
                        if (MochiPolicy::packageOnly($key)) continue;
                        $features[] = ['key' => $key, 'name' => $price['name'], 'mode' => $price['mode'], 'cost' => (int) $price['cost'], 'perUseAllowed' => (bool) $price['perUseAllowed']];
                    }
                    $templatePrices = (new TemplatePricing($this->db))->all();
                    Http::json(['success' => true, ...$schedules->listing(), 'targets' => [
                        'packages' => $this->db->query('SELECT id, name, price_minor, compare_price_minor, currency FROM token_packages ORDER BY sort_order, id')->fetchAll(),
                        'features' => $features,
                        'templates' => array_map(static fn(array $t): array => ['id' => $t['id'], 'name' => $t['name'], 'mode' => $templatePrices[$t['id']]['mode'], 'cost' => $templatePrices[$t['id']]['cost']], TemplateCatalog::all()),
                    ]]);
                }
                if ($method === 'POST') Http::json(['success' => true, 'id' => $schedules->create(Http::jsonBody(), $actor)], 201);
            }
            if (preg_match('#^/api/admin/price-schedules/(\d+)/cancel$#D', $path, $m) && $method === 'POST') {
                (new PriceSchedules($this->db))->cancel((int) $m[1], $actor);
                Http::json(['success' => true]);
            }
        } catch (ConcurrentUpdate $error) {
            Http::json(['success' => false, 'message' => $error->getMessage()], 409);
        } catch (\OutOfBoundsException $error) {
            Http::json(['success' => false, 'message' => 'This promotion no longer exists.'], 404);
        } catch (\DomainException $error) {
            Http::json(['success' => false, 'message' => $error->getMessage()], 422);
        }
    }
}
