<?php
// #2263, Jason's rulings of 2026-12-24 (moves 20668, 20669): (1) the support queue's pause takes an allow list: app/data/support-paused.json's
// "allow": [ticket ids] lets only those tickets' tasks run (the sweep, retries, lost calls and the watchdog included), every other ticket stays
// paused, and the release puts ticket 2 on it; (2) "Waiting on" shows only on an open wait (Escalated, Pending), never on a Resolved or Closed
// ticket; (3) done means Resolved: the queue's Open list no longer counts a Resolved ticket. Real classes on MariaDB. Writes and puts back the
// copy's pause file, so run it on a copy of the site, never the live folder.
//   MYSQL_TEST_DSN=… php pause_allow.php <site root copy>/app
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/');
if (!is_file($app . '/lib/SupportRun.php')) { fwrite(STDERR, "usage: php pause_allow.php <site root copy>/app\n"); exit(2); }
require_once __DIR__ . '/../test-db.php';   // #2383 item 2: the test database from tools/test-db.json when the environment names none
$dsn = getenv('MYSQL_TEST_DSN') ?: ''; if ($dsn === '') { fwrite(STDERR, "set MYSQL_TEST_DSN\n"); exit(2); }
putenv('TV_TEST=1');
require_once $app . '/lib/SupportQueue.php'; require_once $app . '/lib/SupportRun.php';
$pdo = new PDO($dsn, getenv('MYSQL_TEST_USER') ?: 'root', getenv('MYSQL_TEST_PASS') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
foreach (['support_tickets', 'support_ticket_seq', 'support_tasks', 'support_thread', 'support_ticket_links'] as $t) $pdo->exec('DROP TABLE IF EXISTS ' . $t);
SupportQueue::reset(); SupportQueue::$follow = false;
$fails = 0; $n = 0;
$ok = function (string $name, bool $c, $got = null) use (&$fails, &$n) { $n++; echo ($c ? 'PASS ' : 'FAIL ') . $name . (!$c && $got !== null ? ' — ' . mb_substr(json_encode($got, JSON_UNESCAPED_UNICODE), 0, 300) : '') . "\n"; if (!$c) $fails++; };
$S = 'SupportQueue'; $R = 'SupportRun';
$pf = $app . '/data/support-paused.json'; $kept = is_file($pf) ? (string) file_get_contents($pf) : null;
$put = function (?array $d) use ($pf) { if ($d === null) { @unlink($pf); return; } @mkdir(dirname($pf), 0777, true); file_put_contents($pf, json_encode($d)); };

// the release's own pause file: ticket 2 on the allow list
if ($kept !== null && (json_decode($kept, true)['together'] ?? false) !== true) { $d = json_decode($kept, true); $ok('the release\'s pause file keeps its reason and allows ticket 2 only', ($d['allow'] ?? null) === [2] && trim((string) ($d['why'] ?? '')) !== '' && $R::pause()['allow'] === [2] && $R::paused(2) === '' && $R::paused(3) !== '', $d); }

try {
    $mk = function (string $subject) use ($pdo, $S) { return $S::open($pdo, ['channel' => 'Agent', 'category' => 'Issue', 'area' => 'local/listings', 'subject' => $subject, 'request' => "Fix it.\nDone when: the page answers", 'sent_by' => 'Session', 'priority' => 2, 'tier' => 1], 'Code'); };
    $a = $mk('Allowed ticket'); $b = $mk('Held ticket');
    $ta = $S::addTask($pdo, $a, 'Build it', 'build', 'Builder', 'Code'); $tb = $S::addTask($pdo, $b, 'Build it', 'build', 'Builder', 'Code');
    $pdo->exec("UPDATE support_tasks SET status = 'Queued', call_id = '', next_step = '' WHERE id IN ($ta, $tb)");
    $sent = []; $R::$sender = function (string $ev, array $p) use (&$sent) { $sent[] = (int) ($p['ticket'] ?? 0); return ''; };
    $task = fn (int $id) => $pdo->query("SELECT * FROM support_tasks WHERE id = $id")->fetch(PDO::FETCH_ASSOC);

    // no pause file: nothing held
    $put(null);
    $ok('no pause: every ticket runs (paused() empty, no filter on the sweep)', $R::pause() === null && $R::paused() === '' && $R::paused($b) === '' && $R::pauseSql('k.id') === '');

    // a pause with no allow list: nothing runs
    $put(['why' => 'test: all task activity stops', 'since' => '2026-12-24T00:00:00Z']);
    $ok('pause, no allow list: every ticket is paused and the sweep runs nothing', $R::paused($a) === 'paused: test: all task activity stops. No ticket has a turn; a ticket\'s tasks run once a release names it or ends the pause.' && $R::paused($b) !== '' && $R::pauseSql('k.id') === ' AND 1 = 0' && $R::sweep($pdo) === 0 && $task($ta)['status'] === 'Queued' && $task($tb)['status'] === 'Queued' && $sent === [], [$R::paused($a), $sent]);

    // the allow list: only ticket $a runs
    $put(['why' => 'test: all task activity stops', 'since' => '2026-12-24T00:00:00Z', 'allow' => [$a, '0', 'x']]);
    $ok('allow list: read as ticket ids only (bad entries dropped)', $R::pause()['allow'] === [$a], $R::pause());
    $ok('allow list: the allowed ticket is not paused; another says it is, naming the ticket whose turn it is (#2426)', $R::paused($a, $pdo) === '' && $R::paused($b, $pdo) === 'paused: test: all task activity stops. It is ' . $S::ticket($pdo, $a)['ticket_no'] . '\'s turn; this ticket\'s tasks run by themselves when its turn comes.' && $R::pauseSql('k.id') === ' AND k.id IN (' . $a . ')', $R::paused($b, $pdo));
    $ok('allow list: a held ticket\'s task stays Queued with the pause and its reason when its event fires', $R::onTask($pdo, $tb) !== '' && $task($tb)['status'] === 'Queued' && strpos((string) $task($tb)['next_step'], 'Queued: the support queue is paused: test: all task activity stops. It is ' . $S::ticket($pdo, $a)['ticket_no'] . '\'s turn;') === 0, $task($tb));
    $pdo->exec("UPDATE support_tasks SET next_step = '' WHERE id = $tb");
    $R::sweep($pdo);
    $ok('allow list: the sweep runs the allowed ticket\'s task (it is taken up: started or stopped with its reason) and leaves the held one untouched', ((string) $task($ta)['status'] !== 'Queued' || (string) $task($ta)['next_step'] !== '') && strpos((string) $task($ta)['next_step'], 'paused') === false && !in_array($b, $sent, true) && $task($tb)['status'] === 'Queued' && (string) $task($tb)['call_id'] === '' && (string) $task($tb)['next_step'] === '', [$task($ta), $task($tb), $sent]);
    $ok('allow list: the task line says so only on the held ticket', strpos($R::agentLine($task($tb)), 'the support queue is paused') !== false && strpos($R::agentLine($task($ta)), 'paused') === false, [$R::agentLine($task($ta)), $R::agentLine($task($tb))]);

    // Waiting on: only an open wait
    $row = fn (int $id) => $S::ticket($pdo, $id);
    $pdo->exec("UPDATE support_tickets SET status = 'Pending', pending_kind = 'requester', pending_detail = 'the photo of the sign' WHERE id = $b");
    $ok('Waiting on: a Pending ticket says what it waits on and its detail', $S::waitingOn($pdo, $row($b)) === 'Waiting on: Requester reply, the photo of the sign', $S::waitingOn($pdo, $row($b)));
    $pdo->exec("UPDATE support_tickets SET status = 'Resolved' WHERE id = $b");
    $r1 = $S::waitingOn($pdo, $row($b));
    $pdo->exec("UPDATE support_tickets SET status = 'Closed' WHERE id = $b");
    $ok('Waiting on: never on a Resolved or Closed ticket (even with a wait left in its fields)', $r1 === '' && $S::waitingOn($pdo, $row($b)) === '', $r1);

    // done means Resolved: the Open list does not count it
    $pdo->exec("UPDATE support_tickets SET status = 'Resolved' WHERE id = $b");
    $open = $S::listPage($pdo, ['status' => 'open'], 50, 0); $res = $S::listPage($pdo, ['status' => 'Resolved'], 50, 0);
    $ok('done means Resolved: the Open list leaves a Resolved ticket out; the Resolved filter shows it', !in_array($b, array_map('intval', array_column($open['rows'], 'id')), true) && in_array($a, array_map('intval', array_column($open['rows'], 'id')), true) && in_array($b, array_map('intval', array_column($res['rows'], 'id')), true) && array_unique(array_column($res['rows'], 'status')) === ['Resolved'], [$open['total'], $res['total']]);
    $con = (string) file_get_contents($app . '/admin/support-console.php');
    // #2526: the list by status: All open is the seven open statuses (LIST_OPEN, no Resolved or Closed), its filter says "All open", Resolved has its own tab
    $ok('done means Resolved: All open is the seven open statuses, never Resolved or Closed, and the filter says "All open"', !in_array('Resolved', $S::LIST_OPEN, true) && !in_array('Closed', $S::LIST_OPEN, true) && count($S::LIST_OPEN) === 7 && strpos($con, "'open' => 'All open'") !== false && strpos($con, "'Open (not Closed)'") === false);
} finally {
    if ($kept === null) @unlink($pf); else file_put_contents($pf, $kept);
}
$ok('the copy\'s pause file is put back as it was', ($kept === null && !is_file($pf)) || ($kept !== null && (string) file_get_contents($pf) === $kept));
echo $fails ? "$fails of $n FAILED\n" : "all $n passed\n";
exit($fails ? 1 : 0);
