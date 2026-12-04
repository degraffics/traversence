<?php
// tools/team-tests/team-cmo-db.php — the Chief Marketing Officer's tier4-mission step against a database, ON STAGING ONLY.
// It makes its own tickets on gauge area:cmo-test, runs the step with an in-memory CMO row (the roster isn't changed),
// accepts its proposal, and withdraws the tickets at the end. It never switches the runner, never touches the ceiling or
// the tree, and makes no outside call or payment. Its runs stay in team_runs, marked accepted (no DELETE).
// Run on staging: php tools/team-tests/team-cmo-db.php [repo root]
declare(strict_types=1);

$root = $argv[1] ?? (getenv('TRAV_ROOT') ?: dirname(__DIR__, 2));
require_once rtrim($root, '/') . '/app/lib/TeamRunner.php';
require_once rtrim($root, '/') . '/app/lib/Staging.php';

$fail = 0;
function check(string $name, bool $ok): void { global $fail; echo ($ok ? 'PASS' : 'FAIL') . ': ' . $name . "\n"; if (!$ok) $fail++; }

if (!Staging::here()) { echo "SKIP: staging only (this is not staging)\nALL PASS\n"; exit(0); }
$pdo = Database::connection();
TeamRunner::ensure($pdo); GaugeTasks::ensure($pdo);
$who = 'cmo-tests'; $made = [];

// the rule stays as the Founder approved it
$rd = TeamRunner::ruleData();
check('rule: cmo asks team.tier4-mission at Executive, no department', ($rd['steps']['tier4-mission'] ?? null) === ['cmo', 'team.tier4-mission', ['min' => 'executive', 'depts' => []]]);
check('rule: acts within its tier at every ceiling (decisions/0182 release 0)', array_values(array_unique(TeamRunner::STEP_AT['tier4-mission'])) === ['act'] && count(TeamRunner::STEP_AT['tier4-mission']) === 4);
check('rule: costs $0', TeamRunner::STEP_COST_MICROS['tier4-mission'] === 0);
check('rule: not in STEP_AI (code only)', !isset(TeamRunner::STEP_AI['tier4-mission']) && TeamRunner::route('tier4-mission', true) === 'code');
check('built: named in BUILT', TeamRunner::built('tier4-mission'));

// a Marketing lane change that names the commission: a review with its Prior Ruling Check
$a = GaugeTasks::add($pdo, 'area:cmo-test', 'CMO test campaign: zero-commission banner ' . uniqid(), 'test', 'tests', $who, 0); $made[] = $a;
$ta = GaugeTasks::task($pdo, $a);
$r = TeamRunner::tier4MissionFor($pdo, $ta);
check('review: a Marketing lane change naming the commission', $r !== null && $r['lane'] === 'marketing-director' && $r['mission'] === true);
check('review: carries the Prior Ruling Check', $r !== null && (bool) array_filter($r['lines'], fn ($l) => str_starts_with($l, 'Prior Ruling Check')));
check('review: says a conflict goes to Tier 5', $r !== null && (bool) array_filter($r['lines'], fn ($l) => str_contains($l, 'Tier 5')));
check('applies: it has work on it', TeamRunner::applies($pdo, 'tier4-mission', $ta));

// a Marketing change touching no territory, and a mission word outside the three lanes: no review
$b = GaugeTasks::add($pdo, 'area:cmo-test', 'CMO test campaign colours ' . uniqid(), 'test', 'tests', $who, 0); $made[] = $b;
check('review: none when it touches no territory', TeamRunner::tier4MissionFor($pdo, GaugeTasks::task($pdo, $b)) === null);
$c = GaugeTasks::add($pdo, 'area:cmo-test', 'CMO test commission note ' . uniqid(), 'test', 'tests', $who, 0); $made[] = $c;
check('review: none outside Marketing, Editorial and Sales', TeamRunner::tier4MissionFor($pdo, GaugeTasks::task($pdo, $c)) === null);

// a person's ticket is never worked
$pdo->prepare('UPDATE control_gauge_tasks SET owner = ? WHERE id = ?')->execute(['A Person', $a]);
check('mayWork refuses a person\'s ticket', !TeamRunner::mayWork(GaugeTasks::task($pdo, $a)));
$pdo->prepare("UPDATE control_gauge_tasks SET owner = '' WHERE id = ?")->execute([$a]);

// run as the CMO at its Executive level (an in-memory row: the roster's level is set by the session, not here)
$role = ['status' => 'active', 'kind' => 'executive', 'acts_level' => 'executive', 'acts_dept' => ''] + (TeamRoster::bySlug($pdo, 'cmo') ?: ['slug' => 'cmo', 'name' => 'Chief Marketing Officer', 'reports_to' => '']);
$before = GaugeTasks::task($pdo, $a);
TeamRunner::run($pdo, $before, 'tier4-mission', $role);
$run = TeamRunner::runs($pdo, $a, 1)[0] ?? [];
check('run: proposes, never acts', ($run['state'] ?? '') === 'proposed' && ($run['undo_data'] ?? null) === null && ($run['step'] ?? '') === 'tier4-mission');
$p = json_decode((string) ($run['proposal'] ?? ''), true) ?: [];
check('run: the proposal holds the review', !empty($p['review']) && is_array($p['rulings'] ?? null));
check('run: costs nothing', (int) ($run['cost_micros'] ?? -1) === 0);
$mid = GaugeTasks::task($pdo, $a);
check('run: the ticket is untouched by the proposal', [$mid['what'], $mid['why'], $mid['owner'], $mid['stage']] === [$before['what'], $before['why'], $before['owner'], $before['stage']]);
check('applies: never a second review on the same ticket', !TeamRunner::applies($pdo, 'tier4-mission', $mid));

if (!empty($run['id'])) {
    $u = false; try { TeamRunner::undo($pdo, (int) $run['id'], $who); } catch (RuntimeException $x) { $u = true; }
    check('undo: a proposal has nothing to undo', $u);
    TeamRunner::accept($pdo, (int) $run['id'], $who);
    $after = GaugeTasks::task($pdo, $a);
    check('accept: settles it', (TeamRunner::get($pdo, (int) $run['id'])['settled_at'] ?? null) !== null);
    check('accept: words, owner, stage and priority as they were', [$after['what'], $after['why'], $after['owner'], $after['stage'], $after['priority']] === [$before['what'], $before['why'], $before['owner'], $before['stage'], $before['priority']]);
    $again = false; try { TeamRunner::accept($pdo, (int) $run['id'], $who); } catch (RuntimeException $x) { $again = true; }
    check('accept: a second Accept is refused', $again);
    check('applies: still no second review once accepted', !TeamRunner::applies($pdo, 'tier4-mission', $after));
} else check('run: a run was logged', false);

foreach (array_reverse($made) as $id) { try { GaugeTasks::withdraw($pdo, $id, 'cmo-tests cleanup', $who); } catch (Throwable $x) {} }
echo $fail === 0 ? "ALL PASS\n" : "$fail FAILED\n";
exit($fail === 0 ? 0 : 1);
