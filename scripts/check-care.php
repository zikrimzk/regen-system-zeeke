<?php
declare(strict_types=1);

/**
 * Admin v3 phase A9 checks: response targets, queues, first reply and resolution times, role-based assignees,
 * saved replies and support settings, conversation text, and feedback triage.
 * With --integration, a disposable database is created from schema.sql and dropped afterwards.
 */

require dirname(__DIR__) . '/vendor/autoload.php';

use ReGen\{ConcurrentUpdate, FeedbackRepository, MessageText, SupportConfiguration, SupportRepository, SupportSla};

$assertions = 0;
$check = static function (bool $passed, string $message) use (&$assertions): void {
    $assertions++;
    if (!$passed) { fwrite(STDERR, "FAIL: $message\n"); exit(1); }
};
$throws = static function (callable $action, string $class = \DomainException::class, ?string $text = null): bool {
    try { $action(); return false; } catch (\Throwable $e) { return $e instanceof $class && ($text === null || str_contains($e->getMessage(), $text)); }
};

// Conversation text keeps paragraphs and numbered steps
$text = MessageText::clean("Hi Aina,\r\n\r\n\r\n1. Open Settings\n2. Choose Password   \n\n- Done\x07");
$check($text === "Hi Aina,\n\n1. Open Settings\n2. Choose Password\n\n- Done", 'Paragraphs and list markers kept; control characters removed');
$check(MessageText::clean(['x']) === '' && mb_strlen(MessageText::clean(str_repeat('a', 50), 10)) === 10, 'Non-text and length limits');

// Response targets
$sla = SupportConfiguration::DEFAULT_SLA;
$now = strtotime('2026-12-01 10:00:00 UTC');
$ticket = ['priority' => 'urgent', 'status' => 'open', 'created_at' => '2026-12-01 09:30:00', 'first_response_at' => null, 'resolved_at' => null];
$state = SupportSla::state($ticket, $sla, $now);
$check($state['first'] === 'due_soon' && $state['state'] === 'due_soon' && $state['firstDue'] === '2026-12-01 10:30:00' && $state['nextDue'] === '2026-12-01 10:30:00', 'Urgent request due soon within the hour');
$check(SupportSla::state([...$ticket, 'created_at' => '2026-12-01 08:00:00'], $sla, $now)['state'] === 'breached', 'Missed first reply');
$met = SupportSla::state([...$ticket, 'first_response_at' => '2026-12-01 09:45:00'], $sla, $now);
$check($met['first'] === 'met' && $met['nextDue'] === '2026-12-01 17:30:00', 'After the first reply, the resolution time is next');
$check(SupportSla::state([...$ticket, 'priority' => 'low', 'created_at' => '2026-11-30 10:00:00'], $sla, $now)['state'] === 'on_track', 'Low priority has longer targets');
$done = SupportSla::state([...$ticket, 'status' => 'resolved', 'first_response_at' => '2026-12-01 09:40:00', 'resolved_at' => '2026-12-01 20:00:00'], $sla, $now);
$check($done['state'] === 'late' && $done['first'] === 'met' && $done['nextDue'] === null, 'Resolved after the target is late');
$check(SupportSla::state([...$ticket, 'status' => 'closed'], $sla, $now)['first'] === 'late', 'Closed without a visible reply counts as a late first reply');

if (!in_array('--integration', $argv, true)) {
    echo "Care checks passed ($assertions assertions; unit only, no database).\n";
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
    $super = (int) $db->lastInsertId();
    $db->exec("INSERT INTO admin_roles (slug,name,capabilities) VALUES ('helpdesk','Helpdesk','[\"support.view\",\"support.manage\"]'), ('viewer','Viewer','[\"support.view\"]')");
    $helpdesk = (int) $db->query("SELECT id FROM admin_roles WHERE slug='helpdesk'")->fetchColumn();
    $viewerRole = (int) $db->query("SELECT id FROM admin_roles WHERE slug='viewer'")->fetchColumn();
    $db->prepare("INSERT INTO admins (first_name,last_name,email,password_hash,role,role_id,status,must_change_password) VALUES ('Ravi','Agent','ravi@check.test','x','admin',?,'active',0), ('Mei','Viewer','mei@check.test','x','admin',?,'active',0)")->execute([$helpdesk, $viewerRole]);
    $agent = (int) $db->query("SELECT id FROM admins WHERE email='ravi@check.test'")->fetchColumn();
    $viewer = (int) $db->query("SELECT id FROM admins WHERE email='mei@check.test'")->fetchColumn();
    $db->exec("INSERT INTO users (first_name,last_name,email,password_hash,account_status,email_verified_at,language) VALUES ('Siti','Rahman','siti@check.test','x','active',UTC_TIMESTAMP(),'ms')");
    $user = (int) $db->lastInsertId();

    // Settings: the old single target becomes the normal-priority first reply; versions; changed fields only in the log
    $config = new SupportConfiguration($db);
    $db->exec("INSERT INTO operations_settings (setting_key,payload) VALUES ('support_configuration','{\"responseHours\":12,\"message\":\"Tell us more.\",\"replies\":[{\"title\":\"Hello\",\"body\":\"Hi there\"}]}')");
    $c = $config->get();
    $check($c['sla']['normal']['first'] === 12 && $c['sla']['urgent']['first'] === 1 && $c['replies'][0]['language'] === 'en' && $c['version'] === 0, 'Older settings carried over');
    $sla = $c['sla']; $sla['high'] = ['first' => 2, 'resolve' => 1];
    $check($throws(fn() => $config->save(['sla' => $sla, 'message' => 'Hi', 'replies' => [], 'version' => 0], $super), \DomainException::class, 'no shorter'), 'Resolution target cannot be shorter than first reply');
    $check($throws(fn() => $config->save(['message' => 'Hi', 'replies' => [['title' => 'x', 'body' => 'y', 'language' => 'fr']], 'version' => 0], $super)), 'Reply language checked');
    $sla['high'] = ['first' => 2, 'resolve' => 24];
    $replies = [['title' => 'Password help', 'body' => "Hi {firstName},\n\n1. Open Profile\n2. Choose Password", 'language' => 'en'], ['title' => 'Bantuan kata laluan', 'body' => 'Hai {firstName}', 'language' => 'ms']];
    $config->save(['sla' => $sla, 'message' => 'Tell us more.', 'replies' => $replies, 'version' => 0], $super);
    $c = $config->get();
    $check($c['version'] === 1 && $c['sla']['high']['first'] === 2 && str_contains($c['replies'][0]['body'], "\n\n1. Open Profile") && $c['replies'][1]['language'] === 'ms', 'Targets and replies saved, with paragraphs and steps');
    $check($throws(fn() => $config->save(['sla' => $sla, 'message' => 'x', 'replies' => [], 'version' => 0], $super), ConcurrentUpdate::class), 'Stale settings rejected');
    $log = json_decode((string) $db->query("SELECT metadata FROM audit_logs WHERE event_type='admin.support_configuration_updated' ORDER BY id DESC LIMIT 1")->fetchColumn(), true);
    $check(isset($log['before']['targets'], $log['after']['saved replies']) && !isset($log['after']['welcome message']), 'Settings log shows only what changed');
    $config->save(['responseHours' => 6, 'message' => 'Tell us more.', 'replies' => $replies], $super);
    $check($config->get()['sla']['normal']['first'] === 6, 'Older clients can still set the normal target');

    // Assignees come from role permissions
    $support = new SupportRepository($db);
    $ids = array_column($support->assignees(), 'id');
    $check(in_array($super, $ids, true) && in_array($agent, $ids, true) && !in_array($viewer, $ids, true), 'Assignees: super admin and role with support changes, not view-only');

    // A request's life: first reply, internal notes, resolution, reopening
    $id = $support->create($user, ['subject' => 'Cannot download PDF', 'body' => "It fails.\n\n1. Click Download\n2. Nothing happens", 'category' => 'technical']);
    $row = static fn() => $db->query("SELECT * FROM support_tickets WHERE id=$id")->fetch();
    $check(str_contains($db->query("SELECT body FROM support_messages WHERE ticket_id=$id")->fetchColumn(), "\n\n1. Click Download\n2."), 'Requests keep the steps people write');
    $queue = $support->queue(['queue' => 'needs_reply'], $super, 1);
    $check($queue['total'] === 1 && $queue['items'][0]['language'] === 'ms' && $queue['items'][0]['sla']['first'] === 'on_track' && $queue['counts']['unassigned'] === 1, 'New request needs a reply and has an on-track target');
    $check($throws(fn() => $support->update($id, null, $super, ['body' => '', 'status' => 'open', 'priority' => 'normal', 'assignedAdminId' => $viewer, 'version' => 1], []), \DomainException::class, 'support access'), 'View-only administrators cannot be assigned');
    $support->update($id, null, $super, ['body' => 'Checking logs.', 'internalNote' => true, 'status' => 'in_progress', 'priority' => 'high', 'assignedAdminId' => $agent, 'version' => 1], []);
    $check($row()['first_response_at'] === null && (int) $row()['assigned_admin_id'] === $agent, 'An internal note is not a reply');
    $check($support->queue(['queue' => 'mine'], $agent, 1)['total'] === 1 && $support->queue(['queue' => 'unassigned'], $super, 1)['total'] === 0, 'Mine and unassigned queues');
    $check($support->queue(['queue' => 'needs_reply'], $super, 1)['total'] === 1, 'Still needs a reply after a note');
    $support->update($id, null, $agent, ['body' => "Hi Siti,\n\nPlease try again.", 'status' => 'waiting_user', 'priority' => 'high', 'assignedAdminId' => $agent, 'version' => 2], []);
    $first = $row()['first_response_at'];
    $check($first !== null && $support->queue(['queue' => 'needs_reply'], $super, 1)['total'] === 0 && $support->queue(['queue' => 'waiting'], $super, 1)['total'] === 1, 'A visible reply sets the first reply time');
    $support->update($id, $user, $user, ['body' => 'Still broken.', 'version' => 3], []);
    $check($support->queue(['queue' => 'needs_reply'], $super, 1)['total'] === 1 && $row()['status'] === 'open', 'A user reply puts it back in Needs a reply');
    $support->update($id, null, $agent, ['body' => 'Fixed now.', 'status' => 'resolved', 'priority' => 'high', 'assignedAdminId' => $agent, 'version' => 4], []);
    $check($row()['first_response_at'] === $first && $row()['resolved_at'] !== null && $support->queue(['queue' => 'done'], $super, 1)['total'] === 1, 'First reply kept; resolution time recorded');
    $support->update($id, null, $agent, ['body' => '', 'status' => 'closed', 'priority' => 'high', 'assignedAdminId' => $agent, 'version' => 5], []);
    $resolved = $row()['resolved_at'];
    $check($resolved !== null, 'Closing keeps the resolution time');
    $support->reopen($id, $super, 6);
    $check($row()['resolved_at'] === null && $row()['status'] === 'open', 'Reopening clears the resolution time');

    // Missed targets
    $late = $support->create($user, ['subject' => 'Billing question', 'body' => 'I was charged twice.', 'category' => 'billing']);
    $db->exec("UPDATE support_tickets SET created_at = UTC_TIMESTAMP() - INTERVAL 30 HOUR WHERE id=$late");
    $breached = $support->queue(['queue' => 'breached'], $super, 1);
    $check($breached['total'] === 1 && (int) $breached['items'][0]['id'] === $late && $breached['items'][0]['sla']['state'] === 'breached' && $breached['counts']['breached'] === 1, 'Missed first reply appears in Missed target');
    $sorted = $support->queue(['queue' => 'all', 'sort' => 'due'], $super, 1)['items'];
    $check((int) $sorted[0]['id'] === $late, 'Due-soonest sorting puts the missed request first');
    $check($support->queue(['queue' => 'all', 'search' => '#' . $late], $super, 1)['total'] === 1 && $support->queue(['queue' => 'all', 'category' => 'billing'], $super, 1)['total'] === 1 && $support->queue(['queue' => 'all', 'priority' => 'urgent'], $super, 1)['total'] === 0, 'Search and filters');
    $detail = $support->detail($id, null);
    $staff = array_values(array_filter($detail['messages'], static fn(array $m): bool => $m['author_type'] === 'admin' && (int) $m['internal_note'] === 0));
    $check($detail['ticket']['language'] === 'ms' && isset($detail['ticket']['sla']['firstDue']) && $staff[0]['author_name'] === 'Ravi Agent', 'Detail shows language, targets and who replied');
    $check(!isset($support->detail($id, $user)['messages'][0]['author_name']) && count(array_filter($support->detail($id, $user)['messages'], static fn(array $m): bool => (int) $m['internal_note'] === 1)) === 0, 'Requesters never see notes or staff names');

    // Feedback triage
    $feedback = new FeedbackRepository($db);
    foreach ([[2, 'resume', 'The PDF export broke my layout.'], [5, 'ai', 'AI review is really helpful!'], [3, 'templates', 'More modern templates please.']] as $i => [$rating, $area, $comment]) {
        $feedback->submit($user, ['rating' => $rating, 'area' => $area, 'comment' => $comment, 'submissionKey' => sprintf('00000000-0000-4000-8000-%012d', $i)]);
    }
    $period = ['start' => gmdate('Y-m-d H:i:s', time() - 86400), 'end' => gmdate('Y-m-d H:i:s', time() + 86400)];
    $check($feedback->listing('', 1, $period, ['rating' => 'low'])['total'] === 1 && $feedback->listing('', 1, $period, ['area' => 'ai'])['total'] === 1 && $feedback->listing('', 1, $period, ['search' => 'modern'])['total'] === 1, 'Feedback filters by rating, area and text');
    $list = $feedback->listing('new', 1, $period);
    $check($list['counts']['new'] === 3 && $list['counts']['planned'] === 0, 'Counts by status');
    $low = $feedback->listing('', 1, $period, ['rating' => 'low'])['items'][0];
    $feedback->review((int) $low['id'], ['status' => 'planned', 'note' => "Fix in the next release.\n\n1. Check export", 'version' => (int) $low['version']], $super);
    $history = $feedback->reviews((int) $low['id']);
    $check($history[0]['admin_name'] === 'Aina Admin' && str_contains($history[0]['note'], "\n\n1. Check export") && $feedback->listing('', 1, $period)['counts']['planned'] === 1, 'Review saved with reviewer name and steps kept');
    $check($throws(fn() => $feedback->review((int) $low['id'], ['status' => 'resolved', 'version' => (int) $low['version']], $super), ConcurrentUpdate::class), 'Stale reviews rejected');
    $feedback->savePolicy(['enabled' => true, 'downloadPrompt' => false, 'reward' => 5, 'rewardLimit' => 1], $super);
    $log = json_decode((string) $db->query("SELECT metadata FROM audit_logs WHERE event_type='admin.feedback_policy_updated' ORDER BY id DESC LIMIT 1")->fetchColumn(), true);
    $check(($log['before']['downloadPrompt'] ?? null) === true && ($log['after']['downloadPrompt'] ?? null) === false && !isset($log['after']['reward']), 'Feedback settings log shows only what changed');

    echo "Care checks passed ($assertions assertions; disposable database $name dropped).\n";
} finally {
    $server->exec("DROP DATABASE IF EXISTS `$name`");
}
