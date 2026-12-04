<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

$root = dirname(__DIR__);
$includeEnv = in_array('--with-env', $argv, true);
$surfaceOptions = array_values(array_filter($argv, static fn(string $arg): bool => str_starts_with($arg, '--surface=')));
$surface = isset($surfaceOptions[0]) ? substr($surfaceOptions[0], strlen('--surface=')) : 'combined';
if (count($surfaceOptions) > 1 || !in_array($surface, ['combined', 'candidate', 'admin'], true)
    || ($surface !== 'combined' && $includeEnv)) {
    fwrite(STDERR, "Usage: php scripts/build-release.php [--surface=combined|candidate|admin]\n");
    exit(2);
}
if ($includeEnv) {
    require $root . '/vendor/autoload.php';
    ReGen\Config::load($root);
}
if (!class_exists(ZipArchive::class)) {
    fwrite(STDERR, "Enable the local PHP ZIP extension to build a release.\n");
    exit(1);
}
if ($includeEnv && (ReGen\Config::get('app.env') !== 'production'
    || ReGen\Config::get('session.driver') !== 'database'
    || !str_starts_with((string) ReGen\Config::get('app.url'), 'https://'))) {
    fwrite(STDERR, "Private releases require APP_ENV=production, HTTPS APP_URL and SESSION_DRIVER=database.\n");
    exit(1);
}
$destination = $root . '/release';
if (!is_dir($destination) && !mkdir($destination, 0700, true)) throw new RuntimeException('Cannot create release directory.');
$archive = $surface === 'combined' ? 'regen-php' . ($includeEnv ? '-private' : '') : 'kerjayaku-' . $surface;
$path = $destination . '/' . $archive . '.zip';
$temporary = $path . '.tmp';
$zip = new ZipArchive();
if ($zip->open($temporary, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) throw new RuntimeException('Cannot open release ZIP.');

// PACKAGE AN ALLOWLIST; NEVER COPY WORKSPACE DATA OR TEST FIXTURES.
$map = ['public' => '', 'php' => '_app/', 'vendor' => '_app/vendor/', 'database' => '_app/database/'];
$adminScripts = [
    'campaigns.js', 'interface.js', 'maintenance.js', 'mobile-viewport.js',
    'privacy.js', 'qrcode-generator.js', 'realtime.js', 'support-attachments.js', 'theme.js', 'ui.js',
];
$adminStyles = [
    'appearance.css', 'campaigns.css', 'interface.css', 'k-tokens.css', 'main.css', 'maintenance.css', 'privacy.css', 'product.css', 'support-attachments.css', 'tokens.css',
];
$names = [];
$publicFingerprint = hash_init('sha256');
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/public', FilesystemIterator::SKIP_DOTS)) as $asset) {
    if ($asset->isFile() && !str_contains(str_replace('\\', '/', $asset->getPathname()), '/uploads/')) {
        hash_update($publicFingerprint, hash_file('sha256', $asset->getPathname()));
    }
}
foreach (glob($root . '/php/views/*.html') ?: [] as $view) hash_update($publicFingerprint, hash_file('sha256', $view));
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/php/src', FilesystemIterator::SKIP_DOTS)) as $source) {
    if ($source->isFile() && $source->getExtension() === 'php') hash_update($publicFingerprint, hash_file('sha256', $source->getPathname()));
}
$workerVersion = 'regen-public-' . substr(hash_final($publicFingerprint), 0, 16);
foreach ($map as $directory => $prefix) {
    $base = $root . '/' . $directory;
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS));
    foreach ($iterator as $file) {
        if (!$file->isFile() || $file->isLink()) continue;
        $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($base) + 1));
        if ($directory === 'public' && ($relative === 'router.php' || str_starts_with($relative, '__design-qa') || str_starts_with($relative, 'uploads/'))) continue;
        if (preg_match('#(?:^|/)(?:\.env[^/]*|config\.local[^/]*|\.git)(?:/|$)#', $relative)) continue;
        if ($directory === 'php' && str_starts_with($relative, 'views/') && $surface !== 'combined') {
            $adminView = in_array($relative, ['views/admin.html', 'views/admin-login.html'], true);
            if ($surface === 'admin' && !$adminView && !in_array($relative, ['views/maintenance.html', 'views/not-found.html', 'views/unavailable.html'], true)) continue;
            if ($surface === 'candidate' && $adminView) continue;
        }
        if ($directory === 'public' && $surface !== 'combined') {
            $adminAsset = preg_match('#^(?:(?:css|js)/admin(?:[.-])|admin-ui/)#', $relative) === 1;
            if ($surface === 'candidate' && $adminAsset) continue;
            if ($surface === 'admin' && !$adminAsset) {
                if (str_starts_with($relative, 'js/') && !in_array(substr($relative, 3), $adminScripts, true)) continue;
                if (str_starts_with($relative, 'css/') && !in_array(substr($relative, 4), $adminStyles, true)) continue;
                if (in_array($relative, ['manifest.webmanifest', 'sw.js'], true)
                    || preg_match('#^(?:samples/|img/(?:launch|marketing)/)#', $relative)) continue;
            }
        }
        $name = $prefix . $relative;
        if ($directory === 'public' && $relative === '.htaccess' && $surface === 'admin') {
            $added = $zip->addFromString($name, file_get_contents($file->getPathname())
                . "\n<IfModule mod_headers.c>\n  Header always set X-Robots-Tag \"noindex, nofollow\"\n</IfModule>\n");
        } elseif ($directory === 'php' && str_starts_with($relative, 'views/') && $file->getExtension() === 'html') {
            $html = preg_replace_callback(
                '~((?:src|href)=")(/(?:css|js|img|admin-ui)/[^"?#]+)(?:\?v=[^"#]*)?(#[^"]*)?(")~',
                static function (array $match) use ($root): string {
                    $asset = $root . '/public' . $match[2];
                    $version = is_file($asset) ? substr(hash_file('sha256', $asset), 0, 12) : 'missing';
                    return $match[1] . $match[2] . '?v=' . $version . $match[3] . $match[4];
                },
                (string) file_get_contents($file->getPathname())
            );
            $html = preg_replace_callback('~srcset="([^"]+)"~', static function (array $set) use ($root): string {
                return 'srcset="' . preg_replace_callback('~/img/[^\s,?]+~', static function (array $image) use ($root): string {
                    $file = $root . '/public' . $image[0];
                    return is_file($file) ? $image[0] . '?v=' . substr(hash_file('sha256', $file), 0, 12) : $image[0];
                }, $set[1]) . '"';
            }, $html);
            $added = $zip->addFromString($name, $html);
        } elseif ($directory === 'public' && $relative === 'sw.js') {
            $worker = preg_replace("/const CACHE_VERSION = '[^']+';/", "const CACHE_VERSION = '" . $workerVersion . "';", (string) file_get_contents($file->getPathname()));
            // Warm the same versioned URLs that the HTML requests, avoiding duplicate downloads.
            $worker = preg_replace_callback("~'(/(?:css|js|img)/[^'?]+)'~", static function (array $match) use ($root): string {
                $asset = $root . '/public' . $match[1];
                return is_file($asset) ? "'" . $match[1] . '?v=' . substr(hash_file('sha256', $asset), 0, 12) . "'" : $match[0];
            }, $worker);
            $added = $zip->addFromString($name, $worker);
        } else {
            $added = $zip->addFile($file->getPathname(), $name);
        }
        if (!$added) throw new RuntimeException('Cannot package ' . $name);
        $names[] = $name;
    }
}
if (!$zip->addFile($root . '/public/uploads/.htaccess', 'uploads/.htaccess')) throw new RuntimeException('Missing upload protection.');
if ($surface !== 'admin') {
    if (!$zip->addFile($root . '/scripts/process-notifications.php', '_app/jobs/process-notifications.php')) throw new RuntimeException('Missing notification worker.');
    $names[] = '_app/jobs/process-notifications.php';
}
if ($surface !== 'candidate') {
    if (!$zip->addFile($root . '/scripts/admin-reset-two-factor.php', '_app/jobs/admin-reset-two-factor.php')) throw new RuntimeException('Missing admin recovery script.');
    $names[] = '_app/jobs/admin-reset-two-factor.php';
}
$zip->addFromString('storage/.htaccess', "Require all denied\n");
// OVERRIDE COMPOSER'S SOURCE PATHS AFTER FLATTENING THE RELEASE.
$autoloadMap = "<?php\ndeclare(strict_types=1);\nreturn [\n";
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/php/src', FilesystemIterator::SKIP_DOTS)) as $file) {
    if (!$file->isFile() || $file->getExtension() !== 'php') continue;
    $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($root . '/php/src/') ));
    $class = 'ReGen\\' . str_replace('/', '\\', substr($relative, 0, -4));
    $autoloadMap .= '    ' . var_export($class, true) . ' => __DIR__ . ' . var_export('/src/' . $relative, true) . ",\n";
}
$zip->addFromString('_app/autoload-map.php', $autoloadMap . "];\n");
$names[] = '_app/autoload-map.php';
$template = (string) file_get_contents($root . '/.env.example');
if ($surface !== 'combined') {
    $template = preg_replace('/^APP_URL=.*$/m', 'APP_URL=https://kerjayaku.my', $template);
    $template = preg_replace('/^APP_ADMIN_URL=.*$/m', 'APP_ADMIN_URL=https://portal.kerjayaku.my', $template);
    $template = preg_replace('/^APP_STORAGE_PATH=.*$/m', 'APP_STORAGE_PATH=/home/ACCOUNT/kerjayaku-private', $template);
    $template = preg_replace('/^SESSION_NAME=.*$/m', 'SESSION_NAME=kerjayaku_' . $surface, $template);
    $zip->addFromString('_app/runtime-surface.php', "<?php\ndeclare(strict_types=1);\nreturn " . var_export($surface, true) . ";\n");
    $zip->addFile($root . '/DEPLOYMENT_DIRECTADMIN.md', '_app/DEPLOYMENT_DIRECTADMIN.md');
}
$zip->addFromString('.env.example', $template);
if ($surface === 'combined') {
$zip->addFile($root . '/docs/ASSIST_ME_UPDATE.md', '_app/ASSIST_ME_UPDATE.md');
$zip->addFile($root . '/docs/ADMIN_CONTROL_CENTRE.md', '_app/ADMIN_CONTROL_CENTRE.md');
$zip->addFile($root . '/docs/ADMIN_REFINEMENT.md', '_app/ADMIN_REFINEMENT.md');
$zip->addFile($root . '/docs/ADMIN_UAT_NOVEMBER.md', '_app/ADMIN_UAT_NOVEMBER.md');
$zip->addFile($root . '/docs/UAT_STATUS_2026-11-06.md', '_app/UAT_STATUS_2026-11-06.md');
$zip->addFile($root . '/docs/LIVE_OPERATIONS.md', '_app/LIVE_OPERATIONS.md');
$zip->addFile($root . '/docs/MANAGED_REALTIME_DIRECTADMIN.md', '_app/MANAGED_REALTIME_DIRECTADMIN.md');
foreach (['TOKEN_STORE_PHASE_ONE.md','UAT_STATUS_2026-11-07.md','HITPAY_CHECKOUT.md'] as $guide) {
    if (!$zip->addFile($root . '/docs/' . $guide, '_app/' . $guide)) throw new RuntimeException('Missing current deployment guide: ' . $guide);
}
$zip->addFile($root . '/docs/EMAIL_DIRECTADMIN.md', '_app/EMAIL_SETUP.md');
$zip->addFile($root . '/docs/MOCHI_COACH.md', '_app/MOCHI_COACH.md');
$zip->addFile($root . '/docs/UAT_UPDATE.md', '_app/UAT_UPDATE.md');
$zip->addFile($root . '/docs/PWA_READINESS.md', '_app/PWA_READINESS.md');
$zip->addFile($root . '/docs/PWA_AUDIT_2026-10-30.md', '_app/PWA_AUDIT_2026-10-30.md');
$zip->addFile($root . '/docs/PWA_SCORE_REVIEW.md', '_app/PWA_SCORE_REVIEW.md');
$zip->addFile($root . '/docs/TEMPLATE_DESIGN_STANDARD.md', '_app/TEMPLATE_DESIGN_STANDARD.md');
$zip->addFile($root . '/docs/RESUME_ENGINE_UPDATE.md', '_app/RESUME_ENGINE_UPDATE.md');
$zip->addFile($root . '/docs/WRITING_STANDARDS.md', '_app/WRITING_STANDARDS.md');
$zip->addFile($root . '/docs/AI_WRITING_PROMPTS.md', '_app/AI_WRITING_PROMPTS.md');
$zip->addFile($root . '/docs/LANDING_MOBILE_UPDATE.md', '_app/LANDING_MOBILE_UPDATE.md');
} else {
    foreach (['HITPAY_CHECKOUT.md', 'EMAIL_DIRECTADMIN.md', 'MANAGED_REALTIME_DIRECTADMIN.md', 'regen-v2/01-route-map.md'] as $guide) {
        if (!$zip->addFile($root . '/docs/' . $guide, '_app/docs/' . $guide)) throw new RuntimeException('Missing deployment guide: ' . $guide);
    }
}
if ($includeEnv) {
    if (!is_file($root . '/.env') || !$zip->addFile($root . '/.env', '.env')) throw new RuntimeException('Missing production .env.');
}
$zip->addFromString('release.json', json_encode([
    'builtAt' => gmdate(DATE_ATOM),
    'runtime' => 'PHP',
    'surface' => $surface,
    'latestMigration' => '045_telegram.sql',
    'privateConfiguration' => $includeEnv,
    'sourceRevision' => trim((string) shell_exec('git rev-parse --short HEAD')),
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
$required = [
    'index.php', '.htaccess', '_app/.htaccess', '_app/bootstrap.php', '_app/vendor/autoload.php', '_app/database/schema.sql',
    '_app/src/DeploymentSurface.php', '_app/src/CampaignService.php', '_app/src/HitPay.php', '_app/src/PaymentOrders.php',
    '_app/src/TermsConsent.php', '_app/src/Onboarding.php', '_app/src/TrafficSource.php', '_app/src/TelegramNotifier.php', '_app/src/TelegramFeed.php',
    'js/campaigns.js', 'css/campaigns.css', 'css/k-tokens.css', 'js/realtime.js', 'js/ui.js', 'js/support-attachments.js',
];
if ($surface !== 'candidate') array_push($required,
    'js/qrcode-generator.js',
    '_app/views/admin.html', '_app/views/admin-login.html', 'js/admin.js',
    'js/admin-kit.js', 'js/admin-settings.js', 'js/admin-account.js', 'js/admin-sales.js', 'admin-ui/kerjayaku-login.css',
    'admin-ui/bootstrap.min.css', 'admin-ui/kerjayaku-admin.css', 'admin-ui/admin-shell.js', 'admin-ui/kerjayaku-overview.css', 'admin-ui/kerjayaku-controls.css', 'admin-ui/kerjayaku-notifications.css', 'js/admin-shell-ui.js', 'js/admin-enhance.js',
    'admin-ui/kerjayaku-components.css', 'js/admin-access.js', 'js/admin-activity.js', 'js/admin-users.js', 'js/admin-pricing.js', 'js/admin-promotions.js', 'js/admin-email.js', 'js/admin-product.js', 'js/admin-care.js', 'js/admin-reports.js', 'js/admin-telegram.js', '_app/jobs/admin-reset-two-factor.php');
if ($surface !== 'admin') array_push($required,
    '_app/jobs/process-notifications.php', '_app/views/landing.html', '_app/views/support.html', '_app/views/feedback.html',
    '_app/views/maintenance.html', '_app/views/store.html', 'css/token-store.css', '_app/views/payments.html', '_app/views/mochi.html',
    'js/mochi.js', 'js/mochi-avatar.js', 'js/mochi-play.js', 'js/payments.js', 'js/service-centre.js', 'css/workspace-shell.css',
    'js/live-document-preview.js', 'css/k-store.css', 'css/k-workspace.css', 'css/k-auth.css', 'css/editor-workbench.css', 'manifest.webmanifest', 'sw.js');
foreach (glob($root . '/database/migrations/*.sql') ?: [] as $migration) {
    $required[] = '_app/database/migrations/' . basename($migration);
}
foreach ($required as $entry) {
    if (!in_array($entry, $names, true)) throw new RuntimeException('Release is incomplete: ' . $entry);
}
if (!$zip->close()) throw new RuntimeException('Cannot finish release ZIP.');
if (is_file($path) && !unlink($path)) throw new RuntimeException('Cannot replace previous release.');
if (!rename($temporary, $path)) throw new RuntimeException('Cannot publish release ZIP.');
echo basename($path) . ': ' . number_format(filesize($path) / 1048576, 2) . " MB\n";
echo 'SHA256: ' . hash_file('sha256', $path) . "\n";
