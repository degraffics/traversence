<?php
// #644 machinery fix (0184 §8; support key sm-queue-six-tickets; Jason 2027-01-01 20:58 UTC, move 4735: "You need to get the queue
// functional!"): a support move that is not applied is folded into its OWN ticket, never a new one. On the live code of 2027-01-01
// SupportRun::alertMove also opened a 'system' intake ticket ("A support move was not applied", TRV-20270101-00214..00218); those took run
// places, their own moves failed and opened more, and all 80 task starts of 19:03-20:03 UTC went to them.
// Checks: a failed move opens no ticket; the source ticket shows the failure with its owner's question; at most one open alarm per source
// ticket (the ControlAlarm stays, for the session manager); a failing move on an Alert ticket doesn't cascade.
//   MYSQL_TEST_DSN=… php test_move_fail_no_ticket.php <site root>/app
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); $fails = 0; $n = 0;
$ok = function (string $name, bool $c, $i = null) use (&$fails, &$n) { $n++; echo ($c ? 'PASS ' : 'FAIL ') . $name . ($c || $i === null ? '' : ' — ' . mb_substr(json_encode($i, JSON_UNESCAPED_UNICODE), 0, 600)) . "\n"; if (!$c) $fails++; };
require_once __DIR__ . '/../test-db.php';
$dsn = getenv('MYSQL_TEST_DSN') ?: ''; if ($dsn === '') { fwrite(STDERR, "set MYSQL_TEST_DSN\n"); exit(2); }
putenv('TV_TEST=1'); require_once $app . '/lib/SupportIntake.php'; require_once $app . '/lib/SupportRun.php';
$pdo = new PDO($dsn, getenv('MYSQL_TEST_USER') ?: 'root', getenv('MYSQL_TEST_PASS') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
foreach (['support_tickets', 'support_ticket_seq', 'support_tasks', 'support_thread', 'support_ticket_links', 'support_moves_applied', 'support_intake_seen', 'users', 'control_log', 'control_alarms', 'control_gauge_tasks'] as $t) $pdo->exec("DROP TABLE IF EXISTS $t");
$pdo->exec('CREATE TABLE users (id INT AUTO_INCREMENT PRIMARY KEY, email VARCHAR(190) NOT NULL DEFAULT \'\', display_name VARCHAR(120) NOT NULL DEFAULT \'\', is_suspended TINYINT NOT NULL DEFAULT 0)');
$pdo->exec("CREATE TABLE control_gauge_tasks (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, done_when TEXT NULL)");
SupportQueue::reset(); $S = 'SupportQueue';
$pf = $app . '/data/support-paused.json'; $kept = is_file($pf) ? (string) file_get_contents($pf) : null; @unlink($pf);
register_shutdown_function(function () use ($pf, $kept) { if ($kept !== null) file_put_contents($pf, $kept); });
SupportRun::$sender = fn (string $ev, array $p): string => '';
SupportRun::$replySender = fn (PDO $p, array $t, string $title, string $body, string $thing) => ['pulse' => 'delivered', 'email' => 'sent', 'detail' => 'System email (test)'];
SupportQueue::$adrSeam = fn (array $t) => ['answer' => 'open', 'line' => 'nothing set for this', 'by' => 'test', 'src' => []];
$mk = function (string $subj) use ($S, $pdo) { $id = $S::open($pdo, ['channel' => 'Customer', 'category' => 'Request', 'area' => SupportQueue::areas()[0], 'subject' => $subj, 'request' => 'Please look.', 'sender_uid' => 7, 'priority' => 3, 'tier' => 2], 'test'); if (method_exists('SupportQueue', 'access')) $pdo->exec('UPDATE support_tickets SET visibility = \'staff\' WHERE id = ' . (int) $id); return $id; };
$tickets = fn () => (int) $pdo->query('SELECT COUNT(*) FROM support_tickets')->fetchColumn();
$lines = fn (int $k, string $like) => (int) $pdo->query('SELECT COUNT(*) FROM support_thread WHERE ticket_id = ' . $k . ' AND body LIKE ' . $pdo->quote($like))->fetchColumn();
$alarms = fn (int $k) => (int) $pdo->query("SELECT COUNT(*) FROM control_alarms WHERE cleared_at IS NULL AND akey LIKE 'support:move:%' AND reading = " . $pdo->quote((string) SupportQueue::ticket($pdo, $k)['ticket_no']))->fetchColumn();
$move = function (array $m) use ($pdo) { static $k = 7000; if (!array_key_exists('n', $m)) $m['n'] = ++$k; return SupportRun::fromGit($pdo, json_encode(['moves' => [$m]])); };
$pdo->exec("INSERT INTO users (id, email, display_name) VALUES (7, 'm@example.com', 'Maria')");

// (1) a failed move opens no ticket; its own ticket shows the failure, with the owner's question
$a = $mk('Source ticket'); $ta = $S::addTask($pdo, $a, 'Do one', 'task', 'Support agent', 'test'); $tb = $S::addTask($pdo, $a, 'Do two', 'task', 'Support agent', 'test');
$before = $tickets();
$out = $move(['task' => $ta, 'ticket' => $a, 'event' => 'result', 'outcome' => 'maybe', 'evidence' => 'x', 'session' => 'st-a']);
$ok('(1) the move is refused', isset($out[0]) && strpos($out[0], 'refused:') !== false, $out);
$ok('(1) a failed move opens no ticket (no "A support move was not applied" ticket)', $tickets() === $before && (int) $pdo->query("SELECT COUNT(*) FROM support_tickets WHERE subject LIKE '%support move was not applied%'")->fetchColumn() === 0, [$before, $tickets()]);
$ok('(1) the source ticket shows the failure: one line with its named owner\'s question', $lines($a, 'Alert: support move % (task #' . $ta . ') was not applied%Question to Project Manager:%') === 1);
$ok('(1) the ControlAlarm stays, for the session manager, naming the source ticket', $alarms($a) === 1);
// (2) a second failed move on the same ticket: its own line, still one open alarm for the ticket, still no ticket
$move(['task' => $tb, 'ticket' => $a, 'event' => 'result', 'outcome' => 'maybe', 'evidence' => 'y', 'session' => 'st-b']);
$ok('(2) a second failed move: its own line on the same ticket', $lines($a, 'Alert: support move % (task #' . $tb . ') was not applied%') === 1);
$ok('(2) at most one open alarm per source ticket', $alarms($a) === 1 && (int) $pdo->query("SELECT COUNT(*) FROM control_alarms WHERE cleared_at IS NULL AND akey LIKE 'support:move:%'")->fetchColumn() === 1, $pdo->query('SELECT akey, n_times FROM control_alarms')->fetchAll(PDO::FETCH_ASSOC));
$ok('(2) still no new ticket', $tickets() === $before);
// (3) an Alert ticket (as the old code opened them, through the system door): a failing move on it doesn't cascade
$r = SupportIntake::receive('system', ['id' => 'support-move-0123456789ab', 'what' => 'A support move was not applied', 'detail' => 'support move 1 on TRV-x: refused', 'component' => 'support-queue'], $pdo);
$al = (int) $pdo->query("SELECT MAX(id) FROM support_tickets")->fetchColumn();
$tc = $S::addTask($pdo, $al, 'Read it', 'task', 'Project Manager', 'test');
$before = $tickets();
$out = $move(['task' => $tc, 'ticket' => $al, 'event' => 'result', 'outcome' => 'maybe', 'evidence' => 'z', 'session' => 'st-c']);
$move(['task' => $tc, 'ticket' => $al, 'event' => 'task_done', 'evidence' => '', 'session' => 'st-c2']);
$ok('(3) failing moves on an Alert ticket open no further ticket (no cascade)', $tickets() === $before, [$before, $tickets(), $out]);
$ok('(3) the Alert ticket shows its own failure instead', $lines($al, 'Alert: support move % (task #' . $tc . ') was not applied%') >= 1);
// (4) the same failure seen again on the next ping: no second line, no ticket
$move(['n' => 7001, 'task' => $ta, 'ticket' => $a, 'event' => 'result', 'outcome' => 'maybe', 'evidence' => 'x', 'session' => 'st-a']);
$ok('(4) a move already taken is not applied twice, and opens nothing', $tickets() === $before && $lines($a, 'Alert: support move 7001 %') === 1);
// (6) the data fix: open Alert tickets the old code opened are merged into the ticket their detail names (a chain of them too); Undo of merge restores
$src = $mk('Real ticket'); $srcNo = (string) $S::ticket($pdo, $src)['ticket_no'];
SupportIntake::receive('system', ['id' => 'support-move-aaaaaaaaaaaa', 'what' => 'A support move was not applied', 'detail' => 'support move 11 (task #1) on ' . $srcNo . ': refused: x. Next: the Project Manager reads the ticket', 'component' => 'support-queue'], $pdo);
$a1 = (int) $pdo->query('SELECT MAX(id) FROM support_tickets')->fetchColumn(); $a1No = (string) $S::ticket($pdo, $a1)['ticket_no'];
SupportIntake::receive('system', ['id' => 'support-move-bbbbbbbbbbbb', 'what' => 'A support move was not applied', 'detail' => 'support move 12 (task #2) on ' . $a1No . ': refused: y', 'component' => 'support-queue'], $pdo);
$a2 = (int) $pdo->query('SELECT MAX(id) FROM support_tickets')->fetchColumn();
$ok('(6) two Alert tickets are open before the fold', $a1 !== $a2 && $S::ticket($pdo, $a1)['merged_into'] === null && $S::ticket($pdo, $a2)['merged_into'] === null, [$a1, $a2]);
$move(['task' => $ta, 'ticket' => $a, 'event' => 'result', 'outcome' => 'maybe', 'evidence' => 'w', 'session' => 'st-f']);   // any ping's moves run the fold
$ok('(6) both are merged into the real ticket, the chained one too (never deleted)', (int) $S::ticket($pdo, $a1)['merged_into'] === $src && (int) $S::ticket($pdo, $a2)['merged_into'] === $src && (int) $pdo->query("SELECT COUNT(*) FROM support_tickets WHERE id IN ($a1, $a2)")->fetchColumn() === 2, [$S::ticket($pdo, $a1)['merged_into'], $S::ticket($pdo, $a2)['merged_into'], $src]);
$ok('(6) the real ticket\'s thread says each was merged in', $lines($src, '% merged into this ticket%') === 2);
$ok('(6) an Alert ticket naming no open ticket stays as it is', $S::ticket($pdo, $al)['merged_into'] === null);
$ok('(6) Undo of merge brings one back', $S::unmerge($pdo, $a1, 'test', '', 'checking the Undo') === 'Restored.' && $S::ticket($pdo, $a1)['merged_into'] === null);
$move(['task' => $ta, 'ticket' => $a, 'event' => 'result', 'outcome' => 'maybe', 'evidence' => 'u', 'session' => 'st-u']);   // the next ping runs the fold again
$ok('(6) the Undo sticks: the next ping does not fold it back (CTO No-go 4812)', $S::ticket($pdo, $a1)['merged_into'] === null && $lines($src, 'TRV-________-_____ merged into this ticket%') === 2, [$S::ticket($pdo, $a1)['merged_into']]);
$ok('(6) the fold says where its merge note points: #644', $lines($a1, '%(#644)%') + $lines($src, '%(#644)%') >= 1 && $lines($src, '%(#407)%') === 0);
// (7) a failed move with no ticket still takes the no-ticket path (SupportIntake::noGo), and opens no ticket
$before = $tickets();
SupportRun::fromGit($pdo, json_encode(['moves' => [['n' => 7900, 'event' => 'result', 'outcome' => 'maybe', 'evidence' => 'v', 'session' => 'st-g']]]));
$ok('(7) a failed move with no ticket takes noGo (a control log line) and opens no ticket', $tickets() === $before && (int) $pdo->query("SELECT COUNT(*) FROM control_log WHERE proc = 'support intake' AND what LIKE 'No-go: support move 7900 %'")->fetchColumn() === 1);
// (8) #644 A3 (diagnosis move 4987, decision 4990): the live Alert tickets 626-641 each name a Closed source, and the fold skipped a Closed
// target, so nothing folded. Now the fold merges into its Closed source (code only: merge's $intoClosed); the source stays Closed; Undo holds
$cs = $mk('Closed source'); $csNo = (string) $S::ticket($pdo, $cs)['ticket_no']; $pdo->exec("UPDATE support_tickets SET status = 'Closed' WHERE id = " . (int) $cs);
SupportIntake::receive('system', ['id' => 'support-move-cccccccccccc', 'what' => 'A support move was not applied', 'detail' => 'support move 21 (task #3) on ' . $csNo . ': refused: z', 'component' => 'support-queue'], $pdo);
$a3 = (int) $pdo->query('SELECT MAX(id) FROM support_tickets')->fetchColumn();
$ok('(8) an open Alert ticket names a Closed source before the fold', $a3 !== $cs && $S::ticket($pdo, $a3)['merged_into'] === null && (string) $S::ticket($pdo, $cs)['status'] === 'Closed');
$move(['task' => $ta, 'ticket' => $a, 'event' => 'result', 'outcome' => 'maybe', 'evidence' => 'c', 'session' => 'st-c8']);   // any ping's moves run the fold
$ok('(8) the Alert ticket is merged into its Closed source (never deleted)', (int) $S::ticket($pdo, $a3)['merged_into'] === $cs, [$S::ticket($pdo, $a3)['merged_into'], $cs, SupportRun::$lastError ?? null]);
$ok('(8) the source stays Closed, and its thread says the Alert was merged in', (string) $S::ticket($pdo, $cs)['status'] === 'Closed' && $lines($cs, '% merged into this ticket%') === 1, [$S::ticket($pdo, $cs)['status']]);
$px = ''; $b3 = $mk('A person\'s ticket'); try { $S::merge($pdo, $b3, $cs, 'test'); } catch (Throwable $x) { $px = $x->getMessage(); }
$ok('(8) a person\'s merge into a Closed ticket is still refused (no person\'s path has the flag)', strpos($px, 'is closed: reopen it') !== false && $S::ticket($pdo, $b3)['merged_into'] === null, $px);
$ok('(8) Undo of merge brings the Alert ticket back', $S::unmerge($pdo, $a3, 'test', '', 'checking the Undo') === 'Restored.' && $S::ticket($pdo, $a3)['merged_into'] === null && (string) $S::ticket($pdo, $cs)['status'] === 'Closed');
$move(['task' => $ta, 'ticket' => $a, 'event' => 'result', 'outcome' => 'maybe', 'evidence' => 'c2', 'session' => 'st-c9']);
$ok('(8) the Undo sticks: the next ping does not fold it back into the Closed source', $S::ticket($pdo, $a3)['merged_into'] === null && $lines($cs, 'TRV-________-_____ merged into this ticket%') === 1, [$S::ticket($pdo, $a3)['merged_into']]);
$fsrc = (string) file_get_contents($app . '/lib/SupportRun.php') . (string) file_get_contents($app . '/lib/SupportQueue.php');
$ok('(8) merge\'s $intoClosed is passed by the fold alone (one caller passes it true)', preg_match_all('/SupportQueue::merge\(.*, true\)/', $fsrc) === 1 && strpos($fsrc, 'bool $intoClosed = false') !== false);
// (5) the code: alertMove opens no intake ticket
$src = (string) file_get_contents($app . '/lib/SupportRun.php');
$i = strpos($src, 'private static function alertMove'); $body = $i === false ? '' : substr($src, $i, (int) strpos($src, "\n    }\n", $i) - $i);
$ok('(5) alertMove never calls SupportIntake::receive', $body !== '' && strpos($body, 'SupportIntake::receive') === false);
echo "$n checks, $fails failed\n"; exit($fails ? 1 : 0);
