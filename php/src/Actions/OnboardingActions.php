<?php
declare(strict_types=1);

namespace ReGen\Actions;

use ReGen\{ConcurrentUpdate, Http, InterfaceText, Onboarding, RateLimiter, Sanitizer, Session};

/** Welcome flow: candidate steps, the server-side hold on product areas, and administration. */
trait OnboardingActions
{
    /** Runs for every signed-in candidate API request. */
    private function onboardingRoutes(string $path, string $method): void
    {
        if (!str_starts_with($path, '/api/onboarding')) {
            if (Onboarding::holdsApi($path) && (new Onboarding($this->db))->gate(Session::userId()) !== null) {
                Http::json(['success' => false, 'code' => 'ONBOARDING_REQUIRED', 'redirect' => '/welcome',
                    'message' => InterfaceText::text('welcome.held')], 403);
            }
            return;
        }
        $userId = (int) Session::userId();
        $onboarding = new Onboarding($this->db);
        try {
            if ($method !== 'GET') RateLimiter::enforce('onboarding-minute', (string) $userId, 60, 60);
            if ($path === '/api/onboarding/answers' && $method === 'POST') {
                $body = Http::jsonBody();
                if (!is_int($body['questionId'] ?? null) || !is_string($body['option'] ?? null) || !is_string($body['detail'] ?? '')) {
                    throw new \DomainException('Choose one of the listed answers.');
                }
                $onboarding->answer($userId, $body['questionId'], $body['option'], $body['detail'] ?? '');
            } elseif ($path === '/api/onboarding/decline' && $method === 'POST') {
                $onboarding->decline($userId);
            } elseif ($path === '/api/onboarding/dismiss-suggestion' && $method === 'POST') {
                $onboarding->dismissSuggestion($userId);
            } elseif (!($path === '/api/onboarding' && $method === 'GET')) {
                Http::json(['success' => false, 'message' => 'Not found'], 404);
            }
            $view = $onboarding->view($userId, InterfaceText::language());
            if (in_array($view['stage'], ['terms', 'questions'], true)) $onboarding->start($userId);
            Http::json(['success' => true, ...$view]);
        } catch (ConcurrentUpdate $error) {
            Http::json(['success' => false, 'message' => $error->getMessage()], 409);
        } catch (\DomainException $error) {
            Http::json(['success' => false, 'message' => $error->getMessage()], 422);
        } catch (\PDOException $error) {
            \ReGen\ErrorReporter::report($error, 'onboarding');
            Http::json(['success' => false, 'message' => InterfaceText::text('welcome.saveError')], 503);
        }
    }

    private function enforceOnboardingPage(string $path): void
    {
        $stage = (new Onboarding($this->db))->gate(Session::userId());
        if ($path === '/welcome') {
            if ($stage === null) Http::redirect('/dashboard', 303);
        } elseif ($stage !== null && Onboarding::holdsPage($stage, $path)) {
            Http::redirect('/welcome', 303);
        }
    }

    private function adminOnboardingRoutes(string $path, string $method): void
    {
        $profile = preg_match('#^/api/admin/users/([1-9]\d{0,9})/onboarding$#D', $path, $user) === 1;
        if (!$profile && !preg_match('#^/api/admin/onboarding(?:/|$)#', $path)) return;
        try {
            $onboarding = new Onboarding($this->db);
            $adminId = (int) Session::adminId();
            if ($profile && $method === 'GET') Http::json(['success' => true, ...$onboarding->forUser((int) $user[1])]);
            if ($path === '/api/admin/onboarding' && $method === 'GET') {
                $days = (int) ($_GET['days'] ?? 0);
                $offers = $this->db->query('SELECT p.*,(SELECT COUNT(*) FROM package_claims c WHERE c.package_id=p.id) AS claim_count
                    FROM token_packages p WHERE p.claim_enabled=1 ORDER BY p.highlighted DESC,p.sort_order,p.id')->fetchAll();
                $storeOpen = (new \ReGen\TokenStore($this->db))->policy()['enabled'];
                Http::json(['success' => true, 'settings' => $onboarding->settings(), 'questions' => $onboarding->questions(),
                    'totals' => $onboarding->totals(in_array($days, [7, 30, 90], true) ? $days : 0),
                    'offers' => array_map(static function (array $row) use ($storeOpen): array {
                        $state = \ReGen\PackageClaims::state($row, (int) $row['claim_count']);
                        return ['name' => $row['name'], 'state' => $storeOpen ? $state['state'] : 'paused', 'remaining' => $state['remaining']];
                    }, $offers)]);
            }
            if ($path === '/api/admin/onboarding/responses' && $method === 'GET') {
                Http::json(['success' => true, ...$onboarding->responses((int) ($_GET['page'] ?? 1), (string) ($_GET['status'] ?? ''),
                    Sanitizer::cleanText($_GET['q'] ?? '', false, 120))]);
            }
            if ($path === '/api/admin/onboarding/settings' && $method === 'PUT') {
                $onboarding->saveSettings(Http::jsonBody(), $adminId);
                Http::json(['success' => true]);
            }
            if ($path === '/api/admin/onboarding/questions' && $method === 'POST') {
                Http::json(['success' => true, 'id' => $onboarding->saveQuestion(null, Http::jsonBody(), $adminId)], 201);
            }
            if (preg_match('#^/api/admin/onboarding/questions/([1-9]\d{0,9})$#D', $path, $match) && $method === 'PUT') {
                Http::json(['success' => true, 'id' => $onboarding->saveQuestion((int) $match[1], Http::jsonBody(), $adminId)]);
            }
            if ($path === '/api/admin/onboarding/order' && $method === 'PUT') {
                $onboarding->reorder(Http::jsonBody()['ids'] ?? null, $adminId);
                Http::json(['success' => true]);
            }
        } catch (ConcurrentUpdate $error) {
            Http::json(['success' => false, 'message' => $error->getMessage()], 409);
        } catch (\OutOfBoundsException $error) {
            Http::json(['success' => false, 'message' => $error->getMessage()], 404);
        } catch (\DomainException $error) {
            Http::json(['success' => false, 'message' => $error->getMessage()], 422);
        }
    }
}
