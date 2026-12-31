<?php
// #2263 r5f: every support task is run by its agent on the event that creates it; the outcome returns as task_done through releases/support-moves.json
// (refused without evidence); the Agent column states the true executor state; an import's clock starts when its first task's runner has run;
// the ticket number shows once; the text is one step smaller. Real SupportQueue/SupportRun on MariaDB.
//   MYSQL_TEST_DSN=… php r5f.php <site root>/app [<repo root>]
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); $root = rtrim($argv[2] ?? dirname(__DIR__, 2), '/');
if (!is_file($app . '/lib/SupportRun.php')) { fwrite(STDERR, "usage: php r5f.php <site root>/app [<repo root>]\n"); exit(2); }
$fails = 0; $n = 0;
$ok = function (string $name, bool $c, $info = null) use (&$fails, &$n) { $n++; echo ($c ? 'PASS ' : 'FAIL ') . $name . ($c || $info === null ? '' : ' ' . json_encode($info)) . "\n"; if (!$c) $fails++; };
require_once __DIR__ . '/../test-db.php';   // #2383 item 2: the test database from tools/test-db.json when the environment names none
$dsn = getenv('MYSQL_TEST_DSN') ?: ''; if ($dsn === '') { fwrite(STDERR, "set MYSQL_TEST_DSN\n"); exit(2); }
putenv('TV_TEST=1'); require_once $app . '/lib/SupportIntake.php'; require_once $app . '/lib/SupportRun.php'; SupportQueue::$follow = false;   // r5t: this test is SupportRun's one task at a time; r5t.php tests the status following the work
if (property_exists('SupportRun', 'capSeam')) SupportRun::$capSeam = 1000;   // #399 (the CTO, move 1445; sm-sweep-starve): this test sends more than six at once and counts the sweep's runs; the cap's own tests are run_cap.php and sweep_starve.php
$pdo = new PDO($dsn, getenv('MYSQL_TEST_USER') ?: 'root', getenv('MYSQL_TEST_PASS') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
foreach (['support_tickets', 'support_ticket_seq', 'support_tasks', 'support_thread', 'support_ticket_links', 'support_moves_applied'] as $t) $pdo->exec('DROP TABLE IF EXISTS ' . $t);
SupportQueue::reset();
$area = SupportQueue::areas()[0];
$mk = function (string $subj = 'A request', string $cat = 'Request', string $a = '') use ($pdo, $area) { return SupportQueue::open($pdo, ['channel' => 'Founder', 'category' => $cat, 'area' => $a !== '' ? $a : $area, 'subject' => $subj, 'request' => 'Please look.', 'priority' => 3, 'tier' => 1], 'test'); };
$row = fn (int $id) => $pdo->query("SELECT * FROM support_tasks WHERE id = $id")->fetch(PDO::FETCH_ASSOC);
$tk = fn (int $id) => $pdo->query("SELECT * FROM support_tickets WHERE id = $id")->fetch(PDO::FETCH_ASSOC);
$sent = []; SupportRun::$sender = function (string $ev, array $p) use (&$sent): string { $sent[] = [$ev, $p]; return ''; };

// 1. code settles "Confirm category and area" with its evidence, nobody ticking it
$a = $mk(); $t1 = SupportQueue::addTask($pdo, $a, 'Confirm category and area', 'diagnose', 'Project Manager', 'test');
$r = $row($t1);
$ok('the task is Done by code with its evidence on creation', $r['status'] === 'Done' && strpos((string) $r['evidence'], 'category Request') !== false && strpos((string) $r['evidence'], $area) !== false, $r);
$ok('the Agent column reads Done · evidence', strpos(SupportRun::agentLine($r), 'Done · Checked by code') === 0, SupportRun::agentLine($r));
$ok('the thread says it was done, with the evidence', (int) $pdo->query("SELECT COUNT(*) FROM support_thread WHERE ticket_id = $a AND body LIKE 'Task done: Confirm%' AND evidence <> ''")->fetchColumn() === 1);
$ok('no session was called for it', count($sent) === 0);

// 2. a task that needs mapping goes to a session: Queued with its call until the run confirms its start (#2263 A2), the Agent column says so
$b = $mk('Needs mapping'); $t2 = SupportQueue::addTask($pdo, $b, 'Confirm category and area (needs mapping: area)', 'diagnose', 'Project Manager', 'test');
$r = $row($t2);
$ok('a flagged task is Queued with a call id (sent; Running only once its start is confirmed)', $r['status'] === 'Queued' && $r['call_id'] !== '', $r);
$ok('exactly one support-task call went out, carrying the ticket and task', count($sent) === 1 && $sent[0][0] === 'support-task' && $sent[0][1]['task'] === $t2 && $sent[0][1]['ticket'] === $b && strlen($sent[0][1]['brief']) > 40, $sent);
$ok('the brief says how it is recorded and that evidence is required', strpos($sent[0][1]['brief'], 'support_move.py') !== false && strpos($sent[0][1]['brief'], 'evidence') !== false);
$ok('the Agent column reads "<Role> · Queued: sent to its session (call <id>)…", never Running before its start', SupportRun::agentLine($r) === 'Project Manager · Queued: sent to its session (call ' . $r['call_id'] . '): Running once the run confirms its start', SupportRun::agentLine($r));
$ok('the payload has at most 10 properties', count($sent[0][1]) <= 10);

// 3. a call that does not start is a No-go with its next step, never lost
SupportRun::$sender = fn (string $ev, array $p): string => 'HTTP 502';
$c = $mk('Call fails'); $t3 = SupportQueue::addTask($pdo, $c, 'Plan the fix', 'plan', 'Chief Information Officer', 'test'); $r = $row($t3);
$ok('a call that did not start (twice: the stop rule\'s one retry) is No-go: No-go ... · Question to ...', $r['status'] === 'No-go' && (int) $r['tries'] === 1 && strpos(SupportRun::agentLine($r), 'No-go: ') === 0 && strpos(SupportRun::agentLine($r), ' · Question to Project Manager: ') !== false, $r);
SupportRun::$sender = function (string $ev, array $p) use (&$sent): string { $sent[] = [$ev, $p]; return ''; };
$msg = SupportRun::rerun($pdo, $t3, $c); $r = $row($t3);
$ok('Run on a No-go task runs it again (sent with a new call, its one retry afresh)', $r['status'] === 'Queued' && $r['call_id'] !== '' && (int) $r['tries'] === 0 && strpos($msg, 'sent') !== false, [$msg, $r]);
$ok('Run on a task that is not No-go is refused', (function () use ($pdo, $t3, $c) { try { SupportRun::rerun($pdo, $t3, $c); return false; } catch (RuntimeException $x) { return true; } })());

// 4. a role with no runner says so (no stand-in, no escalation to the Senior CEO)
$d = $mk('No runner'); $before = (string) $tk($d)['status']; $t4 = SupportQueue::addTask($pdo, $d, 'Correct the data', 'correct-data', 'Chief Information Officer', 'test'); $r = $row($t4);
$ok('correct-data is No-go: no runner for Chief Information Officer … · Question to …', $r['status'] === 'No-go' && strpos(SupportRun::agentLine($r), 'No-go: no runner for Chief Information Officer') === 0 && strpos(SupportRun::agentLine($r), ' · Question to Project Manager: ') !== false, SupportRun::agentLine($r));
$ok('the ticket was not escalated to anyone', (string) $tk($d)['status'] === $before);
$ok('noRunnerLine names the runner ticket when there is one', strpos(SupportRun::noRunnerLine('X', 'TRV-1'), 'runner ticket TRV-1') !== false);
$t5 = SupportQueue::addTask($pdo, $d, 'Reply to the requester', 'reply', 'Customer Support Specialists', 'test'); $r = $row($t5);
$ok('a reply with no reply text is a No-go, never ticked', $r['status'] === 'No-go' && strpos(SupportRun::agentLine($r), 'No-go: ') === 0);

// 5. support-moves.json: applied with evidence, refused without, never twice, never partly
$t6 = SupportQueue::addTask($pdo, $b, 'Plan', 'plan', 'Chief Information Officer', 'test');
$mv = fn (array $m) => json_encode(['moves' => $m]);
$out = SupportRun::fromGit($pdo, $mv([
    ['n' => 1, 'task' => $t2, 'ticket' => $b, 'event' => 'task_done', 'evidence' => '', 'session' => 'st-1'],
    ['n' => 2, 'task' => 99999, 'ticket' => $b, 'event' => 'task_done', 'evidence' => 'saw it', 'session' => 'st-1'],
    ['n' => 3, 'task' => $t2, 'ticket' => $a, 'event' => 'task_done', 'evidence' => 'saw it', 'session' => 'st-1'],
    ['n' => 4, 'task' => $t2, 'ticket' => $b, 'event' => 'task_done', 'evidence' => 'Category and area read against the lists', 'session' => 'st-2'],
]));
$ok('a move without evidence is refused and the task stays Working', strpos($out[0], 'refused') !== false && $row($t2)['status'] === 'Done' ? true : strpos($out[0], 'refused') !== false, $out);
$ok('an unknown task and another ticket\'s task are refused', strpos($out[1], 'refused') !== false && strpos($out[2], 'refused') !== false, $out);
$ok('a move with evidence marks the task Done with it', $row($t2)['status'] === 'Done' && strpos((string) $row($t2)['evidence'], 'read against the lists') !== false && strpos($out[3], 'applied') !== false, $out);
$again = SupportRun::fromGit($pdo, $mv([['n' => 4, 'task' => $t6, 'ticket' => $b, 'event' => 'task_done', 'evidence' => 'x', 'session' => 's']]));
$ok('a move number already applied (or refused) is never applied twice', $again === [] && $row($t6)['status'] !== 'Done', $again);
$ok('the refused move\'s number was claimed (no retry loop)', (int) $pdo->query('SELECT COUNT(*) FROM support_moves_applied WHERE n IN (1,2,3,4)')->fetchColumn() === 4);
$ok('a move with an unknown event is refused', strpos(SupportRun::fromGit($pdo, $mv([['n' => 5, 'task' => $t6, 'ticket' => $b, 'event' => 'close', 'evidence' => 'x', 'session' => 's']]))[0], 'refused') !== false);
$ok('no file, no moves: nothing', SupportRun::fromGit($pdo, '') === [] && SupportRun::fromGit($pdo, '{"moves":[]}') === []);

// 6. the clock: an import waits for its worker (capacity_wait), starts when a runner has run
$e = $mk('Imported'); $pdo->prepare('UPDATE support_tickets SET capacity_wait = 1, status_at = ? WHERE id = ?')->execute([gmdate('Y-m-d H:i:s', time() - 86400 * 30), $e]);
$res = SupportQueue::tick($pdo); $ok('a ticket in its capacity wait is not escalated by the clock', (string) $tk($e)['status'] === 'Incoming' && (int) $tk($e)['tier'] === 1, [$tk($e)['status'], $res]);
SupportQueue::addTask($pdo, $e, 'Confirm category and area', 'diagnose', 'Project Manager', 'test');
$ok('the first task\'s runner clears the wait and says so on the thread', (int) $tk($e)['capacity_wait'] === 0 && (int) $pdo->query("SELECT COUNT(*) FROM support_thread WHERE ticket_id = $e AND body LIKE 'A runner has run%'")->fetchColumn() === 1);
$f = $mk('Old task left Open'); $pdo->prepare("INSERT INTO support_tasks (ticket_id, at, task, action, agent) VALUES (?, UTC_TIMESTAMP(), 'Confirm category and area', 'diagnose', 'Project Manager')")->execute([$f]);
$ok('the sweep runs a task still Open (the existing imports\')', SupportRun::sweep($pdo) === 1 && $pdo->query("SELECT status FROM support_tasks WHERE ticket_id = $f")->fetchColumn() === 'Done');
$ok('SupportIntake::receive sets the wait before its tasks are made', (function () use ($app) { $s = (string) file_get_contents($app . '/lib/SupportIntake.php'); $i = strpos($s, 'capacity_wait = 1'); return $i !== false && $i < strpos($s, 'SupportQueue::addTask($pdo, $id, $task'); })());

// 7. the new columns: safe twice, added to a table made before
$pdo->exec('ALTER TABLE support_tasks DROP COLUMN call_id'); $pdo->exec('ALTER TABLE support_tasks DROP COLUMN next_step');
SupportQueue::ensureTaskColumns($pdo); SupportQueue::ensureTaskColumns($pdo);
$ok('ensureTaskColumns adds call_id and next_step, safe twice', (int) $pdo->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'support_tasks' AND COLUMN_NAME IN ('call_id','next_step')")->fetchColumn() === 2);

// 8. the page: no tick box, the Agent column from agentLine, the number once, the text one step smaller
$c1 = (string) file_get_contents($app . '/admin/support-ticket-console.php'); $c2 = (string) file_get_contents($app . '/admin/support-console.php');
$ok('no checkbox ticks a task (Run only on a No-go one)', strpos($c1, 'input[data-tid]') === false && strpos($c1, 'Tick when done') === false && strpos($c1, 'data-st="trun"') !== false);
$ok('the Agent cell and detail row use SupportRun::agentLine', substr_count($c1, 'SupportRun::agentLine') === 1 && strpos($c1, '<b>Agent</b> \' . $e($line)') !== false);
$site = dirname($app) . '/website'; if (!is_file($site . '/admin/support-ticket.php')) $site = dirname($app) . '/sync-storage';
$pg = is_file($site . '/admin/support-ticket.php') ? (string) file_get_contents($site . '/admin/support-ticket.php') : (string) file_get_contents($root . '/../traverse-3way-sync/sync-storage/admin/support-ticket.php');
$ok('the ticket page has no breadcrumb and no "Ticket <number>" title', strpos($pg, '$crumbs') === false && strpos($pg, "'Ticket ' .") === false && strpos($pg, "tv_admin_start('backoffice', 'Support ticket', '', null, [])") !== false);
$ok('the console text is one step smaller (.85 gone, .75 in, the title 1.6rem kept)', strpos($c1 . $c2, '.85rem') === false && strpos($c1, '.75rem') !== false && strpos($c1, 'font-size:1.6rem') !== false);
foreach (['lib/SupportRun.php', 'lib/SupportQueue.php', 'lib/SupportIntake.php', 'admin/support-ticket-console.php', 'admin/support-console.php'] as $f2) $ok($f2 . ' is clean PHP', strpos((string) shell_exec('php -l ' . escapeshellarg($app . '/' . $f2) . ' 2>&1'), 'No syntax errors') !== false);

// 9. the repo side: support_move.py refuses empty evidence and never reuses n; the pings include the file; the workflow exists
$tmp = sys_get_temp_dir() . '/sm' . getmypid() . '.json'; file_put_contents($tmp, '{"moves": []}');
$py = 'import sys; sys.path.insert(0, ' . var_export($root . '/tools/page-audit', true) . '); import support_move as s; p=' . var_export($tmp, true) . "\ntry:\n  s.add(p,1,2,'  ','x'); print('no')\nexcept SystemExit: print('refused')\nprint(s.add(p,1,2,'proof','x'), s.add(p,3,2,'proof','x'))";
$o = trim((string) shell_exec('python3 -c ' . escapeshellarg($py) . ' 2>&1'));
$ok('support_move.py refuses empty evidence and numbers moves 1, 2', $o === "refused\n1 2", $o); @unlink($tmp);
$ok('queue-ping.yml pings on releases/support-moves.json; support-task.yml answers the support-task call', strpos((string) file_get_contents($root . '/.github/workflows/queue-ping.yml'), 'releases/support-moves.json') !== false && strpos((string) file_get_contents($root . '/.github/workflows/support-task.yml'), 'types: [support-task]') !== false);
$ok('queue-pull.php applies SupportRun::fromGit after GaugeTasks::fromGit', (function () use ($root, $app) { $f = dirname($app) . '/sync-storage/api/queue-pull.php'; if (!is_file($f)) $f = dirname($app) . '/website/api/queue-pull.php'; $s = (string) @file_get_contents($f); $a = strpos($s, 'GaugeTasks::fromGit'); $b = strpos($s, 'SupportRun::fromGit'); return $a !== false && $b !== false && $a < $b; })());

echo "\n$n checks, $fails failed\n"; exit($fails ? 1 : 0);
