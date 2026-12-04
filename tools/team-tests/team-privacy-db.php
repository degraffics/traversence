<?php
// tools/team-tests/team-privacy-db.php — agent 08's privacy step (Privacy & Decision 0066 Guards, role 25). Its rules and pure rule
// anywhere; against a database ON STAGING ONLY: its own tickets on gauge area:privacy-test, withdrawn at the end. It never switches
// the runner, never touches the ceiling, the tree or the roster, and makes no outside call or payment.
// Run on staging: php tools/team-tests/team-privacy-db.php [repo root]
declare(strict_types=1);

$root = $argv[1] ?? (getenv('TRAV_ROOT') ?: dirname(__DIR__, 2));
require_once rtrim($root, '/') . '/app/lib/TeamRunner.php';
require_once rtrim($root, '/') . '/app/lib/Staging.php';

$fail = 0;
function check(string $name, bool $ok): void { global $fail; echo ($ok ? 'PASS' : 'FAIL') . ': ' . $name . "\n"; if (!$ok) $fail++; }

// its row, as approved (nothing in ruleData changed)
$s = TeamRunner::STEPS['privacy'];
check('rule: role privacy-guards, team.privacy, Staff, no department', $s[0] === 'privacy-guards' && $s[2] === 'team.privacy' && $s[3] === ['min' => 'staff', 'depts' => []]);
check('rule: acts within its tier at every ceiling (decisions/0182 release 0)', array_values(array_unique(TeamRunner::STEP_AT['privacy'])) === ['act'] && count(TeamRunner::STEP_AT['privacy']) === 4);
check('rule: costs $0, code only', TeamRunner::STEP_COST_MICROS['privacy'] === 0 && !isset(TeamRunner::STEP_AI['privacy']) && TeamRunner::route('privacy', true) === 'code');
check('built: privacy is named in BUILT', TeamRunner::built('privacy'));

// the rule without a database
$a = TeamRunner::privacyFrom(['path:/admin/nations.php'], 'fix a label', []);
check('pure: a nations page → 0066 by targets', $a !== null && $a['areas'] === ['nations'] && $a['by'] === 'targets');
check('pure: names the held-names check', $a !== null && str_contains(implode(' ', $a['checks']), 'held name'));
$b = TeamRunner::privacyFrom([], 'a personal email address shows', []);
check('pure: words only → privacy, by words, a person confirms', $b !== null && $b['by'] === 'words' && str_contains(implode(' ', $b['checks']), 'Only its words'));
check('pure: neither area → nothing', TeamRunner::privacyFrom(['path:/faq.php'], 'fix a typo', []) === null);
$c = TeamRunner::privacyFrom(['table:users'], '', ['website/place/x.php']);
check('pure: public surfaces listed', $c !== null && in_array('public: website/place/x.php', $c['surfaces'], true) && in_array('table:users', $c['surfaces'], true));

if (!Staging::here()) { echo "SKIP: database checks are staging only (this is not staging)\n"; echo $fail === 0 ? "ALL PASS\n" : "$fail FAILED\n"; exit($fail === 0 ? 0 : 1); }
$pdo = Database::connection();
TeamRunner::ensure($pdo); GaugeTasks::ensure($pdo);
$who = 'privacy-tests'; $made = [];

$n = GaugeTasks::add($pdo, 'area:privacy-test', 'Privacy test: a name shows on /admin/nations.php ' . uniqid(), 'test', 'tests', $who, 0); $made[] = $n;
$t = GaugeTasks::task($pdo, $n);
check('applies: a Work ticket naming a nations page', TeamRunner::applies($pdo, 'privacy', $t));
$plain = GaugeTasks::add($pdo, 'area:privacy-test', 'Plain test: fix a typo on /faq.php ' . uniqid(), 'test', 'tests', $who, 0); $made[] = $plain;
check('applies: not a ticket outside both areas', !TeamRunner::applies($pdo, 'privacy', GaugeTasks::task($pdo, $plain)));

// a person's ticket is never worked
$pdo->prepare('UPDATE control_gauge_tasks SET owner = ? WHERE id = ?')->execute(['A Person', $n]);
check('mayWork refuses a person\'s ticket', !TeamRunner::mayWork(GaugeTasks::task($pdo, $n)));
$pdo->prepare("UPDATE control_gauge_tasks SET owner = '' WHERE id = ?")->execute([$n]);
$t = GaugeTasks::task($pdo, $n);

// a run as the role would be (an array only: the roster is not touched)
$role = ['slug' => 'privacy-guards', 'name' => 'Privacy & Decision 0066 Guards', 'status' => 'active', 'kind' => 'keeper', 'acts_level' => 'staff', 'acts_dept' => '', 'reports_to' => ''];
TeamRunner::run($pdo, $t, 'privacy', $role);
$r = TeamRunner::runs($pdo, $n, 1)[0] ?? [];
check('run: a proposal, never an action', ($r['state'] ?? '') === 'proposed' && ($r['step'] ?? '') === 'privacy');
check('run: proposal carries checks and surfaces', isset(json_decode((string) ($r['proposal'] ?? ''), true)['check']['checks']));
$after = GaugeTasks::task($pdo, $n);
check('run: the ticket\'s words and owner unchanged', $after['what'] === $t['what'] && $after['why'] === $t['why'] && (string) $after['owner'] === '');
check('applies: not again while its proposal is open', !TeamRunner::applies($pdo, 'privacy', $after));
$undone = false; try { TeamRunner::undo($pdo, (int) ($r['id'] ?? 0), $who); } catch (RuntimeException $x) { $undone = true; }
check('undo: a proposal has none (Accept or Dismiss)', $undone);

// a person accepts: one check ticket under it, unowned
$msg = TeamRunner::accept($pdo, (int) ($r['id'] ?? 0), $who);
$cid = TeamRunner::privacyTicket($pdo, $n); if ($cid) $made[] = $cid;
$ct = $cid ? GaugeTasks::task($pdo, $cid) : null;
check('accept: opens one check ticket', $cid > 0 && str_contains($msg, '#' . $cid));
check('accept: a child of the ticket, nobody has it', $ct && (int) $ct['parent_id'] === $n && trim((string) $ct['owner']) === '');
check('applies: never its own check ticket, whatever its words (no check of a check)', $ct && !TeamRunner::applies($pdo, 'privacy', $ct) && TeamRunner::privacyFor($pdo, $ct) !== null);
$twice = false; try { TeamRunner::accept($pdo, (int) ($r['id'] ?? 0), $who); } catch (RuntimeException $x) { $twice = true; }
check('accept: a second Accept is refused', $twice);
check('applies: never again once settled', !TeamRunner::applies($pdo, 'privacy', GaugeTasks::task($pdo, $n)));

// dismissed elsewhere: nothing changes
$d = GaugeTasks::add($pdo, 'area:privacy-test', 'Privacy test: users table email address ' . uniqid(), 'test', 'tests', $who, 0); $made[] = $d;
TeamRunner::run($pdo, GaugeTasks::task($pdo, $d), 'privacy', $role);
$dr = TeamRunner::runs($pdo, $d, 1)[0] ?? [];
TeamRunner::dismiss($pdo, (int) ($dr['id'] ?? 0), $who);
check('dismiss: no check ticket, no second proposal', TeamRunner::privacyTicket($pdo, $d) === 0 && !TeamRunner::applies($pdo, 'privacy', GaugeTasks::task($pdo, $d)));

foreach (array_reverse($made) as $id) { try { GaugeTasks::withdraw($pdo, $id, 'privacy-tests cleanup', $who); } catch (Throwable $x) {} }
echo $fail === 0 ? "ALL PASS\n" : "$fail FAILED\n";
exit($fail === 0 ? 0 : 1);
