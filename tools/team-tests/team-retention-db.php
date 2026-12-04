<?php
// tools/team-tests/team-retention-db.php — agent 42's retention step (Partnerships & Retention Leads, role 32) against a database,
// ON STAGING ONLY. It makes its own tickets on gauge area:retention-test, reads what the step would propose, runs it only if the
// role already holds a level that allows team.retention, accepts and dismisses its own proposals, and withdraws its tickets at the
// end. It never switches the runner, never touches the ceiling, the tree or a role's level, and makes no outside call or payment.
// Run on staging: php tools/team-tests/team-retention-db.php [repo root]
declare(strict_types=1);

$root = $argv[1] ?? (getenv('TRAV_ROOT') ?: dirname(__DIR__, 2));
require_once rtrim($root, '/') . '/app/lib/TeamRunner.php';
require_once rtrim($root, '/') . '/app/lib/Staging.php';

$fail = 0;
function check(string $name, bool $ok): void { global $fail; echo ($ok ? 'PASS' : 'FAIL') . ': ' . $name . "\n"; if (!$ok) $fail++; }

// its rules, as approved (handoffs/team-agents-rules.md row 42)
$S = TeamRunner::STEPS['retention'];
check('rule: partnerships, team.retention, Staff, no department', $S[0] === 'partnerships' && $S[2] === 'team.retention' && $S[3] === ['min' => 'staff', 'depts' => []]);
check('rule: acts within its tier at every ceiling (decisions/0182 release 0)', array_values(array_unique(TeamRunner::STEP_AT['retention'])) === ['act'] && count(TeamRunner::STEP_AT['retention']) === count(TeamRunner::CEILINGS));
check('rule: costs $0', TeamRunner::STEP_COST_MICROS['retention'] === 0);
check('rule: code only', !isset(TeamRunner::STEP_AI['retention']) && TeamRunner::route('retention', true) === 'code');
check('built: named in BUILT', TeamRunner::built('retention'));

// the rule without the database
$p = TeamRunner::retentionFrom('Renewal for a lapsed member', 'Planning', 0, [], 7, 'Project Manager');
check('from: a retention case', ($p['kind'] ?? '') === 'retention' && str_starts_with($p['what'] ?? '', 'Next step for task #7: '));
check('from: a partner', (TeamRunner::retentionFrom('Partner asks for new photos', 'Building', 1, [], 8, 'Sales Director')['kind'] ?? '') === 'partner');
check('from: partner onboarding is left to agent 41', TeamRunner::retentionFrom('Partner onboarding for a new shop', 'Planning', 0, [], 8, 'x') === null);
check('from: nothing for an unrelated ticket', TeamRunner::retentionFrom('Fix the footer spacing', 'Planning', 9, [], 8, 'x') === null);
$m = TeamRunner::retentionFrom('Retention: the partner wants a refund', 'Building', 0, [], 9, 'x');
check('from: money goes to Accounting, never moved here', str_contains($m['what'] ?? '', 'Accounting') && str_contains($m['what'] ?? '', 'never moves money'));
check('from: its gate first', str_contains(TeamRunner::retentionFrom('Churned partner', 'Planning', 0, ['a goal'], 9, 'x')['what'] ?? '', 'a goal'));
check('from: a follow-up after 3 idle days', str_contains(TeamRunner::retentionFrom('Churned partner', 'Building', 5, [], 9, 'x')['what'] ?? '', '5 days'));

if (!Staging::here()) { echo "SKIP: the database checks, staging only (this is not staging)\n"; echo $fail === 0 ? "ALL PASS\n" : "$fail FAILED\n"; exit($fail === 0 ? 0 : 1); }
$pdo = Database::connection();
TeamRunner::ensure($pdo); GaugeTasks::ensure($pdo);
$who = 'retention-tests'; $made = [];

$a = GaugeTasks::add($pdo, 'area:retention-test', 'Retention test: renewal for a lapsed partner ' . uniqid(), 'test', 'tests', $who, 0); $made[] = $a;
$f = TeamRunner::retentionFor($pdo, GaugeTasks::task($pdo, $a));
check('for: finds the retention case', ($f['kind'] ?? '') === 'retention');
check('applies: the step has work on it', TeamRunner::applies($pdo, 'retention', GaugeTasks::task($pdo, $a)));
$b = GaugeTasks::add($pdo, 'area:retention-test', 'Retention test: renewal check in /admin/config/switches ' . uniqid(), 'test', 'tests', $who, 0); $made[] = $b;
check('for: another lane\'s ticket is left to it', TeamRunner::retentionFor($pdo, GaugeTasks::task($pdo, $b)) === null);
$c0 = GaugeTasks::add($pdo, 'area:retention-test', 'Rt test: fix the footer ' . uniqid(), 'test', 'tests', $who, 0); $made[] = $c0;
check('applies: not a partner or retention ticket', !TeamRunner::applies($pdo, 'retention', GaugeTasks::task($pdo, $c0)));

// a person's ticket is never worked (test data only, on staging)
$pdo->prepare('UPDATE control_gauge_tasks SET owner = ? WHERE id = ?')->execute(['A Person', $a]);
check('mayWork refuses a person\'s ticket', !TeamRunner::mayWork(GaugeTasks::task($pdo, $a)));
check('for: never a person\'s ticket', TeamRunner::retentionFor($pdo, GaugeTasks::task($pdo, $a)) === null);
$pdo->prepare("UPDATE control_gauge_tasks SET owner = '' WHERE id = ?")->execute([$a]);

$role = TeamRoster::bySlug($pdo, 'partnerships');
if (!$role || !TeamRoster::can($role, 'team.retention', $S[3])[0]) {
    echo "SKIP: run, accept and dismiss (the partnerships role has no active level allowing team.retention yet)\n";
} else {
    $before = GaugeTasks::task($pdo, $a);
    TeamRunner::run($pdo, $before, 'retention', $role);
    $r = TeamRunner::runs($pdo, $a, 1)[0] ?? [];
    check('run: proposed, never done', ($r['state'] ?? '') === 'proposed' && ($r['step'] ?? '') === 'retention');
    check('run: costs $0', (int) ($r['cost_micros'] ?? -1) === 0);
    $after = GaugeTasks::task($pdo, $a);
    check('run: the ticket\'s words and owner unchanged', $after['what'] === $before['what'] && $after['why'] === $before['why'] && $after['owner'] === $before['owner']);
    check('applies: no second proposal while one is open', !TeamRunner::applies($pdo, 'retention', $after));
    $refused = false; try { TeamRunner::undo($pdo, (int) ($r['id'] ?? 0), $who); } catch (RuntimeException $x) { $refused = true; }
    check('undo: a proposal is accepted or dismissed, never undone', $refused);
    $msg = TeamRunner::accept($pdo, (int) ($r['id'] ?? 0), $who);
    $cid = preg_match('/task #(\d+)/', $msg, $mm) ? (int) $mm[1] : 0; if ($cid) $made[] = $cid;
    $c = $cid ? GaugeTasks::task($pdo, $cid) : null;
    check('accept: opens the next step as its child ticket', $c && (int) $c['parent_id'] === $a && $c['source'] === TeamRunner::RETENTION_SOURCE . $a . ')');
    check('accept: the ticket\'s own words stay as written', GaugeTasks::task($pdo, $a)['what'] === $before['what']);
    check('for: quiet while its next step is open', TeamRunner::retentionFor($pdo, GaugeTasks::task($pdo, $a)) === null);
    check('for: never on its own next-step ticket', $c && TeamRunner::retentionFor($pdo, $c) === null);
    $twice = false; try { TeamRunner::accept($pdo, (int) ($r['id'] ?? 0), $who); } catch (RuntimeException $x) { $twice = true; }
    check('accept: a second Accept is refused', $twice);

    $d = GaugeTasks::add($pdo, 'area:retention-test', 'Retention test: partner asks about a co-op offer ' . uniqid(), 'test', 'tests', $who, 0); $made[] = $d;
    TeamRunner::run($pdo, GaugeTasks::task($pdo, $d), 'retention', $role);
    $r2 = TeamRunner::runs($pdo, $d, 1)[0] ?? [];
    TeamRunner::dismiss($pdo, (int) ($r2['id'] ?? 0), $who);
    check('dismiss: nothing changed and it stays quiet 3 days', !TeamRunner::applies($pdo, 'retention', GaugeTasks::task($pdo, $d)) && ($r2['state'] ?? '') === 'proposed');
}

foreach (array_reverse($made) as $id) { try { GaugeTasks::withdraw($pdo, $id, 'retention-tests cleanup', $who); } catch (Throwable $x) {} }
echo $fail === 0 ? "ALL PASS\n" : "$fail FAILED\n";
exit($fail === 0 ? 0 : 1);
