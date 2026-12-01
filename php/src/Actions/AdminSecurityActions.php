<?php
declare(strict_types=1);

namespace ReGen\Actions;

use ReGen\{AdminAccess, AdminRoutes, ConcurrentUpdate, Http, RateLimiter, Sanitizer, Session};
use ReGen\Admin\{AdminSessions, PermissionRegistry, RoleService, SecretBox, TwoFactorService};

/** Admin v3 phase A2: two-factor sign-in, step-up, sessions, roles and delegated access. */
trait AdminSecurityActions
{
    private function twoFactor(): TwoFactorService
    {
        return new TwoFactorService($this->db, new SecretBox($this->projectRoot));
    }

    /** Second sign-in step: the password was accepted, now the authenticator or recovery code. */
    private function adminTwoFactorChallenge(): never
    {
        RateLimiter::enforce('admin-2fa-ip', RateLimiter::clientIdentity(), 10, 900);
        $adminId = Session::adminPendingId();
        if ($adminId === null) {
            Http::json(['success' => false, 'code' => 'ADMIN_SIGN_IN_EXPIRED', 'message' => 'Your sign-in expired. Enter your email and password again.'], 401);
        }
        Session::countAdminPendingAttempt();
        $code = Sanitizer::cleanText((string) (Http::jsonBody()['code'] ?? ''), false, 20);
        if (!$this->twoFactor()->verify($adminId, $code)) {
            Http::json(['success' => false, 'message' => 'That code did not work. Enter the newest 6-digit code from your authenticator app, or a recovery code.'], 401);
        }
        $admin = $this->admins->findById($adminId);
        if ($admin === null || ($admin['status'] ?? '') !== 'active') Http::json(['success' => false, 'message' => 'This admin account is disabled.'], 403);
        $this->startAdminSession($admin);
        Http::json(['success' => true, 'csrfToken' => Session::csrfToken()]);
    }

    private function startAdminSession(array $admin): void
    {
        Session::establishAdmin($admin);
        (new AdminSessions($this->db))->start((int) $admin['id'], Session::adminSessionKey(), (string) ($_SERVER['HTTP_USER_AGENT'] ?? ''));
        $this->db->prepare('UPDATE admins SET failed_logins = 0, locked_until = NULL WHERE id = ?')->execute([(int) $admin['id']]);
        $this->admins->recordLogin((int) $admin['id']);
        $this->audit->log('admin.login_success', 'admin', (int) $admin['id'], ['twoFactor' => !empty($admin['totp_enabled_at'])], 'admin', (int) $admin['id']);
    }

    /** Runs after authentication and permission checks for every admin API request. */
    private function adminSecurityGate(array $admin, string $path, string $method): void
    {
        $enrolmentRoutes = ['/api/admin/me', '/api/admin/password', '/api/admin/auth/logout', '/api/admin/session/active',
            '/api/admin/two-factor/setup', '/api/admin/two-factor/enable'];
        if (empty($admin['totp_enabled_at']) && !in_array($path, $enrolmentRoutes, true)) {
            Http::json(['success' => false, 'code' => 'ADMIN_TWO_FACTOR_SETUP_REQUIRED', 'message' => 'Set up two-factor sign-in before using administration.'], 428);
        }
        if (AdminRoutes::requiresStepUp($path, $method) && !Session::adminStepUpFresh(AdminRoutes::STEP_UP_SECONDS)) {
            Http::json(['success' => false, 'code' => 'ADMIN_STEP_UP_REQUIRED', 'message' => 'Confirm it is you with your authenticator code to continue.'], 428);
        }
    }

    private function adminSecurityRoutes(string $path, string $method): void
    {
        $actorId = Session::adminId();
        try {
            if ($path === '/api/admin/auth/step-up' && $method === 'POST') {
                RateLimiter::enforce('admin-step-up', (string) $actorId, 10, 900);
                if (!$this->twoFactor()->verify($actorId, (string) (Http::jsonBody()['code'] ?? ''))) {
                    Http::json(['success' => false, 'message' => 'That code did not work. Enter the newest 6-digit code from your authenticator app.'], 401);
                }
                Session::markAdminStepUp();
                Http::json(['success' => true]);
            }
            if ($path === '/api/admin/two-factor/setup' && $method === 'POST') {
                $admin = $this->admins->findByEmail((string) ($_SESSION['adminEmail'] ?? ''));
                if (!empty($admin['totp_enabled_at'])) Http::json(['success' => false, 'message' => 'Two-factor sign-in is already on.'], 409);
                $_SESSION['adminTotpSetup'] = ['secret' => \ReGen\Admin\Totp::generateSecret(), 'until' => time() + 900];
                Http::json(['success' => true, ...$this->twoFactor()->setupDetails($admin, $_SESSION['adminTotpSetup']['secret'])]);
            }
            if ($path === '/api/admin/two-factor/enable' && $method === 'POST') {
                RateLimiter::enforce('admin-2fa-enable', (string) $actorId, 10, 900);
                $setup = $_SESSION['adminTotpSetup'] ?? null;
                if (!is_array($setup) || ($setup['until'] ?? 0) < time()) Http::json(['success' => false, 'message' => 'The setup key expired. Start setup again.'], 410);
                $codes = $this->twoFactor()->enable($actorId, (string) $setup['secret'], (string) (Http::jsonBody()['code'] ?? ''));
                unset($_SESSION['adminTotpSetup']);
                Session::markAdminStepUp();
                Http::json(['success' => true, 'recoveryCodes' => $codes]);
            }
            if ($path === '/api/admin/two-factor/recovery-codes' && $method === 'POST') {
                Http::json(['success' => true, 'recoveryCodes' => $this->twoFactor()->regenerateRecoveryCodes($actorId)]);
            }
            if ($path === '/api/admin/account/sessions' && $method === 'GET') {
                Http::json(['success' => true, 'sessions' => (new AdminSessions($this->db))->list($actorId, Session::adminSessionKey()),
                    'recoveryCodesLeft' => $this->twoFactor()->recoveryCodesLeft($actorId)]);
            }
            if (preg_match('#^/api/admin/account/sessions/(\d+)/revoke$#D', $path, $match) && $method === 'POST') {
                if (!(new AdminSessions($this->db))->revoke((int) $match[1], $actorId, $actorId, 'revoked_by_owner')) Http::json(['success' => false, 'message' => 'That session has already ended.'], 404);
                Http::json(['success' => true]);
            }
            if ($path === '/api/admin/account/sessions/revoke-others' && $method === 'POST') {
                $count = (new AdminSessions($this->db))->revokeAll($actorId, 'revoked_by_owner', Session::adminSessionKey());
                $this->audit->log('admin.sessions_revoked', 'admin', $actorId, ['count' => $count, 'scope' => 'other_own_sessions']);
                Http::json(['success' => true, 'revoked' => $count]);
            }

            // Super administrator only: roles and delegated access.
            if ($path === '/api/admin/permissions' && $method === 'GET') Http::json(['success' => true, 'groups' => PermissionRegistry::groups()]);
            $roles = new RoleService($this->db);
            if ($path === '/api/admin/roles' && $method === 'GET') Http::json(['success' => true, 'roles' => $roles->list(), 'groups' => PermissionRegistry::groups()]);
            if ($path === '/api/admin/roles' && $method === 'POST') Http::json(['success' => true, 'id' => $roles->create(Http::jsonBody(), $actorId)], 201);
            if (preg_match('#^/api/admin/roles/(\d+)$#D', $path, $match)) {
                if ($method === 'PUT') { $roles->update((int) $match[1], Http::jsonBody(), $actorId); Http::json(['success' => true]); }
                if ($method === 'DELETE') { $roles->delete((int) $match[1], $actorId); Http::json(['success' => true]); }
            }
            if (preg_match('#^/api/admin/admins/(\d+)/(access|networks|two-factor/reset|sessions|sessions/revoke)$#D', $path, $match)) {
                $targetId = (int) $match[1];
                $target = $this->admins->adminById($targetId);
                if ($target === null) Http::json(['success' => false, 'message' => 'Administrator not found.'], 404);
                $action = $match[2];
                if ($action === 'access' && $method === 'PUT') {
                    $roles->assign($targetId, Http::jsonBody(), $actorId);
                    (new AdminSessions($this->db))->revokeAll($targetId, 'access_changed');
                    Http::json(['success' => true, 'access' => (new AdminAccess($this->db))->assignment($targetId)]);
                }
                if ($action === 'networks' && $method === 'PUT') {
                    $list = AdminSessions::parseNetworks((string) (Http::jsonBody()['networks'] ?? ''));
                    if ($targetId === $actorId && $list !== [] && !AdminSessions::networkAllowed(implode(',', $list), RateLimiter::clientIdentity())) {
                        throw new \DomainException('Your current network is not in this list, so saving it would sign you out. Add your current network first.');
                    }
                    $this->db->prepare('UPDATE admins SET allowed_networks = ? WHERE id = ?')->execute([$list === [] ? null : implode(', ', $list), $targetId]);
                    $this->audit->log('admin.networks_updated', 'admin', $targetId, ['before' => $target['allowed_networks'] ?? null, 'after' => $list]);
                    Http::json(['success' => true]);
                }
                if ($action === 'two-factor/reset' && $method === 'POST') {
                    if ($targetId === $actorId) throw new \DomainException('Use My account to replace your own recovery codes. Another super administrator must reset your authenticator.');
                    $reason = Sanitizer::cleanText((string) (Http::jsonBody()['reason'] ?? ''), false, 300);
                    if (mb_strlen($reason) < 10) throw new \DomainException('Explain why the authenticator is being reset, in at least 10 characters.');
                    $this->twoFactor()->reset($targetId, $actorId, $reason);
                    Http::json(['success' => true]);
                }
                if ($action === 'sessions' && $method === 'GET') Http::json(['success' => true, 'sessions' => (new AdminSessions($this->db))->list($targetId)]);
                if ($action === 'sessions/revoke' && $method === 'POST') {
                    if ($targetId === $actorId) throw new \DomainException('Use My account to end your own sessions.');
                    $count = (new AdminSessions($this->db))->revokeAll($targetId, 'revoked_by_admin');
                    $this->audit->log('admin.sessions_revoked', 'admin', $targetId, ['count' => $count, 'scope' => 'all']);
                    Http::json(['success' => true, 'revoked' => $count]);
                }
            }
        } catch (ConcurrentUpdate $error) {
            Http::json(['success' => false, 'message' => $error->getMessage()], 409);
        } catch (\DomainException $error) {
            Http::json(['success' => false, 'message' => $error->getMessage()], 422);
        }
    }
}
