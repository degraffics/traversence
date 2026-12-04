<?php
// tools/team-tests/team-editorial-db.php — the Editorial Director's editorial step (agent 12) against a database, in staging
// mode (STAGING=1), with its own tickets on gauge area:editorial-test, withdrawn at the end. Its lane only; one proposal per
// reading; Accept adds the steps as the person's own and never twice; a person's ticket is never worked. No outside call.
// Run: STAGING=1 php tools/team-tests/team-editorial-db.php <root>
declare(strict_types=1);
$root = rtrim($argv[1] ?? (getenv('TRAV_ROOT') ?: dirname(__DIR__, 2)), '/');
require_once $root . '/app/lib/TeamRunner.php';
require_once $root . '/app/lib/EditorialDirector.php';
require_once $root . '/app/lib/Staging.php';
$fail = 0;
function check(string $name, bool $ok): void { global $fail; echo ($ok ? 'PASS' : 'FAIL') . ': ' . $name . "\n"; if (!$ok) $fail++; }

$rd = TeamRunner::ruleData();
check('rule: editorial entry as approved', ($rd['steps']['editorial'] ?? null) === ['editorial-director', 'team.editorial', ['min' => 'manager', 'depts' => []]]);
check('rule: acts within its tier at every ceiling (decisions/0182 release 0), $0, code only', array_values(array_unique(array_values(TeamRunner::STEP_AT['editorial']))) === ['act'] && (TeamRunner::STEP_COST_MICROS['editorial'] ?? -1) === 0 && !isset(TeamRunner::STEP_AI['editorial']));
check('built: named in BUILT', TeamRunner::built('editorial'));
check('the agents\' API stays closed', EditorialDirector::apiReady()[0] === false && TeamRunner::AGENTS_API_LIVE === false);
if (!Staging::here()) { echo "SKIP: the database part is staging only\n"; echo $fail === 0 ? "ALL PASS\n" : "$fail FAILED\n"; exit($fail === 0 ? 0 : 1); }

$pdo = Database::connection(); TeamRunner::ensure($pdo); GaugeTasks::ensure($pdo);
$who = 'editorial-tests'; $made = [];
$mk = function (string $what) use ($pdo, $who, &$made): array { $id = GaugeTasks::add($pdo, 'area:editorial-test', $what . ' ' . uniqid(), 'test', 'tests', $who, 0); $made[] = $id; return GaugeTasks::task($pdo, $id); };
$t = $mk('Reword the FAQ copy on /faq.php about guides');
check('db: a FAQ wording ticket is in the Editorial lane', TeamRoster::lane($pdo, $t) === 'editorial-director');
check('db: it is its work', TeamRunner::applies($pdo, 'editorial', $t));
$other = $mk('Fix the cron job for app/lib/Scheduler.php');
check('db: a ticket in another lane is not its work', TeamRoster::lane($pdo, $other) !== 'editorial-director' && !TeamRunner::applies($pdo, 'editorial', $other));
check('db: a resolution ticket is never its work', !TeamRunner::applies($pdo, 'editorial', ['ticket' => 'resolution'] + $t));
check('db: nor a ticket past Building', !TeamRunner::applies($pdo, 'editorial', ['stage' => 'confirmation'] + $t));
$role = TeamRoster::bySlug($pdo, 'editorial-director');
check('db: its role is on the roster', is_array($role));
if ($role) {
    $pdo->prepare("UPDATE team_roster SET acts_level = 'manager', acts_dept = '' WHERE slug = 'editorial-director' AND acts_level = ''")->execute(); $role = TeamRoster::bySlug($pdo, 'editorial-director');
    TeamRunner::run($pdo, $t, 'editorial', $role);
    $run = $pdo->query('SELECT * FROM team_runs WHERE task_id = ' . (int) $t['id'] . " AND step = 'editorial' ORDER BY id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
    $p = is_array($run) ? (json_decode((string) $run['proposal'], true) ?: []) : [];
    $keys = array_column((array) ($p['steps'] ?? []), 'key');
    check('db: one run, a proposal of its checks as steps', is_array($run) && $run['state'] === 'proposed' && in_array('faq', $keys, true) && in_array('phone', $keys, true) && in_array('voice', $keys, true));
    check('db: words to write go to a session as a lean ask, never a paid call', ($p['route'] ?? '') === 'session' && in_array('ask', $keys, true) && (int) $run['cost_micros'] === 0);
    check('db: the proposal changed nothing on the ticket', GaugeTasks::steps($pdo, (int) $t['id']) === [] && GaugeTasks::task($pdo, (int) $t['id'])['what'] === $t['what']);
    check('db: while it is open, not its work again', !TeamRunner::applies($pdo, 'editorial', GaugeTasks::task($pdo, (int) $t['id'])));
    $msg = TeamRunner::accept($pdo, (int) $run['id'], 'A Person');
    $steps = GaugeTasks::steps($pdo, (int) $t['id']);
    check('db: Accept adds each step to the ticket and says so', count($steps) === count($keys) && str_contains($msg, count($keys) . ' steps added'));
    check('db: the ticket\'s own words and owner are as they were', GaugeTasks::task($pdo, (int) $t['id'])['what'] === $t['what'] && trim((string) GaugeTasks::task($pdo, (int) $t['id'])['owner']) === '');
    $twice = false; try { TeamRunner::accept($pdo, (int) $run['id'], 'A Person'); } catch (RuntimeException $x) { $twice = true; }
    check('db: a second Accept is refused', $twice && count(GaugeTasks::steps($pdo, (int) $t['id'])) === count($keys));
    check('db: with its checks now steps, nothing more to propose', !TeamRunner::applies($pdo, 'editorial', GaugeTasks::task($pdo, (int) $t['id'])));
    $d = $mk('New wording for the guide page labels on /guide');
    TeamRunner::run($pdo, $d, 'editorial', $role);
    $dr = $pdo->query('SELECT * FROM team_runs WHERE task_id = ' . (int) $d['id'] . " AND step = 'editorial' ORDER BY id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
    TeamRunner::dismiss($pdo, (int) $dr['id'], 'A Person');
    check('db: Dismiss adds nothing, and the same proposal is never made again', GaugeTasks::steps($pdo, (int) $d['id']) === [] && !TeamRunner::applies($pdo, 'editorial', GaugeTasks::task($pdo, (int) $d['id'])));
    $pdo->prepare('UPDATE control_gauge_tasks SET owner = ? WHERE id = ?')->execute(['A Person', (int) $other['id']]);
    check('db: a person\'s ticket is never worked', !TeamRunner::mayWork(GaugeTasks::task($pdo, (int) $other['id'])));
}
foreach (array_reverse($made) as $id) { try { GaugeTasks::withdraw($pdo, $id, 'editorial-tests cleanup', $who); } catch (Throwable $x) {} }
echo $fail === 0 ? "ALL PASS\n" : "$fail FAILED\n";
exit($fail === 0 ? 0 : 1);
