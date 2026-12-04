<?php
// tools/team-tests/team-support-db.php — the Customer Support Specialists' support step against a database, ON STAGING ONLY.
// It makes its own tickets on gauge area:support-test, reads what the step would propose, and withdraws them at the end. It
// never switches the runner, never touches the ceiling or the tree, and makes no outside call, email or payment.
// Run on staging: php tools/team-tests/team-support-db.php [repo root]
declare(strict_types=1);

$root = $argv[1] ?? (getenv('TRAV_ROOT') ?: dirname(__DIR__, 2));
require_once rtrim($root, '/') . '/app/lib/TeamRunner.php';
require_once rtrim($root, '/') . '/app/lib/Staging.php';

$fail = 0;
function check(string $name, bool $ok): void { global $fail; echo ($ok ? 'PASS' : 'FAIL') . ': ' . $name . "\n"; if (!$ok) $fail++; }

// the rule as its row says it (no database needed)
$s = TeamRunner::STEPS['support'];
check('rule: member-support, team.support, Staff, no department', $s[0] === 'member-support' && $s[2] === 'team.support' && $s[3] === ['min' => 'staff', 'depts' => []]);
check('rule: acts within its tier at every ceiling (decisions/0182 release 0)', array_unique(array_values(TeamRunner::STEP_AT['support'])) === ['act'] && count(TeamRunner::STEP_AT['support']) === count(TeamRunner::CEILINGS));
check('rule: costs $0, code only', TeamRunner::STEP_COST_MICROS['support'] === 0 && !isset(TeamRunner::STEP_AI['support']) && TeamRunner::route('support', false) === 'none');
check('built: support is named in BUILT', TeamRunner::built('support'));

// the rule without the database
$a = TeamRunner::supportFrom('I can\'t sign in, the verification code never came', 0);
check('answer: sign-in friction to a member', ($a['kind'] ?? '') === 'answer' && $a['friction'] === 'sign-in' && $a['who'] === 'member');
$b = TeamRunner::supportFrom('My business listing shows the wrong opening hours', 0);
check('answer: a business report reads as a business', ($b['who'] ?? '') === 'business' && $b['friction'] === 'listing');
$c = TeamRunner::supportFrom('I was charged twice for my order', 0);
check('payment comes first, and promises no money', ($c['friction'] ?? '') === 'payment' && str_contains($c['words'], 'charges, refunds or changes nothing'));
$n = TeamRunner::supportFrom('The page won\'t load', TeamRunner::SUPPORT_NOTICE_AT - 1);
check('notice: enough reports with one friction make a standing notice', ($n['kind'] ?? '') === 'notice' && $n['reports'] === TeamRunner::SUPPORT_NOTICE_AT);
check('no friction: code settles nothing, nothing proposed', TeamRunner::supportFrom('Lovely site, thanks', 5) === null);

if (!Staging::here()) { echo "SKIP: the database checks are staging only (this is not staging)\n"; echo $fail === 0 ? "ALL PASS\n" : "$fail FAILED\n"; exit($fail === 0 ? 0 : 1); }
$pdo = Database::connection();
TeamRunner::ensure($pdo); GaugeTasks::ensure($pdo);
$who = 'support-tests'; $made = [];

// a member's report from the contact page (the Customer Service lane, by its path)
$r1 = GaugeTasks::add($pdo, 'area:support-test', 'Report from /contact.php ' . uniqid() . ': I can\'t sign in', 'The verification code never came', 'tests', $who, 0); $made[] = $r1;
$t1 = GaugeTasks::task($pdo, $r1);
check('lane: a /contact.php report is Customer Service\'s', TeamRoster::lane($pdo, $t1) === 'customer-service-manager');
$f = TeamRunner::supportFor($pdo, $t1);
check('supportFor: sign-in friction, an answer or a notice', ($f['friction'] ?? '') === 'sign-in' && in_array($f['kind'] ?? '', ['answer', 'notice'], true));
check('applies: the step has work on it', TeamRunner::applies($pdo, 'support', $t1));

// another lane's ticket: no work
$o = GaugeTasks::add($pdo, 'area:support-test', 'Tidy app/admin/Releases.php ' . uniqid(), 'test', 'tests', $who, 0); $made[] = $o;
check('another lane: nothing proposed', TeamRunner::supportFor($pdo, GaugeTasks::task($pdo, $o)) === null);

// a Project Manager's Unstick ticket is never answered
$u = GaugeTasks::add($pdo, 'area:support-test', 'Unstick /contact.php sign in ' . uniqid(), 'test', TeamRunner::PM_SOURCE . $r1 . ')', $who, 0); $made[] = $u;
check('never an Unstick ticket', TeamRunner::supportFor($pdo, GaugeTasks::task($pdo, $u)) === null);

// three reports with one friction: a standing notice
$r2 = GaugeTasks::add($pdo, 'area:support-test', 'Report from /contact.php ' . uniqid() . ': password', 'Locked out', 'tests', $who, 0); $made[] = $r2;
$r3 = GaugeTasks::add($pdo, 'area:support-test', 'Report from /contact.php ' . uniqid() . ': login', 'Can\'t log in', 'tests', $who, 0); $made[] = $r3;
$f = TeamRunner::supportFor($pdo, GaugeTasks::task($pdo, $r1));
check('notice: three open sign-in reports make a standing notice', ($f['kind'] ?? '') === 'notice' && ($f['reports'] ?? 0) >= 3);

// a person's ticket is never worked (pick goes through mayWork)
$pdo->prepare('UPDATE control_gauge_tasks SET owner = ? WHERE id = ?')->execute(['A Person', $r3]);
check('mayWork refuses a person\'s ticket', !TeamRunner::mayWork(GaugeTasks::task($pdo, $r3)));
$pdo->prepare("UPDATE control_gauge_tasks SET owner = '' WHERE id = ?")->execute([$r3]);

// a run, when the role is on the Team with its level: a proposal; Accept changes no words; Undo is refused
$role = TeamRoster::bySlug($pdo, 'member-support');
if ($role && TeamRoster::can($role, 'team.support', TeamRunner::STEPS['support'][3])[0]) {
    $before = GaugeTasks::task($pdo, $r1);
    TeamRunner::run($pdo, $before, 'support', $role);
    $run = TeamRunner::runs($pdo, $r1, 1)[0] ?? null;
    check('run: logged as a proposal with no Undo data', $run && $run['step'] === 'support' && $run['state'] === 'proposed' && $run['undo_data'] === null);
    check('run: an open proposal holds the next one', !TeamRunner::applies($pdo, 'support', GaugeTasks::task($pdo, $r1)));
    $undoRefused = false; try { TeamRunner::undo($pdo, (int) $run['id'], $who); } catch (RuntimeException $x) { $undoRefused = true; }
    check('undo: a proposal changes nothing, so Undo is refused', $undoRefused);
    TeamRunner::accept($pdo, (int) $run['id'], $who);
    $after = GaugeTasks::task($pdo, $r1);
    check('accept: settled, the report\'s words and owner untouched', TeamRunner::get($pdo, (int) $run['id'])['settled_at'] !== null && $after['what'] === $before['what'] && $after['why'] === $before['why'] && $after['owner'] === $before['owner']);
} else echo "SKIP: member-support has no level here yet (the session sets it)\n";

foreach (array_reverse($made) as $id) { try { GaugeTasks::withdraw($pdo, $id, 'support-tests cleanup', $who); } catch (Throwable $x) {} }
echo $fail === 0 ? "ALL PASS\n" : "$fail FAILED\n";
exit($fail === 0 ? 0 : 1);
