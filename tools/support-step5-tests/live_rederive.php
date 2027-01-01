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
//  (g) the clock doesn't escalate a Verifying ticket while its Verify by code is under way; it does without one, or past VERIFY_WAIT_MIN;
//  (h) a status's time allowed measures waiting, never working: a Running task, a sent one, the pause hold the clock (Jason, 2026-12-24);
//  (i) the loop: the window is the priority a person or intake set, never shrunk by the clock's own raises (which still show it late);
//  (j) the byte check's path (a later process) reads the tickets again too; (k) a double withdrawal writes no "Refused" line;
//  (l) a person's Undo of a code withdrawal stands; (m) the Live event asks for the sync and records it before the support re-read.
//   MYSQL_TEST_DSN=… php tools/support-step5-tests/live_rederive.php <site root>/app
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); $fails = 0; $n = 0;
if (!is_file($app . '/lib/SupportRun.php')) { fwrite(STDERR, "usage: php live_rederive.php <site root>/app\n"); exit(2); }
$ok = function (string $name, bool $c, $i = null) use (&$fails, &$n) { $n++; echo ($c ? 'PASS ' : 'FAIL ') . $name . ($c || $i === null ? '' : ' — ' . mb_substr(json_encode($i, JSON_UNESCAPED_UNICODE), 0, 900)) . "\n"; if (!$c) $fails++; };
require_once __DIR__ . '/../test-db.php';   // #2383 item 2: the test database from tools/test-db.json when the environment names none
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
if (property_exists('SupportRun', 'capSeam')) SupportRun::$capSeam = 1000;   // sm-stopped-question-runner: the stopped tasks' decide tasks, sent and never started here, would hold the six places; this test is about something else (run_cap.php is the cap's)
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
$release = function (array $files, string $zip = '') use (&$relN) { $relN++; return ['id' => $relN, 'title' => 'test release ' . $relN, 'state' => 'live', 'zip_name' => ($zip !== '' ? $zip : 'test-' . $relN) . '.zip', 'live_at' => gmdate('Y-m-d H:i:s'), 'files' => array_fill_keys($files, 'x')]; };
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
    $pdo->prepare('UPDATE support_tasks SET call_id = ? WHERE id = ?')->execute(['st-' . $rt . '-' . gmdate('ymdHis'), $rt]);
    $ok('(g) a reader task\'s running session holds it', $S::verifyRunning($pdo, $S::ticket($pdo, $gn)));
    $pdo->prepare("UPDATE support_tasks SET status = 'Withdrawn' WHERE id = ?")->execute([$rt]);
    $g2 = $mk('Clock as before', $DW); $missed($g2);
    $pdo->exec("UPDATE support_thread SET at = DATE_SUB(UTC_TIMESTAMP(), INTERVAL 10 MINUTE) WHERE ticket_id = $g2"); $pdo->exec("UPDATE support_tickets SET status_at = DATE_SUB(UTC_TIMESTAMP(), INTERVAL 10 MINUTE) WHERE id = $g2"); $pdo->exec("UPDATE support_tasks SET at = DATE_SUB(UTC_TIMESTAMP(), INTERVAL 10 MINUTE), done_at = IF(done_at IS NULL, NULL, DATE_SUB(UTC_TIMESTAMP(), INTERVAL 10 MINUTE)) WHERE ticket_id = $g2");
    $S::tick($pdo);
    $ok('(g) with no Verify under way the clock escalates as before', $status($g2) === 'Escalated', $status($g2));

    // ---- (h) the clock measures waiting, never working (Jason, 2026-12-24) ----------------------------------------------------------------
    $back = function (int $id, int $min) use ($pdo) {   // every trace of activity $min minutes ago
        $pdo->exec("UPDATE support_thread SET at = DATE_SUB(UTC_TIMESTAMP(), INTERVAL $min MINUTE) WHERE ticket_id = $id");
        $pdo->exec("UPDATE support_tickets SET status_at = DATE_SUB(UTC_TIMESTAMP(), INTERVAL $min MINUTE) WHERE id = $id");
        $pdo->exec("UPDATE support_tasks SET at = DATE_SUB(UTC_TIMESTAMP(), INTERVAL $min MINUTE), done_at = IF(done_at IS NULL, NULL, DATE_SUB(UTC_TIMESTAMP(), INTERVAL $min MINUTE)) WHERE ticket_id = $id");
    };
    $h1 = $mk('A task runs', null); $missed($h1); $pdo->exec("UPDATE support_tasks SET status = 'Done' WHERE ticket_id = $h1 AND status <> 'Done'");
    $ht = $addTask($h1, 'Check the page', 'task', 'Project Manager', 'Running'); $back($h1, 30);
    $pdo->prepare('UPDATE support_tasks SET call_id = ? WHERE id = ?')->execute(['st-' . $ht . '-' . gmdate('ymdHis', time() - 30 * 60), $ht]); $tk = $S::tick($pdo);
    $ok('(h) the clock\'s run names each ticket it held and why (CTO 21248)', in_array((string) $S::ticket($pdo, $h1)['ticket_no'] . ': a task is running', $tk['held'] ?? [], true), $tk['held'] ?? null);
    $ok('(h) a Running task holds the clock (Critical Verifying, 30 minutes): not escalated', $status($h1) === 'Verifying' && $S::working($pdo, $S::ticket($pdo, $h1)) === 'a task is running', $status($h1));
    $pdo->prepare("UPDATE support_tasks SET status = 'Queued' WHERE id = ?")->execute([$ht]); $S::tick($pdo);
    $ok('(h) a task sent, its start not yet confirmed, holds it too', $status($h1) === 'Verifying');
    $pdo->prepare('UPDATE support_tasks SET call_id = ? WHERE id = ?')->execute(['st-' . $ht . '-' . gmdate('ymdHis', time() - 95 * 60), $ht]);
    $ok('(h) but not past its lost-call window (SupportRun::LOST_CALL_MIN; lostCalls takes it)', $S::working($pdo, $S::ticket($pdo, $h1)) === '');
    $pdo->prepare("UPDATE support_tasks SET status = 'Done', call_id = '', done_at = DATE_SUB(UTC_TIMESTAMP(), INTERVAL 30 MINUTE) WHERE id = ?")->execute([$ht]);
    $h2 = $mk('Paused, nothing held', null); $missed($h2); $pdo->exec("UPDATE support_tasks SET status = 'Done' WHERE ticket_id = $h2 AND status <> 'Done'"); $back($h2, 30);
    file_put_contents($pf, json_encode(['why' => 'test pause', 'allow' => []]));
    $ok('(h) the pause holds a ticket only while it holds one of its tasks (Release & QA 21271)', $S::working($pdo, $S::ticket($pdo, $h1)) === '');
    $hq = $addTask($h1, 'Waits for the pause', 'task', 'Project Manager', 'Queued'); $back($h1, 30); $S::tick($pdo);
    $ok('(h) the pause holding its task holds the clock (a wait the system made)', $status($h1) === 'Verifying');
    $S::tick($pdo);
    $ok('(h) a paused ticket with no task the pause holds is escalated as before', $status($h2) === 'Escalated', $status($h2));
    @unlink($pf); $pdo->prepare("UPDATE support_tasks SET status = 'Done', done_at = DATE_SUB(UTC_TIMESTAMP(), INTERVAL 30 MINUTE) WHERE id = ?")->execute([$hq]); $S::tick($pdo);
    $ok('(h) once nothing works and nothing holds it, the time allowed passes as before', $status($h1) === 'Escalated', $status($h1));

    // ---- (i) the loop: the clock's own raises never shrink the window ------------------------------------------------------------------
    $i1 = $mk('Routine, raised twice', null); $missed($i1); $pdo->exec("UPDATE support_tasks SET status = 'Done' WHERE ticket_id = $i1 AND status <> 'Done'");
    $pdo->exec("UPDATE support_tickets SET priority = 4 WHERE id = $i1");
    foreach (['Due', 'Urgent'] as $k => $pn) { $S::line($pdo, $i1, 'status', 'the clock', 'Time allowed passed: 30 minutes in Diagnosing, 15 allowed (now ' . $pn . '; the tier stays I)', 'Diagnosing', 'Escalated'); }
    $pdo->exec("UPDATE support_tickets SET priority = 2 WHERE id = $i1");
    $ok('(i) windowPriority: Urgent now, Routine as set (two raises by the clock)', $S::windowPriority($pdo, $S::ticket($pdo, $i1)) === 4, $S::windowPriority($pdo, $S::ticket($pdo, $i1)));
    $back($i1, 20); $S::tick($pdo);
    $ok('(i) 20 minutes in Verifying: Urgent\'s 15 would fire, Routine\'s 240 doesn\'t: not escalated', $status($i1) === 'Verifying', $status($i1));
    $S::line($pdo, $i1, 'action', 'Project Manager', 'Priority Routine → Urgent: the Founder is waiting'); $back($i1, 20);
    $ok('(i) a person\'s change sets the window again (Urgent)', $S::windowPriority($pdo, $S::ticket($pdo, $i1)) === 2);
    $S::tick($pdo);
    $ok('(i) and then the clock fires on Urgent\'s 15 minutes', $status($i1) === 'Escalated', $status($i1));
    $ok('(i) the clock still raises it (a late ticket is shown late, #2328)', (int) $S::ticket($pdo, $i1)['priority'] === 1);
    $ok('(i) its window is still the person\'s Urgent', $S::windowPriority($pdo, $S::ticket($pdo, $i1)) === 2);

    // ---- (j) the byte check (a later process: the release's own classes) reads the tickets again too -----------------------------------
    $j = $mk('Byte-check path', $DW); $missed($j); $S::verifyOnEntry($pdo, $j);
    $pdo->exec("UPDATE support_thread SET at = DATE_SUB(UTC_TIMESTAMP(), INTERVAL 70 MINUTE) WHERE ticket_id = $j AND body LIKE 'Verify sent by code%'");
    $ja = $addTask($j, 'Check the copy', 'task', 'Project Manager', 'No-go', 'Question to Project Manager: (No-go: the call to Project Manager\'s session did not start (GitHub said 422: client_payload is too large..))');
    $ref = new ReflectionProperty('Database', 'instance'); $ref->setAccessible(true); $ref->setValue(null, $pdo);
    $sl = new ReflectionMethod('ReleaseWatch', 'supportLive'); $sl->setAccessible(true);
    $rj = $release($ENGINE); unset($rj['state']); $sent = [];
    $sl->invoke(null, $rj, 'test-' . $rj['id']);
    $ok('(j) the byte check (no Work ticket linked) runs the machinery-stopped task once more', $taskCalls($ja) === 1, array_column($sent, 0));
    $sl->invoke(null, $rj, 'test-' . $rj['id']);
    $ok('(j) and only once per release', $taskCalls($ja) === 1);

    // ---- (k) two processes withdrawing the same task leave no "Refused" line ----------------------------------------------------------
    $k1 = $mk('Twice', $DW); $missed($k1); $kv = $addTask($k1, 'Verify: each Done-when as a defined check', 'verify', 'Operations & Reconciliation Manager', 'No-go');
    $S::supersededVerifyTasks($pdo, $S::ticket($pdo, $k1)); $S::supersededVerifyTasks($pdo, $S::ticket($pdo, $k1));
    $ok('(k) withdrawn once, no "Refused" line', (string) $task($kv)['status'] === 'Withdrawn' && $lines($k1, 'Refused%') === 0 && $lines($k1, '%task_withdraw: task #' . $kv . ' %') === 1);

    // ---- (l) a person's Undo of a code withdrawal stands (R23; Release & QA 21271) -------------------------------------------------------
    $l = $mk('Undo stands', $DW); $missed($l); $lv = $addTask($l, 'Verify: each Done-when as a defined check', 'verify', 'Operations & Reconciliation Manager', 'No-go');
    $S::derive($pdo, $l);
    $ok('(l) set-up: withdrawn by code', (string) $task($lv)['status'] === 'Withdrawn');
    $lid = (int) $pdo->query("SELECT id FROM support_thread WHERE ticket_id = $l AND undo_data LIKE '%task_withdraw%' ORDER BY id DESC LIMIT 1")->fetchColumn();
    $ua = $R::applyActions($pdo, $l, [['type' => 'undo', 'line_id' => $lid, 'reason' => 'the session should read it']], 'Project Manager', 'page');
    $ok('(l) the Undo applies', !empty($ua[0]['ok']), $ua);
    $S::derive($pdo, $l); $S::deriveAll($pdo);
    $ok('(l) and stands: the task is back to No-go after the derive the Undo runs and the clock\'s catch-up', (string) $task($lv)['status'] === 'No-go', $task($lv));
    $ok('(l) one withdrawal line only', $lines($l, '%task_withdraw: task #' . $lv . ' %') === 1);

    // ---- (m) the sync is asked for and recorded before the support re-read (R10; CTO Tier 4 move 21310) --------------------------------
    $mt = $mk('After the sync ask', $DW); $missed($mt); $sent = [];
    $rm = $release($ENGINE); $order = [];
    ReleaseWatch::$fake = function (string $m, string $u, ?array $j = null) use (&$order, $pdo, $mt): array {
        $order[] = 'github ' . $m . ' (support line: ' . (int) $pdo->query("SELECT COUNT(*) FROM support_thread WHERE ticket_id = $mt AND body LIKE 'Release #%'")->fetchColumn() . ')';
        return [500, 'not in this test'];
    };
    ReleaseWatch::onLive($pdo, $rm);
    $state = ReleaseWatch::get($pdo, (string) $rm['id']);
    $ok('(m) the release\'s sync state is recorded (asked, refused or a ticket) on the Live event', is_array($state) && isset($state['state']), $state);
    $ok('(m) and the support ticket is read again after it (its Verify sent)', $verifies($mt) === 1 && $lines($mt, 'Release #' . $rm['id'] . '%') === 1);
    $ok('(m) no request to GitHub came after the support re-read began', !array_filter($order, fn ($o) => strpos($o, '(support line: 1)') !== false), $order);
    ReleaseWatch::$fake = fn (string $m, string $u, ?array $j = null): array => [500, 'not in this test'];
} finally {
    if ($kept !== null) file_put_contents($pf, $kept); else @unlink($pf);
}
echo $n . ' checks, ' . $fails . " failed\n";
exit($fails ? 1 : 0);
