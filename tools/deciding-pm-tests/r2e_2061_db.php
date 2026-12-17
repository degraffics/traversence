<?php
// tools/deciding-pm-tests/r2e_2061_db.php — ticket #2061 r2e on a real MariaDB: the live app with this build's files over it.
//   php r2e_2061_db.php <app folder: the live sync-app with the build's app/ copied over it>   (DB_HOST, DB_USERNAME, DB_PASSWORD)
// The live cases: #118 (taken 3x: an umbrella, dated ticket) is a watched condition on its event, outside the Do set, until "Watch ended";
// #43's plan question (the prepaid amount, the revenue under R36) reaches the CFO's lane as an answer call, even on a Tier 5 ticket;
// a help request never blocks a verify (the CEO's guard); a dispatch payload over 10 properties is refused with its keys, never sent;
// the queue export carries each ticket's watch and its one escalation (QueueRead), so triage.py keeps both past the 15-line History.
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/');
if (!is_file("$app/lib/DecidingPm.php")) { fwrite(STDERR, "usage: php r2e_2061_db.php <app folder>\n"); exit(2); }
foreach (['UsageMeter', 'AuditClock', 'Database', 'ControlLog', 'GaugeTasks', 'QueueTruth', 'QueueReview', 'QueueDispatch', 'TeamRunner', 'Switches', 'TaskCall', 'DecidingPm', 'SearchIndex', 'DesignGate', 'FlowGuard', 'Dispatcher', 'PmCommand', 'QueueRead'] as $c) require_once "$app/lib/$c.php";
$f = 0; $n = 0; $ok = function (bool $b, string $w) use (&$f, &$n) { $n++; echo ($b ? '  ok  ' : 'FAIL  ') . $w . "\n"; if (!$b) $f++; };

// pure: who answers #43's plan question (moves 14434/14454), and the others stay as r2b set them
$q43 = "#43 can't get a Done when from the decisions. 0163 §11 sets Gemini as free tier only, no billing linked; 0180 (Jason 2026-11-26) says Google AI is a paid subscription held by a person and 'the amount is the Founder's to set'. Missing: (1) the prepaid balance amount that becomes Gemini's cap, and (2) the revenue that covers it under R36 (no income, no expense). The Founder (Tier 5, via the CEO) decides both.";
$q47 = "#47's Done when needs the four .cjs suites (m1, m1b, collect-balance, complete-owed) run on the design harness (site + browser), which this run can't do; a session that can should run them.";
foreach ([3, 4, 5] as $tier) { [$k, $who] = DecidingPm::answererOf($q43, $tier); $ok($k === 'exec' && str_contains($who, 'CFO'), "pure: #43's money question goes to the CFO at Tier $tier ($who)"); }
$ok(DecidingPm::answererOf($q47, 3)[0] === 'session', 'pure: "collect-balance" (a suite\'s name) is no money word: #47 still goes to a session');
$ok(DecidingPm::answererOf('the COO rules on the refund wording of 0176', 3)[1] === 'the COO (the executive the question names)', 'pure: a question naming another executive stays with it');
$ok(DecidingPm::answererOf('Which of the two page names fits?', 2)[0] === 'pm', 'pure: no money word, no change');
// pure: a help request never blocks a verify (TaskCall::decide), and still holds an apply
$s = ['help' => 1, 'fails' => 0, 'lost' => [], 'answer' => ['x' => 1], 'calls' => 0, 'fails_since' => 0];
$ok(TaskCall::decide($s, true, 'session', 'verify') === '', 'pure: a verify starts with a help request open (the CEO\'s guard)');
$ok(str_contains(TaskCall::decide($s, true, 'session', 'apply'), 'help request'), 'pure: an apply still waits on the help request');
// a dispatch payload over 10 properties is refused before the seam, with its keys
$seen = []; AuditClock::$askFor = function (string $e, array $p) use (&$seen) { $seen[] = $p; return ''; };
$big = array_combine(array_map(fn ($i) => 'k' . $i, range(1, 11)), range(1, 11));
$w = AuditClock::askGitHub('pm-task', $big);
$ok(str_contains($w, 'at most 10') && str_contains($w, 'k11') && $seen === [], 'an 11-property payload is refused with its keys, never sent (' . $w . ')');
$ok(AuditClock::askGitHub('pm-task', array_slice($big, 0, 10)) === '' && count($seen) === 1, 'a 10-property payload is sent');

$pdo = new PDO('mysql:host=' . (getenv('DB_HOST') ?: 'localhost') . ';charset=utf8mb4', getenv('DB_USERNAME') ?: 't', getenv('DB_PASSWORD') ?: 't', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('DROP DATABASE IF EXISTS r2e2061_test'); $pdo->exec('CREATE DATABASE r2e2061_test CHARACTER SET utf8mb4'); $pdo->exec('USE r2e2061_test');
GaugeTasks::ensure($pdo); ControlLog::ensure($pdo); DesignGate::ensure($pdo);
$have = array_column($pdo->query('SHOW COLUMNS FROM control_gauge_tasks')->fetchAll(PDO::FETCH_ASSOC), 'Field');
if (!in_array('due_on', $have, true)) $pdo->exec('ALTER TABLE control_gauge_tasks ADD COLUMN due_on DATE NULL');
if (!in_array('build_brief', $have, true)) $pdo->exec('ALTER TABLE control_gauge_tasks ADD COLUMN build_brief TEXT NULL');
QueueDispatch::ensure($pdo); QueueDispatch::ensureRecords($pdo); QueueTruth::ensure($pdo); QueueReview::ensure($pdo); TeamRunner::ensure($pdo);
$pdo->exec("CREATE TABLE IF NOT EXISTS ai_batches (id INT AUTO_INCREMENT PRIMARY KEY, ticket INT, status VARCHAR(12), created_at DATETIME)");
$pdo->exec("CREATE TABLE IF NOT EXISTS feature_switches (switch_key VARCHAR(64) NOT NULL PRIMARY KEY, state VARCHAR(8) NOT NULL DEFAULT 'off', share_pct TINYINT UNSIGNED NOT NULL DEFAULT 0, killed TINYINT(1) NOT NULL DEFAULT 0, note VARCHAR(255) NOT NULL DEFAULT '', updated_at DATETIME NULL, updated_by INT NULL)");
$pdo->exec("CREATE TABLE IF NOT EXISTS search_index_state (k VARCHAR(64) NOT NULL PRIMARY KEY, v MEDIUMTEXT NULL, updated_at DATETIME NULL)");
$pdo->exec('CREATE TABLE IF NOT EXISTS site_release_settings (k VARCHAR(40) NOT NULL PRIMARY KEY, v TEXT NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
$pdo->exec("CREATE TABLE IF NOT EXISTS site_releases (id INT NOT NULL PRIMARY KEY, state VARCHAR(20) NOT NULL DEFAULT 'staged', zip_name VARCHAR(190) NOT NULL DEFAULT '', live_at DATETIME NULL)");
$mk = fn (string $what, array $set = []) => (function () use ($pdo, $what, $set) { $id = GaugeTasks::add($pdo, 'area:records', $what, 'asked', '', 'tester', 1);
    $set += ['ticket' => 'work', 'stage' => 'planning', 'session' => ''];
    $k = array_keys($set); $pdo->prepare('UPDATE control_gauge_tasks SET ' . implode(', ', array_map(fn ($c) => "$c = ?", $k)) . ' WHERE id = ?')->execute([...array_values($set), $id]); return $id; })();
$recs = function (int $id, string $like) use ($pdo): int { $st = $pdo->prepare('SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = ? AND body LIKE ?'); $st->execute([$id, $like]); return (int) $st->fetchColumn(); };
$task = fn (int $id) => GaugeTasks::task($pdo, $id);
$asks = []; $runs = []; $sent = [];
AuditClock::$askFor = function (string $e, array $p) use (&$asks) { $asks[] = [$e, $p]; return ''; };
AuditClock::$runsFor = function (string $file) use (&$runs) { return $runs; };
TaskCall::$sender = function (string $ev, array $p) use (&$sent) { $sent[] = $p; return ''; }; TaskCall::$claims = fn () => [];
$pmAsks = function () use (&$asks) { return array_values(array_filter($asks, fn ($a) => $a[0] === 'pm-run')); };

$pdo->exec("ALTER TABLE control_gauge_tasks AUTO_INCREMENT = 2035"); $mk('The PM rebuilt as one deciding agent', ['stage' => 'building']);
Switches::set($pdo, 'pm_task_calls', 'on', 0, false, 'on', 7);
GaugeTasks::fromGit($pdo, json_encode(['moves' => [['n' => 1, 'session' => 'Builder (session_test)', 'id' => 2035, 'deciding_pm' => 'on']]]));
$ok(DecidingPm::on($pdo), 'setup: the deciding PM is on');
$rec = fn (int $id, string $who, string $kind, string $body) => QueueDispatch::record($pdo, $id, $who, $kind, $body, 'project-manager');
$recs = function (int $id, string $like) use ($pdo): int { $st = $pdo->prepare('SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = ? AND body LIKE ?'); $st->execute([$id, $like]); return (int) $st->fetchColumn(); };

// #118: a Do ticket (the go/no-go on Dec 31) that the PM took 3x; the watched condition takes it out of the Do set
$t118 = $mk('Launch goal: go/no-go Dec 31 against the six gates', ['stage' => 'building', 'tier' => 4, 'goal' => 'Jan 1 launch', 'done_when' => 'go/no-go passed Thu Dec 31, 2026 against decisions/0181\'s six gates']);
$rec($t118, 'Project Manager (pm-run 49938532250)', 'decision', 'PM triage (#2035): Do — the launch goal (group "launch goal")');
$w = DecidingPm::work($pdo);
$ok($w['mode'] === 'deliver' && in_array($t118, $w['ids'], true), '#118: before, a Do ticket nobody delivered is deliver work (' . json_encode($w['ids']) . ')');
$rec($t118, 'CEO (session_01CXLi5hHQFMD1MvbchdbjAU)', 'decision', DecidingPm::WATCH . 'the Dec 31 go/no-go against 0181\'s gates (the Launch Checklist); exits on the CEO\'s go/no-go record. Children: the gates\' own tickets.');
$w = DecidingPm::work($pdo);
$ok(!in_array($t118, $w['ids'], true), '#118: a watched condition is outside the Do set (work() skips it)');
$ok(str_starts_with(DecidingPm::condition($pdo, GaugeTasks::task($pdo, $t118)), 'the Dec 31 go/no-go'), '#118: its condition is the watched event (QueueTruth and TeamRunner read condition())');
$x = QueueRead::export($pdo, true, [$t118]);
$e = $x['tickets'][0] ?? [];
$ok(str_starts_with((string) ($e['watch'] ?? ''), 'the Dec 31 go/no-go') && ($e['escalated'] ?? null) === false, '#118: the queue export carries its watch (and no escalation) for triage.py (' . json_encode(['n' => $x['n'], 'errors' => $x['errors']]) . ')');
SearchIndex::setState($pdo, DecidingPm::RUN_STATE, '{}');   // the last run's outcome is in: no run going
$na = count($pmAsks());
$rec($t118, 'CEO (session_01CXLi5hHQFMD1MvbchdbjAU)', 'decision', DecidingPm::WATCH_END . 'the go/no-go is recorded (go): its children are Done.');
$ok(DecidingPm::condition($pdo, GaugeTasks::task($pdo, $t118)) === '' && in_array($t118, DecidingPm::work($pdo)['ids'], true), '#118: "Watch ended" makes it work again');
$ok(count($pmAsks()) === $na + 1, '#118: and the watch\'s end asks the PM at once (' . count($pmAsks()) . ' asks)');

// the PM's one escalation is in the export, whatever the History shows
$t9 = $mk('A re-run with no new evidence', ['stage' => 'building', 'tier' => 2]);
$rec($t9, 'Project Manager (pm-run 49972642761)', 'question', 'PM escalation (#2061): two deliveries ended question with no new evidence between them; the Project Manager decides its next step.');
$x = QueueRead::export($pdo, true, [$t9]);
$ok(($x['tickets'][0]['escalated'] ?? null) === true, 'the export says a ticket was escalated once (triage.py never escalates it again)');

// #43: a Tier 5 ticket whose plan question is about money reaches the CFO's lane as an answer call on the run's step
$t43 = $mk('Gemini on its paid tier', ['stage' => 'planning', 'tier' => 5]);
$rec($t43, 'Project Manager (pm-run 49966840624, plan 000)', 'question', 'PM plan (#2035): ' . $q43);
$q43id = (int) $pdo->query("SELECT MAX(id) FROM control_ticket_sessions WHERE task_id = $t43 AND kind = 'question' AND body LIKE 'PM plan%'")->fetchColumn();
$sent = [];
$rec(2035, 'Project Manager (pm-run 49966840624)', 'result', 'PM plan run 49966840624 plan 000 (#' . $t43 . '): question · 0 planned, 1 asked · cost $0.21');
$ok($recs($t43, 'Question #' . $q43id . ' goes to the CFO%') === 1, '#43: its question goes to the CFO (not the Founder, not left unrouted)');
$ok(str_starts_with((string) GaugeTasks::task($pdo, $t43)['session'], TaskCall::AS_PREFIX) && str_contains(json_encode($sent), 'approve'), '#43: an answer call started (an approve call in answer mode: ' . (string) GaugeTasks::task($pdo, $t43)['session'] . ')');
$ok($recs($t43, '%to answer question #' . $q43id . ' %') >= 1 && $recs($t43, '%CFO%Tier 4%') >= 1, '#43: its Called record names the question and the CFO at Tier 4');
$ok($recs($t43, 'Question #' . $q43id . ' goes to the Founder%') === 0, '#43: its question did not go to the Founder before the CFO answered (the plan\'s own Tier 5 approval is separate)');

echo ($f ? "\n$f of $n FAILED\n" : "\nAll $n passed\n");
$pdo->exec('DROP DATABASE IF EXISTS r2e2061_test');
exit($f ? 1 : 0);
