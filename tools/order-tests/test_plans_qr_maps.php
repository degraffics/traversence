<?php
// tools/order-tests/test_plans_qr_maps.php <root>: the QR plan and the Maps add-on bought end to end (#90; commercial §1.3,
// §2): the QR plan monthly ($14.95) and yearly ($119.40, not 10 months), held beside Personal Plus; the Maps add-on on a
// Basic listing, $50 a month a location with its $125 setup a location charged once (key sub<id>-maps-setup-<aid>) and
// never at renewal; refused below Basic; the cart's lines and due-now; member_plans active and canceled; no real money
// (QB_ENV=mock; a test account in production is refused by guardReal). <root> holds app/ (the live lib with the release's
// files over it). No database server: SQLite in memory, MySQL's few words rewritten.
declare(strict_types=1);
$root = rtrim($argv[1] ?? '', '/');
putenv('QB_ENV=mock'); putenv('BILLING_NOW=2026-12-15');
require_once $root . '/app/lib/Billing.php';
require_once $root . '/app/lib/CartPlans.php';
require_once $root . '/app/lib/ShortCodes.php';

final class LitePDO extends PDO
{
    public function prepare(string $q, array $o = []): PDOStatement|false { return parent::prepare(self::fix($q), $o); }
    public function query(string $q, ?int $m = null, mixed ...$a): PDOStatement|false { return parent::query(self::fix($q)); }
    private static function fix(string $q): string
    {
        $q = str_replace(['NOW()', 'LEAST('], ["datetime('now')", 'MIN('], $q);
        $q = preg_replace('/VALUES\((\w+)\)/', 'excluded.$1', $q);
        return preg_replace('/ON DUPLICATE KEY UPDATE/', 'ON CONFLICT DO UPDATE SET', $q);
    }
}
$pdo = new LitePDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->sqliteCreateFunction('CONCAT', fn (...$a) => implode('', $a));
foreach ([
    "CREATE TABLE users (id INTEGER PRIMARY KEY, email TEXT, display_name TEXT, is_test INT DEFAULT 1)",
    "CREATE TABLE entities (id INTEGER PRIMARY KEY, name TEXT, owner_user_id INT, plan_tier TEXT DEFAULT 'free')",
    "CREATE TABLE listing_access (entity_id INT, user_id INT, access_level TEXT)",
    "CREATE TABLE subscriptions (id INTEGER PRIMARY KEY AUTOINCREMENT, owner_type TEXT, owner_id INT, plan TEXT, cycle TEXT, status TEXT, price_cents INT,
       trial_ends TEXT, period_start TEXT, period_end TEXT, cancel_at_end INT DEFAULT 0, next_plan TEXT, payer_id INT, bill_name TEXT, bill_email TEXT,
       wallet TEXT DEFAULT '', card_id TEXT DEFAULT '', card_label TEXT DEFAULT '', created_by INT, fails INT DEFAULT 0, next_try TEXT, notices TEXT DEFAULT '',
       ended_at TEXT, end_reason TEXT, promo_id INT, promo_percent INT DEFAULT 0, promo_left INT DEFAULT 0, self_trial INT DEFAULT 0, month_only INT DEFAULT 0)",
    "CREATE TABLE subscription_addons (id INTEGER PRIMARY KEY AUTOINCREMENT, sub_id INT, addon TEXT, qty INT, month_cents INT, remove_at_end INT DEFAULT 0)",
    "CREATE TABLE subscription_charges (id INTEGER PRIMARY KEY AUTOINCREMENT, sub_id INT, kind TEXT, amount_cents INT, items TEXT, status TEXT, error TEXT DEFAULT '',
       charge_id TEXT, receipt_id TEXT, req_key TEXT UNIQUE, created_at TEXT DEFAULT CURRENT_TIMESTAMP)",
    "CREATE TABLE test_records (id INTEGER PRIMARY KEY)",
    "CREATE TABLE member_plans (user_id INT, product TEXT, status TEXT, source TEXT, UNIQUE (user_id, product))",
    "CREATE TABLE cart_plans (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INT, owner_type TEXT, owner_id INT, item TEXT, qty INT, cycle TEXT, created_at TEXT, UNIQUE (user_id, owner_type, owner_id, item))",
] as $sql) $pdo->exec($sql);
$pdo->exec("INSERT INTO users (id, email, display_name) VALUES (1, 'a@test.invalid', 'Ann'), (2, 'b@test.invalid', 'Bo'), (3, 'c@test.invalid', 'Cy')");
$pdo->exec("INSERT INTO entities (id, name, owner_user_id) VALUES (10, 'Basic Cafe', 2), (11, 'Free Shop', 3)");

$ok = 0; $n = 0;
$check = function (string $name, bool $c) use (&$ok, &$n) { $n++; if ($c) $ok++; echo ($c ? 'ok  ' : 'FAIL') . " $name\n"; };
$throws = function (callable $f, string $needle = ''): string { try { $f(); return ''; } catch (Throwable $e) { return $needle === '' || str_contains($e->getMessage(), $needle) ? $e->getMessage() : 'other: ' . $e->getMessage(); } };
$charges = function (int $sid) use ($pdo): array { $st = $pdo->prepare("SELECT req_key, amount_cents, charge_id, status FROM subscription_charges WHERE sub_id = ? ORDER BY id"); $st->execute([$sid]); return $st->fetchAll(PDO::FETCH_ASSOC); };

// ---- prices -----------------------------------------------------------------------------------------------------------
$check('QR plan monthly is $14.95', Billing::planPrice('qr_plan', 'month') === 1495);
$check('QR plan yearly is $119.40 (an override, not 10 months)', Billing::planPrice('qr_plan', 'year') === 11940);
$check('other plans keep 10 months for 12', Billing::planPrice('personal_plus', 'year') === 4950);
$check('Maps add-on is $50 a month a location', Billing::addonPrice('maps_location', 'month', 3) === 15000);

// ---- the QR plan, monthly, beside Personal Plus ------------------------------------------------------------------------
$plus = Billing::start($pdo, 1, 'user', 1, 'personal_plus', 'month', [], 'tok-plus-4242');
$qr = Billing::start($pdo, 1, 'user', 1, 'qr_plan', 'month', [], 'tok-qr-4242');
$check('both plans held, each its own row', (int) $plus['id'] !== (int) $qr['id'] && $plus['status'] === 'active' && $qr['status'] === 'active');
$check('current() reads the main plan apart from the QR plan', Billing::current($pdo, 'user', 1)['plan'] === 'personal_plus' && Billing::current($pdo, 'user', 1, 'qr')['plan'] === 'qr_plan');
$c = $charges((int) $qr['id']);
$check('QR monthly charged $14.95 once, in the mock (no real money)', count($c) === 1 && (int) $c[0]['amount_cents'] === 1495 && str_starts_with((string) $c[0]['charge_id'], 'MCH-'));
$check('the paid QR plan writes member_plans active', ShortCodes::memberPlan($pdo, 1) === 'active' && ShortCodes::memberDynamic($pdo, 1));
$check('a second QR plan is refused', $throws(fn () => Billing::start($pdo, 1, 'user', 1, 'qr_plan', 'month', [], 'tok-x-4242'), 'QR plan already') !== '');
$check('the QR plan can\'t be a change of the main plan', $throws(fn () => Billing::changePlan($pdo, (int) $plus['id'], 'qr_plan')) !== '');
$check('the allowance still reads Personal Plus', Billing::allowance($pdo, 'user', 1)['plan'] === 'personal_plus');

// ---- the QR plan, yearly, through the cart --------------------------------------------------------------------------
CartPlans::add($pdo, 2, 'user', 2, 'qr_plan', 'year');
$g = CartPlans::groups($pdo, 2);
$check('cart: the QR plan yearly is its own group, $119.40 due now', count($g) === 1 && $g[0]['kind'] === 'qr' && $g[0]['card'] === 'new' && $g[0]['due_now'] === 11940);
$done = CartPlans::pay($pdo, 2, ['tok-cart-4242']);
$qy = Billing::current($pdo, 'user', 2, 'qr');
$check('cart pay: the yearly QR plan starts at $119.40 a year, the cart empties', $done === ['Your QR plan'] && $qy && $qy['cycle'] === 'year' && (int) $qy['price_cents'] === 11940 && CartPlans::groups($pdo, 2) === []);
$check('the order shows in the records (a paid charge, start)', ($charges((int) $qy['id'])[0]['status'] ?? '') === 'paid');

// ---- the Maps add-on --------------------------------------------------------------------------------------------------
$check('Maps refused in the cart below Basic', $throws(fn () => CartPlans::add($pdo, 3, 'listing', 11, 'maps_location'), 'Basic Partner') !== '');
$check('Maps refused on a personal plan', Billing::addonWhyNot('maps_location', 'personal_pro') !== '');
CartPlans::add($pdo, 2, 'listing', 10, 'basic');
CartPlans::add($pdo, 2, 'listing', 10, 'maps_location');
CartPlans::add($pdo, 2, 'listing', 10, 'maps_location');   // a second location: qty stacks
$g = CartPlans::groups($pdo, 2);
$setup = array_values(array_filter($g[0]['lines'], fn ($l) => !empty($l['setup'])));
$check('cart: 2 locations stacked, setup a due-now line of $250', count($setup) === 1 && $setup[0]['cents'] === 25000 && $setup[0]['kind'] === 'oneoff');
$check('cart: due now = Basic $29.95 + 2 × $50 + $250 setup', $g[0]['due_now'] === 2995 + 10000 + 25000);
CartPlans::pay($pdo, 2, ['tok-biz-4242']);
$b = Billing::current($pdo, 'listing', 10);
$c = $charges((int) $b['id']);
$check('listing plan with Maps started: one charge with its setup', count($c) === 1 && (int) $c[0]['amount_cents'] === 37995);

// one more location added later: rest of period + setup once, under its own key
$aidBefore = (int) $pdo->query('SELECT MAX(id) FROM subscription_addons')->fetchColumn();
Billing::addAddon($pdo, (int) $b['id'], 'maps_location', 1);
$c = $charges((int) $b['id']); $last = end($c);
$check('a later location: key sub<id>-maps-setup-<aid>', $last['req_key'] === 'sub' . $b['id'] . '-maps-setup-' . ($aidBefore + 1));
$check('a later location: its setup $125 plus the rest of the period', (int) $last['amount_cents'] === 12500 + Billing::previewAddon($b, 'maps_location', 1) - 12500 && (int) $last['amount_cents'] > 12500);

// renewal: never the setup again
putenv('BILLING_NOW=' . $b['period_end']);
$r = Billing::renew($pdo, Billing::get($pdo, (int) $b['id']));
$c = $charges((int) $b['id']); $ren = end($c);
$check('renewal: renewed, Basic + 3 locations, no setup', $r === 'renewed' && (int) $ren['amount_cents'] === 2995 + 15000 && !str_contains((string) $pdo->query("SELECT items FROM subscription_charges WHERE id = (SELECT MAX(id) FROM subscription_charges)")->fetchColumn(), 'setup'));

// QR renews, then ends: member_plans follows
$qrS = Billing::get($pdo, (int) $qr['id']);
putenv('BILLING_NOW=' . $qrS['period_end']);
$check('QR renewal charges $14.95, stays active', Billing::renew($pdo, $qrS) === 'renewed' && ShortCodes::memberPlan($pdo, 1) === 'active');
Billing::endNow($pdo, (int) $qr['id'], 'test');
$check('the QR plan ended: member_plans canceled, Personal Plus untouched', ShortCodes::memberPlan($pdo, 1) === 'canceled' && Billing::current($pdo, 'user', 1)['plan'] === 'personal_plus');

// ---- no real money (R29) ----------------------------------------------------------------------------------------------
QuickBooksPay::useEnv('production'); putenv('QB_ENV=production');
$m = $throws(fn () => QuickBooksPay::guardReal($pdo, ['id' => 1, 'user_id' => 1]), 'test order');
putenv('QB_ENV=mock'); QuickBooksPay::useEnv(null);
$check('a test account in production is refused before any charge (guardReal)' . ($m === '' || str_starts_with($m, 'other:') ? ' [' . $m . ']' : ''), $m !== '' && !str_starts_with($m, 'other:'));
$check('every charge here was a mock charge', (int) $pdo->query("SELECT COUNT(*) FROM subscription_charges WHERE charge_id NOT LIKE 'MCH-%'")->fetchColumn() === 0);

echo "$ok/$n\n"; exit($ok === $n ? 0 : 1);
