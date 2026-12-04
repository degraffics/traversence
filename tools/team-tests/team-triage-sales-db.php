<?php
// tools/team-tests/team-sales-db.php — the Sales Director's triage-sales step (agent 38): its rule unchanged, its code rule, and,
// ON STAGING ONLY, against a database: it makes its own tickets on gauge area:sales-test, proposes, accepts, and withdraws
// them at the end. It never switches the runner, never touches the ceiling or the tree, and makes no outside call or payment.
// Run on staging: php tools/team-tests/team-sales-db.php [repo root]
declare(strict_types=1);

$root = $argv[1] ?? (getenv('TRAV_ROOT') ?: dirname(__DIR__, 2));
require_once rtrim($root, '/') . '/app/lib/TeamRunner.php';
require_once rtrim($root, '/') . '/app/lib/Staging.php';

$fail = 0;
function check(string $name, bool $ok): void { global $fail; echo ($ok ? 'PASS' : 'FAIL') . ': ' . $name . "\n"; if (!$ok) $fail++; }

// its row, as approved (team-agents-rules.md row 38): nothing here may differ
$k = 'triage-sales';
check('rule: role sales-director, action team.triage-sales, Manager, no department', TeamRunner::STEPS[$k][0] === 'sales-director' && TeamRunner::STEPS[$k][2] === 'team.triage-sales' && TeamRunner::STEPS[$k][3] === ['min' => 'manager', 'depts' => []]);
check('rule: acts within its tier at every ceiling (decisions/0182 release 0)', array_unique(array_values(TeamRunner::STEP_AT[$k])) === ['act'] && count(TeamRunner::STEP_AT[$k]) === 4);
check('rule: costs $0', TeamRunner::STEP_COST_MICROS[$k] === 0);
check('rule: code only (not in STEP_AI)', !isset(TeamRunner::STEP_AI[$k]) && TeamRunner::route($k, false) === 'none');
check('built: named in BUILT', TeamRunner::built($k));

// the code rule, without a database
$a = TeamRunner::salesTriageFrom('A business wants help to claim its listing', []);
check('words: a claim is onboarding, to the Merchant Onboarding Specialists', ($a['area'] ?? '') === 'onboarding' && ($a['to'] ?? '') === 'growth');
$a = TeamRunner::salesTriageFrom('Win back businesses that churned last month', []);
check('words: churn is retention, to Partnerships & Retention', ($a['area'] ?? '') === 'retention' && ($a['to'] ?? '') === 'partnerships');
check('words: a lead is leads', (TeamRunner::salesTriageFrom('A new lead from the contact form', [])['area'] ?? '') === 'leads');
check('targets first: lib:Partners is partnerships', (TeamRunner::salesTriageFrom('Fix this', ['lib:Partners'])['area'] ?? '') === 'partnerships');
check('nothing settles it: no proposal', TeamRunner::salesTriageFrom('Tidy the spacing', []) === null);
$a = TeamRunner::salesTriageFrom('A lead asks about a refund', []);
check('money words: a flag and the CFO\'s review, never Tier 5 by words', ($a['flag'] ?? '') === 'money' && ($a['tier'] ?? 0) === 2 && str_contains(implode(' ', $a['checks'] ?? []), 'CFO'));
$a = TeamRunner::salesTriageFrom('Partner onboarding', ['lib:Orders', 'lib:Claims']);
check('touches money: Tier 5, a Founder ruling', ($a['tier'] ?? 0) === 5 && ($a['territory'] ?? '') === 'money');

if (!Staging::here()) { echo "SKIP: the database part is staging only (this is not staging)\n"; echo $fail === 0 ? "ALL PASS\n" : "$fail FAILED\n"; exit($fail === 0 ? 0 : 1); }
$pdo = Database::connection();
TeamRunner::ensure($pdo); GaugeTasks::ensure($pdo);
$who = 'sales-tests'; $made = [];

$s = GaugeTasks::add($pdo, 'area:sales-test', 'Sales test: help a business claim its listing on /claim ' . uniqid(), 'test', 'tests', $who, 0); $made[] = $s;
$t = GaugeTasks::task($pdo, $s);
check('lane: a /claim ticket is the Sales Director\'s', TeamRoster::lane($pdo, $t) === 'sales-director');
check('applies: admitted at Planning in the Sales lane', TeamRunner::applies($pdo, $k, $t));

$o = GaugeTasks::add($pdo, 'area:sales-test', 'Sales test: tidy the FAQ wording ' . uniqid(), 'test', 'tests', $who, 0); $made[] = $o;
check('applies: not a ticket outside the Sales lane', !TeamRunner::applies($pdo, $k, GaugeTasks::task($pdo, $o)));

$pdo->prepare('UPDATE control_gauge_tasks SET owner = ? WHERE id = ?')->execute(['A Person', $s]);
check('mayWork refuses a person\'s ticket', !TeamRunner::mayWork(GaugeTasks::task($pdo, $s)));
$pdo->prepare("UPDATE control_gauge_tasks SET owner = '' WHERE id = ?")->execute([$s]);

$d = TeamRoster::doer($pdo, 'sales-director', TeamRunner::STEPS[$k][2], TeamRunner::STEPS[$k][3]);
if (!$d || !TeamRoster::can($d[0], TeamRunner::STEPS[$k][2], TeamRunner::STEPS[$k][3])[0]) {
    echo "SKIP: the Sales Director (or a role above it) has no level for team.triage-sales here yet\n";
} else {
    $before = GaugeTasks::task($pdo, $s);
    TeamRunner::run($pdo, $before, $k, $d[0]);
    $q = $pdo->prepare('SELECT * FROM team_runs WHERE task_id = ? AND step = ? ORDER BY id DESC LIMIT 1'); $q->execute([$s, $k]); $r = $q->fetch(PDO::FETCH_ASSOC) ?: [];
    check('run: a proposal, never done', ($r['state'] ?? '') === 'proposed');
    check('run: it cost $0', (int) ($r['cost_micros'] ?? -1) === 0);
    check('run: proposes onboarding', (json_decode((string) ($r['proposal'] ?? ''), true)['area'] ?? '') === 'onboarding');
    check('applies: not twice while its proposal is open', !TeamRunner::applies($pdo, $k, GaugeTasks::task($pdo, $s)));
    $undone = false; try { TeamRunner::undo($pdo, (int) $r['id'], $who); } catch (RuntimeException $x) { $undone = true; }
    check('undo: a proposal has nothing to undo', $undone);
    TeamRunner::accept($pdo, (int) $r['id'], $who);
    $after = GaugeTasks::task($pdo, $s);
    check('accept: the ticket\'s words, owner, priority and stage unchanged', $after['what'] === $before['what'] && $after['why'] === $before['why'] && $after['owner'] === $before['owner'] && $after['priority'] === $before['priority'] && $after['stage'] === $before['stage']);
    check('accept: settled', TeamRunner::get($pdo, (int) $r['id'])['settled_at'] !== null);
    check('applies: never again once triaged', !TeamRunner::applies($pdo, $k, $after));
}

foreach (array_reverse($made) as $id) { try { GaugeTasks::withdraw($pdo, $id, 'sales-tests cleanup', $who); } catch (Throwable $x) {} }
echo $fail === 0 ? "ALL PASS\n" : "$fail FAILED\n";
exit($fail === 0 ? 0 : 1);
