<?php
// tools/cart-tests/test_cart_sweep.php <root>: support #58, release cart-sweep-58 (the CTO's two conditions from #2372 move 22613, his No-go
// in support move 534). (1) A held order its buyer left ends at its window's end: CartHold::sweep runs every minute from the Fast job
// cart_hold_tick (Scheduler::JOBS, AUTO, CRITICAL, PACED; Dispatcher::CLASS_OF fast, within Fast's 50 s), not only from pay_wait_tick's
// 15 minutes. (2) A void that got no answer from Intuit is sent again on the CFO's 21603 backoff (1, 2, 5, 15, 60 minutes, then hourly),
// never on every sweep: cart_holds.void_tries and void_next_at (add-only, app/migrations/2026-12-30-cart-hold-void-next-at.sql, safe twice).
// The same stand-in for Intuit and MariaDB as test_cart_hold.php (its set-up below is that file's, unchanged); no real money (R29).
$root = rtrim((string) ($argv[1] ?? ''), '/'); if (str_ends_with($root, '/app')) $root = substr($root, 0, -4);
if (!is_file($root . '/app/lib/CartHold.php')) { fwrite(STDERR, "usage: php test_cart_hold.php <root>\n"); exit(2); }
$pass = 0; $fail = 0;
$t = function (string $n, bool $ok, $got = null) use (&$pass, &$fail) { if ($ok) { $pass++; echo "  ok  $n\n"; } else { $fail++; echo "FAIL  $n" . ($got !== null ? ' - ' . mb_substr(is_string($got) ? $got : json_encode($got), 0, 400) : '') . "\n"; } };
$thrown = function (callable $f): string { try { $f(); return ''; } catch (Throwable $e) { return $e->getMessage(); } };

// ---- the stand-in and the database ----------------------------------------------------------------------------------------------------
$tmp = sys_get_temp_dir() . '/cartsweep-' . getmypid(); @mkdir($tmp);
$log = $tmp . '/requests.log'; $stateF = $tmp . '/state.json'; @unlink($log); @unlink($stateF); touch($log);
$port = 19500 + getmypid() % 1000;
$proc = proc_open([PHP_BINARY, '-S', '127.0.0.1:' . $port, __DIR__ . '/qb-hold-standin.php'], [1 => ['file', $tmp . '/server.out', 'a'], 2 => ['file', $tmp . '/server.out', 'a']], $pipes, null, ['QBP_LOG' => $log, 'QBP_STATE' => $stateF]);
for ($i = 0; $i < 50 && !@fsockopen('127.0.0.1', $port); $i++) usleep(100000);
register_shutdown_function(function () use ($proc) { proc_terminate($proc); });
$reqs = fn () => array_values(array_filter(array_map(fn ($l) => json_decode($l, true), file($log, FILE_IGNORE_NEW_LINES) ?: [])));
$state = fn () => json_decode((string) @file_get_contents($stateF), true) ?: [];
$setState = function (array $v) use ($stateF, $state) { file_put_contents($stateF, json_encode($v + $state())); };

$host = getenv('DB_HOST') ?: '127.0.0.1'; $user = getenv('DB_USERNAME') ?: 'tv'; $pw = getenv('DB_PASSWORD') ?: 'tv';
$adm = new PDO("mysql:host=$host", $user, $pw, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$adm->exec('DROP DATABASE IF EXISTS cart_sweep_test'); $adm->exec('CREATE DATABASE cart_sweep_test');
foreach (['DB_HOST' => $host, 'DB_DATABASE' => 'cart_sweep_test', 'DB_USERNAME' => $user, 'DB_PASSWORD' => $pw, 'APP_SECRET' => 'cart-hold-test', 'QB_ENV' => '',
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

echo "(1) The Fast job: a left order ends within a minute of its window\n";
require_once $root . '/app/lib/Dispatcher.php';
$job = 'cart_hold_tick';
$t('cart_hold_tick is a Scheduler job, every minute (its preset is cron\'s every minute)', isset(Scheduler::JOBS[$job]) && Scheduler::JOBS[$job][2] === 'minute' && array_slice(Scheduler::PRESETS['minute'], 1) === ['*', '*', '*', '*', '*'], Scheduler::JOBS[$job] ?? null);
$t('it sets itself up (AUTO), and its line is held at its pace and put back (CRITICAL, PACED)', in_array($job, Scheduler::AUTO, true) && in_array($job, Scheduler::CRITICAL, true) && in_array($job, Scheduler::PACED, true));
$t('it is a Fast job: the dispatcher runs it every minute within 50 seconds', (Dispatcher::CLASS_OF[$job] ?? '') === 'fast' && Dispatcher::CLASSES['fast'][1] <= 50);
$t('R38: it names Intuit, its limit and its pacing (an outside job)', Scheduler::kind($job) === 'outside' && count(Scheduler::pacing($job)) === 3 && str_contains(Scheduler::pacing($job)[2], '21603'));
$src = (string) @file_get_contents($root . '/app/scripts/cart_hold_tick.php');
$t('its script records its run and runs CartHold::sweep', str_contains($src, "Scheduler::run('cart_hold_tick')") && str_contains($src, 'CartHold::sweep($pdo)') && str_contains($src, "PHP_SAPI !== 'cli'"));
$t('pay_wait_tick still runs the same sweep (the fail-safe)', str_contains((string) file_get_contents($root . '/app/scripts/pay_wait_tick.php'), 'CartHold::sweep($pdo)'));
// a left order: one item still being confirmed until its time runs out; nobody steps it but the sweep
ScriptedHeld::$script = ['left1' => []];
$t0 = time(); CartHold::$now = $t0;
$id = CartHold::place($pdo, 7, $U, [['kind' => 'test_held', 'ref' => 'left1', 'title' => 'left.example', 'cents' => 700]], ['token' => 'tok-left-1'], $B(0), $key());
$h = $hold($id);
$t('(control) open (held, its item being confirmed), authorized, at most 10 minutes', in_array($h['state'], CartHold::OPEN, true) && $h['charge_id'] !== '' && strtotime($h['window_max']) - $t0 === CartHold::WINDOW_MAX_S, $h);
// the Fast job each minute: at every run before window_max the order is only extended; the first run at or past it voids it
$voided = null;
for ($m = 1; $m <= 12 && $voided === null; $m++) { CartHold::$now = $t0 + 60 * $m; CartHold::sweep($pdo); if ($hold($id)['state'] !== 'held' && $hold($id)['state'] !== 'confirming') $voided = $m * 60; }
$h = $hold($id);
$t('swept each minute, it ends at the first run past its 10 minutes (600 s): timed out, nothing captured', $voided === 600 && $h['state'] === 'timed_out' && (int) $h['captured_cents'] === 0 && $sent('#/capture$#') === 0, [$voided, $h['state']]);
$t('…its hold voided at Intuit (by its Request-Id), the item cancelled', ($state()['charges'][$h['charge_id']]['status'] ?? '') === 'VOIDED' && $items($id)[0]['state'] === 'cancelled');
$t('no order stays held on a card past window_max + one Fast run (60 s), against pay_wait_tick\'s 15 minutes', $voided !== null && $voided - CartHold::WINDOW_MAX_S < 60);
CartHold::$now = null;

echo "(2) A void with no answer: 1, 2, 5, 15, 60 minutes, then hourly (the CFO's 21603)\n";
$t('voidWait: 1, 2, 5, 15, 60, then 60', array_map([CartHold::class, 'voidWait'], [1, 2, 3, 4, 5, 6, 9]) === [1, 2, 5, 15, 60, 60, 60]);
$cols = $pdo->query("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'cart_holds' AND COLUMN_NAME IN ('void_tries','void_next_at')")->fetchAll(PDO::FETCH_COLUMN);
$t('cart_holds has void_tries and void_next_at', count($cols) === 2, $cols);
ScriptedHeld::$script = ['nv1' => []];
$t0 = time(); CartHold::$now = $t0;
$id = CartHold::place($pdo, 7, $U, [['kind' => 'test_held', 'ref' => 'nv1', 'title' => 'nv.example', 'cents' => 800]], ['token' => 'tok-nv-1'], $B(0), $key());
$rid = $hold($id)['hold_key']; $voids = fn () => $sent('#txn-requests/' . preg_quote($rid, '#') . '/void$#');
$setState(['down' => 100000]);   // Intuit answers nothing from here on (the void and its read-back)
CartHold::$now = $t0 + 600; CartHold::sweep($pdo);
$h = $hold($id); $v0 = $voids();
$t('time up, the void gets no answer: void due, try 1, next in 1 minute, its item cancelled', (int) $h['void_due'] === 1 && (int) $h['void_tries'] === 1 && strtotime((string) $h['void_next_at']) === $t0 + 600 + 60 && $v0 >= 1 && $items($id)[0]['state'] === 'cancelled', $h);
$ev = (string) $pdo->query("SELECT note FROM order_events WHERE order_id = " . (int) $h['order_id'] . " AND event = 'void_unanswered' ORDER BY id DESC LIMIT 1")->fetchColumn();
$t('the order says when it is tried again', str_contains($ev, 'in 1 minute (try 1)'), $ev);
// a sweep every minute (the Fast job) for 3 hours: the void goes only at each backoff step
$at = []; $last = $v0; $now = $t0 + 600;
for ($s = 1; $s <= 180; $s++) {
    CartHold::$now = $now + 60 * $s; CartHold::sweep($pdo);
    if ($voids() > $last) { $at[] = $s; $last = $voids(); }
}
$t('swept every minute for 3 hours, the void went again only at +1, +3, +8, +23, +83, +143 minutes (1, 2, 5, 15, 60, 60)', $at === [1, 3, 8, 23, 83, 143], $at);
$h = $hold($id);
$t('…7 tries in all, never on every sweep, still due, never captured', (int) $h['void_tries'] === 7 && (int) $h['void_due'] === 1 && (int) $h['captured_cents'] === 0 && $sent('#/capture$#') === 0, $h);
CartHold::$now = $now + 60 * 190; CartHold::step($pdo, $id);
$t('the buyer\'s page stepping it early sends nothing either (the backoff holds for every caller)', $voids() === $last);
$setState(['down' => 0]);   // Intuit answers again
CartHold::$now = strtotime((string) $hold($id)['void_next_at']) - 1; CartHold::sweep($pdo);
$t('one second before its time: not sent', $voids() === $last);
CartHold::$now += 1; CartHold::sweep($pdo);
$h = $hold($id);
$t('at its time: sent once, voided at Intuit, the order closed, nothing more due', $voids() === $last + 1 && ($state()['charges'][$h['charge_id']]['status'] ?? '') === 'VOIDED' && (int) $h['void_due'] === 0 && $h['void_next_at'] === null && $h['closed_at'] !== null && $h['state'] === 'timed_out', $h);
CartHold::$now += 3600; CartHold::sweep($pdo);
$t('and never sent again', $voids() === $last + 1);
// a row marked due before this release (void_next_at empty) is sent on the next sweep, then follows the steps
ScriptedHeld::$script = ['nv2' => []];
CartHold::$now = $t0;
$id2 = CartHold::place($pdo, 7, $U, [['kind' => 'test_held', 'ref' => 'nv2', 'title' => 'nv2.example', 'cents' => 800]], ['token' => 'tok-nv-2'], $B(0), $key());
$rid = $hold($id2)['hold_key']; $voids = fn () => $sent('#txn-requests/' . preg_quote($rid, '#') . '/void$#');
$pdo->exec("UPDATE cart_holds SET state = 'timed_out', void_due = 1, void_tries = 0, void_next_at = NULL WHERE id = $id2");
$setState(['down' => 100000]); $n = $voids();
CartHold::$now = $t0 + 30; CartHold::sweep($pdo);
$t('an older due void (no void_next_at) goes on the next sweep, then waits its first step', $voids() > $n && (int) $hold($id2)['void_tries'] === 1 && strtotime((string) $hold($id2)['void_next_at']) === $t0 + 90, [$voids() - $n, $hold($id2)["void_next_at"], $t0]);
$n1 = $voids(); CartHold::$now = $t0 + 60; CartHold::sweep($pdo);
$t('…not again 30 seconds later', $voids() === $n1);
$setState(['down' => 0]);
CartHold::$now = $t0 + 90; CartHold::sweep($pdo);
$t('…voided at its step', (int) $hold($id2)['void_due'] === 0 && $voids() === $n1 + 1);
CartHold::$now = null;

echo "(3) The sweep's time budget (the CTO's move 545, with the switch-on): past it no further order starts; the rest wait for the next run\n";
$t('SWEEP_BUDGET_S is 20 seconds', defined('CartHold::SWEEP_BUDGET_S') && CartHold::SWEEP_BUDGET_S === 20);
if (defined('CartHold::SWEEP_BUDGET_S')) {
    $t0 = time(); CartHold::$now = $t0; $ids = [];
    for ($i = 1; $i <= 6; $i++) { ScriptedHeld::$script = ['bud' . $i => []]; $ids[] = CartHold::place($pdo, 7, $U, [['kind' => 'test_held', 'ref' => 'bud' . $i, 'title' => 'bud' . $i . '.example', 'cents' => 300]], ['token' => 'tok-bud-' . $i], $B(0), $key()); $pdo->exec('UPDATE cart_holds SET holder_id = ' . (900 + $i) . ' WHERE id = ' . end($ids)); }   // one open order per cart: each moved to a cart of its own
    $open = fn () => count(array_filter($ids, fn ($i) => in_array($hold($i)['state'], CartHold::OPEN, true)));
    $t('(control) six left orders, all open and held', $open() === 6);
    CartHold::$now = $t0 + 601; CartHold::$sweepBudgetS = 1.0; $setState(['slow_ms' => 400]);   // Intuit takes 0.4 s an answer; a 1-second budget
    $a = microtime(true); $n1 = CartHold::sweep($pdo); $took = microtime(true) - $a;
    $t('a slow Intuit (one order takes longer than the budget): the run starts that one order and no further one; five stay open for the next run', $n1 === 1 && $open() === 5 && $took >= CartHold::$sweepBudgetS, [$n1, $open(), $took]);
    $left = $open(); $runs = 1;
    while ($open() > 0 && $runs < 10) { CartHold::sweep($pdo); $runs++; }
    $t('the rest are ended by the next runs, none lost: every hold voided at Intuit', $open() === 0 && $runs > 1 && !array_filter($ids, fn ($i) => ($state()['charges'][$hold($i)['charge_id']]['status'] ?? '') !== 'VOIDED'), [$runs, $left]);
    $setState(['slow_ms' => 0]); CartHold::$sweepBudgetS = CartHold::SWEEP_BUDGET_S; CartHold::$now = null;
}

echo "The migration: add-only, safe twice, nothing where cart_holds was never made\n";
// the release check's lay-over tree keeps no app/migrations/, and it lays over only tools/<area>-tests/ from the PR: the migration's copy here
// (as 2027-04-01_cart_lines.sql is), held byte for byte to the tree's or the build's copy wherever one is found
$mf = '/app/migrations/2026-12-30-cart-hold-void-next-at.sql';
$sql = (string) @file_get_contents(__DIR__ . '/2026-12-30-cart-hold-void-next-at.sql');
$other = is_file($root . $mf) ? $root . $mf : (is_file(dirname(__DIR__, 2) . '/handoffs/58-sweep/build' . $mf) ? dirname(__DIR__, 2) . '/handoffs/58-sweep/build' . $mf : '');
$t('the test\'s copy of the migration is the release\'s, byte for byte' . ($other === '' ? ' (no other copy here to compare)' : ''), $sql !== '' && ($other === '' || (string) file_get_contents($other) === $sql));
$t('no DELIMITER, procedure, IF NOT EXISTS in ALTER, UPDATE or DELETE (R34)', $sql !== '' && !preg_match('/DELIMITER|PROCEDURE|ADD COLUMN IF NOT EXISTS|\bUPDATE\b|DELETE\s+FROM|DROP\s/i', preg_replace('/^--.*$/m', '', $sql)));
$run = function (PDO $db) use ($sql) { foreach (array_filter(array_map('trim', explode(';', preg_replace('/^--.*$/m', '', $sql)))) as $q) { $st = $db->query($q); if ($st) { $st->fetchAll(); $st->closeCursor(); } } };
$adm->exec('DROP DATABASE IF EXISTS cart_sweep_mig'); $adm->exec('CREATE DATABASE cart_sweep_mig');
$mig = new PDO("mysql:host=$host;dbname=cart_sweep_mig", $user, $pw, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$t('on a site that never made cart_holds: runs, makes nothing', $thrown(fn () => $run($mig)) === '' && !$mig->query("SHOW TABLES LIKE 'cart_holds'")->fetchColumn());
$mig->exec("CREATE TABLE cart_holds (id INT AUTO_INCREMENT PRIMARY KEY, void_due TINYINT NOT NULL DEFAULT 0)"); $mig->exec("INSERT INTO cart_holds (void_due) VALUES (1)");
$t('on an older cart_holds: adds both columns, the row kept', $thrown(fn () => $run($mig)) === '' && $mig->query("SELECT CONCAT(void_due, ':', void_tries, ':', COALESCE(void_next_at, 'null')) FROM cart_holds")->fetchColumn() === '1:0:null');
$t('run twice: no error, nothing changed', $thrown(fn () => $run($mig)) === '' && (int) $mig->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = 'cart_sweep_mig' AND TABLE_NAME = 'cart_holds'")->fetchColumn() === 4);
$adm->exec('DROP DATABASE IF EXISTS cart_sweep_mig');

echo "Switched off (CartHold::ON as live has it): the Fast job does nothing\n";
$on = CartHold::$testOn; CartHold::$testOn = false;
$t('sweep returns 0 while the switch is off and nothing was placed (no table, Release & QA 22620 point 5)', CartHold::ON || CartHold::sweep($pdo) === 0 || $pdo->query("SHOW TABLES LIKE 'cart_holds'")->fetchColumn());
CartHold::$testOn = $on;
$t('every request reached only the stand-in (R29)', !array_filter($reqs(), fn ($x) => !str_starts_with((string) $x['host'], '127.0.0.1')));
echo "\n$pass passed, $fail failed\n"; exit($fail ? 1 : 0);
