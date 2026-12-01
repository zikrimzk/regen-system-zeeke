<?php
declare(strict_types=1);

/**
 * Admin v3 phase A6 checks: coupons and automatic offers through real checkout and payment confirmation,
 * limits, segments, scheduled price changes and segment-targeted campaigns.
 * With --integration, a disposable database is created from schema.sql and dropped afterwards.
 */

require dirname(__DIR__) . '/vendor/autoload.php';

use ReGen\{CampaignService, ConcurrentUpdate, FeaturePricing, PaymentOrders, PriceSchedules, Promotions, TokenStore};
use ReGen\Admin\UserDirectory;

$assertions = 0;
$check = static function (bool $passed, string $message) use (&$assertions): void {
    $assertions++;
    if (!$passed) { fwrite(STDERR, "FAIL: $message\n"); exit(1); }
};
$throws = static function (callable $action, string $class = \DomainException::class, ?string $text = null): bool {
    try { $action(); return false; } catch (\Throwable $e) { return $e instanceof $class && ($text === null || str_contains($e->getMessage(), $text)); }
};

// Codes, discounts and dates
$check(Promotions::code(' merdeka25 ') === 'MERDEKA25' && Promotions::code('') === null && Promotions::code(null) === null, 'Codes are trimmed and capitalised');
$check($throws(fn() => Promotions::code('ab')) && $throws(fn() => Promotions::code('BAD CODE')) && $throws(fn() => Promotions::code(['x'])), 'Invalid codes rejected');
$check(Promotions::discount(['discount_type' => 'percent', 'discount_value' => 20], 2900) === 580, 'Percent discount rounds down');
$check(Promotions::discount(['discount_type' => 'fixed', 'discount_value' => 5000], 2900) === 2870, 'A discount never goes below the minimum charge');
$check(Promotions::discount(['discount_type' => 'none', 'discount_value' => 0], 2900) === 0, 'No discount');
$check(Promotions::utc('2026-12-01T10:00:00.000Z') === '2026-12-01 10:00:00' && Promotions::utc('2026-12-01T10:00:00Z') === '2026-12-01 10:00:00' && Promotions::utc(null) === null, 'ISO times accepted with or without milliseconds');
$check($throws(fn() => Promotions::utc('2026-02-30T10:00:00Z')) && $throws(fn() => Promotions::utc('tomorrow')), 'Invalid times rejected');
$live = ['status' => 'active', 'starts_at' => null, 'ends_at' => null];
$check(Promotions::live($live) && Promotions::state($live) === 'live', 'Active without dates is live');
$check(Promotions::state([...$live, 'starts_at' => gmdate('Y-m-d H:i:s', time() + 3600)]) === 'scheduled' && Promotions::state([...$live, 'ends_at' => gmdate('Y-m-d H:i:s', time() - 1)]) === 'ended', 'Scheduled and ended states');
$check(Promotions::state([...$live, 'status' => 'paused']) === 'paused' && !Promotions::live([...$live, 'status' => 'paused']), 'Paused is not live');
$snapshot = Promotions::snapshot(['bonus_tokens' => 2, 'validity_days' => 30], ['bonusTokens' => 5, 'extraDays' => 7]);
$check($snapshot['bonus_tokens'] === 7 && $snapshot['validity_days'] === 37, 'Offer extras are added to the granted package');
$check(Promotions::snapshot(['bonus_tokens' => 0, 'validity_days' => null], ['bonusTokens' => 0, 'extraDays' => 7])['validity_days'] === null, 'Packages without expiry stay without expiry');

if (!in_array('--integration', $argv, true)) {
    echo "Promotions checks passed ($assertions assertions; unit only, no database).\n";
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
    $users = [];
    foreach (['siti', 'ravi', 'mei', 'adam', 'farah'] as $person) {
        $db->prepare("INSERT INTO users (first_name,last_name,email,password_hash,account_status,email_verified_at) VALUES (?,?,?,'x','active',UTC_TIMESTAMP())")->execute([ucfirst($person), 'Test', "$person@check.test"]);
        $users[$person] = (int) $db->lastInsertId();
    }
    $store = new TokenStore($db);
    $packageBody = ['name' => 'Interview sprint', 'description' => '', 'tokens' => 10, 'bonusTokens' => 0, 'priceMinor' => 2900, 'currency' => 'MYR', 'badge' => '', 'highlighted' => false,
        'active' => true, 'sortOrder' => 1, 'features' => ['ai_review' => 2], 'templateTiers' => ['basic'], 'validityDays' => 30];
    $sprint = $store->savePackage(null, $packageBody, $admin);
    $starter = $store->savePackage(null, [...$packageBody, 'name' => 'Starter', 'priceMinor' => 1900, 'sortOrder' => 2], $admin);
    $package = static function (int $id) use ($db): array { $q = $db->prepare('SELECT * FROM token_packages WHERE id=?'); $q->execute([$id]); return $q->fetch(); };
    $promotions = new Promotions($db);
    $promotion = ['name' => 'Merdeka sale', 'code' => 'save20', 'status' => 'active', 'discountType' => 'percent', 'discountValue' => 20, 'packageIds' => [$sprint], 'totalLimit' => 2, 'perUserLimit' => 1];

    // Validation
    $check($throws(fn() => $promotions->save(null, [...$promotion, 'discountType' => 'none', 'discountValue' => 0], $admin), \DomainException::class, 'at least one benefit'), 'A promotion needs a benefit');
    $check($throws(fn() => $promotions->save(null, [...$promotion, 'discountValue' => 95], $admin)), 'Percent discounts stop at 90%');
    $check($throws(fn() => $promotions->save(null, [...$promotion, 'packageIds' => [999999]], $admin)) && $throws(fn() => $promotions->save(null, [...$promotion, 'segmentId' => 999999], $admin)), 'Unknown packages and segments rejected');
    $check($throws(fn() => $promotions->save(null, [...$promotion, 'startsAt' => '2026-12-10T00:00:00Z', 'endsAt' => '2026-12-01T00:00:00Z'], $admin)), 'End must follow start');
    $code = $promotions->save(null, $promotion, $admin);
    $check($throws(fn() => $promotions->save(null, [...$promotion, 'code' => 'SAVE20'], $admin), \DomainException::class, 'already uses this code'), 'Codes are unique regardless of case');
    $check((bool) $db->query("SELECT EXISTS(SELECT 1 FROM audit_logs WHERE event_type='admin.promotion_created')")->fetchColumn(), 'Creation recorded');

    // Quotes with a code
    $quote = $promotions->quote($users['siti'], $package($sprint), 'SAVE20');
    $check($quote['priceMinor'] === 2320 && $quote['discountMinor'] === 580 && $quote['listPriceMinor'] === 2900, 'Code takes 20% off');
    $check($throws(fn() => $promotions->quote($users['siti'], $package($starter), 'SAVE20'), \DomainException::class, 'this package'), 'Code limited to chosen packages');
    $check($throws(fn() => $promotions->quote($users['siti'], $package($sprint), 'NOPE99'), \DomainException::class, 'isn’t valid'), 'Unknown code rejected');
    $draft = $promotions->save(null, [...$promotion, 'name' => 'Draft code', 'code' => 'DRAFT1', 'status' => 'draft'], $admin);
    $check($throws(fn() => $promotions->quote($users['siti'], $package($sprint), 'DRAFT1'), \DomainException::class, 'isn’t valid'), 'Draft codes are invisible');

    // Automatic offers: the best one wins
    $offerA = $promotions->save(null, ['name' => 'Year-end offer', 'status' => 'active', 'discountType' => 'fixed', 'discountValue' => 500, 'bonusTokens' => 5, 'extraDays' => 7, 'perUserLimit' => 5], $admin);
    $promotions->save(null, ['name' => 'Small offer', 'status' => 'active', 'discountType' => 'percent', 'discountValue' => 10, 'perUserLimit' => 5], $admin);
    $auto = $promotions->quote($users['ravi'], $package($sprint), null);
    $check($auto['promotion'] !== null && (int) $auto['promotion']['id'] === $offerA && $auto['priceMinor'] === 2400 && $auto['bonusTokens'] === 5, 'Lowest price offer chosen');
    $cards = $store->packages(false, 1, false, $users['ravi']);
    $check(isset($cards['items'][0]['offer']) && $cards['items'][0]['offer']['priceMinor'] === 2400 && !isset($cards['items'][0]['offer']['perUserLimit']), 'Package cards show the offer without internal limits');
    $check(!isset($store->packages(true, 1)['items'][0]['offer']), 'Admin lists stay undecorated');

    // Checkout: real reservation and payment confirmation with a fake gateway
    $orders = new PaymentOrders($db);
    $gateway = static fn(array $order): array => ['id' => sprintf('%08x-0000-4000-8000-%012x', random_int(0, 0xffffffff), random_int(0, 0xffffffffffff)),
        'url' => 'https://checkout.sandbox.hit-pay.com/pay/' . $order['reference'], 'reference_number' => $order['reference'],
        'amount' => number_format((int) $order['amount_minor'] / 100, 2, '.', ''), 'currency' => 'MYR', 'status' => 'pending'];
    $uuid = static fn(): string => sprintf('%08x-%04x-4%03x-8%03x-%012x', random_int(0, 0xffffffff), random_int(0, 0xffff), random_int(0, 0xfff), random_int(0, 0xfff), random_int(0, 0xffffffffffff));
    $version = (int) $package($sprint)['version'];
    $check($throws(fn() => $orders->start($users['siti'], ['packageId' => $sprint, 'version' => $version, 'amountMinor' => 2900, 'promotionCode' => 'SAVE20', 'requestKey' => $uuid()], 'sandbox', $gateway), ConcurrentUpdate::class), 'Checkout refuses a price that ignores the code');
    $sitiOrder = $orders->start($users['siti'], ['packageId' => $sprint, 'version' => $version, 'amountMinor' => 2320, 'promotionCode' => 'save20', 'requestKey' => $uuid()], 'sandbox', $gateway);
    $row = $db->query("SELECT * FROM payment_orders WHERE reference=" . $db->quote($sitiOrder['reference']))->fetch();
    $check((int) $row['amount_minor'] === 2320 && (int) $row['promotion_id'] === $code && (int) $row['discount_minor'] === 580 && (int) $row['list_price_minor'] === 2900 && $row['state'] === 'pending', 'Order stores the discounted amount and the promotion');
    $check((int) $db->query("SELECT COUNT(*) FROM promotion_redemptions WHERE order_id=" . (int) $row['id'])->fetchColumn() === 1 && $promotions->usage($code) === 1, 'Open checkout counts toward limits');
    $check($throws(fn() => $promotions->quote($users['siti'], $package($sprint), 'SAVE20'), \DomainException::class, 'already used'), 'Per-account limit holds while checkout is open');
    $check($throws(fn() => $orders->start($users['ravi'], ['packageId' => $sprint, 'version' => $version, 'amountMinor' => 2900, 'requestKey' => $uuid()], 'sandbox', $gateway), ConcurrentUpdate::class), 'Automatic offer applies even without a code');
    $raviOrder = $orders->start($users['ravi'], ['packageId' => $sprint, 'version' => $version, 'amountMinor' => 2400, 'requestKey' => $uuid()], 'sandbox', $gateway);
    $pay = static function (array $order) use ($db, $orders): void {
        $row = $db->query("SELECT * FROM payment_orders WHERE reference=" . $db->quote($order['reference']))->fetch();
        $amount = number_format((int) $row['amount_minor'] / 100, 2, '.', '');
        $orders->applyEvent('sandbox', 'payment_request.completed', ['id' => $row['gateway_request_id'], 'reference_number' => $row['reference'], 'amount' => $amount, 'currency' => 'MYR', 'status' => 'completed',
            'payments' => [['id' => sprintf('%08x-1111-4111-8111-%012x', random_int(0, 0xffffffff), random_int(0, 0xffffffffffff)), 'status' => 'succeeded', 'amount' => $amount, 'currency' => 'MYR', 'refunded_amount' => '0']]]);
    };
    $pay($sitiOrder);
    $pay($raviOrder);
    $grant = $db->query("SELECT g.credited_tokens, TIMESTAMPDIFF(DAY, UTC_TIMESTAMP(), g.expires_at) AS days FROM payment_orders o JOIN package_grants g ON g.id=o.grant_id WHERE o.reference=" . $db->quote($raviOrder['reference']))->fetch();
    $check((int) $grant['credited_tokens'] === 15 && (int) $grant['days'] >= 36 && (int) $grant['days'] <= 37, 'Paid offer grants bonus Coin and extra days');
    $result = array_values(array_filter($promotions->listing()['items'], static fn(array $p): bool => $p['id'] === $code))[0];
    $check($result['paidCount'] === 1 && $result['revenueMinor'] === 2320 && $result['discountGivenMinor'] === 580 && $result['openCount'] === 0, 'Results show paid uses, revenue and discount given');

    // Limits, expiry of abandoned checkouts, first purchase and segments
    $meiOrder = $orders->start($users['mei'], ['packageId' => $sprint, 'version' => $version, 'amountMinor' => 2320, 'promotionCode' => 'SAVE20', 'requestKey' => $uuid()], 'sandbox', $gateway);
    $check($throws(fn() => $promotions->quote($users['adam'], $package($sprint), 'SAVE20'), \DomainException::class, 'fully used'), 'Total limit holds');
    $db->exec("UPDATE payment_orders SET link_expires_at = UTC_TIMESTAMP() - INTERVAL 1 MINUTE WHERE reference=" . $db->quote($meiOrder['reference']));
    $check($promotions->quote($users['adam'], $package($sprint), 'SAVE20')['priceMinor'] === 2320, 'An expired checkout frees its place');
    $first = $promotions->save(null, ['name' => 'Welcome', 'code' => 'WELCOME', 'status' => 'active', 'discountType' => 'fixed', 'discountValue' => 300, 'firstPurchaseOnly' => true], $admin);
    $check($throws(fn() => $promotions->quote($users['siti'], $package($sprint), 'WELCOME'), \DomainException::class, 'first purchase') && $promotions->quote($users['farah'], $package($sprint), 'WELCOME')['discountMinor'] === 300, 'First purchase only');
    $directory = new UserDirectory($db);
    $directory->setTags($users['farah'], ['vip'], $admin);
    $segment = $directory->saveSegment(null, ['name' => 'VIP members', 'filters' => ['tag' => 'vip']], $admin);
    $promotions->save(null, ['name' => 'VIP code', 'code' => 'VIPONLY', 'status' => 'active', 'discountType' => 'percent', 'discountValue' => 30, 'segmentId' => $segment], $admin);
    $check($promotions->quote($users['farah'], $package($sprint), 'VIPONLY')['discountMinor'] === 870 && $throws(fn() => $promotions->quote($users['adam'], $package($sprint), 'VIPONLY'), \DomainException::class, 'your account'), 'Segment members only');
    $check($directory->inSegment($segment, $users['farah']) && !$directory->inSegment($segment, $users['adam']) && !$directory->inSegment(999999, $users['farah']), 'Segment membership');
    $check($throws(fn() => $directory->deleteSegment($segment, $admin), \DomainException::class, 'used by'), 'A segment in use cannot be deleted');

    // Editing rules
    $orders->start($users['adam'], ['packageId' => $sprint, 'version' => $version, 'amountMinor' => 2320, 'promotionCode' => 'SAVE20', 'requestKey' => $uuid()], 'sandbox', $gateway);
    $check($promotions->usage($code) === 2, 'Paid and open uses counted');
    $current = $promotions->find($code);
    $check($throws(fn() => $promotions->save($code, [...$promotion, 'code' => 'SAVE21', 'version' => (int) $current['version']], $admin), \DomainException::class, 'already been used'), 'Used codes cannot change');
    $check($throws(fn() => $promotions->save($code, [...$promotion, 'totalLimit' => 1, 'version' => (int) $current['version']], $admin), \DomainException::class, 'cannot be lower'), 'Limit cannot drop below uses');
    $check($throws(fn() => $promotions->save($code, [...$promotion, 'version' => 999], $admin), ConcurrentUpdate::class), 'Version conflicts detected');
    $promotions->save($code, [...$promotion, 'status' => 'paused', 'version' => (int) $current['version']], $admin);
    $check($throws(fn() => $promotions->quote($users['adam'], $package($sprint), 'SAVE20'), \DomainException::class, 'no longer available'), 'Paused codes stop working');
    $history = json_decode((string) $db->query("SELECT metadata FROM audit_logs WHERE event_type='admin.promotion_updated' ORDER BY id DESC LIMIT 1")->fetchColumn(), true);
    $check(($history['before']['status'] ?? '') === 'active' && ($history['after']['status'] ?? '') === 'paused', 'Changes recorded before and after');

    // Scheduled price changes
    $schedules = new PriceSchedules($db);
    $check($throws(fn() => $schedules->create(['targetType' => 'package', 'targetKey' => (string) $starter, 'priceMinor' => 1500, 'runAt' => gmdate('Y-m-d\TH:i:s\Z', time() - 60)], $admin)), 'Past times rejected');
    $check($throws(fn() => $schedules->create(['targetType' => 'package', 'targetKey' => (string) $starter, 'priceMinor' => 1500, 'comparePriceMinor' => 1000, 'runAt' => gmdate('Y-m-d\TH:i:s\Z', time() + 3600)], $admin)), 'Original price must be higher');
    $check($throws(fn() => $schedules->create(['targetType' => 'template', 'targetKey' => 'nope', 'mode' => 'free', 'runAt' => gmdate('Y-m-d\TH:i:s\Z', time() + 3600)], $admin)), 'Unknown template rejected');
    $runAt = gmdate('Y-m-d\TH:i:s\Z', time() + 3600);
    $priceChange = $schedules->create(['targetType' => 'package', 'targetKey' => (string) $starter, 'priceMinor' => 1500, 'comparePriceMinor' => 1900, 'runAt' => $runAt, 'note' => 'Sale'], $admin);
    $featureChange = $schedules->create(['targetType' => 'feature', 'targetKey' => 'ai_review', 'mode' => 'unlock', 'cost' => 3, 'runAt' => $runAt], $admin);
    $cancelled = $schedules->create(['targetType' => 'package', 'targetKey' => (string) $sprint, 'priceMinor' => 100, 'runAt' => $runAt], $admin);
    $orphan = $schedules->create(['targetType' => 'package', 'targetKey' => (string) $sprint, 'priceMinor' => 200, 'runAt' => $runAt], $admin);
    $schedules->cancel($cancelled, $admin);
    $check($throws(fn() => $schedules->cancel($cancelled, $admin), ConcurrentUpdate::class), 'Cancelled changes cannot be cancelled again');
    $check($schedules->applyDue() === 0 && (int) $package($starter)['price_minor'] === 1900, 'Nothing runs early');
    $db->exec("UPDATE price_schedules SET created_by=NULL WHERE id=$orphan");
    $db->exec("UPDATE price_schedules SET run_at = UTC_TIMESTAMP() - INTERVAL 1 MINUTE");
    $before = (int) $package($starter)['version'];
    $check($schedules->applyDue() === 2, 'Due changes applied');
    $after = $package($starter);
    $check((int) $after['price_minor'] === 1500 && (int) $after['compare_price_minor'] === 1900 && (int) $after['version'] === $before + 1, 'Package price changed with a new version');
    $check((new FeaturePricing($db))->all()['ai_review']['mode'] === 'unlock' && (new FeaturePricing($db))->all()['ai_review']['cost'] === 3, 'Feature price rule changed');
    $states = $db->query('SELECT id, state FROM price_schedules')->fetchAll(PDO::FETCH_KEY_PAIR);
    $check($states[$priceChange] === 'applied' && $states[$featureChange] === 'applied' && $states[$cancelled] === 'cancelled' && $states[$orphan] === 'failed', 'Each change ends applied, cancelled or failed');
    $check((int) $package($sprint)['price_minor'] === 2900, 'Cancelled and failed changes leave the price alone');
    $check((bool) $db->query("SELECT EXISTS(SELECT 1 FROM audit_logs WHERE event_type='admin.price_schedule_applied')")->fetchColumn() && (bool) $db->query("SELECT EXISTS(SELECT 1 FROM audit_logs WHERE event_type='admin.price_schedule_failed')")->fetchColumn(), 'Scheduled changes recorded');
    $listing = $schedules->listing();
    $check($listing['upcoming'] === [] && count($listing['history']) === 4 && $listing['history'][0]['targetName'] !== '', 'Schedule history listed');

    // Campaigns for a segment, linked to a live code
    $campaigns = new CampaignService($db);
    $vipCode = (int) $db->query("SELECT id FROM promotions WHERE code='VIPONLY'")->fetchColumn();
    $campaignBody = ['title' => 'VIP week', 'body' => 'A thank-you for our members.', 'status' => 'draft', 'audience' => 'all', 'rewardEnabled' => true, 'rewardAmount' => 5, 'rewardLimit' => 1, 'totalClaimLimit' => 0,
        'segmentId' => $segment, 'promotionId' => $vipCode];
    $campaign = $campaigns->save(null, $campaignBody, $admin);
    $campaigns->save($campaign, [...$campaignBody, 'status' => 'active', 'version' => 1], $admin);
    $farahView = $campaigns->forUser($users['farah'])['items'];
    $check(count($farahView) === 1 && ($farahView[0]['promotion']['code'] ?? null) === 'VIPONLY', 'Segment members see the campaign and its code');
    $check($campaigns->forUser($users['adam'])['items'] === [] && $throws(fn() => $campaigns->detail($campaign, $users['adam']), \OutOfBoundsException::class), 'Others do not see it');
    $check($throws(fn() => $campaigns->claim($campaign, $users['adam'], $uuid())) && $campaigns->claim($campaign, $users['farah'], $uuid())['rewardGranted'] === 5, 'Only members can claim');
    $adminList = $campaigns->listing()['items'][0];
    $check($adminList['segment_name'] === 'VIP members' && (int) $adminList['eligible_count'] === 1 && $adminList['promotion']['code'] === 'VIPONLY', 'Campaign list shows segment reach and the linked offer');
    $check($throws(fn() => $campaigns->save(null, [...$campaignBody, 'promotionId' => 999999], $admin)), 'Unknown promotion rejected');

    echo "Promotions checks passed ($assertions assertions; disposable database $name dropped).\n";
} finally {
    $server->exec("DROP DATABASE IF EXISTS `$name`");
}
