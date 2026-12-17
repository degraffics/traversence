<?php
// tools/deciding-pm-tests/parallel_752_db.php — ticket #752 (Jason, 2026-12-17, #2035 move 16154) on a real MariaDB: the live app with this build's files over it.
//   php parallel_752_db.php <app folder: the live sync-app with the build's app/ copied over it>   (DB_HOST, DB_USERNAME, DB_PASSWORD)
// The deciding PM asks up to N delivery runs at once (N=3 to start, queue.py pm 2035 parallel:<n>); one kick asks N - (runs going), counting
// a run GitHub doesn't list yet; triage stays one run at a time; N drops to 1 by itself on a write collision or two run failures in an hour,
// recorded on #2035 and #752, and comes back after 2 clean hours. (That two runs never share a ticket or a file is lock.py's, on git:
// tools/pm-run/test_lock_752.py.)
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/');
if (!is_file("$app/lib/DecidingPm.php")) { fwrite(STDERR, "usage: php parallel_752_db.php <app folder>\n"); exit(2); }
foreach (['UsageMeter', 'AuditClock', 'Database', 'ControlLog', 'GaugeTasks', 'QueueTruth', 'QueueReview', 'QueueDispatch', 'TeamRunner', 'Switches', 'TaskCall', 'DecidingPm', 'SearchIndex', 'DesignGate', 'FlowGuard', 'Dispatcher'] as $c) require_once "$app/lib/$c.php";
$pdo = new PDO('mysql:host=' . (getenv('DB_HOST') ?: 'localhost') . ';charset=utf8mb4', getenv('DB_USERNAME') ?: 't', getenv('DB_PASSWORD') ?: 't', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('DROP DATABASE IF EXISTS dpm752_test'); $pdo->exec('CREATE DATABASE dpm752_test CHARACTER SET utf8mb4'); $pdo->exec('USE dpm752_test');
$f = 0; $n = 0; $ok = function (bool $b, string $w) use (&$f, &$n) { $n++; echo ($b ? '  ok  ' : 'FAIL  ') . $w . "\n"; if (!$b) $f++; };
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
    if ($set) { $k = array_keys($set); $pdo->prepare('UPDATE control_gauge_tasks SET ' . implode(', ', array_map(fn ($c) => "$c = ?", $k)) . ' WHERE id = ?')->execute([...array_values($set), $id]); } return $id; })();
$recs = function (int $id, string $like) use ($pdo): int { $st = $pdo->prepare('SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = ? AND body LIKE ?'); $st->execute([$id, $like]); return (int) $st->fetchColumn(); };

// GitHub stands in: every ask is kept; the run list is what $runs holds
$asks = []; $runs = [];
AuditClock::$askFor = function (string $e, array $p) use (&$asks) { $asks[] = [$e, $p]; return ''; };
AuditClock::$runsFor = function (string $file) use (&$runs) { return $runs; };
$pm = function () use (&$asks) { return array_values(array_filter($asks, fn ($a) => $a[0] === 'pm-run')); };
$listed = function (array $ids) use (&$runs) { $runs = array_map(fn ($i) => ['id' => $i, 'status' => 'in_progress'], $ids); };
$age = function (int $s) use ($pdo) { $st = DecidingPm::runState($pdo); $st['at'] -= $s; $st['asks'] = array_map(fn ($a) => [$a[0] - $s, $a[1]], (array) ($st['asks'] ?? [])); SearchIndex::setState($pdo, DecidingPm::RUN_STATE, json_encode($st)); };
$end = fn (int $run, string $deliver = 'success') => QueueDispatch::record($pdo, 2035, 'Project Manager (pm-run ' . $run . ')', 'result', 'PM run ' . $run . ' ended (#2035): mode deliver; jobs: read success, triage skipped, review skipped, apply skipped, deliver ' . $deliver . ', plan skipped. https://github.com/x/actions/runs/' . $run, 'project-manager');

$pdo->exec("ALTER TABLE control_gauge_tasks AUTO_INCREMENT = 752"); $t752 = $mk('Releases in parallel', ['stage' => 'building']);   // its builder's: not the PM's work
$pdo->exec("ALTER TABLE control_gauge_tasks AUTO_INCREMENT = 2035"); $t2035 = $mk('The PM rebuilt as one deciding agent');
Switches::set($pdo, 'pm_task_calls', 'on', 0, false, 'on', 7);
GaugeTasks::fromGit($pdo, json_encode(['moves' => [['n' => 1, 'session' => 'Builder (session_test)', 'id' => 2035, 'deciding_pm' => 'on']]]));
$ok(DecidingPm::on($pdo), 'the deciding PM is on');
$triage = fn (int $id) => DecidingPm::note($pdo, $id, 'Project Manager (pm-run 1)', DecidingPm::NOTE . 'Do — group g' . $id . ', P2, scope ok, done_when ok, team: builder, verifier');
$do = [];
foreach (range(1, 5) as $k) { $id = $mk('Do ticket ' . $k, ['goal' => 'g', 'done_when' => 'dw', 'session' => '']); $triage($id); $do[] = $id; }
$ok(DecidingPm::work($pdo)['mode'] === 'deliver' && count(DecidingPm::work($pdo)['ids']) === 5, 'five Do tickets wait for delivery');

// ---- (1) one kick asks up to N runs at once (the triage asks the new tickets made are over)
SearchIndex::setState($pdo, DecidingPm::RUN_STATE, '{}'); $asks = [];
$ok(DecidingPm::slots($pdo) === 3 && DecidingPm::parallel($pdo)['n'] === 3, 'N is 3 to start (the setting\'s default)');
$line = DecidingPm::kick($pdo, 'first');
$ok(count($pm()) === 3 && !array_filter($pm(), fn ($a) => $a[1] !== ['mode' => 'deliver', 'groups' => '1']), 'one kick asks 3 deliver runs, each for one group (' . $line . ')');
$ok($recs($t2035, DecidingPm::ASKED . '%#752: 3 runs at once, 0 going, up to 3%') === 1, 'said once on #2035 with the count');
$ok(DecidingPm::kick($pdo, 'a second event a second later') === '' && count($pm()) === 3, 'asked runs GitHub doesn\'t list yet count as going: nothing more asked');
$listed([4990001, 4990002, 4990003]);
$ok(DecidingPm::kick($pdo, 'listed now') === '' && count($pm()) === 3, 'three runs listed: none more (N=3)');
$age(DecidingPm::ASK_GRACE_S + 5);
$ok(DecidingPm::kick($pdo, 'after the grace') === '' && count($pm()) === 3, 'the asks past their grace, the three listed still count');

// ---- (2) each run's end kicks for the next
$listed([4990001, 4990002, 4990003]);   // the ending run is still listed while its end job posts
$end(4990001);
$ok(count($pm()) === 4, 'a run\'s end (still listed while its end job posts) asks one run, for the free slot');
$listed([4990002, 4990003]);
$ok(DecidingPm::kick($pdo, 'its new run not listed yet') === '' && count($pm()) === 4, 'the new ask counts until GitHub lists it: 3 going');
$listed([4990002, 4990003, 4990004]); $age(DecidingPm::ASK_GRACE_S + 5);
$ok(DecidingPm::kick($pdo, 'listed') === '' && count($pm()) === 4, 'listed: still 3, nothing more');
$listed([4990003, 4990004]);
$ok(DecidingPm::kick($pdo, 'one slot free') !== '' && count($pm()) === 5, 'a slot frees: one more run');

// ---- (3) r2: one triage run (never two) beside the deliveries; triage no longer holds every delivery behind it
$endTri = fn (int $run) => QueueDispatch::record($pdo, 2035, 'Project Manager (pm-run ' . $run . ')', 'result', 'PM run ' . $run . ' ended (#2035): mode triage; jobs: read success, triage success, review success, apply success, deliver skipped, plan skipped. https://github.com/x/actions/runs/' . $run, 'project-manager');
$listed([4990003, 4990004, 4990005]); $age(DecidingPm::ASK_GRACE_S + 5);
$new = $mk('A new ticket, not triaged', ['session' => '']); $pdo->prepare("UPDATE control_gauge_tasks SET stage = 'planning' WHERE id = ?")->execute([$new]);
$w = DecidingPm::work($pdo);
$ok($w['mode'] === 'triage' && $w['tri'] === [$new] && count($w['del']) === 5, 'an untriaged ticket: work says triage, with the 5 Do tickets beside it');
$ok(DecidingPm::kick($pdo, 'triage while 3 deliveries go') === '' && count($pm()) === 5, '3 runs going (N=3): no room, nothing asked');
$listed([4990004, 4990005]); $age(DecidingPm::ASK_GRACE_S + 5);
$ok(DecidingPm::kick($pdo, 'a slot frees') !== '' && count($pm()) === 6 && $pm()[5][1]['mode'] === 'triage', 'a slot frees: the triage run takes it (before r2 it waited for every delivery to end)');
$ok($recs($t2035, DecidingPm::ASKED . 'mode triage (#752: one triage run beside the deliveries, 2 going, up to 3)%') === 1, 'said on #2035');
$new2 = $mk('Another new ticket', ['session' => '']); $pdo->prepare("UPDATE control_gauge_tasks SET stage = 'planning' WHERE id = ?")->execute([$new2]);
$listed([4990005, 4990006]); $age(DecidingPm::ASK_GRACE_S + 5);   // a delivery ended; the triage run (4990006) goes
$ok(DecidingPm::kick($pdo, 'a slot frees while triage goes') !== '' && count($pm()) === 7 && $pm()[6][1]['mode'] === 'deliver', 'triage goes: the free slot is a delivery, never a second triage run');
$ok(DecidingPm::triageGoing(DecidingPm::runState($pdo)), 'the triage run\'s place is still held after a deliver ask');
$triage($new); $triage($new2); $pdo->prepare("UPDATE control_gauge_tasks SET goal = 'g', done_when = 'dw' WHERE id IN (?, ?)")->execute([$new, $new2]);
$listed([4990005, 4990006, 4990007]); $age(DecidingPm::ASK_GRACE_S + 5);
$endTri(4990006);
$ok(!DecidingPm::triageGoing(DecidingPm::runState($pdo)), 'the triage run\'s end frees its place');
$ok(count($pm()) === 8 && $pm()[7][1]['mode'] === 'deliver', 'and its end asks a delivery for the slot it leaves (the new tickets triaged: Do)');
$ok(DecidingPm::triageGoing(['mode' => 'triage', 'at' => time() - 60, 'out_at' => 0]) && !DecidingPm::triageGoing(['mode' => 'triage', 'at' => time() - 60, 'out_at' => time()]), 'a state from before r2 reads its triage ask too');

// ---- (4) a write collision: N falls to 1 by itself, recorded, and comes back after 2 clean hours
$listed([4990007, 4990008, 4990009]); $age(DecidingPm::RUN_MAX_MINUTES * 60);
QueueDispatch::record($pdo, 2035, 'Project Manager (pm-run 4990008)', 'decision', DecidingPm::COLLISION . 'pm-run 4990008 found two live locks sharing work: pm-run 4990007 and pm-run 4990008 share app/lib/A.php.', 'project-manager');
$ok(DecidingPm::slots($pdo) === 1 && DecidingPm::parallel($pdo)['n'] === 3, 'a collision: N in force is 1, the setting kept at 3');
$ok($recs($t2035, DecidingPm::PAR . '%fall from 3 to 1 by themselves: a write collision%') === 1 && $recs($t752, DecidingPm::PAR . '%fall from 3 to 1%') === 1, 'recorded on #2035 and on #752');
$listed([4990007]); $c = count($pm());
$ok(DecidingPm::kick($pdo, 'one run going, N=1') === '' && count($pm()) === $c, 'at N=1 one run going means nothing is asked');
$pdo->prepare("INSERT INTO control_ticket_sessions (task_id, at, session, role, kind, body) VALUES (?, UTC_TIMESTAMP(), 'Project Manager (pm-run 4990007)', 'project-manager', 'decision', ?)")->execute([$do[4], DecidingPm::DELIVER . 'pm-run 4990007 delivers it now']);   // the runs moved work (else the spinning guard holds, as it should)
$listed([]); $ok(DecidingPm::kick($pdo, 'none going, N=1') !== '' && count($pm()) === $c + 1, 'none going: one run (N=1)');
QueueDispatch::record($pdo, 2035, 'Project Manager (pm-run 4990010)', 'decision', DecidingPm::COLLISION . 'again', 'project-manager');
$ok($recs($t2035, DecidingPm::PAR . '%fall from%') === 1, 'a second collision while down: not said again (its clean hours restart)');
$ok(DecidingPm::restore($pdo) === '' && DecidingPm::slots($pdo) === 1, 'within 2 hours: still 1');
$ok(DecidingPm::restore($pdo, time() + DecidingPm::PAR_CLEAN_S + 1) !== '' && DecidingPm::slots($pdo) === 3, 'after 2 clean hours: back to 3');
$ok($recs($t752, DecidingPm::PAR . 'delivery runs at once back to 3%') === 1, 'its return recorded on #752');

// ---- (5) a delivery send.py refused on ANOTHER run's claim is a write collision; on its own run's claim it isn't
QueueDispatch::record($pdo, $do[0], 'Builder (pm-run 4990011, group 000)', 'result', 'PM delivery run 4990011: refused · send.py blocks: app/lib/A.php is claimed by Builder (pm-run 4990011, group 000) · cost $0.10', 'builder');
$ok(DecidingPm::slots($pdo) === 3, 'refused on its own run\'s claim: no collision');
QueueDispatch::record($pdo, $do[1], 'Builder (pm-run 4990012, group 000)', 'result', 'PM delivery run 4990012: refused · send.py blocks: app/lib/A.php is held by Builder (pm-run 4990011, group 000) for #' . $do[0] . ' · cost $0.10', 'builder');
$ok(DecidingPm::slots($pdo) === 1 && str_contains((string) DecidingPm::parallel($pdo)['why'], 'refused on pm-run 4990011'), 'refused on another run\'s claim: N falls to 1 (' . (DecidingPm::parallel($pdo)['why'] ?? '') . ')');

// ---- (6) two run failures in an hour; one isn't enough; the setting by queue move
GaugeTasks::fromGit($pdo, json_encode(['moves' => [['n' => 2, 'session' => 'Builder (session_test)', 'id' => 2035, 'deciding_pm' => 'parallel:3']]]));
$ok(DecidingPm::slots($pdo) === 3 && $recs($t752, DecidingPm::PAR . '%set to 3 (was 3, fallen back to 1)%') === 1, 'queue.py pm 2035 parallel:3 sets it back at once, recorded with its Undo');
$listed([]); $end(4990020, 'failure');
$ok(DecidingPm::slots($pdo) === 3, 'one run failure: N stays 3');
$end(4990021);
$ok(DecidingPm::slots($pdo) === 3, 'a clean run end: still 3');
$end(4990022, 'failure');
$ok(DecidingPm::slots($pdo) === 1 && $recs($t2035, DecidingPm::PAR . '%2 run failures in an hour (the last: pm-run 4990020, pm-run 4990022)%') === 1, 'a second failure within the hour: N falls to 1, the runs named');
$ok(DecidingPm::recentFails([time() - 4000, time() - 10], time()) === [time() - 10], 'recentFails: only the last hour\'s count');
GaugeTasks::fromGit($pdo, json_encode(['moves' => [['n' => 3, 'session' => 'Builder (session_test)', 'id' => 2035, 'deciding_pm' => 'parallel:2']]]));
$ok(DecidingPm::slots($pdo) === 2, 'the setting moves to 2 by its queue move');
$ok(str_contains(DecidingPm::setParallel($pdo, 9, 'tester'), '1 to 5') && DecidingPm::slots($pdo) === 2, 'out of range: refused, unchanged');

// ---- (7) capacity still first
$st = DecidingPm::slots($pdo); $before = count($pm()); $listed([]); $age(DecidingPm::RUN_MAX_MINUTES * 60);
$ok($st === 2, 'N=2 for the capacity check');

echo "\n" . ($n - $f) . "/$n passed\n";
exit($f ? 1 : 0);
