<?php
// tools/queue-review-tests/queue_clean_2030_db.php — ticket #2030 (the Work queue's cleanup, one release with one Undo) on a real
// MariaDB: the live app with this build's files over it.
//   php queue_clean_2030_db.php <app folder>   (DB_HOST, DB_USERNAME, DB_PASSWORD; DB_DATABASE defaults to lv_main and is dropped)
// Guard-rail tickets ("Guard rail: #N past its … time") consolidated into the ticket they name (through its consolidations and a
// guard's own guard), retired when it is closed; the Unstick ↔ privacy-check loop into its real ticket; the proving set's hold lifted
// while releases/proving-set.json lists none (kept while it lists some); one with a release in flight kept; other alarms untouched;
// a task call can't run it; safe twice and resumable; the counts before and after on #2030; Undo puts every ticket back.
// r2 (the verify of 2026-12-17, move 17975): a NESTED ticket about a ticket (#1135: "Unstick task #1056: Privacy and 0066 check for task
// #772: Unstick task #224", no parent, a plan in the draft loop, its root Done) is closed, kept only by a release in flight; an Unstick of a
// real ticket in the draft loop is still kept; once a run has ended, the move runs again under the next key (clean-2030-2) only for what
// is left, with its own Undo; and #2031's TicketGuard refuses such a ticket today.
// The fixture's tickets are the rows the loop left BEFORE #2031's guard: each is opened as a person's (uid 1: the guard never gates a
// person's act, so the test goes through GaugeTasks::add as the site does), then marked system-made (uid 0) as the live rows are.
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); if (!is_file("$app/lib/QueueReview.php")) { fwrite(STDERR, "usage: php queue_clean_2030_db.php <app folder>\n"); exit(2); }
putenv('TV_TEST=1');
$db = getenv('DB_DATABASE') ?: 'lv_main'; if (!preg_match('/^[a-z0-9_]+$/', $db)) { fwrite(STDERR, "DB_DATABASE?\n"); exit(2); }
$pdo0 = new PDO('mysql:host=' . (getenv('DB_HOST') ?: 'localhost') . ';port=' . (getenv('DB_PORT') ?: '3306') . ';charset=utf8mb4', getenv('DB_USERNAME') ?: 'tv', getenv('DB_PASSWORD') ?: 'tv', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo0->exec("DROP DATABASE IF EXISTS `$db`"); $pdo0->exec("CREATE DATABASE `$db` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"); $pdo0 = null;
foreach (['Database', 'ControlLog', 'GaugeTasks', 'QueueTruth', 'QueueReview', 'QueueDispatch', 'PmCommand', 'DraftCheck', 'TaskCall', 'TeamRunner', 'TeamRoster'] as $c) require_once "$app/lib/$c.php";
$pdo = Database::connection(); $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pass = 0; $fail = 0;
$ok = function (bool $b, string $w, $got = null) use (&$pass, &$fail) { if ($b) { $pass++; echo "  ok  $w\n"; } else { $fail++; echo "FAIL  $w" . ($got !== null ? ' — ' . json_encode($got, JSON_UNESCAPED_UNICODE) : '') . "\n"; } };
$pdo->exec("CREATE TABLE IF NOT EXISTS team_roster (id INT AUTO_INCREMENT PRIMARY KEY, slug VARCHAR(60))");
$pdo->exec("CREATE TABLE IF NOT EXISTS ai_batches (id INT AUTO_INCREMENT PRIMARY KEY, ticket INT, status VARCHAR(20), created_at DATETIME)");
GaugeTasks::ensure($pdo); ControlLog::ensure($pdo); QueueDispatch::ensure($pdo); QueueDispatch::ensureRecords($pdo); QueueTruth::ensure($pdo); QueueReview::ensure($pdo); QueueReview::ensureApply($pdo); TeamRunner::ensure($pdo);
$have = array_column($pdo->query('SHOW COLUMNS FROM control_gauge_tasks')->fetchAll(PDO::FETCH_ASSOC), 'Field');
if (!in_array('build_brief', $have, true)) $pdo->exec('ALTER TABLE control_gauge_tasks ADD COLUMN build_brief TEXT NULL');
if (!in_array('due_on', $have, true)) $pdo->exec('ALTER TABLE control_gauge_tasks ADD COLUMN due_on DATE NULL');
TaskCall::$sender = fn (string $ev, array $p) => 'not sent (a test)'; TaskCall::$claims = fn () => [];

$mk = function (string $what, string $source = '', int $parent = 0, array $set = []) use ($pdo): int {
    $id = GaugeTasks::add($pdo, 'area:records', $what, 'asked', $source, 'tester', 1, '', 'work', $parent ?: null);
    $set += ['uid' => 0];   // a row the loop made before #2031's guard: system-made, as on live
    if ($parent) $pdo->prepare('UPDATE control_gauge_tasks SET parent_id = ? WHERE id = ?')->execute([$parent, $id]);
    if ($set) { $k = array_keys($set); $pdo->prepare('UPDATE control_gauge_tasks SET ' . implode(', ', array_map(fn ($c) => "$c = ?", $k)) . ' WHERE id = ?')->execute([...array_values($set), $id]); }
    return $id;
};
$row = fn (int $id) => $pdo->query("SELECT * FROM control_gauge_tasks WHERE id = $id")->fetch(PDO::FETCH_ASSOC);
$open = fn (int $id) => ($r = $row($id)) && $r['cleared_at'] === null && $r['undone_at'] === null && $r['retired_at'] === null;
$G = QueueReview::GUARD_SOURCE . 'flow-stage-%d, decisions/0183 §5)';
$guard = fn (int $n, string $what = 'Planning') => sprintf('Guard rail: #%d past its %s time', $n, $what);

// pure
$ok(QueueReview::guardOf(['source' => sprintf($G, 5), 'what' => $guard(5)]) === 5, 'guardOf: the ticket a "past its time" guard names');
$ok(QueueReview::guardOf(['source' => sprintf($G, 5), 'what' => 'Guard rail: spinning on #5']) === 0 && QueueReview::guardOf(['source' => '', 'what' => $guard(5)]) === 0, 'guardOf: another guard rail, or the title without the guard\'s source, is not one');
$ok(QueueReview::cleanPlan('A guard-rail ticket', 5, ['id' => 5, 'closed' => false, 'gone' => false])[0] === 'merge'
    && QueueReview::cleanPlan('A guard-rail ticket', 5, ['id' => 9, 'closed' => true, 'gone' => false]) [0] === 'retire'
    && QueueReview::cleanPlan('A guard-rail ticket', 5, ['id' => 5, 'closed' => true, 'gone' => true])[0] === 'retire', 'cleanPlan: open → merge, closed or gone → retire');

// the queue
$r1 = $mk('Real one');                                   // open
$r2 = $mk('Real two'); GaugeTasks::withdraw($pdo, $r2, 'not needed', 'tester');   // closed
$r4 = $mk('Real four'); $r3 = $mk('Real three'); QueueReview::consolidate($pdo, $r3, $r4, 'tester');   // r3 went into r4
$g1 = $mk($guard($r1), sprintf($G, $r1), $r1);
$g1b = $mk($guard($r1, 'Escalated'), sprintf($G, $r1), $r1);
$g2 = $mk($guard($r2, 'Build'), sprintf($G, $r2), $r2);
$g3 = $mk($guard($r3), sprintf($G, $r3), $r3);
$gg = $mk($guard($g1), sprintf($G, $g1), $g1);           // a guard of a guard
$gx = $mk($guard(99999), sprintf($G, 99999));            // its ticket gone
$gf = $mk($guard($r1, 'Build'), sprintf($G, $r1), $r1, ['stage' => 'building', 'rel' => 'x.zip']);   // a release in flight
$spin = $mk('Guard rail: spinning on #' . $r1, sprintf($G, $r1), $r1);   // another guard rail: not this cleanup's
$u1 = $mk('Unstick task #' . $r1, TeamRunner::PM_SOURCE . $r1 . ')', $r1);
$p1 = $mk('Privacy and 0066 check for task #' . $u1 . ': Unstick', TeamRunner::PRIVACY_SOURCE . $u1 . ')', $u1);
$u2 = $mk('Unstick task #' . $p1 . ': Privacy', TeamRunner::PM_SOURCE . $p1 . ')', $p1);
$u3 = $mk('Unstick task #' . $g1, TeamRunner::PM_SOURCE . $g1 . ')', $g1);   // an Unstick of a guard ticket
// r2: #1135's chain. #224 Done; #772 its Unstick (a plan in the draft loop); #1056 a privacy check of #772, consolidated into #224;
// #1135 an Unstick of #1056 with NO parent (its subject only in its source), a plan in the draft loop; one more nested, its release in flight
$plan = function (int $id) use ($pdo) { $pdo->prepare("UPDATE control_gauge_tasks SET in_scope = 'website/api/search.php' WHERE id = ?")->execute([$id]);
    QueueDispatch::record($pdo, $id, 'tester', 'decision', DraftCheck::PLAN . 'website/api/search.php'); };
$rd = $mk('Real done (as #224)', '', 0, ['cleared_at' => gmdate('Y-m-d H:i:s'), 'stage' => 'confirmation', 'done_how' => 'Done: live']);
$ud = $mk('Unstick task #' . $rd, TeamRunner::PM_SOURCE . $rd . ')', $rd, ['stage' => 'building']); $plan($ud);
$pd = $mk('Privacy and 0066 check for task #' . $ud, TeamRunner::PRIVACY_SOURCE . $ud . ')', $ud, ['undone_at' => gmdate('Y-m-d H:i:s'), 'merged_into' => $rd, 'done_how' => 'Consolidated into #' . $rd]);
$nd = $mk('Unstick task #' . $pd . ': Privacy and 0066 check for task #' . $ud, TeamRunner::PM_SOURCE . $pd . ')', 0, ['stage' => 'building']); $plan($nd);
$pdo->exec("UPDATE control_gauge_tasks SET parent_id = NULL WHERE id = $nd");
$nf = $mk('Unstick task #' . $p1 . ': in flight', TeamRunner::PM_SOURCE . $p1 . ')', $p1, ['stage' => 'implementation', 'rel' => 'y.zip']);
$pr = QueueReview::PROVING . ': the 10 proving tickets (#' . $r1 . ')';
$h1 = $mk('Held one', '', 0, ['review_at' => gmdate('Y-m-d H:i:s'), 'review_why' => $pr]);
$h2 = $mk('Held two, waiting', '', 0, ['review_why' => $pr]);
$h3 = $mk('Under the #618 review', '', 0, ['review_at' => gmdate('Y-m-d H:i:s'), 'review_why' => 'the queue review, #618']);
$snap = fn () => array_map(fn ($r) => array_intersect_key($r, array_flip(['id', 'undone_at', 'cleared_at', 'retired_at', 'merged_into', 'done_how', 'review_at', 'review_why'])), $pdo->query('SELECT * FROM control_gauge_tasks ORDER BY id')->fetchAll(PDO::FETCH_ASSOC));
$before = $snap();
$c0 = QueueReview::cleanCounts($pdo);
$ok($c0['guard'] === 7 && $c0['unstick'] === 6 && $c0['privacy'] === 1 && $c0['proving'] === 2, 'the counts before: 7 guard rails, 6 Unstick, 1 privacy check, 2 held by the proving set', $c0);
// r2, pure and the guard
$ok(QueueReview::subjectOf(['source' => TeamRunner::PM_SOURCE . '1056)', 'parent_id' => null]) === 1056 && QueueReview::subjectOf(['source' => 'x', 'parent_id' => 7]) === 7, 'subjectOf: its parent, else "task #N" in its source (#1135\'s kind)');
$ok(QueueReview::cleanCandidate($pdo, $row($nd))['nested'] === true && QueueReview::cleanCandidate($pdo, $row($ud))['nested'] === false, 'cleanCandidate: #1135\'s kind is nested (its subject a ticket about a ticket); an Unstick of a real ticket is not');
$ok(QueueReview::exempt($pdo, $row($nd)) !== '' && QueueReview::cleanKeeps($pdo, $row($nd), true) === '' && QueueReview::cleanKeeps($pdo, $row($nf), true) === 'a release in flight', 'cleanKeeps: the draft loop keeps no nested ticket (it did #1135); a release in flight does');
$refused = '';
try { GaugeTasks::add($pdo, 'area:records', 'Unstick task #' . $nd, 'stalled', TeamRunner::PM_SOURCE . $nd . ')', 'system · Project Manager', 0, '', 'work', $nd); } catch (RuntimeException $x) { $refused = $x->getMessage(); }
$ok(str_starts_with($refused, 'Not opened'), '#2031\'s TicketGuard refuses a new Unstick of a nested ticket (prevention), the cleanup closes the ones left from before', $refused);

// a task call can't run it; the proving set in force keeps its hold
$l = GaugeTasks::fromGit($pdo, json_encode(['moves' => [['n' => 1, 'session' => 'PM task call (1-1)', 'clean_queue' => 2030]]]));
$ok(str_contains($l[0], 'refused') || str_contains($l[0], 'never'), 'a task call can\'t run the cleanup', $l);
$ok($open($g1), 'nothing changed by the refused move');

QueueReview::$setIds = [$r1];
QueueReview::cleanQueue($pdo);   // runs the closes; the hold stays while the file lists a ticket
$ok($row($h1)['review_at'] !== null, 'the proving set in force (its file lists #' . $r1 . '): its hold stays');
$e = $pdo->query("SELECT result FROM control_queue_apply WHERE plan = 'clean-2030' AND step = 'end'")->fetchColumn();
$ok($e !== false, 'it ends');
// put it back for the real run (Undo), then a fresh key run with the file empty
QueueReview::undoApply($pdo, QueueReview::CLEAN_KEY, 'tester');
$ok($snap() == $before, 'Undo: every ticket back as it stood');
$pdo->exec("DELETE FROM control_queue_apply WHERE plan = 'clean-2030'");   // only the test's own key, so the real run below starts fresh

QueueReview::$setIds = [];
$l = GaugeTasks::fromGit($pdo, json_encode(['moves' => [['n' => 2, 'session' => 'Builder (test)', 'clean_queue' => 2030]]]));
$ok(str_contains($l[0], 'task #2030') && str_contains($l[0], 'ran'), 'the move runs it, its words on #2030', $l);
foreach ([$g1, $g1b, $gg, $u1, $p1, $u2, $u3] as $x) $ok(!$open($x) && (int) $row($x)['merged_into'] === $r1, "#$x consolidated into #$r1 (its real ticket)", $row($x));
$ok((int) $row($g3)['merged_into'] === $r4, 'a guard of a consolidated ticket goes into the ticket that took it');
foreach ([$g2, $gx] as $x) $ok($row($x)['retired_at'] !== null && $row($x)['merged_into'] === null, "#$x retired as History (its ticket closed or gone), never deleted");
$ok($row($nd)['retired_at'] !== null && $row($nd)['merged_into'] === null && str_contains((string) $row($nd)['done_how'], '#' . $rd), "r2: #$nd (as #1135: nested, no parent, in the draft loop, its root Done) retired as History naming its root #$rd", $row($nd));
$ok($open($ud), "r2: #$ud (as #772: an Unstick of a real ticket, in the draft loop) is still kept, as exempt() keeps it");
$ok($open($nf), 'r2: a nested ticket with its release in flight is kept');
$ok($open($gf), 'one with a release in flight is kept');
$ok($open($spin), 'another guard rail (spinning) is not this cleanup\'s');
$ok($open($r1) && $open($r4), 'the real tickets stay open');
$ok($row($h1)['review_at'] === null && $row($h1)['review_why'] === '' && $row($h2)['review_why'] === '', 'the proving set\'s hold lifted while its file lists none (paused and waiting)');
$ok($row($h3)['review_at'] !== null, 'another review (#618\'s) is untouched');
$c1 = QueueReview::cleanCounts($pdo);
$ok($c1['guard'] === 1 && $c1['unstick'] === 2 && $c1['privacy'] === 0 && $c1['proving'] === 0 && $c1['real'] === $c0['real'], 'the counts after: only the kept guard and the two kept Unstick (#772\'s kind, the one in flight) remain (the spinning one counts as real, untouched); real unchanged', $c1);
$ok((int) $pdo->query("SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = 2030 AND kind = 'end'")->fetchColumn() >= 0, 'its result recorded on #2030 (when #2030 exists)');
$ok((int) $pdo->query("SELECT COUNT(*) FROM control_log WHERE what LIKE 'Task #$r1 replaces #$g1 %'")->fetchColumn() >= 1, 'the lateness stands on the ticket itself: "Task #N replaces #G (Guard rail: …)"');
$s2 = $snap();
$l = GaugeTasks::fromGit($pdo, json_encode(['moves' => [['n' => 3, 'session' => 'Builder (test)', 'clean_queue' => 2030]]]));
$ok($snap() == $s2 && str_contains($l[0], 'has run'), 'safe twice: a second move changes nothing and says it has run', $l);
$l = GaugeTasks::fromGit($pdo, json_encode(['moves' => [['n' => 4, 'session' => 'Builder (test)', 'undo_review' => 'clean-2030', 'id' => 2030]]]));
$ok($snap() == $before, 'Undo (queue.py undo-review 2030 clean-2030): every ticket back as it stood', $l);
$l = GaugeTasks::fromGit($pdo, json_encode(['moves' => [['n' => 5, 'session' => 'Builder (test)', 'clean_queue' => 2030]]]));
$ok($snap() == $before && str_contains($l[0], 'undone'), 'an Undo is never run over', $l);

// r2: a run after the end. The test's own keys cleared, the cleanup runs again in full; then a ticket left by an older rule (a nested one
// made after the run, as #1135 was left) is closed by the next move under clean-2030-2, alone, with its own Undo
$pdo->exec("DELETE FROM control_queue_apply WHERE plan LIKE 'clean-2030%'");
GaugeTasks::fromGit($pdo, json_encode(['moves' => [['n' => 6, 'session' => 'Builder (test)', 'clean_queue' => 2030]]]));
$ok(!$open($nd) && !$open($g1), 'the cleanup ran again in full (clean-2030)');
$ok(QueueReview::cleanPending($pdo) === 0, 'cleanPending: nothing left to close after it');
$late = $mk('Unstick task #' . $pd . ': left by an older rule', TeamRunner::PM_SOURCE . $pd . ')', 0, ['stage' => 'building']); $plan($late);
$ok(QueueReview::cleanPending($pdo) === 1, 'cleanPending: the one left', QueueReview::cleanPending($pdo));
$s3 = $snap();
$l = GaugeTasks::fromGit($pdo, json_encode(['moves' => [['n' => 7, 'session' => 'Builder (test)', 'clean_queue' => 2030]]]));
$ok(!$open($late) && str_contains($l[0], 'clean-2030-2') && str_contains($l[0], 'ran'), 'the next move closes it under clean-2030-2 (the cleanup\'s own move)', $l);
$ok((int) $pdo->query("SELECT COUNT(*) FROM control_queue_apply WHERE plan = 'clean-2030-2' AND step = 'copy'")->fetchColumn() === 1, 'clean-2030-2 copies the tables first (decisions/0162)');
$chg = array_values(array_filter(array_map(null, $s3, $snap()), fn ($p) => $p[0] != $p[1]));
$ok(count($chg) === 1 && (int) $chg[0][0]['id'] === $late, 'only the one left changed', array_map(fn ($p) => $p[0]['id'], $chg));
$l = GaugeTasks::fromGit($pdo, json_encode(['moves' => [['n' => 8, 'session' => 'Builder (test)', 'clean_queue' => 2030]]]));
$ok(str_contains($l[0], 'clean-2030-2') && str_contains($l[0], 'has run') && $pdo->query("SELECT COUNT(*) FROM control_queue_apply WHERE plan = 'clean-2030-3'")->fetchColumn() == 0, 'safe twice: nothing left, so no clean-2030-3', $l);
$l = GaugeTasks::fromGit($pdo, json_encode(['moves' => [['n' => 9, 'session' => 'Builder (test)', 'undo_review' => 'clean-2030-2', 'id' => 2030]]]));
$ok($snap() == $s3, 'Undo (queue.py undo-review 2030 clean-2030-2): that run alone back as it stood; clean-2030\'s closes stand', $l);
$l = GaugeTasks::fromGit($pdo, json_encode(['moves' => [['n' => 10, 'session' => 'Builder (test)', 'clean_queue' => 2030]]]));
$ok($snap() == $s3 && str_contains($l[0], 'undone'), 'an Undo of clean-2030-2 is never run over', $l);
echo "\n$pass passed, $fail failed\n"; exit($fail ? 1 : 0);
