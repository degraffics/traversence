<?php
// tools/deciding-pm-tests/deciding_pm_r3d_db.php — ticket #2035 release 3d on a real MariaDB: the live app with this build's files over it.
//   php deciding_pm_r3d_db.php <app folder: the live sync-app with the build's app/ copied over it>   (DB_HOST, DB_USERNAME, DB_PASSWORD)
// Item 0 of 3d (the CEO's brief, 2026-12-16): Confirmation goes by records, not by stage. A ticket with a live, byte-checked release of
// its own and a passing verifier record is closed to Done whatever stage it was left in: #113 (release #617 live, its verifier's
// "Verify: pass: release #617's 4 files…", move 14045, lower case) sat at Planning. A verifier's "waits on: X" is a condition at any
// open stage (#747, #748), never a close and never a stall; the PM's Done agrees with #186's rule (QueueTruth::DONE_VERIFIED).
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/');
if (!is_file("$app/lib/DecidingPm.php")) { fwrite(STDERR, "usage: php deciding_pm_r3d_db.php <app folder>\n"); exit(2); }
foreach (['UsageMeter', 'AuditClock', 'Database', 'ControlLog', 'GaugeTasks', 'QueueTruth', 'QueueReview', 'QueueDispatch', 'TeamRunner', 'Switches', 'TaskCall', 'DecidingPm', 'SearchIndex'] as $c) require_once "$app/lib/$c.php";
$pdo = new PDO('mysql:host=' . (getenv('DB_HOST') ?: 'localhost') . ';charset=utf8mb4', getenv('DB_USERNAME') ?: 't', getenv('DB_PASSWORD') ?: 't', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('DROP DATABASE IF EXISTS dpm3d_test'); $pdo->exec('CREATE DATABASE dpm3d_test CHARACTER SET utf8mb4'); $pdo->exec('USE dpm3d_test');
$f = 0; $n = 0; $ok = function (bool $b, string $w) use (&$f, &$n) { $n++; echo ($b ? '  ok  ' : 'FAIL  ') . $w . "\n"; if (!$b) $f++; };
GaugeTasks::ensure($pdo); ControlLog::ensure($pdo);
$have = array_column($pdo->query('SHOW COLUMNS FROM control_gauge_tasks')->fetchAll(PDO::FETCH_ASSOC), 'Field');
if (!in_array('due_on', $have, true)) $pdo->exec('ALTER TABLE control_gauge_tasks ADD COLUMN due_on DATE NULL');
if (!in_array('build_brief', $have, true)) $pdo->exec('ALTER TABLE control_gauge_tasks ADD COLUMN build_brief TEXT NULL');
QueueDispatch::ensure($pdo); QueueDispatch::ensureRecords($pdo); QueueTruth::ensure($pdo); QueueReview::ensure($pdo); TeamRunner::ensure($pdo);
$pdo->exec("CREATE TABLE IF NOT EXISTS ai_batches (id INT AUTO_INCREMENT PRIMARY KEY, ticket INT, status VARCHAR(12), created_at DATETIME)");
$pdo->exec("CREATE TABLE IF NOT EXISTS feature_switches (switch_key VARCHAR(64) NOT NULL PRIMARY KEY, state VARCHAR(8) NOT NULL DEFAULT 'off', share_pct TINYINT UNSIGNED NOT NULL DEFAULT 0, killed TINYINT(1) NOT NULL DEFAULT 0, note VARCHAR(255) NOT NULL DEFAULT '', updated_by INT NULL, updated_at DATETIME NULL)");
$pdo->exec("CREATE TABLE IF NOT EXISTS search_index_state (k VARCHAR(64) NOT NULL PRIMARY KEY, v MEDIUMTEXT NULL, updated_at DATETIME NULL)");
$pdo->exec('CREATE TABLE IF NOT EXISTS site_release_settings (k VARCHAR(40) NOT NULL PRIMARY KEY, v TEXT NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
$pdo->exec("CREATE TABLE IF NOT EXISTS site_releases (id INT NOT NULL PRIMARY KEY, state VARCHAR(20) NOT NULL DEFAULT 'staged', zip_name VARCHAR(190) NOT NULL DEFAULT '')");
$mk = fn (string $what, array $set = []) => (function () use ($pdo, $what, $set) { $id = GaugeTasks::add($pdo, 'area:records', $what, 'asked', '', 'tester', 1);
    if ($set) { $k = array_keys($set); $pdo->prepare('UPDATE control_gauge_tasks SET ' . implode(', ', array_map(fn ($c) => "$c = ?", $k)) . ' WHERE id = ?')->execute([...array_values($set), $id]); } return $id; })();
$recs = function (int $id, string $like) use ($pdo): int { $st = $pdo->prepare('SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = ? AND body LIKE ?'); $st->execute([$id, $like]); return (int) $st->fetchColumn(); };
$task = fn (int $id) => GaugeTasks::task($pdo, $id);
$verifier = fn (int $id, string $body) => QueueDispatch::record($pdo, $id, 'Verifier (session_01CXLi5kYMWLhGCVVeBgeo8t)', 'result', $body, 'verifier');
$byte = fn (int $id, int $rid) => QueueDispatch::record($pdo, $id, 'system · ReleaseWatch', 'outcome', 'Release #' . $rid . ' synced and byte-checked by the site (https://github.com/x/y/commit/abc): this task can close.', 'release-watch');

$pdo->exec("ALTER TABLE control_gauge_tasks AUTO_INCREMENT = 2035"); $t2035 = $mk('The PM rebuilt as one deciding agent');
Switches::set($pdo, 'pm_task_calls', 'on', 0, false, 'on', 7);
GaugeTasks::fromGit($pdo, json_encode(['moves' => [['n' => 1, 'session' => 'Builder (session_test)', 'id' => 2035, 'deciding_pm' => 'on']]]));
$ok($t2035 === 2035 && DecidingPm::on($pdo) && !TaskCall::on($pdo), 'the deciding PM is on, the stage dispatch off');

$pdo->exec("INSERT INTO site_releases (id, state, zip_name) VALUES (617, 'live', 'legal-texts-113b.zip'), (614, 'withdrawn', 'legal-texts-113.zip'), (625, 'live', 'public-lock-748.zip'), (630, 'staged', 'not-yet-2035.zip'), (631, 'live', 'other-ticket.zip')");
$plan = ['stage' => 'planning', 'stage_at' => gmdate('Y-m-d H:i:s', time() - 3600 * 5), 'session' => 'Builder (session_01CXLi5i7AdHcaWkcjawFdV3)', 'session_at' => gmdate('Y-m-d H:i:s', time() - 3600 * 5)];
$v113 = "Verify: pass: release #617's 4 files are in Sync 902971e (LegalTexts.php, legal-seed.php, legal-editor.php byte-identical; faq.md since replaced by #625, #113's entries still present). Ticket stage reads planning, not confirmation.";

// ---- pure-ish: the release read by records
$ok(DecidingPm::liveRelease($pdo, ['rel' => ''], $v113) === ['rid' => 617, 'zip' => 'legal-texts-113b.zip'], 'liveRelease: "release #617" in lower case is read (move 14045)');
$ok(DecidingPm::liveRelease($pdo, ['rel' => 'legal-texts-113b.zip'], '') === ['rid' => 617, 'zip' => 'legal-texts-113b.zip'], 'liveRelease: its named zip, Live');
$ok(DecidingPm::liveRelease($pdo, ['rel' => 'legal-texts-113.zip'], $v113)['rid'] === 617, 'liveRelease: its named zip withdrawn, the release its verifier names');
$ok(DecidingPm::liveRelease($pdo, ['rel' => 'not-yet-2035.zip'], 'Verify: pass.') === null, 'liveRelease: a named zip not Live and nothing else on record: none');

// ---- #113: Planning, its own release live and byte-checked, its verifier passed (lower case): Done
$a = $mk('The legal texts published for launch', $plan + ['rel' => 'legal-texts-113b.zip']);
$byte($a, 617);
$ok($task($a)['cleared_at'] === null, '#113\'s case: a byte check alone closes nothing');
$verifier($a, $v113);
$t = $task($a);
$ok($t['cleared_at'] !== null && $t['stage'] === 'confirmation' && str_contains((string) $t['done_how'], 'legal-texts-113b.zip is live and byte-checked'), '#113\'s case: at Planning, its verifier\'s pass closes it to Done on its own event (' . $t['done_how'] . ')');
$ok(preg_match(QueueTruth::DONE_VERIFIED, (string) $t['done_how']) === 1, 'its Done reads as verified by #186\'s rule (QueueTruth::DONE_VERIFIED): the two agree');
$ok(QueueTruth::stageTruth(['id' => $a, 'stage' => 'confirmation', 'rel' => 'legal-texts-113b.zip'], ['live' => true])['why'] === '', '#186\'s stageTruth: Confirmation with its release Live is true to its records');
GaugeTasks::fromGit($pdo, json_encode(['moves' => [['n' => 3, 'session' => 'CEO (session_test)', 'id' => $a, 'deciding_pm' => 'unconfirm:' . $a]]]));
$t = $task($a);
$ok($t['cleared_at'] === null && $t['stage'] === 'planning', 'the Undo reopens it where it stood (Planning)');
$ok(DecidingPm::confirm($pdo) === [] && $task($a)['cleared_at'] === null, 'the drain never closes it again on the same verifier record');

// ---- found by its release.json alone (no rel, the verifier names no release)
$b = $mk('Shipped, named only by its release.json', $plan);
$pdo->prepare('REPLACE INTO site_release_settings (k, v) VALUES (?, ?)')->execute(['wqticket:625', (string) $b]);
$byte($b, 625);
$verifier($b, 'Verify: pass. The public lock\'s parts read right on live.');
$ok($task($b)['cleared_at'] !== null && str_contains((string) $task($b)['done_how'], 'public-lock-748.zip'), 'no rel and no release in the verify: its own Live release found from its release.json (wqticket)');

// ---- never by a release that isn't its own, or isn't Live, or not byte-checked
$c = $mk('Verifier names someone else\'s release', $plan);
$byte($c, 631);
$verifier($c, 'Verify: pass. Release #631 is live.');
$ok($task($c)['cleared_at'] === null, 'a live release that isn\'t its own closes nothing');
$d = $mk('Its release still on staging', ['stage' => 'implementation', 'stage_at' => gmdate('Y-m-d H:i:s', time() - 3600 * 5), 'rel' => 'not-yet-2035.zip']);
$verifier($d, 'Verify: pass. Release #630 reads right on staging.');
$ok($task($d)['cleared_at'] === null, 'its release not Live: not closed (#186: Confirmation only with a live release)');
$e = $mk('Live, not byte-checked yet', $plan);
$pdo->exec("INSERT INTO site_releases (id, state, zip_name) VALUES (632, 'live', 'unchecked-r3d.zip')");
$pdo->prepare('UPDATE control_gauge_tasks SET rel = ? WHERE id = ?')->execute(['unchecked-r3d.zip', $e]);
$verifier($e, 'Verify: pass. release #632 Live.');
$ok($task($e)['cleared_at'] === null, 'Live but no byte check: not closed yet');
$byte($e, 632);
$ok($task($e)['cleared_at'] !== null, 'the byte check\'s own event closes it');
$f2 = $mk('Moved since its verify', $plan + ['rel' => 'legal-texts-113b.zip']);
$verifier($f2, $v113);
$pdo->prepare('UPDATE control_gauge_tasks SET cleared_at = NULL, stage = ?, stage_at = ? WHERE id = ?')->execute(['building', gmdate('Y-m-d H:i:s', time() + 60), $f2]);
$ok(DecidingPm::confirmOne($pdo, $f2) === '' && $task($f2)['cleared_at'] === null, 'a stage set after its verify: that verify isn\'t of where it stands');

// ---- a "waits on" verifier record is a condition at any open stage, never a close, never a stall (#747, #748)
$g = $mk('Search part 1, waiting on the lock', ['stage' => 'building', 'stage_at' => gmdate('Y-m-d H:i:s', time() - 86400 * 2), 'rel' => 'public-lock-748.zip']);
$byte($g, 625);
$verifier($g, 'Verify: waits on: Jason pressing "Release the public lock" (verified so far). Release #625 Live.');
$t = $task($g);
$ok($t['cleared_at'] === null && DecidingPm::condition($pdo, $t) === 'Jason pressing "Release the public lock"', 'at Building: a verify waiting on an event is its condition (condition() was Confirmation-only)');
$ok($recs($g, DecidingPm::CONDITION . '%A condition, not a stall.') === 1, 'the condition is said on the ticket once');
$ok(TeamRunner::stallFor($pdo, $t) === null, 'TeamRunner::stallFor: never a stall while on its condition');
$verifier($g, 'Verify: pass. The lock is released; Release #625 reads right.');
$ok($task($g)['cleared_at'] !== null && DecidingPm::condition($pdo, $task($g)) === '', 'the event happened and its verify passed: closed, the condition gone');
$h = $mk('Planning, waits, no release of its own', $plan);
$verifier($h, 'Verify: waits on: a real usage hold.');
$ok(DecidingPm::condition($pdo, $task($h)) === 'a real usage hold' && $task($h)['cleared_at'] === null, 'a wait with no live release yet: still its condition, never a close');

echo $f ? "$f of $n failed\n" : "all $n passed\n";
$pdo->exec('DROP DATABASE dpm3d_test');
exit($f ? 1 : 0);
