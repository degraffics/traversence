<?php
// sm-queue-six-tickets (support #644; #407: the CTO's rulings, moves 4747, 4750 and 4758; Jason's direction, move 4735: "6 tickets at a time should
// allow for those tickets to be processed completely start to finish and as one is completed the next is pickup by the queue"). The places are
// TICKETS: a ticket takes one of SupportRun::RUN_CAP's places at its first paid start (inPlace, after the AI cap) and keeps it until it is
// Resolved, Closed, Escalated, Pending or merged, or has nothing to run; its tasks run one at a time; a freed place goes, on its event, to the next
// ticket in the queue's order (freed's walk, nextInLine); a system Alert needs none. The design: handoffs/sm-queue-six-tickets-B.md (revision 2).
// Real SupportQueue/SupportRun on MariaDB, the run_cap.php harness. Writes and puts back the copy's pause file: run it on a copy of the site.
//   MYSQL_TEST_DSN=… php run_place.php <site root copy>/app
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/');
if (!is_file($app . '/lib/SupportRun.php')) { fwrite(STDERR, "usage: php run_place.php <site root copy>/app\n"); exit(2); }
require_once __DIR__ . '/../test-db.php';
$dsn = getenv('MYSQL_TEST_DSN') ?: ''; if ($dsn === '') { fwrite(STDERR, "set MYSQL_TEST_DSN\n"); exit(2); }
putenv('TV_TEST=1');
require_once $app . '/lib/SupportIntake.php'; require_once $app . '/lib/SupportRun.php'; require_once $app . '/lib/UsageMeter.php'; require_once $app . '/lib/BatchRun.php';
$user = getenv('MYSQL_TEST_USER') ?: 'root'; $pass = getenv('MYSQL_TEST_PASS') ?: '';
$pdo = new PDO($dsn, $user, $pass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
foreach (['support_tickets', 'support_ticket_seq', 'support_tasks', 'support_thread', 'support_ticket_links', 'support_moves_applied', 'site_release_settings', 'ai_batches'] as $t) $pdo->exec('DROP TABLE IF EXISTS ' . $t);
$pdo->exec('CREATE TABLE ai_batches (id INT AUTO_INCREMENT PRIMARY KEY, ticket INT NOT NULL DEFAULT 0, name VARCHAR(120) NOT NULL DEFAULT \'\', jobs_path VARCHAR(255) NOT NULL, jobs TEXT NULL, batch_id VARCHAR(120) NOT NULL DEFAULT \'\', status VARCHAR(20) NOT NULL,
  est_micros BIGINT NOT NULL DEFAULT 0, max_micros BIGINT NOT NULL DEFAULT 0, cost_micros BIGINT NULL, by_who VARCHAR(80) NOT NULL DEFAULT \'\', tries INT NOT NULL DEFAULT 0, next_at DATETIME NULL, error TEXT NULL, created_at DATETIME NOT NULL, done_at DATETIME NULL)');   // the Batch ledger, as build_place.php makes it
SupportQueue::reset();
$hadState = (bool) $pdo->query("SHOW TABLES LIKE 'search_index_state'")->fetchColumn();
if (!$hadState) $pdo->exec('CREATE TABLE search_index_state (k VARCHAR(80) NOT NULL PRIMARY KEY, v VARCHAR(200) NOT NULL, v_long MEDIUMTEXT NULL)');
$fails = 0; $n = 0;
$ok = function (string $name, bool $c, $got = null) use (&$fails, &$n) { $n++; echo ($c ? 'PASS ' : 'FAIL ') . $name . (!$c && $got !== null ? ' — ' . mb_substr(json_encode($got, JSON_UNESCAPED_UNICODE), 0, 500) : '') . "\n"; if (!$c) $fails++; };
$S = 'SupportQueue'; $R = 'SupportRun';
$pf = $app . '/data/support-paused.json'; $kept = is_file($pf) ? (string) file_get_contents($pf) : null;
@mkdir(dirname($pf), 0777, true); file_put_contents($pf, json_encode(['off' => true, 'off_why' => 'move 1398', 'allow' => []]));
// the sender: each task sent, and whether its ticket held a place at that moment (an Alert's needs none)
$sent = []; $heldAtSend = [];
$R::$sender = function (string $ev, array $p) use (&$sent, &$heldAtSend, $pdo) { $id = (int) ($p['task'] ?? 0); $sent[] = $id; $q = $pdo->prepare('SELECT run_place FROM support_tickets WHERE id = ?'); $q->execute([(int) ($p['ticket'] ?? 0)]); $heldAtSend[$id] = $q->fetchColumn() !== null; return ''; };
$R::$runnerState = fn (string $f) => 'active';
$S::$adrSeam = fn (array $t) => ['answer' => 'open', 'line' => 'nothing set for this', 'by' => 'test', 'src' => []];
$area = $S::areas()[0];
$words = ['amber', 'basalt', 'cedar', 'delta', 'ember', 'fjord', 'granite', 'harbor', 'indigo', 'juniper', 'kelp', 'lagoon', 'mesa', 'nectar', 'obsidian', 'prairie', 'quartz', 'reef', 'sierra', 'tundra'];
$seq = 0;
// a ticket of this test's own, worked only by its own tasks: its first steps (made at intake) are set aside, it is Resolving and holds no place
$mk = function (int $priority = 3, string $vis = 'staff', string $cat = 'Question', string $ch = 'Agent') use ($pdo, $S, $area, $words, &$seq, &$sent) {
    $seq++; $was = $sent;
    $id = $S::open($pdo, ['channel' => $ch, 'category' => $cat, 'area' => $area, 'subject' => ucfirst($words[$seq % 20]) . ' ' . $words[($seq * 7) % 20] . ' number ' . $seq . ' ' . md5((string) $seq), 'request' => 'Please look at ' . $seq . '.', 'sent_by' => 'Session', 'priority' => $priority, 'tier' => 1], 'Code');
    $pdo->exec("UPDATE support_tasks SET status = 'Withdrawn', call_id = '', next_step = 'Withdrawn: set aside by run_place.php' WHERE ticket_id = " . (int) $id . " AND status IN ('Queued', 'Running', 'No-go')");
    $pdo->prepare("UPDATE support_tickets SET visibility = ?, status = 'Resolving', run_place = NULL WHERE id = ?")->execute([$vis, (int) $id]);
    $sent = $was; return (int) $id;
};
$paid = function (int $tk, string $what = '', string $action = 'diagnose') use ($pdo) {
    static $k = 0; $k++;
    $pdo->prepare("INSERT INTO support_tasks (ticket_id, at, task, action, agent, status) VALUES (?, UTC_TIMESTAMP(), ?, ?, 'Project Manager', 'Queued')")->execute([$tk, $what !== '' ? $what : 'Find the answer in what is set, part ' . $k, $action]);
    return (int) $pdo->lastInsertId();
};
$task = fn (int $id) => $pdo->query("SELECT * FROM support_tasks WHERE id = $id")->fetch(PDO::FETCH_ASSOC);
$place = fn (int $tk) => $pdo->query("SELECT run_place FROM support_tickets WHERE id = $tk")->fetchColumn();
$lines = fn (int $tk, string $like) => (int) $pdo->query("SELECT COUNT(*) FROM support_thread WHERE ticket_id = $tk AND body LIKE " . $pdo->quote($like))->fetchColumn();
$start = function (int $id) use ($pdo, $R, $task) { $t = $task($id); if ($t['status'] === 'Queued' && (string) $t['call_id'] !== '') $R::onStarted($pdo, ['task' => $id, 'call' => $t['call_id'], 'run' => 'r' . $id], 'test'); };
$done = fn (int $id) => $R::applyResult($pdo, ['task' => $id, 'outcome' => 'done', 'evidence' => 'Checked: it is set (test ' . $id . ').'], 'test');
$isSent = function (int $id) use (&$sent) { return in_array($id, $sent, true); };
// clear the board between cases: every test ticket closed, nothing held
$clear = function () use ($pdo, &$sent, &$heldAtSend) { $pdo->exec("UPDATE support_tasks SET status = 'Withdrawn', call_id = '' WHERE status IN ('Queued', 'Running', 'No-go')"); $pdo->exec("UPDATE support_tickets SET status = 'Closed', run_place = NULL WHERE status <> 'Closed'"); $sent = []; $heldAtSend = []; };
// a move to Resolved as a committed move leaves it (its status, then after(): the hook every committed move runs; verify_pass's own checks are other tests')
$resolve = function (int $k) use ($pdo, $S) { $no = (string) $S::ticket($pdo, $k)['ticket_no']; $pdo->exec("UPDATE support_tasks SET status = 'Done' WHERE ticket_id = $k AND status IN ('Queued', 'Running')"); $pdo->exec("UPDATE support_tickets SET status = 'Resolved' WHERE id = $k"); $S::after($pdo, ['ok' => true, 'from' => 'Verifying', 'to' => 'Resolved', 'line' => '', 'no' => $no, 'id' => $k, 'event' => 'verify_pass'], 'test'); };
$noSweep = function () use ($R) { if (!property_exists($R, 'sweepSeam')) throw new RuntimeException('no sweep seam: this is the build before the ticket-held place'); $R::$sweepSeam = function () { throw new RuntimeException('sweep called'); }; };
// a holder: a ticket holding a place with one task sent and started (Running)
$holder = function (int $priority = 3) use ($mk, $paid, $R, $pdo, $start) { $k = $mk($priority); $t = $paid($k); $R::onTask($pdo, $t); $start($t); return [$k, $t]; };
SupportQueue::ensure($pdo); $S::$follow = false;   // one engine move at a time: each case makes its own tasks (the status's playbook steps are other tests')

try {
    $ok('the cap is 6 places', $R::RUN_CAP === 6);

    // (a) 6 tickets x a 3-task paid chain, start to finish: never more than 6 places; each task sent while its ticket held its place
    $noSweep();
    $tk = []; $ch = [];
    for ($i = 1; $i <= 6; $i++) { $tk[$i] = $mk(3); for ($j = 1; $j <= 3; $j++) $ch[$i][$j] = $paid($tk[$i]); }
    // (b) a 7th ticket: its Diagnostic done by code, its paid task waits in line
    $S::$follow = true; $seven = $S::open($pdo, ['channel' => 'Agent', 'category' => 'Question', 'area' => $area, 'subject' => 'Zephyr unrelated wording seven ' . md5('seven'), 'request' => 'Seven.', 'sent_by' => 'Session', 'priority' => 3, 'tier' => 1], 'Code');
    $pdo->exec("UPDATE support_tickets SET visibility = 'staff' WHERE id = $seven"); if ((string) $S::ticket($pdo, $seven)['status'] === 'Incoming') $S::apply($pdo, $seven, 'picked_up', ['owner' => 'Project Manager'], 'test'); $S::$follow = false;
    $R::freed($pdo);
    $max = $R::placesHeld($pdo); $steps = 0;
    $ok('(a) the walk fills the 6 places, one ticket each, each ticket\'s first task sent', $max === 6 && $sent === array_map(fn ($i) => $ch[$i][1], range(1, 6)), [$max, $sent]);
    $ok('(a) ...and each says so on its thread', $lines($tk[1], 'Holds one of the 6 places: its tasks run one at a time until it is Resolved, Closed, Escalated or Pending%') === 1);
    $ok('(a) a holder\'s second task waits for its first (one paid task at a time)', strpos((string) $task($ch[1][2])['next_step'], "Queued: waits for its ticket's task #" . $ch[1][1]) === 0, $task($ch[1][2]));
    $diag = $pdo->query("SELECT * FROM support_tasks WHERE ticket_id = $seven AND task LIKE 'ADR%' ORDER BY id LIMIT 1")->fetch(PDO::FETCH_ASSOC);
    $k7 = $S::ticket($pdo, $seven);
    $p7 = $paid($seven, 'Answer the seventh'); $R::onTask($pdo, $p7);
    $ok('(b) the 7th ticket: its Diagnostic is done by code, and it is Diagnosing', $diag && $diag['status'] === 'Done' && (string) $k7['status'] === 'Diagnosing', [$diag, $k7['status'] ?? null]);
    $ok('(b) ...its paid task waits in line (PLACE, ticket 1 of 1), not sent, no place', $task($p7)['status'] === 'Queued' && strpos((string) $task($p7)['next_step'], $R::PLACE . ': 6 tickets are worked at once, each start to finish, and all 6 places are held; it is ticket 1 of 1 in line') === 0 && !$isSent($p7) && $place($seven) === null, $task($p7));
    for ($j = 1; $j <= 3; $j++) for ($i = 1; $i <= 6; $i++) {
        $start($ch[$i][$j]); $done($ch[$i][$j]); $steps++;
        $max = max($max, $R::placesHeld($pdo));
        if ($j < 3 && !$isSent($ch[$i][$j + 1])) $ok('(a) ticket ' . $i . '\'s task ' . ($j + 1) . ' is sent on its first\'s result', false, $task($ch[$i][$j + 1]));
    }
    $all = true; foreach ($ch as $c) foreach ($c as $id) if (empty($heldAtSend[$id])) $all = false;
    $ok('(a) 18 results later: never more than 6 places, and every task was sent while its ticket held its place', $max <= 6 && $steps === 18 && $all, [$max, $heldAtSend]);
    $ok('(a) ...each ticket let its place go when nothing of it was left to run', $place($tk[1]) === null && $lines($tk[1], 'Its place is free (its run ended and nothing else of it is ready to run)%') === 1);
    $s7 = array_map('intval', $pdo->query("SELECT id FROM support_tasks WHERE ticket_id = $seven")->fetchAll(PDO::FETCH_COLUMN)); $sent7 = array_values(array_filter($s7, fn ($id) => $isSent($id)));
    $ok('(b) ...and the 7th took the first freed place on that event, with no sweep: its first paid task sent while it held it, the rest one at a time', $place($seven) !== null && $sent7 && !empty($heldAtSend[$sent7[0]]) && count(array_filter($s7, fn ($id) => $isSent($id) && !in_array($task($id)['status'], ['Done', 'Withdrawn'], true))) <= 1, [$sent7, $task($p7)]);
    $R::$sweepSeam = null; $clear();

} catch (Throwable $x) { $ok('no exception in (a) and (b)', false, $x->getMessage() . ' @' . $x->getFile() . ':' . $x->getLine()); }
try {
    $clear(); if (property_exists($R, 'sweepSeam')) $R::$sweepSeam = null;
    // (c) a holder Resolved: the next in line is sent in the same request, no sweep
    $h = []; for ($i = 1; $i <= 6; $i++) $h[$i] = $holder(3);
    $wk = $mk(3); $wt = $paid($wk); $R::onTask($pdo, $wt);
    $ok('(c) with 6 held the next waits in line', !$isSent($wt) && strpos((string) $task($wt)['next_step'], $R::PLACE) === 0, $task($wt));
    $noSweep();
    $r = null; $resolve($h[1][0]);
    $ok('(c) ticket 1 Resolved: its place is free and the next ticket\'s task is sent in the same request, no sweep', $S::ticket($pdo, $h[1][0])['status'] === 'Resolved' && $place($h[1][0]) === null && $isSent($wt) && $place($wk) !== null && $lines($h[1][0], 'Its place is free (it is Resolved)%') === 1, [$r, $task($wt)]);
    $R::$sweepSeam = null;

} catch (Throwable $x) { $ok('no exception in (c)', false, $x->getMessage() . ' @' . $x->getFile() . ':' . $x->getLine()); }
try {
    if (property_exists($R, 'sweepSeam')) $R::$sweepSeam = null;
    // (d) a holder Pending frees at once; when its action is done it waits in line and takes the next free place after another resolves
    $w8 = $mk(3); $t8 = $paid($w8); $R::onTask($pdo, $t8);
    $t2b = $paid($h[2][0]); $R::onTask($pdo, $t2b);   // ticket 2's next task, waiting behind its first
    $pdo->exec("UPDATE support_tasks SET status = 'Done' WHERE id = " . $h[2][1]);
    $S::apply($pdo, $h[2][0], 'pend', ['kind' => 'requester', 'detail' => 'the requester answers the test'], 'a person');
    $ok('(d) ticket 2 Pending: its place frees at once and ticket 8 takes it', $place($h[2][0]) === null && $isSent($t8) && $place($w8) !== null, [$task($t8), $place($h[2][0])]);
    $S::apply($pdo, $h[2][0], 'action_done', ['reason' => 'answered'], 'a person');
    $R::onTask($pdo, $t2b);
    $ok('(d) action done: ticket 2 is back (Resolving) and its task waits in line (PLACE)', $S::ticket($pdo, $h[2][0])['status'] === 'Resolving' && strpos((string) $task($t2b)['next_step'], $R::PLACE) === 0 && !$isSent($t2b), $task($t2b));
    $resolve($h[3][0]);
    $ok('(d) ticket 3 resolves: ticket 2 takes the free place and its task is sent', $isSent($t2b) && $place($h[2][0]) !== null, $task($t2b));

} catch (Throwable $x) { $ok('no exception in (d)', false, $x->getMessage() . ' @' . $x->getFile() . ':' . $x->getLine()); }
try {
    if (property_exists($R, 'sweepSeam')) $R::$sweepSeam = null;
    // (e) escalate, merge and a close each free at once; a stop with no further hand-off too; a stop with its decide task keeps the place for it
    $we = $mk(3); $wte = $paid($we); $R::onTask($pdo, $wte);
    $S::apply($pdo, $h[4][0], 'escalate', ['reason' => 'needs a ruling (test)'], 'a person');
    $ok('(e) escalate frees at once: the next in line takes it', $place($h[4][0]) === null && $isSent($wte) && $place($we) !== null);
    $wm = $mk(3); $wtm = $paid($wm); $R::onTask($pdo, $wtm);
    $S::merge($pdo, $h[5][0], $wk, 'a person', '', 'the same request (test)');
    $ok('(e) merge frees at once (after its commit): the next in line takes it', $place($h[5][0]) === null && $isSent($wtm) && $place($wm) !== null);
    $wc = $mk(3); $wtc = $paid($wc); $R::onTask($pdo, $wtc);
    $pdo->exec("UPDATE support_tickets SET status = 'Diagnosing' WHERE id = " . $h[6][0]);
    $S::apply($pdo, $h[6][0], 'closed_set', ['reason' => 'already set (test)', 'cite' => 'decisions/0184 §1'], 'a person');
    $ok('(e) closed_set frees at once: the next in line takes it', $place($h[6][0]) === null && $isSent($wtc) && $place($wc) !== null);
    $blk = new ReflectionMethod('SupportRun', 'block'); $blk->setAccessible(true);
    $wb = $mk(3); $wtb = $paid($wb); $R::onTask($pdo, $wtb);
    [$sk, $st] = [$we, $wte]; $start($st);
    $blk->invoke(null, $pdo, $task($st), $S::ticket($pdo, $sk), 'a test stop', '', ''); $start($st);
    $blk->invoke(null, $pdo, $task($st), $S::ticket($pdo, $sk), 'a test stop again', '', '');
    $dec = $pdo->query("SELECT * FROM support_tasks WHERE ticket_id = $sk AND action = 'decide' ORDER BY id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
    $ok('(e) a stop after its retry asks its one question; its decide task runs on the ticket\'s own place (its work goes on)', $task($st)['status'] === 'No-go' && $dec && $place($sk) !== null && !$isSent($wtb), [$task($st)['status'], $dec]);
    $start((int) $dec['id']);
    $blk->invoke(null, $pdo, $task((int) $dec['id']), $S::ticket($pdo, $sk), 'a decide stop', '', ''); $start((int) $dec['id']);
    $blk->invoke(null, $pdo, $task((int) $dec['id']), $S::ticket($pdo, $sk), 'a decide stop again', '', '');
    $ok('(e) ...and the decide task\'s own stop (no further hand-off) frees it at once: the next in line takes it', $place($sk) === null && $isSent($wtb) && $place($wb) !== null, [$S::ticket($pdo, $sk)['status'], $task((int) $dec['id'])]);
    $clear();

} catch (Throwable $x) { $ok('no exception in (e)', false, $x->getMessage() . ' @' . $x->getFile() . ':' . $x->getLine()); }
try {
    $clear(); if (property_exists($R, 'sweepSeam')) $R::$sweepSeam = null;
    // (f) a build job confirmed at Batch holds no place; its answer done, the ticket's next task waits in line
    BatchRun::$fake = fn (string $m, string $u, ?array $j) => $m === 'POST' ? [200, '{"id":"msgbatch_place_f"}'] : [200, ''];
    BatchRun::$save = fn (string $p, string $t, string $msg) => ['ok' => true];
    putenv('ANTHROPIC_API_KEY=test-only-not-a-key');
    for ($i = 1; $i <= 5; $i++) $holder(3);
    $bk = $mk(3); $bt = $paid($bk, 'Build the release (test)', 'build'); $R::onTask($pdo, $bt);
    putenv('ANTHROPIC_API_KEY');
    $ok('(f) the build job is Running at Batch and its ticket\'s place is free (#574)', $task($bt)['status'] === 'Running' && strpos((string) $task($bt)['call_id'], 'rel-st') === 0 && $place($bk) === null && $R::placesHeld($pdo) === 5 && $lines($bk, 'Holds one of the 6 places%') === 1 && $lines($bk, 'Its place is free (its build job waits at the Batch service%') === 1, [$task($bt), $place($bk)]);
    $holder(3);
    $bn = $paid($bk, 'Verify the build (test)');
    $R::onBuildAnswer($pdo, (string) $task($bt)['call_id'], true, 'sent release place-f.zip');
    $R::onTask($pdo, $bn);
    $ok('(f) its answer applied (Done); the ticket\'s next task waits in line, with 6 held', $task($bt)['status'] === 'Done' && !$isSent($bn) && strpos((string) $task($bn)['next_step'], $R::PLACE) === 0, [$task($bt)['status'], $task($bn)]);
    $clear();

} catch (Throwable $x) { $ok('no exception in (f)', false, $x->getMessage() . ' @' . $x->getFile() . ':' . $x->getLine()); }
try {
    $clear(); if (property_exists($R, 'sweepSeam')) $R::$sweepSeam = null;
    // (g) the backstop: a place held 91 minutes with nothing running is released by the sweep's pass, with its words
    $gk = $mk(3); $pdo->prepare('UPDATE support_tickets SET run_place = ? WHERE id = ?')->execute([gmdate('Y-m-d H:i:s', time() - 91 * 60), $gk]);
    $gy = $mk(3); $pdo->prepare('UPDATE support_tickets SET run_place = ? WHERE id = ?')->execute([gmdate('Y-m-d H:i:s', time() - 30 * 60), $gy]);
    $gr = $R::idleHolders($pdo);
    $ok('(g) the backstop releases the idle holder past 90 minutes, with its line naming the session manager, and leaves a newer one', $gr === 1 && $place($gk) === null && $place($gy) !== null && $lines($gk, "Released by the sweep's backstop: it held a place with nothing running for 90 minutes (a missed release call: tell the session manager).") === 1, [$gr, $place($gk), $place($gy)]);
    $src = (string) file_get_contents($app . '/lib/SupportRun.php');
    $ok('(g) ...and the sweep runs it', strpos($src, '$idle = self::idleHolders($pdo);') !== false && $R::HOLD_IDLE_MIN === $R::LOST_CALL_MIN);
    $clear();

} catch (Throwable $x) { $ok('no exception in (g)', false, $x->getMessage() . ' @' . $x->getFile() . ':' . $x->getLine()); }
try {
    $clear(); if (property_exists($R, 'sweepSeam')) $R::$sweepSeam = null;
    // (h) a machinery Alert starts with 6 held, takes no place, and is never counted
    for ($i = 1; $i <= 6; $i++) $holder(3);
    $ak = $mk(3, 'staff', 'Alert', 'System'); $at = $paid($ak); $R::onTask($pdo, $at);
    $ok('(h) an Alert\'s paid task is sent while 6 are held; placesHeld is still 6 and it holds none', $isSent($at) && $R::placesHeld($pdo) === 6 && $place($ak) === null && $R::isAlert($S::ticket($pdo, $ak)), [$task($at), $R::placesHeld($pdo)]);
    $clear();

} catch (Throwable $x) { $ok('no exception in (h)', false, $x->getMessage() . ' @' . $x->getFile() . ':' . $x->getLine()); }
try {
    $clear(); if (property_exists($R, 'sweepSeam')) $R::$sweepSeam = null;
    // (i) two connections both in freed with one place free: one grant (the cap lock)
    for ($i = 1; $i <= 5; $i++) $holder(3);
    $i1 = $mk(3); $it1 = $paid($i1); $i2 = $mk(3); $it2 = $paid($i2);
    $pdo2 = new PDO($dsn, $user, $pass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $name = "CONCAT('tv-st-cap-', LEFT(MD5(DATABASE()), 12))";
    $pdo->query('SELECT GET_LOCK(' . $name . ', 0)')->fetchColumn();   // connection 1 is in freed, under the lock
    $t0 = microtime(true); $n2 = $R::freed($pdo2);
    $ok('(i) connection 2\'s freed waits for the lock and, still held, grants nothing', $n2 === 0 && $R::placesHeld($pdo) === 5 && microtime(true) - $t0 >= 9, [$n2, $R::placesHeld($pdo)]);
    $pdo->query('SELECT RELEASE_LOCK(' . $name . ')')->fetchColumn();
    $R::freed($pdo); $R::freed($pdo2);
    $grants = (int) $pdo->query("SELECT COUNT(*) FROM support_thread WHERE ticket_id IN ($i1, $i2) AND body LIKE 'Holds one of the 6 places%'")->fetchColumn();
    $ok('(i) then one grant, not two: 6 held, the second ticket in line', $grants === 1 && $R::placesHeld($pdo) === 6 && $place($i1) !== null && $place($i2) === null, [$grants, $R::placesHeld($pdo)]);
    $pdo2 = null; $clear();

} catch (Throwable $x) { $ok('no exception in (i)', false, $x->getMessage() . ' @' . $x->getFile() . ':' . $x->getLine()); }
try {
    $clear(); if (property_exists($R, 'sweepSeam')) $R::$sweepSeam = null;
    // (j) §8: 8 tickets at work when the column is added hold 8 places; none is granted while 6 or more are held; a second run changes nothing
    $jk = [];
    for ($i = 1; $i <= 8; $i++) { $jk[$i] = $mk(3); $jt = $paid($jk[$i]); $pdo->prepare("UPDATE support_tasks SET status = 'Running', call_id = ?, next_step = 'Running: its session' WHERE id = ?")->execute(['st-' . $jt . '-' . gmdate('ymdHis'), $jt]); }
    $jw = $mk(3); $jwt = $paid($jw);
    $pdo->exec('ALTER TABLE support_tickets DROP COLUMN run_place'); $pdo->exec("DELETE FROM site_release_settings WHERE k = '" . $S::PLACE_S8_KEY . "'");
    $S::ensureTaskColumns($pdo);
    $ok('(j) the one-time step: the 8 tickets at work hold 8 places (none killed), and another\'s paid task waits in line', $R::placesHeld($pdo) === 8 && strpos((string) $task($jwt)['next_step'], $R::PLACE) === 0 && $place($jw) === null, [$R::placesHeld($pdo), $task($jwt)]);
    $R::onTask($pdo, $jwt); $R::freed($pdo);
    $ok('(j) ...nothing is granted while 8 are held', $R::placesHeld($pdo) === 8 && !$isSent($jwt), $task($jwt));
    $snap = $pdo->query('SELECT id, run_place FROM support_tickets ORDER BY id')->fetchAll(PDO::FETCH_ASSOC); $mark = $pdo->query("SELECT v FROM site_release_settings WHERE k = '" . $S::PLACE_S8_KEY . "'")->fetchColumn();
    $S::ensureTaskColumns($pdo);
    $ok('(j) run again: nothing changes (the marker is there)', $snap === $pdo->query('SELECT id, run_place FROM support_tickets ORDER BY id')->fetchAll(PDO::FETCH_ASSOC) && $mark !== false && $mark === $pdo->query("SELECT v FROM site_release_settings WHERE k = '" . $S::PLACE_S8_KEY . "'")->fetchColumn() && strpos((string) $mark, '"held":8') !== false, $mark);
    $clear();

} catch (Throwable $x) { $ok('no exception in (j)', false, $x->getMessage() . ' @' . $x->getFile() . ':' . $x->getLine()); }
try {
    $clear(); if (property_exists($R, 'sweepSeam')) $R::$sweepSeam = null;
    // (k) code's own $0 work never takes a place: 3 tickets first in order whose only Queued task is code's Diagnostic, then a paid one
    for ($i = 1; $i <= 5; $i++) $holder(3);
    $kd = []; for ($i = 1; $i <= 3; $i++) { $kd[$i] = $mk(1); $pdo->exec("UPDATE support_tickets SET status = 'Diagnosing' WHERE id = " . $kd[$i]); $paid($kd[$i], 'ADR and duplicate check (Diagnose steps 1-2)'); }
    $kp = $mk(3); $kpt = $paid($kp);
    $ok('(k) the line never names a ticket whose only task is code\'s own', $R::nextInLine($pdo) === $kp, $R::nextInLine($pdo));
    $R::freed($pdo);
    $noGrant = true; foreach ($kd as $k) if ($place($k) !== null || $lines($k, 'Holds one of%') > 0) $noGrant = false;
    $ok('(k) after freed: the paid ticket holds the place and is sent; the 3 took none', $isSent($kpt) && $place($kp) !== null && $noGrant);
    foreach ($kd as $k) { $d = (int) $pdo->query("SELECT id FROM support_tasks WHERE ticket_id = $k AND status = 'Queued' LIMIT 1")->fetchColumn(); $R::onTask($pdo, $d); }
    $settled = true; foreach ($kd as $k) if ((int) $pdo->query("SELECT COUNT(*) FROM support_tasks WHERE ticket_id = $k AND task LIKE 'ADR and duplicate%' AND status = 'Done'")->fetchColumn() !== 1 || $place($k) !== null) $settled = false;
    $ok('(k) ...and their own events settle them by code at $0 with no place', $settled);
    $clear();

} catch (Throwable $x) { $ok('no exception in (k)', false, $x->getMessage() . ' @' . $x->getFile() . ':' . $x->getLine()); }
try {
    $clear(); if (property_exists($R, 'sweepSeam')) $R::$sweepSeam = null;
    // (l) the AI cap: a build the Batch lane can't pay for is held with no place; the session ticket after it takes the place
    for ($i = 1; $i <= 5; $i++) $holder(3);
    BatchRun::hold($pdo, time() + 3600, 'test: You have reached your specified API usage limits');
    $lb = $mk(1); $lbt = $paid($lb, 'Build it (test)', 'build'); $ls = $mk(3); $lst = $paid($ls);
    $R::freed($pdo);
    $ok('(l) the build stays AI_HELD with no place; the session ticket holds it', strpos((string) $task($lbt)['next_step'], $R::AI_HELD) === 0 && $place($lb) === null && $isSent($lst) && $place($ls) !== null, [$task($lbt), $task($lst)]);
    $clear();
    $lbs = []; for ($i = 1; $i <= 6; $i++) { $k = $mk(1); $lbs[] = $paid($k, 'Build it ' . $i, 'build'); }
    $lss = []; for ($i = 1; $i <= 6; $i++) { $k = $mk(3); $lss[] = $paid($k); }
    $R::freed($pdo);
    $allS = true; foreach ($lss as $id) if (!$isSent($id)) $allS = false;
    $ok('(l) 6 build tickets first: all 6 places go to the session tickets, none to a build', $allS && $R::placesHeld($pdo) === 6 && (int) $pdo->query("SELECT COUNT(*) FROM support_tickets k JOIN support_tasks t ON t.ticket_id = k.id WHERE t.action = 'build' AND t.status = 'Queued' AND k.run_place IS NOT NULL")->fetchColumn() === 0);
    $pdo->prepare('DELETE FROM search_index_state WHERE k = ?')->execute([BatchRun::HOLD]);
    $clear();

} catch (Throwable $x) { $ok('no exception in (l)', false, $x->getMessage() . ' @' . $x->getFile() . ':' . $x->getLine()); }
try {
    $clear(); if (property_exists($R, 'sweepSeam')) $R::$sweepSeam = null;
    // (m) a restricted ticket first in order is never picked and never granted; the next staff ticket takes the place
    for ($i = 1; $i <= 5; $i++) $holder(3);
    $mr = $mk(1, 'restricted'); $mrt = $paid($mr); $ms = $mk(3); $mst = $paid($ms);
    $ok('(m) the line skips the restricted ticket', $R::nextInLine($pdo) === $ms);
    $R::freed($pdo);
    $ok('(m) the staff ticket takes the place; the restricted one has no place and no grant line', $isSent($mst) && $place($ms) !== null && $place($mr) === null && $lines($mr, 'Holds one of%') === 0);
    $R::onTask($pdo, $mrt);
    $ok('(m) ...its own event holds it with the private hold, still no place', strpos((string) $task($mrt)['next_step'], 'No-go') === 0 || strpos((string) $task($mrt)['next_step'] . (string) $task($mrt)['evidence'], 'restricted') !== false || $lines($mr, '%' . mb_substr($R::PRIVATE_HOLD, 0, 30) . '%') > 0, $task($mrt));
    $ok('(m) ...and never a place', $place($mr) === null && !$isSent($mrt));
    $clear();

} catch (Throwable $x) { $ok('no exception in (m)', false, $x->getMessage() . ' @' . $x->getFile() . ':' . $x->getLine()); }
try {
    $clear(); if (property_exists($R, 'sweepSeam')) $R::$sweepSeam = null;
    // (n) a free place and a ticket not first gets its event: it waits, and the walk sends the head and then it in the same request
    for ($i = 1; $i <= 4; $i++) $holder(3);
    $nh = $mk(1); $nht = $paid($nh); $nx = $mk(3); $nxt = $paid($nx);
    $R::onTask($pdo, $nxt);
    $ok('(n) two places free: the walk sends the head first, then X, both holding places', $isSent($nht) && $isSent($nxt) && array_search($nht, $sent, true) < array_search($nxt, $sent, true) && $place($nh) !== null && $place($nx) !== null, $sent);
    $clear();
    for ($i = 1; $i <= 5; $i++) $holder(3);
    $nh = $mk(1); $nht = $paid($nh); $nx = $mk(3); $nxt = $paid($nx);
    $r = $R::onTask($pdo, $nxt);
    $ok('(n) one place free: the head holds it and X stays in line (ticket 1 of 1)', $isSent($nht) && $place($nh) !== null && !$isSent($nxt) && strpos((string) $task($nxt)['next_step'], $R::PLACE) === 0, [$r, $task($nxt)]);
    $clear();

} catch (Throwable $x) { $ok('no exception in (n)', false, $x->getMessage() . ' @' . $x->getFile() . ':' . $x->getLine()); }
try {
    $clear(); if (property_exists($R, 'sweepSeam')) $R::$sweepSeam = null;
    // (o) a pick whose send is refused gives its place back in the same request, and the walk goes on to the next ticket
    for ($i = 1; $i <= 5; $i++) $holder(3);
    $ob = $mk(1); $obt = $paid($ob); $oc = $mk(3); $oct = $paid($oc);
    $keep = $R::$sender;
    $R::$sender = function (string $ev, array $p) use ($keep, $obt) { if ((int) ($p['task'] ?? 0) === $obt) return 'GitHub said 422: refused in the test'; return ($keep)($ev, $p); };
    $R::freed($pdo);
    $R::$sender = $keep;
    $ok('(o) the refused pick was granted, then gave its place back; the next ticket took it', $lines($ob, 'Holds one of the 6 places%') === 1 && $place($ob) === null && $lines($ob, 'Its place is free (%') === 1 && $isSent($oct) && $place($oc) !== null, [$task($obt), $place($ob)]);
    $clear();

} catch (Throwable $x) { $ok('no exception in (o)', false, $x->getMessage() . ' @' . $x->getFile() . ':' . $x->getLine()); }
try {
    $clear(); if (property_exists($R, 'sweepSeam')) $R::$sweepSeam = null;
    // (p) a release inside a transaction: cleared at commit, the walk owed and run once after; rolled back: the place is kept
    for ($i = 1; $i <= 5; $i++) $holder(3);
    [$pa, $pat] = $holder(3); $pdo->exec("UPDATE support_tasks SET status = 'Done' WHERE id = $pat");
    $pw = $mk(3); $pwt = $paid($pw); $R::onTask($pdo, $pwt);
    $pdo->beginTransaction(); $R::release($pdo, $pa, 'a test inside a transaction');
    $ok('(p) inside the transaction: the place is cleared there, no walk (nothing sent), the walk owed', $place($pa) === null && !$isSent($pwt) && $R::$freeOwed === true);
    $pdo->commit(); $R::freed($pdo);
    $ok('(p) after the commit the owed walk runs once: the next ticket holds the place', $isSent($pwt) && $place($pw) !== null && $R::$freeOwed === false);
    [$pb, $pbt] = [$pw, $pwt];
    $pdo->beginTransaction(); $R::release($pdo, $pb, 'a test rolled back'); $pdo->rollBack(); $R::$freeOwed = false;
    $ok('(p) rolled back: the place is kept, and no line', $place($pb) !== null && $lines($pb, 'Its place is free (a test rolled back)%') === 0);
    $clear();

} catch (Throwable $x) { $ok('no exception in (p)', false, $x->getMessage() . ' @' . $x->getFile() . ':' . $x->getLine()); }
try {
    $clear(); if (property_exists($R, 'sweepSeam')) $R::$sweepSeam = null;
    // (q) §8's marker: a failure after the ALTER leaves no marker, the next request runs the step and writes it, a third changes nothing
    $pdo->exec('ALTER TABLE support_tickets DROP COLUMN run_place'); $pdo->exec("DELETE FROM site_release_settings WHERE k = '" . $S::PLACE_S8_KEY . "'");
    $once = 0; $S::$placeSeam = function () use (&$once) { if ($once++ === 0) throw new RuntimeException('test: the step fails once'); };
    $S::ensureTaskColumns($pdo);
    $hasCol = (int) $pdo->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'support_tickets' AND COLUMN_NAME = 'run_place'")->fetchColumn();
    $m1 = $pdo->query("SELECT COUNT(*) FROM site_release_settings WHERE k = '" . $S::PLACE_S8_KEY . "'")->fetchColumn();
    $ok('(q) the step failed after the ALTER: the column is there, no marker, and the request went on', $hasCol === 1 && (int) $m1 === 0);
    $S::ensureTaskColumns($pdo); $m2 = $pdo->query("SELECT v FROM site_release_settings WHERE k = '" . $S::PLACE_S8_KEY . "'")->fetchColumn();
    $ok('(q) the next request runs it and writes the marker', $m2 !== false && $once === 2, $m2);
    $S::ensureTaskColumns($pdo);
    $ok('(q) a third changes nothing', $once === 2 && $m2 === $pdo->query("SELECT v FROM site_release_settings WHERE k = '" . $S::PLACE_S8_KEY . "'")->fetchColumn());
    $S::$placeSeam = null;

} catch (Throwable $x) { $ok('no exception in (q)', false, $x->getMessage() . ' @' . $x->getFile() . ':' . $x->getLine()); }
try {
    $clear(); if (property_exists($R, 'sweepSeam')) $R::$sweepSeam = null;
    // the words stay true
    $ok('the comment names the test that exists (no stop_rule.php)', strpos($src, 'stop_rule.php') === false);
    $faq = $app . '/ui/faq/180-work-queue/0115-support-queue-six-at-once.md';
    $ok('the FAQ entry says tickets are worked 6 at once, start to finish', is_file($faq) && strpos((string) file_get_contents($faq), 'the support queue works 6 tickets at once, each from start to finish, one paid task of each at a time.') !== false);   // the heading kept as live has it (R16: no drop of its question, faq.php# anchors)
} catch (Throwable $x) { $ok('no exception in the words stay true', false, $x->getMessage() . ' @' . $x->getFile() . ':' . $x->getLine()); }
finally {
    if (property_exists($R, 'sweepSeam')) $R::$sweepSeam = null; if (property_exists($S, 'placeSeam')) $S::$placeSeam = null; $S::$follow = true; putenv('ANTHROPIC_API_KEY');
    if ($kept !== null) file_put_contents($pf, $kept); else @unlink($pf);
    try { if (!$hadState) $pdo->exec('DROP TABLE IF EXISTS search_index_state'); else $pdo->exec("DELETE FROM search_index_state WHERE k IN ('" . UsageMeter::PLAN_POOL . "', '" . BatchRun::HOLD . "')"); $pdo->exec('DROP TABLE IF EXISTS ai_batches'); } catch (Throwable $x) { /* the next test's own setup */ }
}
echo ($fails ? "$fails of $n FAILED" : "all $n passed") . "\n";
exit($fails ? 1 : 0);
