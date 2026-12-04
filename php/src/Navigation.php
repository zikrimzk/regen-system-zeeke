<?php
declare(strict_types=1);

namespace ReGen;

/** Navigation destinations and display permissions. API authorisation stays in AdminRoutes. */
final class Navigation
{
    public const WORKSPACE = [
        'overview' => ['/dashboard', 'nav.kProgress', 'home'],
        'studio' => ['/builder', 'studio.title', 'resume'],
        'letters' => ['/cover-letters', 'nav.letters', 'letters'],
        'tailor' => ['/tailor', 'nav.tailor', 'target'],
        'jobs' => ['/jobs/saved', 'nav.jobs', 'bookmark'],
        'applications' => ['/applications', 'nav.applications', 'briefcase'],
        'interview' => ['/interview', 'nav.interview', 'conversation'],
        'profile' => ['/profile', 'nav.profile', 'account'],
        'billing' => ['/store', 'nav.billing', 'store'],
        'templates' => ['/templates', 'nav.templates', 'resume'],
        'payments' => ['/store/payments', 'nav.payments', 'payments'],
        'tokens' => ['/store/activity', 'nav.tokens', 'coin'],
        'support' => ['/support', 'nav.support', 'support'],
        'mochi' => ['/mochi', 'nav.mochi', 'mochi'],
    ];

    public const WORKSPACE_GROUPS = [
        'nav.workspace' => ['overview', 'studio', 'letters', 'mochi'],
        'nav.account' => ['billing', 'profile', 'support'],
    ];

    public const UPCOMING = ['tailor', 'jobs', 'applications', 'interview'];

    private const ADMIN = [
        'admin.operations' => [
            'insights' => ['admin.insights', 'analytics', ['overview'=>['nav.overview','overview'], 'reports'=>['admin.reports','reports'], 'analytics'=>['admin.traffic','analytics']]],
        ],
        'admin.people' => [
            'accounts' => ['admin.accounts', 'users', ['users'=>['admin.users','users'], 'operations'=>['admin.sessions','operations']]],
            'support' => ['nav.support', 'support', 'support'],
            'feedback' => ['admin.feedback', 'feedback', 'feedback'],
            'campaigns' => ['admin.campaigns', 'campaigns', 'campaigns'],
            'onboarding' => ['admin.onboarding', 'onboarding', 'onboarding'],
        ],
        'admin.product' => [
            'templates' => ['nav.templates', 'templates', 'templates'],
            'pricing' => ['admin.pricing', 'pricing', ['sales'=>['admin.sales','pricing'], 'packages'=>['admin.packages','pricing'], 'featureprices'=>['admin.featurePrices','pricing'], 'templateprices'=>['admin.templatePrices','pricing'], 'promotions'=>['admin.promotions','promotions'], 'schedules'=>['admin.schedules','pricing'], 'accesscheck'=>['admin.accessCheck','pricing']]],
            'ai' => ['admin.ai', 'ai', 'ai'],
            'mochi' => ['admin.mochi', 'mochi', 'system'],
        ],
        'admin.controls' => [
            'configuration' => ['admin.system', 'system', ['features'=>['admin.visibility','features'], 'system'=>['admin.sessionSettings','system'], 'maintenance'=>['admin.maintenance','system'], 'uploads'=>['admin.uploads','system'], 'telegram'=>['admin.telegram','system']]],
            'mail' => ['admin.mail', 'email', ['broadcasts'=>['admin.broadcasts','notifications'], 'emailtemplates'=>['admin.emailTemplates','email'], 'deliverylog'=>['admin.deliveryLog','email'], 'email'=>['admin.mailSettings','email']]],
            'security' => ['admin.security', 'security', 'security'],
            'health' => ['admin.health', 'health', 'operations'],
            'recovery' => ['admin.recovery', 'recovery', 'recovery'],
            'access' => ['admin.access', 'admins', ['admins'=>['admin.admins','admins'], 'roles'=>['admin.roles','admins']]],
            'audit' => ['admin.audit', 'audit', 'audit'],
            'profile' => ['nav.profile', 'profile', null],
        ],
    ];

    public static function workspaceActive(string $view): string
    {
        $path = Http::path();
        if (in_array($path, ['/builder', '/templates'], true)) return 'studio';
        if ($path === '/payments/result') return 'payments';
        foreach (self::WORKSPACE as $key => [$url]) {
            if ($path === $url) return $key;
        }
        $path = '/' . basename($view, '.html');
        if (in_array($path, ['/builder', '/templates'], true)) return 'studio';
        foreach (self::WORKSPACE as $key => [$url]) {
            if ($path === $url) return $key;
        }
        return match ($view) {
            'notifications.html' => 'notifications',
            'feedback.html' => 'feedback',
            default => 'overview',
        };
    }

    /** Every admin view that has its own URL at /admin/{view}. Access is still decided per module by the API. */
    public static function adminViews(): array
    {
        $views = ['alerts', 'store', 'notifications'];
        foreach (self::ADMIN as $items) {
            foreach ($items as $id => [, , $access]) {
                $views[] = $id;
                if (is_array($access)) array_push($views, ...array_keys($access));
            }
        }
        return array_values(array_unique($views));
    }

    public static function adminMarkup(): string
    {
        $markup = '';
        $manifest = [];
        $chevron = '<svg class="k-nav-chevron" viewBox="0 0 24 24" aria-hidden="true"><path d="m9 6 6 6-6 6"/></svg>';
        foreach (self::ADMIN as $heading => $items) {
            $markup .= '<div class="k-nav-group" hidden><p class="k-nav-heading">' . InterfaceText::html($heading) . '</p><ul class="k-nav-list">';
            foreach ($items as $id => [$label, $icon, $access]) {
                $labelText = InterfaceText::text($label);
                $modules = is_array($access) ? array_values(array_unique(array_column($access, 1))) : ($access === null ? [] : [$access]);
                $manifest[$id] = ['label'=>$labelText, 'modules'=>$modules, 'members'=>[]];
                foreach (is_array($access) ? $access : [] as $member => [$memberLabel, $module]) {
                    $manifest[$id]['members'][$member] = ['label'=>InterfaceText::text($memberLabel), 'module'=>$module];
                }
                $iconMarkup = '<span class="k-nav-icon" data-icon="' . $icon . '"></span>';
                $labelMarkup = '<span class="k-nav-label">' . InterfaceText::html($label) . '</span>';
                if (!is_array($access)) {
                    // A single page: one link.
                    $markup .= '<li class="k-nav-item"><a class="k-nav-link" href="/admin/' . $id . '" data-view="' . $id . '" hidden>'
                        . $iconMarkup . $labelMarkup . '<span class="k-nav-badge" hidden></span></a></li>';
                    continue;
                }
                // A section with several pages: a disclosure button and its page links.
                $markup .= '<li class="k-nav-item is-parent" data-parent="' . $id . '" hidden>'
                    . '<button type="button" class="k-nav-link" data-section="' . $id . '" aria-expanded="false" aria-controls="k-sub-' . $id . '">'
                    . $iconMarkup . $labelMarkup . '<span class="k-nav-badge" hidden></span>' . $chevron . '</button>'
                    . '<ul class="k-nav-sub" id="k-sub-' . $id . '">';
                foreach ($access as $member => [$memberLabel]) {
                    $markup .= '<li><a class="k-nav-sublink" href="/admin/' . $member . '" data-view="' . $member . '" hidden>'
                        . '<span class="k-nav-label">' . InterfaceText::html($memberLabel) . '</span><span class="k-nav-badge" hidden></span></a></li>';
                }
                $markup .= '</ul></li>';
            }
            $markup .= '</ul></div>';
        }
        return $markup . '<script type="application/json" id="regen-admin-navigation">'
            . json_encode($manifest, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR) . '</script>';
    }
}
