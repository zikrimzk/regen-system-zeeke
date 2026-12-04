<?php
declare(strict_types=1);

/**
 * Admin v3 phase A7 checks: editable email wording in English and Malay, the language each account receives,
 * broadcasts with segments, scheduling and cancellation, and the delivery log.
 * With --integration, a disposable database is created from schema.sql and dropped afterwards. No email leaves the machine.
 */

require dirname(__DIR__) . '/vendor/autoload.php';

use ReGen\{ConcurrentUpdate, EmailBroadcasts, EmailDeliveryRepository, EmailTemplate, EmailTemplates, EmailVerificationService, NotificationService};
use ReGen\Admin\UserDirectory;

$assertions = 0;
$check = static function (bool $passed, string $message) use (&$assertions): void {
    $assertions++;
    if (!$passed) { fwrite(STDERR, "FAIL: $message\n"); exit(1); }
};
$throws = static function (callable $action, string $class = \DomainException::class, ?string $text = null): bool {
    try { $action(); return false; } catch (\Throwable $e) { return $e instanceof $class && ($text === null || str_contains($e->getMessage(), $text)); }
};
$sent = [];
$mailer = static function () use (&$sent): EmailVerificationService {
    return new EmailVerificationService('http://localhost:8088', 'testing', 'support@regen.local', 'Kerjayaku', '', 3600,
        static function (string $email, string $subject, string $message) use (&$sent): bool { $sent[] = ['email' => $email, 'subject' => $subject, 'body' => quoted_printable_decode($message)]; return true; });
};

// Built-in wording and variables
$templates = new EmailTemplates();
$text = $templates->render('verify_email', 'ms', ['firstName' => 'Aina', 'minutes' => 60]);
$check($text['subject'] === 'Sahkan akaun Kerjayaku anda' && str_contains($text['intro'], 'Hai Aina') && str_contains($text['detail'], '60 minit'), 'Malay built-in wording with variables');
$check($templates->render('announcement', 'en', ['title' => "Line\nbreak", 'message' => 'Hello'])['subject'] === 'Line break', 'Subjects never contain line breaks');
$check($templates->render('welcome', 'xx', [])['subject'] === 'Welcome to Kerjayaku', 'Unknown languages use English');
$check($throws(fn() => $templates->validate('welcome', [...EmailTemplates::defaults('welcome', 'en'), 'detail' => 'Hi {password}']), \DomainException::class, '{password}'), 'Unknown variables rejected');
$check($throws(fn() => $templates->validate('announcement', [...EmailTemplates::defaults('announcement', 'en'), 'detail' => 'No content']), \DomainException::class, '{message}'), 'Required variables kept');
$check($throws(fn() => $templates->validate('welcome', [...EmailTemplates::defaults('welcome', 'en'), 'subject' => ''])) && $throws(fn() => $templates->validate('nope', [])), 'Empty subject and unknown email rejected');
$clean = $templates->validate('welcome', [...EmailTemplates::defaults('welcome', 'en'), 'subject' => "  Hello\n there  "]);
$check($clean['subject'] === 'Hello there', 'Subject whitespace normalised');
foreach (EmailTemplates::LOCALES as $locale) foreach ((new EmailTemplates())->listing() as $item) {
    $defaults = EmailTemplates::defaults($item['key'], $locale);
    $check($templates->validate($item['key'], $defaults) !== [], "Built-in $locale wording for {$item['key']} passes its own rules");
}

// The layout escapes wording and carries the language
$mail = new EmailTemplate('<b>Hi</b>', '<script>x</script>', 'Heading', 'Detail', [], 'Go', 'https://kerjayaku.example/x', [], 'ms');
$check(!str_contains($mail->html(), '<script>') && str_contains($mail->html(), '&lt;script&gt;') && str_contains($mail->html(), 'lang="ms"') && str_contains($mail->html(), 'Dikendalikan oleh'), 'Wording is escaped and the email declares its language');

// Sending uses the right template
$service = $mailer()->useTemplates(new EmailTemplates());
$service->sendNotification('aina@example.test', 'Ticket answered', 'We replied to your ticket.', '/support?ticket=4', category: 'support');
$check(str_contains(end($sent)['body'], 'View support ticket') && str_contains(end($sent)['body'], 'We replied to your ticket.') && end($sent)['subject'] === 'Ticket answered', 'Support notices use the support template');
$service->sendNotification('aina@example.test', 'Your Kerjayaku payment receipt', "Your package is ready.\n\nPackage: Sprint\nPayment: MYR 23.20\nOrder reference: RG-" . str_repeat('a', 32), '/store/payments?order=RG-' . str_repeat('a', 32), receipt: true);
$check(str_contains(end($sent)['body'], 'RM 23.20') && str_contains(end($sent)['body'], 'Order summary'), 'Receipts keep their order rows');
$service->sendNotification('ops@example.test', 'Queue stuck', 'Check the worker.', '/admin');
$check(str_contains(end($sent)['body'], 'Open administration'), 'Administrator alerts are unchanged');
$preview = $service->preview('welcome', 'ms');
$check($preview['subject'] === 'Selamat datang ke Kerjayaku' && str_contains($preview['html'], 'Hubungi bantuan') && str_contains($preview['html'], 'Buka Studio Resume'), 'Malay preview with Malay footer');
$check(str_contains($service->preview('announcement', 'en')['html'], 'Your weekly career tips'), 'Previews use example values');
$check(EmailBroadcasts::textFor(['title' => 'Hi', 'body' => 'Hello', 'title_ms' => 'Hai', 'body_ms' => 'Helo'], 'ms') === ['Hai', 'Helo'] && EmailBroadcasts::textFor(['title' => 'Hi', 'body' => 'Hello', 'title_ms' => null, 'body_ms' => null], 'ms') === ['Hi', 'Hello'], 'Broadcast text by language, falling back to English');
$check(EmailBroadcasts::state(['status' => 'queued', 'scheduled_at' => gmdate('Y-m-d H:i:s', time() + 600), 'recipient_count' => 0, 'last_user_id' => 0]) === 'scheduled'
    && EmailBroadcasts::state(['status' => 'completed', 'scheduled_at' => null, 'recipient_count' => 3, 'last_user_id' => 3]) === 'sent', 'Broadcast states');

if (!in_array('--integration', $argv, true)) {
    echo "Email checks passed ($assertions assertions; unit only, no database, no email sent).\n";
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
    $people = [];
    foreach ([['siti', 'ms', true], ['ravi', 'en', true], ['mei', null, true], ['adam', 'ms', false]] as [$person, $language, $verified]) {
        $db->prepare("INSERT INTO users (first_name,last_name,email,password_hash,account_status,email_verified_at,language) VALUES (?,?,?,'x','active',?,?)")
            ->execute([ucfirst($person), 'Test', "$person@check.test", $verified ? gmdate('Y-m-d H:i:s') : null, $language]);
        $people[$person] = (int) $db->lastInsertId();
    }
    // Siti and Ravi opted in to announcement emails.
    foreach (['siti', 'ravi'] as $person) $db->prepare('INSERT INTO notification_preferences (user_id,account_email,support_email,announcement_email,security_email,in_app_enabled,browser_enabled,consent_updated_at) VALUES (?,1,1,1,1,1,0,UTC_TIMESTAMP())')->execute([$people[$person]]);

    // Saved wording
    $templates = new EmailTemplates($db);
    $welcome = [...EmailTemplates::defaults('welcome', 'ms'), 'subject' => 'Selamat datang, {firstName}!', 'version' => 0];
    $templates->save('welcome', 'ms', $welcome, $admin);
    $check((new EmailTemplates($db))->render('welcome', 'ms', ['firstName' => 'Siti'])['subject'] === 'Selamat datang, Siti!', 'Saved wording is used');
    $check((new EmailTemplates($db))->render('welcome', 'en', [])['subject'] === 'Welcome to Kerjayaku', 'Other language keeps the built-in wording');
    $check($throws(fn() => $templates->save('welcome', 'ms', $welcome, $admin), ConcurrentUpdate::class), 'Version conflicts detected');
    $log = json_decode((string) $db->query("SELECT metadata FROM audit_logs WHERE event_type='admin.email_template_updated' ORDER BY id DESC LIMIT 1")->fetchColumn(), true);
    $check(($log['before']['subject'] ?? '') === 'Selamat datang ke Kerjayaku' && ($log['after']['subject'] ?? '') === 'Selamat datang, {firstName}!' && !isset($log['after']['detail']), 'Only changed fields are logged, before and after');
    $listing = (new EmailTemplates($db))->listing();
    $entry = array_values(array_filter($listing, static fn(array $i): bool => $i['key'] === 'welcome'))[0];
    $check($entry['languages']['ms']['customised'] && !$entry['languages']['en']['customised'] && $entry['languages']['ms']['version'] === 1 && $entry['languages']['ms']['updatedBy'] === 'Aina Admin', 'Listing shows which language is customised');

    // The recipient's language decides the wording
    $sent = [];
    $service = $mailer()->useTemplates(new EmailTemplates($db));
    $check((new EmailTemplates($db))->languageFor('siti@check.test') === 'ms' && (new EmailTemplates($db))->languageFor('mei@check.test') === null, 'Saved language looked up by address');
    $service->sendNotification('siti@check.test', 'Ignored', 'Ignored', '/builder', welcome: true);
    $check(end($sent)['subject'] === 'Selamat datang, Siti!', 'Malay account gets Malay wording with its first name');
    $service->sendNotification('ravi@check.test', 'Ignored', 'Ignored', '/builder', welcome: true);
    $check(end($sent)['subject'] === 'Welcome to Kerjayaku', 'English account gets English wording');
    $service->sendNotification('mei@check.test', 'New sign-in', 'A new device signed in.', '/notifications', category: 'security');
    $check(str_contains(end($sent)['body'], 'Security details') && str_contains(end($sent)['body'], 'Manage email preferences'), 'No saved language: English in the worker');
    $templates->reset('welcome', 'ms', $admin);
    $check((new EmailTemplates($db))->render('welcome', 'ms', [])['subject'] === 'Selamat datang ke Kerjayaku' && $throws(fn() => $templates->reset('welcome', 'ms', $admin), \DomainException::class, 'already'), 'Reset restores the built-in wording once');

    // Broadcasts
    $directory = new UserDirectory($db);
    $directory->setTags($people['siti'], ['interns'], $admin);
    $directory->setTags($people['adam'], ['interns'], $admin);
    $segment = $directory->saveSegment(null, ['name' => 'Interns', 'filters' => ['tag' => 'interns']], $admin);
    $broadcasts = new EmailBroadcasts($db);
    $check($broadcasts->estimate('active', null) === ['recipients' => 4, 'emails' => 2], 'Estimate counts recipients and opted-in emails');
    $check($broadcasts->estimate('verified', $segment) === ['recipients' => 1, 'emails' => 1] && $broadcasts->estimate('active', $segment)['recipients'] === 2, 'Estimate respects verification and segment');
    $base = ['title' => 'Internship fair', 'body' => 'Meet employers this Saturday.', 'titleMs' => 'Pameran latihan industri', 'bodyMs' => 'Jumpa majikan Sabtu ini.', 'audience' => 'active', 'segmentId' => $segment, 'sendEmail' => true, 'confirm' => true];
    $check($throws(fn() => $broadcasts->create([...$base, 'confirm' => false], $admin), \DomainException::class, 'Confirm'), 'Sending needs confirmation');
    $check($throws(fn() => $broadcasts->create([...$base, 'bodyMs' => ''], $admin), \DomainException::class, 'Malay'), 'Malay title and message go together');
    $check($throws(fn() => $broadcasts->create([...$base, 'scheduledAt' => gmdate('Y-m-d\TH:i:s\Z', time() - 60)], $admin)), 'Past send times rejected');
    $now = $broadcasts->create($base, $admin);
    $later = $broadcasts->create([...$base, 'title' => 'Later news', 'segmentId' => null, 'scheduledAt' => gmdate('Y-m-d\TH:i:s\Z', time() + 3600)], $admin);
    $check($throws(fn() => $directory->deleteSegment($segment, $admin), \DomainException::class, 'used by'), 'A segment with a queued broadcast cannot be deleted');
    $sent = [];
    (new NotificationService($db))->work($mailer(), 50);
    $inbox = $db->query("SELECT user_id, title FROM user_notifications WHERE dedupe_key LIKE 'campaign:$now:%' ORDER BY user_id")->fetchAll(PDO::FETCH_KEY_PAIR);
    $check($inbox === [$people['siti'] => 'Pameran latihan industri', $people['adam'] => 'Pameran latihan industri'], 'Only segment members receive it, in their language');
    $check(count($sent) === 1 && $sent[0]['email'] === 'siti@check.test' && $sent[0]['subject'] === 'Pameran latihan industri' && str_contains($sent[0]['body'], 'Butiran pengumuman'), 'Email only to the opted-in, verified member, with the Malay template');
    $check((int) $db->query("SELECT COUNT(*) FROM user_notifications WHERE dedupe_key LIKE 'campaign:$later:%'")->fetchColumn() === 0, 'Scheduled broadcast waits for its time');
    $list = $broadcasts->listing()['items'];
    $first = array_values(array_filter($list, static fn(array $b): bool => $b['id'] === $now))[0];
    $check($first['state'] === 'sent' && $first['delivered'] === 2 && $first['emails']['accepted'] === 1 && $first['segmentName'] === 'Interns', 'Broadcast results');
    $check(array_values(array_filter($list, static fn(array $b): bool => $b['id'] === $later))[0]['state'] === 'scheduled', 'Scheduled state shown');
    $broadcasts->cancel($later, $admin);
    $check($throws(fn() => $broadcasts->cancel($later, $admin), ConcurrentUpdate::class) && $throws(fn() => $broadcasts->cancel($now, $admin), ConcurrentUpdate::class), 'Only unsent broadcasts can be cancelled');
    $db->exec("UPDATE notification_campaigns SET scheduled_at = UTC_TIMESTAMP() - INTERVAL 1 MINUTE WHERE id=$later");
    (new NotificationService($db))->work($mailer(), 50);
    $check((int) $db->query("SELECT COUNT(*) FROM user_notifications WHERE dedupe_key LIKE 'campaign:$later:%'")->fetchColumn() === 0, 'Cancelled broadcasts are never sent');
    $due = $broadcasts->create([...$base, 'title' => 'Due now', 'segmentId' => null, 'scheduledAt' => gmdate('Y-m-d\TH:i:s\Z', time() + 3600)], $admin);
    $db->exec("INSERT INTO users (first_name,last_name,email,password_hash,account_status,email_verified_at) VALUES ('Late','Joiner','late@check.test','x','active',UTC_TIMESTAMP())");
    $db->exec("UPDATE notification_campaigns SET scheduled_at = UTC_TIMESTAMP() - INTERVAL 1 MINUTE WHERE id=$due");
    (new NotificationService($db))->work($mailer(), 50);
    $check((int) $db->query("SELECT COUNT(*) FROM user_notifications WHERE dedupe_key LIKE 'campaign:$due:%'")->fetchColumn() === 5, 'A scheduled broadcast includes accounts created before it sends');
    $check((bool) $db->query("SELECT EXISTS(SELECT 1 FROM audit_logs WHERE event_type='admin.broadcast_created')")->fetchColumn() && (bool) $db->query("SELECT EXISTS(SELECT 1 FROM audit_logs WHERE event_type='admin.broadcast_cancelled')")->fetchColumn(), 'Broadcasts recorded');

    // Delivery log
    $deliveries = new EmailDeliveryRepository($db);
    $deliveries->record('template_test', 'Aina@Check.test', 'smtp', true);
    $deliveries->record('notification_announcement', 'ravi@check.test', 'smtp', false);
    $found = $deliveries->search(['email' => 'aina@check.test']);
    $check($found['total'] === 1 && $found['items'][0]['recipient_mask'] === 'a***@check.test' && !in_array('aina@check.test', array_map('strval', $found['items'][0]), true), 'Exact address found by hash; only the masked address is returned');
    $check($deliveries->search(['status' => 'failed'])['total'] === 1 && $deliveries->search(['purpose' => 'template_test'])['total'] === 1, 'Filter by result and email kind');
    $today = (new DateTimeImmutable('now', new DateTimeZone('Asia/Kuala_Lumpur')))->format('Y-m-d');
    $check($deliveries->search(['from' => $today, 'to' => $today])['total'] >= 2 && $deliveries->search(['from' => '2020-01-01', 'to' => '2020-01-02'])['total'] === 0, 'Filter by Malaysia dates');
    $check($throws(fn() => $deliveries->search(['email' => 'not-an-address'])), 'Partial addresses are not searched');
    $check(in_array('template_test', $deliveries->search([])['purposes'], true), 'Email kinds listed for the filter');
    $db->exec("UPDATE email_outbox SET status='failed' ORDER BY id LIMIT 1");
    $summary = (new NotificationService($db))->queueSummary();
    $check($summary['counts']['failed'] === 1 && str_contains($summary['attention'][0]['recipient'], '***') && !isset($summary['attention'][0]['title']), 'Needs-attention list is masked and has no message text');

    echo "Email checks passed ($assertions assertions; disposable database $name dropped; no email sent).\n";
} finally {
    $server->exec("DROP DATABASE IF EXISTS `$name`");
}
