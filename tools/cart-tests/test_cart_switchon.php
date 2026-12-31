<?php
// tools/cart-tests/test_cart_switchon.php <root> [--off]: support #58 (Work #2372), the cart's switch-on (handoffs/2372-r3-build.md item 5).
// <root> holds app/ and website/ (the live mirror with the release over it). Without --off it checks the switch-on release (cart-switchon-58):
// CartHold is on by its constant (no test flag), so the new cart shows to everyone, members place through the hold, renewals are held, the
// change of customer and the Terms' v2026.2 follow it. Then it runs itself again on a copy of <root> with ON set false (--off, the way back,
// cart-switchoff-58): the classic cart for a guest, placing refused before anything is held, and the sweep still finishing the orders already
// placed (an open hold past its window is closed, the buyer told once), while a site that was never on makes no table.
// Own MariaDB database cart_switch_test (dropped and made again): DB_HOST (127.0.0.1), DB_USERNAME (tv), DB_PASSWORD (tv). No QuickBooks call, no mail
// (CartHoldEmails::$send captures it), no real money (R29).
declare(strict_types=1);
$args = array_slice($argv, 1); $off = in_array('--off', $args, true); $args = array_values(array_diff($args, ['--off']));
$root = rtrim((string) ($args[0] ?? ''), '/'); if (str_ends_with($root, '/app')) $root = substr($root, 0, -4);
require_once dirname(__DIR__) . '/args_guard.php'; tv_args_guard('php test_cart_switchon.php <root> [--off]', ['root' => [$root, 'app']]);   // ticket 405: refuse an empty or unsafe path before any copy
if (!is_file($root . '/app/lib/CartHold.php')) { fwrite(STDERR, "usage: php test_cart_switchon.php <root> [--off]\n"); exit(2); }
$pass = 0; $fail = 0;
$t = function (string $n, bool $ok, $got = null) use (&$pass, &$fail) { if ($ok) { $pass++; echo "  ok  $n\n"; } else { $fail++; echo "FAIL  $n" . ($got !== null ? ' - ' . mb_substr(is_string($got) ? $got : json_encode($got), 0, 300) : '') . "\n"; } };
$thrown = function (callable $f): string { try { $f(); return ''; } catch (Throwable $e) { return $e->getMessage(); } };

$src = (string) file_get_contents($root . '/app/lib/CartHold.php');
if (!$off) {
    // ---- the way back first, in its own process, on a copy with ON = false --------------------------------------------------------------
    $t('the release sets CartHold::ON = true, once', substr_count($src, 'public const ON = true;') === 1 && !str_contains($src, 'public const ON = false;'));
    $copy = sys_get_temp_dir() . '/cart-switchoff-' . getmypid();
    exec('rm -rf ' . escapeshellarg($copy) . ' && mkdir -p ' . escapeshellarg($copy) . ' && cp -r ' . escapeshellarg($root . '/app') . ' ' . escapeshellarg($copy . '/app')
        . (is_dir($root . '/website') ? ' && cp -r ' . escapeshellarg($root . '/website') . ' ' . escapeshellarg($copy . '/website') : ''));
    file_put_contents($copy . '/app/lib/CartHold.php', str_replace('public const ON = true;', 'public const ON = false;', $src));
    echo "The way back (cart-switchoff-58: ON = false), in its own process\n";
    exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' ' . escapeshellarg($copy) . ' --off 2>&1', $out, $rc);
    echo implode("\n", $out), "\n";
    exec('rm -rf ' . escapeshellarg($copy));
    if (preg_match('/^(\d+) passed, (\d+) failed$/m', implode("\n", $out), $m)) { $pass += (int) $m[1]; $fail += (int) $m[2]; } else { $fail++; echo "FAIL  the way back's run reported no result (exit $rc)\n"; }
    $t('the way back ran clean', $rc === 0, $rc);
}

$host = getenv('DB_HOST') ?: '127.0.0.1'; $user = getenv('DB_USERNAME') ?: 'tv'; $pw = getenv('DB_PASSWORD') ?: 'tv';
$db = 'cart_switch_test' . ($off ? '_off' : '');
$adm = new PDO("mysql:host=$host", $user, $pw, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$adm->exec("DROP DATABASE IF EXISTS $db"); $adm->exec("CREATE DATABASE $db");
foreach (['DB_HOST' => $host, 'DB_DATABASE' => $db, 'DB_USERNAME' => $user, 'DB_PASSWORD' => $pw, 'APP_SECRET' => 'cart-switch-test', 'QB_ENV' => '', 'QB_TEST_API' => 'http://127.0.0.1:9',
    'DOMAINS_MODE' => 'mock', 'DOMAIN_SALES_MODE' => 'mock', 'SES_MODE' => 'off', 'MAIL_MODE' => 'log', 'SMTP_HOST' => ''] as $k => $v) { putenv("$k=$v"); $_ENV[$k] = $v; }
require_once $root . '/app/lib/Database.php';
require_once $root . '/app/lib/CartMove.php';
require_once $root . '/app/lib/CartHold.php';
require_once $root . '/app/ui/cart-page.php';
$pdo = Database::connection();
foreach ([
    "CREATE TABLE users (id INT PRIMARY KEY, email VARCHAR(160), display_name VARCHAR(120), is_test TINYINT DEFAULT 0)",
    "CREATE TABLE cart_plans (id INT AUTO_INCREMENT PRIMARY KEY, unit_cents INT, saved_at DATETIME NULL, removed_at DATETIME NULL, checked_at DATETIME NULL, gone_why VARCHAR(200) NULL)",
    "CREATE TABLE qr_issued (id INT AUTO_INCREMENT PRIMARY KEY, saved_at DATETIME NULL, removed_at DATETIME NULL)",
    "CREATE TABLE orders (id INT AUTO_INCREMENT PRIMARY KEY, created_by INT NULL, user_id INT NULL, guest_key CHAR(64) NULL, status VARCHAR(20), access_token CHAR(40), items INT DEFAULT 0, subtotal_cents INT DEFAULT 0, tax_cents INT DEFAULT 0, total_cents INT DEFAULT 0,
       bill_name VARCHAR(120), bill_email VARCHAR(160), bill_street VARCHAR(160) DEFAULT '', bill_city VARCHAR(80) DEFAULT '', bill_state VARCHAR(40) DEFAULT '', bill_zip VARCHAR(12) DEFAULT '', client_company VARCHAR(190) DEFAULT '', note VARCHAR(300) DEFAULT '',
       invoice_id VARCHAR(20) NULL, invoice_no VARCHAR(20) DEFAULT '', pay_url VARCHAR(255) NULL, qb_env VARCHAR(20) DEFAULT '', charge_id VARCHAR(60) NULL, qb_customer_id VARCHAR(20) NULL, promo_id INT NULL, order_no INT NULL, test_no INT NULL, paid_at DATETIME NULL, approved_at DATETIME NULL, created_at DATETIME DEFAULT CURRENT_TIMESTAMP)",
    "CREATE TABLE order_lines (id INT AUTO_INCREMENT PRIMARY KEY, order_id INT, product VARCHAR(20), product_id INT NULL, ref_id INT NULL, title VARCHAR(190), qty INT DEFAULT 1, unit_cents INT DEFAULT 0, status VARCHAR(20) DEFAULT 'open', approved_at DATETIME NULL)",
    "CREATE TABLE order_events (id INT AUTO_INCREMENT PRIMARY KEY, order_id INT, line_id INT NULL, event VARCHAR(40), note TEXT, actor_user_id INT NULL, created_at DATETIME DEFAULT CURRENT_TIMESTAMP)",
    "INSERT INTO users VALUES (7, 'pat@example.com', 'Pat', 0), (8, 'test@example.com', 'Tess', 1)",
] as $q) $pdo->exec($q);
CartHold::$testOn = false;   // the switch alone decides, as on the live site
$member = ['id' => 7, 'email' => 'pat@example.com', 'display_name' => 'Pat'];
$_GET = []; $_SESSION = [];
$billingHeld = Closure::bind(fn () => self::heldRenewals(), null, Billing::class);
$tables = fn () => (int) $pdo->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'cart_holds'")->fetchColumn();

if (!$off) {
    echo "Switched on (cart-switchon-58)\n";
    $t('CartHold::on() is true with no test flag', CartHold::ON === true && CartHold::on());
    $t('/qr/cart.php shows the new cart to a guest', tv_cart_new($pdo, null));
    $t('… and to any signed-in member, not only a test account', tv_cart_new($pdo, $member));
    $_GET = ['look' => 'classic']; $t('?look=classic still shows the classic page', !tv_cart_new($pdo, $member)); $_GET = [];
    $t('scheduled renewals are held (Billing::heldRenewals)', $billingHeld() === true);
    $t('the change of customer is open (CartMove no longer refuses "isn\'t switched on yet")', !str_contains($thrown(fn () => CartMove::move($pdo, 7, ['type' => 'user', 'id' => 7], ['type' => 'user', 'id' => 7])), 'switched on yet'));
    $t('placing no longer stops at the switch ("isn\'t switched on yet")', !str_contains($thrown(fn () => CartHold::place($pdo, 7, ['type' => 'user', 'id' => 7], [], [], [], 'k-on-1')), 'switched on yet'));
    $t('the sweep runs and makes its tables', CartHold::sweep($pdo) === 0 && $tables() === 1);
    require_once $root . '/app/lib/LegalTexts.php';
    $u = LegalTexts::UPDATES['v2026.2'] ?? [];
    $t('the Terms\' v2026.2 publishes on this switch (LegalTexts::UPDATES names CartHold::on, needs acceptance)', ($u['when'] ?? []) === ['CartHold.php', 'CartHold', 'on'] && $u['needs'] === true && CartHold::{$u['when'][2]}());
    $go = (string) @file_get_contents($root . '/website/api/go-codes.php');
    $t('the endpoint\'s hold actions are gated on CartHold::on() only (no other switch to turn)', $go === '' || substr_count($go, "if (!CartHold::on()) Response::error('Placing your order here opens with the next update.") === 1);
} else {
    $t('switched off: CartHold::on() is false', CartHold::ON === false && !CartHold::on());
    $t('a guest gets the classic cart again', !tv_cart_new($pdo, null));
    $t('a test account still sees the new cart', (function () use ($pdo) { $_SESSION = ['user_id' => 8, 'tv_test' => true]; $r = tv_cart_new($pdo, ['id' => 8]); $_SESSION = []; return $r; })());
    $t('renewals are charged as before (not held)', $billingHeld() === false);
    $t('placing is refused before anything is held', str_contains($thrown(fn () => CartHold::place($pdo, 7, ['type' => 'user', 'id' => 7], [], [], [], 'k-off-1')), 'isn\'t switched on yet'));
    $t('never switched on: the sweep looks at nothing and makes no table', CartHold::sweep($pdo) === 0 && $tables() === 0);

    // switched on before: an order placed then is still open past its window when the switch goes off
    CartHold::ensure($pdo);
    $at = fn (int $s) => date('Y-m-d H:i:s', time() + $s);
    $pdo->prepare("INSERT INTO cart_holds (order_id, holder_type, holder_id, user_id, state, sandbox, hold_key, held_cents, window_until, window_max, priced, created_at, updated_at)
        VALUES (0, 'user', 7, 7, 'held', 1, 'k-placed-before', 500, ?, ?, 0, ?, ?)")->execute([$at(-600), $at(-60), $at(-700), $at(-700)]);
    $hid = (int) $pdo->lastInsertId();
    require_once $root . '/app/lib/CartHoldEmails.php';
    $mail = [];
    CartHoldEmails::$send = function (string $to, string $subj) use (&$mail): string { $mail[] = [$to, $subj]; return 'sent'; };
    $told = 0; $was = CartHold::$onSettled;
    CartHold::$onSettled = function (PDO $p, array $h, array $items) use (&$told, $was) { $told++; if (is_callable($was)) { try { $was($p, $h, $items); } catch (Throwable) {} } };
    $n = CartHold::sweep($pdo);
    $h = $pdo->query("SELECT state, settled_told FROM cart_holds WHERE id = $hid")->fetch(PDO::FETCH_ASSOC);
    $t('switched off after being on: the sweep still steps the order placed before', $n === 1, $n);
    $t('… closes it (voided, nothing charged) and tells the buyer once', $h['state'] === 'voided' && (int) $h['settled_told'] === 1 && $told === 1, $h + ['told' => $told]);
    CartHold::sweep($pdo);
    $t('… and never twice', $told === 1, $told);
}

echo "$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
