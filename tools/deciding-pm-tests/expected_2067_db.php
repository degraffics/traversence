<?php
// tools/deciding-pm-tests/expected_2067_db.php — #2067 r4, result vs time, on a real MariaDB: the live app with this build's files over it.
//   php expected_2067_db.php <app folder: the live sync-app with the build's app/ copied over it>   (DB_HOST, DB_USERNAME, DB_PASSWORD)
// Jason's rulings on #2035 (move 14102: "the absence of an expected change also triggers the PM"; move 14104: "result vs time") and his
// direction of 2026-12-17 (move 16154: no ticket sits unattended). Every open ticket carries an expected time for its next step, set by the
// step that moved it (0183's note, tables 2 and 3); one past it with no move is recorded once ("Overdue (#2067 r4): …"), acted on, and the
// PM kicked once; a ticket that moved isn't overdue; the Work queue's late flag and the export read the same expected times.
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/');
if (!is_file("$app/lib/DecidingPm.php")) { fwrite(STDERR, "usage: php expected_2067_db.php <app folder>\n"); exit(2); }
foreach (['UsageMeter', 'AuditClock', 'Database', 'ControlLog', 'GaugeTasks', 'QueueTruth', 'QueueReview', 'QueueDispatch', 'TeamRunner', 'Switches', 'TaskCall', 'DecidingPm', 'SearchIndex', 'DesignGate', 'FlowGuard', 'FlowMeasures', 'Dispatcher', 'PmCommand'] as $c) require_once "$app/lib/$c.php";
$f = 0; $n = 0; $ok = function (bool $b, string $w) use (&$f, &$n) { $n++; echo ($b ? '  ok  ' : 'FAIL  ') . $w . "\n"; if (!$b) $f++; };
if (!is_file("$app/lib/ExpectedTime.php")) { $ok(false, 'app/lib/ExpectedTime.php exists (the live copy has no expected times: an overdue ticket is no event)'); echo "FAILED $f of $n\n"; exit(1); }
require_once "$app/lib/ExpectedTime.php";

// ---- pure
$now = 1797500000; $H = 3600;   // 2026-12-17 ~09:33 UTC
$min = fn (int $p, string $s) => [FlowMeasures::SEED[$s][$p - 1], 'seed'];
$P = fn (array $t, array $x = []) => ExpectedTime::plan($t + ['id' => 1, 'ticket' => 'work', 'priority' => 3, 'session' => ''], $x + ['anchor' => $now, 'min' => $min, 'verdict' => '', 'delivered' => false, 'redo' => false, 'asked' => false, 'watch' => '', 'set' => null]);
$e = $P(['stage' => 'planning']);
$ok($e['act'] === 'triage' && $e['due'] === $now + 60 * 60 && str_contains($e['step'], 'triage'), 'pure: no verdict at Planning: its triage verdict, due in Plan\'s 60 min (Due, the seed)');
$e = $P(['stage' => 'building'], ['verdict' => 'do', 'delivered' => true]);
$ok($e['act'] === 'retake' && $e['due'] === $now + 120 * 60 && $e['step'] === ExpectedTime::STEP['building'], 'pure: a delivery under way: its release sent in Build\'s 120 min, re-taken when past it');
$ok($P(['stage' => 'building'], ['verdict' => 'do'])['act'] === 'deliver' && $P(['stage' => 'building'], ['verdict' => 'do', 'delivered' => true, 'redo' => true])['act'] === 'deliver', 'pure: a Do ticket not delivered (or its delivery to redo) waits for a deliver run');
$ok($P(['stage' => 'building'], ['verdict' => 'do', 'delivered' => true, 'asked' => true])['act'] === 'escalate', 'pure: an open question: its answer expected, escalated when late (never a blind re-take)');
$ok($P(['stage' => 'confirmation'])['act'] === 'verify' && $P(['stage' => 'implementation'])['act'] === 'escalate', 'pure: Confirmation expects its verify verdict (its verify starts); Implementation its Live (escalated)');
$ok($P(['stage' => 'building', 'priority' => 1], ['verdict' => 'do', 'delivered' => true])['due'] === $now + 15 * 60, 'pure: Critical at Build: 15 min (table 2)');
$ok($P(['stage' => 'building', 'session' => 'session_x'])['act'] === 'escalate' && str_contains($P(['stage' => 'building', 'session' => 'session_x'])['step'], 'session_x'), 'pure: a session holding it: its next move expected, escalated when late');
$e = $P(['stage' => 'hold']); $ok($e['act'] === 'escalate' && $e['due'] === $now + 1440 * 60, 'pure: On hold: its hold lifted or its next step named within a day (Escalated\'s time, table 3)');
$e = $P(['stage' => 'waiting', 'ticket' => 'resolution']); $ok($e['due'] === null && str_contains($e['source'], 'no expected time'), 'pure: a Tier 5 brief waiting on the Founder has no expected time, said so');
$e = $P(['stage' => 'building'], ['watch' => 'the Dec 31 go/no-go against 0181\'s gates; exits on the CEO\'s record']);
$ok($e['due'] === (int) strtotime('2026-12-31 23:59:00 UTC') && $e['act'] === 'escalate', 'pure: a watched condition expects its event by the date it names');
$e = $P(['stage' => 'planning'], ['watch' => "Answer to the PM's plan question (move 16295): don't plan it and don't ask again. Jason put #124 on hold himself"]);
$ok($e['due'] === null && $e['act'] === '' && str_starts_with($e['source'], 'no expected time: Delayed, waits on its watched event: '), 'r4c-2: a watched condition with no date (#124: a hold on the Founder\'s word) has no expected time, its reason said; never escalated or re-asked');
$ok(ExpectedTime::setBy('Expected (#2067 r4): its release sent by 2026-12-17 18:30 UTC') === ['its release sent', (int) strtotime('2026-12-17 18:30:00 UTC')] && ExpectedTime::setBy('Expected soon') === null, 'pure: a plan or call sets its own expected time');
$e = $P(['stage' => 'building'], ['verdict' => 'do', 'delivered' => true, 'set' => ['its release sent', $now + 9 * $H]]);
$ok($e['due'] === $now + 9 * $H && $e['step'] === 'its release sent' && $e['source'] === 'set by the step that moved it', 'pure: a set time wins over the norm');
$ok(ExpectedTime::state(['due_at' => gmdate('Y-m-d H:i:s', $now - 60)], $now) === 'late' && ExpectedTime::state(['due_at' => gmdate('Y-m-d H:i:s', $now + 60)], $now) === 'on time' && ExpectedTime::state(['due_at' => null], $now) === 'none', 'pure: late, on time, none');

// ---- a real database
$pdo = new PDO('mysql:host=' . (getenv('DB_HOST') ?: 'localhost') . ';charset=utf8mb4', getenv('DB_USERNAME') ?: 't', getenv('DB_PASSWORD') ?: 't', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('DROP DATABASE IF EXISTS e2067_test'); $pdo->exec('CREATE DATABASE e2067_test CHARACTER SET utf8mb4'); $pdo->exec('USE e2067_test');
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
    $set += ['ticket' => 'work', 'stage' => 'building', 'session' => '', 'goal' => 'g', 'done_when' => 'd', 'priority' => 3];
    $k = array_keys($set); $pdo->prepare('UPDATE control_gauge_tasks SET ' . implode(', ', array_map(fn ($c) => "$c = ?", $k)) . ' WHERE id = ?')->execute([...array_values($set), $id]); return $id; })();
$recs = function (int $id, string $like) use ($pdo): int { $st = $pdo->prepare('SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = ? AND body LIKE ?'); $st->execute([$id, $like]); return (int) $st->fetchColumn(); };
$asks = []; $runs = [];
AuditClock::$askFor = function (string $e, array $p) use (&$asks) { $asks[] = [$e, $p]; return ''; };
AuditClock::$runsFor = function (string $file) use (&$runs) { return $runs; };
TaskCall::$sender = fn (string $ev, array $p) => ''; TaskCall::$claims = fn () => [];
$pm = function () use (&$asks) { return array_values(array_filter($asks, fn ($a) => $a[0] === 'pm-run')); };
$back = function (int $id, int $hours) use ($pdo) {   // everything on the ticket happened $hours ago
    foreach (['UPDATE control_gauge_tasks SET at = UTC_TIMESTAMP() - INTERVAL ? HOUR, owner_at = NULL, session_at = IF(session <> \'\', UTC_TIMESTAMP() - INTERVAL ? HOUR, NULL), level_at = NULL WHERE id = ?', 'UPDATE control_ticket_sessions SET at = UTC_TIMESTAMP() - INTERVAL ? HOUR WHERE task_id = ?', 'UPDATE control_gauge_task_moves SET at = UTC_TIMESTAMP() - INTERVAL ? HOUR WHERE task_id = ?'] as $q) $pdo->prepare($q)->execute(substr_count($q, '?') === 3 ? [$hours, $hours, $id] : [$hours, $id]);
};
foreach (['owner_at', 'session_at', 'level_at'] as $c) if (!in_array($c, array_column($pdo->query('SHOW COLUMNS FROM control_gauge_tasks')->fetchAll(PDO::FETCH_ASSOC), 'Field'), true)) $pdo->exec("ALTER TABLE control_gauge_tasks ADD COLUMN $c DATETIME NULL");

$pdo->exec("ALTER TABLE control_gauge_tasks AUTO_INCREMENT = 2035"); $mk('The PM rebuilt as one deciding agent');
Switches::set($pdo, 'pm_task_calls', 'on', 0, false, 'on', 7);
GaugeTasks::fromGit($pdo, json_encode(['moves' => [['n' => 1, 'session' => 'Builder (session_test)', 'id' => 2035, 'deciding_pm' => 'on']]]));
if (defined('DecidingPm::PAR_STATE')) SearchIndex::setState($pdo, DecidingPm::PAR_STATE, '{"n":1}');
$ok(DecidingPm::on($pdo), 'setup: the deciding PM is on');
$RUN = 'Project Manager (pm-run 49990000001)';
$do = fn (int $id) => QueueDispatch::record($pdo, $id, $RUN, 'decision', DecidingPm::NOTE . 'Do — group "G", P3, scope ok, done_when ok, team: builder, verifier', 'project-manager');
$deliver = fn (int $id) => QueueDispatch::record($pdo, $id, $RUN, 'decision', DecidingPm::DELIVER . 'pm-run 49990000001 delivers it now, group "G", P3', 'project-manager');

$tTri = $mk('Overdue: no triage verdict', ['stage' => 'planning']);
$tDel = $mk('Overdue: its delivery under way, no release (Urgent)', ['priority' => 2]); $do($tDel); $deliver($tDel);
$tRet = $mk('Overdue: Routine, delivered, no release: re-triaged first', ['priority' => 4]); $do($tRet); $deliver($tRet);
$tCon = $mk('Overdue: at Confirmation, no verify', ['stage' => 'confirmation']);
$tSes = $mk('Overdue: a session holds it', ['session' => 'Builder (session_01HOLDER)']); QueueDispatch::record($pdo, $tSes, 'Builder (session_01HOLDER)', 'start', 'Taking it: r1', 'Builder');
$tOk = $mk('On time: moved an hour ago', ['stage' => 'building']); $do($tOk); $deliver($tOk);
$tFresh = $mk('On time: delivered 3 h ago and moved since', ['stage' => 'building']); $do($tFresh); $deliver($tFresh);
$tT5 = $mk('Waiting on the Founder', ['ticket' => 'resolution', 'stage' => 'waiting']);
foreach ([$tTri => 3, $tRet => 10, $tDel => 3, $tCon => 3, $tSes => 5, $tOk => 1, $tFresh => 3, $tT5 => 48] as $id => $h) $back($id, $h);
QueueDispatch::record($pdo, $tFresh, 'Builder (pm-run 49990000001, group 000)', 'release', 'Release: wq-fresh.zip sent to staging', 'Builder');   // a move, now
$asks = [];
SearchIndex::setState($pdo, DecidingPm::RUN_STATE, json_encode(['at' => time() - 900, 'why' => 'setup', 'mode' => 'deliver', 'sig' => 'earlier work', 'out_at' => time() - 600, 'out_run' => 49990000000]));   // the last run ended

// one check: each overdue ticket recorded once and acted on, the PM kicked once
$lines = ExpectedTime::check($pdo);
$all = ExpectedTime::all($pdo);
$ok(isset($all[$tTri], $all[$tDel], $all[$tCon], $all[$tSes], $all[$tOk], $all[$tFresh], $all[$tT5]) && !isset($all[2035]) === false, 'every open ticket carries an expected time row (' . count($all) . ' rows)');
foreach ([$tTri, $tDel, $tCon, $tSes] as $id) $ok($recs($id, ExpectedTime::OVERDUE . '%') === 1 && ExpectedTime::state($all[$id]) === 'late', '#' . $id . ' (' . GaugeTasks::task($pdo, $id)['what'] . '): overdue, recorded once: ' . mb_strimwidth((string) $pdo->query("SELECT body FROM control_ticket_sessions WHERE task_id = $id AND body LIKE 'Overdue (#2067 r4)%'")->fetchColumn(), 0, 160, '…'));
$ok($recs($tDel, ExpectedTime::OVERDUE . '%' . ExpectedTime::ACTS['retake'] . '%') === 1, 'the delivery under way with no release is re-taken (its record says so: triage.py and DecidingPm::work read it)');
$ok($recs($tTri, ExpectedTime::OVERDUE . '%' . ExpectedTime::ACTS['triage'] . '%') === 1, 'the untriaged ticket: a triage run asked for it');
$ok($recs($tSes, ExpectedTime::ESCALATE . '%') === 0 && $recs($tSes, ExpectedTime::OVERDUE . '%' . ExpectedTime::ACTS['later'] . '%') === 1 && $all[$tSes]['escalated_at'] === null, 'paced (r4a-2): the session-held ticket is said overdue and the PM kicked, never escalated on its first overdue');
$ok($recs($tCon, ExpectedTime::OVERDUE . '%') === 1 && $recs($tCon, ExpectedTime::ESCALATE . '%') === 0, 'Confirmation with no verify: its verify starts, or (no live release to verify) it waits its second span, not escalated now');
$p = $pm(); $ok(count($p) === 1 && $p[0][1]['mode'] === 'triage', 'the PM kicked once for them all: one run asked (' . json_encode(array_column($p, 1)) . ')');
foreach ([$tOk, $tFresh] as $id) $ok($recs($id, ExpectedTime::OVERDUE . '%') === 0 && ExpectedTime::state($all[$id]) === 'on time', '#' . $id . ' moved inside its time: not overdue (' . ExpectedTime::words($all[$id]) . ')');
$ok(ExpectedTime::state($all[$tT5]) === 'none' && $recs($tT5, ExpectedTime::OVERDUE . '%') === 0, 'the Tier 5 brief has no expected time, never overdue: ' . ExpectedTime::words($all[$tT5]));
$ok((string) $all[$tFresh]['anchor_by'] === 'Builder (pm-run 49990000001, group 000)\'s release', 'the expected time is set by the step that moved it: ' . $all[$tFresh]['anchor_by']);

// the same check again: nothing more (recorded once, kicked once)
$runs = [];
SearchIndex::setState($pdo, DecidingPm::RUN_STATE, json_encode(['at' => time(), 'why' => 'x', 'mode' => 'triage', 'sig' => 'x', 'out_at' => 0]));   // that run is going
ExpectedTime::check($pdo);
$ok($recs($tTri, ExpectedTime::OVERDUE . '%') + $recs($tDel, ExpectedTime::OVERDUE . '%') + $recs($tCon, ExpectedTime::OVERDUE . '%') + $recs($tSes, ExpectedTime::OVERDUE . '%') === 4 && count($pm()) === 1 && $recs($tSes, ExpectedTime::ESCALATE . '%') === 0, 'checked again: nothing recorded or asked twice');

// r4c: the Routine delivery is re-triaged first (never re-taken blind), its record's act first so the 300-character History keeps it
$ok($recs($tRet, ExpectedTime::OVERDUE . 'The PM acts: ' . ExpectedTime::ACTS['retriage'] . '%') === 1, 'r4c: a Routine late delivery is triaged again first, the act first in its record');
$w = DecidingPm::work($pdo);
$ok($w['mode'] === 'triage' && in_array($tRet, $w['ids'], true) && !in_array($tDel, $w['ids'], true), 'r4c: DecidingPm::work: the re-triage is triage work (' . json_encode($w) . ')');
$all = ExpectedTime::all($pdo);
foreach ([$tTri, $tRet, $tDel, $tCon, $tSes] as $id) $ok(str_starts_with((string) $all[$id]['cond'], 'Delayed: waiting on') && str_contains(ExpectedTime::words($all[$id]), ' · Delayed: '), 'r4c: #' . $id . ' is late with its condition: ' . $all[$id]['cond']);
$s = ExpectedTime::summary($pdo); $ok($s['silent'] === 0 && $s['delayed'] === $s['late'], 'r4c: no ticket silently late: ' . json_encode(array_intersect_key($s, array_flip(['late', 'delayed', 'escalated', 'silent']))));
// its re-triage says do: a move; late again later, it is not re-triaged a second time that day: it waits its span and then escalates
$do($tRet); $pdo->prepare("UPDATE control_ticket_sessions SET at = UTC_TIMESTAMP() - INTERVAL 9 HOUR WHERE task_id = ? AND body LIKE 'PM triage%'")->execute([$tRet]);
ExpectedTime::check($pdo);
$ok($recs($tRet, ExpectedTime::OVERDUE . '%') === 2 && $recs($tRet, ExpectedTime::OVERDUE . 'The PM acts: ' . ExpectedTime::ACTS['retriage'] . '%') === 1, 'r4c: still "do" and late again: no second re-triage the same day');

// paced: a span after its act, still no move: one escalation per check for the second class, the longest overdue first; the next check takes the next
ExpectedTime::check($pdo);
$pdo->prepare('UPDATE ' . ExpectedTime::TABLE . ' SET acted_at = UTC_TIMESTAMP() - INTERVAL 6 HOUR WHERE task_id IN (?, ?)')->execute([$tSes, $tCon]);
ExpectedTime::check($pdo);
$ok($recs($tCon, ExpectedTime::ESCALATE . '%') + $recs($tSes, ExpectedTime::ESCALATE . '%') === 1 && $recs($tSes, ExpectedTime::ESCALATE . 'COO: #' . $tSes . '%') === 1, 'one escalation in this check: the longest overdue first (#' . $tSes . ')');
$c = (string) ExpectedTime::all($pdo)[$tSes]['cond']; $ok(str_starts_with($c, 'Escalated') && str_contains($c, 'due by '), 'r4c: its condition says Escalated, to whom and due when: ' . $c);
ExpectedTime::check($pdo);
$ok($recs($tCon, ExpectedTime::ESCALATE . 'COO: #' . $tCon . ' is overdue%') === 1 && $recs($tSes, ExpectedTime::ESCALATE . '%') === 1, 'the next check escalates the next (#' . $tCon . '), each once');
ExpectedTime::check($pdo);
$ok($recs($tCon, ExpectedTime::ESCALATE . '%') + $recs($tSes, ExpectedTime::ESCALATE . '%') === 2, 'and never again');

// r4c: the first class (Jason's own, Critical, Urgent) escalates up to 3 a check beside the second class's 1
$first = []; foreach (range(1, 4) as $k) { $first[] = $x = $mk('Urgent, late twice ' . $k, ['priority' => 2, 'session' => 'Builder (session_01X' . $k . ')']); QueueDispatch::record($pdo, $x, 'Builder (session_01X' . $k . ')', 'start', 'Taking it', 'Builder'); $back($x, 3); }
$mine = $mk('Asked by Jason, Routine, late twice', ['priority' => 4, 'asked_by' => 'Jason', 'session' => 'Builder (session_01J)']); QueueDispatch::record($pdo, $mine, 'Builder (session_01J)', 'start', 'Taking it', 'Builder'); $back($mine, 30);
$ok(ExpectedTime::first(['priority' => 4, 'asked_by' => 'Jason']) && ExpectedTime::first(['priority' => 1]) && !ExpectedTime::first(['priority' => 3, 'asked_by' => 'the CFO']), 'pure: the first class: Jason\'s own, Critical, Urgent');
ExpectedTime::check($pdo);
$pdo->prepare('UPDATE ' . ExpectedTime::TABLE . ' SET acted_at = UTC_TIMESTAMP() - INTERVAL 40 HOUR WHERE task_id IN (' . implode(',', array_merge($first, [$mine])) . ')')->execute();
ExpectedTime::check($pdo);
$m = 0; foreach (array_merge($first, [$mine]) as $x) $m += $recs($x, ExpectedTime::ESCALATE . '%');
$ok($m === ExpectedTime::ESC_FIRST_PER_CHECK && $recs($mine, ExpectedTime::ESCALATE . '%') === 1, 'r4c: the first class escalates ' . ExpectedTime::ESC_FIRST_PER_CHECK . ' in one check (' . $m . '), Jason\'s own first');
ExpectedTime::check($pdo);
$m = 0; foreach (array_merge($first, [$mine]) as $x) $m += $recs($x, ExpectedTime::ESCALATE . '%');
$ok($m === 5, 'r4c: the next check takes the rest of the first class (' . $m . ' of 5)');

// a move clears it: the ticket is on time again with a new expected time from that move
$deliver($tDel);
ExpectedTime::check($pdo); $all = ExpectedTime::all($pdo);
$ok(ExpectedTime::state($all[$tDel]) === 'on time' && $all[$tDel]['overdue_at'] === null && $recs($tDel, ExpectedTime::OVERDUE . '%') === 1, 'a moved ticket isn\'t overdue: its new delivery set a new expected time (' . ExpectedTime::words($all[$tDel]) . ')');

// a plan sets its own time
QueueDispatch::record($pdo, $tOk, $RUN, 'decision', ExpectedTime::SET . 'its release sent by ' . gmdate('Y-m-d H:i', time() + 5 * 3600) . ' UTC', 'project-manager');
ExpectedTime::check($pdo); $all = ExpectedTime::all($pdo);
$ok($all[$tOk]['step'] === 'its release sent' && $all[$tOk]['source'] === 'set by the step that moved it' && ExpectedTime::state($all[$tOk]) === 'on time', 'a plan\'s own expected time is kept: ' . ExpectedTime::words($all[$tOk]));

// still no move a span after its act: escalated once (the retaken delivery's run never came)
$tLong = $mk('Overdue twice: acted on and still no move'); $do($tLong); $deliver($tLong); $back($tLong, 3);
ExpectedTime::check($pdo);
$pdo->prepare('UPDATE ' . ExpectedTime::TABLE . ' SET acted_at = UTC_TIMESTAMP() - INTERVAL 3 HOUR WHERE task_id = ?')->execute([$tLong]);
ExpectedTime::check($pdo); ExpectedTime::check($pdo);
$ok($recs($tLong, ExpectedTime::OVERDUE . '%') === 1 && $recs($tLong, ExpectedTime::ESCALATE . '%') === 1, 'acted on, still no move a span later: escalated once, never again');

// an escalation still open is never asked again: a later overdue on the same ticket re-routes it, no second question
$pdo->prepare('UPDATE ' . ExpectedTime::TABLE . ' SET anchor_at = anchor_at - INTERVAL 1 SECOND WHERE task_id = ?')->execute([$tSes]);
$pdo->prepare("UPDATE control_ticket_sessions SET at = at - INTERVAL 1 DAY WHERE task_id = ?")->execute([$tSes]);
ExpectedTime::check($pdo);
$ok($recs($tSes, ExpectedTime::ESCALATE . '%') === 1, 'a second overdue while its escalation is open asks nothing new (its answer is the move)');

// closed: nothing is expected of it
GaugeTasks::withdraw($pdo, $tLong, 'test', 'tester');
ExpectedTime::check($pdo); $ok(!isset(ExpectedTime::all($pdo)[$tLong]), 'a closed ticket drops out');

// the counts the Work queue and the Report read (the queue's late flag reads them in r4b: expected_2067b_db.php)
$s = ExpectedTime::summary($pdo);
$ok($s['late'] >= 2 && $s['none'] === 1 && $s['on_time'] >= 2 && $s['open'] === $s['late'] + $s['on_time'] + $s['none'] && in_array($tSes, $s['late_ids'], true), 'the summary (the Report, #2090): ' . json_encode($s));

// the drain runs it on its backstop slot
$src = file_get_contents("$app/lib/QueueDispatch.php");
$ok(strpos($src, 'ExpectedTime::check($pdo)') !== false && strpos($src, 'ExpectedTime::check($pdo)') < strpos($src, 'DecidingPm::resume($pdo)'), 'the queue drain runs the check before the PM\'s resume (the only timer, R38)');

echo $f ? "FAILED $f of $n\n" : "all $n passed\n";
exit($f ? 1 : 0);
