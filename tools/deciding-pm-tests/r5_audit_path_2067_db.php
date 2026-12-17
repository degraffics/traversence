<?php
// tools/deciding-pm-tests/r5_audit_path_2067_db.php — #2067 r5, the audit path, on a real MariaDB: the live app with this build's DecidingPm over it.
//   php r5_audit_path_2067_db.php <app folder: the live sync-app with the build's app/ copied over it>   (DB_HOST, DB_USERNAME, DB_PASSWORD)
// An open Audit ticket that needs a Work decision (a release stopped by its check: #684) is the PM's triage work, so its plan step opens its
// Work ticket (queue.py open-work, r2g). Never: the daily audit's own (audit_key: its second look settles it), one the PM already planned or
// triaged, one with a Work ticket under it, one a session holds, one with a question waiting, a cleared one.
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/');
if (!is_file("$app/lib/DecidingPm.php")) { fwrite(STDERR, "usage: php r5_audit_path_2067_db.php <app folder>\n"); exit(2); }
foreach (['UsageMeter', 'AuditClock', 'Database', 'ControlLog', 'GaugeTasks', 'QueueTruth', 'QueueReview', 'QueueDispatch', 'TeamRunner', 'Switches', 'TaskCall', 'DecidingPm', 'SearchIndex', 'DesignGate', 'FlowGuard', 'Dispatcher', 'PmCommand'] as $c) require_once "$app/lib/$c.php";
$f = 0; $n = 0; $ok = function (bool $b, string $w) use (&$f, &$n) { $n++; echo ($b ? '  ok  ' : 'FAIL  ') . $w . "\n"; if (!$b) $f++; };
$pdo = new PDO('mysql:host=' . (getenv('DB_HOST') ?: 'localhost') . ';charset=utf8mb4', getenv('DB_USERNAME') ?: 't', getenv('DB_PASSWORD') ?: 't', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('DROP DATABASE IF EXISTS r5a2067_test'); $pdo->exec('CREATE DATABASE r5a2067_test CHARACTER SET utf8mb4'); $pdo->exec('USE r5a2067_test');
GaugeTasks::ensure($pdo); ControlLog::ensure($pdo); DesignGate::ensure($pdo);
$have = array_column($pdo->query('SHOW COLUMNS FROM control_gauge_tasks')->fetchAll(PDO::FETCH_ASSOC), 'Field');
foreach (['due_on' => 'DATE NULL', 'build_brief' => 'TEXT NULL', 'owner_at' => 'DATETIME NULL', 'session_at' => 'DATETIME NULL', 'level_at' => 'DATETIME NULL'] as $c => $d) if (!in_array($c, $have, true)) $pdo->exec("ALTER TABLE control_gauge_tasks ADD COLUMN $c $d");
QueueDispatch::ensure($pdo); QueueDispatch::ensureRecords($pdo); QueueTruth::ensure($pdo); QueueReview::ensure($pdo); TeamRunner::ensure($pdo);
$mk = function (string $what, array $set) use ($pdo): int { $id = GaugeTasks::add($pdo, 'area:records', $what, 'asked', '', 'tester', 1);
    $k = array_keys($set); $pdo->prepare('UPDATE control_gauge_tasks SET ' . implode(', ', array_map(fn ($c) => "$c = ?", $k)) . ' WHERE id = ?')->execute([...array_values($set), $id]); return $id; };
$audit = ['ticket' => 'audit', 'stage' => 'found', 'session' => ''];
$a1 = $mk('Release #481 was stopped by the before-and-after check', $audit);
$a2 = $mk('The daily audit: a page lost its heading', $audit + ['audit_key' => 'h1:/x']);
$a3 = $mk('Planned already', $audit); QueueDispatch::record($pdo, $a3, 'Project Manager (pm-run 1)', 'decision', DecidingPm::PLAN . 'planned — opened its Work ticket', 'project-manager');
$a4 = $mk('Has its Work ticket', $audit); $pdo->prepare('UPDATE control_gauge_tasks SET parent_id = ? WHERE id = ?')->execute([$a4, $mk('Fix: it', ['ticket' => 'work', 'stage' => 'planning'])]);
$a5 = $mk('A session holds it', ['session' => 'Builder (session_x)'] + $audit);
$a6 = $mk('A question waits', $audit); QueueDispatch::record($pdo, $a6, 'Project Manager (pm-run 1)', 'question', 'Who decides?', 'project-manager');
$a7 = $mk('Cleared', $audit); $pdo->prepare('UPDATE control_gauge_tasks SET cleared_at = UTC_TIMESTAMP() WHERE id = ?')->execute([$a7]);
$a8 = $mk('Confirmed, no Work ticket yet', ['stage' => 'confirmed'] + $audit);
$w1 = $mk('A Work ticket', ['ticket' => 'work', 'stage' => 'planning', 'session' => '']);
$got = DecidingPm::auditWork($pdo);
$ok($got === [$a1, $a8], 'auditWork: only the open Audit tickets needing a Work decision (' . json_encode($got) . ', want ' . json_encode([$a1, $a8]) . ')');
$w = DecidingPm::work($pdo);
$ok($w['mode'] === 'triage' && in_array($a1, $w['ids'], true) && in_array($a8, $w['ids'], true) && in_array($w1, $w['ids'], true), 'work(): triage mode carries the Audit tickets and the Work ticket (' . json_encode($w['ids'] ?? []) . ')');
$ok(!array_intersect([$a2, $a3, $a4, $a5, $a6, $a7], $w['ids']), 'work(): the daily audit\'s own, planned, parented, held, asking and cleared ones are not in it');
QueueDispatch::record($pdo, $a1, 'Project Manager (pm-run 2)', 'decision', DecidingPm::PLAN . 'planned — opened #9', 'project-manager');
$ok(!in_array($a1, DecidingPm::auditWork($pdo), true), 'recovery: once its plan record is written it is not planned again (no loop)');
$sig = DecidingPm::work($pdo)['sig']; $ok($sig !== '' && $sig === DecidingPm::work($pdo)['sig'], 'work(): its signature is stable between reads');
$pdo->exec('DROP DATABASE r5a2067_test');
echo $f ? "FAILED $f of $n\n" : "all $n passed\n"; exit($f ? 1 : 0);
