<?php
// tools/trvgo-tests/offers.php <root> — support #322 C2e (Jason's move 656 (c); planning Go, support move 1099): one of our own GO Codes
// offered to an account for payment (app/lib/OwnCodeOffers.php, CartHoldOwnCode.php, OwnCodes::sell, the drawer in app/admin/tools.php,
// website/qr/offer.php). <root> holds app/ and website/ (the live mirror with the release laid over it); <root>/app is taken too (donewhen.py).
// No real money (R29): QuickBooks in sandbox mode against tools/cart-tests/qb-hold-standin.php on 127.0.0.1 (QB_TEST_API), which reaches
// nobody; a MariaDB test database (DB_HOST, DB_USERNAME, DB_PASSWORD: tv/tv on 127.0.0.1, as the cart tests). Covers: the offer (each
// kind, its bounds, one open per code, Assign refused while open), the page's account check, No thanks with Undo, Withdraw, the cart
// (quote, the tax, place → capture → the code moves in fulfil with its ledger row; a sale has no Undo), a void and a time-out leave it ours,
// an expired, withdrawn or declined line refused before any hold, the tick recording expiries, the plan kind, a business's offer.
declare(strict_types=1);
$root = rtrim((string) ($argv[1] ?? ''), '/'); if (str_ends_with($root, '/app')) $root = substr($root, 0, -4);
if (!is_file($root . '/app/lib/OwnCodeOffers.php')) { fwrite(STDERR, "usage: php offers.php <root>\n"); exit(2); }
$pass = 0; $fail = 0;
$t = function (string $n, bool $ok, $got = null) use (&$pass, &$fail) { if ($ok) { $pass++; echo "  ok  $n\n"; } else { $fail++; echo "FAIL  $n" . ($got !== null ? ' - ' . mb_substr(is_string($got) ? $got : json_encode($got), 0, 400) : '') . "\n"; } };
$thrown = function (callable $f): string { try { $f(); return ''; } catch (Throwable $e) { return $e->getMessage(); } };

// ---- the stand-in and the database ----------------------------------------------------------------------------------------------------
$tmp = sys_get_temp_dir() . '/ownoffers-' . getmypid(); @mkdir($tmp);
$log = $tmp . '/requests.log'; $stateF = $tmp . '/state.json'; @unlink($log); @unlink($stateF); touch($log);
$port = 21000 + getmypid() % 1000;
$proc = proc_open([PHP_BINARY, '-S', '127.0.0.1:' . $port, __DIR__ . '/../cart-tests/qb-hold-standin.php'], [1 => ['file', $tmp . '/server.out', 'a'], 2 => ['file', $tmp . '/server.out', 'a']], $pipes, null, ['QBP_LOG' => $log, 'QBP_STATE' => $stateF]);
for ($i = 0; $i < 50 && !@fsockopen('127.0.0.1', $port); $i++) usleep(100000);
register_shutdown_function(function () use ($proc) { proc_terminate($proc); });
$reqs = fn () => array_values(array_filter(array_map(fn ($l) => json_decode($l, true), file($log, FILE_IGNORE_NEW_LINES) ?: [])));
$state = fn () => json_decode((string) @file_get_contents($stateF), true) ?: [];
$setState = function (array $v) use ($stateF, $state) { file_put_contents($stateF, json_encode($v + $state())); };

$host = getenv('DB_HOST') ?: '127.0.0.1'; $user = getenv('DB_USERNAME') ?: 'tv'; $pw = getenv('DB_PASSWORD') ?: 'tv';
$adm = new PDO("mysql:host=$host", $user, $pw, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$adm->exec('DROP DATABASE IF EXISTS own_offers_test'); $adm->exec('CREATE DATABASE own_offers_test');
foreach (['DB_HOST' => $host, 'DB_DATABASE' => 'own_offers_test', 'DB_USERNAME' => $user, 'DB_PASSWORD' => $pw, 'APP_SECRET' => 'cart-hold-test', 'QB_ENV' => '',
    'QB_SANDBOX_CLIENT_ID' => 'sandbox-id', 'QB_SANDBOX_CLIENT_SECRET' => 'sandbox-secret', 'QB_CLIENT_ID' => 'prod-id', 'QB_CLIENT_SECRET' => 'prod-secret',
    'QB_TEST_API' => 'http://127.0.0.1:' . $port,
    'DOMAINS_MODE' => 'mock', 'DOMAIN_SALES_MODE' => 'mock', 'SES_MODE' => 'off', 'MAIL_MODE' => 'log', 'SMTP_HOST' => ''] as $k => $v) { putenv("$k=$v"); $_ENV[$k] = $v; }   // no Name.com, no mail (the CTO, move 23440)
require_once $root . '/app/lib/Database.php';
require_once $root . '/app/lib/CartMove.php';
require_once $root . '/app/lib/QrIssue.php';
$pdo = Database::connection();
foreach ([
    "CREATE TABLE qb_connection (id INT PRIMARY KEY, env VARCHAR(20) NOT NULL DEFAULT '', realm_id VARCHAR(255), access_token TEXT, refresh_token TEXT, access_until DATETIME, refresh_until DATETIME, connected_by INT NULL, company_name VARCHAR(255) NULL, item_id VARCHAR(40) NULL, scopes VARCHAR(255) NULL)",
    "CREATE TABLE qb_settings (name VARCHAR(40) PRIMARY KEY, value VARCHAR(255), updated_by INT NULL)",
    "CREATE TABLE service_issues (id INT AUTO_INCREMENT PRIMARY KEY, host VARCHAR(255), caller VARCHAR(20), state VARCHAR(10), kind VARCHAR(20), service VARCHAR(40) NULL, hold_until DATETIME NULL, probe_url VARCHAR(255) NULL, next_probe_at DATETIME NULL, probe_every_min INT NULL, probe_agent VARCHAR(20) NULL, first_at DATETIME NULL)",
    "CREATE TABLE users (id INT PRIMARY KEY, email VARCHAR(160), display_name VARCHAR(120), is_test TINYINT DEFAULT 0, is_suspended TINYINT DEFAULT 0, deleted_at DATETIME NULL, email_verified_at DATETIME NULL)",
    "CREATE TABLE test_records (id INT PRIMARY KEY)",
    "CREATE TABLE entities (id INT PRIMARY KEY, name VARCHAR(120), owner_user_id INT, plan_tier VARCHAR(20) DEFAULT 'free')",
    "CREATE TABLE listing_access (entity_id INT, user_id INT, access_level VARCHAR(20))",
    "CREATE TABLE subscriptions (id INT AUTO_INCREMENT PRIMARY KEY, owner_type VARCHAR(10), owner_id INT, plan VARCHAR(30), cycle VARCHAR(10), status VARCHAR(20), card_id VARCHAR(60) DEFAULT '', card_label VARCHAR(60) DEFAULT '')",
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
// stand-ins: the support door (a failure's ticket; the cart's own failure paths, which load the real one, aren't reached: its email is stubbed), Access, the site's messages
final class SupportIntake { public static array $got = []; public static function receive(string $s, array $p, ?PDO $pdo = null): array { self::$got[] = $p; return ['id' => count(self::$got)]; } public static function noGo(PDO $pdo, string $w, string $n): void { self::$got[] = ['nogo' => $w]; } }
final class Access { public static function can(string $rule, array $def): array { return [true, '']; } }
final class Notify { public static array $sent = []; public static function send(PDO $pdo, string $kind, array $to, array $about, array $words): int { self::$sent[] = compact('kind', 'to'); return 1; } }
foreach ([
    "CREATE TABLE short_codes (id INT AUTO_INCREMENT PRIMARY KEY, code VARCHAR(16) NOT NULL, word VARCHAR(40) NULL, kind VARCHAR(10) NOT NULL DEFAULT 'url', target VARCHAR(2048) NOT NULL DEFAULT '', target_key CHAR(40) NULL,
       payload TEXT NULL, title VARCHAR(120) NOT NULL DEFAULT '', style VARCHAR(255) NULL, owner_user_id INT NULL, entity_id INT NULL, dynamic TINYINT NOT NULL DEFAULT 0, active TINYINT NOT NULL DEFAULT 1,
       off_reason VARCHAR(200) NOT NULL DEFAULT '', scans INT UNSIGNED NOT NULL DEFAULT 0, last_scan_at DATETIME NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, UNIQUE KEY code (code), UNIQUE KEY word (word), UNIQUE KEY target_key (target_key))",
    "CREATE TABLE short_scans (code_id INT NOT NULL, day DATE NOT NULL, device VARCHAR(10) NOT NULL, n INT NOT NULL DEFAULT 0, qr INT NULL, typed INT NULL, PRIMARY KEY (code_id, day, device))",
    "CREATE TABLE storefronts (id INT AUTO_INCREMENT PRIMARY KEY, entity_id INT NOT NULL, slug VARCHAR(40) NOT NULL)",
    "CREATE TABLE staff_accounts (user_id INT, status VARCHAR(10))",
    "CREATE TABLE member_plans (user_id INT, product VARCHAR(10), status VARCHAR(10))",
] as $q) $pdo->exec($q);
$seal = Closure::bind(fn (string $s) => self::seal($s), null, QuickBooksPay::class);
foreach ([[1, 'production', 'PROD-TOKEN'], [2, 'sandbox', 'SANDBOX-TOKEN']] as [$id, $env, $tok])
    $pdo->prepare('INSERT INTO qb_connection VALUES (?, ?, ?, ?, ?, ?, ?, NULL, ?, NULL, ?)')->execute([$id, $env, '9130000000' . $id, $seal($tok), $seal('refresh-' . $tok),
        gmdate('Y-m-d H:i:s', time() + 3000), date('Y-m-d H:i:s', strtotime('+90 days')), $env . ' company', 'com.intuit.quickbooks.accounting com.intuit.quickbooks.payment']);
$pdo->exec("INSERT INTO users (id, email, display_name, is_test) VALUES (5, 'ops@staff.traversence.invalid', 'Ops', 0), (7, 'pat@example.com', 'Pat', 0), (8, 'sam@example.com', 'Sam', 0)");
$pdo->exec("INSERT INTO staff_accounts VALUES (5, 'active')");
$pdo->exec("INSERT INTO entities (id, name, owner_user_id, plan_tier) VALUES (40, 'Brew House', 7, 'free'), (41, 'Core Cafe', 8, 'core')");
QuickBooksPay::useEnv('sandbox');
CartHold::$testOn = true;
putenv('SITE_HOSTS=traversence.com,www.traversence.com');
$mig = 'app/migrations/2027-04-01_cart_lines.sql';
$sql = is_file($root . '/' . $mig) ? file_get_contents($root . '/' . $mig) : (string) @file_get_contents(__DIR__ . '/../cart-tests/2027-04-01_cart_lines.sql');
$mc = new PDO("mysql:host=$host;dbname=own_offers_test", $user, $pw, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
foreach (array_filter(array_map('trim', preg_split('/;\s*$/m', (string) preg_replace('/^--.*$/m', '', $sql)))) as $q) { $st = $mc->query($q); if ($st) $st->closeCursor(); }
foreach (["ALTER TABLE subscriptions ADD price_cents INT DEFAULT 0", "ALTER TABLE subscriptions ADD current_period_end DATETIME NULL", "ALTER TABLE subscriptions ADD trial_until DATETIME NULL",
    "CREATE TABLE subscription_addons (id INT AUTO_INCREMENT PRIMARY KEY, sub_id INT, addon VARCHAR(30), qty INT, month_cents INT, remove_at_end TINYINT DEFAULT 0)",
    "CREATE TABLE account_domains (id INT AUTO_INCREMENT PRIMARY KEY, domain VARCHAR(190), status VARCHAR(20), owner_type VARCHAR(10), owner_id INT)",
    "CREATE TABLE wallet_cards (id INT AUTO_INCREMENT PRIMARY KEY, owner_type VARCHAR(10), owner_id INT, card_ref VARCHAR(80), label VARCHAR(60), exp VARCHAR(7), is_default TINYINT DEFAULT 0, env VARCHAR(12) DEFAULT '', removed_at DATETIME NULL)",
    "CREATE TABLE wallet_assignments (id INT AUTO_INCREMENT PRIMARY KEY, card_id INT, item_type VARCHAR(20), item_id INT, ended_at DATETIME NULL)"] as $q) { try { $pdo->exec($q); } catch (Throwable) {} }
require_once $root . '/app/lib/CartCheckout.php';
require_once $root . '/app/lib/OwnCodes.php';
$t('the cart is set up (CartLines::ready) and the offer\'s adapter registered itself', CartLines::ready($pdo) && CartHold::has('own_code_offer'));

// a held kind that keeps an order open (so a void and a time-out can be tested with an offer in the same order)
final class PendingHeld implements CartHoldAdapter
{
    public function held(): bool { return true; }
    public function price(PDO $pdo, array $line, array $holder): array { return ['cents' => (int) $line['cents'], 'note' => '', 'waits' => '', 'taxable' => false]; }
    public function confirm(PDO $pdo, array $item, array $hold): array { return ['state' => 'pending', 'why' => '']; }
    public function status(PDO $pdo, array $item, array $hold): array { return ['state' => 'pending', 'why' => '']; }
    public function cancel(PDO $pdo, array $item, array $hold): void {}
    public function fulfil(PDO $pdo, array $item, array $hold): void {}
}
CartHold::adapt('domain_purchase', new PendingHeld());
$dom = function (string $name, int $cents) use ($pdo): int {
    $pdo->prepare("INSERT INTO domain_cart (user_id, owner_type, owner_id, kind, domain, price_cents, who, created_at) VALUES (7, 'user', 7, 'purchase', ?, ?, '{}', NOW())")->execute([$name, $cents]);
    $id = (int) $pdo->lastInsertId();
    $pdo->prepare("INSERT INTO cart_plans (user_id, owner_type, owner_id, item, qty, cycle, created_at, checked_at) VALUES (7, 'oneoff', ?, 'domain_purchase', 1, 'year', NOW(), NOW())")->execute([$id]);
    return $id;
};
require_once $root . '/app/lib/CartHoldEmails.php';
CartHoldEmails::$send = fn ($to, $subject, $text, $name, $html) => 'sent';   // the order's own email (the cart's), not sent
$mails = []; OwnCodeOffers::$send = function ($to, $subject, $text, $name, $html) use (&$mails) { $mails[] = compact('to', 'subject', 'text', 'html'); return 'sent'; };
$U = ['type' => 'user', 'id' => 7]; $O = ['uid' => 7, 'guest' => ''];
$W = ['token' => 'tok-of-1']; $Bm = ['name' => 'Pat', 'street' => '1 Main St', 'city' => 'Flagstaff', 'state' => 'AZ', 'zip' => '86001'];
$k = 0; $key = function () use (&$k) { return 'offer' . str_pad((string) ++$k, 6, '0', STR_PAD_LEFT); };
$sentQ = function (array $q): array { $o = []; foreach ($q['lines'] as $l) if ($l['why'] === '' && $l['waits'] === '') $o[$l['key']] = $l['cents']; return $o; };
$charges = fn () => count(array_filter($reqs(), fn ($r) => preg_match('#/payments/charges$#', $r['path'])));
$code = fn (string $word) => OwnCodes::create($pdo, 5, 'https://example.com/' . $word, 'Spring ' . $word, 'brand', $word);
$row = function (int $id) use ($pdo) { $st = $pdo->prepare('SELECT * FROM short_codes WHERE id = ?'); $st->execute([$id]); return $st->fetch(PDO::FETCH_ASSOC); };
$events = fn (int $id) => array_column(OwnCodeLedger::rows($pdo, $id), 'event');
$last = function (int $id) use ($events) { $e = $events($id); return $e ? $e[count($e) - 1] : ''; };
$line = fn (array $q) => array_values(array_filter($q['lines'], fn ($l) => $l['kind'] === 'own_code_offer'))[0] ?? [];
$today = OwnCodeOffers::today();

echo "Staff offer one of ours (market/codes.assign)\n";
$a = $code('spring-fair');
$t('the CFO\'s constants (move 1100): $4.95 to $500, 14 days by default, 1 to 60, taxed on the GO Code product, no comp', OwnCodeOffers::OFFER_MIN_CENTS === 495 && OwnCodeOffers::OFFER_MAX_CENTS === 50000 && OwnCodeOffers::OFFER_DAYS_DEFAULT === 14 && OwnCodeOffers::OFFER_DAYS_MIN === 1 && OwnCodeOffers::OFFER_DAYS_MAX === 60 && OwnCodeOffers::OFFER_TAXABLE === true && OwnCodeOffers::OFFER_QB_PRODUCT === 'GO Code' && OwnCodeOffers::OFFER_COMP === false);
$t('$4.95 is the floor: a cent under it is refused, nothing recorded', str_contains($thrown(fn () => OwnCodeOffers::make($pdo, 5, $a['id'], 'pat@example.com', 'once', '4.94', '', 'Chamber fair')), 'from $4.95 to $500.00') && !OwnCodeLedger::rows($pdo, $a['id']));
$t('a price typed with words is refused with what to type', str_contains($thrown(fn () => OwnCodeOffers::make($pdo, 5, $a['id'], 'pat@example.com', 'once', 'ten', '', 'x')), 'like 25'));
$t('no reason: refused', str_contains($thrown(fn () => OwnCodeOffers::make($pdo, 5, $a['id'], 'pat@example.com', 'once', '25', '', ' ')), 'Say why'));
$t('a staff login: refused (our codes stay ours)', str_contains($thrown(fn () => OwnCodeOffers::make($pdo, 5, $a['id'], 'ops@staff.traversence.invalid', 'once', '25', '', 'x')), 'staff login'));
$t('a last day past MAX_DAYS: refused', str_contains($thrown(fn () => OwnCodeOffers::make($pdo, 5, $a['id'], 'pat@example.com', 'once', '25', gmdate('Y-m-d', strtotime($today . ' +' . (OwnCodeOffers::OFFER_DAYS_MAX + 1) . ' days')), 'x')), 'at most ' . OwnCodeOffers::OFFER_DAYS_MAX));
$t('a last day of today (under the 1-day minimum): refused', str_contains($thrown(fn () => OwnCodeOffers::make($pdo, 5, $a['id'], 'pat@example.com', 'once', '25', $today, 'x')), 'at least 1 day'));
$t('the plan kind is greyed as coming (CFO move 1100 (3)): refused, nothing recorded', str_contains($thrown(fn () => OwnCodeOffers::make($pdo, 5, $a['id'], 'pat@example.com', 'plan', '', '', 'x')), 'Coming') && OwnCodeOffers::KINDS['plan'][2] !== '' && !OwnCodeLedger::rows($pdo, $a['id']));
$r = OwnCodeOffers::make($pdo, 5, $a['id'], 'pat@example.com', 'once', '25', '', 'Asked at the Chamber fair');
$of = OwnCodeOffers::get($pdo, $r['id']);
$t('the offer is a ledger row: once, $25.00, its last day ' . OwnCodeOffers::OFFER_DAYS_DEFAULT . ' days ahead by default, by the staff login', $of && $of['how'] === 'once' && (int) $of['list_cents'] === 2500 && $of['ends_on'] === gmdate('Y-m-d', strtotime($today . ' +' . OwnCodeOffers::OFFER_DAYS_DEFAULT . ' days')) && (int) $of['by_uid'] === 5 && (int) $of['user_id'] === 7, $of);
$t('…and the code stays ours (no owner) while it\'s offered', $row($a['id'])['owner_user_id'] === null && OwnCodes::is($row($a['id']), $pdo));
$m = $mails[0] ?? [];
$t('the email: to the member, naming the code, the price and the last day, with the offer\'s page; nothing charged unless they check out', ($m['to'] ?? '') === 'pat@example.com' && $m['subject'] === 'Traversence is offering you trvgo.us/spring-fair' && str_contains($m['text'], '$25.00 once') && str_contains($m['text'], $of['ends_on']) && str_contains($m['text'], '/qr/offer.php?o=' . $r['id']) && str_contains($m['text'], 'Nothing is charged unless you check out') && str_contains($m['text'], 'changing where it opens needs the QR plan') && str_contains($r['told'], 'Emailed to pat@example.com'), $m);
$t('one open offer per code: a second is refused with the first\'s words', str_contains($thrown(fn () => OwnCodeOffers::make($pdo, 5, $a['id'], 'sam@example.com', 'once', '30', '', 'x')), 'It\'s offered to pat@example.com'));
$t('Assign is refused while it\'s offered (withdraw first)', str_contains($thrown(fn () => OwnCodes::assign($pdo, 5, $a['id'], 'sam@example.com', 'gift')), 'Withdraw the offer'));
$t('Assign\'s "offered for a price" is never a free path: refused there with where to go', str_contains($thrown(fn () => OwnCodes::assign($pdo, 5, $code('other-one')['id'], 'sam@example.com', 'x', 'offer')), 'Offer it for a price'));

echo "The offer's page: only its account (condition 4, R26)\n";
$v = OwnCodeOffers::view($pdo, 8, $r['id']);
$t('another account: told to sign in with the right one or ask our team, and nothing about the code', !$v['ok'] && str_contains($v['why'], 'support@traversence.com') && !str_contains(json_encode($v), 'trvgo') && !str_contains(json_encode($v), '25') && count($v) === 2, $v);
$t('an offer that isn\'t there reads the same (nothing to learn by trying numbers)', OwnCodeOffers::view($pdo, 8, 999999) == $v);
$v = OwnCodeOffers::view($pdo, 7, $r['id']);
$t('its account: the code, where it opens, the price, the last day, Add to cart and No thanks', $v['ok'] && $v['code'] === 'trvgo.us/spring-fair' && $v['price'] === '$25.00 once' && $v['ends'] === $of['ends_on'] && $v['state'] === 'offered' && $v['can'] === ['add' => true, 'decline' => true, 'undo' => false], $v);
$pg = (string) file_get_contents($root . '/website/qr/offer.php');
preg_match('/elseif \(!\$v\[\'ok\'\]\): \?>(.*?)<\?php else: \?>/s', $pg, $mm);
$t('the page\'s other-account branch prints only the why (no code, price or link to it), with Ask our team', isset($mm[1]) && substr_count($mm[1], '<?=') === 2 && str_contains($mm[1], "\$v['why']") && str_contains($mm[1], 'Ask our team') && !str_contains($mm[1], "\$v['code']"));
$t('the page: POSTs carry the session\'s token (hash_equals), no alert/confirm/prompt (R24)', str_contains($pg, "hash_equals(\$csrf, (string) (\$_POST['csrf']") && !preg_match('/(?<![\w.])(alert|confirm|prompt)\(/', $pg));

echo "No thanks, with Undo\n";
OwnCodeOffers::decline($pdo, 7, $r['id']);
$t('No thanks: declined, recorded', OwnCodeOffers::state($pdo, $of) === 'declined' && $last($a['id']) === 'declined' && OwnCodeOffers::open($pdo, $a['id']) === null);
$t('…another account can\'t say it for them', str_contains($thrown(fn () => OwnCodeOffers::decline($pdo, 8, $r['id'])), 'isn\'t for this account'));
$t('…its page offers Undo', OwnCodeOffers::view($pdo, 7, $r['id'])['can']['undo'] === true);
OwnCodeOffers::undecline($pdo, 7, $r['id']);
$t('Undo: offered again (a reversal row; the declined row unchanged)', OwnCodeOffers::state($pdo, $of) === 'offered' && array_slice($events($a['id']), -2) === ['declined', 'reversal']);

echo "The cart: Add to cart, Review, Place order, the capture, the code moves in fulfil\n";
$to = OwnCodeOffers::addToCart($pdo, 7, $r['id']);
$q = CartCheckout::quote($pdo, 7, $U, $O); $l = $line($q);
$t('Add to cart: one line, $25.00, taxed as a GO Code (the CFO\'s TAXABLE), with the code and its last day in its note', $to === '/qr/cart.php' && ($l['cents'] ?? 0) === 2500 && $l['why'] === '' && $q['taxed'] === OwnCodeOffers::OFFER_TAXABLE && str_contains($l['note'], 'trvgo.us/spring-fair') && str_contains($l['note'], $of['ends_on']), $q);
OwnCodeOffers::addToCart($pdo, 7, $r['id']);
$t('Add to cart again: still one line', (int) $pdo->query("SELECT COUNT(*) FROM cart_plans WHERE item = 'own_code_offer'")->fetchColumn() === 1);
$cl = CartLines::lines($pdo, 7, $U, $O);
$t('the cart page lists it under the person, named by its code', count(array_filter($cl['lines'], fn ($x) => $x['name'] === 'GO Code trvgo.us/spring-fair' && $x['cents'] === 2500)) === 1, $cl);
$t('…and not in a business\'s cart', !array_filter(CartLines::lines($pdo, 7, ['type' => 'listing', 'id' => 40], null)['lines'], fn ($x) => str_contains($x['name'], 'spring-fair')));
$c0 = $charges();
$p = CartCheckout::place($pdo, 7, $U, $O, $sentQ($q), null, $W, $Bm, $key());
$t('the first press: the order\'s own tax to show, nothing held', ($p['result'] ?? '') === 'tax' && $p['tax_cents'] > 0 && $charges() === $c0, $p);
$p = CartCheckout::place($pdo, 7, $U, $O, $sentQ($q), (int) $p['tax_cents'], $W, $Bm, $key());
$hid = (int) ($p['id'] ?? 0);
$v = CartCheckout::view($pdo, 7, $hid);
$t('placed and captured once ($25.00 and its tax), through the stand-in only', $hid > 0 && $v['state'] === 'captured' && $v['captured_cents'] > 2500 && $charges() === $c0 + 1, $v);
$hid1 = $hid;
$c = $row($a['id']);
$g = OwnCodeLedger::openGrant($pdo, $a['id']);
$t('fulfil moved it: Pat owns it, dynamic, and it isn\'t ours any more', (int) $c['owner_user_id'] === 7 && (int) $c['dynamic'] === 1 && !OwnCodes::is($c, $pdo));
$t('…with the ledger\'s sale row: a grant, how offer, refers the offer, the order and the amount in its memo, no comp', $g && $g['how'] === 'offer' && (int) $g['refers'] === $r['id'] && (int) $g['list_cents'] === 0 && str_contains($g['memo'], 'order #' . (int) CartHold::get($pdo, $hid)['order_id'] . ',') && str_contains($g['memo'], '$25.00 once') && str_contains($g['memo'], 'revenue when the order is captured'), $g);
$sale = array_values(array_filter(OwnCodeLedger::rows($pdo, $a['id']), fn ($x) => $x['event'] === 'sale'))[0] ?? null; $sd = $sale ? json_decode((string) $sale['detail'], true) : [];
$it0 = CartHold::items($pdo, $hid)[0] ?? [];
$t('…and its sale row (CFO move 1100 (3)): refers the grant, the order, net $25.00, its tax and when it was captured', $sale && (int) $sale['refers'] === (int) $g['id'] && (int) $sd['order_id'] === (int) CartHold::get($pdo, $hid)['order_id'] && (int) $sd['net_cents'] === 2500 && (int) $sd['tax_cents'] === (int) ($it0['tax_cents'] ?? -1) && $sd['captured_at'] !== '', $sale);
$t('the order\'s line went to QuickBooks as a taxable GO Code', (int) ($it0['taxable'] ?? 0) === 1 && (int) ($it0['tax_cents'] ?? 0) > 0, $it0);
$all = json_encode($reqs());
$t('the invoice line is the GO Code product (CFO move 1125): CartHold carries the adapter\'s item on the order\'s line, and no "Own code offer" item is ever asked for or made in QuickBooks', ((json_decode((string) ($it0['data'] ?? ''), true) ?: [])['qb_item'] ?? '') === 'GO Code' && !str_contains($all, 'Own code offer') && !str_contains($all, 'own code offer') && str_contains($all, 'GO Code'), $it0);
$t('0094 from day one: Pat, with no QR plan, can\'t change where it opens (ShortCodes::canRoute)', !ShortCodes::canRoute($pdo, 7, $row($a['id'])));
$t('the offer reads paid; its cart line is gone', OwnCodeOffers::state($pdo, $of) === 'paid' && (int) $pdo->query("SELECT COUNT(*) FROM cart_plans WHERE item = 'own_code_offer'")->fetchColumn() === 0);
$t('a sale has no Undo (R23, 0178): unassign refused with where a refund goes', str_contains($thrown(fn () => OwnCodes::unassign($pdo, 5, $a['id'])), 'no Undo here') && (int) $row($a['id'])['owner_user_id'] === 7);
$sl = OwnCodeOffers::staffLine($pdo, $a['id']);
$t('the drawer says Sold, with the order\'s admin page', $sl && str_starts_with($sl[0], 'Sold to pat@example.com') && str_starts_with($sl[1], '/admin/order.php?id='), $sl);
$t('fulfil twice (the sweep\'s retry): once only', OwnCodes::sell($pdo, $r['id'], 1, 2500) === 'pat@example.com' && count(array_filter($events($a['id']), fn ($e) => $e === 'grant')) === 1);
$it = array_column(CartCheckout::view($pdo, 7, $hid)['items'], null, 'kind');
$t('the order page links it to the person\'s GO Codes', ($it['code']['link'] ?? '') === '/qr/', $it);

echo "A void and a time-out leave it ours and the offer open\n";
$b = $code('summer-fair'); $rb = OwnCodeOffers::make($pdo, 5, $b['id'], 'pat@example.com', 'once', '40', '', 'Summer promo');
OwnCodeOffers::addToCart($pdo, 7, $rb['id']); $d1 = $dom('patsfair.com', 1500);
$q = CartCheckout::quote($pdo, 7, $U, $O);
$hid = (int) (CartCheckout::place($pdo, 7, $U, $O, $sentQ($q), 0, ['token' => 'tok-of-2'], $Bm, $key())['id'] ?? 0);
if ($hid === 0) { $p = CartCheckout::place($pdo, 7, $U, $O, $sentQ($q), null, ['token' => 'tok-of-2'], $Bm, $key()); $hid = (int) (CartCheckout::place($pdo, 7, $U, $O, $sentQ($q), (int) ($p['tax_cents'] ?? 0), ['token' => 'tok-of-2'], $Bm, $key())['id'] ?? 0); }
$t('an order with it is open (the domain still confirming)', $hid > 0 && CartCheckout::view($pdo, 7, $hid)['open']);
$t('Withdraw is refused while that order is going through', str_contains($thrown(fn () => OwnCodeOffers::withdraw($pdo, 5, $b['id'])), 'going through right now'));
$t('No thanks too', str_contains($thrown(fn () => OwnCodeOffers::decline($pdo, 7, $rb['id'])), 'going through'));
CartHold::cancel($pdo, 7, $hid);
$t('cancelled (voided): the code is still ours, the offer still open, its line still in the cart', CartCheckout::view($pdo, 7, $hid)['state'] === 'voided' && $row($b['id'])['owner_user_id'] === null && OwnCodeOffers::open($pdo, $b['id']) !== null && $line(CartCheckout::quote($pdo, 7, $U, $O)));
$q = CartCheckout::quote($pdo, 7, $U, $O);
$p = CartCheckout::place($pdo, 7, $U, $O, $sentQ($q), null, ['token' => 'tok-of-3'], $Bm, $key());
$hid = (int) ($p['id'] ?? 0) ?: (int) (CartCheckout::place($pdo, 7, $U, $O, $sentQ($q), (int) ($p['tax_cents'] ?? 0), ['token' => 'tok-of-3'], $Bm, $key())['id'] ?? 0);
CartHold::$now = time() + 601; CartHold::step($pdo, $hid); CartHold::$now = null;
$t('timed out: nothing captured, the code still ours, the offer still open', CartCheckout::view($pdo, 7, $hid)['state'] === 'timed_out' && CartCheckout::view($pdo, 7, $hid)['captured_cents'] === 0 && $row($b['id'])['owner_user_id'] === null && OwnCodeOffers::open($pdo, $b['id']) !== null);
$pdo->exec("DELETE FROM cart_plans WHERE item = 'domain_purchase'");

echo "Withdrawn, declined or expired: refused before any hold (condition 3)\n";
$t('Withdraw (staff): recorded, nothing charged', str_contains(OwnCodeOffers::withdraw($pdo, 5, $b['id']), 'pat@example.com') && $last($b['id']) === 'withdrawn' && OwnCodeOffers::open($pdo, $b['id']) === null);
$q = CartCheckout::quote($pdo, 7, $U, $O); $l = $line($q);
$t('its line stays in the cart with why, out of the total', str_contains($l['why'] ?? '', 'withdrew') && $q['subtotal_cents'] === 0, $q);
$c0 = $charges(); $n0 = (int) $pdo->query('SELECT COUNT(*) FROM cart_holds')->fetchColumn();
$x = $thrown(fn () => CartCheckout::place($pdo, 7, $U, $O, [$l['key'] => 4000], 0, ['token' => 'tok-of-4'], $Bm, $key()));
$t('Place order with it: no hold made, no charge, still ours', $charges() === $c0 && (int) $pdo->query('SELECT COUNT(*) FROM cart_holds')->fetchColumn() === $n0 && $row($b['id'])['owner_user_id'] === null, $x);
$ad = CartHold::adapter('own_code_offer');
$t('the adapter itself refuses it (CartHold::place calls price): "Nothing was held or charged"', str_contains($thrown(fn () => $ad->price($pdo, ['kind' => 'own_code_offer', 'ref' => (string) $rb['id'], 'cents' => 4000, 'user_id' => 7], $U)), 'Nothing was held or charged'));
$e = $code('autumn-fair');
$eid = OwnCodeLedger::add($pdo, ['code_id' => $e['id'], 'event' => 'offer', 'how' => 'once', 'user_id' => 7, 'name' => 'pat@example.com', 'why' => 'x', 'ends_on' => gmdate('Y-m-d', strtotime($today . ' -1 day')), 'list_cents' => 1000, 'by' => 5]);
$pdo->exec("INSERT INTO cart_plans (user_id, owner_type, owner_id, item, qty, cycle, created_at, unit_cents) VALUES (7, 'oneoff', $eid, 'own_code_offer', 1, 'month', NOW(), 1000)");
$t('past its last day: it reads expired at once (before the tick), and its line can\'t be bought', OwnCodeOffers::state($pdo, OwnCodeOffers::get($pdo, $eid)) === 'expired' && str_contains($thrown(fn () => $ad->price($pdo, ['kind' => 'own_code_offer', 'ref' => (string) $eid, 'cents' => 1000, 'user_id' => 7], $U)), 'ended on'));
$t('…and Add to cart is refused', str_contains($thrown(fn () => OwnCodeOffers::addToCart($pdo, 7, $eid)), 'isn\'t open'));
$res = OwnCodes::tick($pdo, $today);
$t('the tick records it as expired, once', ($res['offers_expired'] ?? 0) === 1 && $last($e['id']) === 'expired' && !isset(OwnCodes::tick($pdo, $today)['offers_expired']), $res);
$t('…and an expired offer frees the code for Assign or a new offer', OwnCodeOffers::open($pdo, $e['id']) === null && OwnCodeOffers::make($pdo, 5, $e['id'], 'sam@example.com', 'once', '10', '', 'again')['id'] > 0);
$pdo->exec("DELETE FROM cart_plans WHERE item = 'own_code_offer'");

echo "A capture after the offer ended moves nothing: a billing ticket for a refund a person authorizes (CFO move 1100 (4))\n";
$lc = $code('late-fair'); $rl = OwnCodeOffers::make($pdo, 5, $lc['id'], 'sam@example.com', 'once', '9.95', '', 'Late test');
$lid = OwnCodeLedger::add($pdo, ['code_id' => $lc['id'], 'event' => 'expired', 'refers' => $rl['id'], 'user_id' => 8, 'name' => 'sam@example.com', 'memo' => 'test: ended during the hold', 'by' => 0]);
$tk = count(SupportIntake::$got);
$t('sell() checks again under the lock: nothing moves, the code stays ours, no sale row', OwnCodes::sell($pdo, $rl['id'], 77, 995, 85) === '' && $row($lc['id'])['owner_user_id'] === null && !in_array('sale', $events($lc['id']), true));
$lt = end(SupportIntake::$got) ?: [];
$t('…and a billing ticket asks for a person-authorized refund on that order', count(SupportIntake::$got) === $tk + 1 && str_contains((string) ($lt['what'] ?? ''), 'order #77') && ($lt['component'] ?? '') === 'billing', $lt);

echo "A refund or a chargeback brings it back; a dispute pauses it (CFO move 1100 (5))\n";
$oid1 = (int) CartHold::get($pdo, $hid1)['order_id'];
Orders::chargeback($pdo, $oid1, 2500, 'case-1', 5);
$t('a dispute opened: the sold code is paused (scanning says it isn\'t active), still Pat\'s', (int) $row($a['id'])['active'] === 0 && (int) $row($a['id'])['owner_user_id'] === 7);
Orders::chargebackResolved($pdo, $oid1, true, 5);
$t('dispute won: on again, still Pat\'s', (int) $row($a['id'])['active'] === 1 && (int) $row($a['id'])['owner_user_id'] === 7);
Orders::chargeback($pdo, $oid1, 2500, 'case-2', 5);
Orders::chargebackResolved($pdo, $oid1, false, 5);
$cb = $row($a['id']); $rv = array_values(array_filter(OwnCodeLedger::rows($pdo, $a['id']), fn ($x) => $x['event'] === 'reversal'));
$t('dispute lost (charged back): back to us, on, with a reversal row naming the sale\'s grant; the grant and sale rows unchanged', $cb['owner_user_id'] === null && OwnCodes::is($cb, $pdo) && (int) $cb['active'] === 1 && $rv && (int) end($rv)['refers'] === (int) $g['id'] && str_contains(end($rv)['memo'], 'charged back') && in_array('sale', $events($a['id']), true));
// a refund, through Orders' own take-back (what an authorized refund calls)
$rr = $code('refund-fair'); $ro = OwnCodeOffers::make($pdo, 5, $rr['id'], 'pat@example.com', 'once', '5', '', 'Refund test');
OwnCodeOffers::addToCart($pdo, 7, $ro['id']);
$q = CartCheckout::quote($pdo, 7, $U, $O);
$p = CartCheckout::place($pdo, 7, $U, $O, $sentQ($q), null, ['token' => 'tok-of-r'], $Bm, $key());
$hr = (int) (CartCheckout::place($pdo, 7, $U, $O, $sentQ($q), (int) ($p['tax_cents'] ?? 0), ['token' => 'tok-of-r'], $Bm, $key())['id'] ?? 0);
CartCheckout::view($pdo, 7, $hr);
$t('a second sale: Pat\'s', (int) $row($rr['id'])['owner_user_id'] === 7);
$oid2 = (int) CartHold::get($pdo, $hr)['order_id'];
$takeBack = Closure::bind(fn (PDO $p, int $o, array $ids, string $w, ?int $a) => self::takeBack($p, $o, $ids, $w, $a), null, Orders::class);
$takeBack($pdo, $oid2, array_map(fn ($l) => (int) $l['id'], Orders::lines($pdo, $oid2)), 'refunded', 5);
$t('refunded: back to us with a reversal row ("refunded")', $row($rr['id'])['owner_user_id'] === null && $last($rr['id']) === 'reversal' && str_contains(OwnCodeLedger::rows($pdo, $rr['id'])[count(OwnCodeLedger::rows($pdo, $rr['id'])) - 1]['memo'], 'refunded'));

echo "A business's offer\n";
$h = $code('brew-fair');
$rh = OwnCodeOffers::make($pdo, 5, $h['id'], '40', 'once', '15', '', 'Brew House event');
$t('offered to listing #40: its owner is emailed', str_contains($rh['told'], 'pat@example.com') && (int) OwnCodeOffers::get($pdo, $rh['id'])['entity_id'] === 40);
$t('its page: for whoever handles its billing (Pat), not Sam', OwnCodeOffers::view($pdo, 7, $rh['id'])['ok'] && !OwnCodeOffers::view($pdo, 8, $rh['id'])['ok']);
$t('Add to cart goes to the business\'s cart', OwnCodeOffers::addToCart($pdo, 7, $rh['id']) === '/qr/cart.php?listing=40' && ($line(CartCheckout::quote($pdo, 7, ['type' => 'listing', 'id' => 40], null))['cents'] ?? 0) === 1500);
$t('…and isn\'t in Pat\'s own cart', !$line(CartCheckout::quote($pdo, 7, $U, $O)));
$t('sold to a business without Core: it opens the business\'s listing (0094\'s fallback from day one, ShortCodes::resolve)', OwnCodes::sell($pdo, $rh['id'], 88, 1500) !== '' && (ShortCodes::resolve($pdo, 'brew-fair')['to'] ?? '') === '/listing/view.php?id=40');

echo "The admin: market/codes' drawer (tools.php's own get() and act())\n";
$tools = require "$root/app/admin/tools.php";
$TC = $tools['market/codes'];
$dc = $code('drawer-fair');
$dr = $TC['get']($pdo, (int) $dc['id']);
$act = fn (array $d, string $k) => array_values(array_filter($d['acts'], fn ($x) => $x['key'] === $k))[0] ?? null;
$of1 = $act($dr, 'offer');
$t('one of ours: Offer it for a price, asking the account, the kind, the price, the last day (a date) and why; Assign beside it', $of1 && array_column($of1['asks'], 0) === ['email_or_number', 'offer_kind', 'price', 'last_day', 'why'] && $of1['asks'][3][2] === 'date' && $act($dr, 'assign') !== null, $of1);
$howAsk = array_values(array_filter($act($dr, 'assign')['asks'], fn ($x) => $x[0] === 'how'))[0];
$t('…Assign\'s How still greys "Offered for a price", pointing to its own button', (array_values(array_filter($howAsk[3], fn ($o) => $o[0] === 'offer'))[0][3] ?? '') !== '');
$said = $TC['act']($pdo, (int) $dc['id'], 'offer', ['email_or_number' => 'sam@example.com', 'offer_kind' => 'once', 'price' => '19', 'last_day' => '', 'why' => 'Asked at the fair'], 5);
$t('act offer: says to whom, the price, the last day, that it was emailed and stays ours', str_starts_with($said, 'Offered to sam@example.com for $19.00 once until ') && str_contains($said, 'Emailed to sam@example.com') && str_contains($said, 'stays ours'), $said);
$dr2 = $TC['get']($pdo, (int) $dc['id']);
$fo = array_values(array_filter($dr2['fields'], fn ($f) => $f[0] === 'Offer'))[0][1] ?? '';
$t('the drawer: its Offer line (not in their cart yet), Withdraw, and no Assign while it\'s open', str_contains($fo, 'not in their cart yet') && $act($dr2, 'withdraw') !== null && $act($dr2, 'assign') === null && $act($dr2, 'offer') === null, $dr2['fields']);
$said2 = $TC['act']($pdo, (int) $dc['id'], 'withdraw', [], 5);
$t('act withdraw: withdrawn, nothing charged; Offer and Assign are back', str_starts_with($said2, 'Withdrawn') && str_contains($said2, 'Nothing was charged') && $act($TC['get']($pdo, (int) $dc['id']), 'offer') !== null);
$ds = $TC['get']($pdo, (int) $h['id']);   // brew-fair: sold to the business, still theirs
$t('a sold code\'s drawer: Sold first, with no Undo, and its order to open (refunds there)', ($ds['fields'][0][0] ?? '') === 'Sold' && str_contains($ds['fields'][0][1], 'no Undo here') && $ds['acts'] === [] && in_array('Its order (refunds there)', array_column($ds['links'], 0), true), $ds);
$hp = (string) $pdo->query('SELECT payload FROM short_codes WHERE id = ' . (int) $h['id'])->fetchColumn();   // #649 r2 (Release & QA, move 5209): a sold link code with a Repoint behind it
$pdo->prepare('UPDATE short_codes SET payload = ? WHERE id = ?')->execute([json_encode(['history' => [['at' => '2027-01-01 10:00:00', 'by' => 5, 'to' => 'https://example.com/was']]] + (json_decode($hp, true) ?: [])), (int) $h['id']]);
$ds2 = $TC['get']($pdo, (int) $h['id']);
$t('a sold code\'s drawer offers no Repoint and no Undo, even with a Repoint in its history (support #649 r2)', $act($ds2, 'repoint') === null && $act($ds2, 'undo') === null && $ds2['acts'] === [], $ds2['acts']);
$tg0 = (string) $pdo->query('SELECT target FROM short_codes WHERE id = ' . (int) $h['id'])->fetchColumn();   // #649 r3 (CTO, move 5253): a direct act POST
$rp = $thrown(fn () => $TC['act']($pdo, (int) $h['id'], 'repoint', ['link' => 'https://example.com/elsewhere'], 5));
$ru = $thrown(fn () => $TC['act']($pdo, (int) $h['id'], 'undo', [], 5));
$t('a direct act POST to Repoint or Undo a sold code is refused, saying it was sold and where refunds go; nothing moves (support #649 r3)', str_starts_with($rp, 'Not changed: Sold to ') && str_contains($rp, 'no Undo here') && str_contains($ru, 'no Undo here')
    && (string) $pdo->query('SELECT target FROM short_codes WHERE id = ' . (int) $h['id'])->fetchColumn() === $tg0, [$rp, $ru]);
$pdo->prepare('UPDATE short_codes SET payload = ? WHERE id = ?')->execute([$hp === '' ? null : $hp, (int) $h['id']]);
if ($out = getenv('RENDER_OUT')) {   // the renders' data (handoffs/322-c2e): the drawer's own output, the page's view(), the email
    $TC['act']($pdo, (int) $dc['id'], 'offer', ['email_or_number' => 'pat@example.com', 'offer_kind' => 'once', 'price' => '25', 'last_day' => '', 'why' => 'Asked at the Chamber fair'], 5);
    $oid = (int) OwnCodeOffers::open($pdo, (int) $dc['id'])['id'];
    file_put_contents($out, json_encode(['new' => $dr, 'offered' => $TC['get']($pdo, (int) $dc['id']), 'sold' => $ds, 'view' => OwnCodeOffers::view($pdo, 7, $oid), 'other' => OwnCodeOffers::view($pdo, 8, $oid),
        'email' => OwnCodeOffers::email($pdo, OwnCodeOffers::get($pdo, $oid), $row((int) $dc['id'])), 'said' => $said], JSON_PRETTY_PRINT));
}

echo "Locks: never two open offers, and Assign never races an offer (CTO move 1124)\n";
$p2 = new PDO("mysql:host=$host;dbname=own_offers_test", $user, $pw, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);   // a second connection, as another request
$pdo->exec('SET SESSION innodb_lock_wait_timeout = 1');
$k1 = $code('lock-fair');
$o1 = OwnCodeOffers::make($pdo, 5, $k1['id'], 'pat@example.com', 'once', '10', '', 'Lock test');
OwnCodeOffers::decline($pdo, 7, $o1['id']);
$o2 = OwnCodeOffers::make($pdo, 5, $k1['id'], 'sam@example.com', 'once', '12', '', 'Offered again');
$t('Undo of No thanks after the code was offered again: refused, so only one offer is open', str_contains($thrown(fn () => OwnCodeOffers::undecline($pdo, 7, $o1['id'])), 'offered again') && (int) OwnCodeOffers::open($pdo, $k1['id'])['id'] === $o2['id']);
OwnCodeOffers::withdraw($pdo, 5, $k1['id']);
$p2->beginTransaction(); $p2->query('SELECT id FROM short_codes WHERE id = ' . (int) $k1['id'] . ' FOR UPDATE')->fetchAll();
$t('Undo of No thanks takes the code\'s row lock: while another request holds it, it waits (and here times out), nothing written', str_contains($thrown(fn () => OwnCodeOffers::undecline($pdo, 7, $o1['id'])), 'Lock wait') && OwnCodeOffers::open($pdo, $k1['id']) === null);
$p2->rollBack();
OwnCodeOffers::undecline($pdo, 7, $o1['id']);
$t('…and once the lock is free it reopens: exactly one open offer', (int) OwnCodeOffers::open($pdo, $k1['id'])['id'] === $o1['id']);
$k2 = $code('race-fair');
$p2->beginTransaction(); $p2->query('SELECT id FROM short_codes WHERE id = ' . (int) $k2['id'] . ' FOR UPDATE')->fetchAll();
$t('Assign takes the same lock as an offer: it waits while another request (an offer) holds the code\'s row', str_contains($thrown(fn () => OwnCodes::assign($pdo, 5, $k2['id'], 'sam@example.com', 'gift')), 'Lock wait') && $row($k2['id'])['owner_user_id'] === null);
$t('…and so does an offer', str_contains($thrown(fn () => OwnCodeOffers::make($pdo, 5, $k2['id'], 'sam@example.com', 'once', '10', '', 'x')), 'Lock wait') && OwnCodeOffers::open($pdo, $k2['id']) === null);
$p2->rollBack();
OwnCodes::assign($pdo, 5, $k2['id'], 'sam@example.com', 'gift');
$t('an offer after an Assign: refused (it isn\'t ours to offer)', str_contains($thrown(fn () => OwnCodeOffers::make($pdo, 5, $k2['id'], 'pat@example.com', 'once', '10', '', 'x')), 'not given to anyone'));
$k3 = $code('race-two'); OwnCodeOffers::make($pdo, 5, $k3['id'], 'pat@example.com', 'once', '10', '', 'x');
$t('an Assign after an offer: refused under the lock', str_contains($thrown(fn () => OwnCodes::assign($pdo, 5, $k3['id'], 'sam@example.com', 'gift')), 'Withdraw the offer') && $row($k3['id'])['owner_user_id'] === null);
$pdo->exec('SET SESSION innodb_lock_wait_timeout = 50');

echo "The bought email's words match the offer page (CTO move 1124, CFO move 1100 (1))\n";
$where = Closure::bind(fn (array $i, string $ty, int $id, array $o, string $site) => self::where($i, $ty, $id, $o, $site), null, CartHoldEmails::class);
$wl = $where(['kind' => 'own_code_offer', 'title' => 'GO Code trvgo.us/spring-fair'], 'user', 7, [], 'https://traversence.com');
$t('"You\'re all set" says it keeps opening the same page and changing it needs the QR plan (a business: Core or higher), never "you choose where it opens"', str_contains($wl[0], 'changing where it opens needs the QR plan (a business: Core or higher)') && !str_contains($wl[0], 'you choose') && $wl[1][0][1] === 'https://traversence.com/qr/', $wl);

echo "No money outside the cart (R29, R36)\n";
$src = (string) file_get_contents($root . '/app/lib/OwnCodeOffers.php') . file_get_contents($root . '/app/lib/CartHoldOwnCode.php');
$t('the offer and its adapter never call a card, a charge, a capture or a refund', !preg_match('/QuickBooksPay::(holdCharge|captureHold|voidHold|charge|refund|guardReal)|Billing::(start|changePlan|addAddon)\(/', $src));
$t('every request in this test went to the stand-in on 127.0.0.1', !array_filter($reqs(), fn ($x) => !str_starts_with((string) $x['host'], '127.0.0.1')));
$t('the ledger is still INSERT-only from these files', !preg_match('/(UPDATE|DELETE FROM|REPLACE INTO|TRUNCATE)\s+own_code_log/i', $src . file_get_contents($root . '/app/lib/OwnCodes.php')));

echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
