<?php
// tools/team-tests/team-cfo-db.php — the CFO's tier4-money step against a database, ON STAGING ONLY.
// It makes its own tickets on gauge area:cfo-test, proposes and accepts one review, and withdraws the tickets at the end.
// It never switches the runner, never touches the ceiling or the tree, and makes no outside call or payment.
// Run on staging: php tools/team-tests/team-cfo-db.php [repo root]
declare(strict_types=1);

$root = $argv[1] ?? (getenv('TRAV_ROOT') ?: dirname(__DIR__, 2));
require_once rtrim($root, '/') . '/app/lib/TeamRunner.php';
require_once rtrim($root, '/') . '/app/lib/Staging.php';

$fail = 0;
function check(string $name, bool $ok): void { global $fail; echo ($ok ? 'PASS' : 'FAIL') . ': ' . $name . "\n"; if (!$ok) $fail++; }

// the rule, as approved (team-agents-rules.md row 34)
$s = TeamRunner::STEPS['tier4-money'] ?? [];
check('rule: role cfo, action team.tier4-money, Executive with no department', ($s[0] ?? '') === 'cfo' && ($s[2] ?? '') === 'team.tier4-money' && ($s[3] ?? null) === ['min' => 'executive', 'depts' => []]);
check('rule: acts within its tier at every ceiling (decisions/0182 release 0)', array_unique(array_values(TeamRunner::STEP_AT['tier4-money'] ?? [])) === ['act']);
check('rule: costs $0', (TeamRunner::STEP_COST_MICROS['tier4-money'] ?? -1) === 0);
check('rule: code only (not in STEP_AI)', !isset(TeamRunner::STEP_AI['tier4-money']) && TeamRunner::route('tier4-money', true) === 'code');
check('built: named in BUILT', TeamRunner::built('tier4-money'));

if (!Staging::here()) { echo "SKIP: database checks are staging only\n"; echo $fail === 0 ? "ALL PASS\n" : "$fail FAILED\n"; exit($fail === 0 ? 0 : 1); }
$pdo = Database::connection();
TeamRunner::ensure($pdo); GaugeTasks::ensure($pdo);
$who = 'cfo-tests'; $made = [];
$ledger = function () use ($pdo) { try { return (int) $pdo->query('SELECT COUNT(*) FROM order_ledger')->fetchColumn(); } catch (Throwable $x) { return -1; } };
$before = $ledger();

// a ticket that touches money by what it names
$m = GaugeTasks::add($pdo, 'area:cfo-test', 'CFO test: change the receipt on /order.php ' . uniqid(), 'Edits app/lib/Billing.php too', 'tests', $who, 0); $made[] = $m;
$r = TeamRunner::moneyReview($pdo, GaugeTasks::task($pdo, $m));
check('review: found by what it touches', $r !== null && (in_array('path:/order.php', $r['touches'], true) || in_array('lib:Billing', $r['touches'], true)));
check('review: the Prior Ruling Check is a list', is_array($r['rulings'] ?? null));
check('applies: a money Work ticket', TeamRunner::applies($pdo, 'tier4-money', GaugeTasks::task($pdo, $m)));

// words alone never make it money; a ticket with no money target gets nothing
$w = GaugeTasks::add($pdo, 'area:cfo-test', 'CFO test: refund wording on the FAQ ' . uniqid(), 'words only', 'tests', $who, 0); $made[] = $w;
check('review: words alone are not money', TeamRunner::moneyReview($pdo, GaugeTasks::task($pdo, $w)) === null);
check('applies: not on a ticket without money', !TeamRunner::applies($pdo, 'tier4-money', GaugeTasks::task($pdo, $w)));

// a person's ticket is never worked (pick's mayWork)
$p = GaugeTasks::add($pdo, 'area:cfo-test', 'CFO test: person has it, /order.php ' . uniqid(), 'test', 'tests', $who, 0); $made[] = $p;
$pdo->prepare('UPDATE control_gauge_tasks SET owner = ? WHERE id = ?')->execute(['A Person', $p]);
check('mayWork refuses a person\'s ticket', !TeamRunner::mayWork(GaugeTasks::task($pdo, $p)));

// run as the CFO (a test role row in memory, Executive · no department): it proposes, changes nothing
$role = ['slug' => 'cfo', 'name' => 'Chief Financial Officer', 'status' => 'active', 'kind' => 'executive', 'acts_level' => 'executive', 'acts_dept' => '', 'reports_to' => ''];
$t0 = GaugeTasks::task($pdo, $m);
$line = TeamRunner::run($pdo, $t0, 'tier4-money', $role);
$run = TeamRunner::runs($pdo, $m, 1)[0] ?? [];
check('run: proposed, not done', ($run['step'] ?? '') === 'tier4-money' && ($run['state'] ?? '') === 'proposed');
check('run: says the Prior Ruling Check', str_contains((string) ($run['did'] ?? ''), 'Prior Ruling Check'));
check('run: no Undo data (it only proposes)', ($run['undo_data'] ?? null) === null);
$t1 = GaugeTasks::task($pdo, $m);
check('run: the ticket\'s owner, words and priority unchanged', $t1['owner'] === $t0['owner'] && $t1['what'] === $t0['what'] && $t1['why'] === $t0['why'] && $t1['priority'] === $t0['priority']);
check('run: costs nothing', (int) ($run['cost_micros'] ?? 1) === 0);
check('applies: once a ticket', !TeamRunner::applies($pdo, 'tier4-money', $t1));

// undo is refused on a proposal; accept settles it and moves no money
$refused = false; try { TeamRunner::undo($pdo, (int) $run['id'], $who); } catch (RuntimeException $x) { $refused = true; }
check('undo: a proposal is refused', $refused);
$msg = TeamRunner::accept($pdo, (int) $run['id'], $who);
$after = TeamRunner::get($pdo, (int) $run['id']);
check('accept: settled by the person', str_starts_with($msg, 'Accepted') && $after['settled_at'] !== null && $after['settled_by'] === $who);
$again = false; try { TeamRunner::accept($pdo, (int) $run['id'], $who); } catch (RuntimeException $x) { $again = true; }
check('accept: a second accept is refused', $again);
$t2 = GaugeTasks::task($pdo, $m);
check('accept: the ticket\'s words unchanged', $t2['what'] === $t0['what'] && $t2['why'] === $t0['why'] && $t2['owner'] === $t0['owner']);
check('money: order_ledger unchanged', $ledger() === $before);

foreach (array_reverse($made) as $id) { try { GaugeTasks::withdraw($pdo, $id, 'cfo-tests cleanup', $who); } catch (Throwable $x) {} }
echo $fail === 0 ? "ALL PASS\n" : "$fail FAILED\n";
exit($fail === 0 ? 0 : 1);
