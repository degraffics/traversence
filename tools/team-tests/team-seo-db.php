<?php
// tools/team-tests/team-seo-db.php — the SEO, Taxonomy & Funnel Analysts' seo step (agent 40) against a database, ON STAGING ONLY.
// It makes its own tickets on gauge area:seo-test, reads what the step would propose, and withdraws them at the end. It never
// switches the runner, never touches the ceiling or the tree, and makes no outside call or payment.
// Run on staging: php tools/team-tests/team-seo-db.php [repo root]
declare(strict_types=1);

$root = $argv[1] ?? (getenv('TRAV_ROOT') ?: dirname(__DIR__, 2));
require_once rtrim($root, '/') . '/app/lib/TeamRunner.php';
require_once rtrim($root, '/') . '/app/lib/Staging.php';

$fail = 0;
function check(string $name, bool $ok): void { global $fail; echo ($ok ? 'PASS' : 'FAIL') . ': ' . $name . "\n"; if (!$ok) $fail++; }

// the rule, unchanged: its row in team-agents-rules.md
$rd = TeamRunner::ruleData();
check('rule: seo is seo-analysts, team.seo, Staff, no department', $rd['steps']['seo'] === ['seo-analysts', 'team.seo', ['min' => 'staff', 'depts' => []]]);
check('rule: acts within its tier at every ceiling (decisions/0182 release 0)', array_unique(array_values(TeamRunner::STEP_AT['seo'])) === ['act']);
check('rule: costs $0', TeamRunner::STEP_COST_MICROS['seo'] === 0);
check('rule: code only (not in STEP_AI)', !isset(TeamRunner::STEP_AI['seo']) && TeamRunner::route('seo', false) === 'none');
check('built: seo is named in BUILT', TeamRunner::built('seo'));

// the rule without the database
check('kinds: SEO words', TeamRunner::seoKinds('Fix the sitemap and canonical tags') === ['seo']);
check('kinds: taxonomy and funnel', TeamRunner::seoKinds('Category taxonomy for the sign-up funnel') === ['taxonomy', 'funnel']);
check('kinds: none for a plain ticket', TeamRunner::seoKinds('Fix the footer colour') === []);
$c = TeamRunner::seoChecks(['funnel'], 'checkout funnel drop-off', [], 0);
check('funnel: counts only, never who', (bool) array_filter($c, fn ($x) => str_contains($x, 'counts only')));
$c = TeamRunner::seoChecks(['seo'], 'sitemap redirects', ['path:/place/x'], 2);
check('seo: held names check', (bool) array_filter($c, fn ($x) => str_contains($x, '0066')));
check('seo: address words add the territory review', (bool) array_filter($c, fn ($x) => str_contains($x, 'address territory')));
check('seo: the findings count becomes a check', (bool) array_filter($c, fn ($x) => str_contains($x, '2 open Site health findings')));
$c = TeamRunner::seoChecks(['seo'], 'meta titles with email addresses', [], 0);
check('seo: privacy words add counts-only privacy check', (bool) array_filter($c, fn ($x) => str_starts_with($x, 'Privacy:')));

if (!Staging::here()) { echo "SKIP: database checks are staging only (this is not staging)\n"; echo $fail === 0 ? "ALL PASS\n" : "$fail FAILED\n"; exit($fail === 0 ? 0 : 1); }
$pdo = Database::connection();
TeamRunner::ensure($pdo); GaugeTasks::ensure($pdo);
$who = 'seo-tests'; $made = [];

$a = GaugeTasks::add($pdo, 'area:seo-test', 'SEO test: sitemap and canonical for /place pages ' . uniqid(), 'test', 'tests', $who, 0); $made[] = $a;
$b = GaugeTasks::add($pdo, 'area:seo-test', 'Plain test: footer colour ' . uniqid(), 'test', 'tests', $who, 0); $made[] = $b;
$ta = GaugeTasks::task($pdo, $a);
$s = TeamRunner::seoFor($pdo, $ta);
check('seoFor: an SEO ticket gets checks', ($s['kinds'] ?? []) === ['seo'] && count($s['checks'] ?? []) >= 2);
check('seoFor: counts are numbers only', isset($s['counts']['findings'], $s['counts']['steps']) && is_int($s['counts']['findings']));
check('seoFor: a plain ticket gets none', TeamRunner::seoFor($pdo, GaugeTasks::task($pdo, $b)) === null);
check('applies: the SEO ticket at Planning', ($ta['stage'] ?? '') !== 'planning' || TeamRunner::applies($pdo, 'seo', $ta));
check('applies: never the plain ticket', !TeamRunner::applies($pdo, 'seo', GaugeTasks::task($pdo, $b)));

// a person's ticket is never worked
$pdo->prepare('UPDATE control_gauge_tasks SET owner = ? WHERE id = ?')->execute(['A Person', $a]);
check('mayWork refuses a person\'s ticket', !TeamRunner::mayWork(GaugeTasks::task($pdo, $a)));
$pdo->prepare("UPDATE control_gauge_tasks SET owner = '' WHERE id = ?")->execute([$a]);

// a Done when a person wrote: no proposal over it
$c2 = GaugeTasks::add($pdo, 'area:seo-test', 'SEO test with words: sitemap ' . uniqid(), 'test', 'tests', $who, 0); $made[] = $c2;
try { GaugeTasks::edit($pdo, $c2, ['done_when' => 'A person wrote this'], $who); } catch (Throwable $x) { echo 'NOTE: edit(done_when): ' . $x->getMessage() . "\n"; }
$tc = GaugeTasks::task($pdo, $c2);
check('applies: never over a Done when a person wrote', trim((string) ($tc['done_when'] ?? '')) === '' || !TeamRunner::applies($pdo, 'seo', $tc));

// run, accept, dismiss: only when the role is on the Team and Permissions lets it
$role = TeamRoster::bySlug($pdo, 'seo-analysts');
if (!$role || !TeamRoster::can($role, 'team.seo', ['min' => 'staff', 'depts' => []])[0]) {
    echo "SKIP: seo-analysts has no level yet: run and accept not checked\n";
} else {
    $line = TeamRunner::run($pdo, $ta, 'seo', $role);
    $r = TeamRunner::runs($pdo, $a, 1)[0] ?? [];
    check('run: proposed, not done', ($r['state'] ?? '') === 'proposed' && str_contains($line, 'Proposed'));
    check('run: nothing changed before Accept', trim((string) (GaugeTasks::task($pdo, $a)['done_when'] ?? '')) === '');
    check('run: an open proposal blocks a second', !TeamRunner::applies($pdo, 'seo', GaugeTasks::task($pdo, $a)));
    $undoRefused = false; try { TeamRunner::undo($pdo, (int) $r['id'], $who); } catch (RuntimeException $x) { $undoRefused = true; }
    check('undo: a proposal is refused (Accept or Dismiss)', $undoRefused);
    $msg = ''; try { $msg = TeamRunner::accept($pdo, (int) $r['id'], $who); } catch (Throwable $x) { $msg = 'ERR ' . $x->getMessage(); }
    check('accept: checks become its Done when', str_contains((string) (GaugeTasks::task($pdo, $a)['done_when'] ?? ''), 'SEO, Taxonomy & Funnel Analysts'));
    $again = false; try { TeamRunner::accept($pdo, (int) $r['id'], $who); } catch (RuntimeException $x) { $again = true; }
    check('accept: a second Accept is refused', $again);
    $d = GaugeTasks::add($pdo, 'area:seo-test', 'Funnel test: sign-up flow ' . uniqid(), 'test', 'tests', $who, 0); $made[] = $d;
    TeamRunner::run($pdo, GaugeTasks::task($pdo, $d), 'seo', $role);
    $rd2 = TeamRunner::runs($pdo, $d, 1)[0] ?? [];
    if ($rd2) TeamRunner::dismiss($pdo, (int) $rd2['id'], $who);
    check('dismiss: never proposed again on that ticket', !TeamRunner::applies($pdo, 'seo', GaugeTasks::task($pdo, $d)));
    check('dismiss: nothing changed', trim((string) (GaugeTasks::task($pdo, $d)['done_when'] ?? '')) === '');
}

foreach (array_reverse($made) as $id) { try { GaugeTasks::withdraw($pdo, $id, 'seo-tests cleanup', $who); } catch (Throwable $x) {} }
echo $fail === 0 ? "ALL PASS\n" : "$fail FAILED\n";
exit($fail === 0 ? 0 : 1);
