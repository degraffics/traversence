<?php
// tools/team-tests/team-onboarding-db.php — agent 41's onboarding step (Merchant Onboarding Specialists, role 31) against a
// database, ON STAGING ONLY. It makes its own tickets on gauge area:onb-test, reads what the step would propose, and withdraws
// them at the end. It never switches the runner, never touches the ceiling or the tree, and makes no outside call or payment.
// Run on staging: php tools/team-tests/team-onboarding-db.php [repo root]
declare(strict_types=1);

$root = $argv[1] ?? (getenv('TRAV_ROOT') ?: dirname(__DIR__, 2));
require_once rtrim($root, '/') . '/app/lib/TeamRunner.php';
require_once rtrim($root, '/') . '/app/lib/Staging.php';

$fail = 0;
function check(string $name, bool $ok): void { global $fail; echo ($ok ? 'PASS' : 'FAIL') . ': ' . $name . "\n"; if (!$ok) $fail++; }

// the rule, as approved (team-agents-rules.md row 41): no difference allowed
check('rule: role growth, team.onboarding, Staff, no department', TeamRunner::STEPS['onboarding'][0] === 'growth' && TeamRunner::STEPS['onboarding'][2] === 'team.onboarding'
    && TeamRunner::STEPS['onboarding'][3] === ['min' => 'staff', 'depts' => []]);
check('rule: acts within its tier at every ceiling (decisions/0182 release 0)', array_unique(array_values(TeamRunner::STEP_AT['onboarding'])) === ['act']);
check('rule: costs $0', TeamRunner::STEP_COST_MICROS['onboarding'] === 0);
check('rule: code only (no STEP_AI entry), the paid API off', !isset(TeamRunner::STEP_AI['onboarding']) && TeamRunner::route('onboarding', true) === 'code' && TeamRunner::AGENTS_API_LIVE === false);
check('built: named in BUILT', TeamRunner::built('onboarding'));

// the rule without the database
$c = TeamRunner::onboardingFrom('A business claim for its listing', ['path:/claim'], 'sales-director', 7);
check('pure: a claim', ($c['kind'] ?? '') === 'claim' && str_contains($c['what'], 'task #7'));
check('pure: a partner', (TeamRunner::onboardingFrom('New partner wants to start', [], 'sales-director', 7)['kind'] ?? '') === 'partner');
check('pure: a lead', (TeamRunner::onboardingFrom('A lead from the market page', [], 'sales-director', 7)['kind'] ?? '') === 'lead');
check('pure: another lane gets nothing', TeamRunner::onboardingFrom('A business claim', [], 'project-manager', 7) === null);
check('pure: money words get nothing', TeamRunner::onboardingFrom('A partner asks for a refund', [], 'sales-director', 7) === null);
check('pure: private details get nothing', TeamRunner::onboardingFrom('A lead left a phone number', [], 'sales-director', 7) === null);
check('pure: a high-risk territory gets nothing', TeamRunner::onboardingFrom('A business claim', ['path:/order.php'], 'sales-director', 7) === null);
check('pure: no kind, nothing', TeamRunner::onboardingFrom('Tidy the sales page', [], 'sales-director', 7) === null);

if (!Staging::here()) { echo "SKIP: database checks are staging only (this is not staging)\n" . ($fail === 0 ? "ALL PASS\n" : "$fail FAILED\n"); exit($fail === 0 ? 0 : 1); }
$pdo = Database::connection();
TeamRunner::ensure($pdo); GaugeTasks::ensure($pdo);
$who = 'onb-tests'; $made = [];

// a claim ticket the Sales lane holds, at Planning, unowned
$cl = GaugeTasks::add($pdo, 'area:onb-test', 'Onboarding test: a business claim on /claim ' . uniqid(), 'test', 'tests', $who, 0); $made[] = $cl;
$t = GaugeTasks::task($pdo, $cl);
check('db: the claim ticket is in the Sales lane', TeamRoster::lane($pdo, $t) === 'sales-director');
$o = TeamRunner::onboardingFor($pdo, $t);
check('db: it proposes the claim\'s next step', ($o['kind'] ?? '') === 'claim');
check('db: applies() admits it', TeamRunner::applies($pdo, 'onboarding', $t));

// a person's ticket is never worked
$pdo->prepare('UPDATE control_gauge_tasks SET owner = ? WHERE id = ?')->execute(['A Person', $cl]);
check('mayWork refuses a person\'s ticket', !TeamRunner::mayWork(GaugeTasks::task($pdo, $cl)));
$pdo->prepare("UPDATE control_gauge_tasks SET owner = '' WHERE id = ?")->execute([$cl]);

// a ticket in another lane: nothing
$pm = GaugeTasks::add($pdo, 'area:onb-test', 'Onboarding test: reorder the stand-up notes ' . uniqid(), 'test', 'tests', $who, 0); $made[] = $pm;
check('db: a ticket outside the Sales lane gets nothing', !TeamRunner::applies($pdo, 'onboarding', GaugeTasks::task($pdo, $pm)));

// the run and Accept, only when the session has given growth its level (Staff)
$r = TeamRoster::bySlug($pdo, 'growth');
if ($r && TeamRoster::can($r, 'team.onboarding', TeamRunner::STEPS['onboarding'][3])[0]) {
    $line = TeamRunner::run($pdo, $t, 'onboarding', $r);
    check('run: proposes, never acts', str_contains($line, 'Proposed:'));
    $run = TeamRunner::runs($pdo, $cl, 1)[0] ?? [];
    check('run: logged as a proposal with no Undo data', ($run['state'] ?? '') === 'proposed' && $run['undo_data'] === null && (int) $run['cost_micros'] === 0);
    check('run: no second proposal while one is open', !TeamRunner::applies($pdo, 'onboarding', GaugeTasks::task($pdo, $cl)));
    $msg = TeamRunner::accept($pdo, (int) $run['id'], $who);
    preg_match('/task #(\d+)/', $msg, $m); $kid = (int) ($m[1] ?? 0); if ($kid) $made[] = $kid;
    $k = $kid ? GaugeTasks::task($pdo, $kid) : null;
    check('accept: opens a child ticket with the next step', $k && (int) $k['parent_id'] === $cl && str_starts_with((string) $k['source'], TeamRunner::ONB_SOURCE));
    check('accept: the ticket\'s own words are untouched', (string) GaugeTasks::task($pdo, $cl)['what'] === (string) $t['what']);
    check('accept: never proposes on its own child', $k && TeamRunner::onboardingFor($pdo, $k) === null);
    check('accept: an open child holds a new proposal', TeamRunner::onboardingFor($pdo, GaugeTasks::task($pdo, $cl)) === null);
    $err = ''; try { TeamRunner::undo($pdo, (int) $run['id'], $who); } catch (RuntimeException $x) { $err = $x->getMessage(); }
    check('undo: a proposal has nothing to undo (Withdraw the child instead)', $err !== '');
} else echo "SKIP: run and Accept (growth has no Staff level yet: the session gives it)\n";

foreach (array_reverse($made) as $id) { try { GaugeTasks::withdraw($pdo, $id, 'onb-tests cleanup', $who); } catch (Throwable $x) {} }
echo $fail === 0 ? "ALL PASS\n" : "$fail FAILED\n";
exit($fail === 0 ? 0 : 1);
