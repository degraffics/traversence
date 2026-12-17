<?php
// tools/deciding-pm-tests/questions_2061_db.php — ticket #2061 r2b on a real MariaDB: the live app with this build's files over it.
//   php questions_2061_db.php <app folder: the live sync-app with the build's app/ copied over it>   (DB_HOST, DB_USERNAME, DB_PASSWORD)
// An agent's question goes at once to its answerer, and the PM is kicked on the answer (the CEO's brief for #2061, item 1): a plan call's
// question (#34: the COO's ruling on decisions/0176; #755: numbers no decision sets) starts an answer call as its role on the run's step;
// a delivery that ended on a question a session must do (#47) is a help request; a Tier 5 ticket's goes to the Founder; each once.
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/');
if (!is_file("$app/lib/DecidingPm.php")) { fwrite(STDERR, "usage: php questions_2061_db.php <app folder>\n"); exit(2); }
foreach (['UsageMeter', 'AuditClock', 'Database', 'ControlLog', 'GaugeTasks', 'QueueTruth', 'QueueReview', 'QueueDispatch', 'TeamRunner', 'Switches', 'TaskCall', 'DecidingPm', 'SearchIndex', 'DesignGate', 'FlowGuard', 'Dispatcher', 'PmCommand'] as $c) require_once "$app/lib/$c.php";
$f = 0; $n = 0; $ok = function (bool $b, string $w) use (&$f, &$n) { $n++; echo ($b ? '  ok  ' : 'FAIL  ') . $w . "\n"; if (!$b) $f++; };

// pure: who answers
$q47 = '#47\'s Done when needs the four .cjs suites (m1, m1b, collect-balance, complete-owed) run on the design harness (site + browser), which this run can\'t do; a session that can should run them.';
$q34 = 'decision first. decisions/0176 covers alerts, Fix-it routing and uploads only; the message gate\'s rules are still undecided: the COO rules on 0176\'s remainder.';
$q755 = 'no decision sets the numbers. git grep of decisions/ finds no limit for failed sign-ins, guest-code tries or resend cooldown.';
$ok(DecidingPm::answererOf($q47, 3)[0] === 'session', 'pure: a step only a session can do (#47) goes to a session');
$ok(DecidingPm::answererOf($q34, 3)[0] === 'exec' && str_contains(DecidingPm::answererOf($q34, 3)[1], 'COO'), 'pure: a question naming the COO (#34) goes to the COO');
$ok(DecidingPm::answererOf($q755, 2)[0] === 'ruling', 'pure: a missing decision (#755) goes to its Tier 3-4 role, even on a Tier 2 ticket');
$ok(DecidingPm::answererOf('Which of the two page names fits the ticket\'s words?', 2)[0] === 'pm', 'pure: anything else is the PM\'s own (Tiers 1-2)');
$ok(DecidingPm::answererOf($q34, 5)[0] === 'founder' && DecidingPm::answererOf('Jason should decide this', 3)[0] !== 'founder', 'pure: only a Tier 5 ticket\'s question goes to the Founder, never a mention of him');
$ok(DecidingPm::runAsker('Project Manager (pm-run 49956065218, plan 000)') && DecidingPm::runAsker('Builder (pm-run 49941374887, group 000)') && !DecidingPm::runAsker('CEO (session_x)') && !DecidingPm::runAsker('PM task call (34-1)'), 'pure: the PM runs\' agents are the askers');
$ok(preg_match(DecidingPm::DELIVERY_ASKED, 'PM delivery run 49941374887: question · ' . $q47 . ' · cost $2.01 (the builder\'s call, for the group #47). https://x', $m) === 1 && $m[1] === $q47, 'pure: a delivery\'s question read from its result line');

$pdo = new PDO('mysql:host=' . (getenv('DB_HOST') ?: 'localhost') . ';charset=utf8mb4', getenv('DB_USERNAME') ?: 't', getenv('DB_PASSWORD') ?: 't', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('DROP DATABASE IF EXISTS q2061_test'); $pdo->exec('CREATE DATABASE q2061_test CHARACTER SET utf8mb4'); $pdo->exec('USE q2061_test');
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
$ok(DecidingPm::on($pdo) && !TaskCall::on($pdo), 'setup: the deciding PM is on, the stage dispatch off');

$t34 = $mk('Dispatch tool remainder', ['tier' => 3]); $t755 = $mk('Sign-in guessing limits', ['tier' => 4]); $t47 = $mk('Order suites pass on live', ['stage' => 'building', 'tier' => 3]); $t5 = $mk('A Founder change', ['tier' => 5]);
$run = 'Project Manager (pm-run 49956065218, plan 000)';
$qid = function (int $id) use ($pdo) { return (int) $pdo->query("SELECT MAX(id) FROM control_ticket_sessions WHERE task_id = $id AND kind = 'question' AND body LIKE 'PM plan%'")->fetchColumn(); };
QueueDispatch::record($pdo, $t34, $run, 'question', 'PM plan (#2035): ' . $q34, 'project-manager');
QueueDispatch::record($pdo, $t755, $run, 'question', 'PM plan (#2035): ' . $q755, 'project-manager');
QueueDispatch::record($pdo, $t5, $run, 'question', 'PM plan (#2035): which of two directions for the brand?', 'project-manager');
$q34id = $qid($t34); $q755id = $qid($t755); $q5id = $qid($t5);
$ok($recs($t34, 'Question #' . $q34id . ' goes to%') === 0, 'before the run\'s step: not routed yet');
// the plan job's step result on #2035 is the event (pm-run.yml: "PM plan run N plan 000 (#34): …")
QueueDispatch::record($pdo, 2035, 'Project Manager (pm-run 49956065218)', 'result', 'PM plan run 49956065218 plan 000 (#' . $t34 . ', #' . $t755 . '): question · two questions · cost $0.40', 'project-manager');
$ok($recs($t34, 'Question #' . $q34id . ' goes to the COO%') === 1 && str_starts_with((string) $task($t34)['session'], TaskCall::AS_PREFIX), '#34: its question goes to the COO, an answer call started (' . ((string) $task($t34)['session']) . ')');
$c34 = array_values(array_filter($sent, fn ($p) => ($p['ticket'] ?? $p['id'] ?? 0) == $t34 || str_contains(json_encode($p), '"' . $t34 . '-')));
$ok(count($sent) >= 1 && str_contains(json_encode($sent), 'approve'), '#34: the call sent is an approve call in answer mode (' . count($sent) . ' sent)');
$ok($recs($t34, '%to answer question #' . $q34id . ' %') >= 1 && $recs($t34, '%COO%Tier 4%') >= 1, '#34: its Called record names the question and the COO at Tier 4');
$ok($recs($t755, 'Question #' . $q755id . ' goes to%Tier 4%') === 1, '#755: its missing decision goes to its Tier 4 role (an answer call)');
$ok($recs($t5, 'Question #' . $q5id . ' goes to the Founder%') === 1, 'a Tier 5 ticket\'s question goes to the Founder');
// #47: a delivery that ended on a question only a session can do
QueueDispatch::record($pdo, $t47, 'Builder (pm-run 49941374887, group 000)', 'result', 'PM delivery run 49941374887: question · ' . $q47 . ' · cost $2.01 (the builder\'s call, for the group #47). https://github.com/x', 'builder');
$ok($recs($t47, DecidingPm::HELP . '%') === 1 && $recs($t47, 'Question #% goes to a session%') === 1, '#47: a help request carries it, said on the ticket');
$ok((int) $pdo->query("SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = $t47 AND kind = 'question' AND answered_at IS NULL AND body LIKE '" . DecidingPm::DELIVERY_Q . "%'")->fetchColumn() === 0, '#47: its question is closed into the help request (one open ask, not two)');
// once: the run's end and the backstop route nothing again
$n34 = $recs($t34, 'Question #%'); $nsent = count($sent);
QueueDispatch::record($pdo, 2035, 'Project Manager (pm-run 49956065218)', 'result', 'PM run 49956065218 ended (#2035): mode deliver · cost $0.40', 'project-manager');
DecidingPm::questions($pdo);
$ok($recs($t34, 'Question #%') === $n34 && count($sent) === $nsent && $recs($t47, DecidingPm::HELP . '%') === 1, 'each question routed once (the run\'s end and the backstop add nothing)');
// a refused start is said and tried again by the backstop
// (#2067 r2e-d: an answer call starts at every open stage now, so the refusal here is a ticket that isn't a Work ticket)
$t9 = $mk('Not a Work ticket yet', ['ticket' => 'audit', 'stage' => 'found']);
QueueDispatch::record($pdo, $t9, $run, 'question', 'PM plan (#2035): which name fits?', 'project-manager'); $q9 = $qid($t9);
DecidingPm::questions($pdo);
$ok($recs($t9, 'Question #' . $q9 . ': answer call not started%') === 1 && $recs($t9, 'Question #' . $q9 . ' goes to%') === 0, 'a refused answer call is said once on the ticket, the question left unrouted');
$pdo->prepare("UPDATE control_gauge_tasks SET ticket = 'work', stage = 'planning' WHERE id = ?")->execute([$t9]);
DecidingPm::questions($pdo);
$ok($recs($t9, 'Question #' . $q9 . ' goes to the Project Manager%') === 1, 'the backstop routes it once free: the PM itself answers a Tier 1-2 question');
// the answer kicks the PM: the answer call's "Question #N answered by …", and a person's answer record
$runs = []; $asks = []; $pdo->prepare('REPLACE INTO search_index_state (k, v, updated_at) VALUES (?, ?, UTC_TIMESTAMP())')->execute([DecidingPm::RUN_STATE, json_encode(['at' => time() - 4000, 'out_at' => time() - 3990, 'sig' => 'x'])]);
$pdo->prepare("UPDATE control_gauge_tasks SET session = '' WHERE id = ?")->execute([$t34]);
TaskCall::onReply($pdo, $t34, TaskCall::AS_PREFIX . 'x)', $q34id, ['the COO', 4, 'decisions/0176 §2 covers the message gate: quiet hours as Notify has them.']);
$ok($recs($t34, 'Question #' . $q34id . ' answered by the COO%') === 1, '#34: the answer is recorded and closes the question');
$ok(count($pmAsks()) === 1, 'the answer kicked the PM: one pm-run asked (' . count($asks) . ' asks; ' . json_encode(array_map(fn ($a) => $a[0], $asks)) . ')');
if (!getenv('KEEP')) $pdo->exec('DROP DATABASE q2061_test');
echo $f ? "$f of $n failed\n" : "all $n passed\n"; exit($f ? 1 : 0);
