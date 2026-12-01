<?php
declare(strict_types=1);

/**
 * Admin v3 phase A5 checks: per-feature reset periods and validity, template prices and Coin purchases,
 * per-user feature blocks, manual feature access and the access explanation.
 * With --integration, a disposable database is created from schema.sql and dropped afterwards.
 */

require dirname(__DIR__) . '/vendor/autoload.php';

use ReGen\{BonusCreditService, EntitlementRules, FeatureBlocks, FeaturePricing, PackageAccess, TemplateAccess, TemplateAccessDenied, TemplateCatalog, TemplatePricing, TokenStore};
use ReGen\Admin\AccessTools;

$assertions = 0;
$check = static function (bool $passed, string $message) use (&$assertions): void {
    $assertions++;
    if (!$passed) { fwrite(STDERR, "FAIL: $message\n"); exit(1); }
};
$throws = static function (callable $action, string $class = \DomainException::class): bool { try { $action(); return false; } catch (\Throwable $e) { return $e instanceof $class; } };

// Rules validation
$features = ['ai_review' => 5, 'pdf_download' => null, 'templates' => 3];
$check(EntitlementRules::clean(['ai_review' => ['reset' => 'day', 'days' => 30], 'pdf_download' => ['days' => 7]], $features) === ['ai_review' => ['reset' => 'day', 'days' => 30], 'pdf_download' => ['reset' => null, 'days' => 7]], 'Valid rules kept');
$check(EntitlementRules::clean(['ai_review' => ['reset' => null, 'days' => null]], $features) === [] && EntitlementRules::clean(null, $features) === [], 'Empty rules dropped');
$check($throws(fn() => EntitlementRules::clean(['pdf_download' => ['reset' => 'day']], $features)), 'Reset needs a usage limit');
$check($throws(fn() => EntitlementRules::clean(['templates' => ['reset' => 'week']], $features)), 'Template unlocks never reset');
$check($throws(fn() => EntitlementRules::clean(['ai_assist' => ['days' => 3]], $features)), 'Rules only for included features');
$check($throws(fn() => EntitlementRules::clean(['ai_review' => ['reset' => 'hour']], $features)) && $throws(fn() => EntitlementRules::clean(['ai_review' => ['days' => 0]], $features)), 'Invalid period or days rejected');

// Malaysia-time periods: 2026-12-02 01:00 UTC is 09:00 Wednesday in Kuala Lumpur.
$now = strtotime('2026-12-02 01:00:00 UTC');
$check(EntitlementRules::periodStart('day', $now) === '2026-12-01 16:00:00', 'Day starts at midnight Malaysia time');
$check(EntitlementRules::periodStart('week', $now) === '2026-11-29 16:00:00', 'Week starts Monday midnight Malaysia time');
$check(EntitlementRules::periodStart('month', $now) === '2026-11-30 16:00:00', 'Month starts on the 1st Malaysia time');
$check(EntitlementRules::periodEnd('day', $now) === '2026-12-02 16:00:00' && EntitlementRules::periodEnd('month', $now) === '2026-12-31 16:00:00', 'Period ends');
$late = strtotime('2026-12-01 15:59:59 UTC'); // 23:59:59 on 1 December in Malaysia
$check(EntitlementRules::periodStart('day', $late) === '2026-11-30 16:00:00', 'Late evening still counts as the same Malaysian day');
$check(EntitlementRules::expiry(10, null) !== null && EntitlementRules::expiry(10, '2020-01-01 00:00:00') === '2020-01-01 00:00:00' && EntitlementRules::expiry(null, '2030-01-01 00:00:00') === null, 'Feature expiry never outlives the package');
$check(FeatureBlocks::blockable() !== [] && !in_array('mochi_chat', FeatureBlocks::blockable(), true), 'Mochi uses its own switch');
$check(str_contains(TokenStore::describeFeatures(['ai_review' => 5, 'pdf_download' => null], ['ai_review' => ['reset' => 'day', 'days' => 30]]), 'AI resume review: 5 per day, 30 days'), 'Readable package history');

if (!in_array('--integration', $argv, true)) {
    echo "Pricing engine checks passed ($assertions assertions; unit only, no database).\n";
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
    $db->exec("INSERT INTO users (first_name,last_name,email,password_hash,account_status,email_verified_at) VALUES ('Siti','Rahman','siti@check.test','x','active',UTC_TIMESTAMP())");
    $user = (int) $db->lastInsertId();
    $ref = static fn(): string => bin2hex(random_bytes(12));
    $store = new TokenStore($db);
    $base = ['name' => 'Interview sprint', 'description' => '', 'tokens' => 0, 'bonusTokens' => 0, 'priceMinor' => 2900, 'currency' => 'MYR', 'badge' => '', 'highlighted' => false, 'active' => true, 'sortOrder' => 1,
        'features' => ['ai_review' => 2, 'pdf_download' => 3, 'templates' => 1], 'templateTiers' => ['basic'], 'validityDays' => 30,
        'featureRules' => ['ai_review' => ['reset' => 'day'], 'pdf_download' => ['days' => 1]]];

    // Saving rules
    $package = $store->savePackage(null, $base, $admin);
    $row = $db->query("SELECT feature_rules, version FROM token_packages WHERE id = $package")->fetch();
    $check(json_decode($row['feature_rules'], true) == ['ai_review' => ['reset' => 'day', 'days' => null], 'pdf_download' => ['reset' => null, 'days' => 1]], 'Package rules stored');
    $check($throws(fn() => $store->savePackage($package, [...$base, 'version' => (int) $row['version'], 'features' => ['ai_review' => 2, 'pdf_download' => null, 'templates' => 1], 'featureRules' => ['pdf_download' => ['reset' => 'day']]], $admin)), 'Reset on an unlimited feature rejected');
    $legacy = $base; unset($legacy['featureRules']);
    $store->savePackage($package, [...$legacy, 'version' => (int) $row['version'], 'features' => ['ai_review' => 2, 'templates' => 1]], $admin);
    $check(json_decode($db->query("SELECT feature_rules FROM token_packages WHERE id = $package")->fetchColumn(), true) == ['ai_review' => ['reset' => 'day', 'days' => null]], 'Older editors keep rules for features still included');
    $history = json_decode($db->query("SELECT metadata FROM audit_logs WHERE event_type = 'admin.token_package_saved' ORDER BY id DESC LIMIT 1")->fetchColumn(), true);
    $check(isset($history['before']['features'], $history['after']['features']) && str_contains($history['before']['features'], 'PDF') && !str_contains($history['after']['features'], 'PDF'), 'Package change recorded before and after');
    $version = (int) $db->query("SELECT version FROM token_packages WHERE id = $package")->fetchColumn();
    $store->savePackage($package, [...$base, 'version' => $version], $admin);
    $version++;

    // Granting snapshots rules onto each benefit
    $access = new PackageAccess($db);
    $grant = $access->grant($package, ['userId' => $user, 'reason' => 'Check rules', 'reference' => $ref(), 'version' => $version], $admin);
    $ent = $db->query("SELECT feature_key, reset_period, expires_at, included_uses FROM package_entitlements WHERE grant_id = $grant")->fetchAll(PDO::FETCH_UNIQUE);
    $check($ent['ai_review']['reset_period'] === 'day' && $ent['ai_review']['expires_at'] === null && $ent['pdf_download']['expires_at'] !== null && $ent['templates']['reset_period'] === null, 'Grant snapshots reset and validity');
    $check(strtotime($ent['pdf_download']['expires_at'] . ' UTC') - time() <= 86400 && strtotime($ent['pdf_download']['expires_at'] . ' UTC') - time() > 86000, 'Feature validity of one day');

    // Daily reset
    $use = static function () use ($access, $user): bool { $r = $access->reserve($user, 'ai_review'); if ($r === null) return false; $access->settle($r, true); return true; };
    $check($use() && $use() && !$use(), 'Two uses then the daily limit is reached');
    $benefits = $access->benefits($user, ['ai_review']);
    $check($benefits['ai_review']['uses'] === 0 && $benefits['ai_review']['reset'] === 'day' && $benefits['ai_review']['resetsAt'] === EntitlementRules::periodEnd('day'), 'Benefits explain when the allowance returns');
    $db->exec("UPDATE package_use_reservations SET created_at = UTC_TIMESTAMP() - INTERVAL 2 DAY");
    $check($access->benefits($user, ['ai_review'])['ai_review']['uses'] === 2 && $use(), 'Allowance returns in the next day');
    $usage = $access->usage($user);
    $item = array_values(array_filter($usage[0]['items'], static fn($i) => $i['key'] === 'ai_review'))[0];
    $check($item['used'] === 1 && $item['reset'] === 'day' && $item['resetsAt'] !== null, 'Usage panel shows the current day only');

    // Feature validity
    $check($access->reserve($user, 'pdf_download') !== null, 'PDF downloads usable while valid');
    $db->exec("UPDATE package_entitlements SET expires_at = UTC_TIMESTAMP() - INTERVAL 1 MINUTE WHERE feature_key = 'pdf_download'");
    $check(!isset($access->benefits($user)['pdf_download']) && $access->reserve($user, 'pdf_download') === null, 'Expired feature no longer usable');
    $pdfGrant = array_values(array_filter($access->grants($user)[0]['features'], static fn($f) => $f['key'] === 'pdf_download'))[0];
    $check($pdfGrant['expired'] === true, 'Grant view marks the feature expired');
    $prices = (new FeaturePricing($db))->all($user);
    $check($prices['pdf_download']['accessAllowed'] === false && $prices['ai_review']['accessAllowed'] === true, 'Feature prices follow expiry');

    // Payment snapshot keeps rules
    $snapshot = array_intersect_key($db->query("SELECT * FROM token_packages WHERE id = $package")->fetch(), array_flip(['name', 'tokens', 'bonus_tokens', 'validity_days', 'features_json', 'feature_rules', 'template_tiers']));
    $db->beginTransaction();
    $paid = $access->grantPurchase($user, $package, $snapshot, 'RG-' . $ref());
    $db->commit();
    $check($db->query("SELECT reset_period FROM package_entitlements WHERE grant_id = $paid AND feature_key = 'ai_review'")->fetchColumn() === 'day', 'Paid grants keep the rules that were bought');
    $check(str_contains((string) file_get_contents(dirname(__DIR__) . '/php/src/PaymentOrders.php'), "'feature_rules'"), 'Checkout snapshots include rules');

    // Per-template prices
    $templates = array_column(TemplateCatalog::all(), null, 'id');
    $basic = array_values(array_filter($templates, static fn($t) => $t['tier'] === 'basic'))[0]['id'];
    $premium = array_values(array_filter($templates, static fn($t) => $t['tier'] === 'premium'))[0]['id'];
    $free = array_values(array_filter($templates, static fn($t) => $t['tier'] === 'premium'))[1]['id'];
    $pricing = new TemplatePricing($db);
    $pricing->save($premium, ['mode' => 'coin', 'cost' => 15, 'version' => 0], $admin);
    $pricing->save($free, ['mode' => 'free', 'version' => 0], $admin);
    $check($throws(fn() => $pricing->save($premium, ['mode' => 'coin', 'cost' => 20, 'version' => 0], $admin), \ReGen\ConcurrentUpdate::class) && $throws(fn() => $pricing->save($basic, ['mode' => 'coin', 'cost' => 0, 'version' => 0], $admin)) && $throws(fn() => $pricing->save('no-such', ['mode' => 'free', 'version' => 0], $admin)), 'Template price validation');
    $templateAccess = new TemplateAccess($db);
    $items = $templateAccess->catalogue($user)['items'];
    $check($items[$premium]['state'] === 'template_purchase' && $items[$premium]['cost'] === 15 && $items[$free]['state'] === 'free' && $items[$basic]['allowed'], 'Catalogue offers Coin purchase, free design and package unlock');
    $offer = $pricing->offer($premium, $user);
    $check($offer['key'] === 'template:' . $premium && $offer['mode'] === 'unlock' && $pricing->offers($user) === ['template:' . $premium => $offer], 'Candidate price list includes the design offer');
    $db->beginTransaction();
    $denied = null;
    try { $templateAccess->apply($user, $premium, null); } catch (TemplateAccessDenied $e) { $denied = $e; }
    $db->rollBack();
    $check($denied !== null && ($denied->price['key'] ?? '') === 'template:' . $premium, 'Applying an unbought design asks for the Coin purchase');
    $check($throws(fn() => (new FeaturePricing($db))->purchase($user, 'template:' . $premium, 1, $ref())) && (int) $db->query('SELECT COUNT(*) FROM user_template_library')->fetchColumn() === 0, 'Not enough Coin: nothing bought');
    (new BonusCreditService($db))->adjust($user, 20, 'Test Coin', 'admin', 'test:' . $ref(), $admin);
    $purchaseRef = $ref();
    $result = (new FeaturePricing($db))->purchase($user, 'template:' . $premium, 1, $purchaseRef);
    $again = (new FeaturePricing($db))->purchase($user, 'template:' . $premium, 1, $purchaseRef);
    $check($result['duplicate'] === false && $again['duplicate'] === true && (new BonusCreditService($db))->balance($user)['available'] === 5, 'Design bought once for 15 Coin; retry is safe');
    $check($templateAccess->catalogue($user)['items'][$premium]['label'] === 'Bought with Coin', 'Bought design is unlocked');
    $templateAccess->assertExport($user, $premium);
    $templateAccess->assertExport($user, $free);
    $check(true, 'Bought and free designs can be exported');
    $check($throws(fn() => $templateAccess->assertExport($user, array_values(array_filter($templates, static fn($t) => $t['tier'] === 'premium'))[2]['id']), TemplateAccessDenied::class), 'Other premium designs still need access');

    // Per-user blocks
    $blocks = new FeatureBlocks($db);
    $blocks->block($user, ['feature' => 'ai_review', 'reason' => 'Abuse review'], $admin);
    $pricingNow = new FeaturePricing($db);
    $check($pricingNow->all($user)['ai_review']['accessState'] === 'blocked' && $pricingNow->reserve($user, ['ai_review'])['allowed'] === false, 'Blocked feature refused even with package uses left');
    $check($throws(fn() => $pricingNow->reserveAiBenefit($user, 'ai_review')), 'AI path refuses a blocked feature');
    $blocks->block($user, ['feature' => 'templates', 'reason' => 'Template misuse', 'days' => 1], $admin);
    $check($templateAccess->catalogue($user)['items'][$free]['state'] === 'blocked' && $throws(fn() => $pricing->purchase($user, 'template:' . $premium, 2, $ref())), 'Template block covers free designs and purchases');
    $check($throws(fn() => $blocks->block($user, ['feature' => 'mochi_chat', 'reason' => 'Not here'], $admin)) && $throws(fn() => $blocks->block($user, ['feature' => 'pdf_download', 'reason' => 'x'], $admin)), 'Block validation');
    $blocks->unblock($user, 'ai_review', $admin);
    $blocks->unblock($user, 'templates', $admin);
    $check($pricingNow->all($user)['ai_review']['accessAllowed'] === true && $blocks->list($user) === [], 'Unblocking restores access');
    $db->exec("INSERT INTO user_feature_blocks (user_id, feature_key, reason, expires_at) VALUES ($user, 'resume_rename', 'Old block', UTC_TIMESTAMP() - INTERVAL 1 HOUR)");
    $check(!in_array('resume_rename', $blocks->keys($user), true), 'Expired blocks stop applying');

    // Manual access and the access explanation
    $tools = new AccessTools($db);
    $reference = $ref();
    $manual = $tools->give($user, ['feature' => 'ai_assist', 'uses' => 3, 'reset' => 'week', 'days' => 14, 'reason' => 'Support goodwill', 'reference' => $reference], $admin);
    $check($tools->give($user, ['feature' => 'ai_assist', 'uses' => 3, 'reason' => 'Support goodwill', 'reference' => $reference], $admin) === $manual, 'Manual access is idempotent per reference');
    $check($access->benefits($user, ['ai_assist'])['ai_assist']['uses'] === 3 && $access->benefits($user, ['ai_assist'])['ai_assist']['reset'] === 'week', 'Manual access works like a package benefit');
    $check($throws(fn() => $tools->give($user, ['feature' => 'pdf_download', 'reset' => 'day', 'reason' => 'Bad rule', 'reference' => $ref()], $admin)) && $throws(fn() => $tools->give($user, ['feature' => 'nope', 'reason' => 'Bad feature', 'reference' => $ref()], $admin)), 'Manual access validation');
    $explain = $tools->explain($user);
    $features = array_column($explain['features'], null, 'key');
    $check($features['ai_assist']['allowed'] && $features['pdf_download']['allowed'] === true && count($explain['grants']) === 3 && $explain['boughtDesigns'] === [$premium] && $tools->explain(999999) === null, 'Access explanation');
    $events = $db->query("SELECT event_type FROM audit_logs")->fetchAll(PDO::FETCH_COLUMN);
    foreach (['admin.template_price_updated', 'store.template_purchased', 'admin.feature_blocked', 'admin.feature_unblocked', 'admin.feature_access_given'] as $event) $check(in_array($event, $events, true), "Recorded: $event");
} finally {
    $server->exec("DROP DATABASE IF EXISTS `$name`");
}
echo "Pricing engine checks passed ($assertions assertions; disposable database $name dropped).\n";
