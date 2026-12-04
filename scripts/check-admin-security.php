<?php
declare(strict_types=1);

/**
 * Admin v3 phase A2 checks: TOTP, recovery codes, lockout, network allowlists, roles, step-up rules.
 * Unit checks always run. With --integration, a disposable database is created from schema.sql,
 * exercised and dropped (needs DB_* credentials in .env; never touches the configured database's data).
 */

require dirname(__DIR__) . '/vendor/autoload.php';

use ReGen\{AdminAccess, AdminRoutes};
use ReGen\Admin\{AdminSessions, PermissionRegistry, RoleService, SecretBox, Totp, TwoFactorService};

$assertions = 0;
$check = static function (bool $passed, string $message) use (&$assertions): void {
    $assertions++;
    if (!$passed) { fwrite(STDERR, "FAIL: $message\n"); exit(1); }
};
$throws = static function (callable $action): bool { try { $action(); return false; } catch (\DomainException) { return true; } };

// TOTP: RFC 6238 SHA-1 vectors (last 6 digits), drift window and replay protection.
$key = '12345678901234567890';
foreach ([59 => '94287082', 1111111109 => '07081804', 1234567890 => '89005924', 2000000000 => '69279037', 20000000000 => '65353130'] as $time => $code) {
    $check(Totp::codeAt($key, intdiv($time, 30)) === substr($code, -6), "RFC 6238 vector at $time");
}
$secret = Totp::base32Encode($key);
$check(Totp::base32Decode($secret) === $key && Totp::base32Decode('not base32!') === '', 'Base32 round trip and rejection');
$now = 1700000000;
$step = Totp::verify($secret, Totp::codeAt($key, intdiv($now, 30)), null, $now);
$check($step === intdiv($now, 30), 'Current code accepted');
$check(Totp::verify($secret, Totp::codeAt($key, intdiv($now, 30) - 1), null, $now) !== null, 'Previous step accepted for clock drift');
$check(Totp::verify($secret, Totp::codeAt($key, intdiv($now, 30) - 2), null, $now) === null, 'Older step rejected');
$check(Totp::verify($secret, Totp::codeAt($key, intdiv($now, 30)), $step, $now) === null, 'Replayed code rejected');
$check(Totp::verify($secret, '12345', null, $now) === null && Totp::verify($secret, 'abcdef', null, $now) === null, 'Malformed codes rejected');
$check(str_starts_with(Totp::uri('Kerjayaku Admin', 'a@b.my', $secret), 'otpauth://totp/Kerjayaku%20Admin%3Aa%40b.my?secret='), 'otpauth URI is encoded');
$check(strlen(Totp::generateSecret()) === 32 && Totp::generateSecret() !== Totp::generateSecret(), 'Secrets are 160-bit and random');

// Network allowlists.
$check(AdminSessions::networkAllowed(null, '198.51.100.7') && AdminSessions::networkAllowed('', '198.51.100.7'), 'Empty allowlist allows any network');
$check(AdminSessions::networkAllowed('203.0.113.0/24', '203.0.113.200') && !AdminSessions::networkAllowed('203.0.113.0/24', '203.0.114.1'), 'IPv4 CIDR match');
$check(AdminSessions::networkAllowed('198.51.100.7, 10.0.0.0/8', '10.20.30.40') && !AdminSessions::networkAllowed('198.51.100.7', '198.51.100.8'), 'List and single address');
$check(AdminSessions::networkAllowed('2001:db8::/32', '2001:db8:1::5') && !AdminSessions::networkAllowed('2001:db8::/32', '203.0.113.1'), 'IPv6 range and family mismatch');
$check(AdminSessions::networkAllowed('203.0.112.0/23', '203.0.113.9') && !AdminSessions::networkAllowed('203.0.112.0/23', '203.0.114.9'), 'Non-byte prefix length');
$check(!AdminSessions::networkAllowed('203.0.113.0/24', 'unknown'), 'Unparseable client address is refused when a list is set');
$check($throws(fn() => AdminSessions::parseNetworks('example.com')) && $throws(fn() => AdminSessions::parseNetworks('10.0.0.0/4')) && $throws(fn() => AdminSessions::parseNetworks('10.0.0.0/33')), 'Invalid or over-broad entries rejected');
$check(AdminSessions::device('Mozilla/5.0 (Windows NT 10.0) Chrome/120 Safari/537') === 'Chrome on Windows', 'Device description');
// Session binding uses this description: a browser update keeps the session, another browser or system does not.
$check(AdminSessions::device('Mozilla/5.0 (Windows NT 10.0) Chrome/140 Safari/537 OPR/124') === AdminSessions::device('Mozilla/5.0 (Windows NT 10.0) Chrome/141 Safari/537 OPR/125'), 'Browser update keeps the same binding');
$check(AdminSessions::device('Mozilla/5.0 (Windows NT 10.0) Chrome/140 Safari/537') !== AdminSessions::device('Mozilla/5.0 (Linux; Android 14) Chrome/140 Mobile Safari/537'), 'Different system changes the binding');

// Permission registry.
$catalogue = AdminAccess::catalogue();
$listed = array_merge(...array_map(static fn(array $group): array => array_column($group['capabilities'], 'key'), PermissionRegistry::groups()));
$check(count($listed) === count($catalogue) && array_diff($catalogue, $listed) === [], 'Every capability has a label in the registry');
$check($throws(fn() => PermissionRegistry::validate(['users.manage'])), 'Change without view rejected');
$check($throws(fn() => PermissionRegistry::validate(['admins.manage'])) && $throws(fn() => PermissionRegistry::validate(['made.up'])), 'Unknown or super-only permissions rejected');
$check(PermissionRegistry::validate(['users.view', 'users.manage', 'users.view']) === ['users.manage', 'users.view'], 'Duplicates removed and sorted');
$check(PermissionRegistry::effective(['users.manage', 'support.view', 'support.manage']) === ['support.view', 'support.manage'], 'Effective set drops changes without view');

// Step-up rules cover the consequential actions and nothing routine.
foreach ([['/api/admin/roles', 'POST'], ['/api/admin/roles/3', 'PUT'], ['/api/admin/roles/3', 'DELETE'], ['/api/admin/admins/2/access', 'PUT'],
          ['/api/admin/admins/2/status', 'PATCH'], ['/api/admin/admins/2/two-factor/reset', 'POST'], ['/api/admin/pricing/ai_review', 'PUT'],
          ['/api/admin/maintenance', 'PUT'], ['/api/admin/users/5/export', 'POST'], ['/api/admin/users/5/delete', 'POST'],
          ['/api/admin/audit/export', 'GET'], ['/api/admin/email/config', 'PUT'], ['/api/admin/two-factor/recovery-codes', 'POST'],
          ['/api/admin/users/5/packages', 'POST'], ['/api/admin/operations/revoke-all-sessions', 'POST']] as [$path, $method]) {
    $check(AdminRoutes::requiresStepUp($path, $method), "Step-up required: $method $path");
    $check(AdminRoutes::capabilities($path, $method) !== null, "Route has a permission rule: $method $path");
}
foreach ([['/api/admin/users', 'GET'], ['/api/admin/insights/overview', 'GET'], ['/api/admin/tickets/4', 'PATCH'], ['/api/admin/roles', 'GET'],
          ['/api/admin/auth/step-up', 'POST'], ['/api/admin/two-factor/enable', 'POST'], ['/api/admin/me', 'GET']] as [$path, $method]) {
    $check(!AdminRoutes::requiresStepUp($path, $method), "No step-up for routine $method $path");
}
foreach (['/api/admin/roles', '/api/admin/permissions', '/api/admin/admins/2/sessions'] as $path) {
    $check(AdminRoutes::capabilities($path, 'GET') === ['admins.view'], "Super-admin only: $path");
}
$check(AdminRoutes::capabilities('/api/admin/account/sessions', 'GET') === [] && AdminRoutes::capabilities('/api/admin/two-factor/setup', 'POST') === [], 'Own account routes need no module permission');
$check(\ReGen\Routes::publicAuthMutation('/api/admin/auth/two-factor', 'POST'), 'Sign-in code step is a public auth post');

// Security monitor guide: diagnostics keep codes and schema names only, and old records can be traced in the log.
$cause = new PDOException("SQLSTATE[42S02]: Base table or view not found: 1146 Table 'secretdb.mochi_profiles' doesn't exist for ali@example.com");
$cause->errorInfo = ['42S02', 1146, ''];
$found = \ReGen\IncidentGuide::diagnostics($cause, 'request');
$text = \ReGen\IncidentGuide::record($found, '0123456789abcdef');
$check(($found['object'] ?? '') === 'mochi_profiles' && !str_contains($text, 'ali@example.com') && !str_contains($text, 'secretdb'), 'Diagnostics keep the table name and no message text');
$check(\ReGen\IncidentGuide::parse($text)['databaseCode'] === '1146' && \ReGen\IncidentGuide::reference($text) === '0123456789abcdef', 'Recorded diagnostics read back');
$check(\ReGen\IncidentGuide::route('/api/resumes/42/share/AbC123token456789012345678901') === '/api/resumes/{id}/share/{value}', 'Record numbers and tokens are masked in paths');
$guide = \ReGen\IncidentGuide::describe('runtime:abc:2026-12-04-08', $text, \ReGen\IncidentGuide::parse($text), false);
$check($guide['kind'] === 'db_schema' && str_contains($guide['meaning'], 'mochi_profiles') && in_array('check', $guide['actions'], true), 'A missing table is explained and can be rechecked');
$check(\ReGen\IncidentGuide::describe('runtime:abc:x', 'A request could not complete. Reference 0123456789abcdef. Check the log.', [], true)['kind'] === 'unknown', 'Older records say that details were not kept');
foreach (['login:a:1' => 'login', 'mail:x' => 'mail', 'worker:x' => 'worker', 'storage:x' => 'storage', 'audit-fallback:x' => 'audit', 'managed-updates:x' => 'live'] as $key => $kind) {
    foreach ([false, true] as $malay) $check(\ReGen\IncidentGuide::describe($key, 'Detected.', [], $malay)['kind'] === $kind, "Guidance exists for $kind");
}
$log = tempnam(sys_get_temp_dir(), 'log');
file_put_contents($log, '[04-Dec] [ReGen PHP Error] {"requestId":"0123456789abcdef","type":"PDOException","source":"A.php:1","password":"x"}' . "
");
$traced = \ReGen\IncidentGuide::fromLog(['0123456789abcdef'], $log);
unlink($log);
$check($traced === ['0123456789abcdef' => ['type' => 'PDOException', 'source' => 'A.php:1']], 'Only known diagnostic fields are read from the log');

// Opening a user's document needs both permissions, and only the three read paths exist.
foreach (['/api/admin/users/5/resumes/9', '/api/admin/users/5/letters/9/pdf', '/api/admin/users/5/resumes/9/preview'] as $path) {
    $check(AdminRoutes::capabilities($path, 'GET') === ['users.view', 'users.documents'] && AdminRoutes::capabilities($path, 'POST') !== ['users.view', 'users.documents'], "Document view is read-only and guarded: $path");
}

if (!in_array('--integration', $argv, true)) {
    echo "Admin security checks passed ($assertions assertions; unit only, no database).\n";
    exit(0);
}

// Integration: disposable database created from schema.sql.
$env = [];
foreach (file(dirname(__DIR__) . '/.env', FILE_IGNORE_NEW_LINES) ?: [] as $line) {
    if (preg_match('/^([A-Z_]+)="?(.*?)"?\s*$/', $line, $m)) $env[$m[1]] = $m[2];
}
$name = 'kerjayaku_check_' . bin2hex(random_bytes(4));
$server = new PDO('mysql:host=' . ($env['DB_HOST'] ?? '127.0.0.1') . ';port=' . ($env['DB_PORT'] ?? '3306'), $env['DB_USER'] ?? 'root', $env['DB_PASS'] ?? '',
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$server->exec("CREATE DATABASE `$name`");
try {
    $db = new PDO('mysql:host=' . ($env['DB_HOST'] ?? '127.0.0.1') . ';port=' . ($env['DB_PORT'] ?? '3306') . ";dbname=$name;charset=utf8mb4", $env['DB_USER'] ?? 'root', $env['DB_PASS'] ?? '',
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::MYSQL_ATTR_MULTI_STATEMENTS => true]);
    $db->exec((string) file_get_contents(dirname(__DIR__) . '/database/schema.sql'));
    $root = sys_get_temp_dir() . '/kerjayaku-check-' . bin2hex(random_bytes(4));
    mkdir($root . '/storage', 0700, true);
    $insert = $db->prepare('INSERT INTO admins (first_name,last_name,email,password_hash,role,status,must_change_password) VALUES (?,?,?,?,?,?,0)');
    $insert->execute(['Test', 'Super', 'super@check.test', password_hash('unused-' . bin2hex(random_bytes(8)), PASSWORD_DEFAULT), 'super_admin', 'active']);
    $superId = (int) $db->lastInsertId();
    $insert->execute(['Test', 'Delegate', 'delegate@check.test', password_hash('unused-' . bin2hex(random_bytes(8)), PASSWORD_DEFAULT), 'admin', 'active']);
    $delegateId = (int) $db->lastInsertId();

    $box = new SecretBox($root);
    $check($box->open($box->seal('secret value')) === 'secret value' && $box->seal('x') !== $box->seal('x'), 'Secret box round trip with random IV');
    $two = new TwoFactorService($db, $box);
    $secret = Totp::generateSecret();
    $wrong = Totp::codeAt(Totp::base32Decode($secret), intdiv(time(), 30)) === '000000' ? '111111' : '000000';
    $check($throws(fn() => $two->enable($delegateId, $secret, $wrong)), 'Wrong enable code rejected');
    $codes = $two->enable($delegateId, $secret, Totp::codeAt(Totp::base32Decode($secret), intdiv(time(), 30)));
    $check(count($codes) === 10 && count(array_unique($codes)) === 10, 'Ten unique recovery codes');
    $stored = $db->query("SELECT totp_secret FROM admins WHERE id = $delegateId")->fetchColumn();
    $check(str_starts_with((string) $stored, 'v1.') && !str_contains((string) $stored, $secret), 'Secret stored encrypted');
    $check($throws(fn() => $two->enable($delegateId, $secret, Totp::codeAt(Totp::base32Decode($secret), intdiv(time(), 30)))), 'Cannot enable twice');
    $check(!$two->verify($delegateId, Totp::codeAt(Totp::base32Decode($secret), intdiv(time(), 30))), 'Code used during setup cannot be replayed');
    $check($two->verify($delegateId, $codes[0]) && !$two->verify($delegateId, $codes[0]), 'Recovery code works once');
    $check($two->recoveryCodesLeft($delegateId) === 9, 'Recovery code count');
    for ($i = 0; $i < 5; $i++) $two->verify($delegateId, '000000');
    $row = $db->query("SELECT * FROM admins WHERE id = $delegateId")->fetch();
    $check(TwoFactorService::locked($row), 'Five wrong codes lock the account');
    $check(!$two->verify($delegateId, $codes[1]), 'Locked account rejects even a valid recovery code');
    $two->reset($delegateId, $superId, 'Lost phone, verified by call');
    $row = $db->query("SELECT * FROM admins WHERE id = $delegateId")->fetch();
    $check($row['totp_secret'] === null && !TwoFactorService::locked($row) && $two->recoveryCodesLeft($delegateId) === 0, 'Reset clears key, codes and lock');

    $sessions = new AdminSessions($db);
    $sessions->start($delegateId, 'key-a', 'Mozilla/5.0 (Windows) Chrome/1');
    $sessions->start($delegateId, 'key-b', 'Mozilla/5.0 (iPhone) Safari/1');
    $check($sessions->active($delegateId, 'key-a') && !$sessions->active($superId, 'key-a') && !$sessions->active($delegateId, 'key-z'), 'Session key bound to its admin');
    $check($sessions->revokeAll($delegateId, 'test', 'key-a') === 1 && $sessions->active($delegateId, 'key-a') && !$sessions->active($delegateId, 'key-b'), 'Revoke others keeps current');
    $list = $sessions->list($delegateId, 'key-a');
    $check(count($list) === 1 && $list[0]['current'] === true, 'Session list marks current');

    $roles = new RoleService($db);
    $all = $roles->list();
    $check(count($all) === 5 && count(array_filter($all, fn($r) => $r['builtIn'])) === 5, 'Five built-in roles seeded');
    $roles->list();
    $check(count($roles->list()) === 5, 'Seeding is idempotent');
    $support = current(array_filter($all, fn($r) => $r['slug'] === 'support_agent'));
    $auditor = current(array_filter($all, fn($r) => $r['slug'] === 'auditor'));
    $check(array_filter($auditor['capabilities'], fn($c) => !str_ends_with($c, '.view') && $c !== 'audit.export') === [], 'Auditor role is read-only');
    $access = new AdminAccess($db);
    $delegate = $db->query("SELECT * FROM admins WHERE id = $delegateId")->fetch();
    $check($access->capabilities($delegate) === [], 'No role, no grants: no access');
    $roles->assign($delegateId, ['roleId' => $support['id'], 'grants' => ['pricing.view'], 'denies' => ['feedback.manage'], 'purpose' => 'Handles support tickets', 'version' => 0], $superId);
    $delegate = $db->query("SELECT * FROM admins WHERE id = $delegateId")->fetch();
    $caps = $access->capabilities($delegate);
    $check(in_array('support.manage', $caps, true) && in_array('pricing.view', $caps, true) && !in_array('feedback.manage', $caps, true) && in_array('feedback.view', $caps, true), 'Role + grant - removal');
    $check($access->allows($delegate, '/api/admin/tickets/1', 'PATCH') && !$access->allows($delegate, '/api/admin/pricing/x', 'PUT') && !$access->allows($delegate, '/api/admin/roles', 'GET'), 'Route checks follow effective access');
    try { $roles->assign($delegateId, ['roleId' => $support['id'], 'purpose' => 'Handles support tickets', 'version' => 0], $superId); $stale = false; } catch (\ReGen\ConcurrentUpdate) { $stale = true; }
    $check($stale, 'Concurrent access change detected');
    $check($throws(fn() => $roles->assign($superId, ['roleId' => $support['id'], 'purpose' => 'Should not work here', 'version' => 0], $superId)), 'Super admins cannot be given a role');
    $customId = $roles->create(['name' => 'Night shift', 'description' => 'Support out of hours', 'capabilities' => ['support.view', 'support.manage']], $superId);
    $roles->update($customId, ['name' => 'Night shift', 'capabilities' => ['support.view'], 'version' => 1], $superId);
    try { $roles->update($customId, ['name' => 'Night shift', 'capabilities' => ['support.view'], 'version' => 1], $superId); $stale = false; } catch (\ReGen\ConcurrentUpdate) { $stale = true; }
    $check($stale && $roles->capabilities($customId) === ['support.view'], 'Role edit with version check');
    $check($throws(fn() => $roles->delete((int) $support['id'], $superId)), 'Built-in role cannot be deleted');
    $roles->assign($delegateId, ['roleId' => $customId, 'purpose' => 'Handles support tickets', 'version' => 1], $superId);
    $check($throws(fn() => $roles->delete($customId, $superId)), 'Role in use cannot be deleted');
    $roles->assign($delegateId, ['roleId' => null, 'purpose' => 'Handles support tickets', 'version' => 2], $superId);
    $roles->delete($customId, $superId);
    $check($roles->find($customId) === null, 'Unused custom role deleted');
    $alerts = new \ReGen\AdminAlertService($db);
    $monitor = new \ReGen\OperationsMonitor($db);
    $record = 'A request could not complete. Reference 0123456789abcdef. Technical: type=LogicException; source=A.php:1';
    foreach (['01', '02'] as $hour) $alerts->incident('runtime:feed:2026-12-04-' . $hour, 'high', 'Fixture', $record, 'operations');
    $alerts->incident('runtime:beef:2026-12-04-01', 'high', 'Fixture', $record, 'operations');
    $alerts->incident('mail:2026-12-04-01', 'medium', 'Email delivery needs attention', '1 notification emails need investigation.', 'notifications');
    $listed = $monitor->security()['incidents'];
    $check(count($listed) === 3, 'Repeats of one problem are grouped');
    $repeated = array_values(array_filter($listed, static fn(array $row): bool => (int) $row['occurrences'] === 2))[0];
    $monitor->followUp((int) $repeated['id'], 'resolved', 'Fixture resolution note', $superId, true);
    $check((int) $db->query("SELECT COUNT(*) FROM security_incidents WHERE status='resolved'")->fetchColumn() === 2, 'Resolving covers the repeats and nothing else');
    $mailIssue = (int) $db->query("SELECT id FROM security_incidents WHERE incident_key LIKE 'mail:%'")->fetchColumn();
    $check($monitor->recheck($mailIssue, $superId, false) === true, 'An email issue closes once nothing is failing');
    $other = (int) $db->query("SELECT id FROM security_incidents WHERE incident_key LIKE 'runtime:beef%'")->fetchColumn();
    $check($throws(fn() => $monitor->recheck($other, $superId, false)), 'Code errors cannot be closed by a check');
    $alerts->incident('runtime:dbdb:2026-12-04-01', 'high', 'Fixture', 'A request could not complete. Reference 1123456789abcdef. Technical: type=PDOException; source=A.php:1; sqlState=42S02; databaseCode=1146', 'operations');
    $meaning = static fn(): string => implode(' ', array_map(static fn(array $row): string => ($row['guide']['kind'] ?? '') === 'db_schema' ? $row['guide']['meaning'] : '', $monitor->security()['incidents']));
    $check(str_contains($meaning(), 'finds nothing missing now'), 'A database issue says when the upgrade is already in place');
    $db->exec('DROP TABLE landing_source_daily');
    $check(str_contains($meaning(), 'Missing right now: landing_source_daily.'), 'A database issue names what is still missing');
    foreach (['03', '04'] as $hour) $alerts->incident('mail:2026-12-04-' . $hour, 'medium', 'Email delivery needs attention', '1 notification emails need investigation.', 'notifications');
    $all = $monitor->recheckAll($superId, false);
    $check($all === ['cleared' => 1, 'still' => 1, 'manual' => 1], 'Check all closes what has cleared, once per problem: ' . json_encode($all));
    $check((int) $db->query("SELECT COUNT(*) FROM security_incidents WHERE status<>'resolved'")->fetchColumn() === 2, 'Unfixed and code issues stay open, cleared repeats close');

    $db->exec("INSERT INTO users (first_name,last_name,email,password_hash) VALUES ('Doc','Owner','owner@example.test','x'),('Other','Person','other@example.test','x')");
    [$ownerId, $otherId] = array_map('intval', $db->query("SELECT id FROM users WHERE email IN ('owner@example.test','other@example.test') ORDER BY id")->fetchAll(PDO::FETCH_COLUMN));
    $data = json_encode(\ReGen\TemplateCatalog::sample('classic'), JSON_THROW_ON_ERROR);
    $db->prepare('INSERT INTO resumes (user_id,title,resume_data) VALUES (?,?,?)')->execute([$ownerId, 'Fixture resume', $data]);
    $resumeId = (int) $db->lastInsertId();
    $db->prepare("INSERT INTO cover_letters (user_id,resume_id,company,role,company_details,job_description,body,letter_date) VALUES (?,?,?,?,'','','',CURRENT_DATE)")->execute([$ownerId, $resumeId, 'Syarikat', 'Analyst']);
    $letterId = (int) $db->lastInsertId();
    $db->exec('UPDATE realtime_delivery_state SET failures=3,retry_at=UTC_TIMESTAMP()+INTERVAL 1 HOUR WHERE id=1');
    $sent = [];
    $good = (new \ReGen\ManagedRealtime($db, static function (array $channels, string $event) use (&$sent): void { $sent[] = [$channels, $event]; }))->test($superId, false);
    $check($good['ok'] && $sent[0] === [['private-regen-admin-account-' . $superId], 'wake'], 'A live update test sends only a wake-up to the tester');
    $check((int) $db->query('SELECT failures FROM realtime_delivery_state WHERE id=1')->fetchColumn() === 0, 'A passing test lets waiting updates flow again');
    $bad = (new \ReGen\ManagedRealtime($db, static function (): void { throw new \Pusher\ApiErrorException('Invalid signature auth_signature=abc', 401); }))->test($superId, false);
    $check(!$bad['ok'] && $bad['result'] === 'credentials' && !str_contains($bad['message'], 'abc'), 'A rejected key is named without repeating the provider reply');
    foreach (['app' => [404, 'x'], 'limit' => [429, 'x'], 'network' => [0, 'x'], 'certificate' => [0, 'cURL error 60'], 'provider' => [500, 'x']] as $expected => [$status, $text]) {
        $check(\ReGen\ManagedRealtime::reason(new \Pusher\ApiErrorException($text, $status)) === $expected, "Live update failure is classified: $expected");
    }
    $documents = new \ReGen\Admin\UserDocuments($db);
    $found = $documents->find($ownerId, 'resumes', $resumeId);
    $check(str_contains($documents->html($found), 'cv-'), 'A saved resume renders for its owner record');
    $texts = implode(' ', array_column($documents->checks($ownerId, $documents->find($ownerId, 'letters', $letterId), false), 'text'));
    $check(str_contains($texts, 'the letter has no text'), 'An empty letter says why it cannot be downloaded');
    foreach (['resumes' => $resumeId, 'letters' => $letterId] as $kind => $id) {
        $hidden = false;
        try { $documents->find($otherId, $kind, $id); } catch (\OutOfBoundsException) { $hidden = true; }
        $check($hidden, "A document cannot be opened under another account: $kind");
    }

    $events = $db->query("SELECT event_type FROM audit_logs ORDER BY id")->fetchAll(PDO::FETCH_COLUMN);
    foreach (['admin.two_factor_enabled', 'admin.two_factor_failed', 'admin.account_locked', 'admin.two_factor_reset', 'admin.access_assigned', 'admin.role_created', 'admin.role_updated', 'admin.role_deleted'] as $event) {
        $check(in_array($event, $events, true), "Audit event recorded: $event");
    }
    array_map('unlink', glob($root . '/storage/configuration/*') ?: []);
    @rmdir($root . '/storage/configuration'); @rmdir($root . '/storage'); @rmdir($root);
} finally {
    $server->exec("DROP DATABASE IF EXISTS `$name`");
}
echo "Admin security checks passed ($assertions assertions; disposable database $name dropped).\n";
