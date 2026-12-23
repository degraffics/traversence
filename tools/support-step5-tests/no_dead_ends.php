<?php
// Jason, 2026-12-23: "every task requires a response and zero dead-end". Every support task and ticket state has an exit that runs by itself:
// a stopped task goes to the Project Manager, then the CEO, then an alarm; a resolved one runs again with the answer; a "cannot" hands off;
// a lost wait or an unanswered escalation is found by the watchdog. Real SupportQueue/SupportRun on MariaDB.
//   MYSQL_TEST_DSN=… php no_dead_ends.php <site root>/app
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); $fails = 0; $n = 0;
$ok = function (string $name, bool $c, $i = null) use (&$fails, &$n) { $n++; echo ($c ? 'PASS ' : 'FAIL ') . $name . ($c || $i === null ? '' : ' — ' . mb_substr(json_encode($i, JSON_UNESCAPED_UNICODE), 0, 500)) . "\n"; if (!$c) $fails++; };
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
$exits = ['Open' => 'sweep → onTask', 'Working' => 'lostCalls (a call) and the watchdog (a wait)', 'Blocked' => 'handOff, and the watchdog', 'Done' => 'terminal', 'Withdrawn' => 'terminal (withdrawn with its reason, #2263 Release A)'];
$ok('every task status has a named exit', array_diff(SupportQueue::TASK_STATUSES, array_keys($exits)) === [], SupportQueue::TASK_STATUSES);
$tex = ['Incoming' => 'tick', 'Diagnosing' => 'derive/tick', 'Evaluating' => 'derive/tick', 'Resolving' => 'derive/tick', 'Escalated' => 'watchdog: the CEO answers', 'Pending' => 'pending_until/tick', 'Verifying' => 'derive/tick', 'Resolved' => 'three_days', 'Closed' => 'terminal'];
$ok('every ticket status has a named exit', array_diff(SupportQueue::STATUSES, array_keys($tex)) === [], SupportQueue::STATUSES);

// 1. a stopped task goes to the Project Manager as a task that runs now
$a = $mk('A stop'); $ta = $S::addTask($pdo, $a, 'Write the plan', 'plan', 'Project Manager', 'test');
$calls = []; $r = $stop($ta);
$pm = $byText('Resolve task #' . $ta . ':%');
$ok('a stop hands off at once: a decide task for the Project Manager, sent to its session', $pm && $pm['agent'] === 'Project Manager' && $pm['action'] === 'decide' && $pm['status'] === 'Working' && count($calls) === 1, [$r, $pm, count($calls)]);
$ok('the stopped task says what it waits on', strpos((string) $task($ta)['next_step'], 'waiting on its resolving task (Project Manager)') !== false, $task($ta));
// 2. the PM's answer runs the task again with it
$calls = []; $move(['task' => (int) $pm['id'], 'ticket' => $a, 'event' => 'task_done', 'evidence' => 'Run it again with the scope named in the request', 'session' => 'st-pm']);
$ok('the resolver done: the task runs again, its brief carries the answer', $task($ta)['status'] === 'Working' && count($calls) === 1 && strpos((string) ($calls[0]['brief'] ?? ''), 'after task #' . $pm['id']) !== false, [$task($ta), $calls]);
// 3. it stops again: the CEO; 4. again: an alarm, no third task
$stop($ta); $ceo = $byText('Resolve task #' . $ta . ':%');
$ok('the second stop goes to the CEO', $ceo && $ceo['agent'] === 'CEO' && (int) $ceo['id'] !== (int) $pm['id'], $ceo);
$move(['task' => (int) $ceo['id'], 'ticket' => $a, 'event' => 'task_done', 'evidence' => 'Try once more', 'session' => 'st-ceo']);
$before = (int) $pdo->query('SELECT COUNT(*) FROM support_tasks')->fetchColumn(); $stop($ta);
$ok('the third stop raises the alarm and makes no third task', (int) $pdo->query('SELECT COUNT(*) FROM support_tasks')->fetchColumn() === $before && strpos((string) $task($ta)['next_step'], 'Alarm raised') !== false, $task($ta));
// 5. a session's "cannot" hands off
$b = $mk('A cannot'); $tb = $S::addTask($pdo, $b, 'Fix the cause', 'task', 'Build & QA Sessions', 'test');
$out = $move(['task' => $tb, 'ticket' => $b, 'event' => 'cannot', 'why' => 'a 20-turn session cannot build and send a release', 'session' => 'st-x']);
$ok('a "cannot" is applied and hands the task to the Project Manager', $task($tb)['status'] === 'Blocked' && ($x = $byText('Resolve task #' . $tb . ':%')) && $x['agent'] === 'Project Manager', [$out, $task($tb)]);
// 6. the watchdog: a Blocked task with nothing running for it (as left before this release)
$c = $mk('Left blocked'); $tc = $S::addTask($pdo, $c, 'Old task', 'plan', 'Project Manager', 'test');
$pdo->exec("UPDATE support_tasks SET status = 'Blocked', next_step = 'No-go: old' WHERE id = $tc");
SupportRun::watchdog($pdo);
$ok('the watchdog hands off a Blocked task no task is working on', ($y = $byText('Resolve task #' . $tc . ':%')) && $y['status'] === 'Working', $y);
// 7. a wait past its limit
$d = $mk('Waiting'); $td = $S::addTask($pdo, $d, 'Release it', 'release', 'Build & QA Sessions', 'test');
$old = gmdate('Y-m-d H:i:s', time() - 30 * 3600); $pdo->exec("UPDATE support_tasks SET status = 'Working', call_id = '', next_step = 'waiting for the release' WHERE id = $td"); $pdo->exec("UPDATE support_tickets SET status_at = '$old' WHERE id = $d");
SupportRun::watchdog($pdo);
$ok('a wait with nothing heard in 24 hours is handed off', $task($td)['status'] === 'Blocked' && $byText('Resolve task #' . $td . ':%') !== null, $task($td));
// 8. an escalation with no one asked: the CEO answers it, the work goes on
$e = $mk('Escalated'); $S::addTask($pdo, $e, 'Confirm category and area', 'diagnose', 'Project Manager', 'test');
$S::apply($pdo, $e, 'escalate', ['reason' => 'needs a ruling'], 'a person');
$ok('the ticket is Escalated with its question open', (string) $S::ticket($pdo, $e)['status'] === 'Escalated' && $S::questionOpen($pdo, $S::ticket($pdo, $e)));
SupportRun::watchdog($pdo); $ans = $byText('Answer the escalation%');
$ok('the watchdog gives the CEO a task to answer it', $ans && (int) $ans['ticket_id'] === $e && $ans['agent'] === 'CEO' && $ans['status'] === 'Working', $ans);
SupportRun::watchdog($pdo);
$ok('it is not asked twice while that task runs', (int) $pdo->query("SELECT COUNT(*) FROM support_tasks WHERE ticket_id = $e AND task LIKE 'Answer the escalation%'")->fetchColumn() === 1);
$move(['task' => (int) $ans['id'], 'ticket' => $e, 'event' => 'task_done', 'evidence' => 'Decided within Tier IV: go on as asked', 'session' => 'st-ceo2']);
$ok('the CEO\'s answer takes the ticket out of Escalated', (string) $S::ticket($pdo, $e)['status'] !== 'Escalated', $S::ticket($pdo, $e)['status']);
// 9. a build task never goes to a 20-turn session: the site's release job takes it, and a job it can't send hands off
$f = $mk('Build'); $calls = []; $tf = $S::addTask($pdo, $f, 'Fix the cause in app/lib/X.php', 'build', 'Build & QA Sessions', 'test');
$ok('a build task is not sent to a 20-turn session', !array_filter($calls, fn ($p) => (int) $p['task'] === $tf), $calls);
$ok('a build job the site cannot send hands the task off (no Batch key here)', $task($tf)['status'] === 'Blocked' && $byText('Resolve task #' . $tf . ':%') !== null, $task($tf));
$g = $mk('Built'); $tg = $S::addTask($pdo, $g, 'Build it', 'plan', 'Build & QA Sessions', 'test'); $pdo->exec("UPDATE support_tasks SET status = 'Working', call_id = 'rel-st$tg-1' WHERE id = $tg");
SupportRun::onBuildAnswer($pdo, "rel-st$tg-1", true, 'Release job sent: rel-x.zip is in releases/inbox');
$ok('a build job that was sent marks its task done with the release named', $task($tg)['status'] === 'Done' && strpos((string) $task($tg)['evidence'], 'rel-x.zip') !== false, $task($tg));
// 10. the session brief never says to stop silently
$ok('the session brief asks for a recorded "cannot", never a silent stop', strpos((string) file_get_contents($app . '/lib/SupportRun.php'), 'do not record it') === false && strpos((string) file_get_contents($app . '/lib/SupportRun.php'), 'support_move.py cannot') !== false);
echo "$n checks, $fails failed\n"; exit($fails ? 1 : 0);
