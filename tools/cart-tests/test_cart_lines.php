<?php
// tools/cart-tests/test_cart_lines.php <root>: the cart's lines (#2372 R3a-1; app/lib/CartLines.php) against a real MariaDB
// or MySQL in mock mode (QB_ENV=mock, DOMAINS_MODE=mock: no Intuit, no Name.com, no card). <root> holds app/ (the live
// mirror with the zip laid over it). Database: DB_HOST (127.0.0.1), DB_USERNAME (tv), DB_PASSWORD (tv); it drops and
// makes cartlines_test. Shows: the migration twice; one list and one subtotal per holder (plans, packs, a domain, a
// one-off, GO Codes); saved for later out of the list and the total, and back; a pack's quantity set and lowered; remove
// with Undo (a plan, a pack, a GO Code whose logo is never deleted, a domain), refused after the day and beside a plan of its kind;
// re-adding a removed line; the price at add and its old → new line; the domain re-check (taken: out of the total, Find
// another; asked once per 10 minutes); the holder's wallet (default, expired never first, a new card); a business's cart
// apart from the person's; nothing charged (no subscription, charge or order written). R3a-2b: Billing's "Billed to" (CartLines::billTo)
// and the stepped checkout page's checks.
declare(strict_types=1);
$root = rtrim((string) ($argv[1] ?? ''), '/'); if (str_ends_with($root, '/app')) $root = substr($root, 0, -4);
if (!is_file($root . '/app/lib/CartLines.php')) { fwrite(STDERR, "usage: php test_cart_lines.php <root>\n"); exit(2); }
$host = getenv('DB_HOST') ?: '127.0.0.1'; $user = getenv('DB_USERNAME') ?: 'tv'; $pw = getenv('DB_PASSWORD') ?: 'tv';
$adm = new PDO("mysql:host=$host", $user, $pw, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$adm->exec('DROP DATABASE IF EXISTS cartlines_test'); $adm->exec('CREATE DATABASE cartlines_test CHARACTER SET utf8mb4');
foreach (['DB_HOST' => $host, 'DB_DATABASE' => 'cartlines_test', 'DB_USERNAME' => $user, 'DB_PASSWORD' => $pw, 'APP_SECRET' => 'cart-lines-test', 'QB_ENV' => 'mock',
    'DOMAINS_MODE' => 'mock', 'DOMAIN_SALES_MODE' => 'mock', 'DOMAINS_MOCK_TAKEN' => '[]', 'SITE_BASE' => 'https://traversence.test'] as $k => $v) { putenv("$k=$v"); $_ENV[$k] = $v; }
$c = new PDO("mysql:host=$host;dbname=cartlines_test", $user, $pw, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
// times the code compares are written from PHP's clock (the code's own), never the database's NOW(): the two can sit in different zones
foreach ([
 "CREATE TABLE users (id INT AUTO_INCREMENT PRIMARY KEY, email VARCHAR(190), display_name VARCHAR(100), is_test TINYINT NOT NULL DEFAULT 0, email_verified_at DATETIME NULL)",
 "CREATE TABLE entities (id INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(100), status VARCHAR(20) DEFAULT 'active', plan_tier VARCHAR(20) DEFAULT 'free', owner_user_id INT NULL)",
 "CREATE TABLE listing_access (entity_id INT, user_id INT, access_level VARCHAR(20))",
 "CREATE TABLE subscriptions (id INT AUTO_INCREMENT PRIMARY KEY, owner_type ENUM('user','listing') NOT NULL, owner_id INT NOT NULL, plan VARCHAR(30), cycle VARCHAR(10) DEFAULT 'month', status VARCHAR(20) DEFAULT 'active', price_cents INT DEFAULT 0,
   period_start DATE NULL, period_end DATE NULL, trial_ends DATE NULL, payer_id INT NULL, bill_name VARCHAR(100) DEFAULT '', bill_email VARCHAR(190) DEFAULT '', wallet VARCHAR(40) DEFAULT '', card_id VARCHAR(80) DEFAULT '', card_label VARCHAR(60) DEFAULT '',
   cancel_at_end TINYINT DEFAULT 0, next_plan VARCHAR(30) NULL, fails TINYINT DEFAULT 0, next_try DATE NULL, notices VARCHAR(200) DEFAULT '', created_by INT NULL, ended_at DATETIME NULL, end_reason VARCHAR(40) DEFAULT '',
   promo_id INT NULL, promo_percent INT DEFAULT 0, promo_left INT DEFAULT 0, self_trial TINYINT DEFAULT 0, month_only TINYINT DEFAULT 0)",
 "CREATE TABLE subscription_addons (id INT AUTO_INCREMENT PRIMARY KEY, sub_id INT, addon VARCHAR(30), qty INT, month_cents INT, remove_at_end TINYINT DEFAULT 0)",
 "CREATE TABLE subscription_charges (id INT AUTO_INCREMENT PRIMARY KEY, sub_id INT, kind VARCHAR(20), amount_cents INT, items TEXT, status VARCHAR(20), req_key VARCHAR(120) UNIQUE)",
 "CREATE TABLE orders (id INT AUTO_INCREMENT PRIMARY KEY, status VARCHAR(20))",
 "CREATE TABLE cart_plans (id INT AUTO_INCREMENT PRIMARY KEY, user_id INT, owner_type ENUM('user','listing','media','oneoff') NOT NULL, owner_id INT, item VARCHAR(40), qty INT DEFAULT 1, cycle VARCHAR(10), created_at DATETIME, UNIQUE KEY u (user_id, owner_type, owner_id, item))",
 "CREATE TABLE qr_issued (id INT AUTO_INCREMENT PRIMARY KEY, user_id INT NULL, guest_key VARCHAR(60) NULL, type VARCHAR(20), fields TEXT, content TEXT, style TEXT, title VARCHAR(120), status VARCHAR(20), price_cents INT DEFAULT 0, order_id INT NULL, issued_at DATETIME NULL)",
 "CREATE TABLE domain_cart (id INT AUTO_INCREMENT PRIMARY KEY, user_id INT, owner_type VARCHAR(10), owner_id INT, kind VARCHAR(10), years INT DEFAULT 1, domain VARCHAR(190), domain_id INT NULL, price_cents INT, cost_cents INT, renew_cents INT, renew_cost_cents INT, who TEXT, pay_with VARCHAR(40) DEFAULT '', created_at DATETIME)",
 "CREATE TABLE account_domains (id INT AUTO_INCREMENT PRIMARY KEY, domain VARCHAR(190), status VARCHAR(20), owner_type VARCHAR(10), owner_id INT)",
 "CREATE TABLE wallet_cards (id INT AUTO_INCREMENT PRIMARY KEY, owner_type VARCHAR(10), owner_id INT, card_ref VARCHAR(80), label VARCHAR(60), exp VARCHAR(7), is_default TINYINT DEFAULT 0, env VARCHAR(12) DEFAULT '', removed_at DATETIME NULL)",
 "CREATE TABLE wallet_assignments (id INT AUTO_INCREMENT PRIMARY KEY, card_id INT, item_type VARCHAR(20), item_id INT, ended_at DATETIME NULL)",
] as $q) $c->exec($q);
$c->exec("INSERT INTO users (email, display_name, email_verified_at) VALUES ('check+ann@traversence.test','Ann Lee',NOW()), ('check+cy@traversence.test','Cy Owner',NOW())");
$c->exec("INSERT INTO entities (name, owner_user_id) VALUES ('Brew House', 2)");
$c->exec("INSERT INTO listing_access VALUES (1, 2, 'owner')");
$pass = 0; $fail = 0;
$ok = function (bool $cond, string $what) use (&$pass, &$fail) { if ($cond) $pass++; else $fail++; echo ($cond ? '  ok  ' : 'FAIL  ') . $what . "\n"; };
$throws = function (callable $f, string $what, string $has = '') use ($ok) { try { $f(); $ok(false, $what . ' (no error)'); } catch (Throwable $x) { $ok($has === '' || stripos($x->getMessage(), $has) !== false, $what . ': ' . $x->getMessage()); } };

// ---- before the migration: the cart works as it did ------------------------------------------------------------------
require_once $root . '/app/lib/Database.php';
require_once $root . '/app/lib/CartLines.php';
$pdo = Database::connection();
// CartLines::ready caches its answer, so the before-migration read runs in its own process
$before = shell_exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=stderr -r ' . escapeshellarg('putenv("DB_DATABASE=cartlines_test"); require "' . $root . '/app/lib/Database.php"; require "' . $root . '/app/lib/CartLines.php"; $p = Database::connection();'
    . ' CartPlans::add($p, 1, "user", 1, "personal_plus"); $l = $p->query("SELECT id FROM cart_plans")->fetchColumn(); CartPlans::remove($p, 1, (int) $l);'
    . ' echo json_encode([CartLines::ready($p), (int) $p->query("SELECT COUNT(*) FROM cart_plans")->fetchColumn(), CartLines::lines($p, 1, ["type" => "user", "id" => 1])["count"]]);') . ' 2>/dev/null');   // its answer only: warnings go to stderr, whatever this machine's php.ini says
$before = (string) (array_slice(array_filter(explode("\n", (string) $before), 'strlen'), -1)[0] ?? '');
$ok(trim((string) $before) === '[false,0,0]', 'before the migration: not ready, add and remove work as before (the row deleted), the line list is empty: ' . trim((string) $before));

// ---- the migration, twice ---------------------------------------------------------------------------------------------
// the release check's tree holds no app/migrations/ (live keeps none), and release-send runs on main with the zip moved aside: the
// migration is read from <root>, else a release zip in this repo, else its copy beside this test (the same bytes as the zip's; release-send lays over only tools/<area>-tests/)
$mig = 'app/migrations/2027-04-01_cart_lines.sql';
$sql = is_file($root . '/' . $mig) ? file_get_contents($root . '/' . $mig) : false;
foreach ($sql === false ? array_merge(glob(__DIR__ . '/../../releases/handover/*.zip') ?: [], glob(__DIR__ . '/../../releases/inbox/*.zip') ?: []) : [] as $z) {
    $za = new ZipArchive(); if ($za->open($z) !== true) continue;
    $got = $za->getFromName($mig); $za->close();
    if ($got !== false) { $sql = $got; break; }
}
if ($sql === false && is_file($h = __DIR__ . '/2027-04-01_cart_lines.sql')) $sql = file_get_contents($h);
if ($sql === false) { fwrite(STDERR, "the migration $mig is neither in <root> nor in a release zip\n"); exit(2); }
foreach ([1, 2] as $run) foreach (array_filter(array_map('trim', preg_split('/;\s*$/m', (string) preg_replace('/^--.*$/m', '', $sql)))) as $q) { $st = $c->query($q); if ($st) $st->closeCursor(); }
$cols = $c->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = 'cartlines_test' AND ((TABLE_NAME = 'cart_plans' AND COLUMN_NAME IN ('unit_cents','saved_at','removed_at','checked_at','gone_why')) OR (TABLE_NAME = 'qr_issued' AND COLUMN_NAME IN ('saved_at','removed_at')))")->fetchColumn();
$ok((int) $cols === 7, 'migration (run twice): its seven columns, once each');
$ok($c->query("SELECT DATA_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = 'cartlines_test' AND TABLE_NAME = 'cart_plans' AND COLUMN_NAME = 'owner_type'")->fetchColumn() === 'enum', 'migration: add-only (owner_type untouched)');
$ok(CartLines::ready($pdo), 'ready once the columns are there');

$me = ['type' => 'user', 'id' => 1];
$o = ['uid' => 1, 'guest' => ''];
$L = fn (array $h = null, ?array $own = null) => CartLines::lines($pdo, 1, $h ?? $me, $own ?? ($h === null ? $o : null));
$line = function (array $cart, string $item) { foreach (array_merge($cart['lines'], $cart['saved']) as $l) if ($l['item'] === $item && empty($l['setup'])) return $l; return null; };

// ---- one list and one subtotal: a plan, a pack, a domain, a one-off and GO Codes ---------------------------------------
CartPlans::add($pdo, 1, 'user', 1, 'personal_plus');
CartPlans::add($pdo, 1, 'user', 1, 'storage_50');
$c->exec("INSERT INTO qr_issued (user_id, type, title, status, price_cents) VALUES (1, 'link', 'Garage sale', 'cart', 495), (1, 'wifi', 'Patio Wi-Fi', 'cart', 495), (1, 'link', 'Open-mic night', 'cart', 495)");
$c->exec("INSERT INTO domain_cart (user_id, owner_type, owner_id, kind, domain, price_cents, cost_cents, renew_cents, renew_cost_cents, who, created_at) VALUES (1, 'user', 1, 'purchase', 'samrivera-photos.com', 1599, 1099, 1599, 1099, '{}', NOW())");
$c->exec("INSERT INTO cart_plans (user_id, owner_type, owner_id, item, qty, cycle, created_at) VALUES (1, 'oneoff', 1, 'domain_purchase', 1, 'year', NOW())");
$cart = $L();
$ok(count($cart['lines']) === 6 && $cart['count'] === 6, 'one list: the plan, the pack, the domain and three GO Codes (' . $cart['count'] . ')');
$ok($cart['subtotal_cents'] === 495 + 595 + 1599 + 3 * 495, 'one subtotal across plans, packs, domains and GO Codes: ' . $cart['subtotal_cents']);
$ok($cart['tax_note'] === 'on GO Codes, from the billing address', 'the sales-tax row: on GO Codes');
$ok((int) $c->query("SELECT COUNT(*) FROM cart_plans WHERE unit_cents IS NULL AND owner_type IN ('user','listing')")->fetchColumn() === 0, 'the price at add is recorded for each plan and pack');
$ok(!$line($cart, 'personal_plus')['can']['qty'] && $line($cart, 'storage_50')['can']['qty'], 'quantity is offered on a pack only');

// ---- saved for later ----------------------------------------------------------------------------------------------------
$mic = (int) $c->query("SELECT id FROM qr_issued WHERE title = 'Open-mic night'")->fetchColumn();
CartLines::save($pdo, 1, $me, $o, 'code:' . $mic, true);
$cart = $L();
$ok(count($cart['saved']) === 1 && $cart['saved'][0]['name'] === 'Open-mic night' && $cart['count'] === 5, 'Save for later: the GO Code leaves the list and the count, into Saved for later');
$ok(count(QrIssue::cart($pdo, $o)['items']) === 2, 'a saved GO Code is out of the GO Codes checkout (QrIssue::cart)');
$pp = $line($cart, 'personal_plus');
CartLines::save($pdo, 1, $me, $o, $pp['key'], true);
$cart = $L();
$ok($line($cart, 'personal_plus') !== null && count($cart['saved']) === 2 && $cart['subtotal_cents'] === 1599 + 2 * 495, 'Save for later: a plan, out of the total: ' . $cart['subtotal_cents']);
$ok($line($cart, 'storage_50')['out'] && str_contains($line($cart, 'storage_50')['issue'], 'paid plan'), 'its pack, with no plan now, waits for a plan: said on its line, out of the total (CFO)');
$ok(!array_filter(CartPlans::groups($pdo, 1), fn ($g) => $g['plan'] === 'personal_plus'), 'a saved plan is out of what checkout pays (CartPlans::groups)');
CartPlans::add($pdo, 1, 'user', 1, 'personal_pro');
$throws(fn () => CartLines::save($pdo, 1, $me, $o, $pp['key'], false), 'Move to cart beside another plan of its kind is refused, with the way forward', 'Remove it first');
CartLines::remove($pdo, 1, $me, $o, $line($L(), 'personal_pro')['key']);
$c->exec("UPDATE cart_plans SET removed_at = '" . date('Y-m-d H:i:s', time() - 3600) . "' WHERE removed_at IS NOT NULL");   // removed an hour ago
CartLines::save($pdo, 1, $me, $o, $pp['key'], false);
CartLines::save($pdo, 1, $me, $o, 'code:' . $mic, false);
$ok($L()['count'] === 6 && !$L()['saved'], 'Move to cart: both back in the list');

// ---- a pack's quantity --------------------------------------------------------------------------------------------------
$pk = $line($L(), 'storage_50')['key'];
$ok(CartLines::qty($pdo, 1, $me, $pk, 3) === 3 && $line($L(), 'storage_50')['cents'] === 3 * 595, 'quantity +: three packs, priced three times');
$ok(CartLines::qty($pdo, 1, $me, $pk, 2) === 2 && $line($L(), 'storage_50')['qty'] === 2, 'quantity −: lowered to two (add only stacked before)');
$ok(CartLines::qty($pdo, 1, $me, $pk, 99) === 20, 'quantity caps at 20');
$throws(fn () => CartLines::qty($pdo, 1, $me, $pk, 0), 'quantity 0 is refused: Remove takes it out', 'Remove');
$throws(fn () => CartLines::qty($pdo, 1, $me, $pp['key'], 2), 'a plan has no quantity', 'pack');
CartLines::qty($pdo, 1, $me, $pk, 1);

// ---- remove with Undo ----------------------------------------------------------------------------------------------------
$wifi = (int) $c->query("SELECT id FROM qr_issued WHERE title = 'Patio Wi-Fi'")->fetchColumn();
$logo = QrIssue::logoPath($wifi); @mkdir(dirname($logo), 0777, true); file_put_contents($logo, 'logo');
$r = CartLines::remove($pdo, 1, $me, $o, 'code:' . $wifi);
$cart = $L();
$ok($r['name'] === 'Patio Wi-Fi' && $cart['undo']['key'] === 'code:' . $wifi && $cart['undo']['name'] === 'Patio Wi-Fi', 'Remove: "Patio Wi-Fi removed. Undo" (the newest removal)');
$ok($cart['count'] === 5 && is_file($logo), 'a removed GO Code is out of the list, its logo kept for the Undo');
CartLines::undo($pdo, 1, $me, $o, 'code:' . $wifi);
$ok($L()['count'] === 6 && ($L()['undo']['key'] ?? '') !== 'code:' . $wifi, 'Undo: the GO Code is back, as it was');
CartLines::remove($pdo, 1, $me, $o, 'code:' . $wifi);
$c->exec("UPDATE qr_issued SET removed_at = '" . date('Y-m-d H:i:s', time() - 90000) . "' WHERE id = $wifi");
$L();
$throws(fn () => CartLines::undo($pdo, 1, $me, $o, 'code:' . $wifi), 'after a day, Undo is refused with the way forward', 'Make it again');
$ok(is_file($logo), 'after a day, only the cart line goes: the logo stays the member\'s (R31; the CTO)');

CartLines::remove($pdo, 1, $me, $o, $pk);
$ok($line($L(), 'storage_50') === null && $L()['undo']['name'] === '+50 GB storage', 'Remove a pack: out of the list, "+50 GB storage removed. Undo"');
CartPlans::add($pdo, 1, 'user', 1, 'storage_50', 'month', 2);
$ok($line($L(), 'storage_50')['qty'] === 2, 'adding a removed pack again brings it back with the new quantity, not stacked on the old');
CartLines::remove($pdo, 1, $me, $o, $pp['key']);
CartPlans::add($pdo, 1, 'user', 1, 'personal_pro');
$throws(fn () => CartLines::undo($pdo, 1, $me, $o, $pp['key']), 'Undo of a plan once another of its kind was added: refused, said plainly', "can't come back");
CartLines::remove($pdo, 1, $me, $o, $line($L(), 'personal_pro')['key']);
CartPlans::add($pdo, 1, 'user', 1, 'personal_plus');
$pp = $line($L(), 'personal_plus');
$dom = $line($L(), 'domain_purchase');
CartLines::remove($pdo, 1, $me, $o, $dom['key']);
$ok($L()['undo']['name'] === 'samrivera-photos.com', 'Remove a domain: its name in the Undo line');
CartLines::undo($pdo, 1, $me, $o, $dom['key']);
$ok($line($L(), 'domain_purchase') !== null, 'Undo a domain: back in the list');
$c->exec("UPDATE cart_plans SET removed_at = '" . date('Y-m-d H:i:s', time() - 90000) . "' WHERE item = 'personal_pro'");
$L();
$ok((int) $c->query("SELECT COUNT(*) FROM cart_plans WHERE item = 'personal_pro'")->fetchColumn() === 0, 'after a day, a removed line is gone for good');
CartPlans::add($pdo, 1, 'user', 1, 'storage_50');   // stacks on the live pack, as before
$ok($line($L(), 'storage_50')['qty'] === 3, 'adding a pack that\'s in the cart still stacks (as before)');

// ---- the price at add -----------------------------------------------------------------------------------------------------
$c->exec("UPDATE cart_plans SET unit_cents = 495 WHERE item = 'storage_50'");
$l = $line($L(), 'storage_50');
$ok($l['issue'] === 'The price went from $4.95 to $5.95 a month since you added it.' && $l['was_cents'] === 3 * 495 && $l['cents'] === 3 * 595, 'the price at add: old → new on the line, and the total at today\'s price');
$ok($L()['issues'] >= 1, 'the cart counts its lines with something to say (#issues)');
CartLines::reprice($pdo, $l['key'], 595);
$ok($line($L(), 'storage_50')['issue'] === '', 'reprice (R1\'s move): today\'s price recorded, the line says nothing more');
$c->exec("UPDATE cart_plans SET unit_cents = NULL WHERE item = 'personal_plus'");
$ok($line($L(), 'personal_plus')['issue'] === '' && (int) $c->query("SELECT unit_cents FROM cart_plans WHERE item = 'personal_plus'")->fetchColumn() === 495, 'a line from before R3a-1 records today\'s price at its first read, with nothing said');

// ---- the domain re-check ----------------------------------------------------------------------------------------------------
$was = $L();
putenv('DOMAINS_MOCK_TAKEN=["samrivera-photos.com"]');
$c->exec("UPDATE cart_plans SET checked_at = NULL WHERE item = 'domain_purchase'");
$now = $L();
$l = $line($now, 'domain_purchase');
$ok(str_starts_with($l['issue'], 'Someone registered this domain while it was in your cart') && $l['out'] && $l['find'] === 'samrivera-photos', 'a name someone registered: said on its line, with Find another');
$ok($now['subtotal_cents'] === $was['subtotal_cents'] - 1599 && $now['count'] === $was['count'] - 1, 'it\'s out of the total and the count: ' . $was['subtotal_cents'] . ' → ' . $now['subtotal_cents']);
$g = array_values(array_filter(CartPlans::groups($pdo, 1), fn ($g) => $g['type'] === 'domain'));
$ok($g && $g[0]['due_now'] === 0, 'and out of what checkout pays for the domain group');
putenv('DOMAINS_MOCK_TAKEN=[]');
$ok($line($L(), 'domain_purchase')['out'], 'asked again only after 10 minutes (no call on every read)');
$c->exec("UPDATE cart_plans SET checked_at = '" . date('Y-m-d H:i:s', time() - 660) . "' WHERE item = 'domain_purchase'");
$ok(!$line($L(), 'domain_purchase')['out'], 'free again after 10 minutes: back in the total');
$ok(AccountDomains::stillFree($pdo, 'pine-cafe.com') === true, 'stillFree: one name asked (mock)');
// Name.com not answering: the line stays as it was, and it's not asked again on every read (R38; the CTO's 22752)
putenv('DOMAINS_MOCK_DOWN=1');
$ok(AccountDomains::stillFree($pdo, 'pine-cafe.com') === null, 'stillFree: no answer from Name.com is null, never a guess');
$c->exec("UPDATE cart_plans SET checked_at = NULL WHERE item = 'domain_purchase'");
$l = $line($L(), 'domain_purchase');
$at = $c->query("SELECT checked_at FROM cart_plans WHERE item = 'domain_purchase'")->fetchColumn();
$ok(!$l['out'] && $l['issue'] === '' && $at !== null, 'no answer: the line stays in the total as it was, and the try is stamped');
putenv('DOMAINS_MOCK_DOWN=');
putenv('DOMAINS_MOCK_TAKEN=["samrivera-photos.com"]');
$ok(!$line($L(), 'domain_purchase')['out'], 'a second read within 10 minutes makes no call (the name, now taken, isn\'t seen yet)');
putenv('DOMAINS_MOCK_TAKEN=[]');

// ---- the holder's wallet ----------------------------------------------------------------------------------------------------
$c->exec("INSERT INTO wallet_cards (owner_type, owner_id, card_ref, label, exp, is_default) VALUES ('user', 1, 'M-1', 'Visa ··0005', '2024-01', 1), ('user', 1, 'M-2', 'Visa ··4242', '" . date('Y', strtotime('+2 years')) . "-06', 0), ('listing', 1, 'M-3', 'Amex ··1001', '" . date('Y', strtotime('+2 years')) . "-06', 1)");
$w = CartLines::wallet($pdo, 1, $me);
$ok(count($w['cards']) === 2 && $w['cards'][0]['expired'] && $w['cards'][0]['default'] && !$w['cards'][1]['expired'], 'the wallet: the default listed, marked expired');
$ok($w['pick'] === 'wallet:' . $w['cards'][1]['id'] && $w['update'] !== '', 'an expired default is never picked first; Update goes to the wallet');
$ok(CartLines::wallet($pdo, 2, ['type' => 'listing', 'id' => 1])['cards'][0]['label'] === 'Amex ··1001', 'a business\'s wallet is its own, never the person\'s');
$ok(CartLines::wallet($pdo, 1, ['type' => 'listing', 'id' => 1])['cards'] === [], 'someone without its billing sees no wallet');

// ---- a business's cart apart from the person's ----------------------------------------------------------------------------
CartPlans::add($pdo, 2, 'listing', 1, 'core');
CartPlans::add($pdo, 2, 'listing', 1, 'storage_50');
$throws(fn () => CartLines::holder($pdo, 1, 'listing', 1), 'a business\'s cart is seen only by those allowed its billing (0055)', 'billing');
$biz = CartLines::lines($pdo, 2, CartLines::holder($pdo, 2, 'listing', 1));
$ok($biz['count'] === 2 && array_column($biz['lines'], 'item') === ['core', 'storage_50'] && $biz['subtotal_cents'] === 7995 + 595 && $biz['tax_note'] === '', 'the business\'s cart holds its own lines only, its own subtotal (one holder, 0154)');
$ok($L()['count'] === $was['count'], 'and the person\'s cart is unchanged by it');
$throws(fn () => CartLines::remove($pdo, 1, $me, $o, $biz['lines'][0]['key']), 'a line can\'t be changed from another holder\'s cart', 'this cart');
$bk = $biz['lines'][0]['key']; $cy = ['type' => 'user', 'id' => 2];   // the same person, in their own cart: the business's line isn't there
$throws(fn () => CartLines::remove($pdo, 2, $cy, null, $bk), 'from the person\'s own cart, the business\'s line can\'t be removed', 'this cart');
$throws(fn () => CartLines::save($pdo, 2, $cy, null, $bk, true), '… or saved for later', 'this cart');
$throws(fn () => CartLines::qty($pdo, 2, $cy, $bk, 3), '… or have its quantity changed', 'this cart');
$throws(fn () => CartLines::remove($pdo, 1, $me, $o, 'code:999'), 'an unknown line is refused', '');
$throws(fn () => CartLines::save($pdo, 1, $me, $o, 'drop table', true), 'a bad key is refused', 'cart');

// ---- Undo's day, checked at the call (not only by the purge) --------------------------------------------------------
$pk = $line($L(), 'storage_50')['key'];
CartLines::remove($pdo, 1, $me, $o, $pk);
$c->exec("UPDATE cart_plans SET removed_at = '" . date('Y-m-d H:i:s', time() - 90000) . "' WHERE item = 'storage_50' AND owner_type = 'user'");
$throws(fn () => CartLines::undo($pdo, 1, $me, $o, $pk), 'Undo after a day is refused at the call, before any purge', "can't come back");

// ---- a name someone registered is never paid for ----------------------------------------------------------------------
$c->exec("INSERT INTO users (email, display_name, email_verified_at) VALUES ('check+dee@traversence.test','Dee Gone',NOW())");
$c->exec("INSERT INTO domain_cart (user_id, owner_type, owner_id, kind, domain, price_cents, cost_cents, renew_cents, renew_cost_cents, who, created_at) VALUES (3, 'user', 3, 'purchase', 'dee-gone.com', 1599, 1099, 1599, 1099, '{}', NOW())");
$c->exec("INSERT INTO cart_plans (user_id, owner_type, owner_id, item, qty, cycle, created_at, checked_at, gone_why) VALUES (3, 'oneoff', " . (int) $c->lastInsertId() . ", 'domain_purchase', 1, 'year', NOW(), '" . date('Y-m-d H:i:s') . "', 'Someone registered this domain while it was in your cart, so it\'s not in your total.')");
$paid = CartPlans::pay($pdo, 3, ['tok-unused-123']);
$ok($paid === [] && (int) $c->query("SELECT COUNT(*) FROM cart_plans WHERE user_id = 3")->fetchColumn() === 1, 'checkout skips a name someone registered: not paid, still in the cart with its line');
$ok(CartPlans::tokensNeeded($pdo, 3) === 0, 'R3a-2a: a domain group whose names were all registered elsewhere needs no card token (tokensNeeded; the CTO\'s R3a-1 note)');

// ---- R3a-2a: which cart /qr/cart.php shows (app/ui/cart-page.php's tv_cart_new) --------------------------------------
if (is_file($root . '/app/ui/cart-page.php')) {
    require_once $root . '/app/lib/CartHold.php';
    require_once $root . '/app/ui/cart-page.php';
    $c->exec('CREATE TABLE IF NOT EXISTS test_records (id INT AUTO_INCREMENT PRIMARY KEY)');
    require_once $root . '/app/lib/TestAccounts.php';
    (new ReflectionProperty('TestAccounts', 'ready'))->setValue(null, null);   // read again now that test_records exists
    $look = function (string $l, ?array $who) use ($pdo) { $_GET = $l === '' ? [] : ['look' => $l]; $r = tv_cart_new($pdo, $who); $_GET = []; return $r; };
    $ok(CartHold::ON ? $look('', null) && $look('', ['id' => 1]) : !$look('', null) && !$look('', ['id' => 1]), CartHold::ON ? 'switched on (#58): a guest and a member get the new cart' : 'switched off: a guest and a member get the cart as it is today');
    $ok($look('new', null) && $look('new', ['id' => 1]), '?look=new shows the new cart');
    $c->exec('UPDATE users SET is_test = 1 WHERE id = 2');
    $ok($look('', ['id' => 2]) && !$look('classic', ['id' => 2]), 'a test account gets the new cart; ?look=classic is the checkout as it is today');
    CartHold::$testOn = true;
    $ok($look('', null) && $look('', ['id' => 1]) && !$look('classic', null), 'switched on: everyone gets the new cart');
    CartHold::$testOn = false;
}

// ---- nothing charged ------------------------------------------------------------------------------------------------------
$ok((int) $c->query('SELECT COUNT(*) FROM subscriptions')->fetchColumn() === 0 && (int) $c->query('SELECT COUNT(*) FROM subscription_charges')->fetchColumn() === 0
    && (int) $c->query('SELECT COUNT(*) FROM orders')->fetchColumn() === 0, 'nothing charged: no subscription, charge or order written');

// ---- R3a-2b: the stepped checkout (app/ui/cart-page.php) and Billing's "Billed to" (CartLines::billTo) ---------------------------
$ok(method_exists('CartLines', 'billTo'), 'Billing\'s "Billed to" is read by CartLines::billTo (R3a-2b)');
if (method_exists('CartLines', 'billTo')) {
    $me = ['type' => 'user', 'id' => 1];
    $ok(CartLines::billTo($pdo, 1, $me) === [], 'Billed to: an orders table without the billing columns fills nothing in (no error)');
    $c->exec("ALTER TABLE orders ADD COLUMN user_id INT NULL, ADD COLUMN bill_name VARCHAR(120) DEFAULT '', ADD COLUMN bill_street VARCHAR(160) DEFAULT '', ADD COLUMN bill_city VARCHAR(80) DEFAULT '', ADD COLUMN bill_state VARCHAR(40) DEFAULT '', ADD COLUMN bill_zip VARCHAR(12) DEFAULT ''");
    $ok(CartLines::billTo($pdo, 1, $me) === [], 'Billed to: nobody has an order yet, so the fields are asked');
    $c->exec("INSERT INTO orders (status, user_id, bill_name, bill_street, bill_city, bill_state, bill_zip) VALUES ('paid', 1, 'Ann Lee', '1 Old Rd', 'Pinetop', 'AZ', '85935'), ('paid', 1, 'Ann Lee', '120 W Deuce of Clubs', 'Show Low', 'AZ', '85901'), ('pending', 1, 'Ann Lee', '', '', '', ''), ('paid', 2, 'Cy Owner', '9 Elm', 'Heber', 'AZ', '85928')");
    $b = CartLines::billTo($pdo, 1, $me);
    $ok(($b['street'] ?? '') === '120 W Deuce of Clubs' && $b['city'] === 'Show Low' && $b['state'] === 'AZ' && $b['zip'] === '85901' && $b['name'] === 'Ann Lee', 'Billed to: the newest order that has an address (an order without one is passed over)');
    $ok(CartLines::billTo($pdo, 2, ['type' => 'user', 'id' => 2])['city'] === 'Heber', 'Billed to: each person their own');
    $ok(CartLines::billTo($pdo, 2, ['type' => 'listing', 'id' => 1]) === [], 'Billed to: a business\'s cart fills nothing in (its address is R3c\'s)');
    $ok(CartLines::billTo($pdo, 0, $me) === [], 'Billed to: a guest has none');
    $c->exec('DELETE FROM orders');   // nothing else here writes an order
}
$page = is_file($root . '/app/ui/cart-page.php') ? (string) file_get_contents($root . '/app/ui/cart-page.php') : '';
$ok(str_contains($page, 'tvc-s-billing'), 'the cart page carries its stepped checkout (R3a-2b)');
if (str_contains($page, 'tvc-s-billing')) {
    preg_match_all('/\bid="(tvc-[a-z0-9-]+)"/', $page, $m);
    $dup = array_keys(array_filter(array_count_values($m[1]), fn ($n) => $n > 1));
    $ok(!$dup, 'the checkout page: every id once (an icon named like a section hid it): ' . implode(', ', $dup));
    $ok(!preg_match('/id="tvc-codem"[^>]*data-tv-status/', $page), 'the promo line is the page\'s own, not a data-tv-status line (tv-ask.js replaced it at load and paint() threw)');
    foreach (['customer', 'billing', 'shipping', 'review', 'done'] as $st) $ok(str_contains($page, 'id="tvc-s-' . $st . '"'), 'the checkout has its ' . $st . ' step');
    $ok(!str_contains($page, "look=classic' + (biz ? '' : codes"), 'Check out opens the stepped checkout, not today\'s page');
    $ok(str_contains($page, "aria-disabled=\"true\" title=\"' + esc(LATER)") && str_contains($page, 'pay on today\u2019s checkout'), 'a member\'s Place order is greyed with its reason (R3b), with today\'s checkout as the way forward');
    $ok(!preg_match('/<form\b/i', $page) && str_contains($page, 'Go.tokenize('), 'the card fields are no form: the card goes to Intuit as a one-time token');
}

$adm->exec('DROP DATABASE IF EXISTS cartlines_test');
echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
