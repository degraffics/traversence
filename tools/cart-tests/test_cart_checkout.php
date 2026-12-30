<?php
// tools/cart-tests/test_cart_checkout.php <root>: #2372 R3b-1, a member's Place order and its result states (app/lib/CartCheckout.php, the hold_* actions
// of website/api/go-codes.php, app/ui/cart-page.php). <root> holds app/ and website/ (the live mirror with the release over it). The database and the
// stand-in for Intuit are test_cart_hold's (QuickBooks' sandbox mode, QB_TEST_API on 127.0.0.1, which reaches nobody: R29), with the cart_lines
// migration over them so CartLines::ready() is true. Covers: Review's quote from the cart's own lines (a setup folded into its pack, a line that waits
// or can't be bought left out), place() (changed, the tax round trip null → tax → placed, a cart with nothing taxed placed at once, declined, no
// answer, a second press the same order), view()'s states (open, slow, failed, captured, partial, voided, timed_out), the endpoint refusing while
// CartHold is off, and the page's ids each once.
declare(strict_types=1);
$root = rtrim((string) ($argv[1] ?? ''), '/'); if (str_ends_with($root, '/app')) $root = substr($root, 0, -4);
if (!is_file($root . '/app/lib/CartHold.php')) { fwrite(STDERR, "usage: php test_cart_hold.php <root>\n"); exit(2); }
$pass = 0; $fail = 0;
$t = function (string $n, bool $ok, $got = null) use (&$pass, &$fail) { if ($ok) { $pass++; echo "  ok  $n\n"; } else { $fail++; echo "FAIL  $n" . ($got !== null ? ' - ' . mb_substr(is_string($got) ? $got : json_encode($got), 0, 400) : '') . "\n"; } };
$thrown = function (callable $f): string { try { $f(); return ''; } catch (Throwable $e) { return $e->getMessage(); } };

// ---- the stand-in and the database ----------------------------------------------------------------------------------------------------
$tmp = sys_get_temp_dir() . '/carthold-' . getmypid(); @mkdir($tmp);
$log = $tmp . '/requests.log'; $stateF = $tmp . '/state.json'; @unlink($log); @unlink($stateF); touch($log);
$port = 19000 + getmypid() % 1000;
$proc = proc_open([PHP_BINARY, '-S', '127.0.0.1:' . $port, __DIR__ . '/qb-hold-standin.php'], [1 => ['file', $tmp . '/server.out', 'a'], 2 => ['file', $tmp . '/server.out', 'a']], $pipes, null, ['QBP_LOG' => $log, 'QBP_STATE' => $stateF]);
for ($i = 0; $i < 50 && !@fsockopen('127.0.0.1', $port); $i++) usleep(100000);
register_shutdown_function(function () use ($proc) { proc_terminate($proc); });
$reqs = fn () => array_values(array_filter(array_map(fn ($l) => json_decode($l, true), file($log, FILE_IGNORE_NEW_LINES) ?: [])));
$state = fn () => json_decode((string) @file_get_contents($stateF), true) ?: [];
$setState = function (array $v) use ($stateF, $state) { file_put_contents($stateF, json_encode($v + $state())); };

$host = getenv('DB_HOST') ?: '127.0.0.1'; $user = getenv('DB_USERNAME') ?: 'tv'; $pw = getenv('DB_PASSWORD') ?: 'tv';
$adm = new PDO("mysql:host=$host", $user, $pw, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$adm->exec('DROP DATABASE IF EXISTS cart_hold_test'); $adm->exec('CREATE DATABASE cart_hold_test');
foreach (['DB_HOST' => $host, 'DB_DATABASE' => 'cart_hold_test', 'DB_USERNAME' => $user, 'DB_PASSWORD' => $pw, 'APP_SECRET' => 'cart-hold-test', 'QB_ENV' => '',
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

// ---- R3b-1's own setup: the cart's columns (the cart_lines migration, run as test_cart_lines reads it) and the code under test ------------------------
$mig = 'app/migrations/2027-04-01_cart_lines.sql';
$sql = is_file($root . '/' . $mig) ? file_get_contents($root . '/' . $mig) : (string) @file_get_contents(__DIR__ . '/2027-04-01_cart_lines.sql');
if ($sql === '') { fwrite(STDERR, "the migration $mig is neither in <root> nor beside this test\n"); exit(2); }
$mc = new PDO("mysql:host=$host;dbname=cart_hold_test", $user, $pw, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);   // the site's runner's way (multi-statement lines)
foreach (array_filter(array_map('trim', preg_split('/;\s*$/m', (string) preg_replace('/^--.*$/m', '', $sql)))) as $q) { $st = $mc->query($q); if ($st) $st->closeCursor(); }
foreach (["ALTER TABLE subscriptions ADD price_cents INT DEFAULT 0", "ALTER TABLE subscriptions ADD current_period_end DATETIME NULL", "ALTER TABLE subscriptions ADD trial_until DATETIME NULL",
    "CREATE TABLE subscription_addons (id INT AUTO_INCREMENT PRIMARY KEY, sub_id INT, addon VARCHAR(30), qty INT, month_cents INT, remove_at_end TINYINT DEFAULT 0)",
    "CREATE TABLE account_domains (id INT AUTO_INCREMENT PRIMARY KEY, domain VARCHAR(190), status VARCHAR(20), owner_type VARCHAR(10), owner_id INT)",
    "CREATE TABLE wallet_cards (id INT AUTO_INCREMENT PRIMARY KEY, owner_type VARCHAR(10), owner_id INT, card_ref VARCHAR(80), label VARCHAR(60), exp VARCHAR(7), is_default TINYINT DEFAULT 0, env VARCHAR(12) DEFAULT '', removed_at DATETIME NULL)",
    "CREATE TABLE wallet_assignments (id INT AUTO_INCREMENT PRIMARY KEY, card_id INT, item_type VARCHAR(20), item_id INT, ended_at DATETIME NULL)"] as $q) { try { $pdo->exec($q); } catch (Throwable) {} }
require_once $root . '/app/lib/CartCheckout.php';
CartHold::adapt('domain_purchase', new ScriptedHeld());   // R2's domain adapter registered itself on the require: the test drives the registration
$t('CartLines::ready() once the migration has run', CartLines::ready($pdo));
$O = ['uid' => 7, 'guest' => ''];   // Pat's GO Codes
$dom = function (string $name, int $cents) use ($pdo): int {
    $pdo->prepare("INSERT INTO domain_cart (user_id, owner_type, owner_id, kind, domain, price_cents, cost_cents, renew_cents, renew_cost_cents, who, created_at) VALUES (7, 'user', 7, 'purchase', ?, ?, 999, ?, 999, '{}', NOW())")->execute([$name, $cents, $cents]);
    $id = (int) $pdo->lastInsertId();
    $pdo->prepare("INSERT INTO cart_plans (user_id, owner_type, owner_id, item, qty, cycle, created_at, checked_at) VALUES (7, 'oneoff', ?, 'domain_purchase', 1, 'year', NOW(), NOW())")->execute([$id]);
    return $id;
};
$clear = function () use ($pdo) { $pdo->exec("UPDATE qr_issued SET status = 'gone' WHERE status = 'cart'"); $pdo->exec('DELETE FROM cart_plans'); $pdo->exec('DELETE FROM domain_cart'); };

// a domain the test prices: its why (it can't be bought) or its waits, by ref
final class QuotedHeld extends ScriptedHeld
{
    public static array $q = [];
    public function price(PDO $pdo, array $line, array $holder): array
    {
        $x = self::$q[(string) $line['ref']] ?? [];
        if (($x['why'] ?? '') !== '') throw new InvalidArgumentException($x['why']);
        return $x + parent::price($pdo, $line, $holder);
    }
}
CartHold::adapt('domain_purchase', new QuotedHeld());
$charges = fn () => $sent('#/payments/charges$#');

echo "Review's quote: from the cart's own lines, each priced by its own adapter\n";
$g1 = $code($U, 500, 'Garage sale'); $d1 = $dom('patsgarage.com', 1599);
$pdo->exec("INSERT INTO cart_plans (user_id, owner_type, owner_id, item, qty, cycle, created_at) VALUES (7, 'user', 7, 'storage_50', 1, 'month', NOW()), (7, 'listing', 40, 'maps_location', 1, 'month', NOW())");
$q = CartCheckout::quote($pdo, 7, $U, $O);
$keys = array_column($q['lines'], 'key');
$byKind = array_column($q['lines'], null, 'kind');
$t('the GO Code and the domain, priced: $20.99 before tax, taxed (a GO Code is in it)', $keys === ['plan:' . (int) $pdo->query("SELECT id FROM cart_plans WHERE item = 'domain_purchase'")->fetchColumn(), 'code:' . $g1] && $q['subtotal_cents'] === 2099 && $q['taxed'] === true, $q);
$t('the domain is a held line, its ref the domain_cart row; the GO Code is not held', $byKind['domain_purchase']['held'] === true && $byKind['domain_purchase']['ref'] === (string) $d1 && $byKind['go_code']['held'] === false && $byKind['go_code']['ref'] === (string) $g1, $q);
$t('a pack with no plan (the cart says it waits) is never in Review\'s order', !array_filter($q['lines'], fn ($l) => $l['kind'] === 'storage_50' || $l['kind'] === 'pack'), $keys);
$ql = CartCheckout::quote($pdo, 7, $L, null);
$t('a listing\'s Maps add-on: its setup line is never a line of its own (CartPackShare puts it in the pack\'s price)', !array_filter($ql['lines'], fn ($l) => str_ends_with($l['key'], ':setup')) && !array_filter(CartLines::lines($pdo, 7, $L, null, null)['lines'], fn ($l) => !empty($l['setup']) && !empty($l['out'])), $ql);
QuotedHeld::$q[(string) $d1] = ['why' => 'patsgarage.com was registered by someone else.'];
$q2 = CartCheckout::quote($pdo, 7, $U, $O);
$dl = array_values(array_filter($q2['lines'], fn ($l) => $l['kind'] === 'domain_purchase'))[0] ?? [];
$t('a line its adapter refuses is listed with its words, out of the total', ($dl['why'] ?? '') === 'patsgarage.com was registered by someone else.' && $q2['subtotal_cents'] === 500, $q2);
QuotedHeld::$q[(string) $d1] = ['waits' => 'Waits for a plan'];
$q2 = CartCheckout::quote($pdo, 7, $U, $O);
$t('a line that waits is listed with its words, out of the total', (array_values(array_filter($q2['lines'], fn ($l) => $l['kind'] === 'domain_purchase'))[0]['waits'] ?? '') === 'Waits for a plan' && $q2['subtotal_cents'] === 500, $q2);
QuotedHeld::$q = [];
$sentQ = function (array $q): array { $o = []; foreach ($q['lines'] as $l) if ($l['why'] === '' && $l['waits'] === '') $o[$l['key']] = $l['cents']; return $o; };
$W = ['token' => 'tok-ck-1']; $Bm = ['name' => 'Pat', 'street' => '1 Main St', 'city' => 'Flagstaff', 'state' => 'AZ', 'zip' => '86001'];

echo "Place order: a price that moved, the tax round trip, the same press twice\n";
$n = count($reqs());
$bad = $sentQ($q); $bad['code:' . $g1] = 400;
$r = CartCheckout::place($pdo, 7, $U, $O, $bad, 43, $W, $Bm, $key());
$t('a price that moved: "changed" with a fresh quote, nothing sent to Intuit', ($r['result'] ?? '') === 'changed' && str_contains($r['why'], 'Garage sale') && str_contains($r['why'], 'Nothing was held or charged') && isset($r['quote']['lines']) && count($reqs()) === $n, $r);
$r = CartCheckout::place($pdo, 7, $U, $O, $sentQ($q) + ['code:999999' => 500], 43, $W, $Bm, $key());
$t('a line Review showed that left the cart: "changed"', ($r['result'] ?? '') === 'changed' && str_contains($r['why'], 'left the cart'), $r);
$c0 = $charges();
$r = CartCheckout::place($pdo, 7, $U, $O, $sentQ($q), null, $W, $Bm, $key());
$inv = $state()['invoices'] ?? []; $lastInv = end($inv) ?: [];
$t('the first press with GO Codes in it: "tax" with the invoice\'s own figure ($0.43 on the $5.00 GO Code), no words to show', ($r['result'] ?? '') === 'tax' && ($r['tax_cents'] ?? -1) === 43 && ($r['why'] ?? 'x') === '', $r);
$t('…and nothing was held: no authorization sent, no order left open, and that invoice kept (not voided) for the next press (R3b-3)', $charges() === $c0 && empty($lastInv['void']) && CartHold::locked($pdo, $U) === null, $lastInv);
$k2 = $key();
$r = CartCheckout::place($pdo, 7, $U, $O, $sentQ($q), 43, $W, $Bm, $k2);
$id = (int) ($r['id'] ?? 0); $h = $hold($id);
$t('the second press with that tax: one order, $21.42 held (the items and their $0.43), one authorization, on the kept invoice (no new one)', count($state()['invoices'] ?? []) === count($inv) && $id > 0 && (int) $h['held_cents'] === 2142 && (int) $h['tax_cents'] === 43 && $charges() === $c0 + 1, $r);
$r2 = CartCheckout::place($pdo, 7, $U, $O, $sentQ($q), 43, $W, $Bm, $key());
$t('a second press while it\'s open (a new key): the same order, never a second hold', (int) ($r2['id'] ?? 0) === $id && $charges() === $c0 + 1, $r2);
$r2 = CartCheckout::place($pdo, 7, $U, $O, $sentQ($q), 43, $W, $Bm, $k2);
$t('the same key again (Try again after a lost answer): the same order', (int) ($r2['id'] ?? 0) === $id && $charges() === $c0 + 1, $r2);
$r2 = CartCheckout::place($pdo, 7, $U, $O, $sentQ($q), null, $W, $Bm, $key());
$t('…even with the tax unknown: the open order is shown, no invoice made only to read a tax', (int) ($r2['id'] ?? 0) === $id && count($state()['invoices'] ?? []) === count($inv), $r2);

echo "The order as the page draws it (CartCheckout::view)\n";
ScriptedHeld::$script = [(string) $d1 => [['state' => 'pending', 'why' => 'Name.com hasn\'t answered yet.'], ['state' => 'pending'], ['state' => 'pending']]];
$v = CartCheckout::view($pdo, 7, $id);
$t('open: confirming, answered, not slow yet, the window\'s end and the order number given', $v['open'] && $v['state'] === 'confirming' && !$v['unanswered'] && !$v['slow'] && $v['until'] !== '' && $v['no'] !== '' && $v['email'] !== '', $v);
$it = array_column($v['items'], null, 'kind');
$t('each item\'s group and direct link: the GO Code to /qr/, the domain to its account\'s Domains', ($it['code']['link'] ?? '') === '/qr/' && ($it['domain']['label'] ?? '') === 'Domains' && ($it['domain']['link'] ?? '') !== '' && $it['domain']['held'] && $it['domain']['state'] === 'confirming', $v['items']);
$t('the kept total is the lines and their own tax ($21.42)', $v['kept_cents'] === 2142, $v);
$pdo->prepare('UPDATE cart_holds SET created_at = ? WHERE id = ?')->execute([date('Y-m-d H:i:s', time() - CartCheckout::SLOW_S - 1), $id]);
$v = CartCheckout::view($pdo, 7, $id);
$t('slow: a held item still confirming after ' . CartCheckout::SLOW_S . ' s (#resolving offers Keep trying and email me)', $v['open'] && $v['slow'], $v);
CartHold::keepTrying($pdo, 7, $id);
$t('Keep trying and email me is on the order', CartCheckout::view($pdo, 7, $id)['keep'] === true);
ScriptedHeld::$script = [(string) $d1 => [['state' => 'done']]];
$v = CartCheckout::view($pdo, 7, $id);
$t('captured: the domain done, $21.42 charged, closed, nothing to release', $v['state'] === 'captured' && !$v['open'] && $v['captured_cents'] === 2142 && $v['release'] === '' && $v['closed'] !== '', $v);
$t('placed and settled: the cart no longer has an open order', CartHold::locked($pdo, $U) === null);

echo "A failed item, then partial; cancelled; timed out; no answer\n";
$clear(); $g2 = $code($U, 500, 'Spring menu'); $d2 = $dom('brewhouse.net', 1800);
ScriptedHeld::$script = [(string) $d2 => [['state' => 'failed', 'why' => 'brewhouse.net was taken while you checked out.']]];
$q = CartCheckout::quote($pdo, 7, $U, $O);
$id = (int) (CartCheckout::place($pdo, 7, $U, $O, $sentQ($q), 43, ['token' => 'tok-ck-2'], $Bm, $key())['id'] ?? 0);
$v = CartCheckout::view($pdo, 7, $id);
$t('failed (#regfail): open, the failed item named, the kept total is the GO Code and its tax ($5.43)', $v['open'] && count($v['failed']) === 1 && str_starts_with($v['failed'][0], 'brewhouse.net') && $v['kept_cents'] === 543, $v);
CartHold::removeFailed($pdo, 7, $id);
$v = CartCheckout::view($pdo, 7, $id);
$t('removed, then partial: $5.43 of the $23.43 hold charged, with R1\'s release words', $v['state'] === 'partial' && $v['captured_cents'] === 543 && $v['held_cents'] === 2343 && $v['release'] === CartHold::RELEASE_WORDS, $v);
$t('…the removed domain is shown as removed, never charged', (array_column($v['items'], null, 'kind')['domain']['state'] ?? '') === 'removed');

$clear(); $d3 = $dom('patsplace.com', 1599);
ScriptedHeld::$script = [(string) $d3 => [['state' => 'pending'], ['state' => 'pending']]];
$q = CartCheckout::quote($pdo, 7, $U, $O); $c0 = count($state()['invoices'] ?? []);
$r = CartCheckout::place($pdo, 7, $U, $O, $sentQ($q), null, ['token' => 'tok-ck-3'], $Bm, $key());
$id = (int) ($r['id'] ?? 0);
$t('nothing taxed in it (a domain alone): placed on the first press, never a "tax" round trip, one invoice', $id > 0 && !isset($r['result']) && count($state()['invoices'] ?? []) === $c0 + 1, $r);
CartHold::cancel($pdo, 7, $id);
$v = CartCheckout::view($pdo, 7, $id);
$t('cancelled: voided, "You cancelled it", R1\'s whole-hold release words', $v['state'] === 'voided' && str_starts_with($v['why'], 'You cancelled it') && $v['release'] === CartHold::RELEASE_ALL, $v);

ScriptedHeld::$script = [(string) $d3 => [['state' => 'pending'], ['state' => 'pending'], ['state' => 'pending']]];
$id = (int) (CartCheckout::place($pdo, 7, $U, $O, $sentQ($q), 0, ['token' => 'tok-ck-4'], $Bm, $key())['id'] ?? 0);
CartHold::$now = time() + 601; CartHold::step($pdo, $id); CartHold::$now = null;
$v = CartCheckout::view($pdo, 7, $id);
$t('timed out (#timeout): closed at the 10 minutes, nothing charged, the release words', $v['state'] === 'timed_out' && $v['captured_cents'] === 0 && $v['release'] === CartHold::RELEASE_ALL, $v);

$setState(['down' => 4]);
$id = (int) (CartCheckout::place($pdo, 7, $U, $O, $sentQ($q), 0, ['token' => 'tok-ck-5'], $Bm, $key())['id'] ?? 0);
$setState(['down' => 4]);
$v = CartCheckout::view($pdo, 7, $id);
$t('no answer to the hold (#unknown): open and unanswered, so the page shows Check now', $v['open'] && $v['unanswered'], $v);
$setState(['down' => 0]); CartHold::cancel($pdo, 7, $id);

echo "Declined, and the payment service unreachable: nothing held, the cart unchanged\n";
$setState(['decline_token' => 'tok-ck-decl']);
$r = CartCheckout::place($pdo, 7, $U, $O, $sentQ($q), 0, ['token' => 'tok-ck-decl'], $Bm, $key());
$t('declined: "declined" with the bank\'s words, no open order', ($r['result'] ?? '') === 'declined' && $r['why'] !== '' && CartHold::locked($pdo, $U) === null, $r);
putenv('QB_TEST_API=http://127.0.0.1:1');   // nothing listens there: no answer from QuickBooks
$r = CartCheckout::place($pdo, 7, $U, $O, $sentQ($q), 0, ['token' => 'tok-ck-6'], $Bm, $key());
putenv('QB_TEST_API=http://127.0.0.1:' . $port);
$t('QuickBooks unreachable for the invoice: "unavailable" (#neterr), no open order', ($r['result'] ?? '') === 'unavailable' && CartHold::locked($pdo, $U) === null, $r);
$t('someone who may not pay for it can\'t view it', str_contains($thrown(fn () => CartCheckout::view($pdo, 8, $id)), 'isn\'t here'));
$t('every request reached only the stand-in (R29)', !array_filter($reqs(), fn ($x) => !str_starts_with((string) $x['host'], '127.0.0.1')));

echo "R3b-3: a tax-only press keeps its invoice for the next press; at most 5 unknown-tax presses per cart in 10 minutes (the CFO's Tier 4, move 23399)\n";
$invs = fn () => $state()['invoices'] ?? []; $voided = fn () => count(array_filter($invs(), fn ($i) => !empty($i['void'])));
$kept = fn () => $pdo->query("SELECT id, tax_cents FROM cart_holds WHERE kept_until IS NOT NULL")->fetchAll(PDO::FETCH_ASSOC);
$T = time() + 700; CartHold::$now = $T;   // a fresh 10 minutes: the presses above are outside it
CartHold::sweep($pdo);   // (anything kept above is let go first)
$clear(); $code($U, 495, 'Taco night');
$q = CartCheckout::quote($pdo, 7, $U, $O);
$i0 = count($invs()); $v0 = $voided(); $res = [];
for ($i = 0; $i < 5; $i++) $res[] = CartCheckout::place($pdo, 7, $U, $O, $sentQ($q), $i % 2 ? 1 : null, ['token' => 'tok-ck-t' . $i], $Bm, $key())['result'] ?? '';
$t('five tax-only presses (unknown, or a stale figure) each come back "tax" with one invoice; each new one voids the one kept before it, so one is kept', $res === array_fill(0, 5, 'tax') && count($invs()) === $i0 + 5 && $voided() === $v0 + 4 && count($kept()) === 1, [$res, count($invs()) - $i0, $voided() - $v0, $kept()]);
$m6 = $thrown(fn () => CartCheckout::place($pdo, 7, $U, $O, $sentQ($q), null, ['token' => 'tok-ck-t5'], $Bm, $key()));
$t('the sixth with the tax still unknown is refused with its reason, and no invoice is made', str_contains($m6, 'placing is paused for this cart') && str_contains($m6, 'Nothing was held or charged') && count($invs()) === $i0 + 5, $m6);
$kr = $kept()[0] ?? ['id' => 0, 'tax_cents' => -1];
foreach ([[(int) $kr['tax_cents'] + 7, $Bm, 'a wrong tax'], [(int) $kr['tax_cents'] + 1, $Bm, 'another wrong tax'], [(int) $kr['tax_cents'], ['zip' => '86004'] + $Bm, 'the right tax with a changed address']] as $n => [$wt, $wb, $what]) {
    $mw = $thrown(fn () => CartCheckout::place($pdo, 7, $U, $O, $sentQ($q), $wt, ['token' => 'tok-ck-w' . $n], $wb, $key()));
    $t("past the cap, $what is refused with its reason: no invoice made, none voided, the kept one left (Release & QA's No-go on ed8762ac)", str_contains($mw, 'placing is paused for this cart') && count($invs()) === $i0 + 5 && $voided() === $v0 + 4 && $kept() == [$kr], [$mw, count($invs()) - $i0, $voided() - $v0, $kept()]);
}
$r = CartCheckout::place($pdo, 7, $U, $O, $sentQ($q), (int) $kr['tax_cents'], ['token' => 'tok-ck-t6'], $Bm, $key());
$t('…but a press that brings the tax shown is never paused: it places the kept order on its own invoice, no new one, none voided', (int) ($r['id'] ?? 0) === (int) $kr['id'] && count($invs()) === $i0 + 5 && $voided() === $v0 + 4 && !$kept(), [$r, $kr]);
$h = CartHold::get($pdo, (int) $kr['id']);
$t('…the order held for its lines and that tax, and no longer kept', $h && (int) $h['held_cents'] === 495 + (int) $kr['tax_cents'] && $h['kept_until'] === null && in_array($h['state'], ['held', 'confirming', 'captured'], true), $h);
$thrown(fn () => CartHold::cancel($pdo, 7, (int) $kr['id']));

CartHold::$now = $T + 2 * CartCheckout::TAX_TRIES_S;   // a fresh 10 minutes again
$clear(); $code($U, 495, 'Brunch'); $q = CartCheckout::quote($pdo, 7, $U, $O);
$r = CartCheckout::place($pdo, 7, $U, $O, $sentQ($q), null, ['token' => 'tok-ck-t7'], $Bm, $key());
$i1 = count($invs()); $v1 = $voided();
$r2 = CartCheckout::place($pdo, 7, $U, $O, $sentQ($q), (int) $r['tax_cents'], ['token' => 'tok-ck-t8'], ['zip' => '86004'] + $Bm, $key());
$t('a changed address: the kept invoice is voided and a new one is made for the new address', count($invs()) === $i1 + 1 && $voided() === $v1 + 1, [$r2, count($invs()) - $i1, $voided() - $v1]);
if (isset($r2['id'])) $thrown(fn () => CartHold::cancel($pdo, 7, (int) $r2['id']));
CartHold::sweep($pdo);
$clear(); $code($U, 495, 'Supper club'); $q = CartCheckout::quote($pdo, 7, $U, $O);
$r = CartCheckout::place($pdo, 7, $U, $O, $sentQ($q), null, ['token' => 'tok-ck-t9'], $Bm, $key());
$v2 = $voided();
CartHold::$now += CartHold::KEEP_S + 1; CartHold::sweep($pdo);
$t('not placed within 10 minutes: the sweep voids the kept invoice and cancels its order', ($r['result'] ?? '') === 'tax' && $voided() === $v2 + 1 && !$kept(), [$r, $voided() - $v2, $kept()]);

$clear(); $dom('tacos.net', 1599); $q2 = CartCheckout::quote($pdo, 7, $U, $O);
CartHold::$now = $T;
$r = CartCheckout::place($pdo, 7, $U, $O, $sentQ($q2), null, ['token' => 'tok-ck-t10'], $Bm, $key());
$t('a cart with nothing taxed is never paused (it makes no tax-only invoice)', isset($r['id']), $r);
if (isset($r['id'])) $thrown(fn () => CartHold::cancel($pdo, 7, (int) $r['id']));
$t('another holder is not paused (the business\'s cart counts on its own)', (function () use ($pdo) { $r = new ReflectionMethod('CartCheckout', 'taxTries'); $r->setAccessible(true); return $r->invoke(null, $pdo, ['type' => 'listing', 'id' => 99]) === 0; })());
CartHold::$now = null;

echo "The endpoint and the page\n";
$api = (string) file_get_contents($root . '/website/api/go-codes.php');
$t('the cart\'s Place order follows CartHold::ON alone (on since support #58; its way back, ON false, is test_cart_switchon.php --off\'s)', (function () { $was = CartHold::$testOn; CartHold::$testOn = false; $r = CartHold::on() === CartHold::ON; CartHold::$testOn = $was; return $r; })());
preg_match("/case 'hold_quote':.*?case 'hold_cancel':(.*?)Response::success\(\['hold' => CartCheckout::view/s", $api, $m);
$gate = $m[1] ?? '';
$t('hold_* refuse while CartHold is off, before any of them reads or places (409 not_on), and need a member', $gate !== '' && strpos($gate, "if (!\$me)") < strpos($gate, 'CartHold::on()') && strpos($gate, "'not_on'") < strpos($gate, 'CartCheckout::quote') && strpos($gate, "'not_on'") < strpos($gate, 'CartCheckout::place'));
foreach (['hold_quote', 'hold_place', 'hold_view', 'hold_keep', 'hold_remove_failed', 'hold_cancel'] as $a) $t("the endpoint has $a", substr_count($api, "case '$a':") === 1);
$pg = (string) file_get_contents($root . '/app/ui/cart-page.php');
preg_match_all('/id="(tvc-[a-z0-9-]+)"/', $pg, $mm);
$dup = array_keys(array_filter(array_count_values($mm[1]), fn ($n) => $n > 1));
$t('the page: each id="tvc-…" appears once (' . count($mm[1]) . ' ids)', !$dup, $dup);
$t('the page: no alert(), confirm() or prompt() (R24)', !preg_match('/(?<![\w.])(alert|confirm|prompt)\(/', $pg));
$t('the page: Cancel order goes through TvAsk.gate', str_contains($pg, "TvAsk.gate(b, 'Cancel this order?"));
$t('the page: the tax round trip tells the buyer why a second press (nothing held yet), on Review beside the total', str_contains($pg, 'Nothing was held or charged yet: look over the new total, then press Place order again.') && str_contains($pg, "if (C.member && CO.taxNote) h += '<div class=\"notice wait\" role=\"status\">'"));
$t('the page: a member\'s tax row never reads the guest\'s order (CO.order is null for a member: the tax render\'s TypeError)', !str_contains($pg, 'm.known && CO.order.place'));
$t('?order=<id> (the order emails\' link, R3b-2) opens that order only through CartHold::view, which refuses anyone who may not pay for it; else the holder\'s open order', str_contains($pg, 'CartHold::view($pdo, (int) $me[\'id\'], $asked); $hold = $asked;') && str_contains($pg, '\'hold\' => $hold,'));
echo "The PM's design check (move 23379)\n";
$t('regfail\'s "Remove it and pay" is backed: the page sends hold_remove_failed, the endpoint calls CartHold::removeFailed, which exists (a failed item, not removePending)', str_contains($pg, "hact(b, 'hold_remove_failed')") && str_contains($api, "\$action === 'hold_remove_failed') CartHold::removeFailed(") && method_exists('CartHold', 'removeFailed'));
$t('…and no button calls removePending, which isn\'t built (no "Finish without")', !str_contains($pg, 'removePending') && !str_contains($api, 'removePending') && !str_contains($pg, 'Finish without'));
$t('the bottom bar isn\'t id="tvc-bar": consent.js owns that id (it styles it, removes it on Choices, and hides its own banner when one exists)', !str_contains($pg, 'id="tvc-bar"') && str_contains($pg, 'id="tvc-dock"'));
$t('the bottom bar never says "held" before Place order, and its step line stays one line', !str_contains($pg, "'held: '") && str_contains($pg, 'flex:none;text-align:center;font-size:.84rem;color:var(--mut);margin:0 0 .35rem;white-space:nowrap'));
$t('never an empty notice: a greyed press says its reason only when it has one, and a press that greys its own button isn\'t read as a greyed press', str_contains($pg, "if (b.title) TvAsk.say(b.title, { anchor: b }); }") && substr_count($pg, 'e.stopPropagation(); next(') === 2);

echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
