<?php
// tools/queue-tests/live-never-closes-2067.php — #2067 (r2e, #2061's replacement) on a real MariaDB: a Live event never closes a ticket.
// #2061 closed at 04:05 UTC on r2d's Live and byte check (release #650): its release.json's "more": true was dropped (Releases::take kept
// only a string), so advance() took r2d as the last part, and its confirmed steps stood in for a verify of its Done when. Now only a
// passing verify of the Done when closes a ticket; Live moves it to Confirmation at most.
//   php live-never-closes-2067.php <app folder: the live sync-app with the build's app/ copied over it>   (DB_HOST, DB_USERNAME, DB_PASSWORD)
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/');
if (!is_file("$app/lib/GaugeTasks.php")) { fwrite(STDERR, "usage: php live-never-closes-2067.php <app folder>\n"); exit(2); }
foreach (['Database', 'ControlLog', 'GaugeTasks', 'QueueTruth', 'QueueDispatch', 'PmCommand', 'TaskCall'] as $c) require_once "$app/lib/$c.php";
$f = 0; $n = 0; $ok = function (bool $b, string $w) use (&$f, &$n) { $n++; echo ($b ? '  ok  ' : 'FAIL  ') . $w . "\n"; if (!$b) $f++; };
$pdo = new PDO('mysql:host=' . (getenv('DB_HOST') ?: 'localhost') . ';charset=utf8mb4', getenv('DB_USERNAME') ?: 't', getenv('DB_PASSWORD') ?: 't', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('DROP DATABASE IF EXISTS lnc_2067'); $pdo->exec('CREATE DATABASE lnc_2067 CHARACTER SET utf8mb4'); $pdo->exec('USE lnc_2067');
GaugeTasks::ensure($pdo); ControlLog::ensure($pdo);
$have = array_column($pdo->query('SHOW COLUMNS FROM control_gauge_tasks')->fetchAll(PDO::FETCH_ASSOC), 'Field');
if (!in_array('due_on', $have, true)) $pdo->exec('ALTER TABLE control_gauge_tasks ADD COLUMN due_on DATE NULL');
QueueDispatch::ensure($pdo); QueueDispatch::ensureRecords($pdo); QueueTruth::ensure($pdo);
$pdo->exec("CREATE TABLE IF NOT EXISTS site_releases (id INT AUTO_INCREMENT PRIMARY KEY, zip_name VARCHAR(190) NOT NULL DEFAULT '', state VARCHAR(20) NOT NULL DEFAULT '', live_at DATETIME NULL, log MEDIUMTEXT NULL)");
$pdo->exec('CREATE TABLE IF NOT EXISTS site_release_settings (k VARCHAR(40) NOT NULL PRIMARY KEY, v TEXT NOT NULL)');
TaskCall::$sender = fn () => ''; TaskCall::$claims = fn () => [];
$t = fn (int $id) => GaugeTasks::task($pdo, $id);
$mk = function (string $what, string $zip) use ($pdo): int {
    $id = GaugeTasks::add($pdo, 'area:control-board', $what, 'asked', '', 'tester', 1);
    $pdo->prepare("UPDATE control_gauge_tasks SET ticket = 'work', stage = 'building', stage_at = UTC_TIMESTAMP() - INTERVAL 2 HOUR, rel = ?, done_when = 'the rescue counter reads 5; every stop is a brief or a watched condition', owner = 'system · Builder' WHERE id = ?")->execute([$zip, $id]);
    return $id;
};
// #2061: r2d named, its "more" lost; live, byte-checked, every step confirmed, no verify pass
$pdo->exec("INSERT INTO site_releases (zip_name, state, live_at) VALUES ('wq2061-r2d.zip', 'live', UTC_TIMESTAMP() - INTERVAL 5 MINUTE)");
$a = $mk('The deciding PM proven (#2061)', 'wq2061-r2d.zip');
GaugeTasks::stepAdd($pdo, $a, 'the counter', 'read it', 'it reads', 'tester');
$pdo->exec("UPDATE control_gauge_task_steps SET done_at = UTC_TIMESTAMP() WHERE task_id = $a");
QueueDispatch::record($pdo, $a, 'system · releases', 'outcome', 'Release #650 synced and byte-checked by the site (both files match).', 'system');
GaugeTasks::queue($pdo); GaugeTasks::advanceOne($pdo, $a);
$pdo->exec("UPDATE control_gauge_tasks SET session = '' WHERE id = $a");   // its verify call ended (or never ran): nobody holds it
GaugeTasks::advanceOne($pdo, $a);
$ok($t($a)['cleared_at'] === null, '#2061: Live, byte-checked and every step confirmed, with no verify pass: still open (it closed at 04:05)');
$ok((string) $t($a)['stage'] === 'confirmation', '#2061: Live takes it to Confirmation at most');
// its verify passes: closed
$pdo->prepare("INSERT INTO control_ticket_sessions (task_id, at, session, role, kind, body) VALUES (?, UTC_TIMESTAMP() + INTERVAL 1 SECOND, 'system · PM', 'project-manager', 'decision', 'Called a task session (verify, call 2061-1): repository_dispatch pm-task')")->execute([$a]);
$pdo->prepare("INSERT INTO control_ticket_sessions (task_id, at, session, role, kind, body) VALUES (?, UTC_TIMESTAMP() + INTERVAL 2 SECOND, 'PM task call (2061-1)', 'verifier', 'outcome', 'Task call 2061-1: done · every Done when item seen on live')")->execute([$a]);
$pdo->exec("UPDATE control_gauge_tasks SET session = '' WHERE id = $a");
GaugeTasks::advanceOne($pdo, $a);
$ok($t($a)['cleared_at'] !== null, '#2061: its verify of the whole Done when passed: Done');
// a ticket with no stage and a live release: never Done on Live alone while its Done when is unproven
$pdo->exec("INSERT INTO site_releases (zip_name, state, live_at) VALUES ('nostage.zip', 'live', UTC_TIMESTAMP() - INTERVAL 5 MINUTE)");
$b = $mk('No stage', 'nostage.zip'); $pdo->exec("UPDATE control_gauge_tasks SET stage = '' WHERE id = $b");
GaugeTasks::advanceOne($pdo, $b);
$ok($t($b)['cleared_at'] === null, 'a ticket with no stage: Live alone never closes it while its Done when is unproven');
echo ($f ? "\n$f of $n FAILED\n" : "\nAll $n passed\n");
$pdo->exec('DROP DATABASE IF EXISTS lnc_2067');
exit($f ? 1 : 0);
