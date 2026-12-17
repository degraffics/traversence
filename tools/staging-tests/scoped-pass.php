<?php
// tools/staging-tests/scoped-pass.php — #372's rework on #1126 (decisions/0183 §6, move 10369: Confirm runs the job at once): the
// nightly full pass's scoped stand-in (staging_scope_tick) on a real MySQL or MariaDB, and the verify's wait that runs it at once.
//   php tools/staging-tests/scoped-pass.php <app folder> [--dsn mysql:host=localhost] [--user tv] [--pass tvpass]
// It drops and makes lv_main and sg_main. Checks: the job is registered as the site's jobs are (Scheduler, Dispatcher, QUIET, not on
// staging); a scoped pass is asked once, read back, cleared; its tables are the kept tables with base rows, fewest first, or those
// named; passTable over them finds the changed, new and removed rows; the script's EXPLAIN reads stg_base by PRIMARY; and
// TaskCall::jobWait for a Done when naming the nightly full pass asks and wakes the stand-in (no "Delayed on a named event"), then
// lets the verify start on the stand-in's finished run, never on a run of before, nor one the push's lock turned away.
declare(strict_types=1);

$app = rtrim($argv[1] ?? '', '/');
$opt = getopt('', ['dsn::', 'user::', 'pass::']);
$dsn = $opt['dsn'] ?? 'mysql:host=localhost'; $user = $opt['user'] ?? 'tv'; $pass = $opt['pass'] ?? 'tvpass';
putenv('TV_TEST=1'); putenv('DB_HOST=localhost'); putenv('DB_DATABASE=lv_main'); putenv('DB_USERNAME=' . $user); putenv('DB_PASSWORD=' . $pass);
$fails = 0; $n = 0;
function ok(bool $c, string $what, $got = null): void { global $fails, $n; $n++; echo ($c ? '  ok  ' : 'FAIL  ') . $what . ($c || $got === null ? '' : ' (got ' . json_encode($got) . ')') . "\n"; if (!$c) $fails++; }

$c = new PDO($dsn, $user, $pass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false]);
foreach (['lv_main', 'sg_main'] as $db) { $c->exec("DROP DATABASE IF EXISTS $db"); $c->exec("CREATE DATABASE $db CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci"); }
require_once $app . '/lib/Database.php';
require_once $app . '/lib/StagingSync.php';
require_once $app . '/lib/Scheduler.php';
require_once $app . '/lib/Dispatcher.php';
require_once $app . '/lib/TaskCall.php';
$pdo = Database::connection();

// ---- the job, registered as every job is -----------------------------------------------------------------------------
$j = 'staging_scope_tick';
ok(isset(Scheduler::JOBS[$j]) && in_array($j, Scheduler::AUTO, true) && (Dispatcher::CLASS_OF[$j] ?? '') === 'routine', 'staging_scope_tick is a job (Scheduler::JOBS, AUTO) of the routine class: woken, it runs at once');
ok(in_array($j, Scheduler::QUIET, true) && in_array($j, Scheduler::NOT_ON_STAGING, true), '… quiet (it logs only when asked) and never on staging, as the night pass');
ok((Dispatcher::STAND_IN['staging_night_tick'] ?? '') === $j && (Dispatcher::CLASS_OF['staging_night_tick'] ?? '') === 'heavy', '… the heavy nightly pass\'s stand-in; the night stays heavy');
ok(is_file($app . '/scripts/' . $j . '.php'), '… its script is where Dispatcher::spawn looks');
$src = (string) file_get_contents($app . '/scripts/' . $j . '.php');
ok(strpos($src, 'scopedAsked') < strpos($src, "Scheduler::run('staging_scope_tick')") && str_contains($src, 'Staging::here()') && str_contains($src, 'mirrorOn') && str_contains($src, "GET_LOCK('tv_staging_push'") && str_contains($src, 'StagingSync::passTable'),
    '… the script records a run only when asked, with the night\'s guards (live only, Keep staging caught up, the push\'s lock) and its code path (passTable)');

// ---- live and staging: four kept tables, one empty in the base -----------------------------------------------------
$c->exec("CREATE TABLE lv_main.entities (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, name VARCHAR(100))");
$c->exec("CREATE TABLE lv_main.users (id INT AUTO_INCREMENT PRIMARY KEY, email VARCHAR(190))");
$c->exec("CREATE TABLE lv_main.entity_metadata (entity_id INT UNSIGNED NOT NULL, mkey VARCHAR(40) NOT NULL, mval TEXT, PRIMARY KEY (entity_id, mkey))");
$c->exec("CREATE TABLE lv_main.site_pages (id INT AUTO_INCREMENT PRIMARY KEY, title VARCHAR(100))");
for ($i = 1; $i <= 40; $i++) $c->exec("INSERT INTO lv_main.entities (name) VALUES ('Place $i')");
for ($i = 1; $i <= 3; $i++) $c->exec("INSERT INTO lv_main.users (email) VALUES ('u$i@example.com')");
$c->exec("INSERT INTO lv_main.entity_metadata VALUES (1,'hours','7-3'), (2,'hours','all day')");
$c->exec("INSERT INTO lv_main.site_pages (title) VALUES ('Home')");
foreach (['entities', 'users', 'entity_metadata', 'site_pages'] as $t) { $c->exec("CREATE TABLE sg_main.$t LIKE lv_main.$t"); $c->exec("INSERT INTO sg_main.$t SELECT * FROM lv_main.$t"); }
StagingSync::usePairs(['main' => [$c, 'lv_main', 'sg_main']]);
StagingSync::ensure('main');
$kept = StagingSync::tables('main');
foreach (['entities', 'users', 'entity_metadata'] as $t) StagingSync::baseTable('main', $t);   // site_pages kept, never based
$coll = $c->query("SELECT COLLATION_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = 'sg_main' AND TABLE_NAME = 'stg_base' AND COLUMN_NAME = 'k'")->fetchColumn();
ok($coll === 'utf8mb4_unicode_ci', 'stg_base.k is utf8mb4_unicode_ci (release #530), on a database whose default is general_ci', $coll);

// ---- the ask ---------------------------------------------------------------------------------------------------------
$pdo->exec("CREATE TABLE IF NOT EXISTS site_release_settings (k VARCHAR(40) NOT NULL PRIMARY KEY, v TEXT NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
ok(Dispatcher::scopedAsked($pdo) === null, 'nothing asked: the script exits before recording a run');
Dispatcher::askScoped($pdo); Dispatcher::askScoped($pdo, ['users']);
ok(Dispatcher::scopedAsked($pdo) === [], 'asked (twice): one ask, the first kept (the default tables)', Dispatcher::scopedAsked($pdo));
$wk = $pdo->query("SELECT woken_at FROM " . Database::t('dispatch_state') . " WHERE job = 'staging_scope_tick'")->fetchColumn();
ok($wk !== false && $wk !== null, '… and staging_scope_tick is woken (the next Fast run starts it first)');
$tabs = Dispatcher::scopedTables($pdo, 'main', []);
ok($tabs === ['entity_metadata', 'users', 'entities'], 'its default tables: the kept tables with base rows, fewest first (site_pages has none)', [$tabs, $kept]);
ok(Dispatcher::scopedTables($pdo, 'main', ['users', 'nope', 'site_pages']) === ['site_pages', 'users'] || Dispatcher::scopedTables($pdo, 'main', ['users', 'nope', 'site_pages']) === ['users', 'site_pages'], 'named tables: only those StagingSync keeps');
$pdo->prepare("REPLACE INTO site_release_settings (k, v) VALUES ('scopedpass', ?)")->execute(['["users","x`; DROP"]']);
ok(Dispatcher::scopedAsked($pdo) === ['users'], 'a named table that isn\'t a table name is dropped', Dispatcher::scopedAsked($pdo));
Dispatcher::scopedDone($pdo);
ok(Dispatcher::scopedAsked($pdo) === null, 'done: the ask is cleared');

// ---- the pass itself, over the scope ---------------------------------------------------------------------------------
$c->exec("UPDATE lv_main.entities SET name = 'Place 7, renamed' WHERE id = 7");
$c->exec("INSERT INTO lv_main.users (email) VALUES ('new@example.com')");
$c->exec("DELETE FROM lv_main.entity_metadata WHERE entity_id = 2");
$all = []; $t0 = microtime(true);
foreach (Dispatcher::scopedTables($pdo, 'main', []) as $t) foreach (StagingSync::passTable('main', $t) as $k => $v) $all[$k] = ($all[$k] ?? 0) + $v;
ok(array_sum($all) === 3, 'passTable over the scope finds the changed row, the new row and the removed row (3 keys caught up)', $all);
ok($c->query("SELECT name FROM sg_main.entities WHERE id = 7")->fetchColumn() === 'Place 7, renamed' && (int) $c->query("SELECT COUNT(*) FROM sg_main.users")->fetchColumn() === 4, '… and staging has them');
$again = []; foreach (Dispatcher::scopedTables($pdo, 'main', []) as $t) foreach (StagingSync::passTable('main', $t) as $k => $v) $again[$k] = ($again[$k] ?? 0) + $v;
ok(array_sum($again) === 0, 'a second scoped pass finds nothing: staging is in step', $again);

// the script's EXPLAIN (its note's "stg_base read by index …")
$ex = $c->query('EXPLAIN SELECT b.k FROM ' . StagingSync::q('sg_main', 'stg_base') . " b WHERE b.tbl = CONVERT('entities' USING utf8mb4) COLLATE utf8mb4_unicode_ci AND b.lh <> '' AND b.k > CONVERT('' USING utf8mb4) COLLATE utf8mb4_unicode_ci ORDER BY b.k LIMIT 500")->fetch();
ok((string) ($ex['key'] ?? '') === 'PRIMARY', 'the script\'s EXPLAIN of stg_base\'s read shows PRIMARY', $ex);
ok(str_contains($src, "Dispatcher::SCOPED_NOTE . count(\$done)") && str_contains($src, 'stg_base read by index'), '… and its run\'s note starts "Scoped pass: " and says the index');

// ---- the verify's wait: TaskCall::jobWait ------------------------------------------------------------------------------
Scheduler::ensure($pdo); Dispatcher::ensure($pdo);
$pdo->exec("DELETE FROM site_release_settings WHERE k LIKE 'verifyjob:%' OR k = 'scopedpass'");
$jr = Database::t('job_runs');
$pdo->exec("UPDATE " . Database::t('dispatch_state') . " SET woken_at = NULL");
$w372 = 'The nightly full pass runs clean and uses its index (EXPLAIN shows it); migration tested twice';
ok(TaskCall::jobsMeant($w372) === ['staging_night_tick'], '#372\'s Done when means staging_night_tick');
$t = ['id' => 999372, 'rel' => '', 'stage_at' => gmdate('Y-m-d H:i:s', time() - 60), 'done_when' => $w372];
$pdo->exec("INSERT INTO $jr (job, started_at, finished_at, ok, note) VALUES ('staging_scope_tick', NOW() - INTERVAL 2 HOUR, NOW() - INTERVAL 2 HOUR, 1, 'Scoped pass: of before')");
$w = TaskCall::jobWait($pdo, $t);
ok($w !== null && $w[0] === TaskCall::WAIT_RUN, 'its verify waits (a scoped run of before Confirmation never counts)', $w);
ok($w !== null && !str_contains($w[1], 'Delayed on a named event') && str_contains($w[1], 'scoped stand-in staging_scope_tick') && str_contains($w[1], 'runs at once'), '… not Delayed to the night: its scoped stand-in runs at once, said with its reason', $w);
ok(Dispatcher::scopedAsked($pdo) === [], '… a scoped pass is asked');
$wk = $pdo->query("SELECT woken_at FROM " . Database::t('dispatch_state') . " WHERE job = 'staging_scope_tick'")->fetchColumn();
ok($wk !== false && $wk !== null, '… and staging_scope_tick is woken');
ok($pdo->query("SELECT COUNT(*) FROM site_release_settings WHERE k = 'verifyjob:999372'")->fetchColumn() == 1, '… kept as verifyjob:<id> for the drain\'s waitSweep');
$pdo->exec("INSERT INTO $jr (job, started_at, finished_at, ok, note) VALUES ('staging_scope_tick', NOW(), NOW(), 1, 'The push holds the lock: the scoped pass tries again on its next run.')");
ok(TaskCall::jobWait($pdo, $t) !== null, 'a run the push\'s lock turned away doesn\'t count: still waiting');
$pdo->exec("INSERT INTO $jr (job, started_at, finished_at, ok, note) VALUES ('staging_scope_tick', NOW(), NULL, NULL, '')");
ok(TaskCall::jobWait($pdo, $t) !== null, 'a run still going doesn\'t count: still waiting');
$pdo->exec("UPDATE $jr SET finished_at = NOW(), ok = 1, note = 'Scoped pass: 3 tables in 0.9 s, stg_base read by index PRIMARY: staging was in step; main.entity_metadata, main.users, main.entities.' WHERE job = 'staging_scope_tick' AND finished_at IS NULL");
ok(TaskCall::jobWait($pdo, $t) === null, 'the stand-in\'s finished pass is the event: the verify may start (no night run needed)');
ok($pdo->query("SELECT COUNT(*) FROM site_release_settings WHERE k = 'verifyjob:999372'")->fetchColumn() == 0, '… and its wait is cleared');
// r2: the verify's brief cites that run (TaskCall::standInRuns), and a night alarm from before this Confirmation isn't this Confirmation's
if (method_exists('TaskCall', 'standInRuns')) {
    $sr = TaskCall::standInRuns($pdo, $t);
    ok(str_contains($sr, 'staging_scope_tick') && str_contains($sr, 'stg_base read by index PRIMARY') && str_contains($sr, 'is not this Confirmation\'s') && str_contains($sr, 'stands for staging_night_tick'), 'r2: the verify\'s brief cites the stand-in\'s run, its note, and that a night run or alarm from before this Confirmation doesn\'t count', $sr);
    $brief = TaskCall::briefFrom($t + ['title' => '#372', 'stage' => 'confirmation', 'stand_in_runs' => $sr], 'verify', null, [], '372-test', 'PM task call (372-test)');
    ok(str_contains($brief, '- Scoped run (#372'), '… the line is in the verify call\'s brief', mb_substr($brief, 0, 200));
    ok(TaskCall::standInRuns($pdo, ['id' => 999374, 'rel' => '', 'stage_at' => gmdate('Y-m-d H:i:s', time() + 3600), 'done_when' => $w372]) === '', '… none when no stand-in run since Confirmation');
    ok(TaskCall::standInRuns($pdo, $other ?? ['id' => 999373, 'rel' => '', 'stage_at' => gmdate('Y-m-d H:i:s'), 'done_when' => 'The nightly region_tick runs clean']) === '', '… none for a heavy job with no stand-in');
}
$pdo->exec("DELETE FROM site_release_settings WHERE k = 'scopedpass'");
// #2110: team_audit_tick has its own stand-in now (team_vet_tick); region_tick is a heavy job with none
$other = ['id' => 999373, 'rel' => '', 'stage_at' => gmdate('Y-m-d H:i:s', time() - 60), 'done_when' => 'The nightly region_tick runs clean'];
$wo = TaskCall::jobWait($pdo, $other);
ok($wo !== null && str_contains($wo[1], 'Delayed on a named event: region_tick') && Dispatcher::scopedAsked($pdo) === null, 'a heavy job with no stand-in is still Delayed on its named event, and asks no scoped pass', $wo);

foreach (['lv_main', 'sg_main'] as $db) $c->exec("DROP DATABASE IF EXISTS $db");
echo "\n$n checks, $fails failed\n";
exit($fails ? 1 : 0);
