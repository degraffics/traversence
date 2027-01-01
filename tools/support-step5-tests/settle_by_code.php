<?php
// #407 sm-diagnosing-backlog (move 1655; the CTO): what code settles in Diagnosing with no session (app/lib/SupportSettle.php). A word-for-word duplicate
// machine alert merges into the oldest; a stuck-task alert whose task is no longer stuck closes with the record read; a machine's or a session's question
// that the Diagnostic's ADR check by code found already set closes citing its sources. Each has its reason on the thread and an Undo on its line; a
// person can't make code's own moves; a ticket with a Running task, a restricted one, a Founder's question and a different number are left alone; the
// event path (the Diagnostic task) settles before anything is sent; the clock's tick counts what it settled. The rework (support moves 1706, 1717):
// the sweep reads only tickets a rule can reach and moves past what it read (no starving an older alert behind LIMIT that stay); a task that starts
// between the read and the move stops it, and so does one sent to its session and not yet started (move 1770); a failed Undo line rolls its move
// back (no move stands without its Undo).
// Real SupportQueue/SupportRun on MariaDB. Run it on a copy of the site, never the live folder.
//   MYSQL_TEST_DSN=… php settle_by_code.php <site root copy>/app
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/');
if (!is_file($app . '/lib/SupportRun.php')) { fwrite(STDERR, "usage: php settle_by_code.php <site root copy>/app\n"); exit(2); }
require_once __DIR__ . '/../test-db.php';
$dsn = getenv('MYSQL_TEST_DSN') ?: ''; if ($dsn === '') { fwrite(STDERR, "set MYSQL_TEST_DSN\n"); exit(2); }
putenv('TV_TEST=1');
require_once $app . '/lib/SupportIntake.php'; require_once $app . '/lib/SupportRun.php';
$pdo = new PDO($dsn, getenv('MYSQL_TEST_USER') ?: 'root', getenv('MYSQL_TEST_PASS') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
foreach (['support_tickets', 'support_ticket_seq', 'support_tasks', 'support_thread', 'support_ticket_links', 'support_moves_applied', 'support_settle_backup'] as $t) $pdo->exec('DROP TABLE IF EXISTS ' . $t);
SupportQueue::reset();
$fails = 0; $n = 0;
$ok = function (string $name, bool $c, $got = null) use (&$fails, &$n) { $n++; echo ($c ? 'PASS ' : 'FAIL ') . $name . (!$c && $got !== null ? ' — ' . mb_substr(json_encode($got, JSON_UNESCAPED_UNICODE), 0, 500) : '') . "\n"; if (!$c) $fails++; };
$S = 'SupportQueue'; $R = 'SupportRun';
if (!is_file($app . '/lib/SupportSettle.php')) { $ok('app/lib/SupportSettle.php is there', false); echo "$fails of $n failed\n"; exit(1); }
require_once $app . '/lib/SupportSettle.php';
$pf = $app . '/data/support-paused.json'; $kept = is_file($pf) ? (string) file_get_contents($pf) : null;
@mkdir(dirname($pf), 0777, true); file_put_contents($pf, json_encode(['off' => true, 'off_why' => 'test', 'why' => 'test', 'since' => '2026-12-23T15:40:00Z', 'allow' => [], 'together' => true]));
$sent = []; $R::$sender = function (string $ev, array $p) use (&$sent) { $sent[] = (int) ($p['task'] ?? 0); return ''; };
$R::$runnerState = fn (string $f) => 'active';
$S::$adrSeam = fn (array $t) => ['answer' => 'open', 'line' => 'nothing set for this', 'by' => 'test', 'src' => []];
$S::$follow = false;
$area = $S::areas()[0];
$tk = fn (int $id) => $S::ticket($pdo, $id);
// a ticket in Diagnosing with no task of its own (the playbook's are set aside: each case adds what it needs)
$mk = function (string $channel, string $category, string $subject, string $request, string $key = '', string $vis = 'staff') use ($pdo, $S, $area, &$sent) {
    $was = $sent;
    $id = $S::open($pdo, ['channel' => $channel, 'category' => $category, 'area' => $area, 'subject' => $subject, 'request' => $request, 'sent_by' => 'Test', 'priority' => 3, 'tier' => 1], 'Code');
    $pdo->exec("DELETE FROM support_tasks WHERE ticket_id = " . (int) $id);
    $pdo->prepare("UPDATE support_tickets SET visibility = ?, intake_key = ?, status = 'Diagnosing', capacity_wait = 0 WHERE id = ?")->execute([$vis, $key, $id]);
    $sent = $was; return $id;
};
$task = fn (int $id) => $pdo->query("SELECT * FROM support_tasks WHERE id = $id")->fetch(PDO::FETCH_ASSOC);
$add = function (int $t, string $what, string $status = 'Queued', string $action = 'diagnose') use ($pdo, $S, &$sent) { $was = $sent; $id = $S::addTask($pdo, $t, $what, $action, 'Project Manager', 'Code'); $sent = $was; $pdo->prepare("UPDATE support_tasks SET status = ?, call_id = '', next_step = '', done_at = NULL, evidence = NULL WHERE id = ?")->execute([$status, $id]); return $id; };
$undoLine = function (int $t, string $type) use ($pdo) { $q = $pdo->prepare("SELECT * FROM support_thread WHERE ticket_id = ? AND undo_data LIKE ? ORDER BY id DESC LIMIT 1"); $q->execute([$t, '%"' . $type . '"%']); return $q->fetch(PDO::FETCH_ASSOC) ?: null; };
$undo = fn (int $t, int $line) => $R::applyActions($pdo, $t, [['type' => 'undo', 'line_id' => $line, 'reason' => 'test: a person undoes it']], 'Project Manager', 'page');

try {
    $S::ensure($pdo);
    $ok('dates and times aside, the words compare equal', SupportSettle::norm('Domain recheck 2026-12-30 failed at 04:10 UTC') === SupportSettle::norm('domain  recheck 2026-12-31 failed at 05:22 UTC'));
    $ok('...a ticket number keeps its date', SupportSettle::norm('see TRV-20261230-00004') !== SupportSettle::norm('see TRV-20261231-00004'));

    // 1. duplicate machine alerts: the newer merges into the oldest, with its Undo on the kept ticket
    $a1 = $mk('System', 'Alert', 'The domain recheck failed', 'The domain recheck failed Detail: run of 2026-12-29', 'system:domain-recheck-2026-12-29');
    $a2 = $mk('System', 'Alert', 'The domain recheck failed', 'The domain recheck failed Detail: run of 2026-12-30', 'system:domain-recheck-2026-12-30');
    $a3 = $mk('System', 'Alert', 'The domain recheck failed', 'The domain recheck failed Detail: run of 2026-12-31', 'system:domain-recheck-2026-12-31');
    $b1 = $mk('System', 'Alert', 'A support task is stuck', 'A support task is stuck Detail: Task #5 stopped', 'system:stuck-later-1');
    $b2 = $mk('System', 'Alert', 'A support task is stuck', 'A support task is stuck Detail: Task #6 stopped', 'system:stuck-later-2');
    $c1 = $mk('System', 'Alert', 'The site share count failed', 'The site share count failed Detail: x', 'system:site-share-fault-1');
    $c2 = $mk('System', 'Alert', 'The site share count failed', 'The site share count failed Detail: x', 'system:site-share-fault-2', 'restricted');
    $d1 = $mk('Agent', 'Issue', 'Same words from a session', 'Please fix it', 'session:a');
    $d2 = $mk('Agent', 'Issue', 'Same words from a session', 'Please fix it', 'session:b');
    $run = $mk('System', 'Alert', 'The site share count failed', 'The site share count failed Detail: x', 'system:site-share-fault-3');
    $add($run, 'Read what raised the alert', 'Running');
    [$cnt, $words] = SupportSettle::sweep($pdo);
    $ok('the sweep merges the two newer domain alerts into the oldest', (int) $tk($a2)['merged_into'] === $a1 && (int) $tk($a3)['merged_into'] === $a1, [$tk($a2)['merged_into'], $tk($a3)['merged_into']]);
    $ok('...the oldest keeps them, open in Diagnosing', $tk($a1)['merged_into'] === null && $tk($a1)['status'] === 'Diagnosing');
    $ok('...two stuck-task alerts about different tasks are not merged', $tk($b1)['merged_into'] === null && $tk($b2)['merged_into'] === null);
    $ok('...a restricted ticket never merges with a staff one', $tk($c2)['merged_into'] === null && $tk($c1)['merged_into'] === null);
    $ok('...a session\'s tickets are not machine alerts: left alone', $tk($d2)['merged_into'] === null && $tk($d2)['status'] === 'Diagnosing');
    $ok('...a ticket with a Running task is left alone', $tk($run)['merged_into'] === null && $tk($run)['status'] === 'Diagnosing');
    $ok('...it counts what it settled', $cnt === 2 && isset($words[$a2], $words[$a3]), [$cnt, $words]);
    $l = $undoLine($a1, 'settle_merge');
    $ok('the kept ticket\'s line says why and offers Undo', $l !== null && strpos((string) $l['body'], 'Settled by code: ') === 0 && strpos((string) $l['body'], 'word for word') !== false, $l['body'] ?? null);
    $q = $pdo->prepare("SELECT body FROM support_thread WHERE ticket_id = ? AND body LIKE 'Merged into %' ORDER BY id DESC LIMIT 1"); $q->execute([$a3]);
    $ok('...the merged ticket\'s line names where it went and why', strpos((string) $q->fetchColumn(), 'a duplicate machine alert') !== false);
    $u = SupportRun::undoOf($l);
    $r = $undo($a1, (int) $l['id']);
    $ok('Undo on that line brings the merged ticket back on its own', $r[0]['ok'] && $tk((int) $u['old'])['merged_into'] === null && $tk((int) $u['old'])['status'] === 'Diagnosing', $r);
    $q = $pdo->prepare('SELECT * FROM support_thread WHERE ticket_id = ? ORDER BY id DESC LIMIT 1'); $q->execute([(int) $u['old']]); $nl = $q->fetch(PDO::FETCH_ASSOC);
    $ok('#407 (CTO move 2170): the ticket that came back has a line with its next step, Escalate as a button (no task of its own stopped)', $nl && $R::nextOf($nl) === ['run' => 0, 'escalate' => 1] && strpos((string) $nl['body'], 'Next: Escalate the ticket') !== false, $nl);
    $r = $undo($a1, (int) $l['id']);
    $ok('...and can\'t be undone twice', !$r[0]['ok'], $r);

    // 2. a stale alert: the stuck task is no longer stuck
    $host = $mk('Agent', 'Request', 'A ticket with a stuck task', 'work');
    $st = $add($host, 'Some step', 'No-go');
    $pdo->prepare('UPDATE support_tickets SET intake_key = ? WHERE id = ?')->execute(['system:stuck-task-' . $st, $b1]);
    SupportSettle::sweep($pdo);
    $ok('a stuck-task alert stays while its task is still No-go', $tk($b1)['status'] === 'Diagnosing');
    $pdo->prepare("UPDATE support_tasks SET status = 'Done' WHERE id = ?")->execute([$st]);
    SupportSettle::sweep($pdo);
    $b = $tk($b1);
    $ok('once the task is Done, the alert closes: its condition has cleared', $b['status'] === 'Closed', $b['status']);
    $ok('...its closed reason names the record read', strpos((string) $b['closed_reason'], 'support_tasks #' . $st) === 0 && strpos((string) $b['closed_reason'], 'no longer stuck') !== false, $b['closed_reason']);
    $q = $pdo->prepare("SELECT body FROM support_thread WHERE ticket_id = ? AND kind = 'status' ORDER BY id DESC LIMIT 1"); $q->execute([$b1]);
    $ok('...the status line is code\'s own words', strpos((string) $q->fetchColumn(), 'Closed: the alert\'s condition has cleared') === 0);
    $l = $undoLine($b1, 'settle_close');
    $pdo->prepare("INSERT INTO support_tasks (ticket_id, at, task, action, agent, status, tries, next_step) VALUES (?, UTC_TIMESTAMP(), 'Read what raised the alert', 'task', 'Project Manager', 'No-go', 1, 'No-go: test · Question to Project Manager: run it again?')")->execute([$b1]);
    $b1stop = (int) $pdo->lastInsertId();   // #407 (CTO move 2170): a task of its own that stopped: the Undo points to its Run
    $r = $undo($b1, (int) $l['id']);
    $ok('Undo reopens it in Diagnosing, its closed reason cleared', $r[0]['ok'] && $tk($b1)['status'] === 'Diagnosing' && (string) $tk($b1)['closed_reason'] === '', [$r, $tk($b1)['status']]);
    $q = $pdo->prepare('SELECT * FROM support_thread WHERE id = ?'); $q->execute([(int) ($r[0]['line_id'] ?? 0)]); $ul = $q->fetch(PDO::FETCH_ASSOC);
    $ok('#407 (CTO move 2170): the Undo\'s line points to Run on its stopped task, or Escalate', $ul && $R::nextOf($ul) === ['run' => $b1stop, 'escalate' => 1] && strpos((string) $ul['body'], 'Next: Run its stopped task again, or Escalate the ticket.') !== false, $ul);
    $ok('...and Run does it (the button\'s action, SupportRun::rerun)', strpos($R::rerun($pdo, $b1stop, $b1), 'Run: ') === 0 && $task($b1stop)['status'] !== 'No-go', $task($b1stop));
    $pdo->prepare("UPDATE support_tasks SET status = 'Done', call_id = '' WHERE id = ?")->execute([$b1stop]);
    $ok('...and can\'t be undone twice', !$undo($b1, (int) $l['id'])[0]['ok']);
    $r = $R::applyActions($pdo, $b2, [['type' => 'move', 'event' => 'closed_cleared', 'reason' => 'I say so', 'cite' => 'x']], 'Project Manager', 'page');
    $ok('a person can\'t make code\'s own move', !$r[0]['ok'] && $tk($b2)['status'] === 'Diagnosing', $r);
    $pdo->prepare('UPDATE support_tickets SET intake_key = ? WHERE id = ?')->execute(['system:stuck-task-987654', $b2]);
    SupportSettle::sweep($pdo);
    $ok('a stuck-task alert whose task is gone closes too', $tk($b2)['status'] === 'Closed' && strpos((string) $tk($b2)['closed_reason'], 'no longer exists') !== false, $tk($b2)['closed_reason']);

    // 3. already set: a session's or machine's question the ADR check by code found set
    $line = function (int $t, string $ans, string $by, array $src) use ($pdo, $S) { $S::line($pdo, $t, 'action', 'the system', 'Diagnostic run 1: ADR check (Go): already set: 0184 §2', '', '', '', null, '', (string) json_encode(['answer' => $ans, 'by' => $by, 'sources' => $src])); };
    $q1 = $mk('Agent', 'Question', 'How long may a ticket sit in Diagnosing?', 'asking', 'session:q1'); $line($q1, 'set', 'code', ['decisions/0184-the-support-queue.md §2']);
    $q2 = $mk('Founder', 'Question', 'How long may a ticket sit in Diagnosing?', 'asking', 'session:q2'); $line($q2, 'set', 'code', ['decisions/0184-the-support-queue.md §2']);
    $q3 = $mk('Agent', 'Question', 'Another question', 'asking', 'session:q3'); $line($q3, 'set', 'ai', ['decisions/0184-the-support-queue.md §2']);
    $q4 = $mk('Agent', 'Question', 'A third question', 'asking', 'session:q4'); $line($q4, 'open', 'code', []);
    SupportSettle::sweep($pdo);
    $ok('a session\'s question already set (by code, with sources) closes as already set', $tk($q1)['status'] === 'Closed' && strpos((string) $tk($q1)['closed_reason'], 'decisions/0184') === 0, $tk($q1)['closed_reason']);
    $ok('...the Founder\'s question is left for its reply', $tk($q2)['status'] === 'Diagnosing');
    $ok('...an "already set" by AI is left for a person', $tk($q3)['status'] === 'Diagnosing');
    $ok('...an open one is left alone', $tk($q4)['status'] === 'Diagnosing');
    $l = $undoLine($q1, 'settle_close');
    $r = $l !== null ? $undo($q1, (int) $l['id']) : [['ok' => false]];
    $ok('...its Undo reopens it', $r[0]['ok'] && $tk($q1)['status'] === 'Diagnosing');
    $q = $pdo->prepare('SELECT * FROM support_thread WHERE id = ?'); $q->execute([(int) ($r[0]['line_id'] ?? 0)]); $ul = $q->fetch(PDO::FETCH_ASSOC);
    $ok('#407 (CTO move 2170): ...and its line points to Escalate when no task is stopped', $ul && $R::nextOf($ul) === ['run' => 0, 'escalate' => 1] && strpos((string) $ul['body'], 'Next: Escalate the ticket') !== false, $ul);

    // 4. the event path: the Diagnostic task of a new duplicate alert settles it before anything is sent
    $e1 = $mk('System', 'Alert', 'The scheduler could not renew its jobs lock', 'The scheduler could not renew its jobs lock Detail: 2026-12-30 01:00', 'system:dispatcher-beat-jobs');
    $e2 = $mk('System', 'Alert', 'The scheduler could not renew its jobs lock', 'The scheduler could not renew its jobs lock Detail: 2026-12-31 02:00', 'system:dispatcher-beat-jobs-2');
    $rd = $add($e2, 'Read what raised the alert');
    $sent = []; $dt = $S::addTask($pdo, $e2, 'ADR and duplicate check (Diagnose steps 1-2)', 'diagnose', 'Project Manager', 'Code');   // addTask runs it at once (onTask)
    $ok('the Diagnostic task of a duplicate alert merges it', (int) $tk($e2)['merged_into'] === $e1, $tk($e2)['merged_into']);
    $ok('...its task is Done with what was settled', $task($dt)['status'] === 'Done' && strpos((string) $task($dt)['evidence'], 'Settled by code: merged into') === 0, $task($dt));
    $R::sweep($pdo);
    $ok('...nothing is sent for it', !in_array($dt, $sent, true), $sent);
    $sent = []; $R::sweep($pdo);
    $ok('...and the sweep sends nothing for its other task', !in_array($rd, $sent, true) && $task($rd)['status'] === 'Queued', [$sent, $task($rd)['status']]);

    // 5. the clock's tick runs the settle and says how many
    $f1 = $mk('System', 'Alert', 'support-packet: no file', 'support-packet: no file', 'system:support-packet-20261230');
    $f2 = $mk('System', 'Alert', 'support-packet: no file', 'support-packet: no file', 'system:support-packet-20261231');
    $out = $S::tick($pdo);
    $ok('the tick settles the rest and counts it', (int) $tk($f2)['merged_into'] === $f1 && (int) ($out['settled'] ?? -1) >= 1, $out['settled'] ?? null);

    // 6. a task that starts between the read and the move (move 1717): the move's transaction re-reads the tasks and stops
    $ok('the settle has its test seam between the read and the move', property_exists('SupportSettle', 'beforeMove'));
    if (property_exists('SupportSettle', 'beforeMove')) {
    $m1 = $mk('System', 'Alert', 'The mail queue stalled', 'The mail queue stalled Detail: 2026-12-30', 'system:mail-stall-1');
    $m2 = $mk('System', 'Alert', 'The mail queue stalled', 'The mail queue stalled Detail: 2026-12-31', 'system:mail-stall-2');
    $mt = $add($m2, 'Read what raised the alert');
    SupportSettle::$beforeMove = function (PDO $p, int $id) use ($mt, $m2) { if ($id === $m2) $p->prepare("UPDATE support_tasks SET status = 'Running' WHERE id = ?")->execute([$mt]); };
    $w = SupportSettle::one($pdo, $m2);
    $ok('a task that starts mid-settle stops the merge', $w === '' && $tk($m2)['merged_into'] === null && $undoLine($m1, 'settle_merge') === null, [$w, $tk($m2)['merged_into']]);
    $q = $pdo->prepare("SELECT COUNT(*) FROM support_thread WHERE ticket_id = ? AND body LIKE 'Merged into %'"); $q->execute([$m2]);
    $ok('...and leaves no line of it', (int) $q->fetchColumn() === 0);
    $sh = $mk('Agent', 'Request', 'Another ticket with a stuck task', 'work'); $sk = $add($sh, 'Some step', 'Done');
    $g1 = $mk('System', 'Alert', 'A support task is stuck', 'A support task is stuck Detail: Task #' . $sk . ' stopped', 'system:stuck-task-' . $sk);
    $gt = $add($g1, 'Read what raised the alert');
    SupportSettle::$beforeMove = function (PDO $p, int $id) use ($gt, $g1) { if ($id === $g1) $p->prepare("UPDATE support_tasks SET status = 'Running' WHERE id = ?")->execute([$gt]); };
    $w = SupportSettle::one($pdo, $g1);
    $q = $pdo->prepare("SELECT COUNT(*) FROM support_thread WHERE ticket_id = ? AND kind = 'status' AND to_status = 'Closed'"); $q->execute([$g1]);
    $ok('a task that starts mid-settle stops the close', $w === '' && $tk($g1)['status'] === 'Diagnosing' && (int) $q->fetchColumn() === 0 && $undoLine($g1, 'settle_close') === null, [$w, $tk($g1)['status']]);
    SupportSettle::$beforeMove = null;
    $pdo->prepare("UPDATE support_tasks SET status = 'Queued' WHERE id IN (?, ?)")->execute([$mt, $gt]);
    $ok('...once it is no longer Running, the same move goes through', SupportSettle::one($pdo, $m2) !== '' && (int) $tk($m2)['merged_into'] === $m1 && SupportSettle::one($pdo, $g1) !== '' && $tk($g1)['status'] === 'Closed');
    }

    // 6b. a task sent to its session and not yet started (Queued with a call id, SupportRun::SENT; Release & QA's finding, move 1770) is busy too
    $sent1 = $mk('System', 'Alert', 'The feed import stalled', 'The feed import stalled Detail: 2026-12-30', 'system:feed-1');
    $sent2 = $mk('System', 'Alert', 'The feed import stalled', 'The feed import stalled Detail: 2026-12-31', 'system:feed-2');
    $stk = $add($sent2, 'Read what raised the alert');
    $pdo->prepare("UPDATE support_tasks SET call_id = 'st-test-sent', next_step = ? WHERE id = ?")->execute([SupportRun::SENT . ' (test)', $stk]);
    $rd6 = SupportSettle::sweep($pdo)[2] ?? [];
    $ok('a sent-not-started task keeps its ticket out of the sweep', !in_array($sent2, $rd6, true) && $tk($sent2)['merged_into'] === null, [$tk($sent2)['merged_into']]);
    $ok('...and one() leaves it alone', SupportSettle::one($pdo, $sent2) === '' && $tk($sent2)['merged_into'] === null);
    $sent3 = $mk('System', 'Alert', 'The feed import stalled', 'The feed import stalled Detail: 2027-01-01', 'system:feed-3');
    $rd3 = $add($sent3, 'Read what raised the alert');
    $dt3 = null; $sentNow = []; 
    $R::$sender = function (string $ev, array $p) use (&$sentNow) { $sentNow[] = (int) ($p['task'] ?? 0); return ''; };
    $pdo->prepare("UPDATE support_tasks SET call_id = 'st-test-sent3', next_step = ? WHERE id = ?")->execute([SupportRun::SENT . ' (test)', $rd3]);
    $dt3 = $S::addTask($pdo, $sent3, 'ADR and duplicate check (Diagnose steps 1-2)', 'diagnose', 'Project Manager', 'Code');   // the event path
    $ok('...the Diagnostic\'s event path does not settle a ticket with a sent task', $tk($sent3)['merged_into'] === null, $tk($sent3)['merged_into']);
    $R::$sender = function (string $ev, array $p) use (&$sent) { $sent[] = (int) ($p['task'] ?? 0); return ''; };
    if (property_exists('SupportSettle', 'beforeMove')) {
        $pdo->prepare("UPDATE support_tasks SET call_id = '', next_step = '' WHERE id = ?")->execute([$stk]);
        SupportSettle::$beforeMove = function (PDO $p, int $id) use ($stk, $sent2) { if ($id === $sent2) $p->prepare("UPDATE support_tasks SET call_id = 'st-test-sent-late', next_step = ? WHERE id = ?")->execute([SupportRun::SENT . ' (test)', $stk]); };
        $w = SupportSettle::one($pdo, $sent2);
        $ok('...and a task sent between the read and the move stops it inside the transaction', $w === '' && $tk($sent2)['merged_into'] === null && $undoLine($sent1, 'settle_merge') === null, [$w, $tk($sent2)['merged_into']]);
        SupportSettle::$beforeMove = null;
    }

    // 7. a failed Undo line (move 1717): the move rolls back with it, so no merge or close stands without its Undo
    $pdo->exec("CREATE TRIGGER settle_line_fails BEFORE INSERT ON support_thread FOR EACH ROW BEGIN IF NEW.body LIKE 'Settled by code:%' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'test: the line insert failed'; END IF; END");
    $h1 = $mk('System', 'Alert', 'The backup check failed', 'The backup check failed Detail: 2026-12-30', 'system:backup-1');
    $h2 = $mk('System', 'Alert', 'The backup check failed', 'The backup check failed Detail: 2026-12-31', 'system:backup-2');
    $w = SupportSettle::one($pdo, $h2);
    $q = $pdo->prepare("SELECT COUNT(*) FROM support_thread WHERE ticket_id IN (?, ?) AND body LIKE '%merged into%'"); $q->execute([$h1, $h2]); $hm = (int) $q->fetchColumn();
    $ok('a failed Undo line rolls the merge back', $w === '' && $tk($h2)['merged_into'] === null && $hm === 0, [$w, $tk($h2)['merged_into'], $hm]);
    $sh2 = $mk('Agent', 'Request', 'A third ticket with a stuck task', 'work'); $sk2 = $add($sh2, 'Some step', 'Done');
    $j1 = $mk('System', 'Alert', 'A support task is stuck', 'A support task is stuck Detail: Task #' . $sk2 . ' stopped', 'system:stuck-task-' . $sk2);
    $w = SupportSettle::one($pdo, $j1);
    $q = $pdo->prepare("SELECT COUNT(*) FROM support_thread WHERE ticket_id = ? AND kind = 'status' AND to_status = 'Closed'"); $q->execute([$j1]);
    $ok('a failed Undo line rolls the close back', $w === '' && $tk($j1)['status'] === 'Diagnosing' && (string) $tk($j1)['closed_reason'] === '' && (int) $q->fetchColumn() === 0, [$w, $tk($j1)['status']]);
    $pdo->exec('DROP TRIGGER settle_line_fails');
    $ok('...and the next run settles both, each with its Undo', SupportSettle::one($pdo, $h2) !== '' && $undoLine($h1, 'settle_merge') !== null && SupportSettle::one($pdo, $j1) !== '' && $undoLine($j1, 'settle_close') !== null);

    // 8. starvation (move 1706): more than LIMIT tickets that stay, all newer than a duplicate alert; Work-queue imports are never read
    $o1 = $mk('System', 'Alert', 'The search index is stale', 'The search index is stale Detail: 2026-12-30', 'system:index-1');
    $o2 = $mk('System', 'Alert', 'The search index is stale', 'The search index is stale Detail: 2026-12-31', 'system:index-2');
    $imports = []; for ($i = 0; $i < 80; $i++) $imports[] = $mk('Agent', $i % 2 ? 'Issue' : 'Request', 'An imported Work ticket ' . $i, 'Imported work ' . $i, 'work:' . $i);
    $stay = []; for ($i = 0; $i < SupportSettle::LIMIT + 5; $i++) $stay[] = $mk('System', 'Alert', 'A one-off alert number ' . $i . 'x', 'Nothing else says this ' . $i . 'x', 'system:one-off-' . $i);
    try { $pdo->exec('DELETE FROM support_settle_backup'); } catch (Throwable $x) { echo '';  }   // the cursor from the top (no table before the rework)
    $sw1 = SupportSettle::sweep($pdo); $read1 = $sw1[2] ?? [];
    $ok('the sweep reads LIMIT at a time, the newest first', count($read1) === SupportSettle::LIMIT && $read1[0] === max($stay), [count($read1), $read1[0] ?? null]);
    $ok('...and never a Work-queue import (no rule reaches them)', !array_intersect($read1, $imports));
    $ok('...the older duplicate is past the first read', $tk($o2)['merged_into'] === null);
    $swept = 1; while ($tk($o2)['merged_into'] === null && $swept < 4) { SupportSettle::sweep($pdo); $swept++; }
    $ok('...the cursor moves past what stayed, and the older duplicate is merged on the next run', (int) $tk($o2)['merged_into'] === $o1 && $swept === 2, [$swept, $tk($o2)['merged_into']]);
    $read3 = SupportSettle::sweep($pdo)[2] ?? [];
    $ok('...and it wraps to the top again', in_array(max($stay), $read3, true), [count($read3)]);

    // 9. sm-start-closed-ticket (#418, move 1789; Release & QA's advisory, move 1787): the send and the start read the ticket's status again under the
    // lock a close or merge by code takes (the ticket's task rows), and stand down with the reason kept when it was closed or merged just before
    $ok('#418: the send and the start have their test seam just before the lock', property_exists('SupportRun', 'beforeClaim'));
    $R::$capSeam = 100;   // RUN_CAP's places are another test's (run_cap.php): here every send is free to go
    $x1 = $mk('Agent', 'Request', 'A session ticket about the trip map', 'sm-418 one', 'session:418-1'); $xt = $add($x1, 'Read the trip map code', 'Queued', 'task');
    $sent = []; $R::$beforeClaim = function (PDO $p, int $tid) use ($xt, $x1) { if ($tid === $xt) $p->prepare("UPDATE support_tickets SET status = 'Closed', closed_reason = 'test: closed a moment before the send' WHERE id = ?")->execute([$x1]); };
    $w = $R::onTask($pdo, $xt);
    $ok('#418: a ticket closed between the start\'s read and its send: nothing is sent', !in_array($xt, $sent, true) && strpos($w, 'stood down: its ticket was closed') !== false, [$w, $sent]);
    $ok('...the task stands down, Queued with no call, its reason kept', $task($xt)['status'] === 'Queued' && $task($xt)['call_id'] === '' && strpos((string) $task($xt)['next_step'], SupportRun::STOOD_DOWN . 'its ticket was closed') === 0, $task($xt));
    $q = $pdo->prepare("SELECT COUNT(*) FROM support_thread WHERE ticket_id = ? AND body LIKE 'Stood down: %was not sent%closed just before%'"); $q->execute([$x1]);
    $ok('...and the thread says why', (int) $q->fetchColumn() === 1);
    $R::$beforeClaim = null; $R::sweep($pdo);
    $ok('...the clock never sends it for the closed ticket', !in_array($xt, $sent, true) && $task($xt)['call_id'] === '', $sent);
    $x2 = $mk('Agent', 'Request', 'Another session ticket', 'sm-418 two', 'session:418-2'); $x2k = $mk('Agent', 'Request', 'The ticket it is merged into', 'sm-418 keep', 'session:418-k'); $xt2 = $add($x2, 'Read the code', 'Queued', 'task');
    $R::$beforeClaim = function (PDO $p, int $tid) use ($xt2, $x2, $x2k) { if ($tid === $xt2) $p->prepare('UPDATE support_tickets SET merged_into = ? WHERE id = ?')->execute([$x2k, $x2]); };
    $w = $R::onTask($pdo, $xt2);
    $ok('#418: merged just before the send: nothing is sent, the reason names the ticket it went into', !in_array($xt2, $sent, true) && strpos((string) $task($xt2)['next_step'], 'its ticket was merged into ' . $tk($x2k)['ticket_no']) !== false, [$w, $task($xt2)]);
    $R::$beforeClaim = null;
    // a send already made, then the ticket closed before the run confirms its start
    $x3 = $mk('Agent', 'Request', 'A third session ticket', 'sm-418 three', 'session:418-3'); $xt3 = $add($x3, 'Read the code', 'Queued', 'task');
    $R::onTask($pdo, $xt3); $c3 = (string) $task($xt3)['call_id'];
    $ok('#418: an open ticket\'s task is sent as before', in_array($xt3, $sent, true) && $c3 !== '' && strpos((string) $task($xt3)['next_step'], SupportRun::SENT) === 0, $task($xt3));
    $ok('...and its run gets its packet', $R::packetFor($pdo, $xt3, $c3)[1] === '', $R::packetFor($pdo, $xt3, $c3)[1]);
    $pdo->prepare("UPDATE support_tickets SET status = 'Closed', closed_reason = 'test: a person closed it' WHERE id = ?")->execute([$x3]);
    $ok('#418: once the ticket is closed its run gets no packet', $R::packetFor($pdo, $xt3, $c3)[0] === null && strpos($R::packetFor($pdo, $xt3, $c3)[1], 'closed: its run stands down') !== false);
    $w = $R::onStarted($pdo, ['task' => $xt3, 'ticket' => $x3, 'call' => $c3, 'run' => '42'], 'test run');
    $ok('#418: its start stands down: not Running, its call taken back, the reason kept', strpos($w, 'stood down: its ticket was closed') !== false && $task($xt3)['status'] === 'Queued' && $task($xt3)['call_id'] === '' && strpos((string) $task($xt3)['next_step'], SupportRun::STOOD_DOWN) === 0, [$w, $task($xt3)]);
    $q = $pdo->prepare("SELECT COUNT(*) FROM support_thread WHERE ticket_id = ? AND body LIKE 'Stood down: %did not start%'"); $q->execute([$x3]);
    $ok('...and the thread says why', (int) $q->fetchColumn() === 1);
    $x4 = $mk('Agent', 'Request', 'A fourth session ticket', 'sm-418 four', 'session:418-4'); $xt4 = $add($x4, 'Read the code', 'Queued', 'task');
    $R::onTask($pdo, $xt4); $c4 = (string) $task($xt4)['call_id'];
    $ok('#418: an open ticket\'s start is Running as before', strpos($R::onStarted($pdo, ['task' => $xt4, 'ticket' => $x4, 'call' => $c4, 'run' => '43'], 'test run'), 'Running') !== false && $task($xt4)['status'] === 'Running');
    // the same lock: a close by code holding the ticket's tasks (SupportSettle::stillFree's lock) makes the send wait for it, then read it closed
    $x5 = $mk('Agent', 'Request', 'A fifth session ticket', 'sm-418 five', 'session:418-5'); $xt5 = $add($x5, 'Read the code', 'Queued', 'task');
    $p2 = new PDO($dsn, getenv('MYSQL_TEST_USER') ?: 'root', getenv('MYSQL_TEST_PASS') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $p2->beginTransaction(); $q = $p2->prepare('SELECT status, call_id FROM support_tasks WHERE ticket_id = ? FOR UPDATE'); $q->execute([$x5]); $q->fetchAll();
    $p2->prepare("UPDATE support_tickets SET status = 'Closed', closed_reason = 'test: a close by code, not yet committed' WHERE id = ?")->execute([$x5]);
    $pdo->exec('SET SESSION innodb_lock_wait_timeout = 1'); $waited = '';
    $elog = tempnam(sys_get_temp_dir(), 'sm418'); $wasLog = ini_set('error_log', $elog);
    try { $R::onTask($pdo, $xt5); } catch (Throwable $e) { $waited = $e->getMessage(); } finally { ini_set('error_log', (string) $wasLog); }
    $waited .= ' ' . (string) file_get_contents($elog); @unlink($elog);   // the run's stop is logged: with the test's 1 s wait the lock is never given
    $after = $task($xt5); if ($pdo->inTransaction()) $pdo->rollBack();
    $ok('#418: while a close holds the ticket\'s tasks, the send waits on that same lock and sends nothing', !in_array($xt5, $sent, true) && $after['call_id'] === '' && stripos($waited . ' ' . (string) $after['next_step'], 'lock wait') !== false, [$waited, $after, $sent]);
    $p2->commit(); $pdo->exec('SET SESSION innodb_lock_wait_timeout = 50');
    $pdo->prepare("UPDATE support_tasks SET next_step = '' WHERE id = ?")->execute([$xt5]);
    $w = $R::onTask($pdo, $xt5);
    $ok('...once the close commits, the send reads the ticket closed and stands down', !in_array($xt5, $sent, true) && strpos((string) $task($xt5)['next_step'], SupportRun::STOOD_DOWN . 'its ticket was closed') === 0, [$w, $task($xt5)]);
    $p2 = null; $R::$capSeam = null;

    // #407 r6 sq-dup-407f (the CTO's Tier IV Go with six conditions, support move 2787): the clock's catch-up answers a pure duplicate's decide task
    // by code: the merge into the oldest of its intake family with its Undo; a mixed No-go and a Founder's ticket keep their decide task; a task that
    // starts between the read and the move stops it; an Undo stays undone for the pair.
    $S::$adrSeam = fn (array $t) => ['answer' => 'open', 'line' => 'nothing set for this', 'by' => 'test', 'src' => []];
    $dupCase = function (string $channel, string $key) use ($pdo, $S, $R, $mk, $add) {   // a ticket stopped at its Diagnostic, its decide task made only (the paused queue starts nothing)
        $k = $mk($channel, 'Alert', 'A build job\'s end could not be told to its task (#2440)', 'A build job\'s end could not be told to its task (#2440) Detail: ' . $key, 'system:' . $key);
        $pdo->prepare("UPDATE support_thread SET kind = 'intake' WHERE ticket_id = ? ORDER BY id LIMIT 1")->execute([$k]);
        $pdo->prepare("INSERT INTO support_tasks (ticket_id, at, task, action, agent, status) VALUES (?, ?, 'ADR and duplicate check (the Diagnostic)', 'diagnose', 'Project Manager', 'Queued')")->execute([$k, gmdate('Y-m-d H:i:s')]);   // no event: the case is set up, then the catch-up reads it
        $g = (int) $pdo->lastInsertId(); $S::diagnose($pdo, $k, 'the system (test)');
        $pdo->prepare("UPDATE support_tasks SET status = 'No-go', next_step = ? WHERE id = ?")->execute(['No-go: ' . $R::DIAG_NOGO . ' · Question to Project Manager: task #' . $g . ' stopped', $g]);
        $d = $R::makeDecide($pdo, $R::task($pdo, $g), $S::ticket($pdo, $k), '', false); return [$k, $g, $d]; };
    $y0 = $mk('System', 'Alert', 'A build job\'s end could not be told to its task (#2440)', 'A build job\'s end could not be told to its task (#2440) Detail: first', 'system:build-job-end-rel-st2440-270101060000');
    [$y1, $yg1, $yd1] = $dupCase('System', 'build-job-end-rel-st2440-270101063000');
    $S::$adrSeam = fn (array $t) => ['answer' => '', 'line' => '']; [$y2, $yg2, $yd2] = $dupCase('System', 'build-job-end-rel-st2440-270101064000');
    $S::$adrSeam = fn (array $t) => ['answer' => 'open', 'line' => 'nothing set for this', 'by' => 'test', 'src' => []];
    [$y3, $yg3, $yd3] = $dupCase('Founder', 'build-job-end-rel-st2440-270101065000');
    [$y4, $yg4, $yd4] = $dupCase('System', 'build-job-end-rel-st2440-270101066000');
    SupportSettle::$beforeMove = function (PDO $pdo, int $id) use ($y4, $yg4) { if ($id === $y4) $pdo->prepare("UPDATE support_tasks SET status = 'Running', call_id = 'st-race' WHERE id = ?")->execute([$yg4]); };
    $m6 = SupportSettle::dupSweep($pdo); SupportSettle::$beforeMove = null;
    $ok('#407 r6: the catch-up merges the pure duplicate into the oldest of its intake family, its decide task Done and its Diagnostic withdrawn in the same move', (int) $tk($y1)['merged_into'] === $y0 && $task($yd1)['status'] === 'Done' && $task($yg1)['status'] === 'Withdrawn' && $undoLine($y0, 'settle_merge') !== null, [$m6, $tk($y1)['merged_into'], $task($yd1)]);
    $ok('#407 r6: a mixed No-go (the ADR check couldn\'t check) keeps its decide task; a Founder\'s ticket is left alone', $tk($y2)['merged_into'] === null && $task($yd2)['status'] === 'Queued' && $tk($y3)['merged_into'] === null && $task($yd3)['status'] === 'Queued');
    $ok('#407 r6: a task that starts between the read and the move stops it (the tasks locked and read again): nothing merged, its decide task as it was', $tk($y4)['merged_into'] === null && $task($yd4)['status'] === 'Queued' && $m6 === 1, [$m6, $tk($y4)['merged_into']]);
    $ul6 = $undoLine($y0, 'settle_merge'); $u6 = $undo($y0, (int) $ul6['id']);
    $ok('#407 r6: its Undo brings it back to Diagnosing with its decide task Queued', !empty($u6[0]['ok']) && $tk($y1)['merged_into'] === null && (string) $tk($y1)['status'] === 'Diagnosing' && $task($yd1)['status'] === 'Queued' && $task($yg1)['status'] === 'No-go', [$u6, $task($yd1)]);
    $pdo->prepare("UPDATE support_tasks SET status = 'No-go', call_id = '' WHERE id = ?")->execute([$yg4]);
    $pdo->prepare("UPDATE support_tasks SET call_id = '' WHERE id = ?")->execute([$yd1]);
    $t6 = $S::tick($pdo);
    $ok('#407 r6: the Undo stays undone (the tick merges the other one now free, never that pair again), and the tick counts what it merged', $tk($y1)['merged_into'] === null && (int) $tk($y4)['merged_into'] === $y0 && (int) ($t6['dup_merged'] ?? -1) === 1 && SupportSettle::dupMerged($pdo) === 2, [$t6['dup_merged'] ?? null, $tk($y1)['merged_into'], $tk($y4)['merged_into']]);
} catch (Throwable $x) { $ok('no exception', false, $x->getMessage() . ' @' . $x->getFile() . ':' . $x->getLine()); }
finally { if (property_exists('SupportRun', 'beforeClaim')) SupportRun::$beforeClaim = null; if (class_exists('SupportSettle', false) && property_exists('SupportSettle', 'beforeMove')) SupportSettle::$beforeMove = null; try { $pdo->exec('DROP TRIGGER IF EXISTS settle_line_fails'); } catch (Throwable $x) { echo ''; } if ($kept === null) @unlink($pf); else file_put_contents($pf, $kept); }
echo ($fails ? "$fails of $n failed" : "all $n passed") . "\n";
exit($fails ? 1 : 0);
