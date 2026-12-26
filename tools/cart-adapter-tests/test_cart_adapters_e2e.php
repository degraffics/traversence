<?php
// tools/cart-adapter-tests/test_cart_adapters_e2e.php <root>: #2372 R2's adapters driven by R1's real CartHold (app/lib/CartHold.php), end to end, in
// QuickBooks' sandbox mode against R1's local stand-in for Intuit (tools/cart-tests/qb-hold-standin.php, QB_TEST_API=http://127.0.0.1:<port>), which
// reaches nobody, with Name.com in mock mode; its own MariaDB database (cartadapt_e2e, dropped and made again; DB_HOST 127.0.0.1, login tv/tv).
// <root> holds app/ (the live mirror's app/ with R1's release and this one over it). The setup is test_cart_hold.php's (R1), with Billing's and the
// domains' tables added. Shows: one hold for a domain and a pack, the domain registered before the capture, captured once in full, then each fulfilled;
// a refused domain removed and the rest captured (partial), never registered or charged; the scheduled renewal held on the saved wallet card,
// extended, captured once, its Sales Receipt only then; and every money call reached the stand-in only.
declare(strict_types=1);
$root = rtrim((string) ($argv[1] ?? ''), '/'); if (str_ends_with($root, '/app')) $root = substr($root, 0, -4);
if (!is_file($root . '/app/lib/CartHold.php') || !is_file($root . '/app/lib/CartHeldDomain.php')) { fwrite(STDERR, "usage: php test_cart_adapters_e2e.php <root>\n"); exit(2); }
$pass = 0; $fail = 0;
$t = function (string $n, bool $ok, $got = null) use (&$pass, &$fail) { if ($ok) { $pass++; echo "  ok  $n\n"; } else { $fail++; echo "FAIL  $n" . ($got !== null ? ' - ' . mb_substr(is_string($got) ? $got : json_encode($got), 0, 400) : '') . "\n"; } };
$thrown = function (callable $f): string { try { $f(); return ''; } catch (Throwable $e) { return $e->getMessage(); } };


// ---- the stand-in and the database ----------------------------------------------------------------------------------------------------
$tmp = sys_get_temp_dir() . '/cartadapt-' . getmypid(); @mkdir($tmp);
$log = $tmp . '/requests.log'; $stateF = $tmp . '/state.json'; @unlink($log); @unlink($stateF); touch($log);
$port = 19500 + getmypid() % 1000;
$proc = proc_open([PHP_BINARY, '-S', '127.0.0.1:' . $port, __DIR__ . '/../cart-tests/qb-hold-standin.php'], [1 => ['file', $tmp . '/server.out', 'a'], 2 => ['file', $tmp . '/server.out', 'a']], $pipes, null, ['QBP_LOG' => $log, 'QBP_STATE' => $stateF]);
for ($i = 0; $i < 50 && !@fsockopen('127.0.0.1', $port); $i++) usleep(100000);
register_shutdown_function(function () use ($proc) { proc_terminate($proc); });
$reqs = fn () => array_values(array_filter(array_map(fn ($l) => json_decode($l, true), file($log, FILE_IGNORE_NEW_LINES) ?: [])));
$state = fn () => json_decode((string) @file_get_contents($stateF), true) ?: [];
$setState = function (array $v) use ($stateF, $state) { file_put_contents($stateF, json_encode($v + $state())); };

$host = getenv('DB_HOST') ?: '127.0.0.1'; $user = getenv('DB_USERNAME') ?: 'tv'; $pw = getenv('DB_PASSWORD') ?: 'tv';
$adm = new PDO("mysql:host=$host", $user, $pw, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$adm->exec('DROP DATABASE IF EXISTS cartadapt_e2e'); $adm->exec('CREATE DATABASE cartadapt_e2e');
foreach (['DB_HOST' => $host, 'DB_DATABASE' => 'cartadapt_e2e', 'DB_USERNAME' => $user, 'DB_PASSWORD' => $pw, 'APP_SECRET' => 'cart-adapt-e2e', 'QB_ENV' => '',
    'QB_SANDBOX_CLIENT_ID' => 'sandbox-id', 'QB_SANDBOX_CLIENT_SECRET' => 'sandbox-secret', 'QB_CLIENT_ID' => 'prod-id', 'QB_CLIENT_SECRET' => 'prod-secret',
    'QB_TEST_API' => 'http://127.0.0.1:' . $port, 'DOMAINS_MODE' => 'mock', 'DOMAIN_SALES_MODE' => 'mock', 'SES_MODE' => 'off', 'BILLING_NOW' => '2026-12-24'] as $k => $v) putenv("$k=$v");
require_once $root . '/app/lib/Database.php';
require_once $root . '/app/lib/CartHold.php';
require_once $root . '/app/lib/CartPaidItems.php';
require_once $root . '/app/lib/CartHeldDomain.php';
require_once $root . '/app/lib/CartHeldRenewal.php';
require_once $root . '/app/lib/AccountDomains.php';
$pdo = Database::connection();
foreach ([
    "CREATE TABLE qb_connection (id INT PRIMARY KEY, env VARCHAR(20) NOT NULL DEFAULT '', realm_id VARCHAR(255), access_token TEXT, refresh_token TEXT, access_until DATETIME, refresh_until DATETIME, connected_by INT NULL, company_name VARCHAR(255) NULL, item_id VARCHAR(40) NULL, scopes VARCHAR(255) NULL)",
    "CREATE TABLE qb_settings (name VARCHAR(40) PRIMARY KEY, value VARCHAR(255), updated_by INT NULL)",
    "CREATE TABLE service_issues (id INT AUTO_INCREMENT PRIMARY KEY, host VARCHAR(255), caller VARCHAR(20), state VARCHAR(10), kind VARCHAR(20), service VARCHAR(40) NULL, hold_until DATETIME NULL, probe_url VARCHAR(255) NULL, next_probe_at DATETIME NULL, probe_every_min INT NULL, probe_agent VARCHAR(20) NULL, first_at DATETIME NULL)",
    "CREATE TABLE users (id INT PRIMARY KEY, email VARCHAR(160), display_name VARCHAR(120), is_test TINYINT DEFAULT 0, is_suspended TINYINT DEFAULT 0, deleted_at DATETIME NULL, email_verified_at DATETIME NULL)",
    "CREATE TABLE test_records (id INT PRIMARY KEY)",
    "CREATE TABLE entities (id INT PRIMARY KEY, name VARCHAR(120), owner_user_id INT, plan_tier VARCHAR(20) DEFAULT 'free')",
    "CREATE TABLE listing_access (entity_id INT, user_id INT, access_level VARCHAR(20))",
    "CREATE TABLE subscriptions (id INT AUTO_INCREMENT PRIMARY KEY, owner_type VARCHAR(10) NOT NULL, owner_id INT NOT NULL, plan VARCHAR(30), cycle VARCHAR(10) DEFAULT 'month', status VARCHAR(20) DEFAULT 'active', price_cents INT DEFAULT 0,
       period_start DATE NULL, period_end DATE NULL, trial_ends DATE NULL, payer_id INT NULL, bill_name VARCHAR(100) DEFAULT '', bill_email VARCHAR(190) DEFAULT '', wallet VARCHAR(40) DEFAULT '', card_id VARCHAR(80) DEFAULT '', card_label VARCHAR(60) DEFAULT '',
       cancel_at_end TINYINT DEFAULT 0, next_plan VARCHAR(30) NULL, fails TINYINT DEFAULT 0, next_try DATE NULL, notices VARCHAR(200) DEFAULT '', created_by INT NULL, ended_at DATETIME NULL, end_reason VARCHAR(40) DEFAULT '',
       promo_id INT NULL, promo_percent INT DEFAULT 0, promo_left INT DEFAULT 0, self_trial TINYINT DEFAULT 0, month_only TINYINT DEFAULT 0)",
    "CREATE TABLE subscription_addons (id INT AUTO_INCREMENT PRIMARY KEY, sub_id INT, addon VARCHAR(30), qty INT, month_cents INT, remove_at_end TINYINT DEFAULT 0)",
    "CREATE TABLE subscription_charges (id INT AUTO_INCREMENT PRIMARY KEY, sub_id INT, kind VARCHAR(20), amount_cents INT, items TEXT, status VARCHAR(20), error VARCHAR(300) DEFAULT '', charge_id VARCHAR(80) DEFAULT '', receipt_id VARCHAR(80) DEFAULT '', req_key VARCHAR(120) UNIQUE, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP)",
    "CREATE TABLE wallet_cards (id INT AUTO_INCREMENT PRIMARY KEY, owner_type VARCHAR(10), owner_id INT, processor VARCHAR(20), env VARCHAR(12) DEFAULT '', wallet VARCHAR(40), card_ref VARCHAR(80), label VARCHAR(60), exp VARCHAR(10) DEFAULT '', is_default TINYINT DEFAULT 0, added_by INT NULL, created_at DATETIME, removed_at DATETIME NULL, last_used_at DATETIME NULL, failed_at DATETIME NULL)",
    "CREATE TABLE wallet_assignments (id INT AUTO_INCREMENT PRIMARY KEY, card_id INT, item_type VARCHAR(20), item_id INT, created_at DATETIME, ended_at DATETIME NULL)",
    "CREATE TABLE account_domains (id INT AUTO_INCREMENT PRIMARY KEY, owner_type VARCHAR(10), owner_id INT, domain VARCHAR(190) UNIQUE, source VARCHAR(10), status VARCHAR(12), env VARCHAR(12) DEFAULT '', points VARCHAR(10) DEFAULT '', auto_renew TINYINT DEFAULT 0, renew_cents INT DEFAULT 0, renew_cost_cents INT DEFAULT 0,
       registered_at DATETIME NULL, expires_at DATETIME NULL, provider_order VARCHAR(60) NULL, created_by INT NULL, forward_to VARCHAR(255) DEFAULT '', nameservers TEXT, dkim TEXT NULL, email_ok TINYINT DEFAULT 0, renew_fails INT DEFAULT 0, renew_next DATE NULL, renew_order INT NULL,
       attention VARCHAR(300) DEFAULT '', verify_state VARCHAR(12) NULL, verify_id VARCHAR(60) NULL, verify_by DATETIME NULL, verify_email VARCHAR(190) NULL, verify_told INT DEFAULT 0, verify_seen_at DATETIME NULL, created_at DATETIME, updated_at DATETIME)",
    "CREATE TABLE domain_events (id INT AUTO_INCREMENT PRIMARY KEY, domain_id INT, kind VARCHAR(20), note VARCHAR(600), order_id INT NULL, actor INT NULL, created_at DATETIME)",
    "CREATE TABLE age_confirmations (user_id INT PRIMARY KEY, min_age INT DEFAULT 18, confirmed_at DATETIME NULL)",
    "CREATE TABLE market_settings (k VARCHAR(60) PRIMARY KEY, v TEXT, updated_at DATETIME)",
    "CREATE TABLE cart_plans (id INT AUTO_INCREMENT PRIMARY KEY, user_id INT, owner_type VARCHAR(10), owner_id INT, item VARCHAR(40), qty INT DEFAULT 1, cycle VARCHAR(10) DEFAULT 'month', created_at DATETIME, UNIQUE KEY one (user_id, owner_type, owner_id, item))",
    "CREATE TABLE domain_cart (id INT AUTO_INCREMENT PRIMARY KEY, user_id INT, owner_type VARCHAR(10), owner_id INT, kind VARCHAR(10), years INT DEFAULT 1, domain VARCHAR(190), domain_id INT NULL, price_cents INT, cost_cents INT DEFAULT 0, renew_cents INT DEFAULT 0, renew_cost_cents INT DEFAULT 0, who TEXT NULL, pay_with VARCHAR(30) DEFAULT '', created_at DATETIME)",
    "CREATE TABLE qr_issued (id INT AUTO_INCREMENT PRIMARY KEY, user_id INT NULL, guest_key CHAR(64) NULL, type VARCHAR(20), fields TEXT, content TEXT, style TEXT, title VARCHAR(120), status VARCHAR(20), price_cents INT, order_id INT NULL, issued_at DATETIME NULL, short_code_id INT NULL)",
    "CREATE TABLE orders (id INT AUTO_INCREMENT PRIMARY KEY, created_by INT NULL, user_id INT NULL, guest_key CHAR(64) NULL, status VARCHAR(20), access_token CHAR(40), items INT DEFAULT 0, subtotal_cents INT DEFAULT 0, tax_cents INT DEFAULT 0, total_cents INT DEFAULT 0,
       bill_name VARCHAR(120), bill_email VARCHAR(160), bill_street VARCHAR(160) DEFAULT '', bill_city VARCHAR(80) DEFAULT '', bill_state VARCHAR(40) DEFAULT '', bill_zip VARCHAR(12) DEFAULT '', client_company VARCHAR(190) DEFAULT '', note VARCHAR(300) DEFAULT '',
       invoice_id VARCHAR(20) NULL, invoice_no VARCHAR(20) DEFAULT '', pay_url VARCHAR(255) NULL, qb_env VARCHAR(20) DEFAULT '', charge_id VARCHAR(60) NULL, qb_customer_id VARCHAR(20) NULL, promo_id INT NULL, order_no INT NULL, test_no INT NULL, paid_at DATETIME NULL, approved_at DATETIME NULL, created_at DATETIME DEFAULT CURRENT_TIMESTAMP)",
    "CREATE TABLE order_lines (id INT AUTO_INCREMENT PRIMARY KEY, order_id INT, product VARCHAR(20), product_id INT NULL, ref_id INT NULL, title VARCHAR(190), qty INT DEFAULT 1, unit_cents INT DEFAULT 0, status VARCHAR(20) DEFAULT 'open', approved_at DATETIME NULL)",
    "CREATE TABLE order_events (id INT AUTO_INCREMENT PRIMARY KEY, order_id INT, line_id INT NULL, event VARCHAR(40), note TEXT, actor_user_id INT NULL, created_at DATETIME DEFAULT CURRENT_TIMESTAMP)",
    "CREATE TABLE order_ledger (id INT AUTO_INCREMENT PRIMARY KEY, order_id INT, kind VARCHAR(30), amount_cents INT, method VARCHAR(40), qb_ref VARCHAR(60), note VARCHAR(400), actor_user_id INT NULL, request_key VARCHAR(80), created_at DATETIME DEFAULT CURRENT_TIMESTAMP, UNIQUE KEY (request_key))",
    "CREATE TABLE promotions (id INT AUTO_INCREMENT PRIMARY KEY, code VARCHAR(40), status VARCHAR(10), kind VARCHAR(10), percent INT, starts_on DATE NULL, ends_on DATE NULL, max_uses INT NULL, uses INT DEFAULT 0, for_type VARCHAR(10) DEFAULT 'any', for_id INT NULL, applies_to VARCHAR(200) DEFAULT 'go_code')",
    "CREATE TABLE promotion_uses (id INT AUTO_INCREMENT PRIMARY KEY, promo_id INT, owner_type VARCHAR(10), owner_id INT, email VARCHAR(160), order_id INT NULL)",
] as $q) $pdo->exec($q);
$seal = Closure::bind(fn (string $s) => self::seal($s), null, QuickBooksPay::class);
foreach ([[1, 'production', 'PROD-TOKEN'], [2, 'sandbox', 'SANDBOX-TOKEN']] as [$id, $env, $tok])
    $pdo->prepare('INSERT INTO qb_connection VALUES (?, ?, ?, ?, ?, ?, ?, NULL, ?, NULL, ?)')->execute([$id, $env, '9130000000' . $id, $seal($tok), $seal('refresh-' . $tok),
        gmdate('Y-m-d H:i:s', time() + 3000), date('Y-m-d H:i:s', strtotime('+90 days')), $env . ' company', 'com.intuit.quickbooks.accounting com.intuit.quickbooks.payment']);
$pdo->exec("INSERT INTO users (id, email, display_name, is_test) VALUES (7, 'pat@example.com', 'Pat', 0), (8, 'sam@example.com', 'Sam', 0), (9, 'tess@example.com', 'Tess Test', 1)");
$pdo->exec("INSERT INTO entities (id, name, owner_user_id) VALUES (40, 'Brew House', 7), (41, 'Someone Else\\'s Shop', 8)");
$sent = fn (string $re) => count(array_filter($reqs(), fn ($r) => preg_match($re, $r['path'])));
QuickBooksPay::useEnv('sandbox');
CartHold::$testOn = true;
$q = fn (string $sql) => $pdo->query($sql)->fetchColumn();
$pdo->exec("INSERT INTO listing_access VALUES (40, 7, 'owner')");
$pdo->exec("INSERT INTO wallet_cards (owner_type, owner_id, processor, env, wallet, card_ref, label, is_default, created_at) VALUES ('listing', 40, 'quickbooks', 'sandbox', 'TRV-L40', 'CARD-BH1881', 'Mastercard ··1881', 1, NOW()), ('user', 7, 'quickbooks', 'sandbox', 'TRV-U7', 'CARD-PAT4242', 'Visa ··4242', 1, NOW())");
$pdo->exec("INSERT INTO subscriptions (owner_type, owner_id, plan, status, price_cents, period_start, period_end, payer_id, bill_email, wallet, card_id, card_label) VALUES ('listing', 40, 'core', 'active', 7995, '2026-12-09', '2027-01-09', 7, 'pat@example.com', 'TRV-L40', 'CARD-BH1881', 'Mastercard ··1881')");
$pdo->exec("INSERT INTO wallet_assignments (card_id, item_type, item_id, created_at) VALUES (1, 'plan', 1, NOW())");
$L = ['type' => 'listing', 'id' => 40];
$who = ['first' => 'Pat', 'last' => 'Lee', 'email' => 'pat@example.com', 'phone' => '928-555-1000', 'address1' => '1 Main St', 'city' => 'Springerville', 'state' => 'az', 'zip' => '85938'];
$domain = function (string $d) use ($pdo, $who): array { $r = AccountDomains::addToCart($pdo, 7, 'listing', 40, $d, 0, $who, true); return ['kind' => 'domain', 'ref' => (string) $r['id'], 'title' => $d, 'cents' => (int) $r['price_cents']]; };
$pack = function (string $a) use ($pdo): array { $pdo->prepare("INSERT INTO cart_plans (user_id, owner_type, owner_id, item, qty, cycle, created_at) VALUES (7, 'listing', 40, ?, 1, 'month', NOW())")->execute([$a]); $id = (int) $pdo->lastInsertId();
    $p = CartHold::adapter('pack')->price($pdo, ['kind' => 'pack', 'ref' => (string) $id, 'title' => $a, 'cents' => 0], ['type' => 'listing', 'id' => 40]); return ['kind' => 'pack', 'ref' => (string) $id, 'title' => $a, 'cents' => (int) $p['cents']]; };
$k = 0; $key = function () use (&$k) { return 'r2press' . str_pad((string) ++$k, 5, '0', STR_PAD_LEFT); };

// one hold: a domain (held) and a prorated pack; registered before the capture, captured once in full, then fulfilled
$d1 = $domain('brewhouse-shoplow.com'); $p1 = $pack('storage_50');
$t('Review: the pack prorated to Brew House\'s plan, $3.07', $p1['cents'] === 307, $p1);
$id = CartHold::place($pdo, 7, $L, [$d1, $p1], ['wallet' => 1], ['street' => '1 Main St', 'city' => 'Springerville', 'state' => 'AZ', 'zip' => '85938', 'tax_cents' => 0], $key());
for ($i = 0; $i < 5 && in_array(CartHold::get($pdo, $id)['state'], ['held', 'confirming'], true); $i++) CartHold::step($pdo, $id);
$h = CartHold::get($pdo, $id);
$t('one hold of the full amount, captured once in full ($17.99 + $3.07)', $h['state'] === 'captured' && (int) $h['held_cents'] === 1799 + 307 && (int) $h['captured_cents'] === 1799 + 307, $h);
$did = (int) $q("SELECT id FROM account_domains WHERE domain = 'brewhouse-shoplow.com'");
$t('the domain registered to Brew House, renewing on the hold\'s card', $did > 0 && $q("SELECT owner_id FROM account_domains WHERE id = $did") == 40 && (int) $q("SELECT card_id FROM wallet_assignments WHERE item_type = 'domain' AND item_id = $did") === 1);
$t('the pack on Brew House\'s plan after the capture, recorded as paid by it', (int) $q("SELECT COUNT(*) FROM subscription_addons WHERE sub_id = 1 AND addon = 'storage_50'") === 1 && $q("SELECT charge_id FROM subscription_charges WHERE sub_id = 1 AND kind = 'addon'") === (string) $h['charge_id'], $q("SELECT GROUP_CONCAT(kind, ':', charge_id) FROM subscription_charges"));
$t('one authorization and one capture, nothing else charged', $sent('#/payments/charges$#') === 1 && $sent('#/capture$#') === 1);

// a refused domain: failed, removed, the rest captured (partial), never registered or charged
putenv('DOMAINS_MOCK_FAIL=["brewhouse-taken.com"]');
$d2 = $domain('brewhouse-taken.com'); $p2 = $pack('storage_25');
$id = CartHold::place($pdo, 7, $L, [$d2, $p2], ['wallet' => 1], ['street' => '1 Main St', 'city' => 'Springerville', 'state' => 'AZ', 'zip' => '85938', 'tax_cents' => 0], $key());
$its = CartHold::items($pdo, $id);
$fd = array_values(array_filter($its, fn ($x) => $x['kind'] === 'domain'))[0] ?? [];
$t('the refused domain is a failed item with Name.com\'s words', ($fd['state'] ?? '') === 'failed' && ($fd['why'] ?? '') !== '', $fd);
CartHold::removeFailed($pdo, 7, $id);
$h = CartHold::get($pdo, $id);
$t('removed: the rest captured (partial), the domain never charged', $h['state'] === 'partial' && (int) $h['captured_cents'] === $p2['cents'] && !$q("SELECT id FROM account_domains WHERE domain = 'brewhouse-taken.com'"), $h);
putenv('DOMAINS_MOCK_FAIL=[]');

// the scheduled renewal, held on the saved wallet card: extended, captured once, the receipt only then
$pdo->exec("UPDATE subscriptions SET period_start = '2026-11-24', period_end = '2026-12-24' WHERE id = 1");
$before = $sent('#/payments/charges$#');
$r = Billing::renew($pdo, Billing::get($pdo, 1));
$s = Billing::get($pdo, 1);
$row = $pdo->query("SELECT * FROM subscription_charges WHERE sub_id = 1 AND kind = 'renewal'")->fetch(PDO::FETCH_ASSOC);
$t('renewal: held, extended to Jan 24, captured once', $r === 'renewed' && $s['period_end'] === '2027-01-24' && $row['status'] === 'paid' && $row['charge_id'] !== '' && $sent('#/payments/charges$#') === $before + 1, [$r, $s['period_end'], $row]);
$hr = $pdo->query("SELECT * FROM cart_holds ORDER BY id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
$t('renewal: booked once, by the order\'s invoice and card payment (no Sales Receipt of its own)', $row['receipt_id'] === 'hold-' . (int) $pdo->query('SELECT MAX(id) FROM cart_holds')->fetchColumn() && $sent('#/salesreceipt#') === 0, [$row['receipt_id'], $sent('#/salesreceipt#')]);
$t('renewal: the hold was on the plan\'s wallet card, for the plan and its packs', (int) $hr['card_id'] === 1 && (int) $hr['held_cents'] === 7995 + 595 + 295 && $hr['state'] === 'captured', $hr);
$r2 = Billing::renew($pdo, Billing::get($pdo, 1));
$t('renewal: not due again, nothing more held', $r2 === 'skipped' && $sent('#/payments/charges$#') === $before + 1);
CartHold::$testOn = false;
$pdo->exec("UPDATE subscriptions SET period_start = '2026-12-24', period_end = '2026-12-24' WHERE id = 1");
$holds = (int) $q('SELECT COUNT(*) FROM cart_holds');
$r3 = Billing::renew($pdo, Billing::get($pdo, 1));
$t('switched off (until R3): a renewal is charged as before (capture at once), never through a hold', $r3 === 'renewed' && (int) $q('SELECT COUNT(*) FROM cart_holds') === $holds
    && $q("SELECT status FROM subscription_charges WHERE sub_id = 1 AND kind = 'renewal' ORDER BY id DESC LIMIT 1") === 'paid', [$r3, $q("SELECT GROUP_CONCAT(kind, ':', status) FROM subscription_charges WHERE sub_id = 1")]);
$t('R29: every money call reached the stand-in only', count(array_filter($reqs(), fn ($x) => !str_starts_with((string) $x['host'], '127.0.0.1'))) === 0);
echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
