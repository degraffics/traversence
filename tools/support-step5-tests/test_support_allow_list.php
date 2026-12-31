<?php
// #2532 (Jason, 2026-12-25 ~14:55 UTC: "Only the current work weve discussed should be allowed to go simultaneous."; decisions/0184 §1's note of
// ~14:55, item 2): app/data/support-paused.json's "together": true runs every ticket on its allow list at once. The
// list is fixed and a list ticket that ends pulls in no other; the tickets off it keep #2426's one turn, which passes in the queue's order
// skipping the list (0184's note, item 2, bullet 3; the Project Manager's ruling, move 22549: at the switch the holder keeps it if it is off
// the list, else the first off the list in order). A ticket joins only by a new ruling, through a release that edits the file. Without
// "together" the #2426 turn (queue_turn.php) is unchanged.
// Real classes on MariaDB, sends stood in. Writes and puts back the copy's pause file, so run it on a copy of the site, never the live folder.
//   MYSQL_TEST_DSN=… php test_support_allow_list.php <site root copy>/app
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/');
if (!is_file($app . '/lib/SupportRun.php')) { fwrite(STDERR, "usage: php test_support_allow_list.php <site root copy>/app\n"); exit(2); }
require_once __DIR__ . '/../test-db.php';
$dsn = getenv('MYSQL_TEST_DSN') ?: ''; if ($dsn === '') { fwrite(STDERR, "set MYSQL_TEST_DSN\n"); exit(2); }
putenv('TV_TEST=1');
require_once $app . '/lib/SupportQueue.php'; require_once $app . '/lib/SupportRun.php';
$S = 'SupportQueue'; $R = 'SupportRun';
$pdo = new PDO($dsn, getenv('MYSQL_TEST_USER') ?: 'root', getenv('MYSQL_TEST_PASS') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$R::$staging = false; $S::$follow = false;

$fails = 0; $n = 0;
$ok = function (string $name, bool $c, $got = null) use (&$fails, &$n) { $n++; echo ($c ? 'PASS ' : 'FAIL ') . $name . (!$c && $got !== null ? ' — ' . mb_substr(json_encode($got, JSON_UNESCAPED_UNICODE), 0, 700) : '') . "\n"; if (!$c) $fails++; };
$pf = $app . '/data/support-paused.json'; $kept = is_file($pf) ? (string) file_get_contents($pf) : null;
$put = function (?array $d) use ($pf) { if ($d === null) { @unlink($pf); return; } @mkdir(dirname($pf), 0777, true); file_put_contents($pf, json_encode($d)); };
$why = 'test: only the current work runs'; $since = '2026-12-23T15:40:00Z';
$sent = []; $R::$sender = function (string $ev, array $p) use (&$sent) { $sent[] = (int) ($p['ticket'] ?? 0); return ''; };
$R::$runnerState = fn (string $f): ?string => 'active';

// ---- 0. the release's own file: the current work, together ----------------------------------------------------------------------------------------
// The support tickets of the current work (Jason's ruling above; the session manager's list, move 22452): tickets 5 and 6, and those linked to
// Work #2523, #2415, #2372, #2481 and #2525–#2531 (read on live, live-read.yml rows support_tickets legacy_task_id=…; handoffs/2532-plan.md).
$WANT = [5, 6, 169, 58, 125, 171, 172, 173, 174, 175, 176, 177, 168, 180, 178];
$off = $kept !== null && (json_decode($kept, true)['off'] ?? false) === true;
if ($off && !getenv('ALLOW_LIST_ANY')) {   // #399 sq-drain-399b (move 1398): the pause is turned off, its file and list kept (R3); RUN_CAP holds the runs (run_cap.php)
    $d = json_decode($kept, true); $l = array_values(array_map('intval', (array) ($d['allow'] ?? []))); $s = $l; sort($s); $w = $WANT; sort($w);
    $ok('the release\'s file: turned off, naming the ruling (move 1398), its list kept', strpos((string) ($d['off_why'] ?? ''), 'move 1398') !== false && $s === $w && $R::pause() === null);
} elseif ($kept !== null && !getenv('ALLOW_LIST_ANY')) {
    $d = json_decode($kept, true);
    $l = array_values(array_map('intval', (array) ($d['allow'] ?? []))); $s = $l; sort($s); $w = $WANT; sort($w);
    $ok('the release\'s file: together, and its list is exactly the current work\'s tickets', ($d['together'] ?? null) === true && $s === $w && count($l) === count(array_unique($l)), [$d['together'] ?? null, $l]);
    $ok('the release\'s file keeps the pause\'s reason and start, and names the ruling', trim((string) ($d['why'] ?? '')) !== '' && (string) ($d['since'] ?? '') !== '' && strpos((string) ($d['allow_why'] ?? ''), 'Only the current work weve discussed should be allowed to go simultaneous.') !== false && strpos((string) ($d['allow_why'] ?? ''), 'move 22549') !== false, $d);
    $ok('read with no database, every one of them runs (the off-list turn is the row\'s, read with a database)', !array_filter($WANT, fn ($i) => $R::paused($i) !== '') && $R::pause()['together'] === true && $R::pause()['turn'] === []);
}

$fresh = function () use ($pdo, $S, &$sent) {
    foreach (['support_tickets', 'support_ticket_seq', 'support_tasks', 'support_thread', 'support_ticket_links', 'site_release_settings'] as $t) $pdo->exec('DROP TABLE IF EXISTS ' . $t);
    $S::reset(); $S::ensure($pdo); $sent = [];
};
/** A ticket in Resolving with these order fields and one Queued task, not sent. */
$mk = function (string $subject, int $prio, int $tier) use ($pdo, $S) {
    $id = $S::open($pdo, ['channel' => 'Agent', 'category' => 'Issue', 'area' => 'local/listings', 'subject' => $subject, 'request' => "Fix it.\nDone when: the page answers", 'sent_by' => 'Session', 'priority' => 3, 'tier' => 1], 'Code');
    $pdo->prepare("UPDATE support_tickets SET priority = ?, tier = ?, due_at = '2027-01-10 00:00:00', status = 'Resolving' WHERE id = ?")->execute([$prio, $tier, $id]);
    $pdo->exec("DELETE FROM support_tasks WHERE ticket_id = $id");
    $pdo->exec("INSERT INTO support_tasks (ticket_id, at, task, action, agent, status, call_id, next_step) VALUES ($id, UTC_TIMESTAMP(), 'Plan it', 'plan', 'Project Manager', 'Queued', '', '')");
    return $id;
};
$set = fn (int $id, string $st, string $more = '') => $pdo->exec("UPDATE support_tickets SET status = '$st'$more WHERE id = $id");
$no = fn (int $id) => (string) $S::ticket($pdo, $id)['ticket_no'];
$after = fn (int $id, string $to, string $ev) => $S::after($pdo, ['ok' => true, 'from' => 'Verifying', 'to' => $to, 'line' => '', 'no' => $no($id), 'id' => $id, 'event' => $ev], 'test');
$turnLines = fn () => (int) $pdo->query("SELECT COUNT(*) FROM support_thread WHERE body LIKE 'Its turn is over%' OR body LIKE 'It is this ticket''s turn%'")->fetchColumn();
$task = fn (int $id) => $pdo->query("SELECT * FROM support_tasks WHERE ticket_id = $id AND action = 'plan' ORDER BY id LIMIT 1")->fetch(PDO::FETCH_ASSOC);
$taken = fn (array $t) => $t['status'] !== 'Queued' || $t['call_id'] !== '' || ($t['next_step'] !== '' && strpos((string) $t['next_step'], 'paused') === false);
$untouched = fn (array $t) => $t['status'] === 'Queued' && $t['call_id'] === '' && $t['next_step'] === '';
$allow = fn () => $R::pause($pdo)['allow'] ?? null;

try {
    // ---- 1. every list ticket's ready task runs at once; off the list, only the one whose turn it is ----------------------------------------------
    $fresh();
    $o = $mk('O: off the list, first in the queue\'s order', 1, 5); $q = $mk('Q: off the list, second', 1, 4);
    $a = $mk('A: current work', 3, 1); $b = $mk('B: current work', 2, 2); $c = $mk('C: current work', 4, 1);
    $put(['why' => $why, 'since' => $since, 'allow' => [$a, $b, $c], 'together' => true]);
    $ok('together, before any turn is given: the list runs, no ticket off the list has the turn yet', $allow() === [$a, $b, $c] && $R::pause($pdo)['together'] === true && $R::pause($pdo)['turn'] === [] && $R::paused($o, $pdo) !== '', $R::pause($pdo));
    $ok('a held ticket then says the current work runs and no other ticket has the turn yet', $R::paused($q, $pdo) === 'paused: ' . $why . '. Only the current work runs at once (3 tickets); of the others, no other ticket has the turn yet; this ticket\'s tasks run by themselves when its turn comes.', $R::paused($q, $pdo));
    $got = $S::passTurn($pdo);
    $ok('the first pass gives the off-list turn to the first off-list ticket in the queue\'s order, never a list ticket', $got === [$o] && $allow() === [$a, $b, $c, $o] && $R::pause($pdo)['turn'] === [$o], [$got, $allow()]);
    $ok('each list ticket and the turn\'s ticket are let run; the next off the list is held', $R::paused($a, $pdo) === '' && $R::paused($b, $pdo) === '' && $R::paused($c, $pdo) === '' && $R::paused($o, $pdo) === '' && $R::paused($q, $pdo) !== '');
    $ok('the sweep keeps to them', $R::pauseSql('k.id', $pdo) === ' AND k.id IN (' . $a . ',' . $b . ',' . $c . ',' . $o . ')', $R::pauseSql('k.id', $pdo));
    $R::startReady($pdo);
    $ok('one run starts every list ticket\'s ready task at once, and the turn\'s', $taken($task($a)) && $taken($task($b)) && $taken($task($c)) && $taken($task($o)) && !array_diff([$a, $b, $c, $o], $sent), [$task($a), $task($b), $task($c), $sent]);
    $ok('the ticket off the list without the turn is not run', $untouched($task($q)) && !in_array($q, $sent, true), [$task($q), $sent]);
    $ok('a held ticket says the current work runs at once and whose turn it is', $R::paused($q, $pdo) === 'paused: ' . $why . '. Only the current work runs at once (3 tickets); of the others, it is ' . $no($o) . '\'s turn; this ticket\'s tasks run by themselves when its turn comes.', $R::paused($q, $pdo));
    $ok('its task line says so too', strpos($R::agentLine($task($q), $pdo), 'Only the current work runs at once (3 tickets); of the others, it is ' . $no($o) . '\'s turn;') !== false, $R::agentLine($task($q), $pdo));

    // ---- 2. a list ticket ending pulls in no other; the off-list turn passes in order, skipping the list -------------------------------------------
    $lines0 = $turnLines();
    $set($a, 'Resolved'); $after($a, 'Resolved', 'verify_pass');
    $set($b, 'Pending', ", pending_kind = 'requester', pending_detail = 'the photo'"); $after($b, 'Pending', 'pend');
    $S::merge($pdo, $c, $a, 'test');
    $ok('every list ticket ended (Resolved, Pending, merged): nothing is pulled in, the turn stays with O, no line', $allow() === [$a, $b, $c, $o] && $turnLines() === $lines0 && $S::passTurn($pdo) === [] && $R::paused($q, $pdo) !== '', [$allow(), $turnLines()]);
    $L = $mk('L: a new list-tier ticket, first in the order', 1, 5);
    $put(['why' => $why, 'since' => $since, 'allow' => [$a, $b, $c, $L], 'together' => true]);
    $ok('a release that adds a ticket to the list: the turn\'s holder off the list keeps it', $R::pause($pdo)['turn'] === [$o] && $R::paused($L, $pdo) === '' && $R::paused($q, $pdo) !== '', $R::pause($pdo));
    $set($o, 'Resolved'); $after($o, 'Resolved', 'verify_pass');
    $ok('O Resolved: the turn goes to Q, the next off the list, though L is first in the order', $R::pause($pdo)['turn'] === [$q] && $R::paused($q, $pdo) === '' && strpos((string) ($pdo->query("SELECT body FROM support_thread WHERE ticket_id = $o AND body LIKE 'Its turn is over%'")->fetchColumn()), 'Next: ' . $no($q)) !== false, [$R::pause($pdo), $R::paused($q, $pdo)]);
    $set($q, 'Closed'); $was = $turnLines(); $S::passTurn($pdo);
    $ok('nothing left off the list: the turn stays where it is, no line', $R::pause($pdo)['turn'] === [$q] && $turnLines() === $was);
    $S::tick($pdo, null, fn () => 'sent', fn () => ['ok' => true]);
    $ok('nor does the clock pull a list ticket in as the turn', $R::pause($pdo)['turn'] === [$q] && $turnLines() === $was);

    // ---- 3. the switch: the holder now keeps the off-list turn ------------------------------------------------------------------------------------
    $fresh(); $o = $mk('O', 1, 5); $h = $mk('H: holds the one turn now', 3, 1); $a = $mk('A', 2, 1); $b = $mk('B', 2, 1);
    $put(['why' => 'the one-at-a-time pause', 'since' => $since, 'allow' => [$h]]);
    $ok('before the switch: one at a time, H has the turn', $allow() === [$h] && $R::paused($o, $pdo) !== '');
    $put(['why' => $why, 'since' => $since, 'allow' => [$a, $b], 'together' => true]); $S::passTurn($pdo);
    $ok('a file written when no row exists yet: the first off the list gets the turn at the first pass (O)', $R::pause($pdo)['turn'] === [$o], $R::pause($pdo));
    $fresh(); $o = $mk('O', 1, 5); $h = $mk('H: next after O in the order', 1, 4); $a = $mk('A', 2, 1); $b = $mk('B', 2, 1);
    $put(['why' => 'the one-at-a-time pause', 'since' => $since, 'allow' => [$o]]); $set($o, 'Resolved'); $S::passTurn($pdo); $set($o, 'Resolving');
    $ok('(the old pause passed its turn to H by code)', $allow() === [$h], $allow());
    $put(['why' => $why, 'since' => $since, 'allow' => [$a, $b], 'together' => true]); $was = $turnLines(); $S::passTurn($pdo);
    $ok('at the switch the current holder, off the list, keeps the turn (not O, first in the order), with no line', $R::pause($pdo)['turn'] === [$h] && $allow() === [$a, $b, $h] && $turnLines() === $was && $R::paused($o, $pdo) !== '', [$R::pause($pdo), $turnLines() - $was]);
    $put(['why' => $why, 'since' => $since, 'allow' => [$a, $b, $h], 'together' => true]); $S::passTurn($pdo);
    $ok('a holder that a release puts on the list: the off-list turn goes to the first off the list in order (O)', $R::pause($pdo)['turn'] === [$o] && $allow() === [$a, $b, $h, $o], $R::pause($pdo));

    // ---- 4. the switch: only "together": true, never a guess --------------------------------------------------------------------------------------
    foreach (['"together": "yes"' => 'yes', '"together": 1' => 1, 'no "together"' => null] as $w => $v) {
        $f = ['why' => $why . ' ' . $w, 'since' => $since, 'allow' => [$a]]; if ($v !== null) $f['together'] = $v; $put($f);
        $ok($w . ': one ticket at a time, as #2426 (only the file\'s ticket runs)', $R::pause($pdo)['together'] === false && $allow() === [$a] && $R::paused($b, $pdo) !== '' && strpos($R::paused($b, $pdo), 'Only the current work') === false, $R::paused($b, $pdo));
    }
    $put(['why' => $why, 'since' => $since, 'allow' => [], 'together' => true]);
    $ok('an empty list is still a full stop, together or not', $R::pause($pdo)['together'] === false && $R::pauseSql('k.id', $pdo) === ' AND 1 = 0' && $R::advance($pdo) === 0 && strpos($R::paused($b, $pdo), 'No ticket has a turn') !== false);
    $put(null);
    $ok('no pause: every ticket runs', $R::pause($pdo) === null && $R::paused($o, $pdo) === '' && $R::pauseSql('k.id', $pdo) === '');
} catch (Throwable $x) {
    $ok('no error', false, $x->getMessage() . ' @ ' . basename($x->getFile()) . ':' . $x->getLine());
} finally {
    if ($kept === null) @unlink($pf); else file_put_contents($pf, $kept);
}
$ok('the copy\'s pause file is put back as it was', ($kept === null && !is_file($pf)) || ($kept !== null && (string) file_get_contents($pf) === $kept));
echo ($fails ? "$fails of $n failed" : "all $n passed") . "\n";
exit($fails ? 1 : 0);
