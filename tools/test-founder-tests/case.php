<?php
// One case for guards.php, in its own process (Access and StaffLogin cache who's acting): php case.php <app> <case> <GET|POST> <staff id>
// Prints JSON: what each guard answers for the signed-in staff login on that request (#2263 move 20671: the test Founder).
declare(strict_types=1);
[$app, $case, $method, $sid] = [rtrim($argv[1], '/'), $argv[2], $argv[3], (int) $argv[4]];
putenv('TV_TEST_WEB=1');   // StaffLogin::readRequest and QuickBooksPay::testActor read this process as a web request
require_once $app . '/lib/Database.php'; require_once $app . '/admin/Access.php'; require_once $app . '/lib/ApprovalMatrix.php';
$pdo = Database::connection(); $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
Access::$cliTest = false;
$_SERVER['REQUEST_METHOD'] = $method; $_SERVER['REQUEST_URI'] = '/admin/config/directupload';
$uid = (int) $pdo->query('SELECT user_id FROM staff_accounts WHERE id = ' . $sid)->fetchColumn();
$_SESSION = ['user_id' => $uid, 'tv_staff' => $sid];
$out = [];
if ($case === 'access') {
    $out['isFounder'] = Access::isFounder();
    $out['isTestFounder'] = Access::isTestFounder();
    $out['who'] = Access::who();
    $out['can_founder_min'] = Access::can('releases.direct_upload', ['min' => 'founder', 'depts' => []]);
    $out['can_permissions'] = Access::can('config.permissions.edit', ['min' => 'founder', 'depts' => []]);
    $out['can_staff_min'] = Access::can('backoffice/orders.edit', ['min' => 'staff', 'depts' => []]);
    $a = ApprovalMatrix::staffActor();
    $out['actor'] = $a;
    foreach (['money.refund', 'money.credit', 'money.charge', 'rule.adr', 'setting.fences', 'ticket.plan'] as $row) $out['matrix'][$row] = ApprovalMatrix::can($row, $a, ['tier' => 5]);
    $me = Access::staff(); $out['role'] = (string) ($me['role'] ?? ''); $out['opens'] = count(Workspaces::opens($me, $pdo));
}
if ($case === 'money') {
    require_once $app . '/lib/QuickBooksPay.php';
    QuickBooksPay::useEnv('production');
    $order = ['id' => 77, 'user_id' => 900, 'bill_name' => 'A real customer', 'qb_env' => 'production'];   // a real member's order
    try { QuickBooksPay::guardReal($pdo, $order); $out['guardReal'] = 'passed'; } catch (Throwable $x) { $out['guardReal'] = 'refused: ' . $x->getMessage(); }
    foreach (['refundCharge' => fn () => QuickBooksPay::refundCharge($pdo, 'ch_1', 100, 'x', 'k'), 'chargeSaved' => fn () => QuickBooksPay::chargeSaved($pdo, 'card_1', 100, 'x', 'k')] as $k => $f) {
        try { QuickBooksPay::guardActor($pdo); $out[$k] = 'passed the guard'; } catch (Throwable $x) { $out[$k] = 'refused: ' . $x->getMessage(); }
    }
    $out['env_test_order'] = QuickBooksPay::env();
}
echo json_encode($out);
