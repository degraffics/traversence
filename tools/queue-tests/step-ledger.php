<?php
// tools/queue-tests/step-ledger.php — ticket #628 release 1 on a real MariaDB: StepLedger classes each ticket step from the site's own
// records as (a) its role's agent, (b) a session on an open help request (escalation), (c) a session with none open (substitution), per
// day and per role, and GaugeTasks::report carries it as "steps" (Jason's ruling of 2026-12-10, move 1991).
//   php step-ledger.php <app folder: the live sync-app with the build's app/ copied over it>   (DB_HOST, DB_USERNAME, DB_PASSWORD)
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/');
if (!is_file("$app/lib/StepLedger.php")) { fwrite(STDERR, "usage: php step-ledger.php <app folder>\n"); exit(2); }
foreach (['Database', 'ControlLog', 'GaugeTasks', 'QueueTruth', 'QueueDispatch', 'StepLedger'] as $c) require_once "$app/lib/$c.php";
$pdo = new PDO('mysql:host=' . (getenv('DB_HOST') ?: 'localhost') . ';charset=utf8mb4', getenv('DB_USERNAME') ?: 't', getenv('DB_PASSWORD') ?: 't', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('DROP DATABASE IF EXISTS qa_test'); $pdo->exec('CREATE DATABASE qa_test CHARACTER SET utf8mb4'); $pdo->exec('USE qa_test');
$f = 0; $ok = function (bool $b, string $w) use (&$f) { echo ($b ? '  ok  ' : 'FAIL  ') . $w . "\n"; if (!$b) $f++; };
GaugeTasks::ensure($pdo); ControlLog::ensure($pdo);
$have = array_column($pdo->query('SHOW COLUMNS FROM control_gauge_tasks')->fetchAll(PDO::FETCH_ASSOC), 'Field');
if (!in_array('due_on', $have, true)) $pdo->exec('ALTER TABLE control_gauge_tasks ADD COLUMN due_on DATE NULL');
QueueDispatch::ensure($pdo); QueueDispatch::ensureRecords($pdo); QueueTruth::ensure($pdo);

// pure: who and which class
$ok(StepLedger::actor('system · Project Manager') === 'agent' && StepLedger::actor('PM task call (22-261210081422)') === 'agent' && StepLedger::actor('the system') === 'agent', 'the system, a PM task call: an agent');
$ok(StepLedger::actor('Session (session_01X)') === 'session' && StepLedger::actor('Builder (session_01Y)') === 'session', 'a session by its (session_…) name');
$ok(StepLedger::actor('Jason') === 'person', 'a staff member on the page: a person');
$ok(StepLedger::classify('Session (session_01X)', 'Session', 'release', true) === 'escalation', 'a session with a help request open: (b)');
$ok(StepLedger::classify('Session (session_01X)', 'Session', 'release', false) === 'substitution', 'a session with none open: (c)');
$ok(StepLedger::classify('CEO (session_01C)', 'CEO', 'decision', false) === 'governance', 'the CEO\'s decision record (a ruling relayed): governance, not a step');
$ok(StepLedger::classify('CEO (session_01C)', 'CEO', 'result', false) === 'substitution', 'the CEO checking a result an agent owns: (c)');

// on the database: three tickets, one routed to a lane
$mk = function (string $what, string $lane = '') use ($pdo) { $id = GaugeTasks::add($pdo, 'area:records', $what, 'asked', '', 'tester', 1); $pdo->prepare("UPDATE control_gauge_tasks SET ticket = 'work', stage = 'building', lane = ? WHERE id = ?")->execute([$lane, $id]); return $id; };
$a = $mk('Agent-done ticket'); $b = $mk('Escalated ticket', 'release-qa-lead'); $c = $mk('Substituted ticket', 'editorial-director');
$pm = 'system · Project Manager';
$rec = function (int $id, string $who, string $kind, string $body, string $at, string $role = '') use ($pdo) {
    $pdo->prepare('INSERT INTO control_ticket_sessions (task_id, at, session, role, kind, body) VALUES (?, ?, ?, ?, ?, ?)')->execute([$id, $at, $who, $role, $kind, $body]); return (int) $pdo->lastInsertId(); };
$d1 = gmdate('Y-m-d', time() - 86400); $d0 = gmdate('Y-m-d');
$rec($a, 'PM task call (1-1)', 'result', 'applied', "$d1 10:00:00"); $rec($a, 'PM task call (1-1)', 'release', 'a.zip', "$d1 10:05:00");
$rec($a, 'PM task call (1-1)', 'start', 'bookkeeping, not a step', "$d1 10:00:00");
// b: the PM's help request open 09:00 → answered 12:00; a session works at 10:00 (b), and again at 13:00 after it was answered (c)
$h = $rec($b, $pm, 'question', 'Help request (escalation): 2 task calls failed', "$d0 09:00:00", 'project-manager');
$pdo->prepare('UPDATE control_ticket_sessions SET answered_at = ? WHERE id = ?')->execute(["$d0 12:00:00", $h]);
$rec($b, 'Session (session_01X)', 'release', 'b.zip', "$d0 10:00:00", 'Session');
$rec($b, 'Session (session_01X)', 'result', 'after it was answered', "$d0 13:00:00", 'Session');
$rec($b, $pm, 'decision', 'the PM\'s own decision', "$d0 09:00:00", 'project-manager');
// c: a session with nothing open, and the CEO relaying a ruling
$rec($c, 'Builder (session_01Y)', 'files', 'app/lib/X.php', "$d0 08:00:00", 'Builder');
$rec($c, 'CEO (session_01C)', 'decision', 'Jason\'s ruling', "$d0 08:30:00", 'CEO');
$rec($c, 'Jason', 'answer', 'a person\'s answer on the page', "$d0 08:40:00");
$pdo->prepare("INSERT INTO control_gauge_task_moves (task_id, at, tz, from_stage, to_stage, who, why) VALUES (?, ?, '', 'building', 'implementation', 'the system', 'live'), (?, ?, '', 'building', 'implementation', 'Session (session_01Y)', 'moved by hand')")
    ->execute([$a, "$d1 11:00:00", $c, "$d0 08:50:00"]);
$pdo->exec("INSERT INTO control_ticket_sessions (task_id, at, session, kind, body) VALUES ($a, '2001-01-01 00:00:00', 'Session (session_old)', 'release', 'outside the window')");

$r = StepLedger::report($pdo);
$t = $r['totals'];
$ok($t['agent'] === 4, 'agent steps: two task-call records, the PM\'s decision, the system\'s move (' . $t['agent'] . ')');
$ok($t['escalation'] === 1, 'escalation: the session\'s release while the help request was open (' . $t['escalation'] . ')');
$ok($t['substitution'] === 3, 'substitution: after it was answered, the Builder\'s files, the Builder\'s stage move (' . $t['substitution'] . ')');
$ok($t['governance'] === 1 && $t['person'] === 1, 'the CEO\'s ruling apart as governance, the person\'s answer apart');
$days = array_column($r['days'], null, 'day');
$ok(count($r['days']) === StepLedger::DAYS && isset($days[$d0], $days[$d1]), 'one row per day in the window, today included');
$ok($days[$d1]['agent'] === 3 && $days[$d1]['substitution'] === 0, 'yesterday: three agent steps');
$ok($days[$d0]['escalation'] === 1 && $days[$d0]['substitution'] === 3, 'today: one escalation, three substitutions');
$roles = array_column($r['roles'], null, 'role');
$ok(($roles['Project Manager']['agent'] ?? 0) === 4, 'the agents\' steps under the Project Manager (task calls, its record, the system\'s move)');
$rq = TeamRoster_name($pdo, 'release-qa-lead'); $ed = TeamRoster_name($pdo, 'editorial-director');
$ok(($roles[$rq]['escalation'] ?? 0) === 1 && ($roles[$rq]['substitution'] ?? 0) === 1, 'a session\'s steps under the role its ticket is routed to (' . $rq . ')');
$ok(($roles[$ed]['substitution'] ?? 0) === 2, 'the substitutions on the editorial ticket under its lane\'s role (' . $ed . ')');
$ok(count($r['day_role']) >= 4 && isset($r['day_role'][0]['day'], $r['day_role'][0]['role']), 'per day and per role rows');
$ok(count($r['substitutions']) === 3 && $r['substitutions'][0]['ticket'] === $b && $r['substitutions'][0]['step'] === 'result', 'the latest substitutions named, newest first');
$ok(abs((float) $r['agent_share'] - round(4 / 8, 3)) < 1e-9, 'the agents\' share of (a)+(b)+(c): ' . $r['agent_share']);
$ok(str_contains($r['source'], 'never GitHub'), 'its source said: the site\'s records, never GitHub\'s run status');
$g = GaugeTasks::report($pdo);
$ok(isset($g['steps']['totals']) && $g['steps']['totals'] === $t, 'GaugeTasks::report carries it as "steps" (the PM\'s status report)');
$pdo->exec('DROP DATABASE qa_test');
echo $f ? "\n$f failed\n" : "\nall passed\n"; exit($f ? 1 : 0);

function TeamRoster_name(PDO $pdo, string $lane): string { try { if (class_exists('TeamRoster')) return TeamRoster::laneName($pdo, $lane); } catch (Throwable $x) {} return $lane; }
