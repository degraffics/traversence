<?php
// tools/deciding-pm-tests/r6b_2067_db.php — #2067 r6b on a real MariaDB: the live app with this build's files over it.
//   php r6b_2067_db.php <app folder: the live sync-app with the build's app/ copied over it>   (DB_HOST, DB_USERNAME, DB_PASSWORD)
// (1) The Plan gate refuses a Done when its verifier can't read (decisions/0183 §2; donewhen.py's rules): every clause names a page (a path
//     or an admin section, with the words it shows), a committed test, or a live-read read (the Report, expected times, a table's rows);
//     a clause only in collapsed detail or needing an unknown input is refused; a clause that names an event is its watched condition.
// (2) A verify whose result is "not yet observable: waits on <event>" records that event as the ticket's watched condition and is never
//     re-dispatched on the next read, only when that event's record arrives (#2102: verified 5 times 18:44-19:13 UTC, ~$0.13 each).
// (3) An executive's answer "re-take verify" starts the verify (#2090: the COO answered so at 18:16 and 19:16 UTC, moves 17524 and 17807,
//     and no verify ran; the next escalation asked again).
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/');
if (!is_file("$app/lib/GaugeTasks.php")) { fwrite(STDERR, "usage: php r6b_2067_db.php <app folder>\n"); exit(2); }
foreach (['UsageMeter', 'AuditClock', 'Database', 'ControlLog', 'GaugeTasks', 'QueueTruth', 'QueueReview', 'QueueDispatch', 'TeamRunner', 'Switches', 'TaskCall', 'DecidingPm', 'SearchIndex', 'DesignGate', 'FlowGuard', 'Dispatcher', 'PmCommand', 'DraftCheck'] as $c) require_once "$app/lib/$c.php";
$f = 0; $n = 0; $ok = function (bool $b, string $w) use (&$f, &$n) { $n++; echo ($b ? '  ok  ' : 'FAIL  ') . $w . "\n"; if (!$b) $f++; };
$pdo = new PDO('mysql:host=' . (getenv('DB_HOST') ?: 'localhost') . ';charset=utf8mb4', getenv('DB_USERNAME') ?: 't', getenv('DB_PASSWORD') ?: 't', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('DROP DATABASE IF EXISTS r6bx2067_test'); $pdo->exec('CREATE DATABASE r6bx2067_test CHARACTER SET utf8mb4'); $pdo->exec('USE r6bx2067_test');
GaugeTasks::ensure($pdo); ControlLog::ensure($pdo); DesignGate::ensure($pdo);
$have = array_column($pdo->query('SHOW COLUMNS FROM control_gauge_tasks')->fetchAll(PDO::FETCH_ASSOC), 'Field');
foreach (['due_on' => 'DATE NULL', 'build_brief' => 'TEXT NULL', 'owner_at' => 'DATETIME NULL', 'session_at' => 'DATETIME NULL', 'level_at' => 'DATETIME NULL', 'audit_key' => "VARCHAR(120) NOT NULL DEFAULT ''", 'tier' => 'TINYINT NULL'] as $c => $d) if (!in_array($c, $have, true)) $pdo->exec("ALTER TABLE control_gauge_tasks ADD COLUMN $c $d");
QueueDispatch::ensure($pdo); QueueDispatch::ensureRecords($pdo); QueueTruth::ensure($pdo); QueueReview::ensure($pdo); TeamRunner::ensure($pdo);
$pdo->exec("CREATE TABLE IF NOT EXISTS ai_batches (id INT AUTO_INCREMENT PRIMARY KEY, ticket INT, status VARCHAR(12), created_at DATETIME)");
$pdo->exec("CREATE TABLE IF NOT EXISTS feature_switches (switch_key VARCHAR(64) NOT NULL PRIMARY KEY, state VARCHAR(8) NOT NULL DEFAULT 'off', share_pct TINYINT UNSIGNED NOT NULL DEFAULT 0, killed TINYINT(1) NOT NULL DEFAULT 0, note VARCHAR(255) NOT NULL DEFAULT '', updated_at DATETIME NULL, updated_by INT NULL)");
$pdo->exec("CREATE TABLE IF NOT EXISTS search_index_state (k VARCHAR(190) NOT NULL PRIMARY KEY, v MEDIUMTEXT NULL, v_long MEDIUMTEXT NULL, updated_at DATETIME NULL)");
$pdo->exec('CREATE TABLE IF NOT EXISTS site_release_settings (k VARCHAR(40) NOT NULL PRIMARY KEY, v TEXT NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
$pdo->exec("CREATE TABLE IF NOT EXISTS site_releases (id INT NOT NULL PRIMARY KEY, state VARCHAR(20) NOT NULL DEFAULT 'staged', zip_name VARCHAR(190) NOT NULL DEFAULT '', log MEDIUMTEXT NULL, live_at DATETIME NULL)");
GaugeTasks::$exportFn = function () {};
TaskCall::$sender = fn (string $ev, array $p) => ''; TaskCall::$claims = fn () => [];
AuditClock::$askFor = fn (string $e, array $p) => ''; AuditClock::$runsFor = fn (string $file) => [];
Switches::set($pdo, 'pm_task_calls', 'on', 0, false, 'on', 7);
$mk = function (string $what, array $set) use ($pdo): int { $id = GaugeTasks::add($pdo, 'area:records', $what, 'asked', '', 'tester', 1);
    $set += ['ticket' => 'work', 'session' => '', 'goal' => 'g', 'priority' => 3];
    $k = array_keys($set); $pdo->prepare('UPDATE control_gauge_tasks SET ' . implode(', ', array_map(fn ($c) => "$c = ?", $k)) . ' WHERE id = ?')->execute([...array_values($set), $id]);
    $pdo->prepare('DELETE FROM control_ticket_sessions WHERE task_id = ?')->execute([$id]); return $id; };   // no scope call from its add (its call id would match the verify's)
$row = fn (int $id) => GaugeTasks::task($pdo, $id);
$recs = function (int $id, string $like) use ($pdo): int { $st = $pdo->prepare('SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = ? AND body LIKE ?'); $st->execute([$id, $like]); return (int) $st->fetchColumn(); };
$nn = 910000; $git = function (array ...$moves) use ($pdo, &$nn): array { foreach ($moves as &$m) $m['n'] = ++$nn; return GaugeTasks::fromGit($pdo, json_encode(['moves' => $moves])); };
$call = fn (string $c, string $m, ...$a) => method_exists($c, $m) ? $c::$m(...$a) : '';
$PM = 'Project Manager (pm-run 50139549480, plan 000)';
$verifies = fn (int $id) => $recs($id, 'Called a task session (verify, call %');
$lastCall = function (int $id) use ($pdo): string { $st = $pdo->prepare("SELECT body FROM control_ticket_sessions WHERE task_id = ? AND body LIKE 'Called a task session (verify, call %' ORDER BY id DESC LIMIT 1"); $st->execute([$id]);
    return preg_match('/call ([^\s)]+)\)/', (string) $st->fetchColumn(), $m) ? $m[1] : ''; };
$age = function (int $id, int $min) use ($pdo) { $pdo->prepare('UPDATE control_ticket_sessions SET at = at - INTERVAL ? MINUTE WHERE task_id = ?')->execute([$min, $id]); $pdo->prepare('UPDATE control_gauge_tasks SET stage_at = stage_at - INTERVAL ? MINUTE WHERE id = ?')->execute([$min, $id]); };

// ---- (1) the Plan gate reads the Done when as its verifier will ------------------------------------------------------------------------
if (property_exists('GaugeTasks', 'dwSecs')) GaugeTasks::$dwSecs = ['service register' => '/admin/config/register', 'releases' => '/admin/config/releases'];
$p1 = $mk('A fix at Planning', ['stage' => 'planning', 'done_when' => '']);
$l = $git(['session' => $PM, 'id' => $p1, 'done_when' => 'the queue moves faster; nothing waits']);
$ok((string) $row($p1)['done_when'] === '', 'a Done when no read can see ("the queue moves faster") is refused at the Plan gate');
$ok(str_contains(implode(' ', $l), 'verifier can\'t read'), 'with why and the forms to write (' . mb_substr(implode(' ', $l), 0, 150) . ')');
$git(['session' => $PM, 'id' => $p1, 'done_when' => 'report-numbers-test passes; the Report\'s Objectives, when expanded, show a measure']);
$ok((string) $row($p1)['done_when'] === '', '#2090\'s pattern: a clause only in collapsed detail is refused');
$git(['session' => $PM, 'id' => $p1, 'done_when' => "/listing/<slug> shows 'Open now'"]);
$ok((string) $row($p1)['done_when'] === '', 'a page that needs an input nobody has (/listing/<slug>) is refused');
$git(['session' => $PM, 'id' => $p1, 'done_when' => 'no two runs share a ticket or scope file in releases/pm-locks.json']);
$ok((string) $row($p1)['done_when'] === '', 'a repo path is not an admin section by its word ("releases/…" is no page)');
$good = "/admin/config/control shows 'Report'; Service register shows 'Bluehost'; r6b_2067_db-test passes; the Report's Past expected time equals the expected times' late count";
$git(['session' => $PM, 'id' => $p1, 'done_when' => $good]);
$ok((string) $row($p1)['done_when'] === $good, 'pages with their words, a section by its label, a committed test and the live-read reads apply');
$p2 = $mk('#2102 planned', ['stage' => 'planning', 'done_when' => '']);
$dw2 = 'parallel_752_db-test passes; pm-run.yml shows 3 runs in progress at once when triage and deliveries both wait';
$git(['session' => $PM, 'id' => $p2, 'done_when' => $dw2]);
$ok((string) $row($p2)['done_when'] === $dw2 && $recs($p2, 'Plan gate (#2067 r6b): its Done when names an event%when triage and deliveries both wait%') === 1, '#2102\'s event clause applies and is said as its watched condition at Confirmation');
$p3 = $mk('Planned before r6b', ['stage' => 'planning', 'done_when' => 'it works for everyone', 'owner' => 'Project Manager']);
$gate = GaugeTasks::gate($pdo, $row($p3));
$ok((bool) array_filter($gate, fn ($g) => str_contains($g, 'verifier can\'t read')), 'a Planning ticket\'s older unreadable Done when holds its Plan gate (' . mb_substr(implode('; ', $gate), 0, 120) . ')');
$ok(!array_filter(GaugeTasks::gate($pdo, $row($p1)), fn ($g) => str_contains($g, 'verifier')), 'a readable one passes that part of the gate');

// ---- (2) a verify that waits on an event waits on its record ------------------------------------------------------------------------
$v1 = $mk('#2102: parallel PM runs', ['stage' => 'confirmation', 'rel' => '', 'done_when' => $dw2]);
$w = TaskCall::onLive($pdo, $v1); $c1 = $lastCall($v1);
$ok($w === '' && $verifies($v1) === 1 && $c1 !== '', 'at Confirmation its verify starts (' . ($w ?: $c1) . ')');
$pdo->prepare("UPDATE control_gauge_tasks SET session = ? WHERE id = ?")->execute(['PM task call (' . $c1 . ')', $v1]);
QueueDispatch::record($pdo, $v1, 'PM task call (' . $c1 . ')', 'outcome', 'Task call ' . $c1 . ': failed · not yet observable: waits on the next pm-run kick when triage and deliveries both wait (3 runs in progress at once) (cost $0.13)');
$ok($recs($v1, 'Verify call ran too early: ' . $c1 . ': not yet observable%') === 1, 'its "not yet observable" is recorded, not counted (#678)');
$ok($recs($v1, 'Watched condition (#2061): the next pm-run kick when triage and deliveries both wait%') === 1 && DecidingPm::watched($pdo, $v1) !== '', 'and its event is the ticket\'s watched condition');
$age($v1, 6); GaugeTasks::advanceOne($pdo, $v1); $age($v1, 6); GaugeTasks::advanceOne($pdo, $v1); TaskCall::onLive($pdo, $v1);
$ok($verifies($v1) === 1, '#2102\'s loop: its next reads start no verify (' . $verifies($v1) . ' calls; live re-dispatched one each read, ~$0.13 each)');
$ok($recs($v1, 'Verify call waits on its event: the next pm-run kick%never on a timer%') === 1, 'the wait is said once on the ticket, with what ends it');
QueueDispatch::record($pdo, $v1, 'Session (session_ceo)', 'decision', 'Watch ended (#2061): pm-run.yml showed 3 runs in progress at 20:05 UTC (runs 1, 2, 3)', 'CEO');
$ok($verifies($v1) === 2, 'that event\'s record (its "Watch ended") starts its verify at once (' . $verifies($v1) . ' calls)');
$ok(TaskCall::setting($pdo, 'verifyevent:' . $v1) === null && DecidingPm::watched($pdo, $v1) === '', 'and the wait and its watched condition are over');
$v2 = $mk('A fix waiting on the night pass', ['stage' => 'confirmation', 'rel' => '', 'done_when' => "/admin/config/control shows 'Night pass'"]);
TaskCall::onLive($pdo, $v2); $c2 = $lastCall($v2); $pdo->prepare("UPDATE control_gauge_tasks SET session = '' WHERE id = ?")->execute([$v2]);
QueueDispatch::record($pdo, $v2, 'PM task call (' . $c2 . ')', 'outcome', 'Task call ' . $c2 . ': failed · not yet observable: waits on staging_night_tick (the nightly full pass)');
$age($v2, 6); GaugeTasks::advanceOne($pdo, $v2);
$ok($verifies($v2) === 1, 'a night-pass wait starts nothing on a read');
$ok(TaskCall::onEvent($pdo, ['staging_night_tick', 'nightly full pass']) === [$v2] && $verifies($v2) === 2 && $recs($v2, 'Watch ended (#2061): its event came%') === 1, 'its event (the night pass) starts it and ends the watch');
$v3 = $mk('Back at Confirmation after rework', ['stage' => 'confirmation', 'rel' => '', 'done_when' => "/admin/config/control shows 'Report'"]);
$pdo->prepare('REPLACE INTO site_release_settings (k, v) VALUES (?, ?), (?, ?)')->execute(['verifyevent:' . $v3, 'an old event', 'verifyeventat:' . $v3, '2026-12-01 00:00:00']);
$ok(TaskCall::onLive($pdo, $v3) === '' && $verifies($v3) === 1, 'a wait from an earlier Confirmation is stale: this one\'s verify starts');

// ---- (3) an executive's "re-take verify" answer starts the verify ----------------------------------------------------------------------
$e1 = $mk('#2090: the Report', ['stage' => 'confirmation', 'rel' => '', 'done_when' => "/admin/config/control shows 'Report'"]);
TaskCall::onLive($pdo, $e1);
$ok($verifies($e1) === 1, 'setup: its Confirmation had its verify (came back unread)');
$q = QueueDispatch::record($pdo, $e1, 'Project Manager', 'question', 'Overdue verify (#2067 r4): the verify is past its expected time; re-take, replan or split?');
$qid = (int) $pdo->query("SELECT MAX(id) FROM control_ticket_sessions WHERE task_id = $e1 AND kind = 'question'")->fetchColumn();
$ans = '2090-261217181505';
$pdo->prepare("UPDATE control_gauge_tasks SET session = ? WHERE id = ?")->execute(['PM task call (' . $ans . ')', $e1]);
QueueDispatch::record($pdo, $e1, 'Project Manager', 'decision', 'Called a task session (approve, call ' . $ans . ') as the COO, to answer question #' . $qid . ' (Tier 4).', 'project-manager');
QueueDispatch::record($pdo, $e1, 'PM task call (' . $ans . ')', 'decision', 'the COO (the executive the question names) Tier 4 answer: re-take verify, don\'t replan or split. Already set: the build is live (release #692/#695/#702, byte-checked).');
$ok($recs($e1, 'Question #' . $qid . ' answered by the COO%re-take verify%') === 1, 'the COO\'s answer is recorded on the ticket (move 17524\'s)');
QueueDispatch::record($pdo, $e1, 'PM task call (' . $ans . ')', 'outcome', 'Task call ' . $ans . ': done · COO answer recorded on #' . $e1 . ': re-take verify (cost $0.12)');
$ok($verifies($e1) === 2, 'when the answer call ends, its verify starts, as the COO asked (' . $verifies($e1) . ' calls; live started none)');
$ok($recs($e1, 'Verify re-taken on an answer (#2067 r6b): the COO%answered "re-take verify%its verify call started now%') === 1, 'said on the ticket, so the next escalation finds it done, not re-asked');
$e2 = $mk('A session answers', ['stage' => 'confirmation', 'rel' => '', 'done_when' => "/admin/config/control shows 'Report'"]);
TaskCall::onLive($pdo, $e2);
QueueDispatch::record($pdo, $e2, 'Session (session_ceo)', 'answer', 'CEO: re-take verify');
$ok($verifies($e2) === 1, 'while its verify call is still out, a re-take answer starts no second one (that call is the re-take)');
$pdo->prepare("UPDATE control_gauge_tasks SET session = '' WHERE id = ?")->execute([$e2]);   // its verify came back (unread)
QueueDispatch::record($pdo, $e2, 'Session (session_ceo)', 'answer', 'CEO: verify it again, with live-read read=report as its evidence');
$ok($verifies($e2) === 2, 'a session\'s answer record "verify it again" starts it at once (the ticket is free)');
$e3 = $mk('Don\'t', ['stage' => 'confirmation', 'rel' => '', 'done_when' => "/admin/config/control shows 'Report'"]);
TaskCall::onLive($pdo, $e3); $pdo->prepare("UPDATE control_gauge_tasks SET session = '' WHERE id = ?")->execute([$e3]);
$a3 = '9-261217191502'; $pdo->prepare("UPDATE control_gauge_tasks SET session = ? WHERE id = ?")->execute(['PM task call (' . $a3 . ')', $e3]);
QueueDispatch::record($pdo, $e3, 'Project Manager', 'question', 'Overdue verify (#2067 r4): re-take, replan or split?'); $q3 = (int) $pdo->query("SELECT MAX(id) FROM control_ticket_sessions WHERE task_id = $e3 AND kind = 'question'")->fetchColumn();
QueueDispatch::record($pdo, $e3, 'Project Manager', 'decision', 'Called a task session (approve, call ' . $a3 . ') as the COO, to answer question #' . $q3 . ' (Tier 4).', 'project-manager');
QueueDispatch::record($pdo, $e3, 'PM task call (' . $a3 . ')', 'decision', 'the COO Tier 4 answer: don\'t re-take verify; replan it from its Done when.');
QueueDispatch::record($pdo, $e3, 'PM task call (' . $a3 . ')', 'outcome', 'Task call ' . $a3 . ': done · COO answer recorded (cost $0.12)');
$ok($verifies($e3) === 1, 'an answer "don\'t re-take verify; replan it" starts none');
$ok((bool) $call('TaskCall', 'asksRetake', 're-take verify, don\'t replan') && !$call('TaskCall', 'asksRetake', 'replan it, then build'), 'pure: what reads as a re-take');

echo $f ? "FAILED $f of $n\n" : "all $n passed\n"; exit($f ? 1 : 0);
