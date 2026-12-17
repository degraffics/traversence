<?php
// tools/report-tests/report-founder-late-2090.php — #2090's rework (the CEO, 17:03 UTC, Jason's request): two Report lines read wrong on
// live. "Past expected time: 0" while result vs time (ExpectedTime::summary, #2067 r4) read 84 late at 14:40; "Needs Founder 0" while #749's
// Decision Brief was sent and waits for Jason. Now: past expected time is ExpectedTime's own late count, each named with its step, time and
// condition; Needs Founder counts the Resolution briefs waiting for Jason, read from the tickets, and says the ones still being written.
//   php report-founder-late-2090.php <app folder: the live sync-app with the build's app/ over it>   (DB_HOST, DB_USERNAME, DB_PASSWORD)
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/');
if (!is_file("$app/lib/Report.php")) { fwrite(STDERR, "usage: php report-founder-late-2090.php <app folder>\n"); exit(2); }
foreach (['Database', 'ControlLog', 'GaugeTasks', 'QueueTruth', 'QueueDispatch', 'Report'] as $c) require_once "$app/lib/$c.php";
$f = 0; $n = 0; $ok = function (bool $b, string $w) use (&$f, &$n) { $n++; echo ($b ? '  ok  ' : 'FAIL  ') . $w . "\n"; if (!$b) $f++; };
if (!is_file("$app/lib/ExpectedTime.php")) { $ok(false, 'app/lib/ExpectedTime.php is on the site (#2067 r4)'); echo "FAILED $f of $n\n"; exit(1); }
require_once "$app/lib/ExpectedTime.php";

$pdo = new PDO('mysql:host=' . (getenv('DB_HOST') ?: 'localhost') . ';charset=utf8mb4', getenv('DB_USERNAME') ?: 't', getenv('DB_PASSWORD') ?: 't', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('DROP DATABASE IF EXISTS qa_test_rep2090b'); $pdo->exec('CREATE DATABASE qa_test_rep2090b CHARACTER SET utf8mb4'); $pdo->exec('USE qa_test_rep2090b');
$pdo->exec("SET time_zone = '+00:00'");
GaugeTasks::ensure($pdo); ControlLog::ensure($pdo);
$have = array_column($pdo->query('SHOW COLUMNS FROM control_gauge_tasks')->fetchAll(PDO::FETCH_ASSOC), 'Field');
if (!in_array('due_on', $have, true)) $pdo->exec('ALTER TABLE control_gauge_tasks ADD COLUMN due_on DATE NULL');
QueueDispatch::ensure($pdo); QueueDispatch::ensureRecords($pdo); QueueTruth::ensure($pdo);
$pdo->exec("CREATE TABLE IF NOT EXISTS site_releases (id INT AUTO_INCREMENT PRIMARY KEY, zip_name VARCHAR(190) NOT NULL DEFAULT '', title VARCHAR(255) NOT NULL DEFAULT '', state VARCHAR(20) NOT NULL DEFAULT 'staged', live_at DATETIME NULL, updated_at DATETIME NULL)");
$pdo->exec("CREATE TABLE IF NOT EXISTS site_release_settings (k VARCHAR(190) PRIMARY KEY, v TEXT NULL)");
$mk = function (string $what, string $ticket, string $stage) use ($pdo): int {
    $id = GaugeTasks::add($pdo, 'area:control-board', $what, 'asked', '', 'tester', 1, '', $ticket);
    $pdo->prepare('UPDATE control_gauge_tasks SET ticket = ?, stage = ?, done_when = \'it works\' WHERE id = ?')->execute([$ticket, $stage, $id]);
    return $id;
};
$brief = $mk('Decide: the date the search lock lifts', 'resolution', 'waiting');   // #749's case: its brief sent, waiting for Jason
$draft = $mk('Decide: a brief still being written', 'resolution', 'brief');
$late1 = $mk('Late: its release not sent', 'work', 'building');
$late2 = $mk('Late: no triage verdict', 'work', 'planning');
$onTime = $mk('On time', 'work', 'building');
ExpectedTime::ensure($pdo);
$put = $pdo->prepare('INSERT INTO ' . ExpectedTime::TABLE . ' (task_id, step, due_at, source, act, anchor_at, anchor_by, overdue_at, acted_at, cond, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP())');
$ago = fn (int $h) => gmdate('Y-m-d H:i:s', time() - $h * 3600);
$put->execute([$late1, ExpectedTime::STEP['building'], $ago(2), 'Due at Build, 120 min', 'retake', $ago(4), 'a delivery', $ago(1), $ago(1), 'Delayed: waiting on a PM deliver run (queue order)']);
$put->execute([$late2, 'its triage verdict (Plan)', $ago(3), 'Due at Plan, 60 min', 'triage', $ago(4), 'its creation', $ago(2), $ago(2), 'Escalated to the COO at 15:00 UTC, due by 2026-12-18 15:00 UTC']);
$put->execute([$onTime, ExpectedTime::STEP['building'], gmdate('Y-m-d H:i:s', time() + 3600), 'Due at Build, 120 min', 'retake', $ago(1), 'a delivery', null, null, '']);
$put->execute([$brief, 'the Founder\'s ruling on its Decision Brief', null, 'no expected time: a Tier 5 brief waits on the Founder', '', $ago(4), 'its brief sent', null, null, '']);

$in = Report::read($pdo, time());
$ok(count((array) ($in['founder']['waiting'] ?? [])) === 1 && (int) $in['founder']['waiting'][0]['id'] === $brief && count((array) ($in['founder']['brief'] ?? [])) === 1, 'read: the Resolution briefs from the tickets: 1 waiting for Jason, 1 being written');
$ok(count((array) ($in['expected'] ?? [])) === 4, 'read: every expected time (ExpectedTime::all)');
$r = Report::compose($in); $t = Report::text($r); $num = $r['numbers'];
$ok($num['needs_founder'] === 1 && str_contains($t, 'Waiting on Jason: 1 Tier 5 brief (and 1 being completed)'), 'Numbers: waiting on Jason counts the brief waiting for him (#749\'s case), and says the one being written');
$ok(str_contains($t, 'Tier 5 briefs (Needs Founder): 1') && str_contains($t, '#' . $brief . ' Decide: the date the search lock lifts · waiting since'), 'Needs attention: the waiting brief by name');
$ok($num['past_expected'] === 2 && str_contains($t, 'Past expected time: 2'), 'Numbers: past expected time is ExpectedTime\'s late count (' . $num['past_expected'] . '), never the queue\'s due-date flag alone');
$ok($num['past_expected'] === ExpectedTime::summary($pdo)['late'], 'the same number as result vs time\'s summary (queue-read.php\'s expected, live-read READ=expected)');
$ok(str_contains($t, 'Past its expected time: 2') && str_contains($t, '#' . $late1 . ' Late: its release not sent · ' . ExpectedTime::STEP['building'] . ' expected by ') && str_contains($t, 'Delayed: waiting on a PM deliver run') && str_contains($t, 'Escalated to the COO'), 'Needs attention: each late ticket with its step, its time and its condition');
preg_match_all('/^(?:Planning|Building|Implementation|Confirmation): \d+ · [^\n]*· (\d+) past expected time$/m', $t, $mm);
$ok(count($mm[1]) === 4 && array_sum(array_map('intval', $mm[1])) === 2, 'In progress: the stages\' late counts come from the same expected times (' . implode(', ', $mm[1]) . ')');
$ok(!str_contains($t, '#' . $onTime . ' On time · '), 'an on-time ticket is not named late');

echo $f ? "FAILED $f of $n\n" : "all $n passed\n";
exit($f ? 1 : 0);
