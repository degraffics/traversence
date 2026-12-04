<?php
// tools/team-tests/team-content-db.php — the Front-End Content Writers' content step (agent 13) against a database, in staging
// mode (STAGING=1), with its own tickets on gauge area:content-test, withdrawn at the end. The Editorial lane at Planning only;
// once per ticket; Accept fills only what is empty, as the person's Edit; a person's words stay. No outside call.
// Run: STAGING=1 php tools/team-tests/team-content-db.php <root>
declare(strict_types=1);
$root = rtrim($argv[1] ?? (getenv('TRAV_ROOT') ?: dirname(__DIR__, 2)), '/');
require_once $root . '/app/lib/TeamRunner.php';
require_once $root . '/app/lib/TeamContent.php';
require_once $root . '/app/lib/Staging.php';
$fail = 0;
function check(string $name, bool $ok): void { global $fail; echo ($ok ? 'PASS' : 'FAIL') . ': ' . $name . "\n"; if (!$ok) $fail++; }

$rd = TeamRunner::ruleData();
check('rule: content entry as approved, its role the live slug', ($rd['steps']['content'] ?? null) === ['content-editor', 'team.content', ['min' => 'staff', 'depts' => []]] && TeamContent::SLUG === TeamRunner::STEPS['content'][0]);
check('rule: acts within its tier at every ceiling (decisions/0182 release 0), $0, code only', array_values(array_unique(array_values(TeamRunner::STEP_AT['content']))) === ['act'] && (TeamRunner::STEP_COST_MICROS['content'] ?? -1) === 0 && !isset(TeamRunner::STEP_AI['content']));
check('built: named in BUILT', TeamRunner::built('content'));
check('the agents\' API stays closed', TeamContent::apiOpen() === false && TeamRunner::AGENTS_API_LIVE === false);
if (!Staging::here()) { echo "SKIP: the database part is staging only\n"; echo $fail === 0 ? "ALL PASS\n" : "$fail FAILED\n"; exit($fail === 0 ? 0 : 1); }

$pdo = Database::connection(); TeamRunner::ensure($pdo); GaugeTasks::ensure($pdo);
$who = 'content-tests'; $made = [];
$mk = function (string $what) use ($pdo, $who, &$made): array { $id = GaugeTasks::add($pdo, 'area:content-test', $what . ' ' . uniqid(), 'test', 'tests', $who, 0); $made[] = $id; return GaugeTasks::task($pdo, $id); };
$t = $mk('Add an FAQ entry on /faq.php about saving a guide');
check('db: an FAQ ticket at Planning in the Editorial lane is its work', (string) $t['stage'] === 'planning' && TeamRoster::lane($pdo, $t) === 'editorial-director' && TeamRunner::applies($pdo, 'content', $t));
check('db: not at Building', !TeamRunner::applies($pdo, 'content', ['stage' => 'building'] + $t));
check('db: not a resolution ticket', !TeamRunner::applies($pdo, 'content', ['ticket' => 'resolution'] + $t));
$other = $mk('Fix the cron job for app/lib/Scheduler.php');
check('db: not a ticket in another lane', !TeamRunner::applies($pdo, 'content', $other));
check('db: not one that touches a high-risk territory', !TeamRunner::applies($pdo, 'content', $mk('Reword the FAQ copy for app/lib/Orders.php refunds')));
$role = TeamRoster::bySlug($pdo, 'content-editor');
check('db: its role is on the roster, with a level', is_array($role) && (string) $role['acts_level'] !== '');
if ($role) {
    $pdo->prepare('UPDATE control_gauge_tasks SET goal = ? WHERE id = ?')->execute(['A person wrote this goal', (int) $t['id']]); $t = GaugeTasks::task($pdo, (int) $t['id']);
    TeamRunner::run($pdo, $t, 'content', $role);
    $run = $pdo->query('SELECT * FROM team_runs WHERE task_id = ' . (int) $t['id'] . " AND step = 'content' ORDER BY id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
    $p = is_array($run) ? (json_decode((string) $run['proposal'], true) ?: []) : [];
    check('db: one run, a proposal of the empty parts only (the goal a person wrote is not in it)', is_array($run) && $run['state'] === 'proposed' && array_keys((array) ($p['fields'] ?? [])) === ['in_scope', 'out_scope', 'done_when'] && ($p['kind'] ?? '') === 'faq');
    check('db: it says its route (code, API closed, a session for the words) and costs nothing', count((array) ($p['route'] ?? [])) === 3 && str_contains((string) $p['route'][1], 'Closed') && (int) $run['cost_micros'] === 0);
    check('db: the proposal changed nothing on the ticket', trim((string) GaugeTasks::task($pdo, (int) $t['id'])['in_scope']) === '');
    check('db: once per ticket: not its work again', !TeamRunner::applies($pdo, 'content', GaugeTasks::task($pdo, (int) $t['id'])));
    $msg = TeamRunner::accept($pdo, (int) $run['id'], 'A Person');
    $after = GaugeTasks::task($pdo, (int) $t['id']);
    check('db: Accept fills the three empty parts and says so', str_contains($msg, '3 parts of its scope filled') && trim((string) $after['in_scope']) !== '' && trim((string) $after['done_when']) !== '');
    check('db: what a person wrote stays, and the ticket\'s words, stage and owner', $after['goal'] === 'A person wrote this goal' && $after['what'] === $t['what'] && $after['stage'] === 'planning' && trim((string) $after['owner']) === '');
    $twice = false; try { TeamRunner::accept($pdo, (int) $run['id'], 'A Person'); } catch (RuntimeException $x) { $twice = true; }
    check('db: a second Accept is refused', $twice);
    $d = $mk('Fix the wording of the labels on /guide');
    TeamRunner::run($pdo, $d, 'content', $role);
    $dr = $pdo->query('SELECT * FROM team_runs WHERE task_id = ' . (int) $d['id'] . " AND step = 'content' ORDER BY id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
    TeamRunner::dismiss($pdo, (int) $dr['id'], 'A Person');
    check('db: Dismiss fills nothing, and it never asks again', trim((string) GaugeTasks::task($pdo, (int) $d['id'])['goal']) === '' && !TeamRunner::applies($pdo, 'content', GaugeTasks::task($pdo, (int) $d['id'])));
    $pdo->prepare('UPDATE control_gauge_tasks SET owner = ? WHERE id = ?')->execute(['A Person', (int) $other['id']]);
    check('db: a person\'s ticket is never worked', !TeamRunner::mayWork(GaugeTasks::task($pdo, (int) $other['id'])));
}
foreach (array_reverse($made) as $id) { try { GaugeTasks::withdraw($pdo, $id, 'content-tests cleanup', $who); } catch (Throwable $x) {} }
echo $fail === 0 ? "ALL PASS\n" : "$fail FAILED\n";
exit($fail === 0 ? 0 : 1);
