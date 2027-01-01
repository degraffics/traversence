<?php
// #567 sm-diagnosing-late-priority (the CTO's Tier IV ruling, support move 3465; Jason's #399 ruling, move 1398: "run session work on any ticket in
// queue order, at most 6 at once"; 0184 §5's note of 2027-01-01, condition 4 of move 1961: an import's clock starts when its Diagnostic stops).
// An import whose Diagnostic stopped before SupportRun::block called ran() (or by a path that never did, the decide backlog's sweep) kept
// capacity_wait = 1, which the clock skips, so the clock's lateness raise never reached it and its next task waited behind newer work. Here:
//   (1) a stopped Diagnosing task older than a new task goes ahead of it, by the clock's own raise (priority one level, never the tier);
//   (2) the cap of 6 is never exceeded;
//   (3) nothing else in queue order changes: an import still waiting for its first runner keeps its capacity wait, a stop younger than its time
//       allowed isn't raised, the clock's line doesn't move the time allowed, it is safe twice, and the order and the cap are as they were.
// Real SupportQueue/SupportRun on MariaDB. Writes and puts back the copy's pause file: run it on a copy of the site, never the live folder.
//   MYSQL_TEST_DSN=… php late_priority.php <site root copy>/app
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/');
if (!is_file($app . '/lib/SupportRun.php')) { fwrite(STDERR, "usage: php late_priority.php <site root copy>/app\n"); exit(2); }
require_once __DIR__ . '/../test-db.php';
$dsn = getenv('MYSQL_TEST_DSN') ?: ''; if ($dsn === '') { fwrite(STDERR, "set MYSQL_TEST_DSN\n"); exit(2); }
putenv('TV_TEST=1');
require_once $app . '/lib/SupportIntake.php'; require_once $app . '/lib/SupportRun.php';
$pdo = new PDO($dsn, getenv('MYSQL_TEST_USER') ?: 'root', getenv('MYSQL_TEST_PASS') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
foreach (['support_tickets', 'support_ticket_seq', 'support_tasks', 'support_thread', 'support_ticket_links', 'support_moves_applied', 'site_release_settings'] as $t) $pdo->exec('DROP TABLE IF EXISTS ' . $t);
SupportQueue::reset();
$fails = 0; $n = 0;
$ok = function (string $name, bool $c, $got = null) use (&$fails, &$n) { $n++; echo ($c ? 'PASS ' : 'FAIL ') . $name . (!$c && $got !== null ? ' — ' . mb_substr(json_encode($got, JSON_UNESCAPED_UNICODE), 0, 500) : '') . "\n"; if (!$c) $fails++; };
$S = 'SupportQueue'; $R = 'SupportRun';
if (!method_exists($S, 'stoppedClocks')) echo "NOTE SupportQueue::stoppedClocks is not in this copy (the live code before #567): the clock's own run stands for it\n";
$pf = $app . '/data/support-paused.json'; $kept = is_file($pf) ? (string) file_get_contents($pf) : null;
$sent = []; $R::$sender = function (string $ev, array $p) use (&$sent) { $sent[] = (int) ($p['task'] ?? 0); return ''; };
$R::$runnerState = fn (string $f) => 'active';
$S::$adrSeam = function (array $t) { if (in_array((string) $t['subject'], ['Orchard gate report', 'Quarry wall report'], true)) throw new RuntimeException('the check stopped in this test'); return ['answer' => 'open', 'line' => 'nothing set for this', 'by' => 'test', 'src' => []]; };   // the stopped imports' ADR check can't be made: No-go
$area = $S::areas()[0];
$mk = function (string $subject, int $priority, int $tier = 1) use ($pdo, $S, $area) { $id = $S::open($pdo, ['channel' => 'Agent', 'category' => 'Question', 'area' => $area, 'subject' => $subject, 'request' => 'Please look at ' . $subject . '.', 'sent_by' => 'Session', 'priority' => $priority, 'tier' => $tier], 'Code'); $pdo->exec("UPDATE support_tickets SET visibility = 'staff' WHERE id = " . (int) $id); return $id; };
$task = fn (int $id) => $pdo->query("SELECT * FROM support_tasks WHERE id = $id")->fetch(PDO::FETCH_ASSOC);
$tk = fn (int $id) => $pdo->query("SELECT * FROM support_tickets WHERE id = $id")->fetch(PDO::FETCH_ASSOC);
$add = function (int $k, string $what, string $action = 'diagnose') use ($pdo, $S, &$sent) { $was = $sent; $S::$follow = false; $id = $S::addTask($pdo, $k, $what, $action, 'Project Manager', 'Code'); $S::$follow = true; $sent = $was; $pdo->exec("UPDATE support_tasks SET status = 'Queued', call_id = '', next_step = '', done_at = NULL, evidence = NULL WHERE id = $id"); return $id; };
$start = function (int $id) use ($pdo, $R, $task) { $t = $task($id); if ($t['status'] === 'Queued' && (string) $t['call_id'] !== '') $R::onStarted($pdo, ['task' => $id, 'call' => $t['call_id'], 'run' => 'r' . $id], 'test'); };
$maxSeen = 0; $cap = function () use ($pdo, $R, &$maxSeen) { $f = $R::inFlight($pdo); $maxSeen = max($maxSeen, $f); return $f; };
// an import whose Diagnostic stopped by the real path (No-go, its one retry, its question and its decide task in line), then as the imports stopped
// before #407 r4 are on live: capacity_wait = 1 (no ran() on the block path then), the ticket $mins old and its last activity $last minutes ago
$stopped = function (string $subject, int $mins, int $last) use ($pdo, $mk, $add, $R, $task) {
    $k = $mk($subject, 4, 1); $pdo->exec("UPDATE support_tickets SET status = 'Diagnosing' WHERE id = $k");   // picked up, as live's imports are
    $d = $add($k, 'ADR and duplicate check (Diagnose steps 1-2)'); $R::onTask($pdo, $d);
    $dec = (int) $pdo->query("SELECT id FROM support_tasks WHERE ticket_id = $k AND action = 'decide' ORDER BY id LIMIT 1")->fetchColumn();
    $old = gmdate('Y-m-d H:i:s', time() - $mins * 60); $at = gmdate('Y-m-d H:i:s', time() - $last * 60);
    $pdo->exec("UPDATE support_tickets SET status_at = '$old', capacity_wait = 1 WHERE id = $k");
    $pdo->exec("UPDATE support_thread SET at = '$at' WHERE ticket_id = $k");
    $pdo->exec("UPDATE support_tasks SET done_at = '$at' WHERE ticket_id = $k AND done_at IS NOT NULL");
    return [$k, $d, $dec];
};
$order = fn () => array_map('intval', $pdo->query("SELECT t.id FROM support_tasks t JOIN support_tickets k ON k.id = t.ticket_id WHERE t.status = 'Queued' AND t.call_id = '' AND t.next_step NOT LIKE 'waiting for %' AND k.status <> 'Closed' AND k.merged_into IS NULL ORDER BY k.priority, k.tier DESC, k.due_at, k.id, t.id")->fetchAll(PDO::FETCH_COLUMN));   // startReady's order, as it reads it
$q = fn (string $sql) => $pdo->query($sql)->fetchColumn();
$srcQ = (string) file_get_contents($app . '/lib/SupportQueue.php'); $srcR = (string) file_get_contents($app . '/lib/SupportRun.php');

try {
    @mkdir(dirname($pf), 0777, true); file_put_contents($pf, json_encode(['off' => true, 'off_why' => 'move 1398', 'why' => 'test', 'allow' => []]));
    $ok('the pause is off and the cap is one number, 6 (move 1398)', $R::pause($pdo) === null && $R::RUN_CAP === 6);

    // six places, full: six newer Routine tickets' sessions under way
    $run = [];
    $words = [1 => 'Lantern wiring', 'Kettle spout', 'Violin case', 'Garden hose', 'Bicycle chain', 'Window latch'];   // unlike subjects: no duplicate check stops them
    for ($i = 1; $i <= 6; $i++) { $k = $mk($words[$i], 4); $run[$i] = $add($k, 'Find the answer in what is set ' . $i); $R::onTask($pdo, $run[$i]); $start($run[$i]); }
    $ok('six run, the places are full', $cap() === 6 && count($sent) === 6, [$R::inFlight($pdo), $sent]);

    // A: the old import whose Diagnostic stopped three days ago, its decide task in line (Routine, tier I)
    [$a, $aDiag, $aNext] = $stopped('Orchard gate report', 4320, 4320);
    // B: a newer ticket's task (Routine too, but tier II: first in the queue's order by tier, as the newer machinery tickets are)
    $b = $mk('Harbour crane alarm', 4, 2); $bNext = $add($b, 'Find the answer (B)'); $R::onTask($pdo, $bNext);
    // C: an import still waiting for its first runner (no stopped Diagnostic): a capacity wait, no failure (0183 §4.5)
    $c = $mk('Meadow fence import', 4, 1); $cNext = $add($c, 'Find the answer (C)'); $R::onTask($pdo, $cNext);
    $old = gmdate('Y-m-d H:i:s', time() - 4320 * 60); $pdo->exec("UPDATE support_tickets SET status = 'Diagnosing', status_at = '$old', capacity_wait = 1 WHERE id = $c"); $pdo->exec("UPDATE support_thread SET at = '$old' WHERE ticket_id = $c");
    // E: an import three days old whose Diagnostic stopped ten minutes ago (its time allowed, 1440 minutes at Routine, has not passed since the stop)
    [$e, $eDiag, $eNext] = $stopped('Quarry wall report', 4320, 10);
    $ok('A, B, C and E wait in line (no call), nothing more is sent, still six', $task($aNext)['call_id'] === '' && $task($bNext)['call_id'] === '' && $task($cNext)['call_id'] === '' && $task($eNext)['call_id'] === '' && count($sent) === 6 && $cap() === 6, [$sent]);
    $ok('before the clock: A, C and E carry capacity_wait = 1; A\'s and E\'s Diagnostics are stopped, each with its decide task in line', (int) $tk($a)['capacity_wait'] === 1 && (int) $tk($c)['capacity_wait'] === 1 && (int) $tk($e)['capacity_wait'] === 1 && $task($aDiag)['status'] === 'No-go' && $task($eDiag)['status'] === 'No-go' && $aNext > 0 && $eNext > 0 && $tk($a)['status'] === 'Diagnosing', [$tk($a), $task($aDiag), $aNext]);
    $o = $order();
    $ok('before the clock: the newer task B is ahead of the old stopped one A in the queue\'s order (the fault)', array_search($bNext, $o, true) < array_search($aNext, $o, true), $o);
    $lastA = $S::lastActivity($pdo, $tk($a)); $lastE = $S::lastActivity($pdo, $tk($e));

    // the clock runs (Scheduler job support_tick): first the start of the stopped imports' clocks, on its own, then the whole run
    $started = method_exists($S, 'stoppedClocks') ? $S::stoppedClocks($pdo) : 0;
    $ok('(1) the stopped imports\' clocks start: A\'s and E\'s, not C\'s (2)', $started === 2, $started);
    $ok('(1) the clock\'s own line does not move their time allowed: it still counts from the stop (lastActivity leaves the clock out)', $S::lastActivity($pdo, $tk($a)) === $lastA && $S::lastActivity($pdo, $tk($e)) === $lastE, [$lastA, $S::lastActivity($pdo, $tk($a))]);
    $r = $S::tick($pdo);
    $ok('the clock ran without errors', !$r['errors'], $r['errors']);
    $ak = $tk($a);
    $ok('(1) A\'s clock started at its stop: capacity_wait = 0, with the clock\'s own line', (int) $ak['capacity_wait'] === 0 && (int) $q("SELECT COUNT(*) FROM support_thread WHERE ticket_id = $a AND agent = 'the clock' AND evidence LIKE '%\"clock\":\"stopped_start\"%'") === 1, $ak);
    $ok('(1) its time allowed had passed since the stop, so the clock raised it: priority Routine → Due, the tier stays I (never the tier, #2328)', (int) $ak['priority'] === 3 && (int) $ak['tier'] === 1 && $ak['status'] === 'Escalated', [$ak['priority'], $ak['tier'], $ak['status']]);
    $ok('(1) ...by the clock\'s one raise line (time_exceeded), once', (int) $q("SELECT COUNT(*) FROM support_thread WHERE ticket_id = $a AND body LIKE " . $pdo->quote($S::EVENT_WORDS['time_exceeded'] . '%')) === 1);
    $aNow = (int) $q("SELECT id FROM support_tasks WHERE ticket_id = $a AND status = 'Queued' AND call_id = '' ORDER BY id LIMIT 1");   // its next task now (the decide task, or what the escalation's answer made of it)
    $o = $order();
    $ok('(1) A still has its next task in line, no call', $aNow > 0, $q("SELECT GROUP_CONCAT(CONCAT(id, ' ', status) SEPARATOR ', ') FROM support_tasks WHERE ticket_id = $a"));
    $aNext = $aNow;
    $one = method_exists($R, 'placesHeld');   // sm-queue-six-tickets (#407 move 4747): the places are tickets (below)
    $ok('(1) now the old stopped task A is ahead of the newer task B in the queue\'s order', array_search($aNext, $o, true) < array_search($bNext, $o, true), $o);
    $ok('(2) the clock sent nothing and the places stay six', count($sent) === 6 && $cap() === 6, [$sent, $R::inFlight($pdo)]);

    // a place frees: on that event (R38) the first in the queue's order is taken first: A's, not B's
    // sm-queue-six-tickets (#407 move 4747 §1-§3): the places are tickets, held start to finish: a holder's run ending starts its own next task, and a
    // place frees when its ticket lets go (Resolved, Closed, Escalated, Pending, merged, or nothing left to run). So here a holder is Resolved (the
    // committed move's after(), as run_place.php's $resolve); before it, its run's end, and still six, nothing of A, B, C or E sent
    $resolve = function (int $tid) use ($pdo, $S, $task) { $k = (int) $task($tid)['ticket_id']; $no = (string) $S::ticket($pdo, $k)['ticket_no']; $pdo->exec("UPDATE support_tasks SET status = 'Done', done_at = NOW() WHERE ticket_id = $k AND status IN ('Queued', 'Running')"); $pdo->exec("UPDATE support_tickets SET status = 'Resolved' WHERE id = $k"); $S::after($pdo, ['ok' => true, 'from' => 'Verifying', 'to' => 'Resolved', 'line' => '', 'no' => $no, 'id' => $k, 'event' => 'verify_pass'], 'test'); };
    if ($one) {
        // the raise made A Escalated, which lets no place be held: it is in line again for its "Answer the escalation" task (move 4929), which the
        // clock's own watchdog makes; that task, Due, is first in line, ahead of B (A's decide task waits for it on A's place, one at a time)
        $R::watchdog($pdo); $aNext = (int) $q("SELECT id FROM support_tasks WHERE ticket_id = $a AND status = 'Queued' AND call_id = '' AND task LIKE 'Answer the escalation%' ORDER BY id LIMIT 1"); $aDecide = $aNow;
        $ok('(1) the raise made A Escalated: the watchdog\'s "Answer the escalation" task is A\'s in line, and A is first in line', $aNext > 0 && $R::nextInLine($pdo) === $a, [$aNext, $R::nextInLine($pdo)]);
        $R::applyResult($pdo, ['task' => $run[1], 'outcome' => 'done', 'evidence' => 'Checked the decisions: it is set in 0184 §1.'], 'test'); $ok('(1) a holder\'s run ends: its own next task may run, no place frees, A, B, C and E still wait', !in_array($aNext, $sent, true) && !in_array($bNext, $sent, true) && $R::placesHeld($pdo) === 6, [$sent, $R::placesHeld($pdo)]); $resolve($run[1]); }
    else $R::applyResult($pdo, ['task' => $run[1], 'outcome' => 'done', 'evidence' => 'Checked the decisions: it is set in 0184 §1.'], 'test');
    $aT = $task($aNext);
    $ok('(1) a place frees: A\'s task is taken first, ahead of the newer B (sent, or answered by code at $0 with no place)', in_array($aNext, $sent, true) || $aT['status'] === 'Done', [$aT['status'], $aT['next_step'], $sent]);
    $aThen = (int) $q("SELECT id FROM support_tasks WHERE ticket_id = $a AND status = 'Queued' AND call_id = '' ORDER BY id LIMIT 1");
    if ($one) $ok('(1) A holds the freed place; its decide task waits for its answer on that place (one paid task at a time)', $R::placesHeld($pdo) === 6 && $tk($a)['run_place'] !== null && ($aThen === 0 || ($aThen === $aDecide && strpos((string) $task($aThen)['next_step'], 'Queued: waits for its ticket\'s task #' . $aNext) === 0)), [$tk($a)['run_place'], $aThen, $aThen ? $task($aThen)['next_step'] : '']);   // what A's answer made next (the escalation's one question, Due)
    $o = $order();
    $ok('(1) ...and what A waits on next is first in the queue\'s order, ahead of every Routine task', $aThen === 0 || ($o[0] ?? 0) === $aThen, [$aThen, $o]);
    $ok('(2) six run again, never seven', $cap() === 6, $R::inFlight($pdo));
    if ($one) $resolve($run[2]); else $R::applyResult($pdo, ['task' => $run[2], 'outcome' => 'done', 'evidence' => 'Checked the decisions: it is set in 0184 §1.'], 'test');
    $ok($one ? '(1) the next free place goes to B, ahead of C and E (Routine); A\'s next task runs on A\'s own place once its answer ends' : '(1) the next free place goes to A\'s next task, ahead of C and E (Routine)', ($one || $aThen === 0 || in_array($aThen, $sent, true)) && !in_array($cNext, $sent, true) && !in_array($eNext, $sent, true), $sent);
    $ok('(2) ...six, never seven', $cap() === 6, $R::inFlight($pdo));
    $ok('(3) among the rest the order is as before: B (tier II) goes before C and E (tier I, the same priority)', in_array($bNext, $sent, true) && !in_array($cNext, $sent, true) && !in_array($eNext, $sent, true), $sent);

    // (3) nothing else changes
    $ck = $tk($c); $ek = $tk($e);
    $ok('(3) C, still waiting for its first runner, keeps its capacity wait and is not raised (a capacity wait is no failure)', (int) $ck['capacity_wait'] === 1 && (int) $ck['priority'] === 4 && $ck['status'] === 'Diagnosing', $ck);
    $ok('(3) E\'s clock started at its stop, but its time allowed has not passed since: not raised, still Diagnosing, Routine', (int) $ek['capacity_wait'] === 0 && (int) $ek['priority'] === 4 && $ek['status'] === 'Diagnosing' && $S::lastActivity($pdo, $ek) === $lastE, [$ek, $lastE]);
    $ok('(3) safe twice: another run starts no clock and writes no line', method_exists($S, 'stoppedClocks') && $S::stoppedClocks($pdo) === 0 && (int) $q("SELECT COUNT(*) FROM support_thread WHERE evidence LIKE '%\"clock\":\"stopped_start\"%'") === 2);
    $r2 = $S::tick($pdo);
    $ok('(3) the next clock run raises nothing more (Due\'s window counts from the raise\'s own period, as before)', !$r2['errors'] && (int) $tk($a)['priority'] === 3 && (int) $tk($e)['priority'] === 4 && (int) $tk($c)['priority'] === 4, [$r2['errors'], $tk($a)['priority']]);
    $ok('(3) the queue\'s order is as it was (startReady: priority, tier, soonest due, oldest)', strpos($srcR, ($one ? "ORDER BY k.run_place IS NULL, " : "ORDER BY ") . "k.priority, k.tier DESC, k.due_at, k.id, t.id LIMIT \" . (int) \$limit)->fetchAll(PDO::FETCH_COLUMN);\n        \$n = 0;") !== false);   // sm-queue-six-tickets: the holders' next tasks first, then the queue's order as before
    $ok('(3) the clock still waits for an import\'s first runner (capacity_wait) and raises the priority, never the tier', strpos($srcQ, "if ((int) \$t['capacity_wait'] === 1) continue;") !== false && strpos($srcQ, "if ((int) \$r['priority'] > 1) \$set['priority'] = (int) \$r['priority'] - 1;") !== false);
    $ok('(3) no share of the places is reserved: one cap, RUN_CAP, and the one door counts every run alike', $R::RUN_CAP === 6 && strpos($srcR, 'private static function cap(): int { return self::$capSeam ?? self::RUN_CAP; }') !== false && ($one ? substr_count($srcR, 'if ($held >= self::cap()) {') === 1 && strpos($srcR, "if (\$untilFull && !\$holders && self::placesHeld(\$pdo) >= self::cap()) break;") !== false : substr_count($srcR, "if (\$lock === '0' || \$n >= self::cap()) {") === 1));   // sm-queue-six-tickets: the one door counts every ticket alike (placesHeld)
    $ok('(2) the places never went past six in this test', $maxSeen === 6, $maxSeen);
} catch (Throwable $x) { $ok('no exception', false, $x->getMessage() . ' @' . $x->getFile() . ':' . $x->getLine()); }
finally { if ($kept !== null) file_put_contents($pf, $kept); else @unlink($pf); }
echo ($fails ? "$fails of $n FAILED" : "all $n passed") . "\n";
exit($fails ? 1 : 0);
