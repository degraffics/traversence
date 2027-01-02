<?php
// #399 (Jason, 2026-12-31: "The queue should be zero as the goal always"; 365 Incoming, 0 Diagnosing, behind the pause's one turn): the pause
// stops runs (sessions, Batch calls, build jobs), never code's own $0 checks. While app/data/support-paused.json has an allow list, a held
// ticket's task that code settles (the Diagnostic, Confirm category and area) is done at once on its event and by the clock's sweep
// (SupportRun::codeReady), so the ticket is picked up (Incoming → Diagnosing); a task code can't settle stays Queued with the pause's reason
// and CODE_TRIED, starts no run, and is not looked at again; a full stop (an empty list) holds everything; no pause changes nothing.
// Real SupportQueue/SupportRun on MariaDB. Writes and puts back the copy's pause file: run it on a copy of the site, never the live folder.
//   MYSQL_TEST_DSN=… php pause_code_runs.php <site root copy>/app
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/');
if (!is_file($app . '/lib/SupportRun.php')) { fwrite(STDERR, "usage: php pause_code_runs.php <site root copy>/app\n"); exit(2); }
require_once __DIR__ . '/../test-db.php';
$dsn = getenv('MYSQL_TEST_DSN') ?: ''; if ($dsn === '') { fwrite(STDERR, "set MYSQL_TEST_DSN\n"); exit(2); }
putenv('TV_TEST=1');
require_once $app . '/lib/SupportIntake.php'; require_once $app . '/lib/SupportRun.php';
$pdo = new PDO($dsn, getenv('MYSQL_TEST_USER') ?: 'root', getenv('MYSQL_TEST_PASS') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
foreach (['support_tickets', 'support_ticket_seq', 'support_tasks', 'support_thread', 'support_ticket_links', 'support_moves_applied', 'site_release_settings'] as $t) $pdo->exec('DROP TABLE IF EXISTS ' . $t);
SupportQueue::reset();
$fails = 0; $n = 0;
$ok = function (string $name, bool $c, $got = null) use (&$fails, &$n) { $n++; echo ($c ? 'PASS ' : 'FAIL ') . $name . (!$c && $got !== null ? ' — ' . mb_substr(json_encode($got, JSON_UNESCAPED_UNICODE), 0, 400) : '') . "\n"; if (!$c) $fails++; };
$S = 'SupportQueue'; $R = 'SupportRun';
$pf = $app . '/data/support-paused.json'; $kept = is_file($pf) ? (string) file_get_contents($pf) : null;
$put = function (?array $d) use ($pf) { if ($d === null) { @unlink($pf); return; } @mkdir(dirname($pf), 0777, true); file_put_contents($pf, json_encode($d)); };
$sent = []; $R::$sender = function (string $ev, array $p) use (&$sent) { $sent[] = (int) ($p['task'] ?? 0); return ''; };
$R::$runnerState = fn (string $f) => 'active';
$S::$adrSeam = fn (array $t) => ['answer' => 'open', 'line' => 'nothing set for this', 'by' => 'test', 'src' => []];
$area = $S::areas()[0];
$mk = function (string $subject) use ($pdo, $S, $area) { $id = $S::open($pdo, ['channel' => 'Agent', 'category' => 'Question', 'area' => $area, 'subject' => $subject, 'request' => 'Please look.', 'sent_by' => 'Session', 'priority' => 3, 'tier' => 1], 'Code'); $pdo->exec("UPDATE support_tickets SET visibility = 'staff' WHERE id = " . (int) $id); return $id; };
$task = fn (int $id) => $pdo->query("SELECT * FROM support_tasks WHERE id = $id")->fetch(PDO::FETCH_ASSOC);
$st = fn (int $id) => (string) $S::ticket($pdo, $id)['status'];
$add = function (int $tk, string $what) use ($pdo, $S) { $S::$follow = false; $id = $S::addTask($pdo, $tk, $what, 'diagnose', 'Project Manager', 'Code'); $S::$follow = true; $pdo->exec("UPDATE support_tasks SET status = 'Queued', call_id = '', next_step = '', done_at = NULL, evidence = NULL WHERE id = $id"); return $id; };

try {
    $allowed = $mk('The current work'); $a = $mk('Held, its checks are code\'s'); $b = $mk('Held, needs a session'); $c = $mk('Held, under a full stop');
    $put(['why' => 'test pause', 'since' => '2026-12-23T15:40:00Z', 'allow' => [$allowed], 'together' => true]);
    $pdo->exec("UPDATE support_tickets SET status = 'Incoming' WHERE id IN ($a, $b, $c)");

    // 1. on its own event: a held ticket's code-settled task is done now and the ticket is picked up; a session task stays held, no run
    $sent = [];
    $adr = $add($a, 'ADR and duplicate check (Diagnose steps 1-2)'); $cc = $add($a, 'Confirm category and area (Diagnose step 4)');
    $sess = $add($b, 'Find the answer in what is set');
    $R::onTask($pdo, $adr); $R::onTask($pdo, $cc); $R::onTask($pdo, $sess);
    $ok('paused with a list: a held ticket\'s Diagnostic and Confirm category are done by code on their event', $task($adr)['status'] === 'Done' && $task($cc)['status'] === 'Done', [$task($adr), $task($cc)]);
    $ok('...so it is picked up: Incoming → Diagnosing', $st($a) === 'Diagnosing', $st($a));
    $ok('a task code can\'t settle stays Queued with the pause\'s reason and that code looked first; no run started', $task($sess)['status'] === 'Queued' && (string) $task($sess)['call_id'] === '' && strpos((string) $task($sess)['next_step'], 'Queued: the support queue is paused: test pause.') === 0 && strpos((string) $task($sess)['next_step'], $R::CODE_TRIED) !== false && !in_array($sess, $sent, true) && $st($b) === 'Incoming', [$task($sess), $sent]);
    $ok('no session, Batch or build job was started for the held tickets', $sent === [], $sent);

    // 2. the clock's sweep (codeReady): the backlog held before this release is done in the queue's order; what code tried is left alone
    $b2 = $add($b, 'ADR and duplicate check (Diagnose steps 1-2)');
    $pdo->exec("UPDATE support_tasks SET next_step = 'Queued: the support queue is paused: test pause. It is another ticket\\'s turn; this ticket\\'s tasks run by themselves when its turn comes.' WHERE id = $b2");   // as the live backlog's
    $mapped = $add($b, 'Confirm category and area (needs mapping: area)');
    $before = $task($sess)['next_step'];
    $nr = $R::codeReady($pdo);
    $ok('codeReady runs the held backlog\'s code checks (the needs-mapping one is a session\'s, never selected)', $nr === 1 && $task($b2)['status'] === 'Done' && $task($mapped)['status'] === 'Queued' && $st($b) === 'Diagnosing', [$nr, $task($b2), $task($mapped), $st($b)]);
    $ok('codeReady leaves a task code already tried, and never starts a run', $task($sess)['next_step'] === $before && $task($sess)['status'] === 'Queued' && $sent === [], [$task($sess), $sent]);
    $ok('a second sweep finds nothing new (no loop)', $R::codeReady($pdo) === 0);
    $ok('the sweep itself counts it in (sweep → codeReady)', preg_match('/function sweep\(PDO \$pdo, int \$limit = 50\): int\s*\{(?:(?!\n    (?:public |private |protected )?(?:static )?function ).)*?\+ self::codeReady\(\$pdo\)/s', (string) file_get_contents($app . '/lib/SupportRun.php')) === 1);   // sm-sweep-starve: sweep's own sum, whatever its startReady passes; read to the next function, not the first '}' (sm-queue-six-tickets: the sweep's backstop has its own braces)

    // 3. a full stop (an empty list) holds everything, code's checks included
    $put(['why' => 'test full stop', 'since' => '2026-12-23T15:40:00Z']);
    $c1 = $add($c, 'ADR and duplicate check (Diagnose steps 1-2)');
    $R::onTask($pdo, $c1);
    $ok('a full stop: the Diagnostic waits too (Queued, the pause\'s reason, not marked as tried)', $task($c1)['status'] === 'Queued' && strpos((string) $task($c1)['next_step'], 'Queued: the support queue is paused: test full stop.') === 0 && strpos((string) $task($c1)['next_step'], $R::CODE_TRIED) === false && $st($c) === 'Incoming', $task($c1));
    $ok('a full stop: codeReady does nothing', $R::codeReady($pdo) === 0 && $task($c1)['status'] === 'Queued');

    // 4. no pause: codeReady does nothing (startReady runs every task) and a task runs as before
    $put(null);
    $ok('no pause: codeReady does nothing', $R::codeReady($pdo) === 0);
    $R::onTask($pdo, $c1);
    $ok('no pause: the Diagnostic runs by code as before and the ticket is picked up', $task($c1)['status'] === 'Done' && $st($c) === 'Diagnosing', [$task($c1), $st($c)]);
} catch (Throwable $x) { $ok('no exception', false, $x->getMessage() . ' @' . $x->getLine()); }
finally { if ($kept !== null) file_put_contents($pf, $kept); else @unlink($pf); }
echo ($fails ? "$fails of $n FAILED" : "all $n passed") . "\n";
exit($fails ? 1 : 0);
