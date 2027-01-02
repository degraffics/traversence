<?php
// #399 sm-sweep-starve (Release & QA on sq-drain-399b, move 1442; ticket move 1443): with the pause off, the clock's sweep took its first 50 tasks in
// the queue's order, so tasks held only by SupportRun::RUN_CAP (PLACE) could fill all 50 and a $0 code task further down the backlog waited. The
// sweep now leaves the cap's line to the finish event (freed, R38) and spends its 50 on work that can run: with 60 capped paid tasks ahead and six
// running, it still runs the code tasks behind them; nothing more is sent; while places are free the first in line still take them first.
// Real SupportQueue/SupportRun on MariaDB. Writes and puts back the copy's pause file: run it on a copy of the site, never the live folder.
//   MYSQL_TEST_DSN=… php sweep_starve.php <site root copy>/app
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/');
if (!is_file($app . '/lib/SupportRun.php')) { fwrite(STDERR, "usage: php sweep_starve.php <site root copy>/app\n"); exit(2); }
require_once __DIR__ . '/../test-db.php';
$dsn = getenv('MYSQL_TEST_DSN') ?: ''; if ($dsn === '') { fwrite(STDERR, "set MYSQL_TEST_DSN\n"); exit(2); }
putenv('TV_TEST=1');
require_once $app . '/lib/SupportIntake.php'; require_once $app . '/lib/SupportRun.php';
$pdo = new PDO($dsn, getenv('MYSQL_TEST_USER') ?: 'root', getenv('MYSQL_TEST_PASS') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
foreach (['support_tickets', 'support_ticket_seq', 'support_tasks', 'support_thread', 'support_ticket_links', 'support_moves_applied'] as $t) $pdo->exec('DROP TABLE IF EXISTS ' . $t);
SupportQueue::reset();
$fails = 0; $n = 0;
$ok = function (string $name, bool $c, $got = null) use (&$fails, &$n) { $n++; echo ($c ? 'PASS ' : 'FAIL ') . $name . (!$c && $got !== null ? ' — ' . mb_substr(json_encode($got, JSON_UNESCAPED_UNICODE), 0, 500) : '') . "\n"; if (!$c) $fails++; };
$S = 'SupportQueue'; $R = 'SupportRun';
$pf = $app . '/data/support-paused.json'; $kept = is_file($pf) ? (string) file_get_contents($pf) : null;
$put = function (?array $d) use ($pf) { if ($d === null) { @unlink($pf); return; } @mkdir(dirname($pf), 0777, true); file_put_contents($pf, json_encode($d)); };
$sent = []; $R::$sender = function (string $ev, array $p) use (&$sent) { $sent[] = (int) ($p['task'] ?? 0); return ''; };
$R::$runnerState = fn (string $f) => 'active';
$S::$adrSeam = fn (array $t) => ['answer' => 'open', 'line' => 'nothing set for this', 'by' => 'test', 'src' => []];
$area = $S::areas()[0];
$mk = function (string $subject, int $priority = 3) use ($pdo, $S, $area) { $id = $S::open($pdo, ['channel' => 'Agent', 'category' => 'Question', 'area' => $area, 'subject' => $subject, 'request' => 'Please look.', 'sent_by' => 'Session', 'priority' => $priority, 'tier' => 1], 'Code'); $pdo->exec("UPDATE support_tickets SET visibility = 'staff' WHERE id = " . (int) $id); return $id; };
$task = fn (int $id) => $pdo->query("SELECT * FROM support_tasks WHERE id = $id")->fetch(PDO::FETCH_ASSOC);
$S::$follow = false;   // this test is the sweep's choice of tasks; r5t.php tests the status following the work
$add = function (int $tk, string $what, string $action = 'diagnose') use ($pdo, $S, &$sent) { $was = $sent; $id = $S::addTask($pdo, $tk, $what, $action, 'Project Manager', 'Code'); $sent = $was; $pdo->exec("UPDATE support_tasks SET status = 'Queued', call_id = '', next_step = '', done_at = NULL, evidence = NULL WHERE id = $id"); return $id; };
$start = function (int $id) use ($pdo, $R, $task) { $t = $task($id); if ($t['status'] === 'Queued' && (string) $t['call_id'] !== '') $R::onStarted($pdo, ['task' => $id, 'call' => $t['call_id'], 'run' => 'r' . $id], 'test'); };

try {
    $put(['off' => true, 'off_why' => 'move 1398', 'why' => 'test', 'since' => '2026-12-23T15:40:00Z', 'allow' => [], 'together' => true]);
    $ok('the pause is off', $R::pause($pdo) === null);
    $S::ensure($pdo);

    // the tickets first (each opens its own first tasks); those are set aside so only this test's tasks are in the queue
    $words = ['Ferry timetable for the Tuesday crossing', 'A broken map pin near the canyon overlook', 'Invoice email wording for storefront owners', 'Hiking trail closure notice in spring'];
    $rt = []; for ($i = 1; $i <= 6; $i++) $rt[$i] = $mk('Running ' . $i, 1);
    $lt = []; for ($i = 1; $i <= 60; $i++) $lt[$i] = $mk('In line ' . $i, 1);
    $ct = []; for ($i = 1; $i <= 4; $i++) $ct[$i] = $mk($words[$i - 1], 4);
    $pdo->exec("UPDATE support_tasks SET status = 'Withdrawn', call_id = ''");
    $sent = [];

    // six runs under way (Critical), then 60 more paid tasks in line behind them, all ahead of the code work in the queue's order
    $run = []; for ($i = 1; $i <= 6; $i++) { $run[$i] = $add($rt[$i], 'Find the answer in what is set ' . $i); $R::onTask($pdo, $run[$i]); $start($run[$i]); }
    $ok('six are running', $R::inFlight($pdo) === 6 && $sent === array_values($run), [$R::inFlight($pdo), $sent]);
    $line = []; for ($i = 1; $i <= 60; $i++) { $line[$i] = $add($lt[$i], 'Find the answer in what is set (line ' . $i . ')'); $R::onTask($pdo, $line[$i]); }
    $held = (int) $pdo->query("SELECT COUNT(*) FROM support_tasks WHERE id IN (" . implode(',', $line) . ") AND status = 'Queued' AND call_id = '' AND next_step LIKE " . $pdo->quote($R::PLACE . '%'))->fetchColumn();
    $ok('the 60 are held in line by the cap (PLACE), none sent', $held === 60 && count($sent) === 6, [$held, count($sent)]);

    // the code work behind them: three Diagnostics on Routine tickets, Queued and not yet run (made before their runner, or a retry)
    $code = []; for ($i = 1; $i <= 3; $i++) { $code[$i] = $add($ct[$i], 'ADR and duplicate check (Diagnose steps 1-2)'); }
    $order = $pdo->query("SELECT t.id FROM support_tasks t JOIN support_tickets k ON k.id = t.ticket_id WHERE t.status = 'Queued' AND t.call_id = '' ORDER BY k.priority, k.tier DESC, k.due_at, k.id, t.id LIMIT 50")->fetchAll(PDO::FETCH_COLUMN);
    $ok('in the queue\'s order the first 50 are all capped tasks (the case 1442 names)', count(array_intersect(array_map('intval', $order), $code)) === 0 && count($order) === 50, $order);

    $R::sweep($pdo);
    $done = array_map(fn ($id) => $task($id)['status'], $code);
    $ok('the sweep runs the code tasks behind 60 capped ones: all three Done by code', $done === [1 => 'Done', 2 => 'Done', 3 => 'Done'], $done);
    $ok('...and sends nothing: still six under way, the 60 still in line', count($sent) === 6 && $R::inFlight($pdo) === 6 && (int) $pdo->query("SELECT COUNT(*) FROM support_tasks WHERE id IN (" . implode(',', $line) . ") AND status = 'Queued' AND call_id = ''")->fetchColumn() === 60, [count($sent), $R::inFlight($pdo)]);

    // one ends: its event (R38) starts the first in line, in the queue's order, not the sweep
    $R::applyResult($pdo, ['task' => $run[1], 'outcome' => 'done', 'evidence' => 'Checked the decisions: it is set in 0184 §1.'], 'test');
    $ok('a run ends: the first in line is sent on that event', in_array($line[1], $sent, true) && count($sent) === 7 && $R::inFlight($pdo) === 6, [$sent, $R::inFlight($pdo)]);

    // places free at the sweep (a finish event missed): the first in line still take them first, then the rest of the 50 goes to other work
    $pdo->exec("UPDATE support_tasks SET status = 'Done', done_at = NOW() WHERE id IN (" . $run[2] . ',' . $run[3] . ")");   // two runs end, no event
    // sm-queue-six-tickets (#407 move 4747 §1, §3): the places are tickets, so two free places are two holders whose release call was missed:
    // nothing running, held past HOLD_IDLE_MIN; the sweep's backstop frees them and the first in line take them (no finish event needed)
    if (method_exists($R, 'placesHeld')) $pdo->exec("UPDATE support_tickets SET run_place = '" . gmdate('Y-m-d H:i:s', time() - ($R::HOLD_IDLE_MIN + 1) * 60) . "' WHERE id IN (" . $rt[2] . ',' . $rt[3] . ")");
    $more = $add($ct[4], 'ADR and duplicate check (Diagnose steps 1-2)');
    $R::sweep($pdo);
    $ok('with two places free the sweep fills them with the next two in line, in order', in_array($line[2], $sent, true) && in_array($line[3], $sent, true) && count($sent) === 9 && $R::inFlight($pdo) === 6 && (!method_exists($R, 'placesHeld') || $R::placesHeld($pdo) === 6), [$sent, $R::inFlight($pdo)]);
    $ok('...and still runs the code task behind the line', $task($more)['status'] === 'Done', $task($more));

    // a test ticket's task is left out of the sweep outside the tests (it starts nothing on the site)
    $src = (string) file_get_contents($app . '/lib/SupportRun.php');
    $ok('the sweep\'s pass leaves out test tickets outside the tests', strpos($src, "getenv('TV_TEST') !== '1' && self::testCol(\$pdo) ? ' AND k.is_test = 0' : ''") !== false);
} catch (Throwable $x) { $ok('no exception', false, $x->getMessage() . ' @' . $x->getFile() . ':' . $x->getLine()); }
finally { if ($kept !== null) file_put_contents($pf, $kept); else @unlink($pf); }
echo ($fails ? "$fails of $n FAILED" : "all $n passed") . "\n";
exit($fails ? 1 : 0);
