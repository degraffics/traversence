<?php
// #2385 (queue move 21171; R38: events, not timers): a release's Live event reads again, at once, the support tickets it can unblock. Ticket 2
// (TRV-20261218-00002, live read 2026-12-24 18:44 UTC) sat Escalated by the clock's time_exceeded after #844/#846 went live, held by session
// verify tasks #844 no longer makes and an "Answer the escalation" task GitHub refused (422, fixed by #2379); nothing re-read it. Checked here on
// the real ReleaseWatch/SupportQueue/SupportRun with MariaDB and GitHub stood in:
//  (a) the scenario: a release changing SupportQueue.php goes Live (ReleaseWatch::onLive) while a ticket waits in Verifying with its round's
//      Verify never sent: the Verify is dispatched inside that one call (one ping), once; a second Live event sends no second one;
//  (b) ticket 2's shape: the session verify tasks are withdrawn (superseded), the reader task kept, the Answer task runs once more (its 422 was
//      the machinery's), the status stays Escalated (Jason, 2026-12-19); the Project Manager's answer moves it back to Verifying and the
//      round's Verify goes out at once; a second Live event runs nothing again;
//  (c) a release that doesn't change the engine reads only the ticket whose task names it; another is untouched;
//  (d) while paused, only the allow list is read; (e) staging reads nothing; (f) Tier V is never touched;
//  (g) the clock doesn't escalate a Verifying ticket while its Verify by code is under way; it does without one, or past VERIFY_WAIT_MIN.
//   MYSQL_TEST_DSN=… php tools/support-step5-tests/live_rederive.php <site root>/app
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); $fails = 0; $n = 0;
if (!is_file($app . '/lib/SupportRun.php')) { fwrite(STDERR, "usage: php live_rederive.php <site root>/app\n"); exit(2); }
$ok = function (string $name, bool $c, $i = null) use (&$fails, &$n) { $n++; echo ($c ? 'PASS ' : 'FAIL ') . $name . ($c || $i === null ? '' : ' — ' . mb_substr(json_encode($i, JSON_UNESCAPED_UNICODE), 0, 900)) . "\n"; if (!$c) $fails++; };
$dsn = getenv('MYSQL_TEST_DSN') ?: ''; if ($dsn === '') { fwrite(STDERR, "set MYSQL_TEST_DSN\n"); exit(2); }
putenv('TV_TEST=1'); putenv('STAGING=0');
require_once $app . '/lib/Database.php'; require_once $app . '/lib/SupportIntake.php'; require_once $app . '/lib/SupportRun.php'; require_once $app . '/lib/Releases.php'; require_once $app . '/lib/ReleaseWatch.php';
$pdo = new PDO($dsn, getenv('MYSQL_TEST_USER') ?: 'root', getenv('MYSQL_TEST_PASS') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
foreach (['support_tickets', 'support_ticket_seq', 'support_tasks', 'support_thread', 'support_ticket_links', 'support_moves_applied', 'users', 'control_log', 'control_alarms', 'site_release_settings', 'control_ticket_sessions'] as $t) $pdo->exec("DROP TABLE IF EXISTS $t");
$pdo->exec('CREATE TABLE control_ticket_sessions (id INT AUTO_INCREMENT PRIMARY KEY, task_id INT, kind VARCHAR(20), session VARCHAR(200), body TEXT, at DATETIME)');   // TaskCall::onReleaseLive's (no Work ticket waits here)
$pdo->exec('CREATE TABLE users (id INT AUTO_INCREMENT PRIMARY KEY, email VARCHAR(190) NOT NULL DEFAULT \'\', display_name VARCHAR(120) NOT NULL DEFAULT \'\', is_suspended TINYINT NOT NULL DEFAULT 0)');
$pdo->exec("INSERT INTO users (id, email, display_name) VALUES (7, 'm@example.com', 'Maria')");
$S = 'SupportQueue'; $R = 'SupportRun';
$pf = $app . '/data/support-paused.json'; $kept = is_file($pf) ? (string) file_get_contents($pf) : null; @unlink($pf);   // put back at the end
SupportQueue::reset(); $S::ensure($pdo); Releases::ensure($pdo);

$sent = [];
$R::$sender = function (string $ev, array $p) use (&$sent): string { $sent[] = [$ev, $p]; return ''; };
$R::$runnerState = fn (string $file): ?string => 'active';
SupportQueue::$adrSeam = fn (array $t) => ['answer' => 'open', 'line' => 'nothing set for this', 'by' => 'test', 'src' => []];
ReleaseWatch::$fake = fn (string $m, string $u, ?array $j = null): array => [500, 'not in this test'];
$verifies = function (int $id) use (&$sent) { return count(array_filter($sent, fn ($s) => $s[0] === 'support-verify' && (int) ($s[1]['ticket'] ?? 0) === $id)); };
$taskCalls = function (int $task) use (&$sent) { return count(array_filter($sent, fn ($s) => $s[0] === 'support-task' && (int) ($s[1]['task'] ?? 0) === $task)); };
$lines = fn (int $k, string $like) => (int) $pdo->query('SELECT COUNT(*) FROM support_thread WHERE ticket_id = ' . $k . ' AND body LIKE ' . $pdo->quote($like))->fetchColumn();
$task = fn (int $k) => $pdo->query('SELECT * FROM support_tasks WHERE id = ' . $k)->fetch(PDO::FETCH_ASSOC);
$status = fn (int $k) => (string) $S::ticket($pdo, $k)['status'];
$DW = "/admin/config/directupload · #du-ticket shows the ticket number as text (tools/x/page.php: the ticket number is text)\n#du-claims row shows tag bad (tools/x/page.mjs: tag bad)";
$mk = function (string $subj, ?string $dw, int $tier = 1) use ($pdo, $S) {   // a Request in Resolving, build and release done (as ticket 2 was)
    $id = $S::open($pdo, ['channel' => 'Founder', 'category' => 'Request', 'area' => SupportQueue::areas()[0], 'subject' => $subj, 'request' => 'Please build it.', 'sender_uid' => 7, 'priority' => 1, 'tier' => $tier], 'test');
    $pdo->exec("UPDATE support_tasks SET status = 'Done', done_at = UTC_TIMESTAMP(), evidence = 'done', call_id = '' WHERE ticket_id = $id");
    $pdo->prepare("INSERT INTO support_tasks (ticket_id, at, task, action, agent, status, done_at, evidence) VALUES (?, UTC_TIMESTAMP(), 'Package, release and byte check', 'release', 'Release & QA Engineering Lead', 'Done', UTC_TIMESTAMP(), 'release #837 live, byte-checked')")->execute([$id]);
    $pdo->prepare("UPDATE support_tickets SET status = 'Resolving', done_when = ?, tier = ? WHERE id = ?")->execute([$dw, $tier, $id]);
    return $id;
};
$missed = function (int $id) use ($S, $pdo) {   // into Verifying with its event missed (the follow off: no load, no Verify)
    SupportQueue::$follow = false; try { $S::apply($pdo, $id, 'all_tasks_done', ['reason' => 'Every task is done'], 'the system (test)'); } finally { SupportQueue::$follow = true; }
};
$addTask = function (int $id, string $words, string $action, string $agent, string $st, string $next = '') use ($pdo) {
    $pdo->prepare("INSERT INTO support_tasks (ticket_id, at, task, action, agent, status, next_step) VALUES (?, UTC_TIMESTAMP(), ?, ?, ?, ?, ?)")->execute([$id, $words, $action, $agent, $st, $next]);
    return (int) $pdo->lastInsertId();
};
$relN = 900;
$release = function (array $files, string $zip = '') use (&$relN) { $relN++; return ['id' => $relN, 'state' => 'live', 'zip_name' => ($zip !== '' ? $zip : 'test-' . $relN) . '.zip', 'live_at' => gmdate('Y-m-d H:i:s'), 'files' => array_fill_keys($files, 'x')]; };
$live = function (array $r) use ($pdo) { $pdo->prepare('REPLACE INTO site_release_settings (k, v) VALUES (?, ?)')->execute(['sw:' . (int) $r['id'], '{"state":"checked"}']); return ReleaseWatch::onLive($pdo, $r); };   // its sync already handled: the call returns at once-per-release, after the support read
$ENGINE = ['app/lib/SupportQueue.php'];

try {
    // ---- (a) the scenario: a release goes Live, the waiting ticket's Verify dispatches within that one ping ------------------------------
    $a = $mk('Waits for its Verify', $DW); $missed($a); $sent = [];
    $ok('(a) set-up: in Verifying, no Verify sent (its entry event was missed)', $status($a) === 'Verifying' && $verifies($a) === 0, [$status($a), $sent]);
    $r = $release($ENGINE); $live($r);
    $ok('(a) the release\'s Live event sends the round\'s Verify by code at once (one ping)', $verifies($a) === 1 && $lines($a, 'Verify sent by code (call sv-%') === 1, array_column($sent, 0));
    $ok('(a) the thread names the release that read it again', $lines($a, 'Release #' . $r['id'] . ' (test-' . $r['id'] . ') went live: the ticket was read again at once%Verify by code sent%') === 1);
    $live($r); $S::deriveAll($pdo);
    $ok('(a) a second Live event and the clock\'s catch-up send no second Verify and no second line', $verifies($a) === 1 && $lines($a, 'Release #%went live%') === 1);

    // ---- (b) ticket 2's shape ------------------------------------------------------------------------------------------------------------
    $b = $mk('Ticket 2 shape', $DW); $missed($b);
    $v1 = $addTask($b, 'Verify: each Done-when as a defined check', 'verify', 'Operations & Reconciliation Manager', 'No-go', 'Question to Project Manager: task stopped');
    $v2 = $addTask($b, 'Verify: each Done-when as a defined check (again)', 'verify', 'Operations & Reconciliation Manager', 'No-go', 'Question to Project Manager: task stopped');
    $v3 = $addTask($b, 'Verify Done-when items 1-5 against the live mirror: run the tests', 'verify', 'Project Manager', 'No-go', 'Question to Project Manager: could not clone');
    $rd = $addTask($b, 'Read Done-when item 2 (Verify Unread, call sv-' . $b . '-261224144809): #du-pre … · Unread: not read', 'verify', 'Operations & Reconciliation Manager', 'No-go', 'Question to Project Manager: could not verify');
    $S::apply($pdo, $b, 'time_exceeded', ['reason' => '6 minutes in Verifying, 5 allowed'], 'the clock');
    $ans = $addTask($b, 'Answer the escalation: read the ticket\'s open question and its thread, decide it within your authority (Tier I: decided here, never sent to Jason), record the answer, and the work goes on.', 'decide', 'Project Manager', 'No-go',
        'Question to Project Manager: task #0 stopped: run it again with what it needs, change it, or withdraw it? (No-go: the call to Project Manager\'s session did not start (GitHub said 422: client_payload is too large..))');
    $S::deriveAll($pdo);   // the live code's state before this release: the clock leaves it Escalated (timeOnly: its No-go tasks)
    $ok('(b) set-up: Escalated by the clock with an open question', $status($b) === 'Escalated' && $S::questionOpen($pdo, $S::ticket($pdo, $b)));
    $wd = $pdo->query("SELECT status FROM support_tasks WHERE id IN ($v1, $v2, $v3)")->fetchAll(PDO::FETCH_COLUMN);
    $ok('(b) any derive withdraws the session verify tasks Verify by code reads (superseded, #2377)', $wd === ['Withdrawn', 'Withdrawn', 'Withdrawn'] && strpos((string) $task($v1)['next_step'], 'Withdrawn: superseded: Verify by code reads this Done-when') === 0, $wd);
    $ok('(b) through the one applier, each with its Undo line', $lines($b, 'Applied (code, the system (Verify by code)): task_withdraw: task #' . $v1 . ' %') === 1, $pdo->query("SELECT body FROM support_thread WHERE ticket_id = $b ORDER BY id DESC LIMIT 4")->fetchAll(PDO::FETCH_COLUMN));
    $ok('(b) the reader task of the round that is over is withdrawn too (the next Verify makes its own; CTO 21207 change 4)', (string) $task($rd)['status'] === 'Withdrawn');
    $ok('(b) the escalation still waits for its answer (no new exit: Jason, 2026-12-19)', $status($b) === 'Escalated');
    $sent = []; $r2 = $release($ENGINE); $live($r2);
    $ok('(b) the engine release\'s Live event runs the Answer task once more (its 422 was the machinery\'s)', $taskCalls($ans) === 1 && in_array((string) $task($ans)['status'], ['Queued', 'Running'], true), [$task($ans), array_column($sent, 0)]);
    $ok('(b) said on the thread with the release', $lines($b, 'Task #' . $ans . ' runs again: its call did not start (GitHub said 422%release #' . $r2['id'] . '%') === 1);
    $ok('(b) still Escalated until the Project Manager answers', $status($b) === 'Escalated' && $verifies($b) === 0);
    $live($r2); $S::deriveAll($pdo); $R::nextSteps($pdo);
    $ok('(b) a second Live event runs it no second time', $taskCalls($ans) === 1 && $lines($b, 'Task #' . $ans . ' runs again%') === 1);
    $S::taskDone($pdo, $ans, 'Answered (Tier I): the open verify tasks are superseded by Verify by code; run this round\'s Verify by code.', 'Project Manager'); $R::afterDone($pdo, $ans);
    $ok('(b) the answer moves it back to Verifying (afterAnswered)', $status($b) === 'Verifying', $status($b));
    $ok('(b) and the round\'s Verify by code goes out at once, once', $verifies($b) === 1, array_column($sent, 0));

    // ---- (c) a release that doesn't change the engine reads only the ticket naming it -----------------------------------------------------
    $c1 = $mk('Names the zip', $DW); $missed($c1); $addTask($c1, 'Check the page after the release', 'task', 'Project Manager', 'Queued', 'waiting for release other-fix.zip');
    $c2 = $mk('Names nothing', $DW); $missed($c2); $sent = [];
    $r3 = $release(['app/admin/other.php'], 'other-fix'); $live($r3);
    $ok('(c) the ticket whose task names the zip is read again (its Verify sent)', $verifies($c1) === 1 && $lines($c1, 'Release #' . $r3['id'] . '%its tasks name the release%') === 1, array_column($sent, 0));
    $ok('(c) another open ticket is untouched (no line, no Verify)', $verifies($c2) === 0 && $lines($c2, 'Release #%') === 0);
    $c3 = $mk('Its Work ticket', $DW); $missed($c3); $pdo->exec("UPDATE support_tickets SET legacy_task_id = 4242 WHERE id = $c3"); $sent = [];
    $S::onReleaseLive($pdo, $release(['app/admin/other.php']), [4242]);
    $ok('(c) a ticket whose Work ticket is the release\'s is read again', $verifies($c3) === 1);
    $c4 = $mk('A bare number', $DW); $missed($c4); $sent = []; $r4 = $release(['app/admin/other.php']);
    $addTask($c4, 'Resolve task #' . $r4['id'] . ': check it', 'task', 'Project Manager', 'Queued', 'waiting for task #' . $r4['id']);
    $S::onReleaseLive($pdo, $r4, []);
    $ok('(c) a task naming "#<the release\'s id>" as a task number is not read as the release (CTO 21207 change 2)', $verifies($c4) === 0 && $lines($c4, 'Release #%') === 0);
    $S::deriveAll($pdo);   // (c2 is now sent by the clock's catch-up, as before: unchanged)

    // ---- (d) the pause: only the allow list --------------------------------------------------------------------------------------------
    $d1 = $mk('Paused', $DW); $missed($d1); $d2 = $mk('Allowed', $DW); $missed($d2); $sent = [];
    file_put_contents($pf, json_encode(['why' => 'test pause', 'allow' => [$d2]]));
    $live($release($ENGINE));
    $ok('(d) while paused, the allowed ticket is read again', $verifies($d2) === 1);
    $ok('(d) the paused ticket is not', $verifies($d1) === 0 && $lines($d1, 'Release #%') === 0);
    $dv = $addTask($d1, 'Verify: each Done-when as a defined check', 'verify', 'Operations & Reconciliation Manager', 'No-go'); $S::derive($pdo, $d1);
    $ok('(d) nor are its tasks withdrawn by a derive while the pause holds it', (string) $task($dv)['status'] === 'No-go');
    @unlink($pf); $pdo->prepare("UPDATE support_tasks SET status = 'Withdrawn' WHERE id = ?")->execute([$dv]);

    // ---- (e) staging reads nothing ------------------------------------------------------------------------------------------------------
    $e = $mk('On staging', $DW); $missed($e); $sent = [];
    putenv('STAGING=1'); $live($release($ENGINE)); putenv('STAGING=0');
    $ok('(e) staging\'s Live event reads no support ticket', $verifies($e) === 0 && $lines($e, 'Release #%') === 0);

    // ---- (f) Tier V is never touched ---------------------------------------------------------------------------------------------------
    $f = $mk('Founder ruling', $DW, 5); $missed($f);
    $fv = $addTask($f, 'Verify: each Done-when as a defined check', 'verify', 'Operations & Reconciliation Manager', 'No-go');
    $fa = $addTask($f, 'Answer the escalation: …', 'decide', 'CEO', 'No-go', 'Question to CEO: (No-go: the call to CEO\'s session did not start (GitHub said 422: client_payload is too large..))');
    $S::derive($pdo, $f); $sent = []; $live($release($ENGINE));
    $ok('(f) at Tier V its verify task is not withdrawn', (string) $task($fv)['status'] === 'No-go');
    $ok('(f) nor is its Answer task run again', $taskCalls($fa) === 0 && (string) $task($fa)['status'] === 'No-go');

    // ---- (g) the clock waits on a running read ------------------------------------------------------------------------------------------
    $g = $mk('Clock waits', $DW); $missed($g); $sent = []; $S::verifyOnEntry($pdo, $g);
    $ok('(g) set-up: a Verify by code is under way', $S::verifyRunning($pdo, $S::ticket($pdo, $g)));
    $pdo->exec("UPDATE support_thread SET at = DATE_SUB(UTC_TIMESTAMP(), INTERVAL 10 MINUTE) WHERE ticket_id = $g"); $pdo->exec("UPDATE support_tickets SET status_at = DATE_SUB(UTC_TIMESTAMP(), INTERVAL 10 MINUTE) WHERE id = $g"); $pdo->exec("UPDATE support_tasks SET at = DATE_SUB(UTC_TIMESTAMP(), INTERVAL 10 MINUTE), done_at = IF(done_at IS NULL, NULL, DATE_SUB(UTC_TIMESTAMP(), INTERVAL 10 MINUTE)) WHERE ticket_id = $g");
    $S::tick($pdo);
    $ok('(g) Critical, 10 minutes into its Verify by code: not escalated (the read is the work)', $status($g) === 'Verifying', $status($g));
    $pdo->exec("UPDATE support_thread SET at = DATE_SUB(UTC_TIMESTAMP(), INTERVAL 61 MINUTE) WHERE ticket_id = $g"); $pdo->exec("UPDATE support_tickets SET status_at = DATE_SUB(UTC_TIMESTAMP(), INTERVAL 61 MINUTE) WHERE id = $g"); $pdo->exec("UPDATE support_tasks SET at = DATE_SUB(UTC_TIMESTAMP(), INTERVAL 61 MINUTE), done_at = IF(done_at IS NULL, NULL, DATE_SUB(UTC_TIMESTAMP(), INTERVAL 61 MINUTE)) WHERE ticket_id = $g");
    $ok('(g) past VERIFY_WAIT_MIN it no longer counts as under way', !$S::verifyRunning($pdo, $S::ticket($pdo, $g)));
    $gn = $mk('No Done-when', null); $missed($gn); $pdo->exec("UPDATE support_tasks SET status = 'Done', done_at = DATE_SUB(UTC_TIMESTAMP(), INTERVAL 10 MINUTE) WHERE ticket_id = $gn AND status <> 'Done'");
    $pdo->exec("UPDATE support_thread SET at = DATE_SUB(UTC_TIMESTAMP(), INTERVAL 10 MINUTE) WHERE ticket_id = $gn"); $pdo->exec("UPDATE support_tickets SET status_at = DATE_SUB(UTC_TIMESTAMP(), INTERVAL 10 MINUTE) WHERE id = $gn"); $pdo->exec("UPDATE support_tasks SET at = DATE_SUB(UTC_TIMESTAMP(), INTERVAL 10 MINUTE), done_at = DATE_SUB(UTC_TIMESTAMP(), INTERVAL 10 MINUTE) WHERE ticket_id = $gn");
    $ok('(g) a ticket with no Done-when never holds the clock (verifyWhy\'s other reasons)', !$S::verifyRunning($pdo, $S::ticket($pdo, $gn)));
    $rt = $addTask($gn, 'Read Done-when item 1 (Verify Unread, call sv-x): …', 'verify', 'Operations & Reconciliation Manager', 'Running');
    $ok('(g) a reader task\'s running session holds it', $S::verifyRunning($pdo, $S::ticket($pdo, $gn)));
    $pdo->prepare("UPDATE support_tasks SET status = 'Withdrawn' WHERE id = ?")->execute([$rt]);
    $g2 = $mk('Clock as before', $DW); $missed($g2);
    $pdo->exec("UPDATE support_thread SET at = DATE_SUB(UTC_TIMESTAMP(), INTERVAL 10 MINUTE) WHERE ticket_id = $g2"); $pdo->exec("UPDATE support_tickets SET status_at = DATE_SUB(UTC_TIMESTAMP(), INTERVAL 10 MINUTE) WHERE id = $g2"); $pdo->exec("UPDATE support_tasks SET at = DATE_SUB(UTC_TIMESTAMP(), INTERVAL 10 MINUTE), done_at = IF(done_at IS NULL, NULL, DATE_SUB(UTC_TIMESTAMP(), INTERVAL 10 MINUTE)) WHERE ticket_id = $g2");
    $S::tick($pdo);
    $ok('(g) with no Verify under way the clock escalates as before', $status($g2) === 'Escalated', $status($g2));
} finally {
    if ($kept !== null) file_put_contents($pf, $kept); else @unlink($pf);
}
echo $n . ' checks, ' . $fails . " failed\n";
exit($fails ? 1 : 0);
