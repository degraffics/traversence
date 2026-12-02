<?php
// tools/team-tests/it-manager-db.php — the IT Manager's triage step against a database (MariaDB lv_main, STAGING=1): the whole
// step on its own tickets (gauge area:itm-test, withdrawn at the end): its work only in its lane, one proposal a ticket, Accept
// adds its checks as steps once and changes no words, Dismiss and it isn't proposed again. No outside call, no payment.
// Run: STAGING=1 php tools/team-tests/it-manager-db.php <root>   (after the bench: test-ticket.php, the 0180 roster and wave 1 levels migrations)
declare(strict_types=1);
$root = rtrim($argv[1] ?? (getenv('TRAV_ROOT') ?: dirname(__DIR__, 2)), '/');
require_once $root . '/app/lib/TeamRunner.php'; require_once $root . '/app/lib/ItManager.php'; require_once $root . '/app/lib/Staging.php';
$fail = 0; function check(string $n, bool $ok): void { global $fail; echo ($ok ? 'PASS' : 'FAIL') . ': ' . $n . "\n"; if (!$ok) $fail++; }
if (!Staging::here()) { echo "SKIP: staging only\n"; exit(0); }
$pdo = Database::connection(); TeamRunner::ensure($pdo); GaugeTasks::ensure($pdo);
$who = 'itm-tests'; $made = [];
$role = TeamRoster::bySlug($pdo, 'it-manager');
check('its role is on the roster, a Manager in Engineering', is_array($role) && TeamRoster::actsAs($role) === 'Manager · Engineering');
check('it is a built step of its role, and may take it', in_array('triage', TeamRoster::steps('it-manager'), true) && TeamRoster::can($role, 'team.triage', TeamRunner::STEPS['triage'][3])[0]);
// a ticket in its lane (it names an /admin/config page) and one that isn't (the Project Manager's default lane)
$in = GaugeTasks::add($pdo, 'area:itm-test', 'ITM test: /admin/config/releases is slow to open ' . uniqid(), 'test', 'tests', $who, 0); $made[] = $in;
$t = GaugeTasks::task($pdo, $in);
check('the ticket is a Work ticket at Planning in the IT Manager\'s lane', $t['stage'] === 'planning' && TeamRoster::lane($pdo, $t) === 'it-manager');
$out = GaugeTasks::add($pdo, 'area:itm-test', 'ITM test: a plain task with no area ' . uniqid(), 'test', 'tests', $who, 0); $made[] = $out;
$o = GaugeTasks::task($pdo, $out);
check('a ticket outside its lane is not its work', TeamRoster::lane($pdo, $o) !== 'it-manager' && !TeamRunner::applies($pdo, 'triage', $o));
check('a ticket in its lane is its work', TeamRunner::applies($pdo, 'triage', $t));
check('never a Resolution ticket, never one with a release named', !TeamRunner::applies($pdo, 'triage', ['ticket' => 'resolution'] + $t) && !TeamRunner::applies($pdo, 'triage', ['rel' => 'x.zip'] + $t));
$words = [$t['what'], $t['why'], (int) $t['priority'], $t['owner']];
TeamRunner::run($pdo, $t, 'triage', $role);
$run = $pdo->query("SELECT * FROM team_runs WHERE task_id = $in AND step = 'triage' ORDER BY id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
check('one run, a proposal, at $0', is_array($run) && $run['state'] === 'proposed' && (int) $run['cost_micros'] === 0 && str_starts_with((string) $run['did'], 'Proposed a triage: Tier '));
check('the proposal changed nothing: no steps yet', count(GaugeTasks::steps($pdo, $in)) === 0);
check('once proposed, it is not proposed again', !TeamRunner::applies($pdo, 'triage', GaugeTasks::task($pdo, $in)));
$msg = TeamRunner::accept($pdo, (int) $run['id'], 'A Person'); $n1 = count(GaugeTasks::steps($pdo, $in));
check('Accept adds its checks as steps, by the accepting person', $n1 >= 1 && str_contains($msg, 'check') && str_contains((string) GaugeTasks::steps($pdo, $in)[0]['do_what'], 'Staging & Release Workers (22)'));
$t2 = GaugeTasks::task($pdo, $in);
check('Accept changed no words, priority or owner', [$t2['what'], $t2['why'], (int) $t2['priority'], $t2['owner']] === $words);
$threw = false; try { TeamRunner::accept($pdo, (int) $run['id'], 'A Person'); } catch (RuntimeException $x) { $threw = true; }
check('a second Accept is refused, and no step is added twice', $threw && count(GaugeTasks::steps($pdo, $in)) === $n1);
// dismiss: never proposed again
$d = GaugeTasks::add($pdo, 'area:itm-test', 'ITM test: /admin/config/scheduler shows a late job ' . uniqid(), 'test', 'tests', $who, 0); $made[] = $d;
$td = GaugeTasks::task($pdo, $d); TeamRunner::run($pdo, $td, 'triage', $role);
$rd = (int) $pdo->query("SELECT id FROM team_runs WHERE task_id = $d AND step = 'triage' ORDER BY id DESC LIMIT 1")->fetchColumn();
TeamRunner::dismiss($pdo, $rd, 'A Person');
check('Dismiss: nothing added, and never proposed on that ticket again', count(GaugeTasks::steps($pdo, $d)) === 0 && !TeamRunner::applies($pdo, 'triage', GaugeTasks::task($pdo, $d)));
check('the agents\' paid API is off, one switch (TeamRunner\'s)', ItManager::agentsApiLive() === TeamRunner::AGENTS_API_LIVE && TeamRunner::AGENTS_API_LIVE === false);
foreach (array_reverse($made) as $id) { try { GaugeTasks::withdraw($pdo, $id, 'itm-tests cleanup', $who); } catch (Throwable $x) {} }
echo $fail === 0 ? "ALL PASS\n" : "$fail FAILED\n"; exit($fail === 0 ? 0 : 1);
