<?php
declare(strict_types=1);

/**
 * Admin v3 phase A3 checks: event catalogue coverage, sentences, filters, change extraction and the
 * tamper-evidence chain. With --integration, a disposable database is created from schema.sql and dropped.
 */

require dirname(__DIR__) . '/vendor/autoload.php';

use ReGen\AuditLogger;
use ReGen\Admin\{ActivityCatalogue, ActivityChain, ActivityLog};

$assertions = 0;
$check = static function (bool $passed, string $message) use (&$assertions): void {
    $assertions++;
    if (!$passed) { fwrite(STDERR, "FAIL: $message\n"); exit(1); }
};

// Every event the code records has a module, outcome and both sentences.
$events = [];
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__) . '/php/src')) as $file) {
    if ($file->getExtension() !== 'php') continue;
    preg_match_all("/(?:->log|audit->log)\\(\\s*'([a-z_]+\\.[a-z_]+)'/", (string) file_get_contents($file->getPathname()), $matches);
    array_push($events, ...$matches[1]);
}
foreach (['add', 'adjust', 'replace', 'revoke'] as $action) $events[] = 'admin.account_package_' . $action;
array_push($events, 'admin.two_factor_passed', 'admin.two_factor_failed');
$events = array_values(array_unique(array_filter($events, static fn(string $e): bool => !str_ends_with($e, '_'))));
$check(count($events) > 90, 'Event scan found the recorded events');
foreach ($events as $event) {
    $info = ActivityCatalogue::describe($event);
    $check($info['known'], "Catalogue describes $event");
    $check(isset(ActivityCatalogue::MODULES[$info['module']]) && in_array($info['result'], ActivityCatalogue::RESULTS, true), "Module and outcome valid for $event");
    $check($info['en'] !== '' && $info['ms'] !== '' && $info['en'] !== $info['ms'], "English and Malay sentences for $event");
}
foreach (ActivityCatalogue::knownEvents() as $event) {
    $info = ActivityCatalogue::describe($event);
    $check(substr_count($info['en'], '{target}') === substr_count($info['ms'], '{target}') && substr_count($info['en'], '{actor}') === substr_count($info['ms'], '{actor}'), "Same placeholders in both languages: $event");
}
$check(ActivityCatalogue::isRequestTrail('user.action_completed') && ActivityCatalogue::isRequestTrail('guest.action_denied') && !ActivityCatalogue::isRequestTrail('admin.role_updated'), 'Request trail recognised');
$check(ActivityCatalogue::describe('admin.something_new')['known'] === false && ActivityCatalogue::describe('admin.export_failed')['result'] === 'failed', 'Unknown events still get an outcome');
$check(array_sum(array_map(static fn(string $m): int => count(ActivityCatalogue::eventsFor($m)), array_keys(ActivityCatalogue::MODULES))) === count(ActivityCatalogue::knownEvents()), 'Every known event is in exactly one module');

// Filters are validated before use.
$f = ActivityLog::filters(['view' => 'requests', 'from' => '2026-12-05', 'to' => '2026-12-01', 'actor' => 'admin', 'actorId' => '7', 'module' => 'access', 'result' => 'denied', 'request' => 'abcdef0123456789', 'q' => '  Aina ']);
$check($f['view'] === 'requests' && $f['from'] === '2026-12-01' && $f['to'] === '2026-12-05' && $f['actorId'] === 7 && $f['q'] === 'Aina', 'Valid filters kept, reversed dates swapped');
$f = ActivityLog::filters(['view' => 'x', 'from' => '2026-02-30', 'actor' => 'root', 'actorId' => '-1', 'module' => 'nope', 'result' => 'ok', 'targetId' => "1' OR 1=1", 'request' => 'XYZ', 'targetType' => 'Users;']);
$check($f['view'] === 'activity' && $f['from'] === null && $f['actor'] === null && $f['actorId'] === null && $f['module'] === null && $f['result'] === null && $f['targetId'] === null && $f['request'] === null && $f['targetType'] === null, 'Invalid filters dropped');

// Changes are extracted from common metadata shapes.
[$changes, $rest] = ActivityLog::changes(['before' => ['status' => 'active', 'name' => 'A'], 'after' => ['status' => 'disabled', 'name' => 'A'], 'reason' => 'Left the team']);
$check($changes === [['field' => 'status', 'before' => 'active', 'after' => 'disabled']] && $rest === [['label' => 'reason', 'value' => 'Left the team']], 'Before/after diff shows only changed fields');
[$changes] = ActivityLog::changes(['added' => ['users.view'], 'removed' => [], 'roleBefore' => 1, 'roleAfter' => 3]);
$check(count($changes) === 2 && $changes[0]['after'] === 'users.view' && $changes[1]['field'] === 'role', 'Added permissions and role change shown');

// Chain hashing is stable across JSON key order and spacing.
$row = ['created_at' => '2026-12-01 01:02:03.456', 'actor_type' => 'admin', 'actor_id' => '3', 'event_type' => 'admin.role_updated', 'target_type' => 'admin_role', 'target_id' => '9', 'ip_hash' => str_repeat('a', 64), 'metadata' => '{"b":1,"a":{"y":2,"x":[1,2]}}', 'request_id' => null];
$same = [...$row, 'actor_id' => 3, 'metadata' => '{"a": {"x": [1, 2], "y": 2}, "b": 1}'];
$check(ActivityChain::hash('p', $row, 'k') === ActivityChain::hash('p', $same, 'k'), 'Hash ignores JSON formatting');
$check(ActivityChain::hash('p', $row, 'k') !== ActivityChain::hash('p', [...$row, 'target_id' => '8'], 'k') && ActivityChain::hash('p', $row, 'k') !== ActivityChain::hash('q', $row, 'k') && ActivityChain::hash('p', $row, 'k') !== ActivityChain::hash('p', $row, 'other'), 'Hash depends on content, previous hash and key');

if (!in_array('--integration', $argv, true)) {
    echo "Activity log checks passed ($assertions assertions; unit only, no database).\n";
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
    $db = new PDO("$dsn;dbname=$name;charset=utf8mb4", $env['DB_USER'] ?? 'root', $env['DB_PASS'] ?? '', [...$options, PDO::MYSQL_ATTR_MULTI_STATEMENTS => true, PDO::MYSQL_ATTR_INIT_COMMAND => "SET time_zone='+00:00'"]);
    $db->exec((string) file_get_contents(dirname(__DIR__) . '/database/schema.sql'));
    $db = new PDO("$dsn;dbname=$name;charset=utf8mb4", $env['DB_USER'] ?? 'root', $env['DB_PASS'] ?? '', [...$options, PDO::MYSQL_ATTR_INIT_COMMAND => "SET time_zone='+00:00'"]);
    $key = ActivityChain::key();
    $db->prepare("INSERT INTO admins (first_name,last_name,email,password_hash,role,status,must_change_password) VALUES ('Aina','Check','aina@check.test','x','super_admin','active',0)")->execute();
    $adminId = (int) $db->lastInsertId();
    $logger = new AuditLogger($db);
    $_SERVER['REGEN_REQUEST_ID'] = 'abcdef0123456789';
    $logger->log('admin.role_created', 'admin_role', 5, ['name' => 'Night shift'], 'admin', $adminId);
    $logger->log('admin.status_updated', 'admin', $adminId, ['before' => ['status' => 'active'], 'after' => ['status' => 'disabled']], 'admin', $adminId);
    $logger->log('admin.action_completed', 'route', '/api/admin/roles', ['method' => 'POST', 'status' => 201, 'durationMs' => 12.5], 'admin', $adminId);
    $logger->log('auth.login_failed', null, null, [], 'guest', null);
    unset($_SERVER['REGEN_REQUEST_ID']);
    $rows = $db->query('SELECT event_type, request_id, chain_prev, chain_hash FROM audit_logs ORDER BY id')->fetchAll();
    $check(count($rows) === 4 && $rows[0]['request_id'] === 'abcdef0123456789', 'Entries written with request id');
    $check($rows[2]['chain_hash'] === null && $rows[0]['chain_hash'] !== null && $rows[0]['chain_prev'] === ActivityChain::GENESIS, 'Request trail unchained; first activity starts the chain');
    $check($rows[1]['chain_prev'] === $rows[0]['chain_hash'] && $rows[3]['chain_prev'] === $rows[1]['chain_hash'], 'Activity entries link to the previous one');
    $result = ActivityChain::verify($db, $key);
    $check($result['brokenAt'] === null && $result['checked'] === 3, 'Intact chain verifies');

    // A rolled-back outer transaction leaves no entry and no head change.
    $db->beginTransaction();
    $logger->log('admin.role_deleted', 'admin_role', 5, [], 'admin', $adminId);
    $db->rollBack();
    $check(ActivityChain::verify($db, $key)['brokenAt'] === null && (int) $db->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn() === 4, 'Rolled-back activity leaves the chain intact');

    $log = new ActivityLog($db, 'en');
    $all = $log->search(ActivityLog::filters([]));
    $check($all['total'] === 3 && $all['items'][0]['sentence'] === 'A sign-in attempt failed' && $all['items'][2]['sentence'] === 'Aina Check created role Night shift', 'Activity view excludes request trail and reads naturally');
    $check($log->search(ActivityLog::filters(['view' => 'requests']))['total'] === 1, 'Request view shows only request trail');
    $check($log->search(ActivityLog::filters(['result' => 'denied']))['total'] === 1 && $log->search(ActivityLog::filters(['module' => 'access']))['total'] === 2, 'Outcome and module filters');
    $check($log->search(ActivityLog::filters(['request' => 'abcdef0123456789']))['total'] === 3 && $log->search(ActivityLog::filters(['q' => 'Aina']))['total'] === 2, 'Request id and name search');
    $today = (new DateTimeImmutable('now', new DateTimeZone('Asia/Kuala_Lumpur')))->format('Y-m-d');
    $check($log->search(ActivityLog::filters(['from' => $today, 'to' => $today]))['total'] === 3 && $log->search(ActivityLog::filters(['to' => '2020-01-01']))['total'] === 0, 'Date filter uses Malaysia days');
    $detail = $log->detail((int) $all['items'][1]['id'], $key);
    $check($detail['integrity'] === 'verified' && $detail['changes'][0]['after'] === 'disabled' && $detail['relatedCount'] === 3, 'Detail shows changes, related records and a verified entry');
    [$headers, $exportRows] = $log->export(ActivityLog::filters([]));
    $check(count($exportRows) === 3 && $headers[6] === 'activity' && str_ends_with($exportRows[0][2], 'Z'), 'Export rows and columns');

    // Tampering is detected.
    $ids = $db->query('SELECT id FROM audit_logs WHERE chain_hash IS NOT NULL ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);
    $db->prepare("UPDATE audit_logs SET metadata = JSON_SET(metadata, '$.name', 'Day shift') WHERE id = ?")->execute([$ids[0]]);
    $check(ActivityChain::verify($db, $key)['reason'] === 'changed_entry' && $log->detail((int) $ids[0], $key)['integrity'] === 'changed', 'Edited entry detected');
    $db->prepare("UPDATE audit_logs SET metadata = JSON_SET(metadata, '$.name', 'Night shift') WHERE id = ?")->execute([$ids[0]]);
    $check(ActivityChain::verify($db, $key)['brokenAt'] === null, 'Restoring the content restores the chain');
    $db->prepare('DELETE FROM audit_logs WHERE id = ?')->execute([$ids[1]]);
    $check(ActivityChain::verify($db, $key)['reason'] === 'missing_entry', 'Deleted middle entry detected');
    $db->prepare('DELETE FROM audit_logs WHERE id = ?')->execute([$ids[2]]);
    $check(ActivityChain::verify($db, $key)['reason'] === 'missing_latest', 'Deleted newest entry detected');
    $check(ActivityChain::verify($db, 'wrong-key-wrong-key-wrong-key-xx')['reason'] === 'changed_entry', 'Wrong key cannot verify');

    // Retention removes request records sooner than activity.
    // Back-date only the unchained request record; changing an activity timestamp would itself be tampering.
    $db->exec("UPDATE audit_logs SET created_at = UTC_TIMESTAMP() - INTERVAL 100 DAY WHERE chain_hash IS NULL");
    $logger->log('admin.action_completed', 'route', '/x', [], 'admin', $adminId);
    $removed = (new ReGen\AdminRepository($db))->purgeExpiredAuditLogs(180, 30);
    $left = $db->query('SELECT event_type FROM audit_logs ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);
    $check($removed === 1 && $left === ['admin.role_created', 'admin.action_completed'], 'Old request records removed, activity kept');
    $check(ActivityChain::verify($db, $key)['reason'] === 'missing_latest', 'Chain still reports the earlier deletion');
} finally {
    $server->exec("DROP DATABASE IF EXISTS `$name`");
}
echo "Activity log checks passed ($assertions assertions; disposable database $name dropped).\n";
