<?php
// tools/team-tests/team-brand-db.php — the Brand & Campaign Strategists' brand step (agent 39) against a database, ON STAGING ONLY.
// It makes its own tickets on gauge area:brand-test, runs the step as the role would, accepts once, and withdraws its tickets at
// the end. It never switches the runner, never touches the ceiling or the tree, and makes no outside call or payment.
// Its team_runs rows stay, on withdrawn test tickets. Run on staging: php tools/team-tests/team-brand-db.php [repo root]
declare(strict_types=1);

$root = $argv[1] ?? (getenv('TRAV_ROOT') ?: dirname(__DIR__, 2));
require_once rtrim($root, '/') . '/app/lib/TeamRunner.php';
require_once rtrim($root, '/') . '/app/lib/Staging.php';

$fail = 0;
function check(string $name, bool $ok): void { global $fail; echo ($ok ? 'PASS' : 'FAIL') . ': ' . $name . "\n"; if (!$ok) $fail++; }

// the rule, unchanged (its row in team-agents-rules.md), and the code, without a database
$s = TeamRunner::STEPS['brand'];
check('rule: role, action and default as its row', $s[0] === 'brand-strategists' && $s[2] === 'team.brand' && $s[3] === ['min' => 'staff', 'depts' => []]);
check('rule: acts within its tier at every ceiling (decisions/0182 release 0)', array_values(array_unique(TeamRunner::STEP_AT['brand'])) === ['act'] && count(TeamRunner::STEP_AT['brand']) === count(TeamRunner::CEILINGS));
check('rule: costs $0', TeamRunner::STEP_COST_MICROS['brand'] === 0);
check('rule: code only (not in STEP_AI)', !isset(TeamRunner::STEP_AI['brand']) && TeamRunner::route('brand', true) === 'code');
check('built: brand is in BUILT', TeamRunner::built('brand'));
$c = TeamRunner::brandChecksFrom('Spring campaign for local makers');
check('a campaign gets 3 checks, zero commission first', count($c) === 3 && str_starts_with($c[0], 'Zero commission'));
check('not a brand ticket: no checks', TeamRunner::brandChecksFrom('Fix the crawler timeout') === []);
check('mission words add the word-for-word check', count(TeamRunner::brandChecksFrom('Brand page says zero-commission')) === 4);
$m = TeamRunner::brandChecksFrom('Campaign banner with prices');
check('money words: a person checks, it never moves money', count($m) === 4 && str_contains($m[3], 'never moves money'));

if (!Staging::here()) { echo "SKIP: database part, staging only (this is not staging)\n" . ($fail === 0 ? "ALL PASS\n" : "$fail FAILED\n"); exit($fail === 0 ? 0 : 1); }
$pdo = Database::connection();
TeamRunner::ensure($pdo); GaugeTasks::ensure($pdo);
$who = 'brand-tests'; $made = [];

$b = GaugeTasks::add($pdo, 'area:brand-test', 'Brand test: spring campaign ' . uniqid(), 'test', 'tests', $who, 0); $made[] = $b;
$plain = GaugeTasks::add($pdo, 'area:brand-test', 'Plain test: crawler timeout ' . uniqid(), 'test', 'tests', $who, 0); $made[] = $plain;
$row = GaugeTasks::task($pdo, $b);
check('a campaign ticket at Planning has brand work', TeamRunner::applies($pdo, 'brand', $row));
check('a plain ticket has none', !TeamRunner::applies($pdo, 'brand', GaugeTasks::task($pdo, $plain)));
check('a Resolution ticket has none', TeamRunner::brandFor($pdo, ['ticket' => 'resolution'] + $row) === null);
check('mayWork refuses a person\'s ticket', !TeamRunner::mayWork(['owner' => 'A Person'] + $row));

// run as the role would (its level as the session sets it: Staff, no department)
$role = ['slug' => 'brand-strategists', 'name' => 'Brand & Campaign Strategists', 'status' => 'active', 'kind' => 'operator', 'acts_level' => 'staff', 'acts_dept' => ''];
$line = TeamRunner::run($pdo, $row, 'brand', $role);
$r = TeamRunner::runs($pdo, $b, 1)[0] ?? [];
check('run: proposed, not done (' . mb_substr($line, 0, 80) . ')', ($r['step'] ?? '') === 'brand' && ($r['state'] ?? '') === 'proposed');
$p = json_decode((string) ($r['proposal'] ?? ''), true) ?: [];
check('run: its proposal holds the checks', count($p['checks'] ?? []) === 3);
$after = GaugeTasks::task($pdo, $b);
check('run: the ticket is unchanged (owner, words, stage)', (string) $after['owner'] === (string) $row['owner'] && $after['what'] === $row['what'] && $after['stage'] === $row['stage']);
check('run: no second proposal on the same ticket', !TeamRunner::applies($pdo, 'brand', $after));

$undoRefused = false; try { TeamRunner::undo($pdo, (int) ($r['id'] ?? 0), $who); } catch (RuntimeException $x) { $undoRefused = true; }
check('undo: a proposal has nothing to undo (Accept or Dismiss)', $undoRefused);

$msg = ''; try { $msg = TeamRunner::accept($pdo, (int) ($r['id'] ?? 0), $who); } catch (Throwable $x) { $msg = 'threw: ' . $x->getMessage(); }
check('accept: recorded, nothing on the ticket changed', str_starts_with($msg, 'Accepted: 3 checks'));
$acc = GaugeTasks::task($pdo, $b);
check('accept: the ticket\'s words and owner stay as they were', $acc['what'] === $row['what'] && (string) $acc['owner'] === (string) $row['owner']);
check('accept: settled', (TeamRunner::get($pdo, (int) $r['id'])['settled_at'] ?? null) !== null);
$again = false; try { TeamRunner::accept($pdo, (int) $r['id'], $who); } catch (RuntimeException $x) { $again = true; }
check('accept: a second Accept is refused', $again);
check('accept: still no new proposal after it was accepted', !TeamRunner::applies($pdo, 'brand', GaugeTasks::task($pdo, $b)));

foreach (array_reverse($made) as $id) { try { GaugeTasks::withdraw($pdo, $id, 'brand-tests cleanup', $who); } catch (Throwable $x) {} }
echo $fail === 0 ? "ALL PASS\n" : "$fail FAILED\n";
exit($fail === 0 ? 0 : 1);
