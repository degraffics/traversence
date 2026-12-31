<?php
// tools/cart-adapter-tests/test_cart_adapters.php <app folder>: #2372 R2, the cart's item adapters against R1's contract
// (CartHoldAdapter, move 22587), on a real MariaDB in mock mode (QB_ENV=mock, DOMAINS_MODE=mock: no QuickBooks, no Name.com).
// <app folder> holds lib/ (the live mirror's sync-app with the release's files over it). If its lib/ has no CartHold.php yet
// (R1 not live), the folder is copied and stub-CartHold.php, the contract as 22587 states it, stands in. It drops and makes
// cartadapt_test (DB_HOST 127.0.0.1, login tv/tv). Each hold is driven as R1 drives one: price, confirm (and status on a
// pending item), then the one capture and fulfil, or cancel; every money step stays R1's (nothing here calls a card).
declare(strict_types=1);
$app = rtrim((string) ($argv[1] ?? ''), '/');
require_once dirname(__DIR__) . '/args_guard.php'; tv_args_guard('php test_cart_adapters.php <app folder>', ['app' => [$app, 'lib']]);   // ticket 405: refuse an empty or unsafe path before any copy
if (!is_file($app . '/lib/Billing.php')) { fwrite(STDERR, "usage: php test_cart_adapters.php <app folder>\n"); exit(2); }
if (!is_file($app . '/lib/CartHold.php')) {
    $tmp = sys_get_temp_dir() . '/cartadapt-' . getmypid();
    exec('cp -r ' . escapeshellarg($app) . ' ' . escapeshellarg($tmp));
    copy(__DIR__ . '/stub-CartHold.php', $tmp . '/lib/CartHold.php');
    $app = $tmp; register_shutdown_function(fn () => exec('rm -rf ' . escapeshellarg($tmp)));
    echo "  (R1's CartHold.php isn't in this app yet: the contract's stub stands in)\n";
}
$host = getenv('DB_HOST') ?: '127.0.0.1';
foreach (['DB_HOST' => $host, 'DB_DATABASE' => 'cartadapt_test', 'DB_USERNAME' => 'tv', 'DB_PASSWORD' => 'tv', 'APP_SECRET' => 'cart-adapt-test', 'QB_ENV' => 'mock',
    'DOMAINS_MODE' => 'mock', 'DOMAIN_SALES_MODE' => 'mock', 'SES_MODE' => 'off', 'MAIL_MODE' => 'log', 'BILLING_NOW' => '2026-12-24'] as $k => $v) putenv("$k=$v");
$c = new PDO("mysql:host=$host", 'tv', 'tv', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$c->exec('DROP DATABASE IF EXISTS cartadapt_test'); $c->exec('CREATE DATABASE cartadapt_test CHARACTER SET utf8mb4'); $c->exec('USE cartadapt_test');
foreach ([
 "CREATE TABLE users (id INT AUTO_INCREMENT PRIMARY KEY, email VARCHAR(190), display_name VARCHAR(100), is_test TINYINT NOT NULL DEFAULT 0, role VARCHAR(20) DEFAULT 'member')",
 "CREATE TABLE entities (id INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(100), status VARCHAR(20) DEFAULT 'active', plan_tier VARCHAR(20) DEFAULT 'free', owner_user_id INT NULL)",
 "CREATE TABLE listing_access (entity_id INT, user_id INT, access_level VARCHAR(20))",
 "CREATE TABLE subscriptions (id INT AUTO_INCREMENT PRIMARY KEY, owner_type ENUM('user','listing') NOT NULL, owner_id INT NOT NULL, plan VARCHAR(30), cycle VARCHAR(10) DEFAULT 'month', status VARCHAR(20) DEFAULT 'active', price_cents INT DEFAULT 0,
   period_start DATE NULL, period_end DATE NULL, trial_ends DATE NULL, payer_id INT NULL, bill_name VARCHAR(100) DEFAULT '', bill_email VARCHAR(190) DEFAULT '', wallet VARCHAR(40) DEFAULT '', card_id VARCHAR(80) DEFAULT '', card_label VARCHAR(60) DEFAULT '',
   cancel_at_end TINYINT DEFAULT 0, next_plan VARCHAR(30) NULL, fails TINYINT DEFAULT 0, next_try DATE NULL, notices VARCHAR(200) DEFAULT '', created_by INT NULL, ended_at DATETIME NULL, end_reason VARCHAR(40) DEFAULT '',
   promo_id INT NULL, promo_percent INT DEFAULT 0, promo_left INT DEFAULT 0, self_trial TINYINT DEFAULT 0, month_only TINYINT DEFAULT 0)",
 "CREATE TABLE subscription_addons (id INT AUTO_INCREMENT PRIMARY KEY, sub_id INT, addon VARCHAR(30), qty INT, month_cents INT, remove_at_end TINYINT DEFAULT 0)",
 "CREATE TABLE subscription_charges (id INT AUTO_INCREMENT PRIMARY KEY, sub_id INT, kind VARCHAR(20), amount_cents INT, items TEXT, status VARCHAR(20), error VARCHAR(300) DEFAULT '', charge_id VARCHAR(80) DEFAULT '', receipt_id VARCHAR(80) DEFAULT '', req_key VARCHAR(120) UNIQUE, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP)",
 "CREATE TABLE cart_plans (id INT AUTO_INCREMENT PRIMARY KEY, user_id INT, owner_type ENUM('user','listing','media','oneoff') NOT NULL, owner_id INT, item VARCHAR(40), qty INT DEFAULT 1, cycle VARCHAR(10), created_at DATETIME, UNIQUE KEY u (user_id, owner_type, owner_id, item))",
 "CREATE TABLE wallet_cards (id INT AUTO_INCREMENT PRIMARY KEY, owner_type VARCHAR(10), owner_id INT, processor VARCHAR(20), env VARCHAR(12) DEFAULT '', wallet VARCHAR(40), card_ref VARCHAR(80), label VARCHAR(60), exp VARCHAR(10) DEFAULT '', is_default TINYINT DEFAULT 0, added_by INT NULL, created_at DATETIME, removed_at DATETIME NULL, last_used_at DATETIME NULL, failed_at DATETIME NULL)",
 "CREATE TABLE wallet_assignments (id INT AUTO_INCREMENT PRIMARY KEY, card_id INT, item_type VARCHAR(20), item_id INT, created_at DATETIME, ended_at DATETIME NULL)",
 "CREATE TABLE domain_cart (id INT AUTO_INCREMENT PRIMARY KEY, user_id INT, owner_type VARCHAR(10), owner_id INT, kind VARCHAR(10), years INT DEFAULT 1, domain VARCHAR(190), domain_id INT NULL, price_cents INT, cost_cents INT, renew_cents INT, renew_cost_cents INT, who TEXT, pay_with VARCHAR(30) DEFAULT '', created_at DATETIME)",
 "CREATE TABLE account_domains (id INT AUTO_INCREMENT PRIMARY KEY, owner_type VARCHAR(10), owner_id INT, domain VARCHAR(190) UNIQUE, source VARCHAR(10), status VARCHAR(12), env VARCHAR(12) DEFAULT '', points VARCHAR(10) DEFAULT '', auto_renew TINYINT DEFAULT 0, renew_cents INT DEFAULT 0, renew_cost_cents INT DEFAULT 0,
   registered_at DATETIME NULL, expires_at DATETIME NULL, provider_order VARCHAR(60) NULL, created_by INT NULL, forward_to VARCHAR(255) DEFAULT '', nameservers TEXT, dkim TEXT NULL, email_ok TINYINT DEFAULT 0, renew_fails INT DEFAULT 0, renew_next DATE NULL, renew_order INT NULL,
   attention VARCHAR(300) DEFAULT '', verify_state VARCHAR(12) NULL, verify_id VARCHAR(60) NULL, verify_by DATETIME NULL, verify_email VARCHAR(190) NULL, verify_told INT DEFAULT 0, verify_seen_at DATETIME NULL, created_at DATETIME, updated_at DATETIME)",
 "CREATE TABLE domain_events (id INT AUTO_INCREMENT PRIMARY KEY, domain_id INT, kind VARCHAR(20), note VARCHAR(600), order_id INT NULL, actor INT NULL, created_at DATETIME)",
 "CREATE TABLE orders (id INT AUTO_INCREMENT PRIMARY KEY, status VARCHAR(20), user_id INT NULL, access_token VARCHAR(60), items INT DEFAULT 0, subtotal_cents INT DEFAULT 0, total_cents INT DEFAULT 0, bill_name VARCHAR(190), bill_email VARCHAR(190), note VARCHAR(300) DEFAULT '', stage VARCHAR(20) DEFAULT '')",
 "CREATE TABLE order_events (id INT AUTO_INCREMENT PRIMARY KEY, order_id INT, line_id INT NULL, event VARCHAR(40), note VARCHAR(600), actor_user_id INT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP)",
 "CREATE TABLE test_records (id INT AUTO_INCREMENT PRIMARY KEY, kind VARCHAR(20), ref INT)",
 "CREATE TABLE market_settings (k VARCHAR(60) PRIMARY KEY, v TEXT, updated_at DATETIME)",
] as $q) $c->exec($q);
$c->exec("INSERT INTO users (email, display_name) VALUES ('check+sam@traversence.com','Sam Rivera'), ('check+cy@traversence.com','Cy Owner')");
$c->exec("INSERT INTO entities (name, owner_user_id) VALUES ('Brew House', 1), ('Free Cafe', 1), ('Trial Barn', 1)");
$c->exec("INSERT INTO listing_access VALUES (1, 1, 'owner'), (2, 1, 'owner'), (3, 1, 'owner')");
// Brew House on Core, its period Dec 9 to Jan 9 (the hand-off's example: Dec 24 to Jan 9 on $5.95 is $3.07); Trial Barn on a trial
$c->exec("INSERT INTO subscriptions (owner_type, owner_id, plan, status, price_cents, period_start, period_end, payer_id, bill_email, wallet, card_id, card_label) VALUES ('listing', 1, 'core', 'active', 7995, '2026-12-09', '2027-01-09', 1, 'check+sam@traversence.com', 'TRV-L1', 'MCARD-bh1881', 'Mastercard ··1881')");
$c->exec("INSERT INTO subscriptions (owner_type, owner_id, plan, status, price_cents, period_start, period_end, trial_ends, payer_id) VALUES ('listing', 3, 'basic', 'trial', 0, '2026-12-20', '2027-01-20', '2027-01-20', 1)");
$c->exec("INSERT INTO wallet_cards (owner_type, owner_id, processor, wallet, card_ref, label, is_default, created_at) VALUES ('user', 1, 'quickbooks', 'TRV-U1', 'MCARD-sam4242', 'Visa ··4242', 1, NOW()), ('listing', 1, 'quickbooks', 'TRV-L1', 'MCARD-bh1881', 'Mastercard ··1881', 1, NOW())");

$fails = 0; $n = 0;
function ok(bool $cond, string $what, $got = null): void { global $fails, $n; $n++; echo ($cond ? '  ok  ' : 'FAIL  ') . $what . (!$cond && $got !== null ? ' - ' . mb_substr(is_string($got) ? $got : json_encode($got), 0, 300) : '') . "\n"; if (!$cond) $fails++; }
function throws(callable $f, string $what, string $has = ''): void { try { $f(); ok(false, $what . ' (no error)'); } catch (Throwable $x) { ok($has === '' || stripos($x->getMessage(), $has) !== false, $what . ': ' . $x->getMessage()); } }

require_once $app . '/lib/Database.php';
require_once $app . '/lib/CartHold.php';
require_once $app . '/lib/CartPaidItems.php';
require_once $app . '/lib/CartHeldDomain.php';
require_once $app . '/lib/CartHeldRenewal.php';
require_once $app . '/lib/CartPackShare.php';
$pdo = Database::connection();
$line = function (int $uid, string $type, int $id, string $item, int $qty = 1, string $cycle = 'month') use ($pdo): array {
    $pdo->prepare('INSERT INTO cart_plans (user_id, owner_type, owner_id, item, qty, cycle, created_at) VALUES (?, ?, ?, ?, ?, ?, NOW())')->execute([$uid, $type, $id, $item, $qty, $cycle]);
    $st = $pdo->prepare('SELECT * FROM cart_plans WHERE id = ?'); $st->execute([(int) $pdo->lastInsertId()]); return $st->fetch(PDO::FETCH_ASSOC);
};
$holdNo = 0;
$hold = function (int $uid, string $type, int $id) use (&$holdNo): array { $holdNo++; return ['id' => $holdNo, 'user_id' => $uid, 'holder_type' => $type, 'holder_id' => $id, 'order_id' => 0, 'card_id' => $type === 'listing' ? 2 : 1, 'charge_id' => '', 'state' => 'held']; };
$captured = fn (array $h): array => array_merge($h, ['state' => 'captured', 'charge_id' => 'HOLDCH-' . $h['id']]);
$item = fn (array $l, int $cents): array => ['id' => (int) $l['id'], 'kind' => (string) $l['item'], 'ref' => (int) $l['id'], 'cents' => $cents, 'state' => 'waiting'];
$q = fn (string $sql) => $pdo->query($sql)->fetchColumn();
$ditem = fn (array $l, int $cents): array => ['id' => (int) $l['id'], 'kind' => 'domain', 'ref' => (string) $l['owner_id'], 'cents' => $cents, 'state' => 'waiting'];   // a domain's ref is its domain_cart id

// ---- the contract: every kind has its adapter, held as the hand-off says --------------------------------------------------------
foreach (['domain' => true, 'plan_renewal' => true, 'plan' => false, 'pack' => false, 'oneoff' => false] as $k => $held) {
    $a = CartHold::adapter($k);
    ok($a instanceof CartHoldAdapter && $a->held() === $held, "contract: R1's kind $k has its adapter, " . ($held ? 'held' : 'not held'));
}
throws(fn () => CartHold::adapter('plan')->price($pdo, ['kind' => 'plan', 'ref' => '999999', 'title' => 'x', 'cents' => 1], ['type' => 'user', 'id' => 1]), 'contract: a place line whose cart line is gone is refused', 'gone');

// ---- packs: prorated, or Waits for a plan -----------------------------------------------------------------------------------------
$pk = CartHold::adapter('pack');
$l1 = $line(1, 'listing', 1, 'storage_50');
$p = $pk->quote($pdo, ['kind' => 'pack', 'ref' => (string) $l1['id'], 'title' => '+50 GB storage', 'cents' => 307], ['type' => 'listing', 'id' => 1]);
ok($p['cents'] === 307 && $p['waits'] === '' && $p['renews'] === '2027-01-09', 'pack: prorated to Brew House\'s period, Dec 24 to Jan 9 on $5.95 is $3.07, renewing Jan 9', $p);
ok(strpos($p['note'], '$3.07 to Jan 9') !== false && strpos($p['note'], '$5.95/month') !== false, 'pack: Review shows the prorated amount and the renewal', $p['note']);
$p = $pk->quote($pdo, $l1, ['type' => 'listing', 'id' => 2]);
ok($p['cents'] === 0 && $p['waits'] === 'Waits for a plan' && $p['month'] === 595, 'pack: on Free it waits for a plan, not charged, not in the total', $p);
$p = $pk->quote($pdo, $l1, ['type' => 'listing', 'id' => 3]);
ok($p['cents'] === 0 && $p['waits'] === 'Waits for a plan' && strpos($p['note'], 'trial') !== false, 'pack: on a trial it waits too, and says why', $p);
$p = CartPackShare::price($pdo, 1, 'user', 1, 'storage_50');
ok($p['waits'] === 'Waits for a plan', 'pack: a person on Personal (free) waits for a plan');
$lp = $line(1, 'user', 1, 'personal_plus');
$p = CartPackShare::price($pdo, 1, 'user', 1, 'storage_50');
ok($p['cents'] === 595 && $p['waits'] === '' && $p['renews'] === '2027-01-24' && strpos($p['note'], 'Starts with the plan') !== false, 'pack: with Personal Plus in the same cart, it starts with the plan, a full month, renewing Jan 24', $p);
$p = CartPackShare::price($pdo, 1, 'listing', 2, 'maps_location');
ok($p['waits'] === 'Waits for a plan', 'pack: the Maps add-on on Free waits for a plan');
$lm = $line(1, 'listing', 2, 'basic');
$p = CartPackShare::price($pdo, 1, 'listing', 2, 'maps_location');
ok($p['cents'] === 5000 + 12500 && strpos($p['note'], 'Starts with the plan') !== false, 'pack: the Maps add-on with Basic Partner in the cart: a month and its setup once', $p);
$pdo->exec("DELETE FROM cart_plans WHERE id = " . (int) $lm['id']);
$c->exec("UPDATE subscriptions SET plan = 'personal_plus' WHERE id = 1"); // a moment: a listing plan the Maps add-on refuses would show why
$c->exec("UPDATE subscriptions SET plan = 'core' WHERE id = 1");
$p = CartPackShare::price($pdo, 1, 'listing', 1, 'maps_location', 2);
ok($p['cents'] === (int) round(10000 * 16 / 31) + 25000 && strpos($p['note'], 'setup once') !== false, 'pack: the Maps add-on on Core, two locations, prorated, setup once each', $p);

// ---- a plan the order starts, then its pack: paid by the hold, never charged again ----------------------------------------------------
$pl = CartHold::adapter('plan');
$p = $pl->quote($pdo, $lp, ['type' => 'user', 'id' => 1]);
ok($p['cents'] === 495 && strpos($p['note'], 'Jan 24') !== false, 'plan: Personal Plus starts at $4.95, renewing Jan 24', $p);
ok($pl->quote($pdo, $lp, ['type' => 'listing', 'id' => 1])['why'] !== '', 'plan: a person\'s plan refused for a business (its kind)');
throws(fn () => $pl->price($pdo, $lp, ['type' => 'listing', 'id' => 1]), 'price(): a line with a why is refused, nothing held or charged', 'Nothing was held');
ok(($pl->price($pdo, $lp, ['type' => 'user', 'id' => 1])['taxable'] ?? null) === false, 'price(): plans aren\'t taxed (taxable false)');
$h = $hold(1, 'user', 1);
ok($pl->confirm($pdo, $item($lp, 495), $h)['state'] === 'done', 'plan: nothing to confirm, done at once');
throws(fn () => Billing::paidByHold(['id' => 9, 'charge_id' => ''], fn () => 1), 'paidByHold: refused without a captured charge', 'captured hold');
$h = $captured($h);
$pl->fulfil($pdo, $item($lp, 495), $h);
$s = Billing::current($pdo, 'user', 1);
ok($s && $s['plan'] === 'personal_plus' && $s['status'] === 'active' && $s['period_end'] === '2027-01-24' && $s['card_id'] === 'MCARD-sam4242', 'plan fulfil: Personal Plus on, renewing Jan 24 on the hold\'s card (Visa ··4242)', $s);
ok($q("SELECT CONCAT(status, '|', charge_id, '|', receipt_id, '|', amount_cents) FROM subscription_charges WHERE kind = 'start' AND sub_id = " . (int) $s['id']) === 'paid|HOLDCH-' . $h['id'] . '|hold-' . $h['id'] . '|495', 'plan fulfil: its charge recorded as paid by the hold\'s capture, no card call, no receipt of its own');
$lpk = $line(1, 'user', 1, 'storage_50');
$p = $pk->quote($pdo, $lpk, ['type' => 'user', 'id' => 1]);
ok($p['cents'] === 595, 'pack after the plan started today: a full month', $p);
$pk->fulfil($pdo, $item($lpk, 595), $h);
ok((int) $q("SELECT COUNT(*) FROM subscription_addons WHERE addon = 'storage_50' AND sub_id = " . (int) $s['id']) === 1 && $q("SELECT CONCAT(status, '|', charge_id, '|', amount_cents) FROM subscription_charges WHERE kind = 'addon' AND sub_id = " . (int) $s['id']) === 'paid|HOLDCH-' . $h['id'] . '|595', 'pack fulfil: on the plan, paid by the same capture');
throws(fn () => $pk->fulfil($pdo, $item($line(1, 'listing', 2, 'storage_25'), 0), $captured($hold(1, 'listing', 2))), 'pack fulfil on Free: refused, it waits for a plan', 'Waits for a plan');
// a change of plan on a paid plan: the rest of the period now
$lc = $line(1, 'listing', 1, 'strategic');
$p = CartHold::adapter('plan')->quote($pdo, $lc, ['type' => 'listing', 'id' => 1]);
ok($p['cents'] === (int) round((22995 - 7995) * 16 / 31) && strpos($p['note'], 'Jan 9') !== false, 'plan change: an upgrade charged for the rest of the period, to Jan 9', $p);
$h2 = $captured($hold(1, 'listing', 1));
CartHold::adapter('plan')->fulfil($pdo, $item($lc, $p['cents']), $h2);
ok($q("SELECT plan FROM subscriptions WHERE id = 1") === 'strategic' && $q("SELECT charge_id FROM subscription_charges WHERE kind = 'upgrade' AND sub_id = 1") === 'HOLDCH-' . $h2['id'], 'plan change fulfil: Strategic now, paid by the hold', $q("SELECT GROUP_CONCAT(kind, ':', charge_id) FROM subscription_charges WHERE sub_id = 1"));
$c->exec("UPDATE subscriptions SET plan = 'core', price_cents = 7995 WHERE id = 1");

// ---- one-offs: a month of Pro, Keep in 4K ------------------------------------------------------------------------------------------
$oo = CartHold::adapter('oneoff');
$lo = $line(2, 'oneoff', 2, 'pro_month', 1, 'once');
ok($oo->quote($pdo, $lo, ['type' => 'user', 'id' => 2])['cents'] === 995, 'pro month: $9.95, once');
ok(strpos($oo->quote($pdo, $lo, ['type' => 'listing', 'id' => 1])['why'], 'person only') !== false, 'pro month: for a person only (it stays when the cart moves to a business)');
$oo->fulfil($pdo, $item($lo, 995), $captured($hold(2, 'user', 2)));
$s2 = Billing::current($pdo, 'user', 2);
ok($s2 && $s2['plan'] === 'personal_pro' && (int) $s2['month_only'] === 1 && (int) $s2['cancel_at_end'] === 1, 'pro month fulfil: a month of Pro, nothing renews', $s2);
ok(strpos(CartHold::adapter('oneoff')->quote($pdo, ['item' => 'keep_4k', 'user_id' => 1, 'owner_type' => 'media', 'owner_id' => 1], ['type' => 'listing', 'id' => 1])['why'], 'person only') !== false, 'keep in 4K: for a person only');

// ---- domains: held while it registers ------------------------------------------------------------------------------------------------
require_once $app . '/lib/AccountDomains.php';
$who = ['first' => 'Sam', 'last' => 'Rivera', 'email' => 'check+sam@traversence.com', 'phone' => '928-555-1000', 'address1' => '1 Main St', 'city' => 'Springerville', 'state' => 'az', 'zip' => '85938'];
$dl = function (string $d, string $type = 'user', int $id = 1, bool $privacy = true) use ($pdo, $who): array {
    $r = AccountDomains::addToCart($pdo, 1, $type, $id, $d, 0, $who, true);
    if (!$privacy) { $w = json_decode((string) $r['who'], true); $w['privacy'] = false; $pdo->prepare('UPDATE domain_cart SET who = ? WHERE id = ?')->execute([json_encode($w), (int) $r['id']]); }
    $st = $pdo->prepare("SELECT * FROM cart_plans WHERE owner_type = 'oneoff' AND owner_id = ? AND item IN ('domain_purchase','domain_renewal')"); $st->execute([(int) $r['id']]); return $st->fetch(PDO::FETCH_ASSOC);
};
$dom = CartHold::adapter('domain');
$ld = $dl('samrivera-photos.com');
$p = $dom->quote($pdo, $ld, ['type' => 'user', 'id' => 1]);
ok($p['cents'] === 1299 + 500 && $p['why'] === '' && $p['privacy'] === true && $p['registrant'] === 'Sam Rivera', 'domain: priced again for its holder, registered to Sam, with WHOIS privacy', $p);
ok(strpos($p['note'], 'held while it registers, then charged') !== false && strpos($p['note'], 'Non-refundable once registered') !== false, 'domain: Review\'s words, as round 33 draws them', $p['note']);
$h = $hold(1, 'user', 1);
$r1 = $dom->confirm($pdo, $ditem($ld, $p['cents']), $h);
$did = (int) $q("SELECT id FROM account_domains WHERE domain = 'samrivera-photos.com'");
ok($r1['state'] === 'done' && $did > 0 && $q("SELECT status FROM account_domains WHERE id = $did") === 'active', 'domain confirm: registered at Name.com (mock) before the capture', $r1);
ok((int) $q("SELECT card_id FROM wallet_assignments WHERE item_type = 'domain' AND item_id = $did AND ended_at IS NULL") === 1, 'domain confirm: renews on the hold\'s card');
ok(strpos((string) $q("SELECT note FROM domain_events WHERE domain_id = $did AND kind = 'bought'"), 'with WHOIS privacy') !== false, 'domain confirm: with WHOIS privacy');
$r2 = $dom->status($pdo, $ditem($ld, $p['cents']), $h);
ok($r2['state'] === 'done' && (int) $q("SELECT COUNT(*) FROM domain_events WHERE domain_id = $did AND kind = 'bought'") === 1, 'domain status: asked again, the same registration, never a second');
$dom->fulfil($pdo, $ditem($ld, $p['cents']), $captured($h));
ok(strpos((string) $q("SELECT note FROM domain_events WHERE domain_id = $did AND kind = 'paid'"), 'charged once, after it registered') !== false, 'domain fulfil: paid after the capture, on its record');
// refused: a failed item, never charged; no answer: pending, then done on the retry
putenv('DOMAINS_MOCK_FAIL=["brewhouse-fail.com"]');
$lf = $dl('brewhouse-fail.com', 'listing', 1);
$rf = $dom->confirm($pdo, $ditem($lf, 1799), $hold(1, 'listing', 1));
ok($rf['state'] === 'failed' && $rf['why'] !== '' && !$q("SELECT id FROM account_domains WHERE domain = 'brewhouse-fail.com'"), 'domain confirm: Name.com refuses: failed, with its words, nothing registered', $rf);
putenv('DOMAINS_MOCK_SLOW=["brewhouse-slow.com"]');
$ls = $dl('brewhouse-slow.com', 'listing', 1);
$hs = $hold(1, 'listing', 1);
$rs = $dom->confirm($pdo, $ditem($ls, 1799), $hs);
ok($rs['state'] === 'pending' && !$q("SELECT id FROM account_domains WHERE domain = 'brewhouse-slow.com'"), 'domain confirm: no answer: pending (asked again within the window)', $rs);
putenv('DOMAINS_MOCK_SLOW=[]');
$rs = $dom->status($pdo, $ditem($ls, 1799), $hs);
ok($rs['state'] === 'done' && $q("SELECT CONCAT(owner_type, ':', owner_id) FROM account_domains WHERE domain = 'brewhouse-slow.com'") === 'listing:1', 'domain status: answered on the retry: registered to Brew House', $rs);
// timed out or cancelled before it registered: nothing registered, the line stays in the cart
$lt = $dl('brewhouse-later.com', 'listing', 1);
$dom->cancel($pdo, $ditem($lt, 1799), $hold(1, 'listing', 1));
ok(!$q("SELECT id FROM account_domains WHERE domain = 'brewhouse-later.com'") && (int) $q("SELECT COUNT(*) FROM cart_plans WHERE id = " . (int) $lt['id']) === 1, 'domain cancel: nothing registered, the line stays in the cart, the name not held');
$dom->cancel($pdo, array_merge($ditem($ls, 1799), ['state' => 'done']), $hs);
ok(strpos((string) $q("SELECT note FROM domain_events WHERE kind = 'attention' ORDER BY id DESC LIMIT 1"), 'our team settles it') !== false, 'domain cancel after it registered (never done by the contract): Needs attention recorded');
// a price that rose above the held amount: failed, never registered
$lr = $dl('brewhouse-dear.com', 'listing', 1);
$rr = $dom->confirm($pdo, $ditem($lr, 100), $hold(1, 'listing', 1));
ok($rr['state'] === 'failed' && strpos($rr['why'], 'price changed') !== false && !$q("SELECT id FROM account_domains WHERE domain = 'brewhouse-dear.com'"), 'domain confirm: a price above the held amount: failed, nothing registered', $rr);
// privacy off is kept and sent
$lx = $dl('sam-noprivacy.com', 'user', 1, false);
$px = $dom->quote($pdo, $lx, ['type' => 'user', 'id' => 1]);
ok($px['privacy'] === false && strpos($px['note'], 'without WHOIS privacy') !== false, 'domain: WHOIS privacy off is shown as off', $px);

// ---- the change of customer: the registrant becomes the account, privacy kept, Undo reverts it ------------------------------------------
$lmv = $dl('samsbrew.com', 'user', 1, false);
$mrow = ['table' => 'domain_cart', 'id' => (int) $lmv['owner_id'], 'line' => (int) $lmv['id'], 'kind' => 'domain', 'item' => 'domain_purchase', 'title' => 'samsbrew.com', 'cents' => 1799, 'row' => AccountDomains::cartRow($pdo, (int) $lmv['owner_id'])];
$pdo->prepare("UPDATE domain_cart SET owner_type = 'listing', owner_id = 1 WHERE id = ?")->execute([(int) $lmv['owner_id']]);   // CartMove moved the row's owner first
$undo = $dom->moved($pdo, $mrow, ['type' => 'user', 'id' => 1], ['type' => 'listing', 'id' => 1], 41);
ok($dom instanceof CartMoveAware, 'move: the domain adapter is CartMoveAware (CartMove calls it inside its transaction)');
$r = AccountDomains::cartRow($pdo, (int) $lmv['owner_id']);
[$org, $person, $priv] = AccountDomains::registrantOf($r);
ok($r['owner_type'] === 'listing' && (int) $r['owner_id'] === 1 && $org === 'Brew House' && $person === 'Sam Rivera' && $priv === false, 'move: the registrant becomes Brew House (Sam the contact), WHOIS privacy kept as it was (off)', [$org, $person, $priv]);
ok($dom->quote($pdo, ['kind' => 'domain', 'ref' => (string) $lmv['owner_id'], 'title' => 'samsbrew.com', 'cents' => 1799], ['type' => 'listing', 'id' => 1])['registrant'] === 'Brew House', 'move: Review shows the new registrant before Place order');
$dom->unmoved($pdo, $mrow, $undo);
$r = AccountDomains::cartRow($pdo, (int) $lmv['owner_id']);
[$org, , $priv] = AccountDomains::registrantOf($r);
ok($r['owner_type'] === 'user' && $org === '' && $priv === false, 'move Undo: the registrant and the account as they were, before anything registered', [$r['owner_type'], $org, $priv]);
$lrn = $line(1, 'oneoff', 0, 'domain_renewal');
$pdo->prepare("INSERT INTO domain_cart (user_id, owner_type, owner_id, kind, domain, domain_id, price_cents, cost_cents, renew_cents, renew_cost_cents, created_at) VALUES (1, 'user', 1, 'renewal', 'samrivera-photos.com', ?, 1799, 1299, 1799, 1299, NOW())")->execute([$did]);
$pdo->prepare('UPDATE cart_plans SET owner_id = ? WHERE id = ?')->execute([(int) $pdo->lastInsertId(), (int) $lrn['id']]); $lrn['owner_id'] = (int) $q('SELECT MAX(id) FROM domain_cart');
ok(strpos(CartHold::adapter('domain')->quote($pdo, $lrn, ['type' => 'listing', 'id' => 1])['why'], 'another account') !== false, 'move: a renewal stays with its domain\'s account, with its reason');
$hr = $hold(1, 'user', 1);
$exp = (string) $q("SELECT expires_at FROM account_domains WHERE id = $did");
ok(CartHold::adapter('domain')->confirm($pdo, $ditem($lrn, 1799), $hr)['state'] === 'done', 'domain renewal confirm: renewed at Name.com before the capture');
CartHold::adapter('domain')->status($pdo, $ditem($lrn, 1799), $hr);
ok((string) $q("SELECT expires_at FROM account_domains WHERE id = $did") === date('Y-m-d H:i:s', strtotime($exp . ' +1 year')), 'domain renewal status: asked again, a year added once, never twice');

// ---- the scheduled renewal, held: extended, released, or captured once ---------------------------------------------------------------
$rn = CartHold::adapter('plan_renewal');
$c->exec("INSERT INTO subscriptions (owner_type, owner_id, plan, status, price_cents, period_start, period_end, payer_id, bill_email, wallet, card_id, card_label) VALUES ('user', 2, 'qr_plan', 'past_due', 1495, '2026-11-20', '2026-12-20', 2, 'check+cy@traversence.com', 'TRV-U2', 'MCARD-cy', 'Visa ··9999')");
$sid = (int) $c->lastInsertId(); $c->exec("UPDATE subscriptions SET fails = 1, next_try = '2026-12-23' WHERE id = $sid");
$c->exec("INSERT INTO subscription_charges (sub_id, kind, amount_cents, items, status, req_key) VALUES ($sid, 'renewal', 1495, '" . json_encode(['lines' => [['QR plan', 1495]]]) . "', 'held', 'sub$sid-renew-2026-12-20-1')");
$row = (int) $c->lastInsertId();
$ri = ['id' => 1, 'kind' => 'plan_renewal', 'ref' => $row, 'cents' => 1495];
ok($rn->quote($pdo, ['ref' => $row], ['type' => 'user', 'id' => 2])['cents'] === 1495, 'renewal: priced as held, the plan at the price it was taken at');
$hA = $hold(2, 'user', 2);
ok($rn->confirm($pdo, $ri, $hA)['state'] === 'done' && $q("SELECT CONCAT(status, '|', period_start, '|', period_end, '|', fails) FROM subscriptions WHERE id = $sid") === 'active|2026-12-24|2027-01-24|0', 'renewal confirm: past due, extended from today to Jan 24');
$rn->confirm($pdo, $ri, $hA);
ok($q("SELECT period_end FROM subscriptions WHERE id = $sid") === '2027-01-24', 'renewal confirm again (a retry): extended once');
$rn->cancel($pdo, $ri, $hA);
ok($q("SELECT CONCAT(status, '|', period_end, '|', fails, '|', next_try) FROM subscriptions WHERE id = $sid") === 'past_due|2026-12-20|1|2026-12-23' && $q("SELECT status FROM subscription_charges WHERE id = $row") === 'released', 'renewal released (not confirmed in time): the period as it was, nothing charged');
ok(strpos(Billing::RELEASE_LINE, 'your bank decides') !== false && stripos(Billing::RELEASE_LINE, 'at once') === false, 'the release line: the bank decides, never "at once"');
// the released renewal's email: nothing was captured, so the whole hold goes back (CartHold::RELEASE_ALL; the CFO's condition, move 23271, R3a-2a)
$src = (string) file_get_contents((new ReflectionClass('Billing'))->getFileName());
$at = strpos($src, "'Your renewal is released: '"); $blk = $at === false ? '' : substr($src, $at, 600);
ok($blk !== '' && strpos($blk, 'CartHold::RELEASE_ALL') !== false && strpos($blk, 'self::RELEASE_LINE') === false, 'the released renewal\'s email says the whole hold is released (RELEASE_ALL), never "the rest of"');
$hB = $hold(2, 'user', 2);
$rn->confirm($pdo, $ri, $hB);
$rn->fulfil($pdo, $ri, $captured($hB));
ok($q("SELECT CONCAT(status, '|', charge_id) FROM subscription_charges WHERE id = $row") === 'paid|HOLDCH-' . $hB['id'] && $q("SELECT CONCAT(status, '|', period_end) FROM subscriptions WHERE id = $sid") === 'active|2027-01-24', 'renewal captured once: the charge recorded, the plan renewed to Jan 24');
$rn->cancel($pdo, $ri, $hB);
ok($q("SELECT CONCAT(status, '|', period_end) FROM subscriptions WHERE id = $sid") === 'active|2027-01-24', 'renewal: a captured renewal is never put back');

echo "\n" . ($n - $fails) . " of $n passed\n";
exit($fails ? 1 : 0);
