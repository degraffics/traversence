<?php
// tools/queue-dispatch-tests/context-guide.php: #200 release 2 (handoffs/session-jobs/plan-200-r2.md) on a real MariaDB, with the live
// app (lib, admin, ui, data) and this build's files over it. No GitHub, no AI, no email leaves (no Founder login on the bench).
//   php context-guide.php <live sync-app> <this build's folder>    (DB_HOST, DB_USERNAME, DB_PASSWORD: a bench login; database sr_test)
// Session silence returns a claim once (not under the threshold, not with a release named, not after a newer record, not twice);
// a hand-off records its spend and the ticket totals it; an incident is one record with its rule, who and evidence, counted per
// rule and per who; ReleaseWatch's incidents are the incident kind; the drain runs the silence check; DesignGate's own approval
// waits for the ADR check and the tests, and comes on their events; Preflight's GitHub tokens: amber within 30 days (one
// constant), red when expired or refused, green beyond; queue.py takes "incident" and the hand-off's spend; live-read has preflight.
declare(strict_types=1);
[$app, $build] = [rtrim($argv[1] ?? '', '/'), rtrim($argv[2] ?? '', '/')];
if (($argv[2] ?? '') === '') $build = dirname($app);   // the zip check passes one folder: the mirror with this build laid over it (app/)
require_once dirname(__DIR__) . '/args_guard.php'; tv_args_guard('php context-guide.php <live sync-app> [<build root>]', ['app' => [$app, 'lib'], 'build' => [$build, 'app']]);   // ticket 405: refuse an empty or unsafe path before any copy
if (!is_file("$app/lib/GaugeTasks.php") || !is_file("$build/app/lib/QueueDispatch.php")) { fwrite(STDERR, "usage: php context-guide.php <live sync-app> [<build folder>]\n"); exit(2); }
$S = sys_get_temp_dir() . '/sr-' . getmypid(); @mkdir("$S/app/storage", 0775, true); @mkdir("$S/website", 0775, true);
foreach (['lib', 'admin', 'ui', 'data', 'scripts'] as $d) if (is_dir("$app/$d")) exec('cp -r ' . escapeshellarg("$app/$d") . ' ' . escapeshellarg("$S/app/$d"));
exec('cp -r ' . escapeshellarg("$build/app") . '/. ' . escapeshellarg("$S/app"));
$root = new PDO('mysql:host=' . (getenv('DB_HOST') ?: 'localhost') . ';charset=utf8mb4', getenv('DB_USERNAME') ?: 't', getenv('DB_PASSWORD') ?: 't', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$root->exec('DROP DATABASE IF EXISTS sr_test'); $root->exec('CREATE DATABASE sr_test CHARACTER SET utf8mb4');
putenv('TV_TEST=1'); putenv('DB_DATABASE=sr_test'); putenv('STAGING=');
foreach (['DB_HOST' => 'localhost', 'DB_USERNAME' => 't', 'DB_PASSWORD' => 't'] as $k => $v) if (!getenv($k)) putenv("$k=$v");
require_once "$S/app/lib/Database.php";
$ok = 0; $bad = 0; $t = function (string $w, bool $p) use (&$ok, &$bad) { $p ? $ok++ : $bad++; echo ($p ? 'ok   ' : 'FAIL ') . "$w\n"; };
$pdo = Database::connection();
foreach (['GaugeTasks', 'QueueDispatch', 'DesignGate', 'AdrCheck', 'ReleaseWatch', 'Preflight', 'FounderMail'] as $c) require_once "$S/app/lib/$c.php";

$id = GaugeTasks::add($pdo, 'area:records', 'Change the /admin/config/preflight page layout, guide', 'a test', 'context-guide.php', 'test', 0, '', 'work');
$inc = fn () => array_values(array_filter(QueueDispatch::records($pdo, $id), fn ($x) => $x['kind'] === 'incident' && $x['rule'] === 'R6'));
// 1. under the guide: no incident
QueueDispatch::record($pdo, $id, 'Session manager (s1)', 'start', 'checking', '', ['context_k' => 150, 'cost_usd' => 4]);
$t('150k is under the 200k guide: no incident', count($inc()) === 0);
// 2. past it, on an ordinary event: one R6 incident naming context and cost
QueueDispatch::record($pdo, $id, 'Session manager (s1)', 'start', 'checking again', '', ['context_k' => 320, 'cost_usd' => 21.5]);
$i = $inc(); $t('320k opens one R6 incident', count($i) === 1);
$t('the incident names the context, guide and cost', $i && str_contains($i[0]['body'], '320k past the 200k guide') && str_contains($i[0]['body'], '$21.50') && $i[0]['who_ref'] === 'Session manager (s1)');
// 3. the same session again: no second incident that day
QueueDispatch::record($pdo, $id, 'Session manager (s1)', 'start', 'still going', '', ['context_k' => 400]);
$t('a repeat from the same session adds none', count($inc()) === 1);
// 4. the hand-off (end record) is never a breach; its spend is recorded
QueueDispatch::record($pdo, $id, 'Session manager (s2)', 'end', 'handed off', '', ['context_k' => 735, 'cost_usd' => 62]);
$t('an end record is the hand-off, not a breach', count($inc()) === 1);
$sp = QueueDispatch::spend($pdo, $id);
$t('spend records cost and peak, flags past the guide', $sp['n'] === 1 && $sp['usd'] === 62.0 && $sp['peak_k'] === 735 && $sp['over'] === true && $sp['guide_k'] === 200);
// 5. a record with no context checks nothing; another session breaches on its own
QueueDispatch::record($pdo, $id, 'Builder (s3)', 'start', 'no figure');
$t('a record with no context adds none', count($inc()) === 1);
QueueDispatch::record($pdo, $id, 'Builder (s3)', 'start', 'big', '', ['context_k' => 250]);
$t('another session breaches on its own', count($inc()) === 2);
// 6. recovery after the fix: a session under the guide shows no breach
$id2 = GaugeTasks::add($pdo, 'area:records', 'Change the /admin/config/preflight page layout, guide two', 'a test', 'context-guide.php', 'test', 0, '', 'work');
QueueDispatch::record($pdo, $id2, 'Session manager (s4)', 'start', 'ok', '', ['context_k' => 190]);
QueueDispatch::record($pdo, $id2, 'Session manager (s4)', 'end', 'handed off', '', ['context_k' => 199, 'cost_usd' => 9]);
$sp2 = QueueDispatch::spend($pdo, $id2); $t('after the fix: peak 199k, no breach', $sp2['peak_k'] === 199 && $sp2['over'] === false);
echo "\n$ok passed, $bad failed\n"; exit($bad ? 1 : 0);
