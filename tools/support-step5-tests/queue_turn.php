<?php
// #2426 (Jason, 2026-12-25: "move forward one ticket at a time"): while the support queue is paused, the turn passes by code. When the ticket on the
// pause's allow list is Resolved, Closed, merged or Pending, the next open ticket in the queue's own order (0184 §1, 0183 §3) is the allowed one, with
// a line on each: at the event, else on the clock's next run. app/data/support-paused.json is the switch; the support_turn row is whose turn it is.
// Real classes on MariaDB, GitHub stood in. Writes and puts back the copy's pause file, so run it on a copy of the site, never the live folder.
//   MYSQL_TEST_DSN=… php queue_turn.php <site root copy>/app
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/');
if (!is_file($app . '/lib/SupportRun.php')) { fwrite(STDERR, "usage: php queue_turn.php <site root copy>/app\n"); exit(2); }
// #2565: derive pulls a status's steps from the category's playbook (0184 §1's note of 2026-12-18, r5t #2263; SupportIntake::PLAYBOOK_FILE). A copy
// without it loads no steps, and 11b's derive check failed for that alone (move 22982, a copy of lib/ only), not for anything live does.
if (!is_file($app . '/data/support-queue-playbooks.json')) { fwrite(STDERR, "the copy has no data/support-queue-playbooks.json: copy the whole app/ (sync-app/), not lib/ alone\n"); exit(2); }
require_once __DIR__ . '/../test-db.php';   // the test database from tools/test-db.json when the environment names none
$dsn = getenv('MYSQL_TEST_DSN') ?: ''; if ($dsn === '') { fwrite(STDERR, "set MYSQL_TEST_DSN\n"); exit(2); }
putenv('TV_TEST=1');
require_once $app . '/lib/SupportQueue.php'; require_once $app . '/lib/SupportRun.php';
$S = 'SupportQueue'; $R = 'SupportRun';
$con = fn () => new PDO($dsn, getenv('MYSQL_TEST_USER') ?: 'root', getenv('MYSQL_TEST_PASS') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo = $con();
if (!method_exists($R, 'advance')) { echo "FAIL the turn never passes by code: SupportRun::advance is missing\n"; exit(1); }
$R::$staging = false; $S::$follow = false;

if (($argv[2] ?? '') === 'send') {   // a process that starts ready tasks (the event's or the clock's), each send slow, written down
    $R::$runnerState = fn (string $f): ?string => 'active';
    $R::$sender = function (string $ev, array $p) use ($argv) { usleep(300000); file_put_contents($argv[5], ($p['task'] ?? 0) . "\n", FILE_APPEND | LOCK_EX); return ''; };
    while (microtime(true) < (float) $argv[3]) usleep(200);
    if ($argv[4] === 'event') $S::passTurn($pdo); else { usleep(150000); $R::sweep($pdo); }
    exit(0);
}
if (($argv[2] ?? '') === 'child') {   // one of several processes that pass the turn at the same moment
    while (microtime(true) < (float) $argv[3]) usleep(200);
    try { echo $R::advance($pdo); } catch (Throwable $x) { echo 'x:' . $x->getMessage(); }
    exit(0);
}

$fails = 0; $n = 0;
$ok = function (string $name, bool $c, $got = null) use (&$fails, &$n) { $n++; echo ($c ? 'PASS ' : 'FAIL ') . $name . (!$c && $got !== null ? ' — ' . mb_substr(json_encode($got, JSON_UNESCAPED_UNICODE), 0, 700) : '') . "\n"; if (!$c) $fails++; };
$pf = $app . '/data/support-paused.json'; $kept = is_file($pf) ? (string) file_get_contents($pf) : null;
$put = function (?array $d, int $flags = 0) use ($pf) { if ($d === null) { @unlink($pf); return; } @mkdir(dirname($pf), 0777, true); file_put_contents($pf, json_encode($d, $flags)); };
$why = 'test: one ticket at a time'; $since = '2026-12-25T00:00:00Z';
$pause = fn (array $allow, int $flags = 0) => $put(['why' => $why, 'since' => $since, 'allow' => $allow], $flags);
$sent = []; $R::$sender = function (string $ev, array $p) use (&$sent) { $sent[] = (int) ($p['ticket'] ?? 0); return ''; };

$fresh = function () use ($pdo, $S, &$sent) {
    foreach (['support_tickets', 'support_ticket_seq', 'support_tasks', 'support_thread', 'support_ticket_links', 'site_release_settings'] as $t) $pdo->exec('DROP TABLE IF EXISTS ' . $t);
    $S::reset(); $S::ensure($pdo); $sent = [];
};
/** A ticket in Resolving with these order fields; $task: one Queued task, not sent. */
$mk = function (string $subject, int $prio, int $tier, string $due, bool $task = false) use ($pdo, $S) {
    $id = $S::open($pdo, ['channel' => 'Agent', 'category' => 'Issue', 'area' => 'local/listings', 'subject' => $subject, 'request' => "Fix it.\nDone when: the page answers", 'sent_by' => 'Session', 'priority' => 3, 'tier' => 1], 'Code');
    $pdo->prepare("UPDATE support_tickets SET priority = ?, tier = ?, due_at = ?, status = 'Resolving' WHERE id = ?")->execute([$prio, $tier, $due, $id]);
    $pdo->exec("DELETE FROM support_tasks WHERE ticket_id = $id");
    if ($task) $pdo->exec("INSERT INTO support_tasks (ticket_id, at, task, action, agent, status, call_id, next_step) VALUES ($id, UTC_TIMESTAMP(), 'Build it', 'build', 'Builder', 'Queued', '', '')");
    return $id;
};
$set = fn (int $id, string $st, string $more = '') => $pdo->exec("UPDATE support_tickets SET status = '$st'$more WHERE id = $id");
$no = fn (int $id) => (string) $S::ticket($pdo, $id)['ticket_no'];
$lines = fn (int $id, string $like) => $pdo->query("SELECT * FROM support_thread WHERE ticket_id = $id AND body LIKE " . $pdo->quote($like) . ' ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
$turnLines = fn () => (int) $pdo->query("SELECT COUNT(*) FROM support_thread WHERE body LIKE 'Its turn is over%' OR body LIKE 'It is this ticket''s turn%'")->fetchColumn();
$allow = fn () => $R::pause($pdo)['allow'] ?? null;
$after = fn (int $id, string $to, string $ev) => $S::after($pdo, ['ok' => true, 'from' => 'Verifying', 'to' => $to, 'line' => '', 'no' => $no($id), 'id' => $id, 'event' => $ev], 'test');
$far = '2027-01-10 00:00:00'; $soon = '2026-12-28 00:00:00';

try {
    // ---- 1. two tickets run through, by the event ------------------------------------------------------------------------------------------
    $fresh();
    $a = $mk('A: has the turn', 3, 1, $far); $c = $mk('C: older, lower in the order', 2, 1, $soon, true); $b = $mk('B: next, higher tier', 2, 3, $far, true);
    $pause([$a]);
    $ok('the file names who starts: its ticket has the turn, the others wait', $allow() === [$a] && $R::paused($a, $pdo) === '' && $R::advance($pdo) === 0 && $turnLines() === 0);
    $ok('a held ticket says why it waits and whose turn it is', $R::paused($b, $pdo) === 'paused: ' . $why . '. It is ' . $no($a) . '\'s turn; this ticket\'s tasks run by themselves when its turn comes.', $R::paused($b, $pdo));
    $set($a, 'Escalated', ', tier = 5');
    $ok('an Escalated ticket keeps its turn (Tier V included)', $R::advance($pdo) === 0 && $allow() === [$a]);
    $set($a, 'Resolved'); $after($a, 'Resolved', 'verify_pass');
    $ok('A Resolved: B is the allowed one at the event, by the queue\'s order (highest tier), not the oldest', $allow() === [$b], $allow());
    $ok('A\'s line names its end, who is next and how it comes back', count($l = $lines($a, 'Its turn is over%')) === 1 && $l[0]['body'] === 'Its turn is over (Resolved). Next: ' . $no($b) . '. If it is reopened, it takes its place in the queue\'s order again.' && $l[0]['agent'] === 'the system' && $l[0]['kind'] === 'action', $l);
    $ok('B\'s line says it is its turn and why', count($l = $lines($b, 'It is this ticket\'s turn%')) === 1 && $l[0]['body'] === 'It is this ticket\'s turn. Any task that is ready runs by itself now. ' . $no($a) . '\'s turn is over (Resolved), and this is next in the queue\'s order.' && $l[0]['agent'] === 'the system' && $l[0]['kind'] === 'action', $l);
    $ok('neither line is a question (nothing waits on anyone for it)', (int) $pdo->query("SELECT COUNT(*) FROM support_thread WHERE evidence LIKE '%\"turn\"%' AND evidence LIKE '%question%'")->fetchColumn() === 0);
    $tb = $pdo->query("SELECT * FROM support_tasks WHERE ticket_id = $b AND action = 'build'")->fetch(PDO::FETCH_ASSOC); $tc = $pdo->query("SELECT * FROM support_tasks WHERE ticket_id = $c AND action = 'build'")->fetch(PDO::FETCH_ASSOC);
    $ok('B\'s ready task is taken up at once; C\'s is untouched', ($tb['status'] !== 'Queued' || $tb['next_step'] !== '' || $tb['call_id'] !== '') && strpos((string) $tb['next_step'], 'paused') === false && $tc['status'] === 'Queued' && $tc['next_step'] === '' && $tc['call_id'] === '' && !in_array($c, $sent, true), [$tb, $tc, $sent]);
    $ok('C\'s task now says it is B\'s turn', strpos($R::agentLine($tc, $pdo), 'Builder · Queued: the support queue is paused: ' . $why . '. It is ' . $no($b) . '\'s turn;') === 0, $R::agentLine($tc, $pdo));
    $was = $turnLines(); $R::advance($pdo); $S::passTurn($pdo);
    $ok('a second pass writes nothing', $allow() === [$b] && $turnLines() === $was);
    $set($b, 'Closed'); $after($b, 'Closed', 'three_days');
    $ok('B Closed: C is next, and its line says so', $allow() === [$c] && strpos((string) ($lines($c, 'It is this ticket\'s turn%')[0]['body'] ?? ''), $no($b) . '\'s turn is over (Closed)') !== false && strpos((string) ($lines($b, 'Its turn is over%')[0]['body'] ?? ''), 'Its turn is over (Closed). Next: ' . $no($c)) === 0, [$allow(), $lines($b, '%')]);
    $ok('the pause file itself is never written by code', json_decode((string) file_get_contents($pf), true)['allow'] === [$a]);

    // ---- 2. the clock catches up an event that was missed ------------------------------------------------------------------------------------
    $fresh();
    $a = $mk('A', 3, 1, $far); $b = $mk('B: no task of its own, so only the turn line is new', 2, 1, $soon); $pause([$a]);
    $pdo->exec("UPDATE support_tickets SET at = '2026-12-01 00:00:00', status_at = '2026-12-01 00:00:00' WHERE id = $b"); $pdo->exec("UPDATE support_thread SET at = '2026-12-01 00:00:00'"); $pdo->exec("UPDATE support_tasks SET at = '2026-12-01 00:00:00'");
    $set($a, 'Resolved', ', status_at = UTC_TIMESTAMP()');
    $o = $S::tick($pdo, null, fn () => 'sent', fn () => ['ok' => true]);
    $t = $S::ticket($pdo, $b);
    $ok('one clock run passes a missed turn', $allow() === [$b] && count($lines($b, 'It is this ticket\'s turn%')) === 1, [$allow(), $o]);
    $ok('and that run raises no "time exceeded" on the ticket it gave the turn', (string) $t['status'] !== 'Escalated' && (int) $t['priority'] === 2, [$t['status'], $t['priority'], $o]);
    $was = $turnLines(); $S::tick($pdo, null, fn () => 'sent', fn () => ['ok' => true]);
    $ok('the next clock run writes nothing more about turns', $turnLines() === $was);

    // ---- 3. several processes at once, the first-ever row included -----------------------------------------------------------------------------
    foreach (['the first-ever row' => true, 'a row that exists' => false] as $w => $first) {
        $fresh(); $a = $mk('A', 3, 1, $far); $b = $mk('B', 2, 1, $soon); $c = $mk('C', 2, 1, $far); $pause([$a]);
        if (!$first) { $pdo->exec("CREATE TABLE IF NOT EXISTS site_release_settings (k VARCHAR(40) NOT NULL PRIMARY KEY, v TEXT NOT NULL) ENGINE=InnoDB"); $pdo->exec("INSERT INTO site_release_settings VALUES ('support_turn', '{}')"); }
        $set($a, 'Resolved'); $at = (string) (microtime(true) + 0.6); $ps = []; $res = [];
        for ($i = 0; $i < 4; $i++) $ps[] = popen(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' ' . escapeshellarg($app) . ' child ' . $at . ' 2>&1', 'r');
        foreach ($ps as $p) { $res[] = trim((string) stream_get_contents($p)); pclose($p); }
        $ok('four processes at once, ' . $w . ': one pass, one line on each ticket', $allow() === [$b] && !array_filter($res, fn ($x) => !in_array($x, ['0', (string) $b], true)) && count(array_keys($res, (string) $b, true)) === 1 && $turnLines() === 2 && !$lines($c, 'It is this%'), $res);
    }

    // the event and the clock at the same moment: a task is sent once (a sent task stays Queued until its run starts)
    $fresh(); $a = $mk('A', 3, 1, $far); $b = $mk('B', 2, 1, $soon); $pause([$a]); $set($a, 'Resolved');
    for ($i = 0; $i < 4; $i++) $pdo->exec("INSERT INTO support_tasks (ticket_id, at, task, action, agent, status, call_id, next_step) VALUES ($b, UTC_TIMESTAMP(), 'Plan part $i', 'plan', 'Project Manager', 'Queued', '', '')");
    $f = tempnam(sys_get_temp_dir(), 'turn'); $at = (string) (microtime(true) + 0.6); $ps = [];
    foreach (['event', 'clock', 'clock'] as $k) $ps[] = popen(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' ' . escapeshellarg($app) . ' send ' . $at . ' ' . $k . ' ' . escapeshellarg($f) . ' 2>&1', 'r');
    $res = []; foreach ($ps as $p) { $res[] = trim((string) stream_get_contents($p)); pclose($p); }
    $was = array_map('intval', file($f, FILE_IGNORE_NEW_LINES)); unlink($f); sort($was); $want = array_map('intval', $pdo->query("SELECT id FROM support_tasks WHERE ticket_id = $b ORDER BY id")->fetchAll(PDO::FETCH_COLUMN));
    if (class_exists('SupportRun') && method_exists('SupportRun', 'placesHeld'))   // sm-queue-six-tickets (#407 move 4747 §2.5): a ticket holding its place runs one paid task at a time
        $ok('the event and two clock runs at once: the ticket\'s first ready task is sent once, its other three wait for it (one paid task at a time)', $was === [$want[0]] && count($want) === 4 && (int) $pdo->query("SELECT COUNT(*) FROM support_tasks WHERE ticket_id = $b AND status = 'Queued' AND call_id = ''")->fetchColumn() === 3, [$was, $want, $res]);
    else $ok('the event and two clock runs at once: each ready task is sent once', $was === $want && count($want) === 4, [$was, $want, $res]);
    // every lane goes through that one lock (a build job is paid for)
    $pdo->exec("INSERT INTO support_tasks (ticket_id, at, task, action, agent, status, call_id, next_step) VALUES ($b, UTC_TIMESTAMP(), 'Build it', 'build', 'Builder', 'Queued', '', '')"); $tb = (int) $pdo->lastInsertId();
    $other = $con(); $name = $other->query("SELECT CONCAT('tv-st-', LEFT(MD5(DATABASE()), 12), '-', $tb)")->fetchColumn(); $other->query("SELECT GET_LOCK('$name', 0)")->fetchColumn();
    $r = $R::onTask($pdo, $tb); $row = $pdo->query("SELECT status, call_id, next_step, tries FROM support_tasks WHERE id = $tb")->fetch(PDO::FETCH_NUM);
    $ok('a build task another process is starting is left alone', $r === 'another process is starting it' && $row[0] === 'Queued' && $row[1] === '' && $row[2] === '' && (int) $row[3] === 0, [$r, $row]);
    $other = null; $pdo->exec("UPDATE support_tasks SET call_id = 'rel-st$tb-261225000000' WHERE id = $tb");
    $ok('and one already on its call is not sent again', strpos($r = $R::onTask($pdo, $tb), 'already sent') === 0 && $pdo->query("SELECT call_id FROM support_tasks WHERE id = $tb")->fetchColumn() === "rel-st$tb-261225000000", $r);

    // ---- 4. where it must do nothing ------------------------------------------------------------------------------------------------------------
    $fresh(); $a = $mk('A', 3, 1, $far); $b = $mk('B', 2, 1, $soon); $pause([$a]); $set($a, 'Resolved');
    $pdo->beginTransaction(); $r = $R::advance($pdo); $in = $pdo->inTransaction(); $pdo->rollBack();
    $ok('inside a caller\'s transaction: nothing passes and the transaction is left as it was', $r === 0 && $in && $turnLines() === 0);
    $R::$staging = true; $r = $R::advance($pdo); $R::$staging = false;
    $ok('staging never passes the turn', $r === 0 && $turnLines() === 0 && $allow() === [$a]);
    $R::$staging = null; $here = null; try { require_once $app . '/lib/StagingGate.php'; $here = StagingGate::here(); } catch (Throwable $x) {} $R::$staging = false;
    $ok('staging is read from the site\'s own StagingGate', is_bool($here), $here);
    $pdo->exec('DROP TABLE IF EXISTS site_release_settings'); $pdo->exec('CREATE TABLE site_release_settings (k VARCHAR(40) NOT NULL PRIMARY KEY, other TEXT)');
    $threw = false; try { $R::advance($pdo); } catch (Throwable $x) { $threw = true; }
    $pdo->exec('DROP TABLE site_release_settings'); $pdo->exec("CREATE TABLE site_release_settings (k VARCHAR(40) NOT NULL PRIMARY KEY, v TEXT NOT NULL) ENGINE=InnoDB PARTITION BY LIST COLUMNS(k) (PARTITION p VALUES IN ('another key'))");
    $gone = ''; try { $R::advance($pdo); } catch (Throwable $x) { $gone = $x->getMessage(); }   // the row can't be made, so it isn't there under the lock
    $ok('no row under the lock: it throws, never the file\'s list in its place', $gone === 'the turn could not be read' && !$pdo->inTransaction() && $turnLines() === 0, $gone);
    $pdo->exec('DROP TABLE site_release_settings'); $pdo->exec('CREATE TABLE site_release_settings (k VARCHAR(40) NOT NULL PRIMARY KEY, other TEXT)');
    $ok('a row that can\'t be read never passes the turn: it throws, no line is written', $threw && !$pdo->inTransaction() && $turnLines() === 0);
    $got = $S::passTurn($pdo);
    $ok('passTurn never throws on it, and works again once the row can be read', $got === [] && (function () use ($pdo, $S, $allow, $b) { $pdo->exec('DROP TABLE site_release_settings'); return $S::passTurn($pdo) === [$b] && $allow() === [$b]; })());

    // ---- 5. Pending -------------------------------------------------------------------------------------------------------------------------------
    $fresh(); $a = $mk('A', 3, 1, $far); $p = $mk('P: first in the order, Pending', 1, 5, $soon); $b = $mk('B', 2, 1, $soon); $pause([$a]);
    $set($p, 'Pending', ", pending_kind = 'requester', pending_detail = 'the photo of the sign'"); $set($a, 'Pending', ", pending_kind = 'ticket', pending_detail = '" . $no($p) . "'");
    $after($a, 'Pending', 'pend');
    $ok('Pending ends the turn; a Pending ticket is never picked', $allow() === [$b], $allow());
    $ok('its line names what it waits on and that it comes back into the order', ($lines($a, 'Its turn is over%')[0]['body'] ?? '') === 'Its turn is over (Pending: ' . $S::PENDING['ticket'] . ', ' . $no($p) . '). Next: ' . $no($b) . '. Once it resumes, it takes its place in the queue\'s order again.', $lines($a, 'Its turn is over%'));
    $ok('the next ticket\'s line keeps it short', strpos((string) $lines($b, 'It is this%')[0]['body'], $no($a) . '\'s turn is over (Pending), and this is next') !== false);
    $set($p, 'Resolving', ", pending_kind = '', pending_detail = ''");
    $ok('a Pending ticket that resumes does not take the turn back from the one that has it', $R::advance($pdo) === 0 && $allow() === [$b]);
    $set($b, 'Resolved'); $S::passTurn($pdo);
    $ok('it rejoins the order: it is next when that turn ends', $allow() === [$p], $allow());
    $set($a, 'Pending', ", pending_kind = 'ticket', pending_detail = '#$p'"); $set($p, 'Pending', ", pending_kind = 'date', pending_detail = 'the shop opens', pending_until = '2027-02-01 00:00:00'");
    $was = $turnLines(); $S::passTurn($pdo);
    $ok('nothing else can be picked: the turn stays where it is, with no line', $allow() === [$p] && $turnLines() === $was);
    $set($a, 'Resolving', ", pending_kind = '', pending_detail = ''"); $S::passTurn($pdo);
    $ok('and passes once one can', $allow() === [$a] && strpos((string) $lines($p, 'Its turn is over (Pending: ' . $S::PENDING['date'] . ', the shop opens)%')[0]['body'], 'Next: ' . $no($a)) !== false, [$allow(), $lines($p, 'Its%')]);
    $set($b, 'Resolving', ', priority = 1'); $set($a, 'Closed'); $S::passTurn($pdo);
    $ok('a reopened ticket takes its place in the order again', $allow() === [$b], $allow());

    // ---- 6. merged, several allowed, empty, no file ---------------------------------------------------------------------------------------------------
    $fresh(); $a = $mk('A', 3, 1, $far); $k = $mk('K: the keeper, last', 4, 1, $far); $b = $mk('B', 2, 1, $soon); $pause([$a]);
    $S::merge($pdo, $a, $k, 'test');
    $ok('merged: its turn is over at the merge, and its line says into which', $allow() === [$b] && ($lines($a, 'Its turn is over%')[0]['body'] ?? '') === 'Its turn is over (merged into ' . $no($k) . '). Next: ' . $no($b) . '.', [$allow(), $lines($a, 'Its%')]);
    $fresh(); $a = $mk('A', 3, 1, $far); $a2 = $mk('A2', 3, 1, $far); $b = $mk('B', 2, 1, $soon); $c = $mk('C', 2, 1, $far); $pause([$a, $a2]);
    $ok('two on the list: a held ticket names both', strpos($R::paused($b, $pdo), 'It is the turn of ' . $no($a) . ' and ' . $no($a2) . ';') !== false, $R::paused($b, $pdo));
    $set($a, 'Resolved'); $S::passTurn($pdo);
    $ok('two on the list: the turn passes only when both are done', $allow() === [$a, $a2] && $turnLines() === 0);
    $set($a2, 'Closed'); $S::passTurn($pdo);
    $ok('then to one ticket, with a line on each of the three', $allow() === [$b] && $turnLines() === 3 && strpos((string) $lines($b, 'It is this%')[0]['body'], $no($a) . '\'s turn is over (Resolved) and ' . $no($a2) . '\'s turn is over (Closed), and this is next') !== false, [$allow(), $lines($b, 'It is this%')]);
    $pause([]);
    $ok('an empty list is a full stop: nothing runs, nothing passes, and it says so', $R::advance($pdo) === 0 && $R::pauseSql('k.id', $pdo) === ' AND 1 = 0' && strpos($R::paused($b, $pdo), 'No ticket has a turn; a ticket\'s tasks run once a release names it or ends the pause.') !== false, $R::paused($b, $pdo));
    $put(null);
    $ok('no pause: every ticket runs and nothing passes', $R::advance($pdo) === 0 && $R::paused($b, $pdo) === '' && $R::pauseSql('k.id', $pdo) === '');

    // ---- 7. the file is the switch ---------------------------------------------------------------------------------------------------------------------
    $pause([$a, $a2]);
    $ok('the same pause again: the turn is where it was', $allow() === [$b]);
    $pause([$a, $a2], JSON_PRETTY_PRINT);
    $ok('the file laid out differently changes nothing', $allow() === [$b]);
    $pause([$c]);
    $ok('a release that edits the list starts the turn again from its own list', $allow() === [$c], $allow());
    $put(['why' => $why . ', again', 'since' => $since, 'allow' => [$a, $a2]]); $S::passTurn($pdo);
    $ok('a new pause that names finished tickets starts at the first open one', $allow() === [$b], $allow());
    $ok('with no database asked, the file\'s own list is read (never a guess)', $R::pause()['allow'] === [$a, $a2] && strpos($R::paused($b), 'It is another ticket\'s turn; this ticket\'s tasks run by themselves when its turn comes.') !== false, $R::paused($b));

    // ---- 8. nothing open, then a new ticket -----------------------------------------------------------------------------------------------------------------
    $fresh(); $a = $mk('A', 3, 1, $far); $pause([$a]); $set($a, 'Resolved'); $S::passTurn($pdo);
    $ok('nothing open: the turn stays, no line', $allow() === [$a] && $turnLines() === 0);
    $b = $mk('B', 4, 1, $far); $S::tick($pdo, null, fn () => 'sent', fn () => ['ok' => true]);
    $ok('a ticket opened later gets it on the clock\'s next run', $allow() === [$b], $allow());

    // ---- 9. the new ticket finishes while it is being started ---------------------------------------------------------------------------------------------
    $fresh(); $a = $mk('A', 3, 1, $far); $b = $mk('B', 1, 1, $soon, true); $c = $mk('C', 2, 1, $soon); $pause([$a]); $set($a, 'Resolved');
    $R::$sender = function (string $ev, array $p) use (&$sent, $set, $after, $b) { $sent[] = (int) ($p['ticket'] ?? 0); if ((int) ($p['ticket'] ?? 0) === $b) { $set($b, 'Resolved'); $after($b, 'Resolved', 'verify_pass'); } return ''; };
    $pdo->exec("UPDATE support_tasks SET action = 'plan', agent = 'Project Manager' WHERE ticket_id = $b");
    $got = $S::passTurn($pdo);
    $ok('a ticket that finishes while it is being started passes the turn on in the same call', $got === [$b, $c] && $allow() === [$c] && $turnLines() === 4, [$got, $allow(), $turnLines(), $sent]);
    $R::$sender = function (string $ev, array $p) use (&$sent) { $sent[] = (int) ($p['ticket'] ?? 0); return ''; };

    // ---- 10. the order is the list's own -------------------------------------------------------------------------------------------------------------------
    $fresh(); $a = $mk('A', 4, 1, $far); $pause([$a]);
    $ids = []; foreach ([[2, 1, $far], [1, 1, $far], [1, 4, $far], [1, 4, $soon], [1, 4, $soon], [3, 5, $soon], [1, 5, $soon]] as $x) $ids[] = $mk('T', $x[0], $x[1], $x[2]);
    $set(end($ids), 'Pending', ", pending_kind = 'requester', pending_detail = 'x'"); $set($a, 'Resolved');
    $m = $mk('Merged, else first in the order', 1, 5, $soon); $pdo->exec("UPDATE support_tickets SET merged_into = {$ids[0]} WHERE id = $m");
    $ok('a merged ticket is never the next one', (int) $S::nextInOrder($pdo)['id'] === $ids[3], $S::nextInOrder($pdo)['id']);
    $list = array_values(array_filter($S::listPage($pdo, ['status' => 'open'], 50, 0)['rows'], fn ($r) => $r['status'] !== 'Pending')); $S::passTurn($pdo);
    $ok('Critical first, then highest tier, then soonest due, then oldest', $allow() === [$ids[3]], [$allow(), $ids]);
    $ok('the pick is the queue list\'s own first row that isn\'t Pending', $allow() === [(int) $list[0]['id']]);
    $seq = []; for ($i = 0; $i < 6; $i++) { $seq[] = $allow()[0]; $set($allow()[0], 'Resolved'); $S::passTurn($pdo); }
    $ok('ticket by ticket, the whole queue runs in the list\'s order', $seq === array_map(fn ($r) => (int) $r['id'], $list), [$seq, array_column($list, 'id')]);

    // ---- 11. a release goes live --------------------------------------------------------------------------------------------------------------------------------
    $fresh(); $a = $mk('A', 3, 1, $far); $b = $mk('B', 2, 1, $soon, true); $pause([$a]); $set($a, 'Resolved');
    $S::onReleaseLive($pdo, ['id' => 900, 'state' => 'live', 'zip_name' => 'other.zip', 'files' => ['website/x.php' => 1]]);
    $r0 = $allow();
    $pdo->exec("INSERT INTO support_tasks (ticket_id, at, task, action, agent, status, call_id, next_step) VALUES ($b, UTC_TIMESTAMP(), 'Plan it', 'plan', 'Project Manager', 'No-go', '', 'No-go: no runner for Project Manager: the call to its session was refused: GitHub said 422 client_payload is too large')");
    $live = $S::onReleaseLive($pdo, ['id' => 901, 'state' => 'live', 'zip_name' => 'support-queue-turn-2426.zip', 'files' => ['app/lib/SupportRun.php' => 1]]);
    $ok('a release of the queue\'s own code passes a turn that is over at its Live event; another release does not', $r0 === [$a] && $allow() === [$b], [$r0, $allow()]);
    $ok('and that same event reads the ticket that got the turn (its machinery\'s stop is run again)', isset($live[$b]) && count($lines($b, 'Release #901 (support-queue-turn-2426) went live: the ticket was read again at once%')) === 1, $live);

    // ---- 11b. the ticket that gets the turn is read again: derive, its next Verify, its Unread items -----------------------------------------
    $R::$runnerState = fn (string $f): ?string => 'active'; $evs = []; $R::$sender = function (string $ev, array $p) use (&$evs) { $evs[] = $ev . ':' . ($p['ticket'] ?? 0); return ''; };
    $done = fn (int $id) => $pdo->exec("INSERT INTO support_tasks (ticket_id, at, task, action, agent, status, done_at, call_id, next_step, evidence) VALUES ($id, UTC_TIMESTAMP(), 'Package, release and byte check', 'release', 'Release & QA Engineering Lead', 'Done', UTC_TIMESTAMP(), '', '', 'release #837 live, byte-checked')");
    $fresh(); $a = $mk('A', 3, 1, $far); $b = $mk('B: held before its steps were set', 2, 1, $soon); $done($b); $pause([$a]); $set($a, 'Resolved');
    $S::$follow = true; $S::passTurn($pdo); $S::$follow = false;
    $k = $pdo->query("SELECT task FROM support_tasks WHERE ticket_id = $b ORDER BY id")->fetchAll(PDO::FETCH_COLUMN);
    $ok('read again: its status\'s own steps are on it at once (derive)', $allow() === [$b] && count($k) > 1, [$k, $S::ticket($pdo, $b)['status']]);
    $fresh(); $a = $mk('A', 3, 1, $far); $b = $mk('B: its Done-when changed while it was held', 2, 1, $soon); $done($b); $pause([$a]); $set($b, 'Escalated');
    $R::applyActions($pdo, $b, [['type' => 'set_field', 'field' => 'done_when', 'value' => 'the hours page shows Monday', 'cite' => 'the plan', 'reason' => 'clearer']], 'test', 'agent');
    $set($b, 'Verifying'); $set($a, 'Resolved'); $evs = []; $S::passTurn($pdo);
    $ok('read again: a Done-when changed while it was held is verified at once (nextVerify)', in_array('support-verify:' . $b, $evs, true), [$evs, array_column($lines($b, '%'), 'body')]);
    $fresh(); $a = $mk('A', 3, 1, $far); $b = $mk('B: an item code could not read', 2, 1, $soon); $done($b); $pause([$a]); $set($b, 'Verifying'); $set($a, 'Resolved');
    $S::line($pdo, $b, 'action', 'support-live-read (workflow run 5)', 'Verify item 1 of 1 (call sv-' . $b . '-261225000000): Unread: Item K · Evidence: not read');
    $S::passTurn($pdo);
    $ok('read again: an Unread item becomes its reader\'s task (unreadTasks)', (int) $pdo->query("SELECT COUNT(*) FROM support_tasks WHERE ticket_id = $b AND task LIKE 'Read Done-when item 1 (Verify Unread%'")->fetchColumn() === 1);
    $R::$sender = function (string $ev, array $p) use (&$sent) { $sent[] = (int) ($p['ticket'] ?? 0); return ''; };
    $fresh(); $a = $mk('A', 3, 1, $far); $b = $mk('B', 2, 1, $soon); $pause([$a]); $set($a, 'Resolved'); $S::passTurn($pdo);

    // ---- 12. what the ticket page says ----------------------------------------------------------------------------------------------------------------------------
    $ok('a ticket with the turn never shows the pause\'s stored reason', $R::agentLine(['agent' => 'Builder', 'status' => 'Queued', 'ticket_id' => $b, 'call_id' => '', 'next_step' => 'Queued: the support queue is paused: old words'], $pdo) === 'Builder · Queued: starting');
    $ok('asked of no ticket, it speaks of other tickets', strpos($R::paused(0, $pdo), 'It is ' . $no($b) . '\'s turn; other tickets\' tasks run by themselves when their turn comes.') !== false, $R::paused(0, $pdo));
    $page = (string) file_get_contents($app . '/admin/support-ticket-console.php');
    $ok('the ticket page asks with the database, so it names the turn as it is now', strpos($page, 'SupportRun::agentLine($k, $pdo)') !== false);
    $src = (string) file_get_contents($app . '/lib/SupportRun.php') . (string) file_get_contents($app . '/lib/SupportQueue.php');
    $ok('no caller in the queue\'s code reads the pause without the database', preg_match_all('/(?:self|SupportRun)::(?:paused|pauseSql)\((?![^;{]{0,60}\$pdo\))/', $src) === 0);

    // ---- 13. the live file as it is today -----------------------------------------------------------------------------------------------------------------------------
    if ($kept !== null && (json_decode($kept, true)['together'] ?? false) !== true) {   // #2532: a together file runs its list at once (test_support_allow_list.php)
        $d = json_decode($kept, true); $fresh(); file_put_contents($pf, $kept);
        $t1 = $mk('one', 4, 1, $far); $t2 = $mk('two', 2, 1, $soon); $t3 = $mk('three', 1, 5, $soon); $t4 = $mk('four', 1, 1, $soon); $set($t1, 'Closed'); $set($t2, 'Resolved');
        $S::passTurn($pdo);
        $ok('the live pause file (ticket 2, Resolved) starts at the first open ticket in the queue\'s order', ($d['allow'] ?? null) === [2] && $allow() === [$t3] && count($lines(2, 'Its turn is over (Resolved). Next: ' . $no($t3) . '%')) === 1, [$d['allow'] ?? null, $allow()]);
    }
} finally {
    if ($kept === null) @unlink($pf); else file_put_contents($pf, $kept);
}
$ok('the copy\'s pause file is put back as it was', ($kept === null && !is_file($pf)) || ($kept !== null && (string) file_get_contents($pf) === $kept));
echo $fails ? "$fails of $n FAILED\n" : "all $n passed\n";
exit($fails ? 1 : 0);
