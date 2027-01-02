<?php
// #399 sq-drain-399b (Jason, 2026-12-31 ~19:00 UTC, the ruling recorded on #399 as move 1398: "lift the 12-25 pause and run session work on any
// ticket in queue order, at most 6 at once, inside the AI cap"). With app/data/support-paused.json turned off ("off": true, its file kept), at most
// SupportRun::RUN_CAP (6) runs are under way at once: a 7th task is held Queued in line, in plain words, with no call, and starts on the event
// that ends one of the six (R38), never waiting for the clock; the ones first in the queue's order start first; code's own checks are never held;
// a run neither the plan nor the AI budget can pay for is held (R36); a full stop still holds everything.
// Real SupportQueue/SupportRun on MariaDB. Writes and puts back the copy's pause file: run it on a copy of the site, never the live folder.
//   MYSQL_TEST_DSN=… php run_cap.php <site root copy>/app
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/');
if (!is_file($app . '/lib/SupportRun.php')) { fwrite(STDERR, "usage: php run_cap.php <site root copy>/app\n"); exit(2); }
require_once __DIR__ . '/../test-db.php';
$dsn = getenv('MYSQL_TEST_DSN') ?: ''; if ($dsn === '') { fwrite(STDERR, "set MYSQL_TEST_DSN\n"); exit(2); }
putenv('TV_TEST=1');
require_once $app . '/lib/SupportIntake.php'; require_once $app . '/lib/SupportRun.php'; require_once $app . '/lib/UsageMeter.php'; require_once $app . '/lib/BatchRun.php';
$pdo = new PDO($dsn, getenv('MYSQL_TEST_USER') ?: 'root', getenv('MYSQL_TEST_PASS') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
foreach (['support_tickets', 'support_ticket_seq', 'support_tasks', 'support_thread', 'support_ticket_links', 'support_moves_applied', 'site_release_settings'] as $t) $pdo->exec('DROP TABLE IF EXISTS ' . $t);
SupportQueue::reset();
$hadState = (bool) $pdo->query("SHOW TABLES LIKE 'search_index_state'")->fetchColumn();
if (!$hadState) $pdo->exec('CREATE TABLE search_index_state (k VARCHAR(80) NOT NULL PRIMARY KEY, v VARCHAR(200) NOT NULL, v_long MEDIUMTEXT NULL)');   // the plan pool's and the Batch hold's state
$fails = 0; $n = 0;
$ok = function (string $name, bool $c, $got = null) use (&$fails, &$n) { $n++; echo ($c ? 'PASS ' : 'FAIL ') . $name . (!$c && $got !== null ? ' — ' . mb_substr(json_encode($got, JSON_UNESCAPED_UNICODE), 0, 500) : '') . "\n"; if (!$c) $fails++; };
$S = 'SupportQueue'; $R = 'SupportRun';
$pf = $app . '/data/support-paused.json'; $kept = is_file($pf) ? (string) file_get_contents($pf) : null;
$put = function (?array $d) use ($pf) { if ($d === null) { @unlink($pf); return; } @mkdir(dirname($pf), 0777, true); file_put_contents($pf, json_encode($d)); };
$sent = []; $R::$sender = function (string $ev, array $p) use (&$sent) { $sent[] = (int) ($p['task'] ?? 0); return ''; };
$R::$runnerState = fn (string $f) => 'active';
$S::$adrSeam = fn (array $t) => ['answer' => 'open', 'line' => 'nothing set for this', 'by' => 'test', 'src' => []];
$area = $S::areas()[0];
$mk = function (string $subject, int $priority = 3) use ($pdo, $S, $area) { $id = $S::open($pdo, ['channel' => 'Agent', 'category' => 'Question', 'area' => $area, 'subject' => $subject, 'request' => 'Please look.', 'sent_by' => 'Session', 'priority' => $priority, 'tier' => 1], 'Code'); $pdo->exec("UPDATE support_tickets SET visibility = 'staff' WHERE id = " . (int) $id); return $id; };
$task = fn (int $id) => $pdo->query("SELECT * FROM support_tasks WHERE id = $id")->fetch(PDO::FETCH_ASSOC);
$add = function (int $tk, string $what, string $action = 'diagnose') use ($pdo, $S, &$sent) { $was = $sent; $S::$follow = false; $id = $S::addTask($pdo, $tk, $what, $action, 'Project Manager', 'Code'); $S::$follow = true; $sent = $was; $pdo->exec("UPDATE support_tasks SET status = 'Queued', call_id = '', next_step = '', done_at = NULL, evidence = NULL WHERE id = $id"); return $id; };
$start = function (int $id) use ($pdo, $R, $task) { $t = $task($id); if ($t['status'] === 'Queued' && (string) $t['call_id'] !== '') $R::onStarted($pdo, ['task' => $id, 'call' => $t['call_id'], 'run' => 'r' . $id], 'test'); };
$src = (string) file_get_contents($app . '/lib/SupportRun.php');

try {
    // the live file as this release ships it: off, its words kept
    $put(['off' => true, 'off_why' => 'move 1398', 'why' => 'Jason paused the support queue on 2026-12-23 ~15:40 UTC', 'since' => '2026-12-23T15:40:00Z', 'allow' => [5, 6], 'together' => true]);
    $ok('the pause file turned off ("off": true) is no pause: pause() is null and paused() says nothing', $R::pause($pdo) === null && $R::paused(1, $pdo) === '' && $R::pauseSql('k.id', $pdo) === '');
    $ok('the cap is one number, 6', $R::RUN_CAP === 6);

    // 1. six runs start at once; the 7th is held in line, in plain words, with no call
    $sent = []; $tk = []; $ids = [];
    for ($i = 1; $i <= 7; $i++) { $tk[$i] = $mk('Needs a session ' . $i); $ids[$i] = $add($tk[$i], 'Find the answer in what is set ' . $i); }
    foreach ($ids as $i => $id) $R::onTask($pdo, $id);
    $ok('six are sent to their sessions', count($sent) === 6 && $sent === array_slice(array_values($ids), 0, 6), $sent);
    $ok('...and count as under way while their starts are unconfirmed (no burst overshoots)', $R::inFlight($pdo) === 6, $R::inFlight($pdo));
    $t7 = $task($ids[7]);
    $ok('the 7th is held: Queued, no call, not sent', $t7['status'] === 'Queued' && (string) $t7['call_id'] === '' && !in_array($ids[7], $sent, true), $t7);
    $ok('...its step says so in plain words', strpos((string) $t7['next_step'], $R::PLACE . ': 6 tickets are worked at once, each start to finish, and all 6 places are held; it is ticket 1 of 1 in line; it starts by itself') === 0 && strpos((string) $t7['next_step'], 'move 4747') !== false, $t7['next_step']);
    $ok('...and it is never "waiting for …", so startReady picks it up again', strpos((string) $t7['next_step'], 'waiting for ') !== 0);
    foreach (array_slice(array_values($ids), 0, 6) as $id) $start($id);
    $ok('confirmed starts are Running and still six', $R::inFlight($pdo) === 6 && $task($ids[1])['status'] === 'Running', $R::inFlight($pdo));
    $R::startReady($pdo);
    $ok('the sweep does not start it while six run', $task($ids[7])['status'] === 'Queued' && (string) $task($ids[7])['call_id'] === '' && count($sent) === 6, [$task($ids[7]), $sent]);

    // 2. code's own checks are never held by the cap
    $c = $mk('Code settles it'); $adr = $add($c, 'ADR and duplicate check (Diagnose steps 1-2)');
    $R::onTask($pdo, $adr);
    $ok('with six running, the Diagnostic is still done by code at once', $task($adr)['status'] === 'Done' && count($sent) === 6, $task($adr));

    // 3. one finishes: on that event (its result), the 7th starts now, no sweep
    // #407 r4 (sq-decide-407d): the seven tickets' playbook Diagnostic stops (their subjects look alike), and its question now gets a decide task that waits
    // in line like any run, ticket 1's first in the queue's order (0184 §5's note of 2027-01-01; no_dead_ends.php tests it). This test is about its own
    // seven, so the decide tasks waiting or sent are set aside before a place frees.
    $aside = fn () => $pdo->exec("UPDATE support_tasks SET status = 'Withdrawn', call_id = '', next_step = 'Withdrawn: set aside by run_cap.php (no_dead_ends.php tests decide tasks)' WHERE action = 'decide' AND status IN ('Queued', 'Running')");
    $aside();
    $r = $R::applyResult($pdo, ['task' => $ids[1], 'outcome' => 'done', 'evidence' => 'Checked the decisions: it is set in 0184 §1.'], 'test');
    $ok('task 1 is Done', $task($ids[1])['status'] === 'Done', [$r, $task($ids[1])]);
    $ok('on that event the 7th is sent at once (R38)', in_array($ids[7], $sent, true) && (string) $task($ids[7])['call_id'] !== '' && strpos((string) $task($ids[7])['next_step'], $R::SENT) === 0, [$sent, $task($ids[7])]);
    $ok('...and six are under way again, never seven', $R::inFlight($pdo) === 6 && count($sent) === 7, $R::inFlight($pdo));
    $start($ids[7]);

    // 4. in line in the queue's order: Critical first, then the oldest
    $late = $mk('Routine, made first', 4); $crit = $mk('Critical, made later', 1);
    $l1 = $add($late, 'Find the answer (routine)'); $c1 = $add($crit, 'Find the answer (critical)');
    $R::onTask($pdo, $l1); $R::onTask($pdo, $c1);
    $ok('both wait in line while six run', $task($l1)['status'] === 'Queued' && $task($c1)['status'] === 'Queued' && (string) $task($l1)['call_id'] === '' && (string) $task($c1)['call_id'] === '' && count($sent) === 7, [$task($l1), $task($c1)]);
    $R::onCannot($pdo, $ids[2], 'it needs the live site', 'test');   // a stop: its one retry takes its own place back first (the stop rule)
    $ok('a stopped run that retries takes its place back (still six, nothing else started)', $R::inFlight($pdo) === 6 && count($sent) === 8 && end($sent) === $ids[2], [$sent, $R::inFlight($pdo)]);
    $start($ids[2]);
    $R::onCannot($pdo, $ids[2], 'it still needs the live site', 'test');   // its second stop: No-go with its question
    // sm-queue-six-tickets (#407 move 4747): its question's decide task runs on the ticket's own place (no_dead_ends.php tests it); set aside, the ticket has nothing to run and lets its place go
    $ok('its second stop keeps its ticket\'s place for the question\'s decide task (nothing else started)', $task($ids[2])['status'] === 'No-go' && $R::placesHeld($pdo) === 6 && !in_array($c1, $sent, true), [$task($ids[2])['status'], $sent]);
    $aside(); $R::parkIfIdle($pdo, $tk[2], 'test: its decide task set aside');
    $ok('its second stop frees the place: the Critical one starts first, the Routine one stays in line', $task($ids[2])['status'] === 'No-go' && in_array($c1, $sent, true) && !in_array($l1, $sent, true) && $R::inFlight($pdo) === 6, [$task($ids[2])['status'], $sent]);
    $ok('startReady reads the queue\'s order (the tickets holding a place first, sm-queue-six-tickets)', strpos($src, "ORDER BY k.run_place IS NULL, k.priority, k.tier DESC, k.due_at, k.id, t.id LIMIT \" . (int) \$limit)->fetchAll(PDO::FETCH_COLUMN);\n        \$n = 0;") !== false);
    $start($c1);

    // 5. R36: while the plan is out, a run the AI budget can't cover is held, not sent and not stopped
    $pdo->exec("UPDATE support_tasks SET status = 'Done', done_at = NOW() WHERE id IN (" . $ids[3] . ',' . $ids[4] . ")");   // two places free (done elsewhere)
    $pdo->exec('UPDATE support_tickets SET run_place = NULL WHERE id IN (' . $tk[3] . ',' . $tk[4] . ')');   // sm-queue-six-tickets: their tickets let their places go where they were done (a release inside that transaction: its walk is this test's freed)
    $was = UsageMeter::planOut($pdo);
    require_once $app . '/lib/SearchIndex.php';
    SearchIndex::setState($pdo, UsageMeter::PLAN_POOL, json_encode(['out' => true, 'until' => time() + 3600, 'why' => 'test: the plan is out']));
    BatchRun::hold($pdo, time() + 3600, 'test: You have reached your specified API usage limits');   // the Batch lane's own hold: its month is spent
    $sentBefore = count($sent);
    $R::freed($pdo);
    $tl = $task($l1);
    $ok('the plan out and the budget spent: the next in line is held (R36), not sent and not stopped', $tl['status'] === 'Queued' && (string) $tl['call_id'] === '' && strpos((string) $tl['next_step'], $R::AI_HELD . ': the Claude plan is out and the Batch lane is held until') === 0 && count($sent) === $sentBefore, [$tl, $sent]);
    $pdo->prepare('DELETE FROM search_index_state WHERE k = ?')->execute([BatchRun::HOLD]);
    SearchIndex::setState($pdo, UsageMeter::PLAN_POOL, json_encode(['out' => false]));
    $R::freed($pdo);
    $ok('the plan back: the next event fills the two free places, in the queue\'s order, and no more', count($sent) === $sentBefore + 2 && $R::placesHeld($pdo) === 6, [$sent, $R::placesHeld($pdo)]);

    // 5b. Release & QA (move 1413): while paused with a list, codeReady never picks a test ticket's task again (it starts nothing there)
    $put(['why' => 'test pause', 'since' => '2026-12-23T15:40:00Z', 'allow' => [$tk[1]], 'together' => true]);
    $tt = $mk('A test ticket'); $tadr = $add($tt, 'ADR and duplicate check (Diagnose steps 1-2)');
    if (!SupportIntake::hasTest($pdo)) $pdo->exec('ALTER TABLE support_tickets ADD COLUMN is_test TINYINT NOT NULL DEFAULT 0');   // as live's
    $hasTest = SupportIntake::hasTest($pdo);
    if ($hasTest) { $pdo->exec("UPDATE support_tickets SET is_test = 1 WHERE id = $tt"); $ok('codeReady skips a test ticket\'s task', $R::codeReady($pdo) === 0 && $task($tadr)['status'] === 'Queued', $task($tadr)); }
    else $ok('codeReady skips test tickets (no is_test column here: checked in its code)', strpos($src, "self::testCol(\$pdo) ? ' AND k.is_test = 0' : ''") !== false);
    $pdo->exec("UPDATE support_tasks SET status = 'Withdrawn' WHERE id = $tadr");
    $put(['off' => true, 'why' => 'x']);

    // 6. a full stop still holds everything, and its event starts nothing
    $put(['why' => 'test full stop', 'since' => '2026-12-23T15:40:00Z']);
    $f = $mk('Under a full stop'); $f1 = $add($f, 'Find the answer under a full stop');
    $pdo->exec("UPDATE support_tasks SET status = 'Done', done_at = NOW() WHERE id = " . $ids[5]); $pdo->exec('UPDATE support_tickets SET run_place = NULL WHERE id = ' . $tk[5]);
    $sentBefore = count($sent);
    $R::onTask($pdo, $f1); $R::freed($pdo);
    $ok('a full stop: nothing starts, the task waits with the pause\'s reason', count($sent) === $sentBefore && $task($f1)['status'] === 'Queued' && strpos((string) $task($f1)['next_step'], 'Queued: the support queue is paused: test full stop.') === 0, [$task($f1), $sent]);
    $put(['off' => true, 'why' => 'test full stop', 'since' => '2026-12-23T15:40:00Z']);
    $aside(); $R::freed($pdo);
    $ok('turned off again: its event starts it in its place', in_array($f1, $sent, true), $sent);
} catch (Throwable $x) { $ok('no exception', false, $x->getMessage() . ' @' . $x->getFile() . ':' . $x->getLine()); }
finally {
    if ($kept !== null) file_put_contents($pf, $kept); else @unlink($pf);
    try { if (!$hadState) $pdo->exec('DROP TABLE IF EXISTS search_index_state'); else $pdo->exec("DELETE FROM search_index_state WHERE k IN ('" . UsageMeter::PLAN_POOL . "', '" . BatchRun::HOLD . "')"); } catch (Throwable $x) { /* the next test's own setup */ }
}
echo ($fails ? "$fails of $n FAILED" : "all $n passed") . "\n";
exit($fails ? 1 : 0);
