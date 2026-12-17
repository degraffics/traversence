<?php
// tools/deciding-pm-tests/deciding_pm_r3g_db.php — ticket #2035 release 3g (part 1) on a real MariaDB: the live app with this build's files over it.
//   php deciding_pm_r3g_db.php <app folder: the live sync-app with the build's app/ copied over it>   (DB_HOST, DB_USERNAME, DB_PASSWORD)
// 3g part 1: (0) a job's result mid-run never asks a second run, only the run's end record does; one kick at a time. (3) a Tier 4
// "changes" verdict after Done reopens the ticket in the PM's order, its next steps added to its Done when, with Undo (#2033, move 14094).
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/');
if (!is_file("$app/lib/DecidingPm.php")) { fwrite(STDERR, "usage: php deciding_pm_r3g_db.php <app folder>\n"); exit(2); }
foreach (['UsageMeter', 'AuditClock', 'Database', 'ControlLog', 'GaugeTasks', 'QueueTruth', 'QueueReview', 'QueueDispatch', 'TeamRunner', 'Switches', 'TaskCall', 'DecidingPm', 'SearchIndex', 'DesignGate', 'FlowGuard', 'Dispatcher'] as $c) require_once "$app/lib/$c.php";
$pdo = new PDO('mysql:host=' . (getenv('DB_HOST') ?: 'localhost') . ';charset=utf8mb4', getenv('DB_USERNAME') ?: 't', getenv('DB_PASSWORD') ?: 't', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('DROP DATABASE IF EXISTS dpm3g_test'); $pdo->exec('CREATE DATABASE dpm3g_test CHARACTER SET utf8mb4'); $pdo->exec('USE dpm3g_test');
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
$task = fn (int $id) => GaugeTasks::task($pdo, $id);

// GitHub stands in: every ask is kept; the run list is what $runs holds
$asks = []; $runs = [];
AuditClock::$askFor = function (string $e, array $p) use (&$asks) { $asks[] = [$e, $p]; return ''; };
AuditClock::$runsFor = function (string $file) use (&$runs) { return $runs; };
$pm = function () use (&$asks) { return array_values(array_filter($asks, fn ($a) => $a[0] === 'pm-run')); };

$pdo->exec("ALTER TABLE control_gauge_tasks AUTO_INCREMENT = 2035"); $t2035 = $mk('The PM rebuilt as one deciding agent');
Switches::set($pdo, 'pm_task_calls', 'on', 0, false, 'on', 7);
$old = $mk('A ticket from before the PM was on');
$pdo->prepare("UPDATE control_gauge_tasks SET session = '' WHERE id = ?")->execute([$old]);   // its scope call (the stage dispatch was on) is out of this test
$ok(count($pm()) === 0, 'nothing asked while the deciding PM is off (' . count($asks) . ' asks)');
GaugeTasks::fromGit($pdo, json_encode(['moves' => [['n' => 1, 'session' => 'Builder (session_test)', 'id' => 2035, 'deciding_pm' => 'on']]]));
if (defined('DecidingPm::PAR_STATE')) SearchIndex::setState($pdo, DecidingPm::PAR_STATE, '{"n":1}');   // #752: these are the one-run cases (N=1, the fallback); parallel_752_db.php covers N > 1
$ok(DecidingPm::on($pdo) && !TaskCall::on($pdo), 'the deciding PM is on, the stage dispatch off');
$triage = fn (int $id, string $v = 'Do — group g, P2, scope ok, done_when ok, team: builder, verifier') => DecidingPm::note($pdo, $id, 'Project Manager (pm-run 1)', DecidingPm::NOTE . $v);
$triage($old);
$pdo->prepare("UPDATE control_gauge_tasks SET goal = 'g', done_when = 'dw' WHERE id = ?")->execute([$old]);

// #2067 r3: turning the PM on (a queue move) is itself a change that kicks it: this test starts from a quiet run state
$asks = []; SearchIndex::setState($pdo, DecidingPm::RUN_STATE, '{}');
// ---- (0) a run's job results mid-run are steps; only "PM run <id> ended" is the run's end
$ok(DecidingPm::kick($pdo, 'first') !== '' && count($pm()) === 1 && $pm()[0][1]['mode'] === 'deliver', 'the Do ticket asks a deliver run');
$runs = [['id' => 4994000111, 'status' => 'in_progress']];
QueueDispatch::record($pdo, 2035, 'Project Manager (pm-run 4994000111, plan 000)', 'result', 'PM plan run 4994000111 plan 000 (#' . $old . '): done · 1 planned, 0 asked · cost $0.15', 'project-manager');
$ok(count($pm()) === 1, 'a plan job\'s result while the run\'s deliver job still runs asks nothing (run 49941374887 was asked mid-run)');
$ok((int) (DecidingPm::runState($pdo)['out_at'] ?? 0) === 0, 'and the run\'s end is not recorded on a step');
QueueDispatch::record($pdo, 2035, 'Project Manager (pm-run 4994000111)', 'result', 'PM delivery run 4994000111 group 0 (#' . $old . '): failed · no RESULT line; cost $0.40', 'project-manager');
$ok(count($pm()) === 1, 'a group\'s result mid-run asks nothing either');
$pdo->prepare("INSERT INTO control_ticket_sessions (task_id, at, session, role, kind, body) VALUES (?, UTC_TIMESTAMP(), 'Project Manager (pm-run 4994000111)', 'project-manager', 'decision', ?)")->execute([$old, DecidingPm::DELIVER . 'pm-run 4994000111 group 0']);
$late = $mk('A new ticket in the PM\'s order'); $triage($late);
$ok(count($pm()) === 1, 'a new ticket while the run goes: nothing asked');
QueueDispatch::record($pdo, 2035, 'Project Manager (pm-run 4994000111)', 'result', 'PM run 4994000111 ended (#2035): mode deliver; jobs: read success, triage skipped, review skipped, apply skipped, deliver failure, plan success. https://github.com/x/actions/runs/4994000111', 'project-manager');
$p = $pm(); $ok(count($p) === 2 && $p[1][1]['mode'] === 'deliver', 'the run\'s end record (the run still listed while its end job posts) asks the next run at once');
$ok((int) (DecidingPm::runState($pdo)['out_run'] ?? 0) === 0 && (int) (DecidingPm::runState($pdo)['at'] ?? 0) > 0, 'the new ask is the run state');
// one kick at a time across requests: a second connection holding the lock means this kick asks nothing
$runs = []; $pdo->prepare('UPDATE search_index_state SET v = ? WHERE k = ?')->execute([json_encode(['at' => time() - 4000, 'out_at' => time() - 3990, 'sig' => 'x']), DecidingPm::RUN_STATE]);
$p2 = new PDO('mysql:host=' . (getenv('DB_HOST') ?: 'localhost') . ';dbname=dpm3g_test;charset=utf8mb4', getenv('DB_USERNAME') ?: 't', getenv('DB_PASSWORD') ?: 't');
$p2->query("SELECT GET_LOCK('deciding_pm_kick', 0)");
$ok(DecidingPm::kick($pdo, 'while another request kicks') === '' && count($pm()) === 2, 'another request\'s kick in progress (its lock): no second ask');
$p2->query("SELECT RELEASE_LOCK('deciding_pm_kick')");
$ok(DecidingPm::kick($pdo, 'after it') !== '' && count($pm()) === 3, 'the lock freed: the kick asks');

// ---- (3) a Tier 4 "changes" verdict after Done reopens
$cfo = 'Tier 4 money review (after release): changes. Passed: the hold can\'t loop or spend. Changes, next steps on #2033: (1) set batch_month_usd to the Console limit less ai_month_usd; (2) cap the max at 109.';
$ok((bool) preg_match(DecidingPm::T4_CHANGES, $cfo) && (bool) preg_match(DecidingPm::T4_CHANGES, 'Tier 4 review of release #612: changes — the ledger line') && !preg_match(DecidingPm::T4_CHANGES, 'Tier 4 money review (after release): pass.') && !preg_match(DecidingPm::T4_CHANGES, 'Design review of release #612: changes'), 'pure: the Tier 4 "changes" verdict is read; a pass or a Design review is not');
$ok(str_starts_with(DecidingPm::changesSteps($cfo), '(1) set batch_month_usd'), 'pure: its next steps are the words after "next steps…:"');
$d = $mk('A Done ticket (#2033 stands in)', ['goal' => 'g', 'done_when' => 'The batch cap holds.', 'stage' => 'confirmation']);
$pdo->prepare("UPDATE control_gauge_tasks SET cleared_at = UTC_TIMESTAMP() - INTERVAL 1 HOUR, done_how = 'Done: batch-limit-2033.zip is live', session = '' WHERE id = ?")->execute([$d]);
$triage($d); $pdo->prepare("INSERT INTO control_ticket_sessions (task_id, at, session, role, kind, body) VALUES (?, UTC_TIMESTAMP(), 'Project Manager (pm-run 1)', 'project-manager', 'decision', ?)")->execute([$d, DecidingPm::DELIVER . 'pm-run 1 group 0']);
$before = $task($d);
$ok(!in_array($d, DecidingPm::work($pdo)['ids'], true), 'Done and delivered: not in the PM\'s work');
$runs = [['id' => 4994000999, 'status' => 'in_progress']];
QueueDispatch::record($pdo, $d, 'Session (session_cfo)', 'decision', $cfo, 'CFO');
$t = $task($d);
$ok($t['cleared_at'] === null && $t['stage'] === 'planning' && (string) $t['session'] === '' && (string) $t['done_how'] === '', 'the CFO\'s "changes" after Done reopens it at Planning, nobody holding it');
$ok(str_starts_with((string) $t['done_when'], 'The batch cap holds.') && str_contains((string) $t['done_when'], 'Reopened ') && str_contains((string) $t['done_when'], '(2) cap the max at 109.'), 'its Done when keeps what it had, plus the verdict\'s next steps (the delta): ' . json_encode($t['done_when']));
$ok($recs($d, DecidingPm::REOPENED . '%queue.py pm ' . $d . ' unconfirm%') === 1 && DecidingPm::verdictOf(DecidingPm::REOPENED . 'x') === 'do', 'said on the ticket with its Undo, as a Do verdict');
$runs = [];
$pdo->prepare('UPDATE search_index_state SET v = ? WHERE k = ?')->execute([json_encode(['at' => time() - 4000, 'out_at' => time() - 3990, 'sig' => 'x']), DecidingPm::RUN_STATE]);
$ok(in_array($d, DecidingPm::work($pdo)['ids'], true), 'it is in the PM\'s work again (its earlier delivery doesn\'t count after the reopen)');
QueueDispatch::record($pdo, $d, 'Session (session_cfo)', 'decision', $cfo, 'CFO');
$ok($recs($d, DecidingPm::REOPENED . '%') === 1, 'the same verdict again: no second reopen');
$open = $mk('An open ticket', ['stage' => 'building']);
QueueDispatch::record($pdo, $open, 'Session (session_cfo)', 'decision', $cfo, 'CFO');
$ok($task($open)['stage'] === 'building' && $recs($open, DecidingPm::REOPENED . '%') === 0, 'an open ticket\'s "changes" is its own flow\'s: not reopened');
$u = DecidingPm::flip($pdo, 'unconfirm:' . $d, 'tester');
$t = $task($d);
$ok($t['cleared_at'] !== null && $t['stage'] === 'confirmation' && (string) $t['done_how'] === (string) $before['done_how'] && (string) $t['done_when'] === 'The batch cap holds.', 'Undo (queue.py pm ' . $d . ' unconfirm): Done again as it was, its Done when as it was (' . $u . ')');
$ok(!in_array($d, DecidingPm::work($pdo)['ids'], true), 'and out of the PM\'s work');
$ok(str_contains(DecidingPm::flip($pdo, 'reopen:' . $d, 'tester'), 'wasn\'t reopened'), 'queue.py pm <id> reopen on the verdict that already reopened it once: refused with why');
// a verdict recorded before this was live (#2033's move 14094): queue.py pm <id> reopen
$e = $mk('Done before 3g was live', ['goal' => 'g', 'done_when' => 'dw', 'stage' => 'confirmation']);
$pdo->prepare("UPDATE control_gauge_tasks SET cleared_at = UTC_TIMESTAMP() WHERE id = ?")->execute([$e]);
$pdo->prepare("INSERT INTO control_ticket_sessions (task_id, at, session, role, kind, body) VALUES (?, UTC_TIMESTAMP(), 'Session (session_cfo)', 'CFO', 'decision', ?)")->execute([$e, $cfo]);
$ok($task($e)['cleared_at'] !== null, 'a verdict written straight to the table (before 3g): nothing yet');
GaugeTasks::fromGit($pdo, json_encode(['moves' => [['n' => 2, 'session' => 'Builder (session_test)', 'id' => $e, 'deciding_pm' => 'reopen:' . $e]]]));
$ok($task($e)['cleared_at'] === null && $task($e)['stage'] === 'planning', 'queue.py pm ' . $e . ' reopen: reopened on its newest Tier 4 "changes" verdict');
$ok(str_contains(DecidingPm::flip($pdo, 'reopen:' . $old, 'tester'), 'no Tier 4 "changes" verdict'), 'a ticket with no such verdict: said so');

// ---- a ticket moved back to an open stage after its release's Live is new work: the backstop never pulls it to Confirmation on that release
$h = fn (int $s) => gmdate('Y-m-d H:i:s', time() - $s);
$pdo->prepare("INSERT INTO site_releases (id, state, zip_name, live_at) VALUES (634, 'live', 'pm-always-on-2035-r3f.zip', ?)")->execute([$h(2400)]);
$g = $mk('Shipped, then new work on it (#2035 r3f then r3g)', ['stage' => 'confirmation', 'stage_at' => $h(2300), 'rel' => 'pm-always-on-2035-r3f.zip', 'done_when' => 'dw']);
$pdo->prepare("INSERT INTO control_ticket_sessions (task_id, at, session, role, kind, body) VALUES (?, ?, 'system · ReleaseWatch', 'release-watch', 'outcome', 'Release #634 (pm-always-on-2035-r3f.zip) synced and byte-checked by the site (x): this task can close.')")->execute([$g, $h(2300)]);
$pdo->prepare("INSERT INTO site_release_settings (k, v) VALUES ('wqticket:634', ?)")->execute([(string) $g]);
GaugeTasks::move($pdo, $g, 'building', 'Session (session_b)', 'release 3g is new work on it');
$pdo->prepare("UPDATE control_gauge_tasks SET session = 'Session (session_b)' WHERE id = ?")->execute([$g]);
$ok(DecidingPm::liveVerify($pdo, $g) === '' && $task($g)['stage'] === 'building' && str_contains((string) $task($g)['session'], 'session_b'), 'moved back to Building since its Live: not pulled to Confirmation, its builder kept (#2035 at ~00:38 UTC)');
$ok(DecidingPm::liveVerifies($pdo) === [] && $task($g)['stage'] === 'building', 'and the drain\'s backstop leaves it too');

echo "\n" . ($n - $f) . '/' . $n . " passed\n";
$pdo->exec('DROP DATABASE dpm3g_test');
exit($f ? 1 : 0);
