<?php
// tools/control-board-tests/rescues-2061.php — ticket #2061 r1 on a real MariaDB: a move on a ticket by a Claude Code session is a
// rescue (marked on the applied move as GaugeTasks::fromGit applies it), and the count of tickets in a row Done on live with no rescue
// is read from those marks for the System Control Board (Rescues::streak, Rescues::line; #2061's Done when (2)). #735: only on tickets the
// deciding PM delivered, after its delivery plan (DecidingPm::measures' rule).
//   php rescues-2061.php <app folder: the live sync-app with the build's app/ copied over it>   (DB_HOST, DB_USERNAME, DB_PASSWORD)
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/');
if (!is_file("$app/lib/Rescues.php")) { fwrite(STDERR, "usage: php rescues-2061.php <app folder>\n"); exit(2); }
foreach (['Database', 'ControlLog', 'GaugeTasks', 'QueueTruth', 'QueueDispatch', 'PmCommand', 'Rescues'] as $c) require_once "$app/lib/$c.php";
$f = 0; $ok = function (bool $b, string $w) use (&$f) { echo ($b ? '  ok  ' : 'FAIL  ') . $w . "\n"; if (!$b) $f++; };

$ok(Rescues::bySession('CEO (session_01CXLi5hHQFMD1MvbchdbjAU)') && Rescues::bySession('Session (session_01CXLi5kGn8st51gbYp1rQ9X)'), 'pure: a CEO or builder session is a session');
$ok(!Rescues::bySession('Project Manager (pm-run 49919170511, plan 000)') && !Rescues::bySession('PM task call (47-261216)') && !Rescues::bySession('system · Project Manager') && !Rescues::bySession('Jason'), 'pure: a PM run, a task call, site code or a person is not');
$ok(!Rescues::isRescue('CEO (session_01CXLi5hHQFMD1MvbchdbjAU)', 9, 'Move 1 (CEO (session_01CXLi5hHQFMD1MvbchdbjAU)), task #9: made task #9'), 'pure: making the ticket is no rescue of it');
$ok(!Rescues::isRescue('CEO (session_01CXLi5hHQFMD1MvbchdbjAU)', 9, 'Move 1 (CEO (session_x)), task #9 refused: no open ticket'), 'pure: a refused move is none');
$ok(Rescues::delivered('Done: r1.zip is live and byte-checked, and its verifier passed; closed by the deciding PM (#2035)') && Rescues::delivered('Done: its change is on main (abc) and its verify call passed'), 'pure: a Done on live or on main counts');
$ok(!Rescues::delivered('Done: already built (the queue review, #2035)') && !Rescues::delivered('Done: cleared by its own check'), 'pure: a review\'s close or a gauge clearing does not');

$pdo = new PDO('mysql:host=' . (getenv('DB_HOST') ?: 'localhost') . ';charset=utf8mb4', getenv('DB_USERNAME') ?: 't', getenv('DB_PASSWORD') ?: 't', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('DROP DATABASE IF EXISTS qa_test_r2061'); $pdo->exec('CREATE DATABASE qa_test_r2061 CHARACTER SET utf8mb4'); $pdo->exec('USE qa_test_r2061');
GaugeTasks::ensure($pdo); ControlLog::ensure($pdo);
$have = array_column($pdo->query('SHOW COLUMNS FROM control_gauge_tasks')->fetchAll(PDO::FETCH_ASSOC), 'Field');
if (!in_array('due_on', $have, true)) $pdo->exec('ALTER TABLE control_gauge_tasks ADD COLUMN due_on DATE NULL');
QueueDispatch::ensure($pdo); QueueDispatch::ensureRecords($pdo); QueueTruth::ensure($pdo);
$pdo->exec("CREATE TABLE IF NOT EXISTS site_releases (id INT AUTO_INCREMENT PRIMARY KEY, zip_name VARCHAR(190) NOT NULL DEFAULT '', state VARCHAR(20) NOT NULL DEFAULT '', live_at DATETIME NULL, log MEDIUMTEXT NULL)");
$t = []; foreach (range(1, 8) as $i) { $t[$i] = GaugeTasks::add($pdo, 'area:control-board', 'Ticket ' . $i, 'asked', '', 'tester', 1); $pdo->prepare("UPDATE control_gauge_tasks SET ticket = 'work', stage = 'building' WHERE id = ?")->execute([$t[$i]]); }
// #735: the deciding PM delivered tickets 1–8 (its delivery plan, an hour ago): a rescue counts only on a ticket the PM delivered, after its plan
require_once "$app/lib/DecidingPm.php";
$plan = $pdo->prepare("INSERT INTO control_ticket_sessions (task_id, at, session, role, kind, body) VALUES (?, UTC_TIMESTAMP() - INTERVAL 1 HOUR, 'Project Manager (pm-run 1, plan 000)', 'project-manager', 'decision', ?)");
foreach ($t as $i => $id) $plan->execute([$id, DecidingPm::DELIVER . 'pm-run 1 delivers group ' . $i]);
// moves from git: an older history (marked on the first read), then the moves of this read
$old = ['moves' => [
    ['n' => 1, 'id' => $t[1], 'session' => 'CEO (session_01CXLi5hHQFMD1MvbchdbjAU)', 'record' => ['kind' => 'decision', 'body' => 'hand help', 'role' => 'CEO']],
]];
GaugeTasks::fromGit($pdo, json_encode($old));
$mk = (int) $pdo->query('SELECT rescue FROM control_gauge_task_git WHERE n = 1')->fetchColumn();
$ok($mk === 1, 'a CEO session\'s record on a ticket: marked a rescue as it is applied');
$moves = ['moves' => array_merge($old['moves'], [
    ['n' => 2, 'id' => $t[2], 'session' => 'Project Manager (pm-run 1, plan 000)', 'record' => ['kind' => 'result', 'body' => 'PM plan', 'role' => '']],
    ['n' => 3, 'id' => $t[3], 'session' => 'Builder (session_01CXLi5mHsPUzcdarjQA4yA8)', 'take' => true],
    ['n' => 4, 'session' => 'CEO (session_01CXLi5hHQFMD1MvbchdbjAU)', 'new' => ['gauge' => 'area:x', 'what' => 'A new one', 'why' => 'w', 'goal' => '', 'goal_words' => 'live harm']],
    ['n' => 5, 'id' => 99999, 'session' => 'CEO (session_01CXLi5hHQFMD1MvbchdbjAU)', 'take' => true],
])];
GaugeTasks::fromGit($pdo, json_encode($moves));
$r = $pdo->query('SELECT n, rescue FROM control_gauge_task_git ORDER BY n')->fetchAll(PDO::FETCH_KEY_PAIR);
$ok((int) $r[2] === 0, 'a PM run\'s move: not a rescue');
$ok((int) $r[3] === 1, 'a builder session taking a ticket: a rescue');
$ok((int) $r[4] === 0, 'a session making a new ticket: not a rescue of it');
$ok((int) $r[5] === 0, 'a refused move: not a rescue');
$ok(Rescues::mark($pdo) === 0, 'marked once: read again, nothing more');

// Done tickets, newest first: 3 clean, then #3 (rescued), then older clean ones
$done = function (int $id, string $how, int $minAgo) use ($pdo) { $pdo->prepare("UPDATE control_gauge_tasks SET cleared_at = UTC_TIMESTAMP() - INTERVAL ? MINUTE, done_how = ?, stage = 'confirmation' WHERE id = ?")->execute([$minAgo, $how, $id]); };
$done($t[4], 'Done: r4.zip is live and byte-checked, and its verifier passed; closed by the deciding PM (#2035)', 1);
$done($t[5], 'Done: its change is on main (abc) and its verify call passed', 2);
$done($t[6], 'Done: already built (the queue review, #2035)', 3);   // not counted either way
$done($t[7], 'Done: r7.zip is live and byte-checked', 4);
$done($t[3], 'Done: r3.zip is live and byte-checked', 5);
$done($t[8], 'Done: r8.zip is live and byte-checked', 6);
$s = Rescues::streak($pdo);
$ok($s['streak'] === 3, 'three tickets in a row Done on live with no rescue (' . $s['streak'] . ')');
$ok(is_array($s['last']) && $s['last']['id'] === $t[3] && $s['last']['n'] === 1, 'the last rescued: #' . $t[3]);
$ok($s['day'] === 2, 'two rescues in the last 24 hours (' . $s['day'] . ')');
[$tone, $label, $words] = Rescues::line($s);
$ok($tone === 'info' && str_contains($words, '3 of its deliveries in a row') && str_contains($words, 'the goal: 5') && str_contains($words, 'the last rescued was #' . $t[3]), 'the Board\'s line: ' . $words);
// a session's move on a Done ticket's work resets the count
GaugeTasks::fromGit($pdo, json_encode(['moves' => array_merge($moves['moves'], [['n' => 6, 'id' => $t[4], 'session' => 'CEO (session_01CXLi5hHQFMD1MvbchdbjAU)', 'record' => ['kind' => 'decision', 'body' => 'a note', 'role' => 'CEO']]])]));
$ok(Rescues::streak($pdo)['streak'] === 0, 'a session move on the newest Done ticket: the count is back to 0');
[$tone] = Rescues::line(Rescues::streak($pdo)); $ok($tone === 'warn', 'and the line warns');
$ok(Rescues::line(['streak' => 5, 'goal' => 5, 'last' => null, 'day' => 0])[0] === 'ok', 'five in a row: the goal met');

// #735 (Jason, 2026-12-17 12:50: "330 rescues in the last 24 hours"): a session's move on a ticket the PM never delivered, or on one before
// its plan, is no rescue: neither counted in the day nor making it "the last rescued"
$u = GaugeTasks::add($pdo, 'area:control-board', 'Not the PM\'s', 'asked', '', 'tester', 1);
$day = Rescues::streak($pdo)['day'];
GaugeTasks::fromGit($pdo, json_encode(['moves' => array_merge($moves['moves'], [['n' => 6, 'id' => $t[4], 'session' => 'CEO (session_01CXLi5hHQFMD1MvbchdbjAU)', 'record' => ['kind' => 'decision', 'body' => 'a note', 'role' => 'CEO']],
    ['n' => 7, 'id' => $u, 'session' => 'Builder (session_01CXLi5mHsPUzcdarjQA4yA8)', 'record' => ['kind' => 'start', 'body' => 'its own build', 'role' => 'Builder']],
    ['n' => 8, 'id' => $u, 'session' => 'Session (session_01CXLi5kGn8st51gbYp1rQ9X)', 'record' => ['kind' => 'end', 'body' => 'built', 'role' => 'Builder']]])]));
$ok(Rescues::streak($pdo)['day'] === $day, '#735: two session moves on a ticket the PM never delivered: no rescue counted (' . Rescues::streak($pdo)['day'] . ')');
$pdo->prepare("UPDATE control_ticket_sessions SET at = UTC_TIMESTAMP() + INTERVAL 1 HOUR WHERE task_id = ?")->execute([$t[3]]);   // #3's plan after its session's move
$s = Rescues::streak($pdo);
$ok(!is_array($s['last']) || $s['last']['id'] !== $t[3], '#735: a session move before the PM\'s plan is no rescue of its delivery: #' . $t[3] . ' is not "the last rescued"');
$ok(Rescues::after(['task_id' => 5, 'at' => '2026-12-17 10:00:00'], [5 => '2026-12-17 09:00:00']) && !Rescues::after(['task_id' => 5, 'at' => '2026-12-17 08:00:00'], [5 => '2026-12-17 09:00:00']) && !Rescues::after(['task_id' => 6, 'at' => '2026-12-17 10:00:00'], [5 => '2026-12-17 09:00:00']), 'pure: after its plan, on a delivered ticket only');
$ok(Rescues::after(['task_id' => 2061, 'at' => '2026-12-17 10:00:00'], [2067 => '2026-12-17 09:00:00'], [2061 => 2067]) && Rescues::count([['task_id' => 2061, 'at' => '2026-12-17 10:00:00', 'session' => 'S (session_aaaaaaaaaa)']], [2067 => '2026-12-17 09:00:00'], [2061 => 2067])[2067]['n'] === 1, 'pure: a replaced ticket\'s rescue counts on its replacement');

$src = (string) file_get_contents("$app/admin/control-console.php");
$ok(str_contains($src, 'Rescues::line(Rescues::streak($pdo))') && str_contains($src, "' . \$resc . "), 'the Work queue panel draws the line under its reading');
$pdo->exec('DROP DATABASE qa_test_r2061');
echo $f ? "\n$f failed\n" : "\nall passed\n"; exit($f ? 1 : 0);
