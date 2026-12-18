<?php
// tools/pm-ask-tests/pm_ask_db.php: #741 Ask the PM on a real MariaDB (the live app with this build's files over it).
//   php pm_ask_db.php <app folder>   (DB_HOST, DB_USERNAME, DB_PASSWORD)
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/');
if (!is_file("$app/lib/PmAsk.php")) { fwrite(STDERR, "usage: php pm_ask_db.php <app folder>\n"); exit(2); }
foreach (['UsageMeter', 'AuditClock', 'Database', 'ControlLog', 'GaugeTasks', 'QueueTruth', 'QueueReview', 'QueueDispatch', 'TaskCall', 'DecidingPm', 'DesignGate', 'PmCommand', 'PmAsk', 'TaskThread'] as $c) if (is_file("$app/lib/$c.php")) require_once "$app/lib/$c.php";
if (!function_exists('tv_w_e')) { function tv_w_e(string $s): string { return htmlspecialchars($s, ENT_QUOTES); } }   // the admin's own helper (admin/widgets.php)
$f = 0; $n = 0; $ok = function (bool $b, string $w) use (&$f, &$n) { $n++; echo ($b ? '  ok  ' : 'FAIL  ') . $w . "\n"; if (!$b) $f++; };
$ok(PmAsk::ticketOf('why is #123 stuck?', null) === 123 && PmAsk::ticketOf('why stuck', 7) === 7 && PmAsk::ticketOf('what happened', null) === null && PmAsk::ticketOf('ask #5', 7) === 5, 'pure: the ticket a question is about');
$ok(PmAsk::hours('what happened overnight?') === 12 && PmAsk::hours('today') === 24 && PmAsk::hours('this week') === 168 && PmAsk::hours('last 3 days') === 72 && PmAsk::hours('last 9999 hours') === 720, 'pure: the window');
$pdo = new PDO('mysql:host=' . (getenv('DB_HOST') ?: 'localhost') . ';charset=utf8mb4', getenv('DB_USERNAME') ?: 't', getenv('DB_PASSWORD') ?: 't', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('DROP DATABASE IF EXISTS q741_test'); $pdo->exec('CREATE DATABASE q741_test CHARACTER SET utf8mb4'); $pdo->exec('USE q741_test');
GaugeTasks::ensure($pdo); ControlLog::ensure($pdo); DesignGate::ensure($pdo); QueueDispatch::ensureRecords($pdo); TaskThread::ensure($pdo);
$a = GaugeTasks::add($pdo, 'area:goals', 'First test ticket', 'why one', 'test', 'Tester', 1, 'UTC');
$b = GaugeTasks::add($pdo, 'area:goals', 'Second test ticket', 'why two', 'test', 'Tester', 1, 'UTC');
QueueDispatch::record($pdo, $a, 'Builder (test)', 'start', 'Started the build.');
QueueDispatch::record($pdo, $a, 'Builder (test)', 'question', 'Which page name fits?');
QueueDispatch::record($pdo, $b, 'Builder (test)', 'end', 'Sent the release.');
$r = PmAsk::answer($pdo, null, 'what happened overnight?');
$ok($r['mode'] === 'happened' && str_contains($r['answer'], 'record') && str_contains($r['answer'], '#' . $a) && str_contains($r['answer'], 'Open questions now'), 'overnight: answered from the records, with the open question');
$r = PmAsk::answer($pdo, null, "why is #$a stuck?");
$ok($r['mode'] === 'ticket' && $r['tickets'] === [$a] && str_contains($r['answer'], 'First test ticket') && str_contains($r['answer'], 'Open question'), 'why is #X stuck: the ticket, its condition and open question');
$r = PmAsk::answer($pdo, $b, 'status');
$ok($r['mode'] === 'ticket' && $r['tickets'] === [$b] && str_contains($r['answer'], 'Sent the release'), 'asked on a ticket: that ticket\'s records');
$r = PmAsk::answer($pdo, null, 'what is stuck?');
$ok($r['mode'] === 'stuck' && is_string($r['answer']), 'stuck: the queue\'s conditions');
$r = PmAsk::answer($pdo, null, 'why is #999999 stuck?');
$ok(str_contains($r['answer'], 'no ticket #999999'), 'unknown ticket: told, no error');
$r = PmAsk::answer($pdo, null, 'banana');
$ok($r['mode'] === 'help' && str_contains($r['answer'], 'what happened overnight'), 'unreadable question: says what it can answer');
try { PmAsk::answer($pdo, null, '  '); $ok(false, 'empty question refused'); } catch (RuntimeException $x) { $ok(true, 'empty question refused'); }
// directions
$m = PmAsk::direct($pdo, null, "Hold #$a until the design is reviewed", 'Jason', 1, 'UTC');
$c = (int) $pdo->query("SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = $a AND kind = 'decision' AND body LIKE 'Direction (Ask the PM): Hold%'")->fetchColumn();
$ok($c === 1 && str_contains($m, "#$a"), 'a direction naming the ticket is recorded on it as a decision');
PmAsk::direct($pdo, $b, 'Do this next', 'Jason', 1);
$ok((int) $pdo->query("SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = $b AND kind = 'decision'")->fetchColumn() === 1, 'a direction on a ticket page is recorded on that ticket');
foreach ([[null, 'No ticket named', 'Jason'], [null, '', 'Jason'], [$a, 'x', ''], [null, 'Do #999999 now', 'Jason']] as [$pg, $w, $who]) {
    try { PmAsk::direct($pdo, $pg, $w, $who, 1); $ok(false, 'refused: ' . $w); } catch (RuntimeException $x) { $ok(true, 'refused: "' . $w . '" by "' . $who . '": ' . $x->getMessage()); }
}
$ok(str_contains(PmAsk::render(null), 'data-wq-ask') && str_contains(PmAsk::render($a), 'data-ask-id="' . $a . '"') && str_contains(TaskThread::render($pdo, $a, false), 'data-wq-ask'), 'the ask box is on the page and on each ticket');
$pdo->exec('DROP DATABASE q741_test');
echo "\n$n checks, $f failed\n"; exit($f ? 1 : 0);
