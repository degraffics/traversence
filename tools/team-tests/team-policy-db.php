<?php
// tools/team-tests/team-policy-db.php — the Operations & Policy Director's policy step against a database, ON STAGING ONLY.
// It makes its own tickets on gauge area:policy-test, reads what the step would propose, accepts and dismisses its own test
// proposals, and withdraws the tickets at the end. It never switches the runner, never touches the ceiling or the tree,
// and makes no outside call or payment. Run on staging: php tools/team-tests/team-policy-db.php [repo root]
declare(strict_types=1);

$root = $argv[1] ?? (getenv('TRAV_ROOT') ?: dirname(__DIR__, 2));
require_once rtrim($root, '/') . '/app/lib/TeamRunner.php';
require_once rtrim($root, '/') . '/app/lib/Staging.php';

$fail = 0;
function check(string $name, bool $ok): void { global $fail; echo ($ok ? 'PASS' : 'FAIL') . ': ' . $name . "\n"; if (!$ok) $fail++; }

// its rule entries, as the Founder's list has them (nothing here may differ)
check('rule: role ops-policy, action team.policy, default Staff, no department',
    TeamRunner::STEPS['policy'][0] === 'ops-policy' && TeamRunner::STEPS['policy'][2] === 'team.policy' && TeamRunner::STEPS['policy'][3] === ['min' => 'staff', 'depts' => []]);
check('rule: proposes at every ceiling', array_unique(array_values(TeamRunner::STEP_AT['policy'])) === ['propose']);
check('rule: costs $0', TeamRunner::STEP_COST_MICROS['policy'] === 0);
check('rule: code only (no STEP_AI entry), routes to code', !isset(TeamRunner::STEP_AI['policy']) && TeamRunner::route('policy', true) === 'code');
check('built: named in BUILT', TeamRunner::built('policy'));

// the rule without the database
$p = TeamRunner::policyFrom('accounting-manager', 'Accounting Manager', TeamRunner::tier('fix the order page', ['path:/order.php']), 1, 'planning', ['a goal']);
check('policyFrom: a money page is Tier 5, waits for a Founder ruling', $p['tier'] === 5 && $p['territory'] === 'money' && str_contains($p['procedure'], 'Founder ruling'));
check('policyFrom: names its gate at Planning', str_contains($p['procedure'], 'a goal'));
check('policyFrom: Priority 1 gets the ' . TeamRunner::STALL_DAYS . '-day limit', str_starts_with($p['limit'], TeamRunner::STALL_DAYS . ' days idle'));
$q = TeamRunner::policyFrom('editorial-director', 'Editorial Director', TeamRunner::tier('fix a typo in the FAQ'), 0, 'building', []);
check('policyFrom: wording is Tier 1', $q['tier'] === 1);
check('policyFrom: no priority, no limit yet', str_starts_with($q['limit'], 'none yet'));

if (!Staging::here()) { echo "SKIP: database checks are staging only (this is not staging)\n"; echo $fail === 0 ? "ALL PASS\n" : "$fail FAILED\n"; exit($fail === 0 ? 0 : 1); }
$pdo = Database::connection();
TeamRunner::ensure($pdo); GaugeTasks::ensure($pdo);
$who = 'policy-tests'; $made = [];

$a = GaugeTasks::add($pdo, 'area:policy-test', 'Policy test ticket ' . uniqid(), 'test', 'tests', $who, 0); $made[] = $a;
GaugeTasks::edit($pdo, $a, ['priority' => '1'], $who);
$t = GaugeTasks::task($pdo, $a);
$pa = TeamRunner::policyFor($pdo, $t);
check('policyFor: reads a lane and a limit', $pa !== null && $pa['lane'] !== '' && str_contains($pa['limit'], TeamRunner::STALL_DAYS . ' days'));
check('applies: an unowned Work ticket at Planning has work', TeamRunner::applies($pdo, 'policy', $t));

// a person's ticket is never worked
$pdo->prepare('UPDATE control_gauge_tasks SET owner = ? WHERE id = ?')->execute(['A Person', $a]);
check('mayWork refuses a person\'s ticket', !TeamRunner::mayWork(GaugeTasks::task($pdo, $a)));
$pdo->prepare("UPDATE control_gauge_tasks SET owner = '' WHERE id = ?")->execute([$a]);

// a proposal (written as log() would), then accepted by a person
$ins = $pdo->prepare("INSERT INTO team_runs (at, role, task_id, step, seen, did, state, proposal, undo_how, touches) VALUES (UTC_TIMESTAMP(), 'ops-policy', ?, 'policy', 'test', 'test', 'proposed', ?, 'A proposal changes nothing until a person accepts it', ?)");
$ins->execute([$a, json_encode($pa), 'task:' . $a]); $ra = (int) $pdo->lastInsertId();
check('applies: not while its proposal is open', !TeamRunner::applies($pdo, 'policy', GaugeTasks::task($pdo, $a)));
$undo = ''; try { TeamRunner::undo($pdo, $ra, $who); } catch (RuntimeException $x) { $undo = $x->getMessage(); }
check('undo: a proposal has none (Accept or Dismiss)', str_contains($undo, 'Accept or Dismiss'));
$before = GaugeTasks::task($pdo, $a);
$msg = TeamRunner::accept($pdo, $ra, $who);
check('accept: recorded', str_starts_with($msg, 'Accepted'));
$after = GaugeTasks::task($pdo, $a);
check('accept: no words or priority changed', $before['what'] === $after['what'] && $before['why'] === $after['why'] && (string) $before['goal'] === (string) $after['goal'] && (int) $before['priority'] === (int) $after['priority']);
check('applies: not once a policy is accepted', !TeamRunner::applies($pdo, 'policy', $after));
$again = ''; try { TeamRunner::accept($pdo, $ra, $who); } catch (RuntimeException $x) { $again = $x->getMessage(); }
check('accept: a second Accept is refused', $again !== '');

// a second ticket: dismissed, and never proposed again
$b = GaugeTasks::add($pdo, 'area:policy-test', 'Policy test dismissed ' . uniqid(), 'test', 'tests', $who, 0); $made[] = $b;
$ins->execute([$b, json_encode(TeamRunner::policyFor($pdo, GaugeTasks::task($pdo, $b))), 'task:' . $b]); $rb = (int) $pdo->lastInsertId();
TeamRunner::dismiss($pdo, $rb, $who);
check('dismiss: never proposed again on that ticket', !TeamRunner::applies($pdo, 'policy', GaugeTasks::task($pdo, $b)));

// a Resolution ticket is never this step's
check('policyFor: never a Resolution ticket', TeamRunner::policyFor($pdo, ['ticket' => 'resolution'] + GaugeTasks::task($pdo, $b)) === null);

foreach (array_reverse($made) as $id) { try { GaugeTasks::withdraw($pdo, $id, 'policy-tests cleanup', $who); } catch (Throwable $x) {} }
echo $fail === 0 ? "ALL PASS\n" : "$fail FAILED\n";
exit($fail === 0 ? 0 : 1);
