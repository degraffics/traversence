<?php
// tools/team-tests/team-accounting-db.php — the Accounting Manager's triage-accounting step against a database, ON STAGING ONLY.
// It makes its own tickets on gauge area:acct-test, runs the step as a fixture role, accepts its proposal, and withdraws the
// tickets at the end. It never switches the runner, never touches the ceiling or the tree, and makes no outside call or payment.
// Run on staging: php tools/team-tests/team-accounting-db.php [repo root]
declare(strict_types=1);

$root = $argv[1] ?? (getenv('TRAV_ROOT') ?: dirname(__DIR__, 2));
require_once rtrim($root, '/') . '/app/lib/TeamRunner.php';
require_once rtrim($root, '/') . '/app/lib/Staging.php';

$fail = 0;
function check(string $name, bool $ok): void { global $fail; echo ($ok ? 'PASS' : 'FAIL') . ': ' . $name . "\n"; if (!$ok) $fail++; }

// the rule, byte for byte as row 35 (no database needed)
check('rule: role, action and default as row 35', TeamRunner::STEPS['triage-accounting'][0] === 'accounting-manager'
    && TeamRunner::STEPS['triage-accounting'][2] === 'team.triage-accounting' && TeamRunner::STEPS['triage-accounting'][3] === ['min' => 'manager', 'depts' => []]);
check('rule: acts within its tier at every ceiling (decisions/0182 release 0)', array_unique(array_values(TeamRunner::STEP_AT['triage-accounting'])) === ['act']);
check('rule: costs $0', TeamRunner::STEP_COST_MICROS['triage-accounting'] === 0);
check('built: named in BUILT', TeamRunner::built('triage-accounting'));
$pure = TeamRunner::triageAccountingFrom('Refund for order #123: charged twice', [], 9);
check('pure: a refund record, prepared, names order 123', ($pure['refund']['state'] ?? '') === 'prepared' && ($pure['refund']['orders'] ?? []) === [123]);
check('pure: the record names no amount', !array_key_exists('amount', (array) $pure['refund']));
check('pure: no refund words, no refund record', TeamRunner::triageAccountingFrom('The plans page label is wrong', [], 9)['refund'] === null);

if (!Staging::here()) { echo "SKIP: database checks are staging only (this is not staging)\n" . ($fail === 0 ? "ALL PASS\n" : "$fail FAILED\n"); exit($fail === 0 ? 0 : 1); }
$pdo = Database::connection();
TeamRunner::ensure($pdo); GaugeTasks::ensure($pdo);
$who = 'acct-tests'; $made = [];

// a ticket in the Accounting lane (its path /user/billing routes there, TeamRoster::LANE_ROUTES)
$a = GaugeTasks::add($pdo, 'area:acct-test', 'Acct test ' . uniqid() . ': refund for order #123, charged twice on /user/billing', 'test', 'tests', $who, 0); $made[] = $a;
$ta = GaugeTasks::task($pdo, $a);
check('lane: the fixture is in the Accounting lane', TeamRoster::lane($pdo, $ta) === 'accounting-manager');
check('applies: an Accounting lane Work ticket', TeamRunner::applies($pdo, 'triage-accounting', $ta));

// a ticket in another lane: nothing
$o = GaugeTasks::add($pdo, 'area:acct-test', 'Acct test other ' . uniqid() . ' on /admin/config', 'test', 'tests', $who, 0); $made[] = $o;
check('applies: not on another lane\'s ticket', !TeamRunner::applies($pdo, 'triage-accounting', GaugeTasks::task($pdo, $o)));
check('triage: null outside the lane', TeamRunner::triageAccountingFor($pdo, GaugeTasks::task($pdo, $o)) === null);

// a person's ticket is never worked
$pdo->prepare('UPDATE control_gauge_tasks SET owner = ? WHERE id = ?')->execute(['A Person', $a]);
check('mayWork refuses a person\'s ticket', !TeamRunner::mayWork(GaugeTasks::task($pdo, $a)));
$pdo->prepare("UPDATE control_gauge_tasks SET owner = '' WHERE id = ?")->execute([$a]);

// a run as a fixture role (the real role's level is set by the session; Access::canAs decides)
$role = ['id' => 0, 'slug' => 'accounting-manager', 'name' => 'Accounting Manager', 'status' => 'active', 'kind' => 'manager', 'acts_level' => 'manager', 'acts_dept' => '', 'reports_to' => ''];
$before = GaugeTasks::task($pdo, $a);
$line = TeamRunner::run($pdo, $before, 'triage-accounting', $role);
$r = TeamRunner::runs($pdo, $a, 1)[0] ?? [];
if (($r['state'] ?? '') === 'refused') {
    echo 'SKIP: the run was refused by Permissions (' . ($r['why'] ?? '') . "): the rest needs team.triage-accounting for Manager\n";
} else {
    check('run: a proposal, never done', ($r['state'] ?? '') === 'proposed' && ($r['step'] ?? '') === 'triage-accounting');
    $p = json_decode((string) ($r['proposal'] ?? ''), true) ?: [];
    check('run: proposal carries a prepared refund record for order 123', ($p['refund']['orders'] ?? []) === [123] && str_contains((string) ($p['refund']['needs'] ?? ''), 'Jason'));
    check('run: words suggest money, a person checks', ($p['flag'] ?? '') !== '' || ($p['territory'] ?? '') !== '');
    check('run: costs nothing', (int) ($r['cost_micros'] ?? -1) === 0);
    $after = GaugeTasks::task($pdo, $a);
    check('run: the ticket\'s words and owner untouched', $after['what'] === $before['what'] && (string) $after['owner'] === '' && $after['stage'] === $before['stage']);
    check('applies: not again while proposed', !TeamRunner::applies($pdo, 'triage-accounting', $after));
    $threw = false; try { TeamRunner::undo($pdo, (int) $r['id'], $who); } catch (RuntimeException $x) { $threw = true; }
    check('undo: a proposal has nothing to undo', $threw);
    $msg = TeamRunner::accept($pdo, (int) $r['id'], $who);
    check('accept: says the refund waits for Jason and nothing was paid back', str_contains($msg, 'Jason') && str_contains($msg, 'Nothing was paid back'));
    $acc = GaugeTasks::task($pdo, $a);
    check('accept: the ticket\'s words untouched', $acc['what'] === $before['what'] && (string) $acc['owner'] === '');
    check('accept: settled', (TeamRunner::get($pdo, (int) $r['id'])['settled_at'] ?? null) !== null);
    $threw = false; try { TeamRunner::accept($pdo, (int) $r['id'], $who); } catch (RuntimeException $x) { $threw = true; }
    check('accept: a second Accept is refused', $threw);
    check('applies: never proposes twice on one ticket', !TeamRunner::applies($pdo, 'triage-accounting', $acc));
}

foreach (array_reverse($made) as $id) { try { GaugeTasks::withdraw($pdo, $id, 'acct-tests cleanup', $who); } catch (Throwable $x) {} }
echo $fail === 0 ? "ALL PASS\n" : "$fail FAILED\n";
exit($fail === 0 ? 0 : 1);
