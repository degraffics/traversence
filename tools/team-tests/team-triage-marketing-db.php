<?php
// tools/team-tests/team-marketing-db.php — the Marketing Director's triage-marketing step (agent 37) against a database, ON STAGING ONLY.
// It makes its own tickets on gauge area:mkt-test, runs the step with a role row held in memory (the roster isn't changed), accepts
// the proposal, and withdraws its tickets at the end. It never switches the runner, never touches the ceiling, the tree or a
// role's level, and makes no outside call or payment. Its team_runs rows stay, on withdrawn test tickets.
// Run on staging: php tools/team-tests/team-marketing-db.php [repo root]
declare(strict_types=1);

$root = $argv[1] ?? (getenv('TRAV_ROOT') ?: dirname(__DIR__, 2));
require_once rtrim($root, '/') . '/app/lib/TeamRunner.php';
require_once rtrim($root, '/') . '/app/lib/Staging.php';

$fail = 0;
function check(string $name, bool $ok): void { global $fail; echo ($ok ? 'PASS' : 'FAIL') . ': ' . $name . "\n"; if (!$ok) $fail++; }

// the rule, as approved (nothing in ruleData changes)
$S = TeamRunner::STEPS['triage-marketing'];
check('rule: role marketing-director, team.triage-marketing, Manager, no department', $S[0] === 'marketing-director' && $S[2] === 'team.triage-marketing' && $S[3] === ['min' => 'manager', 'depts' => []]);
check('rule: acts within its tier at every ceiling (decisions/0182 release 0)', array_unique(array_values(TeamRunner::STEP_AT['triage-marketing'])) === ['act']);
check('rule: costs $0', TeamRunner::STEP_COST_MICROS['triage-marketing'] === 0);
check('rule: code only (no STEP_AI entry)', !isset(TeamRunner::STEP_AI['triage-marketing']) && TeamRunner::route('triage-marketing', true) === 'code');
check('built: named in BUILT', TeamRunner::built('triage-marketing'));

// the rule without the database
$g = TeamRunner::marketingTriageFrom('Brand drift on the spring campaign', []);
check('brand: goes to the Brand & Campaign Strategists', $g['to'] === ['brand-strategists'] && $g['tier'] === 2);
check('brand: checks the zero-commission commitment', in_array('within the zero-commission commitment', $g['checks'], true));
$g = TeamRunner::marketingTriageFrom('SEO taxonomy for the signup funnel', []);
check('seo: goes to the SEO, Taxonomy & Funnel Analysts', $g['to'] === ['seo-analysts']);
check('seo: privacy-safe counts only', in_array('from privacy-safe counts only: no person named', $g['checks'], true));
$g = TeamRunner::marketingTriageFrom('A zero-commission campaign', []);
check('words about the mission: a flag for a person, not Tier 5', $g['flag'] === 'mission' && $g['tier'] === 2 && $g['territory'] === '');
$g = TeamRunner::marketingTriageFrom('Campaign price banner', ['table:orders']);
check('touching money: Tier 5, a Founder ruling', $g['tier'] === 5 && $g['territory'] === 'money');
check('the line reads plainly', str_starts_with(TeamRunner::marketingTriageLine($g), 'Tier 5; to Brand & Campaign Strategists'));

if (!Staging::here()) { echo "SKIP: the database checks are staging only (this is not staging)\n" . ($fail === 0 ? "ALL PASS\n" : "$fail FAILED\n"); exit($fail === 0 ? 0 : 1); }
$pdo = Database::connection();
TeamRunner::ensure($pdo); GaugeTasks::ensure($pdo);
$who = 'mkt-tests'; $made = [];

$m = GaugeTasks::add($pdo, 'area:mkt-test', 'Mkt test: SEO taxonomy for the campaign funnel ' . uniqid(), 'test', 'tests', $who, 0); $made[] = $m;
$o = GaugeTasks::add($pdo, 'area:mkt-test', 'Mkt test: FAQ wording ' . uniqid(), 'test', 'tests', $who, 0); $made[] = $o;
$t = GaugeTasks::task($pdo, $m);
check('lane: the ticket is in the Marketing lane', TeamRoster::lane($pdo, $t) === 'marketing-director');
check('applies: a Marketing Work ticket', TeamRunner::applies($pdo, 'triage-marketing', $t));
check('applies: not another lane\'s ticket', !TeamRunner::applies($pdo, 'triage-marketing', GaugeTasks::task($pdo, $o)));

// a person's ticket is never worked
$pdo->prepare('UPDATE control_gauge_tasks SET owner = ? WHERE id = ?')->execute(['A Person', $m]);
check('mayWork refuses a person\'s ticket', !TeamRunner::mayWork(GaugeTasks::task($pdo, $m)));
$pdo->prepare("UPDATE control_gauge_tasks SET owner = '' WHERE id = ?")->execute([$m]);

// a run proposes and writes nothing on the ticket
$role = ['id' => 0, 'slug' => 'marketing-director', 'name' => 'Marketing Director', 'status' => 'active', 'kind' => 'manager', 'acts_level' => 'manager', 'acts_dept' => '', 'reports_to' => ''];
$before = GaugeTasks::task($pdo, $m);
$line = TeamRunner::run($pdo, $before, 'triage-marketing', $role);
$r = TeamRunner::runs($pdo, $m, 1)[0] ?? [];
check('run: proposed, with its triage', ($r['state'] ?? '') === 'proposed' && str_contains((string) ($r['proposal'] ?? ''), '"seo-analysts"') && str_contains($line, 'Proposed triage'));
check('run: costs nothing', (int) ($r['cost_micros'] ?? 1) === 0);
$after = GaugeTasks::task($pdo, $m);
check('run: words, owner and priority unchanged', $after['what'] === $before['what'] && $after['why'] === $before['why'] && $after['owner'] === $before['owner'] && $after['priority'] === $before['priority']);
check('one triage per ticket: not proposed again', !TeamRunner::applies($pdo, 'triage-marketing', $after));
$u = ''; try { TeamRunner::undo($pdo, (int) $r['id'], $who); } catch (RuntimeException $x) { $u = $x->getMessage(); }
check('undo: a proposal has nothing to undo', str_contains($u, 'Accept or Dismiss'));

// accept records it and still writes nothing on the ticket
$msg = TeamRunner::accept($pdo, (int) $r['id'], $who);
$acc = TeamRunner::get($pdo, (int) $r['id']);
check('accept: settled and recorded', $acc['settled_at'] !== null && str_starts_with($msg, 'Accepted:'));
$fin = GaugeTasks::task($pdo, $m);
check('accept: words, owner and priority unchanged', $fin['what'] === $before['what'] && $fin['owner'] === $before['owner'] && $fin['priority'] === $before['priority']);
$e = ''; try { TeamRunner::accept($pdo, (int) $r['id'], $who); } catch (RuntimeException $x) { $e = $x->getMessage(); }
check('accept: a second Accept is refused', str_contains($e, 'already'));

foreach (array_reverse($made) as $id) { try { GaugeTasks::withdraw($pdo, $id, 'mkt-tests cleanup', $who); } catch (Throwable $x) {} }
echo $fail === 0 ? "ALL PASS\n" : "$fail FAILED\n";
exit($fail === 0 ? 0 : 1);
