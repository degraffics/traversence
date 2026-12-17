<?php
// tools/team-tests/team-tier4-eng-db.php — the CTO's tier4-eng step (agent 31) against a database, ON STAGING ONLY.
// It makes its own tickets on gauge area:cto-test, reads what the step would propose, and withdraws them at the end. It never
// switches the runner, never touches the ceiling or the tree, and makes no outside call or payment.
// Run on staging: php tools/team-tests/team-tier4-eng-db.php [repo root]
declare(strict_types=1);

$root = $argv[1] ?? (getenv('TRAV_ROOT') ?: dirname(__DIR__, 2));
require_once rtrim($root, '/') . '/app/lib/TeamRunner.php';
require_once rtrim($root, '/') . '/app/lib/Staging.php';

$fail = 0;
function check(string $name, bool $ok): void { global $fail; echo ($ok ? 'PASS' : 'FAIL') . ': ' . $name . "\n"; if (!$ok) $fail++; }

// its rule, as team-agents-rules.md row 31 has it (no database)
$s = TeamRunner::STEPS['tier4-eng'] ?? [];
check('rule: role cto, action team.tier4-eng, Executive, no department', ($s[0] ?? '') === 'cto' && ($s[2] ?? '') === 'team.tier4-eng' && ($s[3] ?? []) === ['min' => 'executive', 'depts' => []]);
$at = TeamRunner::STEP_AT['tier4-eng'] ?? [];
check('rule: acts within its tier at every ceiling (decisions/0182 release 0)', count($at) === count(TeamRunner::CEILINGS) && array_values(array_unique($at)) === ['act']);
check('rule: costs $0', (TeamRunner::STEP_COST_MICROS['tier4-eng'] ?? -1) === 0);
check('rule: code only, no paid AI', !isset(TeamRunner::STEP_AI['tier4-eng']) && TeamRunner::route('tier4-eng', true) === 'code');
check('built, and BUILT is not a rule', TeamRunner::built('tier4-eng') && !array_key_exists('built', TeamRunner::ruleData()));
$f = TeamRunner::tier4EngFrom(['table:users', 'table:short_codes', 'path:/order.php', 'path:/faq.php']);
check('territories: address (what reaches customers) is its own; privacy and data are the CIO\'s (0180 CTO/CIO note)', isset($f['eng']['address']) && !isset($f['eng']['privacy'], $f['eng']['money']) && isset($f['others']['privacy']));
check('territories: data is the CIO\'s', TeamRunner::tier4EngFrom(['lib:DbUpdates'])['eng'] === [] && isset(TeamRunner::tier4EngFrom(['lib:DbUpdates'])['others']['data']));
check('territories: money is another review\'s', isset($f['others']['money']));
check('territories: the FAQ touches none', TeamRunner::tier4EngFrom(['path:/faq.php']) === ['eng' => [], 'others' => []]);

if (!Staging::here()) { echo "SKIP: database checks are staging only (this is not staging)\n"; echo $fail === 0 ? "ALL PASS\n" : "$fail FAILED\n"; exit($fail === 0 ? 0 : 1); }
$pdo = Database::connection();
TeamRunner::ensure($pdo); GaugeTasks::ensure($pdo);
$who = 'cto-tests'; $made = [];
$add = function (string $what) use ($pdo, $who, &$made): int { $id = GaugeTasks::add($pdo, 'area:cto-test', $what . ' ' . uniqid(), 'test', 'tests', $who, 0); $made[] = $id; return $id; };

// a data change in the IT Manager's lane
$d = $add('CTO test: change app/lib/StagingPublish.php');
$td = GaugeTasks::task($pdo, $d);
check('lane: the IT Manager\'s', TeamRoster::lane($pdo, $td) === 'it-manager');
$v = TeamRunner::tier4EngFor($pdo, $td);
check('review: data is the CIO\'s, so no CTO review', $v === null);
$v = TeamRunner::tier4EngFor($pdo, GaugeTasks::task($pdo, $add('CTO test: change /admin/router.php')));
check('review: one Prior Ruling Check line', count(array_filter($v['checks'] ?? [], fn ($c) => str_starts_with($c, 'Prior Ruling Check: '))) === 1);
check('review: prior rulings read as a list', is_array($v['prior'] ?? null) && count($v['prior']) <= 5);
check('applies: it has work here', TeamRunner::applies($pdo, 'tier4-eng', $td));

// a privacy change
$p = $add('CTO test: change app/lib/Auth.php');
check('review: privacy is the CIO\'s, so no CTO review', TeamRunner::tier4EngFor($pdo, GaugeTasks::task($pdo, $p)) === null);

// not its review: money only, or nothing high-risk
$m = $add('CTO test: change app/lib/Billing.php');
check('money only: no CTO review', TeamRunner::tier4EngFor($pdo, GaugeTasks::task($pdo, $m)) === null);
$w = $add('CTO test: wording on a dashboard label');
check('nothing high-risk: no review', TeamRunner::tier4EngFor($pdo, GaugeTasks::task($pdo, $w)) === null && !TeamRunner::applies($pdo, 'tier4-eng', GaugeTasks::task($pdo, $w)));

// a person's ticket is never worked
$pdo->prepare('UPDATE control_gauge_tasks SET owner = ? WHERE id = ?')->execute(['A Person', $p]);
check('mayWork refuses a person\'s ticket', !TeamRunner::mayWork(GaugeTasks::task($pdo, $p)));
$pdo->prepare("UPDATE control_gauge_tasks SET owner = '' WHERE id = ?")->execute([$p]);

// a run, when the CTO's level allows it here (the session sets it)
$cto = TeamRoster::bySlug($pdo, 'cto');
if (!$cto || !TeamRoster::can($cto, 'team.tier4-eng', TeamRunner::STEPS['tier4-eng'][3])[0]) {
    echo "SKIP: the CTO has no level allowing team.tier4-eng here: run, Undo and Accept not checked\n";
} else {
    $before = GaugeTasks::task($pdo, $d);
    TeamRunner::run($pdo, $before, 'tier4-eng', $cto);
    $r = TeamRunner::runs($pdo, $d, 1)[0] ?? [];
    check('run: a proposal, never done', ($r['step'] ?? '') === 'tier4-eng' && ($r['state'] ?? '') === 'proposed' && ($r['undo_data'] ?? null) === null && (int) ($r['cost_micros'] ?? -1) === 0);
    $after = GaugeTasks::task($pdo, $d);
    check('run: the ticket is unchanged (owner, priority, stage)', [$after['owner'], $after['priority'], $after['stage']] === [$before['owner'], $before['priority'], $before['stage']]);
    check('applies: no second proposal', !TeamRunner::applies($pdo, 'tier4-eng', $after));
    $refused = false; try { TeamRunner::undo($pdo, (int) $r['id'], $who); } catch (RuntimeException $x) { $refused = true; }
    check('undo: a proposal has nothing to undo', $refused);
    $msg = TeamRunner::accept($pdo, (int) $r['id'], $who);
    $done = GaugeTasks::task($pdo, $d);
    check('accept: settled, ticket still unchanged', str_starts_with($msg, 'Accepted') && (TeamRunner::get($pdo, (int) $r['id'])['settled_at'] ?? null) !== null && $done['owner'] === $before['owner'] && $done['stage'] === $before['stage']);
    $again = false; try { TeamRunner::accept($pdo, (int) $r['id'], $who); } catch (RuntimeException $x) { $again = true; }
    check('accept: a second Accept is refused', $again);
}

foreach (array_reverse($made) as $id) { try { GaugeTasks::withdraw($pdo, $id, 'cto-tests cleanup', $who); } catch (Throwable $x) {} }
echo $fail === 0 ? "ALL PASS\n" : "$fail FAILED\n";
exit($fail === 0 ? 0 : 1);
