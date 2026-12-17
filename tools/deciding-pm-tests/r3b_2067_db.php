<?php
// tools/deciding-pm-tests/r3b_2067_db.php — ticket #2067 r3b on a real MariaDB: the live app with this build's files over it.
//   php r3b_2067_db.php <app folder: the live sync-app with the build's app/ copied over it>   (DB_HOST, DB_USERNAME, DB_PASSWORD)
// The Releases.php part of the CEO's brief for r3 (r3_2067_db.php has the rest), sent once #193's PM run's claim on Releases.php ends:
//   (4) the builder's own review never counts (the blueprint: "The builder never checks its own work"; the CEO's gap, move 16669);
//   (5) an unchanged re-send of a withdrawn release is checked again, never "already release #N" (#2090's report-2090-4, release #690, move 16687).
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/');
if (!is_file("$app/lib/DecidingPm.php")) { fwrite(STDERR, "usage: php r3b_2067_db.php <app folder>\n"); exit(2); }
foreach (['UsageMeter', 'AuditClock', 'Database', 'ControlLog', 'GaugeTasks', 'QueueTruth', 'QueueReview', 'QueueDispatch', 'TeamRunner', 'Switches', 'TaskCall', 'DecidingPm', 'SearchIndex', 'DesignGate', 'FlowGuard', 'Dispatcher', 'PmCommand', 'Releases'] as $c) require_once "$app/lib/$c.php";
$f = 0; $n = 0; $ok = function (bool $b, string $w) use (&$f, &$n) { $n++; echo ($b ? '  ok  ' : 'FAIL  ') . $w . "\n"; if (!$b) $f++; };
$has = fn (string $c, string $m) => method_exists($c, $m);

// ---- a real database
$pdo = new PDO('mysql:host=' . (getenv('DB_HOST') ?: 'localhost') . ';charset=utf8mb4', getenv('DB_USERNAME') ?: 't', getenv('DB_PASSWORD') ?: 't', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('DROP DATABASE IF EXISTS r3b_2067_test'); $pdo->exec('CREATE DATABASE r3b_2067_test CHARACTER SET utf8mb4'); $pdo->exec('USE r3b_2067_test');
GaugeTasks::ensure($pdo); ControlLog::ensure($pdo); DesignGate::ensure($pdo);
$have = array_column($pdo->query('SHOW COLUMNS FROM control_gauge_tasks')->fetchAll(PDO::FETCH_ASSOC), 'Field');
if (!in_array('due_on', $have, true)) $pdo->exec('ALTER TABLE control_gauge_tasks ADD COLUMN due_on DATE NULL');
if (!in_array('build_brief', $have, true)) $pdo->exec('ALTER TABLE control_gauge_tasks ADD COLUMN build_brief TEXT NULL');
QueueDispatch::ensure($pdo); QueueDispatch::ensureRecords($pdo); QueueTruth::ensure($pdo); QueueReview::ensure($pdo); TeamRunner::ensure($pdo); Releases::ensure($pdo);
$pdo->exec("CREATE TABLE IF NOT EXISTS ai_batches (id INT AUTO_INCREMENT PRIMARY KEY, ticket INT, status VARCHAR(12), created_at DATETIME)");
$pdo->exec("CREATE TABLE IF NOT EXISTS feature_switches (switch_key VARCHAR(64) NOT NULL PRIMARY KEY, state VARCHAR(8) NOT NULL DEFAULT 'off', share_pct TINYINT UNSIGNED NOT NULL DEFAULT 0, killed TINYINT(1) NOT NULL DEFAULT 0, note VARCHAR(255) NOT NULL DEFAULT '', updated_at DATETIME NULL, updated_by INT NULL)");
$pdo->exec("CREATE TABLE IF NOT EXISTS search_index_state (k VARCHAR(64) NOT NULL PRIMARY KEY, v MEDIUMTEXT NULL, updated_at DATETIME NULL)");
$pdo->exec('CREATE TABLE IF NOT EXISTS site_release_settings (k VARCHAR(40) NOT NULL PRIMARY KEY, v TEXT NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
$mk = fn (string $what, array $set = []) => (function () use ($pdo, $what, $set) { $id = GaugeTasks::add($pdo, 'area:records', $what, 'asked', '', 'tester', 1);
    GaugeTasks::stepAdd($pdo, $id, 'its Done when on live', 'the verifier reads it', 'a verify that passes', 'tester');
    $set += ['ticket' => 'work', 'stage' => 'planning', 'session' => ''];
    $k = array_keys($set); $pdo->prepare('UPDATE control_gauge_tasks SET ' . implode(', ', array_map(fn ($c) => "$c = ?", $k)) . ' WHERE id = ?')->execute([...array_values($set), $id]); return $id; })();
$recs = function (int $id, string $like) use ($pdo): int { $st = $pdo->prepare('SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = ? AND body LIKE ?'); $st->execute([$id, $like]); return (int) $st->fetchColumn(); };
$task = fn (int $id) => GaugeTasks::task($pdo, $id);
$asks = []; $runs = [['id' => 4999000001, 'status' => 'in_progress']]; $sent = [];
AuditClock::$askFor = function (string $e, array $p) use (&$asks) { $asks[] = [$e, $p]; return ''; };
AuditClock::$runsFor = function (string $file) use (&$runs) { return $runs; };
TaskCall::$sender = function (string $ev, array $p) use (&$sent) { $sent[] = $p; return ''; }; TaskCall::$claims = fn () => [];
DecidingPm::$claimsJson = '{"claims":[]}';
$pm = function () use (&$asks) { return array_values(array_filter($asks, fn ($a) => $a[0] === 'pm-run')); };
$pdo->exec("ALTER TABLE control_gauge_tasks AUTO_INCREMENT = 2035"); $mk('The PM rebuilt as one deciding agent', ['stage' => 'building']);
Switches::set($pdo, 'pm_task_calls', 'on', 0, false, 'on', 7);
GaugeTasks::fromGit($pdo, json_encode(['moves' => [['n' => 1, 'session' => 'Builder (session_test)', 'id' => 2035, 'deciding_pm' => 'on']]]));
if (defined('DecidingPm::PAR_STATE')) SearchIndex::setState($pdo, DecidingPm::PAR_STATE, '{"n":1}');
$ok(DecidingPm::on($pdo) && !TaskCall::on($pdo), 'setup: the deciding PM is on, the stage dispatch off');

// ---- (4) the builder's own review
$t4 = $mk('Parallel PM runs', ['stage' => 'implementation', 'session' => 'Builder (session_01HOLDER1)']);
GaugeTasks::fromGit($pdo, json_encode(['moves' => [['n' => 30, 'session' => 'Builder (session_01HOLDER1)', 'id' => $t4, 'release' => 'parallel-pm-752.zip']]]));
$pdo->prepare("UPDATE control_gauge_tasks SET stage = 'implementation', session = 'Builder (session_01HOLDER1)' WHERE id = ?")->execute([$t4]);
$pdo->exec("INSERT INTO site_releases (id, title, zip_name, state, created_at, updated_at) VALUES (682, 'parallel-pm-752', 'parallel-pm-752.zip', 'staged', NOW(), NOW())");
$exec = (string) Releases::agentReviews($pdo, 682, $t4, '', [])['who'];   // the executive its ticket's lane names
QueueDispatch::record($pdo, $t4, $exec . ' (session_01HOLDER1)', 'decision', 'Tier 4 review of release #682: pass — Prior Ruling Check: 0183 §5', $exec);
$rv = Releases::agentReviews($pdo, 682, $t4, '', []);
$ok(!$rv['exec'], 'a session never reviews its own release: the builder\'s "pass" (as the ' . $exec . ') does not count');
QueueDispatch::record($pdo, $t4, 'PM task call (' . $t4 . '-261217131500)', 'decision', 'Tier 4 review of release #682: pass — Prior Ruling Check: 0183 §5', $exec);
$ok(Releases::agentReviews($pdo, 682, $t4, '', [])['exec'] === true, 'the review call\'s own "pass" counts');

// ---- (5) a withdrawn release's unchanged re-send is checked again
$pdo->exec("INSERT INTO site_releases (id, title, zip_name, state, created_at, updated_at) VALUES (690, 'report-2090-3', 'report-2090-3.zip', 'withdrawn', NOW(), NOW()), (691, 'live one', 'x.zip', 'live', NOW(), NOW())");
if ($has('Releases', 'recheckOf')) {
    $sha = str_repeat('ab', 20);
    $a1 = Releases::recheckOf($pdo, $sha, 690); $a2 = Releases::recheckOf($pdo, $sha, 690); $a3 = Releases::recheckOf($pdo, $sha, 690);
    $ok(str_contains($a1, 'release #690, which was withdrawn: checked again') && $a2 !== '' && $a3 === '', 'the same build as withdrawn release #690 is checked again (twice at most per build, so it never loops)');
    $ok(Releases::recheckOf($pdo, str_repeat('cd', 20), 691) === '', 'a build whose release stands (live) is still "already release #N"');
} else $ok(false, 'Releases::recheckOf exists (the live copy answers "already release #690" and drops the re-send)');
$src = (string) file_get_contents("$app/lib/Releases.php");
$ok((bool) preg_match('/recheckOf\(\$pdo, \$f\[\'sha\'\], \$had\)[^\n]*\n\s*if \(\$again !== \'\'\) \{ \$had = 0; \}\s*\n\s*if \(\$had\) \{ DocsRepo::takeFromInbox/', $src), 'the inbox read checks a withdrawn release\'s re-send again before "already release #N"');

if (!getenv('KEEP')) $pdo->exec('DROP DATABASE r3b_2067_test');
echo $f ? "$f of $n failed\n" : "all $n passed\n"; exit($f ? 1 : 0);
