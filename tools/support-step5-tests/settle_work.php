<?php
// #407 sm-diagnosing-backlog, release sq-settle-407b (the CTO's Tier IV Go with seven conditions, support move 1699): a Work-queue import still in
// Diagnosing whose Work ticket is cleared or withdrawn closes by code (SupportSettle rule 4, closed_work), citing "Work #N: <done_how>" and the time,
// with its Undo; reopening the Work ticket reopens it. Condition 7's cases, each named: cleared, withdrawn, consolidated-open-root, person-written,
// Running-task (and, after release 1's rework, a task sent and not yet started, and the event path's in-transaction step), rerun, Undo, reopen; plus conditions 1, 3 and 6 (the door's import only, a staff requester only, counted as closed: Work done).
// Real SupportIntake/SupportQueue/SupportRun/GaugeTasks/QueueReview on MariaDB. Run it on a copy of the site, never the live folder.
//   MYSQL_TEST_DSN=… php settle_work.php <site root copy>/app
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/');
if (!is_file($app . '/lib/SupportRun.php')) { fwrite(STDERR, "usage: php settle_work.php <site root copy>/app\n"); exit(2); }
require_once __DIR__ . '/../test-db.php';
$dsn = getenv('MYSQL_TEST_DSN') ?: ''; if ($dsn === '') { fwrite(STDERR, "set MYSQL_TEST_DSN\n"); exit(2); }
putenv('TV_TEST=1');
require_once $app . '/lib/SupportIntake.php'; require_once $app . '/lib/SupportRun.php'; require_once $app . '/lib/GaugeTasks.php'; require_once $app . '/lib/QueueReview.php';
$pdo = new PDO($dsn, getenv('MYSQL_TEST_USER') ?: 'root', getenv('MYSQL_TEST_PASS') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
foreach (['support_tickets', 'support_ticket_seq', 'support_tasks', 'support_thread', 'support_ticket_links', 'support_moves_applied', 'support_settle_backup', 'control_gauge_tasks'] as $t) $pdo->exec('DROP TABLE IF EXISTS ' . $t);
SupportQueue::reset();
$fails = 0; $n = 0;
$ok = function (string $name, bool $c, $got = null) use (&$fails, &$n) { $n++; echo ($c ? 'PASS ' : 'FAIL ') . $name . (!$c && $got !== null ? ' — ' . mb_substr(json_encode($got, JSON_UNESCAPED_UNICODE), 0, 500) : '') . "\n"; if (!$c) $fails++; };
$S = 'SupportQueue'; $R = 'SupportRun'; $X = 'SupportSettle';
if (!is_file($app . '/lib/SupportSettle.php')) { $ok('app/lib/SupportSettle.php is there', false); echo "$fails of $n failed\n"; exit(1); }
require_once $app . '/lib/SupportSettle.php';
if (!method_exists($X, 'workDone')) { $ok('SupportSettle has rule 4 (workDone)', false); echo "$fails of $n failed\n"; exit(1); }
$pf = $app . '/data/support-paused.json'; $kept = is_file($pf) ? (string) file_get_contents($pf) : null;
@mkdir(dirname($pf), 0777, true); file_put_contents($pf, json_encode(['off' => true, 'off_why' => 'test', 'why' => 'test', 'since' => '2026-12-23T15:40:00Z', 'allow' => [], 'together' => true]));
$sent = []; $R::$sender = function (string $ev, array $p) use (&$sent) { $sent[] = (int) ($p['task'] ?? 0); return ''; };
$R::$runnerState = fn (string $f) => 'active';
$S::$adrSeam = fn (array $t) => ['answer' => 'open', 'line' => 'nothing set for this', 'by' => 'test', 'src' => []];
$S::$follow = false;
$tk = fn (int $id) => $S::ticket($pdo, $id);
$tasksOf = fn (int $id) => $pdo->query("SELECT id, status, next_step FROM support_tasks WHERE ticket_id = $id ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
// a Work-queue ticket (kind fix), and its support ticket through the work_queue door itself (the import line names it), left in Diagnosing
$work = function (string $what, string $asked = 'CTO') use ($pdo) {
    $pdo->prepare("INSERT INTO control_gauge_tasks (at, gauge, kind, what, why, who, ticket, stage, stage_at, asked_by) VALUES (UTC_TIMESTAMP(), 'area:issues', 'fix', ?, 'test', 'Session (test)', 'work', 'planning', UTC_TIMESTAMP(), ?)")->execute([$what, $asked]);
    return (int) $pdo->lastInsertId();
};
$import = function (int $w) use ($pdo, $S, &$sent) {
    $was = $sent; $r = SupportIntake::receive('work_queue', SupportIntake::fromWorkQueue($pdo, $w), $pdo); $sent = $was;
    $id = (int) $r['id'];
    $pdo->prepare("UPDATE support_tickets SET status = 'Diagnosing', capacity_wait = 0, status_at = '2026-12-30 08:00:00', due_at = '2027-01-02 08:00:00' WHERE id = ?")->execute([$id]);
    $pdo->prepare("UPDATE support_tasks SET status = 'Queued', call_id = '', next_step = 'waiting for its turn' WHERE ticket_id = ?")->execute([$id]);
    return $id;
};
$clear = fn (int $w, string $how) => $pdo->prepare('UPDATE control_gauge_tasks SET cleared_at = UTC_TIMESTAMP(), done_how = ? WHERE id = ?')->execute([$how, $w]);
$undoLine = function (int $t, string $type) use ($pdo) { $q = $pdo->prepare("SELECT * FROM support_thread WHERE ticket_id = ? AND undo_data LIKE ? ORDER BY id DESC LIMIT 1"); $q->execute([$t, '%"' . $type . '"%']); return $q->fetch(PDO::FETCH_ASSOC) ?: null; };
$undo = fn (int $t, int $line) => $R::applyActions($pdo, $t, [['type' => 'undo', 'line_id' => $line, 'reason' => 'test: a person undoes it']], 'Project Manager', 'page')[0];   // the applier's one result
$lastStatus = function (int $t) use ($pdo) { return (string) $pdo->query("SELECT body FROM support_thread WHERE ticket_id = $t AND kind = 'status' ORDER BY id DESC LIMIT 1")->fetchColumn(); };

try {
    $S::ensure($pdo); GaugeTasks::ensure($pdo); QueueReview::ensure($pdo);
    foreach (['asked_by' => "VARCHAR(80) NOT NULL DEFAULT ''", 'hold' => "VARCHAR(40) NOT NULL DEFAULT ''", 'session' => "VARCHAR(120) NOT NULL DEFAULT ''"] as $c => $d) { try { $pdo->exec("ALTER TABLE control_gauge_tasks ADD COLUMN $c $d"); } catch (Throwable $x) {} }

    // cleared: the Work ticket is Done, so its import closes by code, citing Work #N's done_how and the time; its open tasks go with it, backed up first
    $w1 = $work('Fix the list order'); $t1 = $import($w1);
    $ok('the import came through the work_queue door (its import line names the Work ticket)', $X::importLine($pdo, $tk($t1)) > 0);
    $before = $tasksOf($t1);
    $ok('...and an open Work ticket settles nothing', $X::one($pdo, $t1) === '' && $tk($t1)['status'] === 'Diagnosing');
    $clear($w1, 'Done: shipped in list-order.zip, byte-checked');
    $w = $X::one($pdo, $t1);
    $k = $tk($t1);
    $ok('cleared: the import closes by code', $k['status'] === 'Closed', [$w, $k['status']]);
    $ok('cleared: its reason cites "Work #N: <done_how>" and when it was cleared', strpos((string) $k['closed_reason'], 'Work done: Work #' . $w1 . ': Done: shipped in list-order.zip') === 0 && preg_match('/cleared at \d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2} UTC/', (string) $k['closed_reason']) === 1, $k['closed_reason']);
    $ok('cleared: the thread says Closed: Work done', strpos($lastStatus($t1), 'Closed: Work done') === 0, $lastStatus($t1));
    $ok('cleared: its open tasks are withdrawn with it', $before && !array_filter($tasksOf($t1), fn ($r) => !in_array($r['status'], ['Done', 'Withdrawn'], true)), $tasksOf($t1));
    $ok('cleared: backed up first (its row and tasks)', (int) $pdo->query("SELECT COUNT(*) FROM support_settle_backup WHERE ticket_id = $t1 AND rule = 'work'")->fetchColumn() === 1);
    $l1 = $undoLine($t1, 'settle_close');
    $ok('cleared: "Settled by code" with its Undo on the line', $l1 && strpos((string) $l1['body'], 'Settled by code: closed, Work #' . $w1) === 0, $l1);
    $ok('condition 6: counted as closed: Work done, never a fix', $X::closedKind($tk($t1)) === 'work_done' && $X::workDoneCount($pdo) === 1 && $X::WORK_MEASURE === 'closed: Work done');
    $ok('condition 6: a person\'s close as already set is not counted as Work done', $X::closedKind(['status' => 'Closed', 'closed_reason' => 'Work #3: already set']) === 'closed');
    $ok('nobody but code makes closed_work', (function () use ($pdo, $S, $work, $import) { $t = $import($work('A person tries')); try { $S::apply($pdo, $t, 'closed_work', ['reason' => 'x', 'cite' => 'Work #1: y'], 'Jason'); return false; } catch (Throwable $x) { return $S::ticket($pdo, $t)['status'] === 'Diagnosing'; } })());

    // withdrawn: the Work queue's own withdraw fires the event (GaugeTasks::withdraw → supportClosed → onWork closed): it closes at once, no sweep
    $w2 = $work('An idea dropped'); $t2 = $import($w2);
    GaugeTasks::withdraw($pdo, $w2, 'the decision changed (0184)', 'CEO');
    $k = $tk($t2);
    $ok('withdrawn: closed by the event, citing the withdrawal', $k['status'] === 'Closed' && strpos((string) $k['closed_reason'], 'Work done: Work #' . $w2 . ': Withdrawn: the decision changed') === 0 && strpos((string) $k['closed_reason'], 'withdrawn at ') !== false, $k['closed_reason']);

    // consolidated-open-root: "Consolidated into #N" whose root is still open follows the root's support ticket (Pending, Other ticket)
    $w3 = $work('Old wording'); $w4 = $work('New wording'); $t3 = $import($w3); $t4 = $import($w4);
    QueueReview::consolidate($pdo, $w3, $w4, 'CEO'); $X::one($pdo, $t3);   // consolidate writes the Work row directly: the catch-up reads it
    $k = $tk($t3);
    $ok('consolidated-open-root: not closed, it waits on the root\'s ticket', $k['status'] === 'Pending' && $k['pending_kind'] === 'ticket' && $k['pending_detail'] === $tk($t4)['ticket_no'], [$k['status'], $k['pending_kind'], $k['pending_detail']]);
    $ok('consolidated-open-root: the wait has its Undo line', $undoLine($t3, 'settle_wait') !== null);
    $w5 = $work('Orphan'); $w6 = $work('Root with no support ticket'); $t5 = $import($w5);
    QueueReview::consolidate($pdo, $w5, $w6, 'CEO'); $X::one($pdo, $t5);
    $ok('consolidated-open-root: a root with no support ticket leaves it to the normal route', $tk($t5)['status'] === 'Diagnosing');
    $clear($w4, 'Done: shipped in wording.zip');
    $X::one($pdo, $t4);
    $ok('...the root\'s ticket closes when its Work ticket does', $tk($t4)['status'] === 'Closed');
    $ok('...and the waiting ticket resumes in Diagnosing by itself', $tk($t3)['status'] === 'Diagnosing', $tk($t3)['status']);
    $X::one($pdo, $t3);
    $ok('...then closes, naming its root as done', $tk($t3)['status'] === 'Closed' && strpos((string) $tk($t3)['closed_reason'], 'its root Work #' . $w4 . ' is cleared') !== false, $tk($t3)['closed_reason']);

    // person-written: anything a person wrote after the import, a reply, a member's channel, or a legacy_task_id the door did not write: never closed this way
    $w7 = $work('Person wrote'); $t7 = $import($w7); $S::line($pdo, $t7, 'action', 'Jason DeGraff', 'I still see this on my phone.'); $clear($w7, 'Done');
    $ok('person-written: a person\'s line after the import keeps it in Diagnosing', $X::one($pdo, $t7) === '' && $tk($t7)['status'] === 'Diagnosing');
    $w8 = $work('A reply went'); $t8 = $import($w8); $S::line($pdo, $t8, 'reply', 'the system', 'We are on it.'); $clear($w8, 'Done');
    $ok('person-written: a reply on the thread keeps it in Diagnosing', $X::one($pdo, $t8) === '' && $tk($t8)['status'] === 'Diagnosing');
    $w9 = $work('A member channel'); $t9 = $import($w9); $pdo->exec("UPDATE support_tickets SET channel = 'Customer' WHERE id = $t9"); $clear($w9, 'Done');
    $ok('person-written: a requester outside staff and the system never closes this way', $X::one($pdo, $t9) === '' && $tk($t9)['status'] === 'Diagnosing');
    $w10 = $work('Linked by title'); $clear($w10, 'Done');
    $t10 = $S::open($pdo, ['channel' => 'Agent', 'category' => 'Request', 'area' => $S::areas()[0], 'subject' => 'Linked by title', 'request' => 'x', 'sent_by' => 'Session', 'legacy_task_id' => $w10, 'first' => ['kind' => 'action', 'body' => 'Linked: the session record is about Work-queue ticket #' . $w10]], 'Code');
    $pdo->exec("UPDATE support_tickets SET status = 'Diagnosing' WHERE id = $t10");
    $ok('condition 1: a legacy_task_id not written by the door never closes', $X::one($pdo, $t10) === '' && $tk($t10)['status'] === 'Diagnosing');
    $w11 = $work('A session record is not a person'); $t11 = $import($w11); SupportIntake::record($pdo, $t11, ['kind' => 'decision', 'role' => 'CTO', 'session' => 'session_01Test', 'note' => 'plan']); $clear($w11, 'Done');
    $ok('...a session\'s record on the thread is not a person: it closes', $X::one($pdo, $t11) !== '' && $tk($t11)['status'] === 'Closed');

    // Running-task: a task Running (a session works on it) is never settled, by the rule or the sweep
    $w12 = $work('Running'); $t12 = $import($w12); $pdo->exec("UPDATE support_tasks SET status = 'Running' WHERE ticket_id = $t12 ORDER BY id LIMIT 1"); $clear($w12, 'Done');
    $ok('Running-task: left in Diagnosing', $X::one($pdo, $t12) === '' && $tk($t12)['status'] === 'Diagnosing');
    $ok('Running-task: the catch-up does not read it', !in_array($t12, $X::workCandidates($pdo), true));

    // sent-not-started (release 1's BUSY_SQL, Release & QA move 1770): a task sent to its session and not yet started (Queued with a call id) is busy too
    $w18 = $work('Sent, not started'); $t18 = $import($w18); $pdo->exec("UPDATE support_tasks SET call_id = 'sv-test-18', next_step = 'Queued: sent to its session' WHERE ticket_id = $t18 ORDER BY id LIMIT 1"); $clear($w18, 'Done');
    $ok('sent-not-started: left in Diagnosing', $X::one($pdo, $t18) === '' && $tk($t18)['status'] === 'Diagnosing');
    $ok('sent-not-started: the catch-up does not read it', !in_array($t18, $X::workCandidates($pdo), true));
    $w19 = $work('Sent between the read and the move'); $t19 = $import($w19); $clear($w19, 'Done');
    $X::$beforeMove = function (PDO $p, int $id) use ($t19) { if ($id === $t19) $p->exec("UPDATE support_tasks SET call_id = 'sv-test-19' WHERE ticket_id = $t19 ORDER BY id LIMIT 1"); };
    $r19 = $X::one($pdo, $t19); $X::$beforeMove = null;
    $ok('sent-not-started: one sent after the read stops the move (the FOR UPDATE re-check)', $r19 === '' && $tk($t19)['status'] === 'Diagnosing' && !array_filter($tasksOf($t19), fn ($x) => $x['status'] === 'Withdrawn'), [$r19, $tk($t19)['status']]);
    $pdo->exec("UPDATE support_tasks SET call_id = '' WHERE ticket_id IN ($t18, $t19)");   // back to waiting for its turn: the later cases read the backlog as it stands
    // the event path (release 1's $inside): the move's callback runs in its transaction, after its Undo line; a throw there rolls the close back
    $w20 = $work('Inside rolls back'); $t20 = $import($w20); $clear($w20, 'Done');
    $r20 = $X::one($pdo, $t20, '', function (PDO $p, string $w) { throw new RuntimeException('test: the task update failed'); });
    $ok('event path: a failure inside the move rolls the close back', $r20 === '' && $tk($t20)['status'] === 'Diagnosing' && !array_filter($tasksOf($t20), fn ($x) => $x['status'] === 'Withdrawn'), [$r20, $tk($t20)['status']]);
    $seen = '';
    $r20 = $X::one($pdo, $t20, '', function (PDO $p, string $w) use (&$seen) { $seen = $w . ($p->inTransaction() ? ' (in)' : ''); });
    $ok('event path: the callback sees the words, inside the transaction', $tk($t20)['status'] === 'Closed' && strpos($seen, 'closed: Work #' . $w20) === 0 && substr($seen, -5) === ' (in)', [$r20, $seen]);

    // rerun: the one-time sweep backs up then settles every candidate, once; a second run, and the rule again, change nothing
    $w13 = $work('Backlog A'); $t13 = $import($w13); $w14 = $work('Backlog B'); $t14 = $import($w14); $clear($w13, 'Done: a'); $clear($w14, 'Done: b');
    [$c1, $o1] = $X::backlog($pdo);
    $ok('rerun: the backlog sweep closes what is due', $c1 >= 2 && $tk($t13)['status'] === 'Closed' && $tk($t14)['status'] === 'Closed', [$c1, $o1]);
    $ok('rerun: each was backed up first under the backlog run', (int) $pdo->query("SELECT COUNT(*) FROM support_settle_backup WHERE run = '" . $X::BACKLOG_RUN . "' AND ticket_id IN ($t13, $t14) AND rule = 'backlog'")->fetchColumn() === 2);
    $ok('rerun: the person-written, member, title-linked and Running ones stay', $tk($t7)['status'] === 'Diagnosing' && $tk($t9)['status'] === 'Diagnosing' && $tk($t10)['status'] === 'Diagnosing' && $tk($t12)['status'] === 'Diagnosing');
    $lines = (int) $pdo->query('SELECT COUNT(*) FROM support_thread')->fetchColumn();
    [$c2] = $X::backlog($pdo);
    $ok('rerun: the one-time sweep runs once', $c2 === 0);
    $ok('rerun: the rule on a closed ticket does nothing', $X::one($pdo, $t13) === '' && $X::sweep($pdo)[0] === 0 && (int) $pdo->query('SELECT COUNT(*) FROM support_thread')->fetchColumn() === $lines);

    // the catch-up moves past what it read: tickets that stay (a person wrote, a title link) never hold back a newer one that closes (move 1706's finding)
    $w15 = $work('Newest, behind the stayers'); $t15 = $import($w15); $clear($w15, 'Done: newest');
    $X::sweep($pdo, 2); $X::sweep($pdo, 2);
    $ok('the catch-up reaches a closable ticket behind more than its limit of stayers', $tk($t15)['status'] === 'Closed', $tk($t15)['status']);

    // the move's own transaction: a task that started Running after the rule read the ticket stops the move; a move never stands without its Undo line
    $w16 = $work('Started meanwhile'); $t16 = $import($w16); $clear($w16, 'Done');
    $rd = $X::workDone($pdo, $tk($t16));
    $pdo->exec("UPDATE support_tasks SET status = 'Running' WHERE ticket_id = $t16 ORDER BY id LIMIT 1");
    $m = new ReflectionMethod($X, 'settleWork'); $m->setAccessible(true);
    $ok('Running-task: one that started after the read stops the move (re-read in its transaction)', $rd !== null && $m->invoke(null, $pdo, $tk($t16), $rd, '') === '' && $tk($t16)['status'] === 'Diagnosing');
    $w17 = $work('No Undo line, no move'); $t17 = $import($w17); $clear($w17, 'Done');
    $pdo->exec('ALTER TABLE support_thread CHANGE undo_data undo_gone TEXT NULL');
    $r17 = $X::one($pdo, $t17);
    $pdo->exec('ALTER TABLE support_thread CHANGE undo_gone undo_data TEXT NULL');
    $ok('...and a close whose Undo line cannot be written does not stand', $r17 === '' && $tk($t17)['status'] === 'Diagnosing' && !array_filter($tasksOf($t17), fn ($x) => $x['status'] === 'Withdrawn'), [$r17, $tk($t17)['status']]);

    // Undo: status, tasks and clock as they were; never twice
    $l1 = $undoLine($t1, 'settle_close');
    $r = $undo($t1, (int) $l1['id']);
    $k = $tk($t1);
    $ok('Undo: back in Diagnosing', ($r['ok'] ?? false) && $k['status'] === 'Diagnosing', $r);
    $ok('Undo: its clock as it was', $k['status_at'] === '2026-12-30 08:00:00' && $k['due_at'] === '2027-01-02 08:00:00' && (int) $k['capacity_wait'] === 0, [$k['status_at'], $k['due_at']]);
    $ok('Undo: its tasks as they were', array_map(fn ($x) => [$x['id'], $x['status'], $x['next_step']], $tasksOf($t1)) === array_map(fn ($x) => [$x['id'], $x['status'], $x['next_step']], $before), [$tasksOf($t1), $before]);
    $ok('Undo: never twice', !($undo($t1, (int) $l1['id'])['ok'] ?? true));
    $ok('Undo: the wait set by code is undone too', (function () use ($pdo, $X, $work, $import, $undoLine, $undo, $tk) {
        $a = $work('Wait undo'); $b = $work('Wait root'); $ta = $import($a); $import($b); QueueReview::consolidate($pdo, $a, $b, 'CEO'); $X::one($pdo, $ta);
        $l = $undoLine($ta, 'settle_wait'); return $l && ($undo($ta, (int) $l['id'])['ok'] ?? false) && $tk($ta)['status'] === 'Diagnosing';
    })());

    // reopen: the Work ticket reopened (Corrections' audit, TaskCall's sweep: cleared_at back to NULL) reopens its ticket in Diagnosing by itself
    $pdo->prepare("UPDATE control_gauge_tasks SET cleared_at = NULL, done_how = '' WHERE id = ?")->execute([$w13]);
    $words = $X::workReopened($pdo, $w13, 'reopened by the daily audit (test)');
    $k = $tk($t13);
    $ok('reopen: the event reopens it in Diagnosing', $k['status'] === 'Diagnosing' && strpos($words, 'reopened') !== false, [$words, $k['status']]);
    $ok('reopen: its tasks and clock as they were', $k['status_at'] === '2026-12-30 08:00:00' && !array_filter($tasksOf($t13), fn ($x) => $x['status'] === 'Withdrawn'), $tasksOf($t13));
    $ok('reopen: its close line\'s Undo is spent', !($undo($t13, (int) $undoLine($t13, 'settle_close')['id'])['ok'] ?? true));
    $pdo->prepare("UPDATE control_gauge_tasks SET cleared_at = NULL, done_how = '' WHERE id = ?")->execute([$w14]);
    $X::sweep($pdo);
    $ok('reopen: with no event, the clock\'s catch-up reopens it', $tk($t14)['status'] === 'Diagnosing');
    QueueReview::unconsolidate($pdo, $w5, 'CEO');
    $ok('reopen: unconsolidate (the undo of a withdraw) leaves an untouched ticket as it was', $tk($t5)['status'] === 'Diagnosing');
    $wa = $work('Unconsolidated'); $wb = $work('Its root'); $ta = $import($wa); $import($wb); QueueReview::consolidate($pdo, $wa, $wb, 'CEO'); $X::one($pdo, $ta);
    QueueReview::unconsolidate($pdo, $wa, 'CEO');
    $ok('reopen: unconsolidate ends the wait set by code (back in Diagnosing)', $tk($ta)['status'] === 'Diagnosing', $tk($ta)['status']);
    $clear($w13, 'Done again');
    GaugeTasks::supportClosed($pdo, $w13, 'test');
    $ok('reopen: Done again closes it again by the event', $tk($t13)['status'] === 'Closed');

    // reopen starvation (the CTO's No-go, move 1870): more than LIMIT Pending, Other ticket imports with open Work that a person set ahead of an older
    // rule-4 close whose Work is reopened with no event; the catch-up reads only rule 4's own lines, past its cursor, and still reopens it
    $stay = [];
    for ($i = 0; $i <= $X::LIMIT; $i++) { $ws = $work('Person-set wait ' . $i); $ts = $import($ws); $pdo->exec("UPDATE support_tickets SET status = 'Pending', pending_kind = 'ticket', pending_detail = 'TRV-OTHER' WHERE id = $ts"); $stay[] = $ts; }
    $w21 = $work('Reopened with no event'); $t21 = $import($w21); $clear($w21, 'Done: r');
    $X::one($pdo, $t21);
    $ok('reopen starvation: the older-style wait tickets sit ahead by id', $tk($t21)['status'] === 'Closed' && max($stay) < $t21);
    $pdo->prepare("UPDATE control_gauge_tasks SET cleared_at = NULL, done_how = '' WHERE id = ?")->execute([$w21]);   // reopened by a path with no event
    $ok('reopen starvation: a person\'s wait is never a reopen candidate', !array_intersect($stay, array_map(fn ($r) => $r[0], $X::reopenCandidates($pdo, 500))));
    $X::sweep($pdo, 2); $X::sweep($pdo, 2);
    $ok('reopen starvation: the catch-up reopens the rule-4 close behind more than its limit of waits', $tk($t21)['status'] === 'Diagnosing', $tk($t21)['status']);
    $ok('reopen starvation: the person-set waits are left as they were', !array_filter($stay, fn ($i) => $tk($i)['status'] !== 'Pending'));
} catch (Throwable $x) { $ok('no exception', false, $x->getMessage() . ' @ ' . $x->getFile() . ':' . $x->getLine()); }
finally { if ($kept === null) @unlink($pf); else file_put_contents($pf, $kept); }
echo $fails ? "$fails of $n failed\n" : "all $n passed\n";
exit($fails ? 1 : 0);
