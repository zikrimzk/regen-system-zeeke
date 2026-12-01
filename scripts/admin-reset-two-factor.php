<?php
declare(strict_types=1);

/**
 * Emergency recovery when no super administrator can sign in (for example, every authenticator and
 * recovery code is lost). Requires shell access to the server, which is itself the trust boundary.
 *
 *   php scripts/admin-reset-two-factor.php admin@example.com "Reason for the reset"
 *   php _app/jobs/admin-reset-two-factor.php admin@example.com "Reason"   (deployed admin portal)
 *
 * The admin sets up a new authenticator at their next sign-in. All their sessions end. The reset is audited.
 */

if (PHP_SAPI !== 'cli') { http_response_code(404); exit(1); }
// Works from the repository (scripts/) and from a release (_app/jobs/), like process-notifications.php.
$loader = require dirname(__DIR__) . '/vendor/autoload.php';
$releaseMap = dirname(__DIR__) . '/autoload-map.php';
if (is_file($releaseMap)) { $loader->addPsr4('ReGen\\', dirname(__DIR__) . '/src', true); $loader->addClassMap(require $releaseMap); }
$root = is_file(dirname(__DIR__) . '/bootstrap.php') ? dirname(__DIR__, 2) : dirname(__DIR__);

use ReGen\Admin\{SecretBox, TwoFactorService};
use ReGen\{Config, Database};

[$email, $reason] = [mb_strtolower(trim((string) ($argv[1] ?? ''))), trim((string) ($argv[2] ?? ''))];
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($reason) < 10) {
    fwrite(STDERR, "Usage: php scripts/admin-reset-two-factor.php <admin email> \"<reason, at least 10 characters>\"\n");
    exit(2);
}
Config::load($root);
$db = Database::connection();
$query = $db->prepare('SELECT id, role, status FROM admins WHERE email = ?');
$query->execute([$email]);
$admin = $query->fetch();
if (!$admin) { fwrite(STDERR, "No administrator uses that email.\n"); exit(3); }

fwrite(STDOUT, "Reset two-factor sign-in for $email ({$admin['role']}, {$admin['status']})? Type RESET to continue: ");
if (trim((string) fgets(STDIN)) !== 'RESET') { fwrite(STDERR, "Cancelled.\n"); exit(4); }

(new TwoFactorService($db, new SecretBox($root)))->reset((int) $admin['id'], (int) $admin['id'], 'Server console: ' . $reason);
fwrite(STDOUT, "Done. $email must set up a new authenticator at the next sign-in.\n");
