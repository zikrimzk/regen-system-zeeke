<?php
declare(strict_types=1);

/**
 * Admin v3 phase A11 checks: the old admin shell is gone and stays gone. Every script and stylesheet the admin
 * pages load exists, no page loads a removed file, removed API routes have no permission rule, and every admin
 * page in the navigation is rendered by a current module.
 */

require dirname(__DIR__) . '/vendor/autoload.php';

use ReGen\{AdminRoutes, Navigation};

$root = dirname(__DIR__);
$assertions = 0;
$check = static function (bool $passed, string $message) use (&$assertions): void {
    $assertions++;
    if (!$passed) { fwrite(STDERR, "FAIL: $message\n"); exit(1); }
};

$removed = ['js/admin-charts.js', 'js/admin-insights.js', 'js/admin-maintenance.js', 'js/admin-store.js', 'js/admin-control-centre.js',
    'js/admin-user-packages.js', 'css/admin.css', 'css/admin-control-centre.css', 'css/admin-commerce.css'];
foreach ($removed as $file) $check(!is_file("$root/public/$file"), "Removed file is gone: $file");

foreach (['admin.html', 'admin-login.html'] as $view) {
    $html = (string) file_get_contents("$root/php/views/$view");
    preg_match_all('#(?:src|href)="/((?:js|css|admin-ui)/[^"?]+)#', $html, $m);
    $check($m[1] !== [], "$view loads assets");
    foreach ($m[1] as $asset) {
        $check(is_file("$root/public/$asset"), "$view loads an existing file: $asset");
        $check(!in_array($asset, $removed, true), "$view does not load removed $asset");
    }
}

foreach ([['/api/admin/dashboard', 'GET'], ['/api/admin/analytics', 'GET'], ['/api/admin/operations/health', 'GET'], ['/api/admin/reports', 'GET'],
          ['/api/admin/reports/export', 'GET'], ['/api/admin/notifications', 'GET'], ['/api/admin/notifications/campaigns', 'POST']] as [$path, $method]) {
    $check(AdminRoutes::capabilities($path, $method) === null, "Removed route has no rule: $method $path");
}
foreach ([['/api/admin/settings/system', 'GET'], ['/api/admin/security', 'GET'], ['/api/admin/recovery', 'GET'], ['/api/admin/email', 'GET'],
          ['/api/admin/store/payments', 'GET'], ['/api/admin/store/policy', 'PUT'], ['/api/admin/monitoring', 'GET']] as [$path, $method]) {
    $check(AdminRoutes::capabilities($path, $method) !== null, "Rebuilt page keeps its API rule: $method $path");
}

// Every page in the navigation has a renderer in one of the current modules (or the shell's own views).
$modules = '';
foreach (glob("$root/public/js/admin-*.js") ?: [] as $file) $modules .= file_get_contents($file);
preg_match_all('#views\s*:\s*\{([^}]*)\}#', $modules, $blocks);
$rendered = [];
foreach ($blocks[1] as $block) foreach (preg_split('/\s*,\s*/', trim($block)) as $entry) if (preg_match('/^([a-z]+)/', $entry, $n)) $rendered[] = $n[1];
$rendered = array_merge($rendered, ['pending', 'notifications']); // shell states and the Broadcast redirect
$groups = ['insights', 'accounts', 'pricing', 'configuration', 'mail', 'access'];
foreach (Navigation::adminViews() as $view) {
    if (in_array($view, $groups, true)) continue; // group headings open their first member
    $check(in_array($view, $rendered, true), "Admin page has a renderer: $view");
}

echo "Cutover checks passed ($assertions assertions).\n";
