<?php
// tools/team-tests/team-flow-db.php — the Public UI/UX Designers' flow step (agent 27) against a database, ON STAGING ONLY.
// It makes its own tickets on gauge area:flow-test, reads what the step would propose, dismisses its own proposal, and
// withdraws the tickets at the end. It never switches the runner, never touches the ceiling or the tree, and makes no
// outside call or payment.
// Run on staging: php tools/team-tests/team-flow-db.php [repo root]
declare(strict_types=1);

$root = $argv[1] ?? (getenv('TRAV_ROOT') ?: dirname(__DIR__, 2));
require_once rtrim($root, '/') . '/app/lib/TeamRunner.php';
require_once rtrim($root, '/') . '/app/lib/Staging.php';

$fail = 0;
function check(string $name, bool $ok): void { global $fail; echo ($ok ? 'PASS' : 'FAIL') . ': ' . $name . "\n"; if (!$ok) $fail++; }

// the rule, as approved: proposes at every ceiling, $0, code only
check('flow is built', TeamRunner::built('flow'));
check('flow acts within its tier at every ceiling (decisions/0182 release 0)', array_unique(array_values(TeamRunner::STEP_AT['flow'])) === ['act']);
check('flow costs $0', (TeamRunner::STEP_COST_MICROS['flow'] ?? -1) === 0);
check('flow is code only (no API, no session)', TeamRunner::route('flow', true) === 'code' && TeamRunner::route('flow', false) === 'none');
check('flow\'s row is unchanged', TeamRunner::STEPS['flow'] === ['ux-prototyper', 'Proposes the wireframe or flow a ticket needs, in the brand\'s tokens, as a step for a person', 'team.flow', ['min' => 'staff', 'depts' => []]]);

// the rule without the database
$w = TeamRunner::flowFrom(['/place/landmark.php'], 'Fix the landmark card');
check('one public screen: a wireframe', ($w['kind'] ?? '') === 'wireframe' && ($w['screens'] ?? []) === ['/place/landmark.php']);
check('its step says the brand\'s tokens and 390px', str_contains($w['step']['do_what'] ?? '', 'brand\'s tokens') && str_contains($w['step']['confirm'] ?? '', '390px'));
$f = TeamRunner::flowFrom(['/market/cart.php', '/market/order.php'], 'Cart to order');
check('two screens: a flow', ($f['kind'] ?? '') === 'flow');
check('a money screen names its territory', ($f['territory'] ?? '') === 'money');
check('admin and api only, no screen words: nothing', TeamRunner::flowFrom(['/admin/config/team', '/api/domains.php'], 'Tidy a helper') === null);
check('words alone: the screen it names', (TeamRunner::flowFrom([], 'The sign-up form is confusing')['kind'] ?? '') === 'flow');
check('a step already asks for a wireframe: nothing', TeamRunner::flowFrom(['/place/landmark.php'], 'x', ' Sketch the wireframe ') === null);
check('website/ paths read as public pages', (TeamRunner::flowFrom(['website/faq.php'], 'x')['screens'] ?? []) === ['/faq.php']);

if (!Staging::here()) { echo "SKIP: database checks are staging only (this is not staging)\n"; echo $fail === 0 ? "ALL PASS\n" : "$fail FAILED\n"; exit($fail === 0 ? 0 : 1); }
$pdo = Database::connection();
TeamRunner::ensure($pdo); GaugeTasks::ensure($pdo);
$who = 'flow-tests'; $made = [];

$a = GaugeTasks::add($pdo, 'area:flow-test', 'Flow test: the account page /user/accounts.php ' . uniqid(), 'test', 'tests', $who, 0); $made[] = $a;
$t = GaugeTasks::task($pdo, $a);
$p = TeamRunner::flowFor($pdo, $t);
check('a ticket naming a public page gets a proposal', $p !== null && in_array('/user/accounts.php', $p['screens'], true));
check('its privacy page is named for the Tier 4 review', ($p['territory'] ?? '') === 'privacy');
check('applies: flow has work on it', TeamRunner::applies($pdo, 'flow', $t));

$b = GaugeTasks::add($pdo, 'area:flow-test', 'Plain test: rotate a log ' . uniqid(), 'test', 'tests', $who, 0); $made[] = $b;
check('a ticket naming no screen: no work', !TeamRunner::applies($pdo, 'flow', GaugeTasks::task($pdo, $b)));

// a person's ticket is never worked (test data only, on staging)
$pdo->prepare('UPDATE control_gauge_tasks SET owner = ? WHERE id = ?')->execute(['A Person', $a]);
check('mayWork refuses a person\'s ticket', !TeamRunner::mayWork(GaugeTasks::task($pdo, $a)));
$pdo->prepare("UPDATE control_gauge_tasks SET owner = '' WHERE id = ?")->execute([$a]);

// a run, when the role is on the Team and allowed: a proposal only, then dismissed by a person
$role = TeamRoster::bySlug($pdo, 'ux-prototyper');
if ($role && TeamRoster::can($role, 'team.flow', ['min' => 'staff', 'depts' => []])[0]) {
    $line = TeamRunner::run($pdo, GaugeTasks::task($pdo, $a), 'flow', $role);
    $r = TeamRunner::runs($pdo, $a, 1)[0] ?? [];
    check('run: proposed, never done', ($r['state'] ?? '') === 'proposed' && $line !== '');
    check('run: the proposal carries a step', (json_decode((string) ($r['proposal'] ?? ''), true)['step']['do_what'] ?? '') !== '');
    check('run: one open proposal holds the next', !TeamRunner::applies($pdo, 'flow', GaugeTasks::task($pdo, $a)));
    TeamRunner::dismiss($pdo, (int) $r['id'], $who);
    check('dismissed: never proposed again', !TeamRunner::applies($pdo, 'flow', GaugeTasks::task($pdo, $a)));
    $undo = false; try { TeamRunner::undo($pdo, (int) $r['id'], $who); } catch (RuntimeException $x) { $undo = true; }
    check('a proposal has nothing to undo', $undo);
} else echo "SKIP: ux-prototyper has no level yet (set on Permissions), run checks skipped\n";

// Accept: the step is added once, with the site's own stepAdd, as the person's (added by the release line, 2026-12-02)
if ($role && TeamRoster::can($role, 'team.flow', ['min' => 'staff', 'depts' => []])[0]) {
    $c = GaugeTasks::add($pdo, 'area:flow-test', 'Flow test: the sign-up form on /user/signup.php ' . uniqid(), 'test', 'tests', $who, 0); $made[] = $c;
    TeamRunner::run($pdo, GaugeTasks::task($pdo, $c), 'flow', $role);
    $cr = $pdo->query('SELECT * FROM team_runs WHERE task_id = ' . (int) $c . " AND step = 'flow' ORDER BY id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
    $before = GaugeTasks::task($pdo, $c);
    $msg = TeamRunner::accept($pdo, (int) $cr['id'], 'A Person');
    $steps = GaugeTasks::steps($pdo, $c);
    check('accept: one step added to the ticket, in the brand\'s tokens', count($steps) === 1 && str_contains((string) $steps[0]['do_what'], 'brand\'s tokens') && str_contains($msg, 'is a step on task #' . $c));
    check('accept: the ticket\'s words, stage and owner are as they were', GaugeTasks::task($pdo, $c)['what'] === $before['what'] && GaugeTasks::task($pdo, $c)['stage'] === $before['stage'] && trim((string) GaugeTasks::task($pdo, $c)['owner']) === '');
    $twice = false; try { TeamRunner::accept($pdo, (int) $cr['id'], 'A Person'); } catch (RuntimeException $x) { $twice = true; }
    check('accept: a second Accept is refused, still one step', $twice && count(GaugeTasks::steps($pdo, $c)) === 1);
    check('accepted: with the step there, nothing more to propose', !TeamRunner::applies($pdo, 'flow', GaugeTasks::task($pdo, $c)));
}
foreach (array_reverse($made) as $id) { try { GaugeTasks::withdraw($pdo, $id, 'flow-tests cleanup', $who); } catch (Throwable $x) {} }
echo $fail === 0 ? "ALL PASS\n" : "$fail FAILED\n";
exit($fail === 0 ? 0 : 1);
