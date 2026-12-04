<?php
declare(strict_types=1);

namespace ReGen;

/** Explicit permissions for existing admin API actions. The session gate runs separately. */
final class AdminRoutes
{
    private const RULES = [
        // [path pattern below /api/admin, HTTP methods, required capabilities]
        ['/me|/alerts|/preferences|/work-queues|/account/sessions', 'GET', []],
        ['/alerts/read|/auth/logout|/session/active|/auth/step-up|/two-factor/setup|/two-factor/enable|/two-factor/recovery-codes|/account/sessions/\d+/revoke|/account/sessions/revoke-others', 'POST', []],
        ['/alerts(?:/\d+)?', 'DELETE', []],
        ['/password|/profile|/preferences', 'PUT', []],
        ['/insights/overview', 'GET', ['overview.view']],
        ['/insights/traffic', 'GET', ['analytics.view']],
        ['/insights/(?:growth|revenue|usage|retention|care)', 'GET', ['reports.view']],
        ['/insights/(?:growth|revenue|usage|retention|care|traffic)/export', 'GET', ['reports.view', 'reports.export']],
        ['/monitoring', 'GET', ['operations.view']],
        ['/monitoring/realtime-test', 'POST', ['operations.manage']],
        ['/onboarding', 'GET', ['onboarding.view']],
        ['/onboarding/responses', 'GET', ['onboarding.view', 'users.view']],
        ['/onboarding/settings|/onboarding/questions/\d+|/onboarding/order', 'PUT', ['onboarding.view', 'onboarding.manage']],
        ['/onboarding/questions', 'POST', ['onboarding.view', 'onboarding.manage']],
        ['/users/\d+/onboarding', 'GET', ['users.view']],
        ['/users/\d+/(?:resumes|letters)/\d+(?:/(?:preview|pdf))?', 'GET', ['users.view', 'users.documents']],
        ['/users|/users/\d+(?:/sessions|/bonus|/packages)?', 'GET', ['users.view']],
        ['/users/\d+/export', 'GET POST', ['users.export']],
        ['/users/directory(?:/meta)?|/users/\d+/profile|/segments', 'GET', ['users.view']],
        ['/users/export', 'GET', ['users.view', 'users.export']],
        ['/users/\d+/tags|/users/\d+/notes/\d+|/segments/\d+', 'PUT', ['users.view', 'users.manage']],
        ['/users/\d+/notes|/segments', 'POST', ['users.view', 'users.manage']],
        ['/users/\d+/notes/\d+|/segments/\d+', 'DELETE', ['users.view', 'users.manage']],
        ['/users|/users/\d+/(?:verification|password-reset|delete|revoke-sessions|reset-quota)', 'POST', ['users.manage']],
        ['/users/\d+/sessions/\d+/revoke', 'POST', ['users.manage']],
        ['/users/\d+', 'PATCH', ['users.manage']],
        ['/users/\d+/bonus', 'POST', ['users.manage', 'ai.manage']],
        ['/users/\d+/packages/catalogue', 'GET', ['users.view', 'users.packages']],
        ['/users/\d+/packages(?:/\d+/(?:adjust|replace|revoke))?', 'POST', ['users.view', 'users.packages']],
        ['/campaigns', 'GET', ['campaigns.view']],
        ['/campaigns', 'POST', ['campaigns.manage']],
        ['/campaigns/\d+', 'PUT', ['campaigns.manage']],
        ['/promotions', 'GET', ['promotions.view']],
        ['/promotions', 'POST', ['promotions.view', 'promotions.manage']],
        ['/promotions/\d+', 'PUT', ['promotions.view', 'promotions.manage']],
        ['/price-schedules', 'GET', ['pricing.view']],
        ['/price-schedules|/price-schedules/\d+/cancel', 'POST', ['pricing.view', 'pricing.manage']],
        ['/templates(?:/[a-z]+/preview)?', 'GET', ['templates.view']],
        ['/templates/[a-z]+', 'PATCH', ['templates.manage']],
        ['/templates/[a-z]+/resumes(?:/\d+/(?:preview|pdf))?', 'GET', ['templates.view', 'templates.resumes']],
        ['/settings/ai', 'GET', ['ai.view']],
        ['/settings/ai', 'PUT', ['ai.manage']],
        ['/features', 'GET', ['features.view']],
        ['/features/[a-z_]+', 'PUT', ['features.manage']],
        ['/features/[a-z_]+/downtimes', 'GET', ['features.view']],
        ['/features/[a-z_]+/downtimes|/features/downtimes/\d+/end', 'POST', ['features.view', 'features.manage']],
        ['/settings/(?:system|mochi(?:/user/[1-9][0-9]{0,9})?|support-attachments)|/maintenance(?:/preview)?', 'GET', ['system.view']],
        ['/settings/(?:system|mochi(?:/user/[1-9][0-9]{0,9})?|support-attachments|bootstrap-access)|/maintenance', 'PUT', ['system.manage']],
        ['/telegram', 'GET', ['system.view']],
        ['/telegram/settings', 'PUT', ['system.view', 'system.manage']],
        ['/telegram/(?:test|report|run|retry)', 'POST', ['system.view', 'system.manage']],
        ['/email(?:/config)?', 'GET', ['email.view']],
        ['/email/config', 'PUT', ['email.manage']],
        ['/email/test', 'POST', ['email.manage']],
        ['/email/templates|/email/deliveries', 'GET', ['email.view']],
        ['/email/templates/[a-z_]{3,40}/(?:en|ms)/preview', 'POST', ['email.view']],
        ['/email/templates/[a-z_]{3,40}/(?:en|ms)', 'PUT DELETE', ['email.view', 'email.manage']],
        ['/email/templates/[a-z_]{3,40}/(?:en|ms)/test', 'POST', ['email.view', 'email.manage']],
        ['/email/broadcasts', 'GET', ['notifications.view']],
        ['/email/broadcasts/estimate', 'POST', ['notifications.view']],
        ['/email/broadcasts|/email/broadcasts/\d+/cancel', 'POST', ['notifications.view', 'notifications.manage']],
        ['/notifications/policy', 'PUT', ['notifications.manage']],
        ['/notifications/retry', 'POST', ['notifications.manage']],
        ['/notifications/run', 'POST', ['notifications.manage']],
        ['/tickets(?:/configuration|/\d+(?:/attachments/\d+)?)?', 'GET', ['support.view']],
        ['/tickets/configuration', 'PUT', ['support.manage']],
        ['/tickets/\d+', 'PATCH POST', ['support.manage']],
        ['/tickets/\d+/reopen', 'POST', ['support.manage']],
        ['/feedback(?:/summary|/\d+/reviews)?', 'GET', ['feedback.view']],
        ['/feedback/export', 'GET', ['feedback.export']],
        ['/feedback/\d+', 'PATCH', ['feedback.manage']],
        ['/feedback/policy', 'PUT', ['feedback.manage']],
        ['/security', 'GET', ['security.view']],
        ['/security/blocks', 'POST', ['security.manage']],
        ['/security/blocks/[a-f0-9]{64}', 'DELETE', ['security.manage']],
        ['/security/incidents/\d+', 'PATCH', ['security.manage']],
        ['/security/incidents/check', 'POST', ['security.manage']],
        ['/security/incidents/\d+/check', 'POST', ['security.manage']],
        ['/operations/revoke-all-sessions', 'POST', ['operations.manage']],
        ['/recovery(?:/\d+)?', 'GET', ['recovery.view']],
        ['/recovery|/recovery/\d+/restore', 'POST', ['recovery.manage']],
        ['/recovery/policy', 'PUT', ['recovery.manage']],
        ['/audit|/audit/search|/audit/entries(?:/\d+)?|/audit/integrity|/audit/retention', 'GET', ['audit.view']],
        ['/audit/retention', 'PUT', ['system.manage']],
        ['/audit/export', 'GET', ['audit.export']],
        ['/admins(?:/\d+/permissions)?|/admins/\d+/sessions|/roles|/permissions', 'GET', ['admins.view']],
        ['/roles', 'POST', ['admins.manage']],
        ['/roles/\d+', 'PUT DELETE', ['admins.manage']],
        ['/admins/\d+/(?:access|networks)', 'PUT', ['admins.manage']],
        ['/admins/\d+/(?:two-factor/reset|sessions/revoke)', 'POST', ['admins.manage']],
        ['/admins', 'POST', ['admins.manage']],
        ['/admins/\d+/permissions', 'PUT', ['admins.manage']],
        ['/admins/\d+/status', 'PATCH', ['admins.manage']],
        ['/pricing|/store(?:/accounts|/payments|/payment-analytics)?|/pricing/templates|/pricing/check', 'GET', ['pricing.view']],
        ['/pricing/templates/[a-z0-9-]{2,40}', 'PUT', ['pricing.view', 'pricing.manage']],
        ['/users/\d+/blocks', 'GET', ['users.view']],
        ['/users/\d+/(?:feature-access|blocks)', 'POST', ['users.view', 'users.packages']],
        ['/users/\d+/blocks/[a-z_]{2,50}', 'DELETE', ['users.view', 'users.packages']],
        ['/pricing/[a-z_]+|/store/policy|/store/packages/\d+', 'PUT', ['pricing.manage']],
        ['/store/packages(?:/\d+/grant)?', 'POST', ['pricing.manage']],
    ];

    /**
     * Actions that need the administrator's authenticator code within the last 10 minutes.
     * [path pattern below /api/admin, methods]
     */
    private const STEP_UP = [
        ['/admins|/roles', 'POST'],
        ['/admins/\d+/(?:access|networks|permissions)|/roles/\d+', 'PUT'],
        ['/roles/\d+', 'DELETE'],
        ['/admins/\d+/status', 'PATCH'],
        ['/admins/\d+/(?:two-factor/reset|sessions/revoke)|/two-factor/recovery-codes', 'POST'],
        ['/pricing/[a-z_]+|/pricing/templates/[a-z0-9-]{2,40}|/store/policy|/store/packages/\d+', 'PUT'],
        ['/store/packages(?:/\d+/grant)?|/users/\d+/packages(?:/\d+/(?:adjust|replace|revoke))?|/users/\d+/(?:feature-access|blocks)', 'POST'],
        ['/users/\d+/blocks/[a-z_]{2,50}', 'DELETE'],
        ['/promotions|/price-schedules', 'POST'],
        ['/email/broadcasts', 'POST'],
        ['/onboarding/settings|/telegram/settings', 'PUT'],
        ['/promotions/\d+', 'PUT'],
        ['/maintenance|/settings/(?:system|bootstrap-access)|/email/config|/audit/retention', 'PUT'],
        ['/users/\d+/(?:export|delete)|/operations/revoke-all-sessions|/recovery/\d+/restore', 'POST'],
        ['/audit/export|/feedback/export|/users/export|/insights/[a-z]+/export', 'GET'],
    ];
    public const STEP_UP_SECONDS = 600;

    public static function requiresStepUp(string $path, string $method): bool
    {
        foreach (self::STEP_UP as [$pattern, $methods]) {
            if (in_array($method, explode(' ', $methods), true) && preg_match('#^/api/admin(?:' . $pattern . ')$#D', $path)) return true;
        }
        return false;
    }

    public static function capabilities(string $path, ?string $method = null): ?array
    {
        foreach (self::RULES as [$pattern, $methods, $capabilities]) {
            if ($method !== null && !in_array($method, explode(' ', $methods), true)) continue;
            if (preg_match('#^/api/admin(?:' . $pattern . ')$#D', $path)) return $capabilities;
        }
        return null;
    }
}
