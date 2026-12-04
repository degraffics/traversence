<?php
// tools/team-tests/team-coo-db.php — the Chief Operating Officer's tier4-ops step against a database, ON STAGING ONLY.
// It makes its own tickets on gauge area:coo-test, runs the step as a test role row (never a test account), accepts its proposal,
// and withdraws the tickets at the end. Its runs stay in team_runs as test history (no DELETE). It never switches the runner,
// never touches the ceiling or the tree, and makes no outside call or payment.
// Run on staging: php tools/team-tests/team-coo-db.php [repo root]
declare(strict_types=1);

$root = $argv[1] ?? (getenv('TRAV_ROOT') ?: dirname(__DIR__, 2));
require_once rtrim($root, '/') . '/app/lib/TeamRunner.php';
require_once rtrim($root, '/') . '/app/lib/Staging.php';

$fail = 0;
function check(string $name, bool $ok): void { global $fail; echo ($ok ? 'PASS' : 'FAIL') . ': ' . $name . "\n"; if (!$ok) $fail++; }

// the rules this release may not change
check('tier4-ops is built', TeamRunner::built('tier4-ops'));
check('its rule: the COO, team.tier4-ops, Executive, no department', TeamRunner::STEPS['tier4-ops'][0] === 'coo' && TeamRunner::STEPS['tier4-ops'][2] === 'team.tier4-ops'
    && TeamRunner::STEPS['tier4-ops'][3] === ['min' => 'executive', 'depts' => []]);
check('it acts within its tier at every ceiling (decisions/0182 release 0)', array_unique(array_values(TeamRunner::STEP_AT['tier4-ops'])) === ['act']);
check('it costs $0', TeamRunner::STEP_COST_MICROS['tier4-ops'] === 0);
check('code only: no STEP_AI entry, no paid API', !isset(TeamRunner::STEP_AI['tier4-ops']) && TeamRunner::AGENTS_API_LIVE === false);

if (!Staging::here()) { echo "SKIP: database checks are staging only (this is not staging)\n" . ($fail === 0 ? "ALL PASS\n" : "$fail FAILED\n"); exit($fail === 0 ? 0 : 1); }
$pdo = Database::connection();
TeamRunner::ensure($pdo); GaugeTasks::ensure($pdo);
$who = 'coo-tests'; $made = [];

// a change to /order.php: the Customer Service Manager's lane, the money territory
$cs = GaugeTasks::add($pdo, 'area:coo-test', 'COO test change to /order.php ' . uniqid(), 'test', 'tests', $who, 0); $made[] = $cs;
$f = TeamRunner::tier4OpsFor($pdo, GaugeTasks::task($pdo, $cs));
check('finds a money change in the Customer Service lane', ($f['territory'] ?? '') === 'money' && ($f['lane'] ?? '') === 'customer-service-manager');
check('the Prior Ruling Check is a list', is_array($f['prior'] ?? null));
check('applies to it', TeamRunner::applies($pdo, 'tier4-ops', GaugeTasks::task($pdo, $cs)));

// a plain ticket in the Project Manager's lane touches no territory: nothing to review
$pl = GaugeTasks::add($pdo, 'area:coo-test', 'COO test plain ' . uniqid(), 'test', 'tests', $who, 0); $made[] = $pl;
check('no territory: no review', TeamRunner::tier4OpsFor($pdo, GaugeTasks::task($pdo, $pl)) === null);

// a data change in the IT Manager's lane is the CTO's, not the COO's
$it = GaugeTasks::add($pdo, 'area:coo-test', 'COO test change to /admin/config/dbupdates ' . uniqid(), 'test', 'tests', $who, 0); $made[] = $it;
check('another lane: not the COO\'s', TeamRunner::tier4OpsFor($pdo, GaugeTasks::task($pdo, $it)) === null);

// a person's ticket is never worked
$pdo->prepare('UPDATE control_gauge_tasks SET owner = ? WHERE id = ?')->execute(['A Person', $cs]);
check('mayWork refuses a person\'s ticket', !TeamRunner::mayWork(GaugeTasks::task($pdo, $cs)));
$pdo->prepare("UPDATE control_gauge_tasks SET owner = '' WHERE id = ?")->execute([$cs]);

// run it as the COO (a role row built here: Executive · Operations, as the rules list gives role 3)
$role = ['slug' => 'coo', 'name' => 'Chief Operating Officer', 'status' => 'active', 'kind' => 'executive', 'acts_level' => 'executive', 'acts_dept' => 'ops'];
$before = GaugeTasks::task($pdo, $cs);
$line = TeamRunner::run($pdo, $before, 'tier4-ops', $role);
$r = TeamRunner::runs($pdo, $cs, 1)[0] ?? [];
check('run proposes, never acts', ($r['state'] ?? '') === 'proposed' && ($r['undo_data'] ?? null) === null);
$p = json_decode((string) ($r['proposal'] ?? ''), true) ?: [];
check('the proposal carries the review and the Prior Ruling Check', ($p['territory'] ?? '') === 'money' && str_contains((string) ($p['review'] ?? ''), 'Prior Ruling Check'));
$after = GaugeTasks::task($pdo, $cs);
check('the ticket\'s words and owner are untouched', $after['what'] === $before['what'] && $after['why'] === $before['why'] && (string) $after['owner'] === '');
check('an open proposal holds a second one', !TeamRunner::applies($pdo, 'tier4-ops', $after));
try { TeamRunner::undo($pdo, (int) $r['id'], $who); check('undo of a proposal is refused', false); } catch (RuntimeException $x) { check('undo of a proposal is refused', true); }

$msg = TeamRunner::accept($pdo, (int) $r['id'], $who);
check('a person accepts it', str_starts_with($msg, 'Accepted'));
$after = GaugeTasks::task($pdo, $cs);
check('accepting writes nothing on the ticket', $after['what'] === $before['what'] && $after['why'] === $before['why']);
check('once per ticket and territory', TeamRunner::tier4OpsFor($pdo, $after) === null);
try { TeamRunner::accept($pdo, (int) $r['id'], $who); check('a second accept is refused', false); } catch (RuntimeException $x) { check('a second accept is refused', true); }

foreach (array_reverse($made) as $id) { try { GaugeTasks::withdraw($pdo, $id, 'coo-tests cleanup', $who); } catch (Throwable $x) {} }
echo $fail === 0 ? "ALL PASS\n" : "$fail FAILED\n";
exit($fail === 0 ? 0 : 1);
