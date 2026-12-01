<?php
declare(strict_types=1);

/**
 * Admin v3 phase A4 checks: user filters, tags, notes and segments.
 * With --integration, a disposable database is created from schema.sql and dropped afterwards.
 */

require dirname(__DIR__) . '/vendor/autoload.php';

use ReGen\Admin\{UserDirectory, UserProfile};

$assertions = 0;
$check = static function (bool $passed, string $message) use (&$assertions): void {
    $assertions++;
    if (!$passed) { fwrite(STDERR, "FAIL: $message\n"); exit(1); }
};
$throws = static function (callable $action, string $class = \DomainException::class): bool { try { $action(); return false; } catch (\Throwable $e) { return $e instanceof $class; } };

$f = UserDirectory::filters(['q' => ' Aina ', 'status' => 'suspended', 'verification' => 'verified', 'tag' => 'Final Year ', 'package' => '7', 'joinedFrom' => '2026-12-05', 'joinedTo' => '2026-12-01', 'activity' => 'active7', 'google' => 'linked', 'sort' => 'name']);
$check($f['q'] === 'Aina' && $f['tag'] === 'final-year' && $f['package'] === '7' && $f['joinedFrom'] === '2026-12-01' && $f['joinedTo'] === '2026-12-05' && $f['sort'] === 'name', 'Valid filters kept and normalised');
$f = UserDirectory::filters(['status' => 'deleted', 'verification' => 'x', 'package' => '-1', 'joinedFrom' => '2026-13-01', 'activity' => 'forever', 'google' => 'yes', 'sort' => 'id; DROP']);
$check($f['status'] === null && $f['verification'] === null && $f['package'] === null && $f['joinedFrom'] === null && $f['activity'] === null && $f['google'] === null && $f['sort'] === 'newest', 'Invalid filters dropped');
$check(UserDirectory::normalizeTag('  Sarjana Muda!! ') === 'sarjana-muda' && UserDirectory::normalizeTag('###') === null && mb_strlen(UserDirectory::normalizeTag(str_repeat('a', 50))) === 30, 'Tags normalised');
$check(UserDirectory::normalizeTag('Pelajar UiTM') === 'pelajar-uitm' && UserDirectory::normalizeTag('Ijazah') === 'ijazah', 'Malay tags kept');

if (!in_array('--integration', $argv, true)) {
    echo "User management checks passed ($assertions assertions; unit only, no database).\n";
    exit(0);
}

$env = [];
foreach (file(dirname(__DIR__) . '/.env', FILE_IGNORE_NEW_LINES) ?: [] as $line) if (preg_match('/^([A-Z_]+)="?(.*?)"?\s*$/', $line, $m)) $env[$m[1]] = $m[2];
$dsn = 'mysql:host=' . ($env['DB_HOST'] ?? '127.0.0.1') . ';port=' . ($env['DB_PORT'] ?? '3306');
$options = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC];
$name = 'kerjayaku_check_' . bin2hex(random_bytes(4));
$server = new PDO($dsn, $env['DB_USER'] ?? 'root', $env['DB_PASS'] ?? '', $options);
$server->exec("CREATE DATABASE `$name`");
try {
    $boot = new PDO("$dsn;dbname=$name;charset=utf8mb4", $env['DB_USER'] ?? 'root', $env['DB_PASS'] ?? '', [...$options, PDO::MYSQL_ATTR_MULTI_STATEMENTS => true]);
    $boot->exec((string) file_get_contents(dirname(__DIR__) . '/database/schema.sql'));
    $boot = null;
    $db = new PDO("$dsn;dbname=$name;charset=utf8mb4", $env['DB_USER'] ?? 'root', $env['DB_PASS'] ?? '', [...$options, PDO::MYSQL_ATTR_INIT_COMMAND => "SET time_zone='+00:00'"]);
    $db->exec("INSERT INTO admins (first_name,last_name,email,password_hash,role,status,must_change_password) VALUES ('Aina','Admin','aina@check.test','x','super_admin','active',0)");
    $admin = (int) $db->lastInsertId();
    $user = $db->prepare('INSERT INTO users (first_name,last_name,email,password_hash,phone,account_status,email_verified_at,created_at) VALUES (?,?,?,?,?,?,?,?)');
    $user->execute(['Siti', 'Rahman', 'siti@check.test', 'x', '0123456789', 'active', gmdate('Y-m-d H:i:s'), gmdate('Y-m-d H:i:s', strtotime('-2 days'))]);
    $siti = (int) $db->lastInsertId();
    $user->execute(['Ahmad', 'Zaki', 'ahmad@check.test', 'x', '', 'suspended', null, gmdate('Y-m-d H:i:s', strtotime('-40 days'))]);
    $ahmad = (int) $db->lastInsertId();
    $user->execute(['Mei', 'Ling', 'mei@check.test', 'x', '', 'active', gmdate('Y-m-d H:i:s'), gmdate('Y-m-d H:i:s', strtotime('-1 day'))]);
    $mei = (int) $db->lastInsertId();
    $db->prepare("INSERT INTO account_sessions (user_id, session_hash, device_label, browser_label, ip_hash, last_seen_at, created_at) VALUES (?, ?, 'Phone', 'Chrome', REPEAT('c', 64), UTC_TIMESTAMP() - INTERVAL 1 DAY, UTC_TIMESTAMP() - INTERVAL 2 DAY)")->execute([$siti, str_repeat('a', 64)]);
    $db->prepare("INSERT INTO account_sessions (user_id, session_hash, device_label, browser_label, ip_hash, last_seen_at, created_at) VALUES (?, ?, 'Laptop', 'Edge', REPEAT('d', 64), UTC_TIMESTAMP() - INTERVAL 45 DAY, UTC_TIMESTAMP() - INTERVAL 45 DAY)")->execute([$ahmad, str_repeat('b', 64)]);
    $db->exec("INSERT INTO token_packages (name, tokens, price_minor) VALUES ('Graduate pack', 10, 2900)");
    $package = (int) $db->lastInsertId();
    $db->prepare("INSERT INTO package_grants (user_id, package_id, package_name, request_key, reason) VALUES (?, ?, 'Graduate pack', 'k1', 'test')")->execute([$siti, $package]);
    $db->prepare("INSERT INTO package_grants (user_id, package_id, package_name, request_key, reason, expires_at) VALUES (?, ?, 'Graduate pack', 'k2', 'test', UTC_TIMESTAMP() - INTERVAL 1 DAY)")->execute([$mei, $package]);

    $dir = new UserDirectory($db);
    $total = static fn(array $input): int => $dir->search(UserDirectory::filters($input))['total'];
    $check($total([]) === 3, 'All users listed');
    $ids = static fn(array $input): array => array_column($dir->search(UserDirectory::filters($input))['items'], 'id');
    $check($total(['q' => 'siti']) === 1 && $total(['q' => '0123']) === 1 && in_array($mei, $ids(['q' => (string) $mei]), true) && $total(['q' => '%']) === 0 && $total(['q' => 'Siti Rahman']) === 1, 'Search by name, full name, phone and id; wildcards escaped');
    $check($total(['status' => 'suspended']) === 1 && $total(['verification' => 'unverified']) === 1, 'Status and verification');
    $check($total(['package' => 'any']) === 1 && $total(['package' => 'none']) === 2 && $total(['package' => (string) $package]) === 1, 'Active packages only (expired excluded)');
    $check($total(['activity' => 'active7']) === 1 && $total(['activity' => 'inactive30']) === 1 && $total(['activity' => 'never']) === 1, 'Activity filters');
    $today = (new DateTimeImmutable('now', new DateTimeZone('Asia/Kuala_Lumpur')))->format('Y-m-d');
    $check($total(['joinedFrom' => (new DateTimeImmutable('-3 days', new DateTimeZone('Asia/Kuala_Lumpur')))->format('Y-m-d'), 'joinedTo' => $today]) === 2, 'Joined date range in Malaysia days');
    $first = $dir->search(UserDirectory::filters(['sort' => 'active']))['items'][0];
    $check($first['id'] === $siti && $first['packages'] === ['Graduate pack'] && $first['lastActiveAt'] !== null, 'Sort by activity and row details');
    $check($dir->search(UserDirectory::filters(['sort' => 'name']))['items'][0]['firstName'] === 'Ahmad', 'Sort by name');

    // Tags
    $check($dir->setTags($siti, ['Final Year', 'uitm', 'final year'], $admin) === ['final-year', 'uitm'], 'Tags deduplicated and normalised');
    $check($total(['tag' => 'uitm']) === 1 && $dir->tags()[0]['count'] === 1, 'Tag filter and counts');
    $check($throws(fn() => $dir->setTags($siti, array_map(static fn($i) => 'tag' . $i, range(1, 11)), $admin)) && $throws(fn() => $dir->setTags($siti, 'uitm', $admin)), 'Tag limits and shape');
    $check($throws(fn() => $dir->setTags(999999, ['x'], $admin), \OutOfBoundsException::class), 'Tags for a missing user rejected');
    $dir->setTags($siti, ['final-year', 'uitm'], $admin);
    $check((int) $db->query("SELECT COUNT(*) FROM audit_logs WHERE event_type = 'admin.user_tags_updated'")->fetchColumn() === 1, 'Unchanged tags are not logged again');

    // Notes
    $profile = new UserProfile($db);
    $noteId = $profile->addNote($siti, ['body' => "Called about refund.\nResolved.", 'pinned' => true], $admin);
    $profile->addNote($siti, ['body' => 'Second note'], $admin);
    $notes = $profile->notes($siti);
    $check(count($notes) === 2 && $notes[0]['id'] === $noteId && $notes[0]['pinned'] && $notes[0]['author'] === 'Aina Admin', 'Notes listed, pinned first');
    $check($throws(fn() => $profile->addNote($siti, ['body' => ' '], $admin)), 'Empty note rejected');
    $profile->updateNote($siti, $noteId, ['pinned' => false, 'version' => 1], $admin);
    $check($throws(fn() => $profile->updateNote($siti, $noteId, ['body' => 'x y', 'version' => 1], $admin), \ReGen\ConcurrentUpdate::class), 'Stale note edit rejected');
    $check($throws(fn() => $profile->updateNote($mei, $noteId, ['pinned' => true, 'version' => 2], $admin)), 'Note belongs to its user');
    $profile->deleteNote($siti, $noteId, $admin);
    $check(count($profile->notes($siti)) === 1 && $throws(fn() => $profile->deleteNote($siti, $noteId, $admin)), 'Deleted note hidden; second delete rejected');
    $logged = $db->query("SELECT metadata FROM audit_logs WHERE event_type LIKE 'admin.user_note_%'")->fetchAll(PDO::FETCH_COLUMN);
    $check(count($logged) === 4 && !array_filter($logged, static fn($m) => str_contains((string) $m, 'refund')), 'Note changes logged without the note text');

    // Overview
    $o = $profile->overview($siti);
    $check($o['user']['tags'] === ['final-year', 'uitm'] && $o['counts']['devices'] === 1 && count($o['notes']) === 1 && $profile->overview(999999) === null, 'Profile overview');

    // Segments
    $segment = $dir->saveSegment(null, ['name' => 'Final year students', 'filters' => ['tag' => 'final-year', 'page' => '3']], $admin);
    $list = $dir->segments();
    $check(count($list) === 1 && $list[0]['count'] === 1 && $list[0]['filters']['tag'] === 'final-year', 'Segment saved with live count');
    $check($throws(fn() => $dir->saveSegment(null, ['name' => 'Everyone', 'filters' => ['sort' => 'name']], $admin)) && $throws(fn() => $dir->saveSegment(null, ['name' => 'Final year students', 'filters' => ['status' => 'active']], $admin)), 'Empty and duplicate segments rejected');
    $dir->saveSegment($segment, ['name' => 'Final year (UiTM)', 'filters' => ['tag' => 'uitm'], 'version' => 1], $admin);
    $check($throws(fn() => $dir->saveSegment($segment, ['name' => 'Old', 'filters' => ['tag' => 'x'], 'version' => 1], $admin), \ReGen\ConcurrentUpdate::class), 'Stale segment edit rejected');
    $dir->deleteSegment($segment, $admin);
    $check($dir->segments() === [], 'Segment deleted');

    // Export follows filters
    [$headers, $rows] = $dir->export(UserDirectory::filters(['status' => 'active', 'sort' => 'name']));
    $check(count($rows) === 2 && $headers[3] === 'email' && $rows[0][3] === 'mei@check.test' && $rows[1][8] === 'final-year; uitm', 'Export rows match filters');
} finally {
    $server->exec("DROP DATABASE IF EXISTS `$name`");
}
echo "User management checks passed ($assertions assertions; disposable database $name dropped).\n";
