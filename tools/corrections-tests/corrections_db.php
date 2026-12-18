<?php
// tools/corrections-tests/corrections_db.php — item 9 (ticket #612): the system learns from corrections. A correction carries
// an error type and who made it; the Team's daily audit tallies them by type and by role or step; the second of a type opens
// one ticket "Make this a check or rule" for its owning role; a done one reopens when its type returns; the PM's status report
// (GaugeTasks::report) carries the tally, the trend and the logic each pattern points to.
// On a real MariaDB:
//   php corrections_db.php <app folder: the live sync-app with the build's app/ copied over it>   (DB_HOST, DB_USERNAME, DB_PASSWORD)
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/');
if (!is_file("$app/lib/Corrections.php")) { fwrite(STDERR, "usage: php corrections_db.php <app folder>\n"); exit(2); }
foreach (['Database', 'ControlLog', 'GaugeTasks', 'QueueTruth', 'QueueDispatch', 'TeamRoster', 'PmCommand', 'Corrections'] as $c) require_once "$app/lib/$c.php";
$pdo = new PDO('mysql:host=' . (getenv('DB_HOST') ?: 'localhost') . ';charset=utf8mb4', getenv('DB_USERNAME') ?: 't', getenv('DB_PASSWORD') ?: 't', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('DROP DATABASE IF EXISTS cor_test'); $pdo->exec('CREATE DATABASE cor_test CHARACTER SET utf8mb4'); $pdo->exec('USE cor_test');
$pdo->exec("SET time_zone = '+00:00'");
$f = 0; $ok = function (bool $b, string $w) use (&$f) { echo ($b ? '  ok  ' : 'FAIL  ') . $w . "\n"; if (!$b) $f++; };
GaugeTasks::ensure($pdo); ControlLog::ensure($pdo); QueueDispatch::ensure($pdo); QueueTruth::ensure($pdo);
$have = array_column($pdo->query('SHOW COLUMNS FROM control_gauge_tasks')->fetchAll(PDO::FETCH_ASSOC), 'Field');
if (!in_array('due_on', $have, true)) $pdo->exec('ALTER TABLE control_gauge_tasks ADD COLUMN due_on DATE NULL');

// 0. the list: every type has a label, a step, an owning role that is a live lane, and the logic it points to
$bad = array_filter(Corrections::TYPES, fn ($t) => count($t) !== 4 || trim($t[0]) === '' || trim($t[3]) === '' || !in_array($t[2], TeamRoster::LANES, true) || isset(TeamRoster::RETIRED_LANES[$t[2]]));
$ok(!$bad, 'every error type names its label, step, a live owning role and its logic (' . count(Corrections::TYPES) . ' types)' . ($bad ? ': ' . implode(', ', array_keys($bad)) : ''));
$ok(Corrections::REPEAT === 2, 'the second correction of a type opens its ticket (item 9 (3)): no other bound');

// 1. schema, twice (add-only)
Corrections::ensure($pdo);
$cols = array_column($pdo->query('SHOW COLUMNS FROM control_ticket_sessions')->fetchAll(PDO::FETCH_ASSOC), 'Field');
$ok(in_array('etype', $cols, true) && in_array('eby', $cols, true) && (bool) $pdo->query("SHOW TABLES LIKE 'correction_tallies'")->fetchColumn() && (bool) $pdo->query("SHOW TABLES LIKE 'correction_patterns'")->fetchColumn(), 'the record carries etype and eby; the tally and pattern tables exist');

$a = GaugeTasks::add($pdo, 'area:records', 'Ticket A', 'test', 'test', 'tester', 0);
$b = GaugeTasks::add($pdo, 'area:records', 'Ticket B', 'test', 'test', 'tester', 0);
$c = GaugeTasks::add($pdo, 'area:records', 'Ticket C', 'test', 'test', 'tester', 0);

// 2. a correction carries its type and who made it; an unknown type is refused, nothing recorded
$r1 = QueueDispatch::record($pdo, $a, 'CEO (s1)', 'decision', 'Draft review: returned — site-draft-6-r2: the bill link is wrong', 'CEO', ['etype' => 'draft-data-shape', 'eby' => 'batch draft']);
$row = $pdo->query('SELECT etype, eby FROM control_ticket_sessions WHERE id = ' . $r1)->fetch(PDO::FETCH_ASSOC);
$ok($row['etype'] === 'draft-data-shape' && $row['eby'] === 'batch draft', 'a returned draft review is recorded with its type and maker');
$n0 = (int) $pdo->query('SELECT COUNT(*) FROM control_ticket_sessions')->fetchColumn(); $why = '';
try { QueueDispatch::record($pdo, $a, 'CEO (s1)', 'decision', 'Draft review: returned — x', 'CEO', ['etype' => 'made-up']); } catch (RuntimeException $x) { $why = $x->getMessage(); }
$ok(str_contains($why, 'An error type is one of') && (int) $pdo->query('SELECT COUNT(*) FROM control_ticket_sessions')->fetchColumn() === $n0, 'an unknown type is refused before anything is recorded');

// 3. the "correct" move types a record already made (through the git moves, as queue.py sends it), safe twice
QueueDispatch::record($pdo, $b, 'PM task call (42-1)', 'outcome', 'Task call 42-261210091511: failed · the live mirror is unreadable from this session');
$mv = fn (int $n, array $m) => json_encode(['moves' => [['n' => $n, 'session' => 'CEO (s1)', 'at' => gmdate('c')] + $m]]);
$res = GaugeTasks::fromGit($pdo, $mv(1, ['id' => $b, 'correct' => ['match' => '42-261210091511', 'type' => 'mirror-unreadable', 'by' => 'apply call']]));
$t = $pdo->query("SELECT etype, eby FROM control_ticket_sessions WHERE task_id = $b AND kind = 'outcome' AND body LIKE 'Task call 42-%'")->fetch(PDO::FETCH_ASSOC);
$ok($t["etype"] === "mirror-unreadable" && $t['eby'] === 'apply call' && str_contains($res[0] ?? '', 'typed record'), 'the correct move types the record it names (' . ($res[0] ?? '') . ')');
$res = GaugeTasks::fromGit($pdo, $mv(2, ['id' => $b, 'correct' => ['match' => '42-261210091511', 'type' => 'mirror-unreadable', 'by' => 'apply call']]));
$ok(str_contains($res[0] ?? '', 'already'), 'the same correct move again changes nothing');
$res = GaugeTasks::fromGit($pdo, $mv(3, ['id' => $b, 'correct' => ['match' => 'no such words here', 'type' => 'mirror-unreadable', 'by' => 'x']]));
$ok(str_contains($res[0] ?? '', 'refused') && str_contains($res[0] ?? '', 'No record'), 'a correct move that matches nothing is refused with why');
$res = GaugeTasks::fromGit($pdo, $mv(4, ['id' => $c, 'record' => ['kind' => 'incident', 'body' => 'R7: the review approved SQL unrun', 'etype' => 'review-sql-unrun', 'eby' => 'CEO review']]));
$ok(str_contains($res[0] ?? '', 'recorded (incident, review-sql-unrun)') && $pdo->query("SELECT etype FROM control_ticket_sessions WHERE task_id = $c AND kind = 'incident'")->fetchColumn() === 'review-sql-unrun', 'a record move carries its type through (' . ($res[0] ?? '') . ')');

// the PM's own 0182 incident on that failed call is typed by TaskCall now, a second record of the type: left out, this tests the audit's tally
$pdo->exec("DELETE FROM control_ticket_sessions WHERE kind = 'incident' AND eby = 'TaskCall'");
// 4. the audit: one of a type opens nothing; the second opens one ticket for its owning role; again: still one
$line = Corrections::audit($pdo);
$ok(!str_contains($line, 'opened') && (int) $pdo->query("SELECT COUNT(*) FROM control_gauge_tasks WHERE gauge = 'area:corrections'")->fetchColumn() === 0, 'one correction of each type: tallied, no ticket (' . $line . ')');
$tl = $pdo->query("SELECT etype, eby, n_day, n_total FROM correction_tallies WHERE day = UTC_DATE() ORDER BY etype")->fetchAll(PDO::FETCH_ASSOC);
$ok(count($tl) === 3 && (int) $tl[0]['n_total'] === 1 && (int) $tl[0]['n_day'] === 1, 'today\'s tally: a row per type and role or step');
QueueDispatch::record($pdo, $b, 'CEO (s1)', 'decision', 'Draft review: returned — site-draft-8-r2: null read as an empty list', 'CEO', ['etype' => 'draft-data-shape', 'eby' => 'batch draft']);
$line = Corrections::audit($pdo);
$p = $pdo->query("SELECT * FROM correction_patterns WHERE etype = 'draft-data-shape'")->fetch(PDO::FETCH_ASSOC);
$tk = $p ? GaugeTasks::task($pdo, (int) $p['task_id']) : null;
$ok($tk && str_starts_with((string) $tk['what'], 'Make this a check or rule: ') && str_contains($line, 'opened #' . $tk['id']), 'the second of a type opens one ticket (' . $line . ')');
$ok($tk && (string) $tk['lane'] === Corrections::TYPES['draft-data-shape'][2] && str_contains((string) $tk['why'], 'Corrected 2 times') && str_contains((string) $tk['why'], '#' . $a) && str_contains((string) $tk['why'], '#' . $b) && str_contains((string) $tk['why'], 'never only a note'), 'its owning role, its count, the tickets, and the fix in code or rules');
$ok($tk && trim((string) $tk['goal']) !== '' && str_contains((string) $tk['done_when'], 'reopens'), 'its goal and Done when are set');
Corrections::audit($pdo);
$ok((int) $pdo->query("SELECT COUNT(*) FROM control_gauge_tasks WHERE gauge = 'area:corrections'")->fetchColumn() === 1, 'the audit again the same day: still one ticket, the tally updated in place');

// 5. done, then the type returns: reopened at Planning, with its History; a withdrawn one stays withdrawn
$pdo->exec('UPDATE control_ticket_sessions SET at = at - INTERVAL 2 HOUR');   // the corrections so far came before it was done
$pdo->prepare("UPDATE control_gauge_tasks SET cleared_at = UTC_TIMESTAMP() - INTERVAL 1 HOUR, done_how = 'Done: DraftCheck carries signatures', stage = 'confirmation' WHERE id = ?")->execute([(int) $tk['id']]);
Corrections::audit($pdo);
$ok(GaugeTasks::task($pdo, (int) $tk['id'])['cleared_at'] !== null, 'done, and no correction since: it stays done');
QueueDispatch::record($pdo, $c, 'CEO (s1)', 'decision', 'Draft review: returned — site-draft-x-r1: a list cast to a string', 'CEO', ['etype' => 'draft-data-shape', 'eby' => 'batch draft']);
$line = Corrections::audit($pdo); $t2 = GaugeTasks::task($pdo, (int) $tk['id']);
$hist = (string) $pdo->query("SELECT what FROM control_log WHERE what LIKE 'Task #" . (int) $tk['id'] . " reopened%' ORDER BY id DESC LIMIT 1")->fetchColumn();
$ok($t2["cleared_at"] === null && in_array($t2['stage'], ['planning', 'building'], true) && str_contains($line, 'reopened #' . $tk['id']) && str_contains($hist, 'draft-data-shape'), 'its type returns: the ticket reopens at Planning (the PM\'s gate then reads it: ' . $t2['stage'] . '), its History says why (' . $hist . ')');
$ok((int) $pdo->query("SELECT reopened FROM correction_patterns WHERE etype = 'draft-data-shape'")->fetchColumn() === 1, 'the reopen is counted on its pattern');
QueueDispatch::record($pdo, $a, 'CEO (s1)', 'incident', 'R7: approved again unrun', 'CEO', ['etype' => 'review-sql-unrun', 'eby' => 'CEO review']);
Corrections::audit($pdo);
$p2 = (int) $pdo->query("SELECT task_id FROM correction_patterns WHERE etype = 'review-sql-unrun'")->fetchColumn();
GaugeTasks::withdraw($pdo, $p2, 'not needed: a test', 'tester');
QueueDispatch::record($pdo, $b, 'CEO (s1)', 'incident', 'R7: a third time', 'CEO', ['etype' => 'review-sql-unrun', 'eby' => 'CEO review']);
Corrections::audit($pdo);
$ok(GaugeTasks::task($pdo, $p2)['undone_at'] !== null && (int) $pdo->query("SELECT COUNT(*) FROM control_gauge_tasks WHERE gauge = 'area:corrections' AND item LIKE '%without running it%'")->fetchColumn() === 1, 'a withdrawn ticket is a person\'s call: it stays withdrawn, no second ticket');

// 6. the PM's status report: the tally, trend, roles or steps, untyped, and the logic each pattern points to
QueueDispatch::record($pdo, $a, 'CEO (s1)', 'decision', 'Draft review: approved — fine', 'CEO');
$pdo->exec("INSERT INTO control_ticket_sessions (task_id, at, session, role, kind, body) VALUES ($a, UTC_TIMESTAMP(), 'q', '', 'incident', 'R6: silent claim')");
$pdo->exec("INSERT INTO correction_tallies (day, etype, eby, n_day, n_total) VALUES (UTC_DATE() - INTERVAL 1 DAY, 'draft-data-shape', 'batch draft', 1, 1)");
$rep = Corrections::report($pdo); if (isset($rep['error'])) echo 'report: ' . $rep['error'] . "\n";
$dds = current(array_filter($rep['types'] ?? [], fn ($t) => $t['type'] === 'draft-data-shape'));
$ok($dds && $dds['total'] === 3 && $dds['trend'] === 'up' && $dds['new_since_last_audit'] === 2 && $dds['by'] === ['batch draft' => 3], 'by type: its total, trend against the audit\'s previous day, and who made it');
$ok($dds && $dds['logic'] === Corrections::TYPES['draft-data-shape'][3] && $dds['ticket']['id'] === (int) $tk['id'] && $dds['reopened'] === 1, 'each pattern names the logic it points to and its ticket');
$ok(($rep['by_role_or_step']['batch draft'] ?? 0) === 3 && ($rep['by_role_or_step']['CEO review'] ?? 0) === 3, 'by role or step');
$ok(count($rep['drafts_returned_last_day']) === 3 && ($rep['untyped']['count'] ?? 0) === 1 /* the R6 below: the failed call's own records are typed */ && $rep['untyped']['last_day'][0]['words'] === 'R6: silent claim', 'the drafts returned in the last day, and a correction with no type counted for the PM to type');
$ok(count($rep['proposals']) >= 2 && str_contains(implode(' ', $rep['proposals']), 'DraftCheck'), 'its proposals: each repeated type with the logic to change');
$g = GaugeTasks::report($pdo);
$ok(isset($g['corrections']['types']) && count($g['corrections']['types']) === count($rep['types']), 'the PM\'s status report (GaugeTasks::report → build-requests.json) carries it');

// 5b. a pattern whose ticket is gone (deleted) is a type with no ticket: one new ticket, the pattern repointed; again: still one
$gone = (int) $pdo->query("SELECT task_id FROM correction_patterns WHERE etype = 'draft-data-shape'")->fetchColumn();
$pdo->exec('DELETE FROM control_gauge_tasks WHERE id = ' . $gone);
$line = Corrections::audit($pdo);
$np = (int) $pdo->query("SELECT task_id FROM correction_patterns WHERE etype = 'draft-data-shape'")->fetchColumn();
$ok($np > 0 && $np !== $gone && GaugeTasks::task($pdo, $np) !== null && str_contains($line, 'opened #' . $np), 'a deleted ticket is replaced: one new ticket, the pattern points at it (' . $line . ')');
Corrections::audit($pdo);
$ok((int) $pdo->query("SELECT task_id FROM correction_patterns WHERE etype = 'draft-data-shape'")->fetchColumn() === $np, 'the audit again: the same one ticket');

// 7. the job: it runs and records on live, and is watched for lateness
$src = (string) file_get_contents("$app/scripts/team_audit_tick.php");
$ok(strpos($src, "Scheduler::run('team_audit_tick')") < strpos($src, 'Staging::here()) {') && !preg_match('/!Staging::here\(\)\)\s*exit/', $src) && str_contains($src, 'Corrections::audit'), 'team_audit_tick records its run first and tallies on live (it exited there before)');
require_once "$app/lib/Scheduler.php";
$ok(!in_array('team_audit_tick', Scheduler::QUIET, true) && isset(Scheduler::JOBS['team_audit_tick']) && in_array('team_audit_tick', Scheduler::AUTO, true), 'it is no longer quiet: a missed day shows as late on the board');

// 8. #1209 'wrong-stage': a ticket whose recorded stage disagrees with its records is flagged (PmCommand::reconcile → pm_flags), shown on its
// Work-queue row and cleared when fixed; a later 'wrong-stage' correction after the ticket is done reopens it (Corrections::REPEAT)
$ws0 = $f; $now = time(); $at = gmdate('Y-m-d H:i:s', $now - 600);
$ok(isset(Corrections::TYPES['wrong-stage']) && PmCommand::FLAG_WORDS['wrong-stage'] !== '', 'wrong-stage is a typed correction and a named flag');
$m = fn (array $r, array $recs = []) => PmCommand::mismatches($r + ['ticket' => 'work', 'stage_at' => $at, 'at' => $at, 'priority' => 2], $recs, $now);
$ok(isset($m(['stage' => 'planning', 'rel' => 'rel-1.zip'])['wrong-stage']), 'Planning with a release named: wrong stage');
$ok(isset($m(['stage' => 'confirmation', 'rel' => ''])['wrong-stage']) && isset($m(['stage' => 'implementation', 'rel' => ''])['wrong-stage']), 'Implementation or Confirmation with no release and no landing: wrong stage');
$ok(!isset($m(['stage' => 'confirmation', 'rel' => ''], [['session' => 'PM', 'at' => $at, 'kind' => 'result', 'body' => 'Landed on main: abc123']])['wrong-stage']), 'a tools-only ticket (Landed on main) is at its stage');
$ok(isset($m(['stage' => 'implementation', 'rel' => 'rel-1.zip'], [['session' => 'ReleaseWatch', 'at' => gmdate('Y-m-d H:i:s', $now - 60), 'kind' => 'outcome', 'body' => 'Release #1 synced and byte-checked by the site']])['wrong-stage']), 'byte-checked after it moved to Implementation: wrong stage');
$ok(!isset($m(['stage' => 'implementation', 'rel' => 'rel-2.zip'], [['session' => 'ReleaseWatch', 'at' => gmdate('Y-m-d H:i:s', $now - 3600), 'kind' => 'outcome', 'body' => 'Release #1 synced and byte-checked by the site']])['wrong-stage']), 'an older release\'s byte-check (a retake) is no wrong stage');
$ok(!isset($m(['stage' => 'building', 'rel' => 'rel-1.zip'])['wrong-stage']) && !isset($m(['stage' => 'planning', 'rel' => ''])['wrong-stage']) && !isset($m(['stage' => '', 'rel' => ''])['wrong-stage']), 'Building with a release, Planning with none, and no stage: all true');
$w = GaugeTasks::add($pdo, 'area:records', 'Ticket W', 'test', 'test', 'tester', 0);
$pdo->prepare("UPDATE control_gauge_tasks SET stage = 'implementation', rel = '', stage_at = ? WHERE id = ?")->execute([$at, $w]);
$out = PmCommand::reconcile($pdo, GaugeTasks::task($pdo, $w), $now);
$open = (int) $pdo->query("SELECT COUNT(*) FROM pm_flags WHERE task_id = $w AND kind = 'wrong-stage' AND cleared_at IS NULL")->fetchColumn();
$ok($open === 1 && str_contains(implode(' ', $out), 'a ticket at the wrong stage raised'), 'reconcile raises one pm_flags row (' . implode(' ', $out) . ')');
PmCommand::reconcile($pdo, GaugeTasks::task($pdo, $w), $now);
$ok((int) $pdo->query("SELECT COUNT(*) FROM pm_flags WHERE task_id = $w AND kind = 'wrong-stage'")->fetchColumn() === 1, 'again: still one flag');
$row = current(array_filter(GaugeTasks::queue($pdo), fn ($x) => (int) $x['id'] === $w));
$ok($row && isset($row['flags']['wrong stage']) && str_contains($row['flags']['wrong stage'], 'Implementation'), 'the Work queue\'s live row carries it');
$pdo->prepare("UPDATE control_gauge_tasks SET stage = 'building' WHERE id = ?")->execute([$w]);
$out = PmCommand::reconcile($pdo, GaugeTasks::task($pdo, $w), $now);
$ok((int) $pdo->query("SELECT COUNT(*) FROM pm_flags WHERE task_id = $w AND kind = 'wrong-stage' AND cleared_at IS NULL")->fetchColumn() === 0 && str_contains(implode(' ', $out), 'cleared'), 'fixed: the flag is cleared (' . implode(' ', $out) . ')');
$row = current(array_filter(GaugeTasks::queue($pdo), fn ($x) => (int) $x['id'] === $w));
$ok($row && !isset($row['flags']['wrong stage']), 'and gone from the row');
// the type's second correction opens its ticket; a third after it is done reopens it
QueueDispatch::record($pdo, $a, 'CEO (s1)', 'incident', 'R7: ticket at Confirmation with no release', 'CEO', ['etype' => 'wrong-stage', 'eby' => 'routing']);
QueueDispatch::record($pdo, $b, 'CEO (s1)', 'incident', 'R7: ticket at Planning with a release', 'CEO', ['etype' => 'wrong-stage', 'eby' => 'routing']);
$line = Corrections::audit($pdo);
$wp = $pdo->query("SELECT task_id FROM correction_patterns WHERE etype = 'wrong-stage'")->fetchColumn();
$ok($wp && str_contains($line, 'opened #' . $wp . ' wrong-stage'), 'the second wrong-stage correction opens its ticket (' . $line . ')');
$pdo->exec('UPDATE control_ticket_sessions SET at = at - INTERVAL 2 HOUR');
$pdo->prepare("UPDATE control_gauge_tasks SET cleared_at = UTC_TIMESTAMP() - INTERVAL 1 HOUR, done_how = 'Done: the check', stage = 'confirmation' WHERE id = ?")->execute([(int) $wp]);
QueueDispatch::record($pdo, $c, 'CEO (s1)', 'incident', 'R7: wrong stage again', 'CEO', ['etype' => 'wrong-stage', 'eby' => 'routing']);
$line = Corrections::audit($pdo);
$ok(GaugeTasks::task($pdo, (int) $wp)['cleared_at'] === null && str_contains($line, 'reopened #' . $wp . ' wrong-stage'), 'a wrong-stage correction after it is done reopens it (' . $line . ')');
echo 'wrong-stage cases: ' . ($f === $ws0 ? 'all passed' : ($f - $ws0) . ' failed') . "\n";

$pdo->exec('DROP DATABASE cor_test');
echo $f ? "\n$f failed\n" : "\nall passed\n";
exit($f ? 1 : 0);
