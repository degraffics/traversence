<?php
// tools/approval-matrix-tests/money.php: the matrix's money rows in the order code (ticket #194), on a real MariaDB with the
// live app and this build over it: only Jason, on his own Founder staff login, approves or declines a refund or a credit;
// an Executive, a Finance person, an admin login that isn't a staff login, and nobody signed in are refused with words that
// name Jason and the way forward (request it); the functions that move money (credit, refundThroughQuickBooks) can't be
// called from outside approveRefund; Access::matrix answers from the same table.
//   php money.php <live sync-app> <build folder>     (database am_test)
declare(strict_types=1);
[$app, $build] = [rtrim($argv[1] ?? '', '/'), rtrim($argv[2] ?? '', '/')];
require_once dirname(__DIR__) . '/args_guard.php'; tv_args_guard('php money.php <live sync-app> <build root>', ['app' => [$app, 'lib'], 'build' => [$build, 'app']]);   // ticket 405: refuse an empty or unsafe path before any copy
$S = sys_get_temp_dir() . '/am-' . getmypid(); @mkdir("$S/app/storage", 0775, true);
foreach (['lib', 'admin', 'ui', 'data'] as $d) exec('cp -r ' . escapeshellarg("$app/$d") . ' ' . escapeshellarg("$S/app/$d"));
exec('cp -r ' . escapeshellarg("$build/app") . '/. ' . escapeshellarg("$S/app"));
$root = new PDO('mysql:host=localhost;charset=utf8mb4', 't', 't', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$root->exec('DROP DATABASE IF EXISTS am_test'); $root->exec('CREATE DATABASE am_test CHARACTER SET utf8mb4');
putenv('TV_TEST=1'); putenv('DB_DATABASE=am_test'); foreach (['DB_HOST' => 'localhost', 'DB_USERNAME' => 't', 'DB_PASSWORD' => 't'] as $k => $v) if (!getenv($k)) putenv("$k=$v");
require_once "$S/app/lib/Database.php"; require_once "$S/app/lib/Orders.php"; require_once "$S/app/admin/Access.php"; require_once "$S/app/lib/Workspaces.php";
$ok = 0; $bad = 0; $t = function (string $w, bool $p, $got = null) use (&$ok, &$bad) { $p ? $ok++ : $bad++; echo ($p ? 'ok   ' : 'FAIL ') . $w . ($p || $got === null ? '' : ' — ' . json_encode($got)) . "\n"; };
$throws = function (callable $f): string { try { $f(); return ''; } catch (Throwable $e) { return $e->getMessage(); } };
$pdo = Database::connection();
$pdo->exec("CREATE TABLE users (id INT PRIMARY KEY, display_name VARCHAR(80))");
$pdo->exec("CREATE TABLE order_refund_requests (id INT AUTO_INCREMENT PRIMARY KEY, order_id INT, ledger_id INT NULL, kind VARCHAR(10) DEFAULT 'refund', amount_cents INT, reason VARCHAR(400), revoke_lines VARCHAR(200) DEFAULT '', stop_wos VARCHAR(200) DEFAULT '', cancel_order TINYINT DEFAULT 0, status VARCHAR(12), asked_by INT, asked_tz VARCHAR(60) DEFAULT '', decided_by INT NULL, decided_at DATETIME NULL, decided_note VARCHAR(400) NULL, result VARCHAR(400) NULL)");
$pdo->exec("INSERT INTO order_refund_requests (order_id, kind, amount_cents, reason, status, asked_by) VALUES (1, 'refund', 20000, 'crushed', 'waiting', 2), (1, 'credit', 5000, 'late', 'waiting', 2)");
$as = function (?array $staff) { $r = new ReflectionClass('Access'); foreach (['staff' => $staff, 'loaded' => true] as $k => $v) { $p = $r->getProperty($k); $p->setAccessible(true); $p->setValue(null, $v); } Access::$cliTest = false; };
$who = ['an Executive' => ['id' => 5, 'status' => 'active', 'level' => 'executive', 'department' => 'ops'], 'a Finance manager' => ['id' => 6, 'status' => 'active', 'level' => 'manager', 'department' => 'fin'], 'nobody signed in' => null];
foreach ([1 => 'refund', 2 => 'credit'] as $rid => $kind) {
    foreach ($who as $w => $s) { $as($s); $e = $throws(fn () => Orders::approveRefund($pdo, $rid, 1));
        $t("$kind: $w can't approve it; the words name Jason and say to request it", str_contains($e, 'Only Jason') && str_contains($e, 'Request it') && $pdo->query("SELECT status FROM order_refund_requests WHERE id = $rid")->fetchColumn() === 'waiting', $e);
        $e2 = $throws(fn () => Orders::declineRefund($pdo, $rid, 'no', 1)); $t("$kind: … nor decline it", str_contains($e2, 'Only Jason'), $e2); }
    $as(['id' => 1, 'status' => 'active', 'level' => 'founder', 'department' => '']);
    $t("$kind: Jason on his own Founder staff login may decide it", Orders::canDecideRefund($kind)[0] === true);
}
$as(null); Access::$cliTest = true;   // a scheduled job on the command line reads as the Founder in who(), never in the matrix
$t('a command-line job (who() reads it as the Founder) still can\'t authorize a refund', Orders::canDecideRefund('refund')[0] === false && Orders::canDecideRefund('credit')[0] === false);
Access::$cliTest = false;
$rc = new ReflectionClass('Orders');
$t('Orders::credit can\'t be called from outside: only approveRefund reaches it', $rc->getMethod('credit')->isPrivate());
$t('Orders::refundThroughQuickBooks can\'t be called from outside', $rc->getMethod('refundThroughQuickBooks')->isPrivate());
$t('… calling it is an error, nothing moves', str_contains($throws(fn () => Orders::credit($pdo, 1, 100, 'x', 1)), 'private'));
$as(['id' => 5, 'status' => 'active', 'level' => 'executive', 'department' => 'ops']);
$t('Access::matrix answers from the same table: an Executive on a refund, refused', Access::matrix('money.refund')[0] === false && Access::matrix('setting.boundary')[0] === true);
$as(['id' => 1, 'status' => 'active', 'level' => 'founder', 'department' => '']);
$t('… the Founder on a plan at Tier 5, allowed', Access::matrix('ticket.plan', ['tier' => 5])[0] === true);
// the Executives' shortcut no longer covers a Founder-only row (the ADR manager's check, 3)
$as(['id' => 5, 'status' => 'active', 'level' => 'executive', 'department' => 'ops']);
[$c1, $w1] = Access::can('config.permissions.edit'); [$c2] = Access::can('config.env', ['min' => 'executive', 'depts' => []]); [$c3] = Access::can('config.scheduler.edit');
$t('an Executive can\'t change a role\'s permissions any more (rule.tree, Founder-only), with who can and the way forward', !$c1 && str_contains($w1, 'Only Jason') && str_contains($w1, 'Ways forward'), $w1);
$t('… the way forward is a ticket to Jason\'s Needs Founder through the PM, never "change it now"', str_contains($w1, 'Open a ticket for this change') && str_contains($w1, 'Needs Founder') && !str_contains($w1, 'Change it now'), $w1);
$t('… and still edits Settings\' plain values (config.env, not a secret: #399\'s look) and everything else an Executive did', $c2 && $c3);
$as(['id' => 1, 'status' => 'active', 'level' => 'founder', 'department' => '']);
$t('the Founder on his own staff login: both, as before', Access::can('config.permissions.edit')[0] && Access::can('config.env')[0]);
$as(null); Access::$cliTest = true;
$t('no staff session (a scheduled job, the switch-over): as before, never locked out by the matrix', Access::can('config.env')[0]);
Access::$cliTest = false;
echo "\n$ok passed, $bad failed\n"; exit($bad ? 1 : 0);
