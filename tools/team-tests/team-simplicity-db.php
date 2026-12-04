<?php
// tools/team-tests/team-simplicity-db.php — the Cognitive Load & Simplicity Guardian's simplicity step against a database,
// ON STAGING ONLY. It makes its own tickets on gauge area:simplicity-test, runs the step on them, accepts or dismisses its
// proposals, and withdraws every ticket at the end (its team_runs rows stay, as every run's do). It never switches the runner,
// never touches the ceiling or the tree, and makes no outside call or payment.
// Run on staging: php tools/team-tests/team-simplicity-db.php [repo root]
declare(strict_types=1);

$root = $argv[1] ?? (getenv('TRAV_ROOT') ?: dirname(__DIR__, 2));
require_once rtrim($root, '/') . '/app/lib/TeamRunner.php';
require_once rtrim($root, '/') . '/app/lib/Staging.php';

$fail = 0;
function check(string $name, bool $ok): void { global $fail; echo ($ok ? 'PASS' : 'FAIL') . ': ' . $name . "\n"; if (!$ok) $fail++; }

// the rule, unchanged from the approved list (team-agents-rules.md row 26)
$rd = TeamRunner::ruleData();
check('rule: role, action and default as approved', $rd['steps']['simplicity'] === ['cognitive-load', 'team.simplicity', ['min' => 'staff', 'depts' => []]]);
check('rule: acts within its tier at every ceiling (decisions/0182 release 0)', array_unique(array_values(TeamRunner::STEP_AT['simplicity'])) === ['act']);
check('rule: costs $0, code only', TeamRunner::STEP_COST_MICROS['simplicity'] === 0 && !isset(TeamRunner::STEP_AI['simplicity']) && TeamRunner::route('simplicity', true) === 'code');
check('built: named in BUILT', TeamRunner::built('simplicity'));

// the rule without the database
$six = "- one\n- two\n- three\n- four\n- five\n- six";
$s = TeamRunner::simplicityFrom($six, []);
check('from: six things keep three, move three', count($s['keep'] ?? []) === 3 && count($s['move'] ?? []) === 3 && ($s['move'][0] ?? '') === 'four');
check('from: two things on one screen are left alone', TeamRunner::simplicityFrom("one; two", ['/place/x.php']) === null);
$s = TeamRunner::simplicityFrom('one', ['/place/a.php', '/user/b.php']);
check('from: two screens keep the first', ($s['screen'] ?? '') === '/place/a.php' && count($s['move'] ?? []) === 1);

if (!Staging::here()) { echo "SKIP: the database checks are staging only (this is not staging)\n" . ($fail === 0 ? "ALL PASS\n" : "$fail FAILED\n"); exit($fail === 0 ? 0 : 1); }
$pdo = Database::connection();
TeamRunner::ensure($pdo); GaugeTasks::ensure($pdo);
$who = 'simplicity-tests'; $made = [];
$mk = function (string $what, string $scope) use ($pdo, $who, &$made): int {
    $id = GaugeTasks::add($pdo, 'area:simplicity-test', $what . ' ' . uniqid(), 'test', 'tests', $who, 0); $made[] = $id;
    // test data only, on staging (data_reason: the step reads In scope; the PM's test sets its own fields the same way)
    $pdo->prepare('UPDATE control_gauge_tasks SET in_scope = ? WHERE id = ?')->execute([$scope, $id]);
    return $id;
};
$heavy = $mk('Simplicity test heavy', $six);
$light = $mk('Simplicity test light', "one\ntwo");
check('applies: a heavy ticket has work', TeamRunner::applies($pdo, 'simplicity', GaugeTasks::task($pdo, $heavy)));
check('applies: a light ticket has none', !TeamRunner::applies($pdo, 'simplicity', GaugeTasks::task($pdo, $light)));

// a person's ticket is never worked (pick's mayWork)
$pdo->prepare('UPDATE control_gauge_tasks SET owner = ? WHERE id = ?')->execute(['A Person', $heavy]);
check('mayWork refuses a person\'s ticket', !TeamRunner::mayWork(GaugeTasks::task($pdo, $heavy)));
$pdo->prepare("UPDATE control_gauge_tasks SET owner = '' WHERE id = ?")->execute([$heavy]);

// the role, as the roster holds it; a stand-in row with the level its step asks for when the roster has none
$role = TeamRoster::bySlug($pdo, 'cognitive-load') ?: ['slug' => 'cognitive-load', 'name' => 'Cognitive Load & Simplicity Guardian', 'status' => 'active', 'kind' => 'keeper', 'acts_level' => 'staff', 'acts_dept' => ''];
[$ok, $no] = TeamRoster::can($role, 'team.simplicity', ['min' => 'staff', 'depts' => []]);
if (!$ok) {
    echo 'SKIP: the role can\'t take team.simplicity here (' . $no . '): its level is set on Permissions' . "\n";
} else {
    $before = GaugeTasks::task($pdo, $heavy);
    $line = TeamRunner::run($pdo, $before, 'simplicity', $role);
    $run = TeamRunner::runs($pdo, $heavy, 1)[0] ?? [];
    $p = json_decode((string) ($run['proposal'] ?? ''), true) ?: [];
    check('run: proposes, does nothing', ($run['state'] ?? '') === 'proposed' && ($run['step'] ?? '') === 'simplicity' && str_contains($line, 'Proposed: trim it'));
    check('run: costs nothing', (int) ($run['cost_micros'] ?? -1) === 0);
    check('run: moves three things', count($p['move'] ?? []) === 3);
    $after = GaugeTasks::task($pdo, $heavy);
    check('run: the ticket\'s words and owner are untouched', $after['in_scope'] === $before['in_scope'] && $after['what'] === $before['what'] && (string) $after['owner'] === (string) $before['owner']);
    check('applies: no second proposal while one is open', !TeamRunner::applies($pdo, 'simplicity', $after));
    $undo = '';
    try { TeamRunner::undo($pdo, (int) $run['id'], $who); } catch (RuntimeException $x) { $undo = $x->getMessage(); }
    check('undo: a proposal has nothing to undo', str_contains($undo, 'Accept or Dismiss'));

    $msg = TeamRunner::accept($pdo, (int) $run['id'], $who);
    preg_match('/task #(\d+) opened/', $msg, $m); $cid = (int) ($m[1] ?? 0); if ($cid) $made[] = $cid;
    $c = $cid ? GaugeTasks::task($pdo, $cid) : null;
    check('accept: opens the split under it', $c && (int) $c['parent_id'] === $heavy && str_starts_with((string) $c['source'], TeamRunner::SIMPLE_SOURCE));
    check('accept: the split names what moved', $c && str_contains((string) $c['why'], 'four') && str_contains((string) $c['why'], 'six'));
    check('accept: the ticket\'s In scope is left as written', GaugeTasks::task($pdo, $heavy)['in_scope'] === $before['in_scope']);
    check('accept: never on its own split', $c && TeamRunner::simplicityFor($pdo, $c) === null);
    check('applies: once per ticket, after it\'s accepted', !TeamRunner::applies($pdo, 'simplicity', GaugeTasks::task($pdo, $heavy)));
    $again = '';
    try { TeamRunner::accept($pdo, (int) $run['id'], $who); } catch (RuntimeException $x) { $again = $x->getMessage(); }
    check('accept: a second accept is refused', str_contains($again, 'already'));

    // a dismissed proposal changes nothing and isn't made again
    $other = $mk('Simplicity test dismissed', $six);
    TeamRunner::run($pdo, GaugeTasks::task($pdo, $other), 'simplicity', $role);
    $r2 = TeamRunner::runs($pdo, $other, 1)[0] ?? [];
    TeamRunner::dismiss($pdo, (int) ($r2['id'] ?? 0), $who);
    $st = $pdo->prepare('SELECT COUNT(*) FROM control_gauge_tasks WHERE parent_id = ?'); $st->execute([$other]);
    check('dismiss: no split opened', (int) $st->fetchColumn() === 0);
    check('dismiss: not proposed again', !TeamRunner::applies($pdo, 'simplicity', GaugeTasks::task($pdo, $other)));
}

foreach (array_reverse($made) as $id) { try { GaugeTasks::withdraw($pdo, $id, 'simplicity-tests cleanup', $who); } catch (Throwable $x) {} }
echo $fail === 0 ? "ALL PASS\n" : "$fail FAILED\n";
exit($fail === 0 ? 0 : 1);
