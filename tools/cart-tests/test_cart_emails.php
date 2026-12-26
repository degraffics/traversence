<?php
// tools/cart-tests/test_cart_emails.php <root>: #2372 R3b-2, the two order emails (app/lib/CartHoldEmails.php; round 33 #emailok #emailnone) on
// CartHold::$onSettled, and CartHold's two loads (settled() loads the emails before it marks a hold told; builtIn() loads R2's adapters, so the
// sweep can step a domain's order). <root> holds app/ (the live mirror with the release over it). The stand-in for Intuit and the database are
// test_cart_hold's (lines 13-97, on its own database cart_emails_test); no mail leaves: every send goes to CartHoldEmails::$send, except the
// first (no handler yet: the real Mailer, with no SMTP set, fails and is recorded) and the test account's (Mailer holds it: "held: test account").
declare(strict_types=1);
$root = rtrim((string) ($argv[1] ?? ''), '/'); if (str_ends_with($root, '/app')) $root = substr($root, 0, -4);
if (!is_file($root . '/app/lib/CartHoldEmails.php')) { fwrite(STDERR, "usage: php test_cart_emails.php <root>\n"); exit(2); }
foreach (['SMTP_HOST', 'SMTP_USERNAME', 'SMTP_PASSWORD', 'ORDERS_SMTP_USERNAME', 'AWS_SES_KEY', 'SES_ACCESS_KEY'] as $v) putenv($v);   // nothing can be sent from here
$pass = 0; $fail = 0;
$t = function (string $n, bool $ok, $got = null) use (&$pass, &$fail) { if ($ok) { $pass++; echo "  ok  $n\n"; } else { $fail++; echo "FAIL  $n" . ($got !== null ? ' - ' . mb_substr(is_string($got) ? $got : json_encode($got), 0, 400) : '') . "\n"; } };
$thrown = function (callable $f): string { try { $f(); return ''; } catch (Throwable $e) { return $e->getMessage(); } };

// ---- the stand-in and the database ----------------------------------------------------------------------------------------------------
$tmp = sys_get_temp_dir() . '/cartemails-' . getmypid(); @mkdir($tmp);
$log = $tmp . '/requests.log'; $stateF = $tmp . '/state.json'; @unlink($log); @unlink($stateF); touch($log);
$port = 20000 + getmypid() % 1000;
$proc = proc_open([PHP_BINARY, '-S', '127.0.0.1:' . $port, __DIR__ . '/qb-hold-standin.php'], [1 => ['file', $tmp . '/server.out', 'a'], 2 => ['file', $tmp . '/server.out', 'a']], $pipes, null, ['QBP_LOG' => $log, 'QBP_STATE' => $stateF]);
for ($i = 0; $i < 50 && !@fsockopen('127.0.0.1', $port); $i++) usleep(100000);
register_shutdown_function(function () use ($proc) { proc_terminate($proc); });
$reqs = fn () => array_values(array_filter(array_map(fn ($l) => json_decode($l, true), file($log, FILE_IGNORE_NEW_LINES) ?: [])));
$state = fn () => json_decode((string) @file_get_contents($stateF), true) ?: [];
$setState = function (array $v) use ($stateF, $state) { file_put_contents($stateF, json_encode($v + $state())); };

$host = getenv('DB_HOST') ?: '127.0.0.1'; $user = getenv('DB_USERNAME') ?: 'tv'; $pw = getenv('DB_PASSWORD') ?: 'tv';
$adm = new PDO("mysql:host=$host", $user, $pw, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$adm->exec('DROP DATABASE IF EXISTS cart_emails_test'); $adm->exec('CREATE DATABASE cart_emails_test');
foreach (['DB_HOST' => $host, 'DB_DATABASE' => 'cart_emails_test', 'DB_USERNAME' => $user, 'DB_PASSWORD' => $pw, 'APP_SECRET' => 'cart-hold-test', 'QB_ENV' => '',
    'QB_SANDBOX_CLIENT_ID' => 'sandbox-id', 'QB_SANDBOX_CLIENT_SECRET' => 'sandbox-secret', 'QB_CLIENT_ID' => 'prod-id', 'QB_CLIENT_SECRET' => 'prod-secret',
    'QB_TEST_API' => 'http://127.0.0.1:' . $port, 'DOMAINS_MODE' => 'mock', 'DOMAIN_SALES_MODE' => 'mock', 'SES_MODE' => 'off', 'SMTP_HOST' => ''] as $k => $v) { putenv("$k=$v"); $_ENV[$k] = $v; }   // no Name.com; no mail server (its sends go to CartHoldEmails::$send or fail), the CTO, move 23440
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
$seal = Closure::bind(fn (string $s) => self::seal($s), null, QuickBooksPay::class);
foreach ([[1, 'production', 'PROD-TOKEN'], [2, 'sandbox', 'SANDBOX-TOKEN']] as [$id, $env, $tok])
    $pdo->prepare('INSERT INTO qb_connection VALUES (?, ?, ?, ?, ?, ?, ?, NULL, ?, NULL, ?)')->execute([$id, $env, '9130000000' . $id, $seal($tok), $seal('refresh-' . $tok),
        gmdate('Y-m-d H:i:s', time() + 3000), date('Y-m-d H:i:s', strtotime('+90 days')), $env . ' company', 'com.intuit.quickbooks.accounting com.intuit.quickbooks.payment']);
$pdo->exec("INSERT INTO users (id, email, display_name, is_test) VALUES (7, 'pat@example.com', 'Pat', 0), (8, 'sam@example.com', 'Sam', 0), (9, 'tess@example.com', 'Tess Test', 1)");
$pdo->exec("INSERT INTO entities (id, name, owner_user_id) VALUES (40, 'Brew House', 7), (41, 'Someone Else\\'s Shop', 8)");
QuickBooksPay::useEnv('sandbox');
CartHold::$testOn = true;
$U = ['type' => 'user', 'id' => 7]; $L = ['type' => 'listing', 'id' => 40];

// a held kind the test drives (R2's domains and renewals take its place): each item's answers in turn
class ScriptedHeld implements CartHoldAdapter
{
    public static array $script = []; public static array $calls = [];
    public function held(): bool { return true; }
    public function price(PDO $pdo, array $line, array $holder): array { return ['cents' => (int) $line['cents'], 'note' => '', 'waits' => '', 'taxable' => !empty($line['taxable'])]; }
    private function next(array $item, string $call): array { self::$calls[] = $call . ':' . $item['ref']; $q = &self::$script[$item['ref']]; return $q ? array_shift($q) : ['state' => 'pending', 'why' => '']; }
    public function confirm(PDO $pdo, array $item, array $hold): array { return $this->next($item, 'confirm'); }
    public function status(PDO $pdo, array $item, array $hold): array { return $this->next($item, 'status'); }
    public function cancel(PDO $pdo, array $item, array $hold): void { self::$calls[] = 'cancel:' . $item['ref']; }
    public function fulfil(PDO $pdo, array $item, array $hold): void { self::$calls[] = 'fulfil:' . $item['ref']; }
}
CartHold::adapt('test_held', new ScriptedHeld());
// a domain adapter that hears the move (R2's registrant change): CartMoveAware
final class HearsMove extends ScriptedHeld implements CartMoveAware
{
    public static array $heard = [];
    public function moved(PDO $pdo, array $row, array $from, array $to, int $moveId): array { self::$heard[] = 'moved:' . $row['id'] . ':' . $moveId . ':' . $to['type']; return ['was' => 'Pat']; }
    public function unmoved(PDO $pdo, array $row, array $undo): void { self::$heard[] = 'unmoved:' . $row['id'] . ':' . ($undo['was'] ?? ''); }
}
CartHold::adapt('domain_purchase', new HearsMove());
$code = function (array $h, int $cents = 500, string $title = 'Garage sale') use ($pdo): int {
    $pdo->prepare("INSERT INTO qr_issued (user_id, guest_key, type, title, status, price_cents) VALUES (?, ?, 'wifi', ?, 'cart', ?)")->execute($h['type'] === 'listing' ? [null, 'listing:' . $h['id'], $title, $cents] : [$h['id'], null, $title, $cents]);
    return (int) $pdo->lastInsertId();
};
$hold = fn (int $id) => CartHold::get($pdo, $id);
$items = fn (int $id) => CartHold::items($pdo, $id);
$sent = fn (string $re) => count(array_filter($reqs(), fn ($r) => preg_match($re, $r['path'])));
$B = fn (int $tax = 0) => ['street' => '1 Main St', 'city' => 'Flagstaff', 'state' => 'AZ', 'zip' => '86001', 'tax_cents' => $tax];   // Review's bill: the address QuickBooks taxes from, and the tax it showed
$k = 0; $key = function () use (&$k) { return 'press' . str_pad((string) ++$k, 6, '0', STR_PAD_LEFT); };

$pdo->exec("CREATE TABLE wallet_cards (id INT PRIMARY KEY, label VARCHAR(60))");
$pdo->exec("INSERT INTO wallet_cards VALUES (3, 'Visa ··4242')");
$ev = function (int $hid, string $event) use ($pdo, $hold): array { $st = $pdo->prepare('SELECT note FROM order_events WHERE order_id = ? AND event = ? ORDER BY id'); $st->execute([(int) $hold($hid)['order_id'], $event]); return $st->fetchAll(PDO::FETCH_COLUMN); };

echo "CartHold loads what it needs by itself\n";
CartHold::adapt('pack_renewal', new ScriptedHeld());   // registered before CartHold's own loads: kept
$t('no email handler before a hold settles (nothing loaded it)', CartHold::$onSettled === null && !class_exists('CartHoldEmails', false));
$t('builtIn loads R2\'s adapters for every caller (the sweep included): a plan, a pack, a one-off', CartHold::has('storage_50') && CartHold::has('pro_month') && CartHold::has('plan_renewal'));
$t('an adapter registered before is kept (a test\'s, or one loaded first)', CartHold::adapter('pack_renewal') instanceof ScriptedHeld && CartHold::adapter('domain_purchase') instanceof HearsMove);
$c0 = $code($U, 500, 'First sale');
$id0 = CartHold::place($pdo, 7, $U, [['kind' => 'go_code', 'ref' => (string) $c0, 'title' => 'First sale', 'cents' => 500]], ['token' => 'tok-first-1'], $B(43), $key());
$t('the first settle loaded the emails itself, before marking the hold told', $hold($id0)['state'] === 'captured' && (int) $hold($id0)['settled_told'] === 1 && is_callable(CartHold::$onSettled) && class_exists('CartHoldEmails', false));
$t('with no mail server, the send failed and the order says so (and CartHold opens the ticket)', (bool) $ev($id0, 'email_failed'), $ev($id0, 'email_failed'));

$mail = [];
CartHoldEmails::$send = function (string $to, string $subj, string $text, string $name, string $html) use (&$mail): string { $mail[] = compact('to', 'subj', 'text', 'name', 'html'); return 'sent'; };

echo "#emailok: everything confirmed (a GO Code and a domain)\n";
ScriptedHeld::$script = ['ok1' => [['state' => 'done']]];
$pdo->prepare("UPDATE users SET display_name = 'Pat Rivera' WHERE id = 7")->execute();
$c1 = $code($U, 500, 'Garage sale'); $mail = [];
$id = CartHold::place($pdo, 7, $U, [['kind' => 'domain_purchase', 'ref' => 'ok1', 'title' => 'patrivera-photos.com', 'cents' => 1599], ['kind' => 'go_code', 'ref' => (string) $c1, 'title' => 'Garage sale', 'cents' => 500]], ['token' => 'tok-ok-1'], ['name' => 'Pat Rivera', 'email' => 'pat.billing@example.com'] + $B(43), $key());
$h = $hold($id); $o = Orders::get($pdo, (int) $h['order_id']);
$t('captured in full ($21.42)', $h['state'] === 'captured' && (int) $h['captured_cents'] === 2142, $h);
$t('one email to the buyer and one to the billing email, nothing else', array_column($mail, 'to') === ['pat@example.com', 'pat.billing@example.com'], array_column($mail, 'to'));
$m = $mail[0] ?? ['subj' => '', 'text' => '', 'html' => '', 'name' => ''];
$t('subject: "You\'re all set · Order <no>"', $m['subj'] === 'You\'re all set · Order ' . Orders::no($o), $m['subj']);
$t('"Good news, Pat: your order is confirmed."', str_starts_with($m['text'], 'Good news, Pat: your order is confirmed.'), $m['text']);
$t('the charge, the card and the time: "we charged $21.42 to your card at …"', str_contains($m['text'], 'Everything is set up, and we charged $21.42 to your card at '), $m['text']);
$t('each item with its own direct link: the GO Code to its page, the domain to its set-up', str_contains($m['text'], 'Garage sale is live.') && str_contains($m['text'], '/qr/manage.php?t=' . $o['access_token'])
    && str_contains($m['text'], 'patrivera-photos.com is yours.') && str_contains($m['text'], 'Set up your domain: https://traversence.com/user/domains/'), $m['text']);
$t('the receipt: each line, the tax and the total charged', str_contains($m['text'], 'Receipt · Order ' . Orders::no($o)) && str_contains($m['text'], 'Garage sale: $5.00') && str_contains($m['text'], 'Tax: $0.43') && str_contains($m['text'], 'Charged to your card: $21.42'), $m['text']);
$t('See your order links to the order on the cart page', str_contains($m['text'], 'See your order: https://traversence.com/qr/cart.php?order=' . $id));
$t('no release words on a full capture', !str_contains($m['text'], 'released by your bank'));
$t('the HTML card: the title, every link, nothing unescaped', str_contains($m['html'], 'Good news, Pat: your order is confirmed.') && str_contains($m['html'], 'href="https://traversence.com/qr/cart.php?order=' . $id . '"') && !preg_match('/<script/i', $m['html']));
$t('the order records each send', count($ev($id, 'emailed')) === 2 && str_contains($ev($id, 'emailed')[0], 'to the buyer: sent'), $ev($id, 'emailed'));
$t('told once: stepping again sends nothing more', (function () use ($pdo, $id, &$mail) { $n = count($mail); CartHold::step($pdo, $id); CartHold::sweep($pdo); return count($mail) === $n; })());
$pdo->prepare('UPDATE cart_holds SET card_id = 3 WHERE id = ?')->execute([$id]);
$t('a wallet card is named as the wallet names it', str_contains(CartHoldEmails::compose($pdo, $hold($id), $items($id))['text'], 'to your Visa ··4242 at '));
$pdo->exec("CREATE TABLE comms_quiet (user_id INT PRIMARY KEY, quiet_from INT, quiet_to INT, tz VARCHAR(60))");
$pdo->exec("INSERT INTO comms_quiet VALUES (7, 0, 0, 'America/Phoenix')");
$want = (new DateTimeImmutable((string) $hold($id)['closed_at']))->setTimezone(new DateTimeZone('America/Phoenix'))->format('g:i A') . ' MST';
$t('the time in the buyer\'s own zone, labelled (R27)', str_contains(CartHoldEmails::compose($pdo, $hold($id), $items($id))['text'], 'at ' . $want), $want);

echo "#emailok after a partial capture: what wasn't bought, and the rest of the hold\n";
ScriptedHeld::$script = ['p1' => [['state' => 'failed', 'why' => 'patrivera.net was taken while you checked out.']], 'p2' => [['state' => 'done']]];
$mail = [];
$id = CartHold::place($pdo, 7, $U, [['kind' => 'test_held', 'ref' => 'p1', 'title' => 'patrivera.net', 'cents' => 1800], ['kind' => 'test_held', 'ref' => 'p2', 'title' => 'Personal Plus', 'cents' => 1090]], ['token' => 'tok-part-1'], $B(0), $key());
CartHold::removeFailed($pdo, 7, $id);
$m = $mail[0] ?? ['text' => ''];
$t('partial: charged $10.90; the email says so', $hold($id)['state'] === 'partial' && str_contains($m['text'], 'Everything you kept is set up, and we charged $10.90'), $m['text']);
$t('names what wasn\'t bought and gives the rest-of-the-hold words (RELEASE_WORDS)', str_contains($m['text'], 'patrivera.net wasn\'t bought, so it wasn\'t charged. ' . CartHold::RELEASE_WORDS), $m['text']);
$t('the plan line links to Plans', str_contains($m['text'], 'Personal Plus is on.') && str_contains($m['text'], "See what's included: " . Billing::link('user', 7)), $m['text']);

echo "#emailnone: it didn't go through in time\n";
ScriptedHeld::$script = ['n1' => []];
CartHold::$now = time(); $mail = [];
$id = CartHold::place($pdo, 7, $U, [['kind' => 'domain_purchase', 'ref' => 'n1', 'title' => 'samrivera-photos.com', 'cents' => 1599], ['kind' => 'go_code', 'ref' => (string) $code($U, 500), 'title' => 'Garage sale', 'cents' => 500]], ['token' => 'tok-none-1'], $B(43), $key());
CartHold::keepTrying($pdo, 7, $id);
$t('keep trying: no email while it\'s still open', $mail === []);
CartHold::$now += 610; CartHold::sweep($pdo); CartHold::$now = null;
$h = $hold($id); $o = Orders::get($pdo, (int) $h['order_id']); $m = $mail[0] ?? ['subj' => '', 'text' => '', 'html' => ''];
$t('timed out by the sweep, nothing charged', $h['state'] === 'timed_out' && (int) $h['captured_cents'] === 0, $h);
$t('subject: "Nothing was charged; your cart is waiting · Order <no>"', $m['subj'] === 'Nothing was charged; your cart is waiting · Order ' . Orders::no($o), $m['subj']);
$t('"Nothing was charged, Pat."', str_starts_with($m['text'], 'Nothing was charged, Pat.'), $m['text']);
$t('names the item, the hold and the card, then RELEASE_ALL word for word (the CFO\'s 22612 and 23271)', str_contains($m['text'], 'samrivera-photos.com didn\'t go through after several tries, so we released the $21.42 hold on your card. ' . CartHold::RELEASE_ALL), $m['text']);
$t('never the rest-of-the-hold words on a full release', !str_contains($m['text'], CartHold::RELEASE_WORDS));
$t('"Everything\'s still in your cart. The name isn\'t reserved…", Back to my cart and Find another name', str_contains($m['text'], 'Everything\'s still in your cart. The name isn\'t reserved, so someone else could register it.')
    && str_contains($m['text'], 'Back to my cart: https://traversence.com/qr/cart.php') && str_contains($m['text'], 'Find another name: https://traversence.com/shop/domains.php'), $m['text']);
$t('no receipt in a nothing-charged email', !str_contains($m['text'], 'Receipt'));

echo "No email: the buyer's own Cancel order, and a renewal (Billing tells its owner)\n";
ScriptedHeld::$script = ['x1' => []]; $mail = [];
$id = CartHold::place($pdo, 7, $U, [['kind' => 'test_held', 'ref' => 'x1', 'title' => 'brew.house', 'cents' => 3000]], ['token' => 'tok-cancel-1'], $B(0), $key());
CartHold::cancel($pdo, 7, $id);
$t('cancelled by the buyer: voided, told, and no email (the page said it at once)', $hold($id)['state'] === 'voided' && (int) $hold($id)['settled_told'] === 1 && $mail === []);
ScriptedHeld::$script = ['r1' => [['state' => 'done']]];
$id = CartHold::place($pdo, 7, $U, [['kind' => 'pack_renewal', 'ref' => 'r1', 'title' => 'Renewal: +50 GB storage', 'cents' => 595]], ['wallet' => 0] + ['token' => 'tok-renew-1'], $B(0), $key());
$t('a renewal\'s hold: settled with no cart email', in_array($hold($id)['state'], ['captured', 'partial'], true) && $mail === [], $hold($id));

echo "A business's order: the buyer and the business's billing email, its own links\n";
ScriptedHeld::$script = ['b1' => [['state' => 'done']]]; $mail = [];
$id = CartHold::place($pdo, 7, $L, [['kind' => 'test_held', 'ref' => 'b1', 'title' => 'brewhouse.coffee', 'cents' => 1599]], ['token' => 'tok-biz-1'], ['email' => 'billing@brewhouse.example'] + $B(0), $key());
$m = $mail[0] ?? ['text' => ''];
$t('to Pat and to Brew House\'s billing email', array_column($mail, 'to') === ['pat@example.com', 'billing@brewhouse.example'], array_column($mail, 'to'));
$t('"Good news, Pat: Brew House\'s order is confirmed." and See your order in Brew House\'s cart', str_starts_with($m['text'], 'Good news, Pat: Brew House\'s order is confirmed.') && str_contains($m['text'], '/qr/cart.php?order=' . $id . '&for=listing:40'), $m['text']);

echo "Left unpriced past window_max: closed once, the buyer told once (#emailnone; the CTO, #2372 moves 23419/23420)\n";
$c11 = $code($U, 500, 'Porch sale');
$id = CartHold::place($pdo, 7, $U, [['kind' => 'go_code', 'ref' => (string) $c11, 'title' => 'Porch sale', 'cents' => 500]], ['token' => 'tok-stuck-1'], $B(43), $key());
// as if place() stopped while getting its invoice: nothing held, not priced, still open, never told
$pdo->prepare("UPDATE cart_holds SET state = 'held', priced = 0, charge_id = '', captured_cents = 0, settled_told = 0, closed_at = NULL, window_max = ? WHERE id = ?")->execute([date('Y-m-d H:i:s', time() - 60), $id]);
$pdo->prepare("UPDATE orders SET status = 'pending' WHERE id = ?")->execute([(int) $hold($id)['order_id']]);
$mail = [];
$st = CartHold::step($pdo, $id);
$t('at window_max an unpriced hold is voided and marked told', $st === 'voided' && (int) $hold($id)['settled_told'] === 1, $hold($id));
$t('exactly one "nothing charged" email to the buyer (released, nothing held or charged; the cart waits)', count($mail) === 1 && $mail[0]['to'] === 'pat@example.com' && str_starts_with($mail[0]['subj'], 'Nothing was charged; your cart is waiting')
    && str_contains($mail[0]['text'], 'nothing was held or charged') && str_contains($mail[0]['text'], 'Everything\'s still in your cart.'), $mail);
$t('never two: stepping and sweeping again send nothing more', (function () use ($pdo, $id, &$mail) { CartHold::step($pdo, $id); CartHold::sweep($pdo); CartHold::step($pdo, $id); return count($mail) === 1; })(), count($mail));
echo "The receipt adds up, or nothing is sent\n";
foreach ([$id0] as $hid) { $hh = $hold($hid); $kk = array_filter($items($hid), fn ($i) => $i['state'] === 'done');
    $t('a real order: its kept lines plus their tax equal the amount charged', array_sum(array_map(fn ($i) => (int) $i['cents'] + (int) $i['tax_cents'], $kk)) === (int) $hh['captured_cents']); }
$bad = $hold($id0); $bad['captured_cents'] = (int) $bad['captured_cents'] + 600;
$m = $thrown(fn () => CartHoldEmails::compose($pdo, $bad, $items($id0)));
$t('a receipt that doesn\'t match the charge is refused (nothing sent; CartHold opens the ticket)', str_contains($m, 'doesn\'t add up'), $m);

echo "A send that fails: recorded, and CartHold opens the ticket\n";
CartHoldEmails::$send = function (string $to) { throw new RuntimeException('Bluehost refused it'); };
$c9 = $code($U, 500, 'Yard sale');
$id = CartHold::place($pdo, 7, $U, [['kind' => 'go_code', 'ref' => (string) $c9, 'title' => 'Yard sale', 'cents' => 500]], ['token' => 'tok-fail-1'], $B(43), $key());
$t('the order is captured all the same, and the failure is on the order', $hold($id)['state'] === 'captured' && str_contains(implode(' ', $ev($id, 'email_failed')), 'Bluehost refused it'));
$m = $thrown(fn () => CartHoldEmails::settled($pdo, $hold($id), $items($id)));
$t('settled() throws, so CartHold::settled opens the ticket', str_contains($m, 'wasn\'t sent'), $m);

echo "A test account: the site's Mailer holds it (nothing sent)\n";
CartHoldEmails::$send = null;
$pdo->exec("UPDATE users SET is_test = 1, email = 'check+cart@traversence.com' WHERE id = 7");   // the test accounts' addresses (TestAccounts::isTestEmail)
$c10 = $code($U, 500, 'Test sale');
$id = CartHold::place($pdo, 7, $U, [['kind' => 'go_code', 'ref' => (string) $c10, 'title' => 'Test sale', 'cents' => 500]], ['token' => 'tok-test-1'], ['email' => 'check+cart@traversence.com'] + $B(43), $key());
$e = implode(' | ', array_merge($ev($id, 'emailed'), $ev($id, 'email_failed')));
$t('held: test account (decisions/0145 §3), never sent', str_contains($e, 'held: test account') && !str_contains($e, ': sent'), $e);


// The renders for the design check (RENDER_DIR=<folder>): the cart's own figures (Sam: Personal Plus $4.95, +50 GB $5.95, Garage sale $4.95 + $0.43 tax, the domain $15.99 = $32.27 on Visa ··4242), each email's HTML as a mail app shows it
if (($dir = (string) getenv('RENDER_DIR')) !== '') {
    $pdo->exec("UPDATE users SET email = 'sam@example.com', display_name = 'Sam Rivera' WHERE id = 8");
    $pdo->exec("REPLACE INTO comms_quiet VALUES (8, 0, 0, 'America/Phoenix')");
    $pdo->exec("INSERT INTO orders (id, status, user_id, access_token, bill_name, bill_email, order_no) VALUES (10482, 'paid', 8, '" . str_repeat('a', 40) . "', 'Sam Rivera', 'sam@example.com', 10482)");
    $h0 = ['id' => 482, 'order_id' => 10482, 'holder_type' => 'user', 'holder_id' => 8, 'user_id' => 8, 'card_id' => 3, 'charge_id' => 'ch-1', 'held_cents' => 3227, 'captured_cents' => 3227, 'why' => '', 'closed_at' => '2026-12-24 14:19:00', 'updated_at' => '2026-12-24 14:19:00'];
    $it = fn ($k, $t, $c, $tax, $held, $st) => ['kind' => $k, 'title' => $t, 'cents' => $c, 'tax_cents' => $tax, 'held' => $held, 'state' => $st, 'why' => ''];
    $ok = CartHoldEmails::compose($pdo, $h0 + ['state' => 'captured'], [$it('personal_plus', 'Personal Plus', 495, 0, 0, 'done'), $it('storage_50', '+50 GB storage', 595, 0, 0, 'done'), $it('go_code', 'Garage sale', 495, 43, 0, 'done'), $it('domain_purchase', 'samrivera-photos.com', 1599, 0, 1, 'done')]);
    $none = CartHoldEmails::compose($pdo, $h0 + ['state' => 'timed_out', 'captured_cents' => 0], [$it('personal_plus', 'Personal Plus', 495, 0, 0, 'cancelled'), $it('storage_50', '+50 GB storage', 595, 0, 0, 'cancelled'), $it('go_code', 'Garage sale', 495, 43, 0, 'cancelled'), $it('domain_purchase', 'samrivera-photos.com', 1599, 0, 1, 'cancelled')]);
    foreach (['emailok' => $ok, 'emailnone' => $none] as $n => $m) {
        $head = '<div style="font:13px/1.5 Segoe UI,Roboto,Arial,sans-serif;color:#555;padding:12px 16px;border-bottom:1px solid #ddd;background:#fff"><b>From</b> Traversence &lt;orders@traversence.com&gt;<br><b>To</b> ' . htmlspecialchars(implode(', ', $m['to'])) . '<br><b>Subject</b> ' . htmlspecialchars($m['subject']) . '</div>';
        file_put_contents($dir . '/' . $n . '.html', '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><body style="margin:0;background:#fff">' . $head . $m['html'] . '</body>');
        file_put_contents($dir . '/' . $n . '.txt', 'Subject: ' . $m['subject'] . "\n\n" . $m['text']);
    }
    echo "Rendered to $dir\n";
}
echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
