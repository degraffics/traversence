<?php
// tools/team-tests/team-cs-db.php — the Customer Service Manager's triage-service step against a database, ON STAGING ONLY.
// It makes its own tickets on gauge area:cs-test, reads what the step would propose, and withdraws them at the end. It never
// switches the runner, never touches the ceiling or the tree, and makes no outside call or payment.
// Run on staging: php tools/team-tests/team-cs-db.php [repo root]
declare(strict_types=1);

$root = $argv[1] ?? (getenv('TRAV_ROOT') ?: dirname(__DIR__, 2));
require_once rtrim($root, '/') . '/app/lib/TeamRunner.php';
require_once rtrim($root, '/') . '/app/lib/Staging.php';

$fail = 0;
function check(string $name, bool $ok): void { global $fail; echo ($ok ? 'PASS' : 'FAIL') . ': ' . $name . "\n"; if (!$ok) $fail++; }

if (!Staging::here()) { echo "SKIP: staging only (this is not staging)\nALL PASS\n"; exit(0); }
$pdo = Database::connection();
TeamRunner::ensure($pdo); GaugeTasks::ensure($pdo);
$who = 'cs-tests'; $made = [];
$same = fn (array $a, array $b) => array_intersect_key($a, array_flip(['what', 'why', 'goal', 'owner', 'priority', 'stage', 'lane']))
    == array_intersect_key($b, array_flip(['what', 'why', 'goal', 'owner', 'priority', 'stage', 'lane']));

// its rule, as team-agents-rules.md row 28 has it (nothing in ruleData changes)
$r = TeamRunner::STEPS['triage-service'];
check('rule: the Customer Service Manager, team.triage-service, Manager with no department', $r[0] === 'customer-service-manager' && $r[2] === 'team.triage-service' && $r[3] === ['min' => 'manager', 'depts' => []]);
check('rule: acts within its tier at every ceiling (decisions/0182 release 0)', count(TeamRunner::STEP_AT['triage-service']) === 4 && array_values(array_unique(TeamRunner::STEP_AT['triage-service'])) === ['act']);
check('rule: $0, code only, the agents\' API off', TeamRunner::STEP_COST_MICROS['triage-service'] === 0 && !isset(TeamRunner::STEP_AI['triage-service']) && TeamRunner::AGENTS_API_LIVE === false);
check('built: named in BUILT', TeamRunner::built('triage-service'));
check('the role lists it as built, not planned', in_array('triage-service', TeamRoster::steps('customer-service-manager'), true) && !in_array('triage-service', TeamRoster::planned('customer-service-manager'), true));

// a member's order ticket: the Customer Service lane, Tier 5 by what it touches (money), read only
$a = GaugeTasks::add($pdo, 'area:cs-test', 'CS test: a member can\'t see an order on /user/orders.php ' . uniqid(), 'test', 'tests', $who, 0); $made[] = $a;
$ta = GaugeTasks::task($pdo, $a);
check('lane: Customer Service', TeamRoster::lane($pdo, $ta) === 'customer-service-manager');
$s = TeamRunner::triageServiceFor($pdo, $ta);
check('triage: Tier 5, money, by what it touches', ($s['tier'] ?? 0) === 5 && ($s['territory'] ?? '') === 'money');
check('triage: for members', ($s['for'] ?? '') === 'members');
check('triage: says nothing moves money', str_contains(implode(' ', $s['checks'] ?? []), 'nothing here moves money'));
check('applies: at Planning, unowned', TeamRunner::applies($pdo, 'triage-service', $ta));

// a person's ticket is never worked
$pdo->prepare('UPDATE control_gauge_tasks SET owner = ? WHERE id = ?')->execute(['A Person', $a]);
check('mayWork refuses a person\'s ticket', !TeamRunner::mayWork(GaugeTasks::task($pdo, $a)));
$pdo->prepare("UPDATE control_gauge_tasks SET owner = '' WHERE id = ?")->execute([$a]);

// another lane's ticket, not an advocate's: no work
$b = GaugeTasks::add($pdo, 'area:cs-test', 'CS test: the switches page /admin/config/switches ' . uniqid(), 'test', 'tests', $who, 0); $made[] = $b;
check('another lane: no triage', TeamRunner::triageServiceFor($pdo, GaugeTasks::task($pdo, $b)) === null && !TeamRunner::applies($pdo, 'triage-service', GaugeTasks::task($pdo, $b)));

// an advocate's experience ticket: routed by its screens (source naming the advocate: the assumption in advocateOf)
$adv = null; foreach (TeamRoster::all($pdo) as $x) if ($x['kind'] === 'advocate') { $adv = $x; break; }
if (!$adv) echo "SKIP: no advocate on the Team here\n";
else {
    $c = GaugeTasks::add($pdo, 'area:cs-test', 'CS test: the claim screen /claim/start.php lost my place ' . uniqid(), 'test', $adv['name'] . ' (experience audit)', $who, 0); $made[] = $c;
    $sc = TeamRunner::triageServiceFor($pdo, GaugeTasks::task($pdo, $c));
    check('advocate: named', ($sc['advocate'] ?? '') === (string) $adv['name']);
    check('advocate: its screen routes to the Sales lane', ($sc['to_lane'] ?? '') === 'sales-director' && in_array('/claim/start.php', $sc['screens'] ?? [], true));
    check('advocate: applies outside the Customer Service lane', TeamRunner::applies($pdo, 'triage-service', GaugeTasks::task($pdo, $c)));
    $d = GaugeTasks::add($pdo, 'area:cs-test', 'CS test: it felt slow ' . uniqid(), 'test', $adv['name'] . ' (experience audit)', $who, 0); $made[] = $d;
    check('advocate: no screen named, nothing guessed', TeamRunner::triageServiceFor($pdo, GaugeTasks::task($pdo, $d)) === null);
}

// a run proposes (or is refused for its permissions) and never writes on the ticket; Accept records only
$role = TeamRoster::bySlug($pdo, 'customer-service-manager');
if (!$role) echo "SKIP: no customer-service-manager role here\n";
else {
    $before = GaugeTasks::task($pdo, $a);
    TeamRunner::run($pdo, $before, 'triage-service', $role);
    check('run: the ticket is unchanged', $same($before, GaugeTasks::task($pdo, $a)));
    $last = TeamRunner::runs($pdo, $a, 1)[0] ?? [];
    check('run: proposed, or refused for its permissions', in_array($last['state'] ?? '', ['proposed', 'refused'], true));
    if (($last['state'] ?? '') === 'proposed') {
        $p = json_decode((string) $last['proposal'], true) ?: [];
        check('run: no "route" key (never a session question)', !isset($p['route']) && (int) $last['cost_micros'] === 0);
        check('asked once: no second triage', !TeamRunner::applies($pdo, 'triage-service', GaugeTasks::task($pdo, $a)));
        $undo = false; try { TeamRunner::undo($pdo, (int) $last['id'], $who); } catch (RuntimeException $x) { $undo = true; }
        check('undo: a proposal is accepted or dismissed, not undone', $undo);
        TeamRunner::accept($pdo, (int) $last['id'], $who);
        check('accept: the ticket is unchanged', $same($before, GaugeTasks::task($pdo, $a)));
        check('accept: settled', TeamRunner::get($pdo, (int) $last['id'])['settled_at'] !== null);
    } else echo "SKIP: the role has no level here, so the run was refused\n";
}

foreach (array_reverse($made) as $id) { try { GaugeTasks::withdraw($pdo, $id, 'cs-tests cleanup', $who); } catch (Throwable $x) {} }
echo $fail === 0 ? "ALL PASS\n" : "$fail FAILED\n";
exit($fail === 0 ? 0 : 1);
