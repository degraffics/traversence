<?php
// Jason, 2026-12-23: "every task requires a response and zero dead-end". Every support task and ticket state has an exit that runs by itself.
// #2263 A2 (0184 §5's note of 2026-12-23, superseding the hand-off chain): a stopped task runs again once at most, then stops with ONE question
// to its named owner (the Project Manager) and no task is made; the owner's answer (Run, a change, a withdrawal) is its exit; a "cannot" is the
// same rule; a lost wait or a No-go that asks nothing or an unanswered escalation is found by the watchdog. Real SupportQueue/SupportRun on MariaDB.
//   MYSQL_TEST_DSN=… php no_dead_ends.php <site root>/app
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); $fails = 0; $n = 0;
$ok = function (string $name, bool $c, $i = null) use (&$fails, &$n) { $n++; echo ($c ? 'PASS ' : 'FAIL ') . $name . ($c || $i === null ? '' : ' — ' . mb_substr(json_encode($i, JSON_UNESCAPED_UNICODE), 0, 500)) . "\n"; if (!$c) $fails++; };
require_once __DIR__ . '/../test-db.php';   // #2383 item 2: the test database from tools/test-db.json when the environment names none
$dsn = getenv('MYSQL_TEST_DSN') ?: ''; if ($dsn === '') { fwrite(STDERR, "set MYSQL_TEST_DSN\n"); exit(2); }
putenv('TV_TEST=1'); require_once $app . '/lib/SupportIntake.php'; require_once $app . '/lib/SupportRun.php';
$pdo = new PDO($dsn, getenv('MYSQL_TEST_USER') ?: 'root', getenv('MYSQL_TEST_PASS') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
foreach (['support_tickets', 'support_ticket_seq', 'support_tasks', 'support_thread', 'support_ticket_links', 'support_moves_applied', 'users', 'control_log', 'control_alarms'] as $t) $pdo->exec("DROP TABLE IF EXISTS $t");
$pdo->exec('CREATE TABLE users (id INT AUTO_INCREMENT PRIMARY KEY, email VARCHAR(190) NOT NULL DEFAULT \'\', display_name VARCHAR(120) NOT NULL DEFAULT \'\', is_suspended TINYINT NOT NULL DEFAULT 0)');
SupportQueue::reset(); $S = 'SupportQueue';
$calls = []; SupportRun::$sender = function (string $ev, array $p) use (&$calls): string { $calls[] = $p; return ''; };
SupportQueue::$adrSeam = fn (array $t) => ['answer' => 'open', 'line' => 'nothing set for this', 'by' => 'test', 'src' => []];
$mk = fn (string $subj) => $S::open($pdo, ['channel' => 'Customer', 'category' => 'Request', 'area' => SupportQueue::areas()[0], 'subject' => $subj, 'request' => 'Please look.', 'sender_uid' => 7, 'priority' => 3, 'tier' => 2], 'test');
$task = fn (int $id) => $pdo->query("SELECT * FROM support_tasks WHERE id = $id")->fetch(PDO::FETCH_ASSOC);
$byText = function (string $like) use ($pdo) { $q = $pdo->prepare('SELECT * FROM support_tasks WHERE task LIKE ? ORDER BY id DESC LIMIT 1'); $q->execute([$like]); return $q->fetch(PDO::FETCH_ASSOC) ?: null; };
$move = function (array $m) use ($pdo) { static $k = 1000; $m['n'] = ++$k; return SupportRun::fromGit($pdo, json_encode(['moves' => [$m]])); };
$stop = function (int $id) use ($pdo, $task, $S) { $t = $task($id); $r = new ReflectionMethod('SupportRun', 'block'); $r->setAccessible(true); return $r->invoke(null, $pdo, $t, $S::ticket($pdo, (int) $t['ticket_id']), 'a test stop', 'its next owner rules on it', ''); };

// 0. every state has an exit (a new status fails this until its exit is named here and built)
$exits = ['Queued' => 'onTask on the event, the sweep; a sent call: onStarted, or lostCalls (its timeout); a wait: its event, or the watchdog (its timeout)', 'Running' => 'its result (applyResult, onBatchAnswer, onBuildAnswer), or lostCalls (its timeout)', 'No-go' => 'its one question: the owner\'s Run, a change or a withdrawal; the watchdog asks one that asks nothing', 'Done' => 'terminal', 'Withdrawn' => 'terminal (withdrawn with its reason, #2263 Release A)'];
$ok('every task status has a named exit', array_diff(SupportQueue::TASK_STATUSES, array_keys($exits)) === [] && array_diff(array_keys($exits), SupportQueue::TASK_STATUSES) === [], SupportQueue::TASK_STATUSES);
$tex = ['Incoming' => 'tick', 'Diagnosing' => 'derive/tick', 'Evaluating' => 'derive/tick', 'Resolving' => 'derive/tick', 'Escalated' => 'watchdog: the CEO answers', 'Pending' => 'pending_until/tick', 'Verifying' => 'derive/tick', 'Resolved' => 'three_days', 'Closed' => 'terminal'];
$ok('every ticket status has a named exit', array_diff(SupportQueue::STATUSES, array_keys($tex)) === [], SupportQueue::STATUSES);

// 1. a stop runs the task once more; 2. a second stop asks ONE question to the Project Manager, and no task is made
$a = $mk('A stop'); $ta = $S::addTask($pdo, $a, 'Write the plan', 'plan', 'Project Manager', 'test');
$calls = []; $n0 = (int) $pdo->query('SELECT COUNT(*) FROM support_tasks')->fetchColumn(); $r = $stop($ta);
$ok('a stop runs the task once more at once (a new call), no task made', $task($ta)['status'] === 'Queued' && (int) $task($ta)['tries'] === 1 && count($calls) === 1 && (int) $pdo->query('SELECT COUNT(*) FROM support_tasks')->fetchColumn() === $n0, [$r, $task($ta), count($calls)]);
$calls = []; $r = $stop($ta);
$ok('a second stop is not run again: ONE question to the Project Manager, its why kept, no task made', $task($ta)['status'] === 'No-go' && !$calls && strpos((string) $task($ta)['next_step'], 'No-go: a test stop') === 0 && strpos((string) $task($ta)['next_step'], ' · Question to Project Manager: ') !== false && (int) $pdo->query('SELECT COUNT(*) FROM support_tasks')->fetchColumn() === $n0 && $byText('Resolve task #' . $ta . ':%') === null, [$r, $task($ta)]);
$ok('the question is applied through the one applier, with a thread line', (int) $pdo->query("SELECT COUNT(*) FROM support_thread WHERE ticket_id = $a AND body LIKE 'Applied (code, the system): question: task #$ta stops:%'")->fetchColumn() === 1);
// 3. the owner's answer is its Run: it runs again with its one retry afresh
$calls = []; SupportRun::rerun($pdo, $ta, $a);
$ok('the owner\'s Run sends it again (Queued until its start is confirmed), its retry afresh', $task($ta)['status'] === 'Queued' && (int) $task($ta)['tries'] === 0 && count($calls) === 1, [$task($ta), $calls]);
SupportRun::watchdog($pdo);
$ok('the watchdog re-hands nothing: a No-go that asked its question waits for its owner', $byText('Resolve task #%') === null);
// 4. a session's "cannot" is the same rule
$b = $mk('A cannot'); $tb = $S::addTask($pdo, $b, 'Fix the cause', 'task', 'Build & QA Sessions', 'test');
$out = $move(['task' => $tb, 'ticket' => $b, 'event' => 'cannot', 'why' => 'a 20-turn session cannot build and send a release', 'session' => 'st-x']);
$ok('a "cannot" is applied: the task runs once more', $task($tb)['status'] === 'Queued' && (int) $task($tb)['tries'] === 1, [$out, $task($tb)]);
$out = $move(['task' => $tb, 'ticket' => $b, 'event' => 'cannot', 'why' => 'still cannot build it', 'session' => 'st-x2']);
$ok('a second "cannot" stops it with one question, no task made', $task($tb)['status'] === 'No-go' && strpos((string) $task($tb)['next_step'], ' · Question to Project Manager: ') !== false && $byText('Resolve task #' . $tb . ':%') === null, [$out, $task($tb)]);
// 5. the watchdog: a No-go task that asks no question (as left before this release, once moved from Blocked)
$c = $mk('Left blocked'); $tc = $S::addTask($pdo, $c, 'Old task', 'plan', 'Project Manager', 'test');
$pdo->exec("UPDATE support_tasks SET status = 'No-go', call_id = '', next_step = 'No-go: old · Next: the Project Manager' WHERE id = $tc");
SupportRun::watchdog($pdo);
$ok('the watchdog has a No-go that asks nothing ask its one question (no task made)', $task($tc)['status'] === 'No-go' && strpos((string) $task($tc)['next_step'], 'Question to Project Manager: ') !== false && $byText('Resolve task #' . $tc . ':%') === null, $task($tc));
// 5b. a chain made before A2: its resolving task's answer still runs the stopped task again
$pdo->exec("UPDATE support_tasks SET next_step = 'No-go: old · " . SupportRun::WAITING . " (Project Manager)' WHERE id = $tc");
$pdo->prepare("INSERT INTO support_tasks (ticket_id, at, task, action, agent, status, done_at, evidence) VALUES (?, UTC_TIMESTAMP(), ?, 'decide', 'Project Manager', 'Done', UTC_TIMESTAMP(), 'Run it again with the scope named')")->execute([$c, 'Resolve task #' . $tc . ': Old task stopped']);
$calls = []; SupportRun::watchdog($pdo);
$ok('a resolving task made before A2, done: the stopped task runs again with its answer', $task($tc)['status'] === 'Queued' && count($calls) === 1 && strpos((string) ($calls[0]['brief'] ?? ''), 'after task #') !== false, [$task($tc), $calls]);
// 6. a wait past its limit is a timeout: once more, then one question
$d = $mk('Waiting'); $td = $S::addTask($pdo, $d, 'Release it', 'release', 'Build & QA Sessions', 'test');
$old = gmdate('Y-m-d H:i:s', time() - 30 * 3600); $pdo->exec("UPDATE support_tickets SET status_at = '$old' WHERE id = $d");
$ok('a release task waits Queued for its event', $task($td)['status'] === 'Queued' && strpos((string) $task($td)['next_step'], 'waiting for') === 0, $task($td));
SupportRun::watchdog($pdo);
$ok('a wait with nothing heard in 24 hours is a timeout: it waits once more (its retry)', $task($td)['status'] === 'Queued' && (int) $task($td)['tries'] === 1, $task($td));
$pdo->exec("UPDATE support_tickets SET status_at = '$old' WHERE id = $d"); SupportRun::watchdog($pdo);
$ok('timed out again: one question, no task made', $task($td)['status'] === 'No-go' && strpos((string) $task($td)['next_step'], 'No-go: timed out: nothing was heard in 24 hours') === 0 && $byText('Resolve task #' . $td . ':%') === null, $task($td));
// 7. an escalation with no one asked: the CEO answers it, the work goes on
$e = $mk('Escalated'); $S::addTask($pdo, $e, 'Confirm category and area', 'diagnose', 'Project Manager', 'test');
$S::apply($pdo, $e, 'escalate', ['reason' => 'needs a ruling'], 'a person');
$ok('the ticket is Escalated with its question open', (string) $S::ticket($pdo, $e)['status'] === 'Escalated' && $S::questionOpen($pdo, $S::ticket($pdo, $e)));
SupportRun::watchdog($pdo); $ans = $byText('Answer the escalation%');
$ok('the watchdog gives the CEO a task to answer it (sent: Queued until its start is confirmed)', $ans && (int) $ans['ticket_id'] === $e && $ans['agent'] === 'CEO' && $ans['status'] === 'Queued' && (string) $ans['call_id'] !== '', $ans);
SupportRun::watchdog($pdo);
$ok('it is not asked twice while that task runs', (int) $pdo->query("SELECT COUNT(*) FROM support_tasks WHERE ticket_id = $e AND task LIKE 'Answer the escalation%'")->fetchColumn() === 1);
$move(['task' => (int) $ans['id'], 'ticket' => $e, 'event' => 'task_done', 'evidence' => 'Decided within Tier IV: go on as asked', 'session' => 'st-ceo2']);
$ok('the CEO\'s answer takes the ticket out of Escalated', (string) $S::ticket($pdo, $e)['status'] !== 'Escalated', $S::ticket($pdo, $e)['status']);
// 8. a build task never goes to a 20-turn session: the site's release job takes it, and a job it can't send stops by the rule
$f = $mk('Build'); $calls = []; $tf = $S::addTask($pdo, $f, 'Fix the cause in app/lib/X.php', 'build', 'Build & QA Sessions', 'test');
$ok('a build task is not sent to a 20-turn session', !array_filter($calls, fn ($p) => (int) $p['task'] === $tf), $calls);
$ok('a build job the site cannot send (no Batch key here): tried once more, then one question, no task made', $task($tf)['status'] === 'No-go' && (int) $task($tf)['tries'] === 1 && strpos((string) $task($tf)['next_step'], ' · Question to Project Manager: ') !== false && $byText('Resolve task #' . $tf . ':%') === null, $task($tf));
$g = $mk('Built'); $tg = $S::addTask($pdo, $g, 'Build it', 'plan', 'Build & QA Sessions', 'test'); $pdo->exec("UPDATE support_tasks SET status = 'Running', call_id = 'rel-st$tg-1' WHERE id = $tg");
SupportRun::onBuildAnswer($pdo, "rel-st$tg-1", true, 'Release job sent: rel-x.zip is in releases/inbox');
$ok('a build job that was sent marks its task done with the release named', $task($tg)['status'] === 'Done' && strpos((string) $task($tg)['evidence'], 'rel-x.zip') !== false, $task($tg));
// 9. the session brief never says to stop silently
$ok('the session brief asks for a recorded "cannot", never a silent stop', strpos((string) file_get_contents($app . '/lib/SupportRun.php'), 'do not record it') === false && strpos((string) file_get_contents($app . '/lib/SupportRun.php'), 'support_move.py cannot') !== false);
echo "$n checks, $fails failed\n"; exit($fails ? 1 : 0);
