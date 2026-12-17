<?php
// tools/team-tests/team-cio-db.php — the CIO's tier4-data step against a database, ON STAGING ONLY. It makes its own tickets on
// gauge area:cio-test, runs the step as a test role row (never a test account), accepts its proposal, and withdraws every ticket
// at the end. It never switches the runner, never touches the ceiling or the tree, and makes no outside call or payment.
// Run on staging: php tools/team-tests/team-cio-db.php [repo root]
declare(strict_types=1);

$root = $argv[1] ?? (getenv('TRAV_ROOT') ?: dirname(__DIR__, 2));
require_once rtrim($root, '/') . '/app/lib/TeamRunner.php';
require_once rtrim($root, '/') . '/app/lib/Staging.php';

$fail = 0;
function check(string $name, bool $ok): void { global $fail; echo ($ok ? 'PASS' : 'FAIL') . ': ' . $name . "\n"; if (!$ok) $fail++; }

// the rule entries stay as approved (ruleData unchanged)
check('rule: role cio, team.tier4-data, Executive, no department', TeamRunner::STEPS['tier4-data'][0] === 'cio' && TeamRunner::STEPS['tier4-data'][2] === 'team.tier4-data'
    && TeamRunner::STEPS['tier4-data'][3] === ['min' => 'executive', 'depts' => []]);
check('rule: acts within its tier at every ceiling (decisions/0182 release 0)', array_unique(array_values(TeamRunner::STEP_AT['tier4-data'])) === ['act'] && count(TeamRunner::STEP_AT['tier4-data']) === count(TeamRunner::CEILINGS));
check('rule: costs $0, code only', TeamRunner::STEP_COST_MICROS['tier4-data'] === 0 && !isset(TeamRunner::STEP_AI['tier4-data']) && TeamRunner::route('tier4-data', true) === 'code');
check('built: named in BUILT', TeamRunner::built('tier4-data'));

// what it touches, without the database
$h = TeamRunner::tier4DataTouches(['lib:DbUpdates', 'path:/admin/people.php', 'lib:Orders', 'table:users']);
check('touches: data and privacy found', isset($h['data'], $h['privacy']) && in_array('table:users', $h['privacy'], true));
check('touches: money is not this step\'s', !isset($h['money']) && count($h) === 2);
check('touches: internal systems (an admin page, a job) are the CIO\'s', isset(TeamRunner::tier4DataTouches(['path:/admin/stages.php', 'job:team_tick'])['internal']) && count(TeamRunner::tier4DataTouches(['path:/admin/stages.php', 'job:team_tick'])['internal']) === 2);
check('touches: a public page is not internal', TeamRunner::tier4DataTouches(['path:/faq.php', 'path:/place/x.php']) === []);
check('touches: a FAQ page touches neither', TeamRunner::tier4DataTouches(['path:/faq.php']) === []);
$sq = TeamRunner::tier4DataTargets(['what' => 'x', 'why' => 'y', 'build_brief' => 'UPDATE listings SET a = 1; DROP TABLE tmp_x']);
check('targets: capital SQL mutations named', in_array('sql:UPDATE', $sq, true) && in_array('sql:DROP', $sq, true));
check('targets: "update the wording" is not SQL', !in_array('sql:UPDATE', TeamRunner::tier4DataTargets(['what' => 'update the wording', 'why' => '', 'build_brief' => 'update the label']), true));
check('touches: SQL mutation is data', isset(TeamRunner::tier4DataTouches($sq)['data']));

if (!Staging::here()) { echo "SKIP: database part is staging only\n"; echo $fail === 0 ? "ALL PASS\n" : "$fail FAILED\n"; exit($fail === 0 ? 0 : 1); }
$pdo = Database::connection();
TeamRunner::ensure($pdo); GaugeTasks::ensure($pdo);
$who = 'cio-tests'; $made = [];

// a Work ticket that names a privacy page and a data library; and a plain wording ticket
$a = GaugeTasks::add($pdo, 'area:cio-test', 'CIO test ' . uniqid(), 'Touches /admin/people.php and app/lib/DbUpdates.php', 'tests', $who, 0); $made[] = $a;
$plain = GaugeTasks::add($pdo, 'area:cio-test', 'CIO test plain ' . uniqid(), 'Fix a typo in a label', 'tests', $who, 0); $made[] = $plain;
$t = GaugeTasks::task($pdo, $a); $what = (string) $t['what'];
check('applies: a data and privacy Work ticket', TeamRunner::applies($pdo, 'tier4-data', $t));
check('applies: not a plain wording ticket', !TeamRunner::applies($pdo, 'tier4-data', GaugeTasks::task($pdo, $plain)));
check('applies: never a Resolution (a Founder ruling)', !TeamRunner::applies($pdo, 'tier4-data', ['ticket' => 'resolution'] + $t));
check('applies: never its own review ticket', !TeamRunner::applies($pdo, 'tier4-data', ['source' => TeamRunner::CIO_SOURCE . '1)'] + $t));
check('mayWork refuses a person\'s ticket', !TeamRunner::mayWork(['owner' => 'A Person'] + $t));

$v = TeamRunner::tier4DataFor($pdo, $t);
check('review: names data and privacy', $v !== null && in_array('data', $v['territories'], true) && in_array('privacy', $v['territories'], true));
check('review: the CIO alone where nothing reaches customers', ($v['with'] ?? 'x') === '' && str_contains(implode(' ', $v['check'] ?? []), 'CIO\'s'));
$va = TeamRunner::tier4DataFor($pdo, ['id' => $a, 'what' => 'x /admin/router.php', 'why' => 'y', 'build_brief' => 'UPDATE t SET a = 1', 'in_scope' => ''] + $t);
check('review: with the CTO where data feeds an address', ($va['with'] ?? '') === 'cto');
check('review: carries the Prior Ruling Check', is_array($v['prior'] ?? null) && str_contains(implode(' ', $v['check']), 'Prior Ruling Check'));

// run as the CIO (a role row in memory, Executive, no department), proposes only
$role = ['slug' => 'cio', 'name' => 'Chief Information Officer', 'status' => 'active', 'kind' => 'executive', 'acts_level' => 'executive', 'acts_dept' => '', 'reports_to' => ''];
$line = TeamRunner::run($pdo, $t, 'tier4-data', $role);
$run = TeamRunner::runs($pdo, $a, 1)[0] ?? [];
check('run: logged as a proposal', ($run['step'] ?? '') === 'tier4-data' && ($run['state'] ?? '') === 'proposed' && str_contains($line, 'Tier 4 review'));
check('run: it costs nothing', (int) ($run['cost_micros'] ?? -1) === 0);
check('run: the ticket is not changed by a proposal', (string) GaugeTasks::task($pdo, $a)['what'] === $what && (string) GaugeTasks::task($pdo, $a)['owner'] === (string) $t['owner']);
check('applies: once per ticket', !TeamRunner::applies($pdo, 'tier4-data', GaugeTasks::task($pdo, $a)));
$undoRefused = false; try { TeamRunner::undo($pdo, (int) $run['id'], $who); } catch (RuntimeException $x) { $undoRefused = true; }
check('undo: a proposal has nothing to undo', $undoRefused);

// a person accepts: #2031 (Jason, 2026-12-16: "a ticket should not spawn multiple tickets"): the review is logbook lines and a record on
// THIS ticket, never a review ticket; the original's words untouched
$before = (int) $pdo->query('SELECT COUNT(*) FROM control_gauge_tasks')->fetchColumn();
$msg = TeamRunner::accept($pdo, (int) $run['id'], $who);
$st = $pdo->prepare("SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = ? AND body LIKE 'Tier 4 review accepted%'"); $st->execute([$a]);
check('accept: no review ticket opened; the review is a record on the ticket itself (#2031)', (int) $pdo->query('SELECT COUNT(*) FROM control_gauge_tasks')->fetchColumn() === $before
    && (int) $st->fetchColumn() === 1 && str_contains($msg, 'task #' . $a));
check('accept: never over a person\'s words', (string) GaugeTasks::task($pdo, $a)['what'] === $what);
$again = false; try { TeamRunner::accept($pdo, (int) $run['id'], $who); } catch (RuntimeException $x) { $again = true; }
check('accept: a second Accept is refused', $again);

foreach (array_reverse($made) as $id) { try { GaugeTasks::withdraw($pdo, $id, 'cio-tests cleanup', $who); } catch (Throwable $x) {} }
echo $fail === 0 ? "ALL PASS\n" : "$fail FAILED\n";
exit($fail === 0 ? 0 : 1);
