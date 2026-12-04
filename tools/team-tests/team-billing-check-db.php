<?php
// tools/team-tests/team-finance-db.php — Finance, Tax & Billing Ops' billing-check step (agent 36) against a database, ON STAGING ONLY.
// It makes its own tickets on gauge area:fin-test, runs the step as the finance role, accepts one proposal and dismisses another,
// and withdraws its tickets at the end. It never switches the runner, never touches the ceiling or the tree, and makes no
// outside call or payment. Run on staging: php tools/team-tests/team-finance-db.php [repo root]
declare(strict_types=1);

$root = $argv[1] ?? (getenv('TRAV_ROOT') ?: dirname(__DIR__, 2));
require_once rtrim($root, '/') . '/app/lib/TeamRunner.php';
require_once rtrim($root, '/') . '/app/lib/Staging.php';

$fail = 0;
function check(string $name, bool $ok): void { global $fail; echo ($ok ? 'PASS' : 'FAIL') . ': ' . $name . "\n"; if (!$ok) $fail++; }

// the rule, as approved (row 36): unchanged
check('rule: finance role, team.billing-check, Staff, no department', TeamRunner::STEPS['billing-check'][0] === 'finance' && TeamRunner::STEPS['billing-check'][2] === 'team.billing-check' && TeamRunner::STEPS['billing-check'][3] === ['min' => 'staff', 'depts' => []]);
check('rule: acts within its tier at every ceiling (decisions/0182 release 0)', array_unique(array_values(TeamRunner::STEP_AT['billing-check'])) === ['act'] && count(TeamRunner::STEP_AT['billing-check']) === 4);
check('rule: costs $0, code only', TeamRunner::STEP_COST_MICROS['billing-check'] === 0 && !isset(TeamRunner::STEP_AI['billing-check']));
check('built: named in BUILT', TeamRunner::built('billing-check'));

// the rule without the database
$c = TeamRunner::billingChecksFrom(['lib:Billing', 'table:subscription_charges', 'svc:stripe'], 'fix the plan charge');
check('pure: money targets give tax, sandbox and billing', array_keys($c) === ['tax', 'sandbox', 'billing']);
check('pure: names the service and the table it saw', str_contains($c['sandbox'], 'Stripe') && str_contains($c['billing'], 'subscription_charges'));
check('pure: no money, no checks', TeamRunner::billingChecksFrom(['path:/faq.php'], 'fix a typo in the FAQ') === []);
check('pure: tax words alone are enough', TeamRunner::billingChecksFrom([], 'the sales tax shows twice') !== []);
check('pure: the Accounting lane alone is enough', TeamRunner::billingChecksFrom([], 'tidy up', true) !== []);

if (!Staging::here()) { echo "SKIP: database checks are staging only (this is not staging)\n" . ($fail === 0 ? "ALL PASS\n" : "$fail FAILED\n"); exit($fail === 0 ? 0 : 1); }
$pdo = Database::connection();
TeamRunner::ensure($pdo); GaugeTasks::ensure($pdo);
$who = 'finance-tests'; $made = [];
$count = function (string $table) use ($pdo): ?int { try { return (int) $pdo->query('SELECT COUNT(*) FROM ' . $table)->fetchColumn(); } catch (Throwable $x) { return null; } };
$moneyBefore = [$count('order_ledger'), $count('subscription_charges'), $count('order_refund_requests'), $count('orders')];

// assumption for the test: a role row as TeamRoster::can reads it (Staff, no department, as row 36 asks)
$role = ['slug' => 'finance', 'name' => 'Finance, Tax & Billing Ops', 'status' => 'active', 'kind' => 'operator', 'acts_level' => 'staff', 'acts_dept' => ''];

$a = GaugeTasks::add($pdo, 'area:fin-test', 'Finance test: plan charge rounding ' . uniqid(), 'app/lib/Billing.php rounds the monthly charge', 'tests', $who, 0); $made[] = $a;
$t = GaugeTasks::task($pdo, $a);
check('the test ticket is a Work ticket at Planning or Building', in_array((string) ($t['stage'] ?? ''), ['planning', 'building'], true));
check('applies: a ticket that touches Billing', TeamRunner::applies($pdo, 'billing-check', $t));

$n = GaugeTasks::add($pdo, 'area:fin-test', 'Finance test: FAQ typo ' . uniqid(), 'a typo on /faq.php', 'tests', $who, 0); $made[] = $n;
check('applies: not a ticket that touches no money', !TeamRunner::applies($pdo, 'billing-check', GaugeTasks::task($pdo, $n)));

$line = TeamRunner::run($pdo, $t, 'billing-check', $role);
$r = TeamRunner::runs($pdo, $a, 1)[0] ?? [];
check('run: a proposal, logged (' . $line . ')', ($r['state'] ?? '') === 'proposed' && ($r['step'] ?? '') === 'billing-check');
$p = json_decode((string) ($r['proposal'] ?? ''), true) ?: [];
check('run: proposes the three checks', array_keys((array) ($p['checks'] ?? [])) === ['tax', 'sandbox', 'billing']);
$t2 = GaugeTasks::task($pdo, $a);
check('run: the ticket is unchanged (stage, owner, priority, words)', $t2['stage'] === $t['stage'] && $t2['owner'] === $t['owner'] && $t2['priority'] === $t['priority'] && $t2['why'] === $t['why']);
check('run: no undo (a proposal changes nothing)', (string) ($r['undo_data'] ?? '') === '' && (int) ($r['cost_micros'] ?? -1) === 0);
check('applies: not again while its proposal is open', !TeamRunner::applies($pdo, 'billing-check', $t2));

$msg = TeamRunner::accept($pdo, (int) $r['id'], $who);
check('accept: settled (' . $msg . ')', TeamRunner::get($pdo, (int) $r['id'])['settled_at'] !== null);
$t3 = GaugeTasks::task($pdo, $a);
check('accept: still no field changed', $t3['stage'] === $t['stage'] && $t3['owner'] === $t['owner'] && $t3['priority'] === $t['priority']);
check('applies: never again once accepted', !TeamRunner::applies($pdo, 'billing-check', $t3));
try { TeamRunner::undo($pdo, (int) $r['id'], $who); check('undo of a proposal is refused', false); } catch (RuntimeException $x) { check('undo of a proposal is refused', true); }

$d = GaugeTasks::add($pdo, 'area:fin-test', 'Finance test: refund record ' . uniqid(), 'a refund on order_refund_requests', 'tests', $who, 0); $made[] = $d;
TeamRunner::run($pdo, GaugeTasks::task($pdo, $d), 'billing-check', $role);
$rd = TeamRunner::runs($pdo, $d, 1)[0] ?? [];
TeamRunner::dismiss($pdo, (int) ($rd['id'] ?? 0), $who);
check('applies: never again once dismissed', !TeamRunner::applies($pdo, 'billing-check', GaugeTasks::task($pdo, $d)));

// a person's ticket is never worked
$h = GaugeTasks::add($pdo, 'area:fin-test', 'Finance test: held ' . uniqid(), 'app/lib/Billing.php', 'tests', $who, 0); $made[] = $h;
$pdo->prepare('UPDATE control_gauge_tasks SET owner = ? WHERE id = ?')->execute(['A Person', $h]);
check('mayWork refuses a person\'s ticket', !TeamRunner::mayWork(GaugeTasks::task($pdo, $h)));
$pdo->prepare("UPDATE control_gauge_tasks SET owner = '' WHERE id = ?")->execute([$h]);

check('no money moved: ledger, charges, refunds and orders unchanged', [$count('order_ledger'), $count('subscription_charges'), $count('order_refund_requests'), $count('orders')] === $moneyBefore);

foreach (array_reverse($made) as $id) { try { GaugeTasks::withdraw($pdo, $id, 'finance-tests cleanup', $who); } catch (Throwable $x) {} }
echo $fail === 0 ? "ALL PASS\n" : "$fail FAILED\n";
exit($fail === 0 ? 0 : 1);
