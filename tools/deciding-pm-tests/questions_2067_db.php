<?php
// tools/deciding-pm-tests/questions_2067_db.php — ticket #2067 r2e-d on a real MariaDB: the live app with this build's files over it.
// The CEO's report (2026-12-17 ~06:58 UTC): since the PM runs resumed at 06:42 none of the run questions on #2033, #34, #43, #1159, #1144 or
// #637 had a "Question #N goes to …" or an answer call. Live rows (live-read, control_ticket_sessions): routeQuestion() reached its answer
// call each time and TaskCall::start refused it, so the question stayed unrouted for good: #2033, #1144 and #637 at Confirmation and #34 held
// ("an answer call is for a question asked at Planning or Building"), #43 and #1159 behind an open help request ("waiting on the Project
// Manager's help request"), each said once a day and never sent. Now an answer call starts at every open stage and no help request blocks it.
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/');
if (!is_file("$app/lib/DecidingPm.php")) { fwrite(STDERR, "usage: php questions_2067_db.php <app folder>\n"); exit(2); }
foreach (['UsageMeter', 'AuditClock', 'Database', 'ControlLog', 'GaugeTasks', 'QueueTruth', 'QueueReview', 'QueueDispatch', 'TeamRunner', 'Switches', 'TaskCall', 'DecidingPm', 'SearchIndex', 'DesignGate', 'FlowGuard', 'Dispatcher', 'PmCommand'] as $c) require_once "$app/lib/$c.php";
$f = 0; $n = 0; $ok = function (bool $b, string $w) use (&$f, &$n) { $n++; echo ($b ? '  ok  ' : 'FAIL  ') . $w . "\n"; if (!$b) $f++; };

$pdo = new PDO('mysql:host=' . (getenv('DB_HOST') ?: 'localhost') . ';charset=utf8mb4', getenv('DB_USERNAME') ?: 't', getenv('DB_PASSWORD') ?: 't', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('DROP DATABASE IF EXISTS q2067_test'); $pdo->exec('CREATE DATABASE q2067_test CHARACTER SET utf8mb4'); $pdo->exec('USE q2067_test');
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
    GaugeTasks::stepAdd($pdo, $id, 'its Done when on live', 'the verifier reads it', 'a verify that passes', 'tester');   // as on live: a step still open (Confirmation isn't Done)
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
$ok(DecidingPm::on($pdo) && !TaskCall::on($pdo), 'setup: the deciding PM is on, the stage dispatch off');

$help = fn (int $id, string $call) => QueueDispatch::record($pdo, $id, 'system · Project Manager', 'question', 'Help request: task call ' . $call . ' ended (failed) and is not retried (decisions/0182 §2.4). An answer here lets the Project Manager start one fresh call.', 'project-manager');
$ask = function (int $id, string $who, string $q) use ($pdo): int { QueueDispatch::record($pdo, $id, $who, 'question', $q, str_starts_with($who, 'Builder') ? 'Builder' : 'project-manager');
    return (int) $pdo->query("SELECT MAX(id) FROM control_ticket_sessions WHERE task_id = $id AND kind = 'question' AND body NOT LIKE 'Help request%'")->fetchColumn(); };
// the live cases, each as it stood on live at 06:58 UTC
$c = [];
$c['2033'] = [$mk('Batch limit under the shared Console limit', ['stage' => 'confirmation', 'tier' => 2]), 'Builder (pm-run 49947297846, group 000)',
    'Built batch-limit-2033-r2 but send.py refuses: #2033 is at confirmation, not Planning/Building. I moved it to building (move 14168); once applied, re-run the delivery.', ''];
$c['34'] = [$mk('Dispatch tool remainder', ['stage' => 'hold', 'tier' => 3, 'hold' => 'held by the CEO']), 'Project Manager (pm-run 49956065218, plan 000)',
    'PM plan (#2035): decision first. decisions/0176 covers alerts, Fix-it routing and uploads only; the message gate\'s rules are still undecided. Needs a Tier 3/4 ruling (Operations executive, the COO).', ''];
$c['43'] = [$mk('Gemini cap from a prepaid balance', ['stage' => 'planning', 'tier' => 3]), 'Project Manager (pm-run 49967491377, plan 000)',
    'PM plan (#2035, pm-run 49967491377): still open: the Done when needs the prepaid balance that becomes Gemini\'s cap and the revenue that covers it (R36). Neither is set in 0163 §11 or 0180.', '43-261217030000'];
$c['1159'] = [$mk('Member sign-in codes by text', ['stage' => 'building', 'tier' => 4]), 'Builder (pm-run 49966840624, group 000)',
    'Not buildable yet: no outbound text and no recorded per-person text consent (0108). Needs the Tier 4 review of the preferences\' wording and storage. Who decides: COO (Tier 4).', '1159-261217031000'];
$c['1144'] = [$mk('Roster and escalation lines', ['stage' => 'confirmation', 'tier' => 2]), 'Builder (pm-run 49969130394, group 000)',
    'Goal, Done when and scope are \'none written\', so a build has nothing to make true. The Project Manager must write them before a builder can deliver.', ''];
$c['637'] = [$mk('The CIO\'s Tier 4 review record', ['stage' => 'confirmation', 'tier' => 4]), 'Builder (pm-run 49969130394, group 000)',
    'This is the CIO\'s (with the CTO\'s) Tier 4 review record, not a build: it needs the reviewer lane to record verdicts on the 3 conditions; route to the reviewers.', '637-261217034006'];
foreach ($c as $k => [$id, $who, $q, $call]) { if ($call !== '') $help($id, $call); $c[$k][4] = $ask($id, $who, $q); }
$nsent = count($sent);
// the event: a PM run's end on #2035 sweeps the open questions (DecidingPm::onRecord -> questions)
QueueDispatch::record($pdo, 2035, 'Project Manager (pm-run 49995187893)', 'result', 'PM run 49995187893 ended (#2035): mode deliver · cost $0.40', 'project-manager');
foreach ($c as $k => [$id, $who, $q, $call, $qid]) {
    $routed = $recs($id, 'Question #' . $qid . ' goes to%'); $refused = $recs($id, 'Question #' . $qid . ': answer call not started%');
    $ok($routed === 1 && $refused === 0 && str_starts_with((string) $task($id)['session'], TaskCall::AS_PREFIX),
        '#' . $k . ' (' . $task($id)['stage'] . ($call !== '' ? ', an open help request' : '') . '): its question goes to its answerer, an answer call started'
        . ($routed ? '' : ' [' . (string) $pdo->query("SELECT body FROM control_ticket_sessions WHERE task_id = $id AND kind = 'decision' ORDER BY id DESC LIMIT 1")->fetchColumn() . ']'));
}
$ok(count($sent) - $nsent === count($c), 'one answer call sent per question (' . (count($sent) - $nsent) . ')');
$ok($recs($c['34'][0], 'Question #' . $c['34'][4] . ' goes to the COO%') === 1, '#34: the question naming the COO goes to the COO');
$ok($recs($c['637'][0], 'Question #' . $c['637'][4] . ' goes to%Tier 4%') === 1 && $recs($c['1159'][0], 'Question #' . $c['1159'][4] . ' goes to%COO%') === 1, '#637 and #1159: their Tier 4 roles');
$ok($recs($c['43'][0], 'Help request: task call 43-%') === 1 && (int) $pdo->query("SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = {$c['43'][0]} AND body LIKE 'Help request%' AND answered_at IS NULL")->fetchColumn() === 1,
    '#43: its help request stays open for its session (the answer call only answers the question)');
// once: the next sweep routes nothing again
$n1 = count($sent); DecidingPm::questions($pdo);
$ok(count($sent) === $n1, 'each question routed once (the next sweep sends nothing)');
// still refused: a ticket that is done, or one that isn't Work
$td = $mk('Done already', ['stage' => 'confirmation']); $qd = $ask($td, 'Builder (pm-run 1000000, group 000)', 'Which name fits?');
$pdo->prepare('UPDATE control_gauge_tasks SET cleared_at = UTC_TIMESTAMP() WHERE id = ?')->execute([$td]);
$ta = $mk('An audit finding', ['ticket' => 'audit', 'stage' => 'found']); $qa = $ask($ta, 'Builder (pm-run 1000000, group 000)', 'Which name fits?');
DecidingPm::questions($pdo);
$ok($recs($td, 'Question #' . $qd . '%') === 0, 'a done ticket\'s question is never routed (the sweep reads open tickets only)');
$ok($recs($ta, 'Question #' . $qa . ' goes to%') === 0 && $recs($ta, 'Question #' . $qa . ': answer call not started%') === 1, 'a non-Work ticket\'s answer call is still refused, and said');
$ok(!in_array('', TaskCall::ANSWER_STAGES, true) && in_array('hold', TaskCall::ANSWER_STAGES, true), 'pure: the answer stages are the open ones');
if (!getenv('KEEP')) $pdo->exec('DROP DATABASE q2067_test');
echo $f ? "$f of $n failed\n" : "all $n passed\n"; exit($f ? 1 : 0);
