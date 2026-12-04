<?php
declare(strict_types=1);

namespace ReGen\Admin;

use ReGen\AdminAccess;

/**
 * Human labels and risk levels for every capability that AdminRoutes checks. Module phases (A4+) add
 * finer actions here; a capability that is not in AdminAccess::catalogue() can never be granted.
 */
final class PermissionRegistry
{
    private const MODULES = [
        'overview' => ['Overview', 'Today’s activity and counts'],
        'reports' => ['Reports', 'Operational reports'],
        'analytics' => ['Analytics', 'Traffic and usage trends'],
        'users' => ['Users', 'Candidate accounts'],
        'campaigns' => ['Announcements', 'In-app campaigns and rewards'],
        'templates' => ['Templates', 'Resume and cover letter templates'],
        'ai' => ['AI settings', 'AI limits and providers'],
        'features' => ['Feature controls', 'Feature availability and downtime'],
        'system' => ['System settings', 'Sessions, maintenance, uploads and Mochi'],
        'email' => ['Email', 'Mail delivery and configuration'],
        'notifications' => ['Notifications', 'Broadcasts and delivery policy'],
        'support' => ['Support', 'Support tickets'],
        'feedback' => ['Feedback', 'User feedback and rewards'],
        'security' => ['Security', 'Blocks and incidents'],
        'operations' => ['Operations', 'Health checks and session controls'],
        'recovery' => ['Recovery', 'Document recovery points'],
        'audit' => ['Activity log', 'Recorded administrator and user actions'],
        'pricing' => ['Pricing and store', 'Packages, prices and payments'],
        'promotions' => ['Promotions', 'Coupons and automatic offers'],
        'onboarding' => ['Onboarding', 'Welcome questions, free package step and totals'],
    ];

    private const ACTIONS = [
        'view' => ['View', 'low'],
        'manage' => ['Change', 'high'],
        'export' => ['Export data', 'high'],
    ];

    private const SPECIAL = [
        'templates.resumes' => ['Open private resumes made with a template', 'high'],
        'users.documents' => ['Open a user\'s saved resume and cover letters', 'high'],
        'users.packages' => ['Grant, change or revoke user packages', 'high'],
    ];

    /** Groups for the role editor: one entry per module with its available actions. */
    public static function groups(): array
    {
        $catalogue = AdminAccess::catalogue();
        $groups = [];
        foreach (self::MODULES as $module => [$label, $description]) {
            $items = [];
            foreach ($catalogue as $capability) {
                [$owner, $action] = explode('.', $capability, 2);
                if ($owner !== $module) continue;
                [$actionLabel, $risk] = self::SPECIAL[$capability] ?? self::ACTIONS[$action] ?? [ucfirst($action), 'high'];
                $items[] = ['key' => $capability, 'label' => $actionLabel, 'risk' => $risk];
            }
            if ($items) $groups[] = ['module' => $module, 'label' => $label, 'description' => $description, 'capabilities' => $items];
        }
        return $groups;
    }

    /** Per-admin additions or removals: must be known capabilities; the view rule is applied to the final set. */
    public static function validateList(mixed $capabilities): array
    {
        if (!is_array($capabilities) || !array_is_list($capabilities) || count(array_filter($capabilities, 'is_string')) !== count($capabilities)
            || array_diff($capabilities, AdminAccess::catalogue()) !== []) {
            throw new \DomainException('Choose permissions from the list.');
        }
        $capabilities = array_values(array_unique($capabilities));
        sort($capabilities);
        return $capabilities;
    }

    /** Drops change/export permissions whose module cannot be viewed. */
    public static function effective(array $capabilities): array
    {
        return array_values(array_filter(array_unique($capabilities), static fn(string $capability): bool =>
            str_ends_with($capability, '.view') || in_array(explode('.', $capability, 2)[0] . '.view', $capabilities, true)));
    }

    /** @param list<mixed> $capabilities @return list<string> */
    public static function validate(mixed $capabilities): array
    {
        $capabilities = self::validateList($capabilities);
        foreach ($capabilities as $capability) {
            $module = explode('.', $capability, 2)[0];
            if (!str_ends_with($capability, '.view') && !in_array($module . '.view', $capabilities, true)) {
                throw new \DomainException('Give view access to ' . (self::MODULES[$module][0] ?? $module) . ' before allowing changes or exports.');
            }
        }
        sort($capabilities);
        return $capabilities;
    }
}
