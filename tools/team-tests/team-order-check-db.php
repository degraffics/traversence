<?php
// tools/team-tests/team-orders-db.php — the Order & Fulfillment Lead's order-check step (agent 30): its rule without a database,
// then, ON STAGING ONLY, against a database. It makes its own tickets on gauge area:orders-test, proposes, accepts and dismisses
// on them, and withdraws them at the end. It reads no order, payment or ledger row, never switches the runner, never touches the
// ceiling or the tree, writes no roster row, and makes no outside call or payment.
// Run on staging: php tools/team-tests/team-orders-db.php [repo root]
declare(strict_types=1);

$root = $argv[1] ?? (getenv('TRAV_ROOT') ?: dirname(__DIR__, 2));
require_once rtrim($root, '/') . '/app/lib/TeamRunner.php';
require_once rtrim($root, '/') . '/app/lib/Staging.php';

$fail = 0;
function check(string $name, bool $ok): void { global $fail; echo ($ok ? 'PASS' : 'FAIL') . ': ' . $name . "\n"; if (!$ok) $fail++; }

// its row, as approved (nothing in ruleData changed)
[$slug, , $act, $def] = TeamRunner::STEPS['order-check'];
check('built: order-check is in BUILT', TeamRunner::built('order-check'));
check('its row: orders, team.order-check, Staff, no department', $slug === 'orders' && $act === 'team.order-check' && $def === ['min' => 'staff', 'depts' => []]);
check('acts within its tier at every ceiling (decisions/0182 release 0)', array_values(array_unique(TeamRunner::STEP_AT['order-check'])) === ['act'] && count(TeamRunner::STEP_AT['order-check']) === count(TeamRunner::CEILINGS));
check('costs $0 and is code only', TeamRunner::STEP_COST_MICROS['order-check'] === 0 && !isset(TeamRunner::STEP_AI['order-check']) && TeamRunner::route('order-check', true) === 'code');

// the rule, without a database
check('proof from what it names', array_keys(TeamRunner::orderChecksFrom(['lib:Proofs'], '')) === ['proof']);
check('work order from its words', array_keys(TeamRunner::orderChecksFrom([], 'The work order for order #4411 is short')) === ['work_order']);
check('fulfilment from a page it names', isset(TeamRunner::orderChecksFrom(['path:/user/orders.php'], '')['fulfilment']));
check('fulfilment from its words', isset(TeamRunner::orderChecksFrom([], 'the shipping never came')['fulfilment']));
check('only "the order" named: all three checks', count(TeamRunner::orderChecksFrom([], 'Check the order for Main St Cafe')) === 3);
check('"in order to" names no order', TeamRunner::orderChecksFrom([], 'Rename a label in order to read better') === []);
check('its words say it never moves money', str_contains(TeamRunner::orderCheckWords(TeamRunner::orderChecksFrom(['lib:Proofs'], '')), 'never moves money'));

if (!Staging::here()) { echo "SKIP: the database part is staging only (this is not staging)\n"; echo $fail === 0 ? "ALL PASS\n" : "$fail FAILED\n"; exit($fail === 0 ? 0 : 1); }
$pdo = Database::connection();
TeamRunner::ensure($pdo); GaugeTasks::ensure($pdo);
$who = 'orders-tests'; $made = [];
// a stand-in for the role with the level its approved step asks for (Staff, no department): the live role's level is the session's to set
$role = ['slug' => 'orders', 'name' => 'Order & Fulfillment Lead', 'status' => 'active', 'kind' => 'operator', 'acts_level' => 'staff', 'acts_dept' => '', 'reports_to' => 'customer-service-manager'];

// an unowned order ticket in Customer Service's lane: proposed, never acted
$a = GaugeTasks::add($pdo, 'area:orders-test', 'Orders test ' . uniqid() . ': the proof on /user/orders.php is not the one approved', 'test', 'tests', $who, 0); $made[] = $a;
$t = GaugeTasks::task($pdo, $a);
check('routes to Customer Service\'s lane', TeamRoster::lane($pdo, $t) === 'customer-service-manager');
check('applies to an unowned order ticket at Planning', TeamRunner::applies($pdo, 'order-check', $t));
TeamRunner::run($pdo, $t, 'order-check', $role);
$r = TeamRunner::runs($pdo, $a, 1)[0] ?? [];
$p = json_decode((string) ($r['proposal'] ?? ''), true) ?: [];
check('run proposes, never acts', ($r['state'] ?? '') === 'proposed' && ($r['undo_data'] ?? null) === null);
check('proposal holds the proof check', in_array('proof', $p['checks'] ?? [], true));
check('it touched only its ticket', ($r['touches'] ?? '') === 'task:' . $a);
check('no second proposal while one is open', !TeamRunner::applies($pdo, 'order-check', GaugeTasks::task($pdo, $a)));
$threw = false; try { TeamRunner::undo($pdo, (int) ($r['id'] ?? 0), $who); } catch (RuntimeException $x) { $threw = true; }
check('a proposal has no Undo: Accept or Dismiss', $threw);
TeamRunner::accept($pdo, (int) ($r['id'] ?? 0), $who);
check('accept writes its Done when (a person\'s Edit)', str_contains((string) (GaugeTasks::task($pdo, $a)['done_when'] ?? ''), 'Proof'));
$threw = false; try { TeamRunner::accept($pdo, (int) ($r['id'] ?? 0), $who); } catch (RuntimeException $x) { $threw = true; }
check('accepted once only', $threw);

// a person's Done when is never written over
$b = GaugeTasks::add($pdo, 'area:orders-test', 'Orders test ' . uniqid() . ': the work order on /admin/orders is short', 'test', 'tests', $who, 0); $made[] = $b;
GaugeTasks::edit($pdo, $b, ['done_when' => 'A person wrote this'], $who);
check('never over a person\'s Done when', !TeamRunner::applies($pdo, 'order-check', GaugeTasks::task($pdo, $b)));

// a person's ticket is never worked; a dismissed proposal isn't made again
$c = GaugeTasks::add($pdo, 'area:orders-test', 'Orders test ' . uniqid() . ': fulfilment of the order on /user/orders.php is late', 'test', 'tests', $who, 0); $made[] = $c;
$pdo->prepare('UPDATE control_gauge_tasks SET owner = ? WHERE id = ?')->execute(['A Person', $c]);
check('mayWork refuses a person\'s ticket', !TeamRunner::mayWork(GaugeTasks::task($pdo, $c)));
$pdo->prepare("UPDATE control_gauge_tasks SET owner = '' WHERE id = ?")->execute([$c]);
TeamRunner::run($pdo, GaugeTasks::task($pdo, $c), 'order-check', $role);
$rc = TeamRunner::runs($pdo, $c, 1)[0] ?? [];
TeamRunner::dismiss($pdo, (int) ($rc['id'] ?? 0), $who);
check('dismiss changes nothing', trim((string) (GaugeTasks::task($pdo, $c)['done_when'] ?? '')) === '');
check('a dismissed proposal isn\'t made again', !TeamRunner::applies($pdo, 'order-check', GaugeTasks::task($pdo, $c)));

foreach (array_reverse($made) as $id) { try { GaugeTasks::withdraw($pdo, $id, 'orders-tests cleanup', $who); } catch (Throwable $x) {} }
echo $fail === 0 ? "ALL PASS\n" : "$fail FAILED\n";
exit($fail === 0 ? 0 : 1);
