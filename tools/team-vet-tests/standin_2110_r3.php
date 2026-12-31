<?php
// tools/team-vet-tests/standin_2110_r3.php — #2110 r3, the PM verify's two fails at 22:07 UTC (move 18459):
//   (1) "team_vet_tick: Not run: the staging copy didn't answer within 60 minutes". The staging copy runs only the cron lines it was given
//       when its own jobs were switched on (Scheduler::syncStaging), so a job made since has none there and never starts. Live now runs
//       the staging copy's own team_vet_tick.php at once (TeamVet::runOnStaging): its folder, its .env, a clean environment.
//   (2) "no 'Test ticket' column the verifier can read". The Team list gets a Test ticket column whose cell says "Test ticket: Passed"
//       (a phone's column label isn't page text), its working layers open as the page opens, and live shows staging's newest result.
//   php tools/team-vet-tests/standin_2110_r3.php <app folder> [--dsn mysql:host=localhost] [--user tv] [--pass tvpass]
// A real MySQL or MariaDB (it drops and makes lv_main and sg_main). Part C runs the staging copy's script for real: a copy of <app> in a
// staging folder whose .env names sg_main, started from live's process with live's database settings in its environment.
// On the live mirror (before this release) it fails: live only wakes staging's job and waits, and the list has no Test ticket column.
declare(strict_types=1);

$app = rtrim($argv[1] ?? '', '/');
require_once dirname(__DIR__) . '/args_guard.php'; tv_args_guard('php standin_2110_r3.php <app folder>', ['app' => [$app, 'lib']]);   // ticket 405: refuse an empty or unsafe path before any copy
if (!is_file("$app/lib/TeamVet.php")) { fwrite(STDERR, "usage: php standin_2110_r3.php <app folder>\n"); exit(2); }
$opt = getopt('', ['dsn::', 'user::', 'pass::']);
// the release check's test database is a MariaDB service at DB_HOST (127.0.0.1, user tv, password tv; beforeafter.yml's tests step):
// read from the environment, so the test runs there (#769's look: "could not run: SQLSTATE[HY000] [2002]" on localhost's socket)
$host = getenv('DB_HOST') ?: 'localhost';
$dsn = $opt['dsn'] ?? 'mysql:host=' . $host; $user = $opt['user'] ?? (getenv('DB_USERNAME') ?: 'tv'); $pass = $opt['pass'] ?? (getenv('DB_PASSWORD') ?: 'tvpass');
putenv('TV_TEST=1'); putenv('DB_HOST=' . $host); putenv('DB_DATABASE=lv_main'); putenv('DB_USERNAME=' . $user); putenv('DB_PASSWORD=' . $pass);
$fails = 0; $n = 0;
function ok(bool $c, string $what, $got = null): void { global $fails, $n; $n++; echo ($c ? '  ok  ' : 'FAIL  ') . $what . ($c || $got === null ? '' : ' (got ' . json_encode($got) . ')') . "\n"; if (!$c) $fails++; }
function rmrf(string $d): void { if (!is_dir($d)) { @unlink($d); return; } foreach (scandir($d) as $f) if ($f !== '.' && $f !== '..') rmrf("$d/$f"); @rmdir($d); }

$c = new PDO($dsn, $user, $pass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false]);
foreach (['lv_main', 'sg_main'] as $db) { $c->exec("DROP DATABASE IF EXISTS $db"); $c->exec("CREATE DATABASE $db CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci"); }
require_once $app . '/lib/Database.php';
require_once $app . '/lib/StagingSync.php';
require_once $app . '/lib/StagingSite.php';
require_once $app . '/lib/Scheduler.php';
require_once $app . '/lib/Dispatcher.php';
require_once $app . '/lib/TeamVet.php';
$pdo = Database::connection();
$j = 'team_vet_tick';

// the staging copy: a folder laid out as StagingSite::layout says, its own .env naming its own database
$base = sys_get_temp_dir() . '/stg-2110r3-' . getmypid(); rmrf($base);
$root = "$base/public_html/traversence"; @mkdir("$root/app", 0777, true);
file_put_contents("$base/.env", "STAGING=1\nDB_HOST=$host\nDB_DATABASE=sg_main\nDB_USERNAME=$user\nDB_PASSWORD=$pass\nTV_TEST=1\n");
exec('cp -r ' . escapeshellarg($app) . '/. ' . escapeshellarg("$root/app"));
StagingSite::ensure($pdo);
$pdo->prepare("REPLACE INTO staging_state (k, v, updated_at) VALUES ('setup', ?, NOW())")->execute([json_encode(['base' => $base, 'dbs' => ['main' => 'sg_main']])]);
StagingSync::usePairs(['main' => [$c, 'lv_main', 'sg_main']]);
Scheduler::ensure($pdo); Dispatcher::ensure($pdo);
$c->exec('CREATE TABLE sg_main.dispatch_state LIKE lv_main.dispatch_state');
$pdo->exec("CREATE TABLE IF NOT EXISTS site_release_settings (k VARCHAR(40) NOT NULL PRIMARY KEY, v TEXT NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$roster = '(id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, slug VARCHAR(60) NOT NULL, name VARCHAR(120) NOT NULL, kind VARCHAR(20) NOT NULL, status VARCHAR(20) NOT NULL,
    department VARCHAR(40) NOT NULL DEFAULT \'\', stages VARCHAR(255) NOT NULL DEFAULT \'\', mandate TEXT NULL, acts_level VARCHAR(20) NOT NULL DEFAULT \'\', acts_dept VARCHAR(20) NOT NULL DEFAULT \'\',
    sort INT NOT NULL DEFAULT 0, made_of VARCHAR(20) NOT NULL DEFAULT \'\', tier_max INT NOT NULL DEFAULT 3, rules TEXT NULL, reports_to VARCHAR(60) NOT NULL DEFAULT \'\', spec_no VARCHAR(10) NOT NULL DEFAULT \'\', test_account VARCHAR(40) NOT NULL DEFAULT \'\')';
$settings = '(k VARCHAR(40) NOT NULL PRIMARY KEY, v TEXT NOT NULL, who VARCHAR(80) NOT NULL DEFAULT \'\', at DATETIME NULL, tz VARCHAR(64) NOT NULL DEFAULT \'\')';
foreach (['lv_main', 'sg_main'] as $db) { $c->exec("CREATE TABLE $db.team_roster $roster"); $c->exec("CREATE TABLE $db.team_settings $settings"); }
$dept = array_key_first(TeamRoster::DEPARTMENTS);
foreach (['lv_main', 'sg_main'] as $db) $c->exec("INSERT INTO $db.team_roster (slug, name, kind, status, department, sort) VALUES
    ('founder', 'Founder', 'founder', 'active', '$dept', 1), ('project-manager', 'Project Manager', 'manager', 'active', '$dept', 2),
    ('system-architect', 'System Architect', 'manager', 'active', '$dept', 3), ('translator', 'Translator', 'manager', 'standby', '$dept', 4)");

// ---- Part A: live runs the staging copy's script at once -----------------------------------------------------------------
Dispatcher::askStandIn($pdo, $j);
$ask = (int) Dispatcher::standInAsked($pdo, $j);
$seen = null;
if (property_exists('TeamVet', 'runner')) TeamVet::$runner = function (string $php, string $script, array $env, string $cwd, int $kill) use (&$seen, $c): string {
    $seen = compact('php', 'script', 'env', 'cwd', 'kill');
    // the staging copy answers, as its own half does once it has run (done:team_vet_tick in its database)
    $c->prepare("REPLACE INTO sg_main.site_release_settings (k, v) VALUES ('done:team_vet_tick', ?)")->execute([json_encode(['at' => time(), 'ask' => 0, 'line' => 'Test tickets: 2 active roles: 1 passed, 1 not passed (system-architect), 0 not run, 0 can\'t be tested'])]);
    return '';
};
$c->exec("INSERT INTO sg_main.team_settings (k, v, who, at) VALUES ('vet:project-manager', '{\"ok\":1,\"run\":7,\"did\":\"moved it\",\"cost\":0}', 'the test run at once (team_vet_tick)', UTC_TIMESTAMP()),
    ('vet:system-architect', '{\"ok\":0,\"run\":8,\"did\":\"its brief had no scope\",\"cost\":0}', 'the test run at once (team_vet_tick)', UTC_TIMESTAMP())");
$line = TeamVet::standInLive($pdo);
ok(is_string($line) && str_starts_with($line, Dispatcher::SCOPED_NOTE . 'on the staging copy: Test tickets: 2 active roles: 1 passed'), 'live\'s half answers in the same run: it runs the staging copy\'s script, never waits for staging\'s own cron', $line);
ok(is_array($seen) && $seen['script'] === "$root/app/scripts/$j.php" && $seen['cwd'] === "$root/app/scripts", '… the staging copy\'s own team_vet_tick.php, in its own folder', $seen['script'] ?? null);
ok(is_array($seen) && !array_filter(array_keys($seen['env']), fn ($k) => str_starts_with($k, 'DB_')) && ($seen['env']['TV_STANDIN_CHILD'] ?? '') === '1' && (int) ($seen['env']['TV_STANDIN_BUDGET'] ?? 0) > 0,
    '… in a clean environment: none of live\'s database settings, marked as live\'s run, with its budget', $seen['env'] ?? null);
ok(is_array($seen) && $seen['kill'] > 0 && $seen['kill'] < Dispatcher::CLASSES['fast'][2], '… under a kill timer inside the Fast run\'s (' . Dispatcher::CLASSES['fast'][2] . ' s)', $seen['kill'] ?? null);
ok(Dispatcher::standInAsked($pdo, $j) === null, '… the ask answered and cleared');
try { $tk = $pdo->query("SELECT id, what, done_when FROM control_gauge_tasks WHERE what LIKE 'Fix %test ticket%'")->fetchAll(); } catch (Throwable $x) { $tk = []; }
ok(count($tk) === 1 && str_contains($tk[0]['what'], 'System Architect') && is_string($line) && str_contains($line, '#' . $tk[0]['id']), 'the role whose test didn\'t pass gets its own ticket with the failure, named in the run note', [$tk, $line]);
// staging can't run it: still waiting, the ask kept, both sides woken
Dispatcher::askStandIn($pdo, $j);
if (property_exists('TeamVet', 'runner')) TeamVet::$runner = fn () => 'its run ended with code 255';
ok(TeamVet::standInLive($pdo) === null && Dispatcher::standInAsked($pdo, $j) !== null, 'staging\'s run failed: nothing recorded yet, the ask kept for the next run');
ok($c->query("SELECT woken_at FROM sg_main.dispatch_state WHERE job = 'team_vet_tick'")->fetchColumn() !== null, '… staging\'s own job is woken too, where its scheduler does run it');
// an ask left on staging from one that timed out never stands for the new one
$c->exec("UPDATE sg_main.site_release_settings SET v = '1000' WHERE k = 'ask:team_vet_tick'");
TeamVet::standInLive($pdo);
ok((int) $c->query("SELECT v FROM sg_main.site_release_settings WHERE k = 'ask:team_vet_tick'")->fetchColumn() === (int) Dispatcher::standInAsked($pdo, $j), 'an ask left on staging from an older one is moved to this ask\'s moment');
Dispatcher::standInDone($pdo, $j); $c->exec("DELETE FROM sg_main.site_release_settings");

// ---- Part B: the Team page shows each role's test ticket -----------------------------------------------------------------
if (method_exists('TeamVet', 'forget')) TeamVet::forget();
$tools = (function () use ($app) { $_SERVER['REQUEST_METHOD'] = 'GET'; return require "$app/admin/tools.php"; })();
$team = $tools['config/team'];
ok((bool) array_filter($team['columns'], fn ($col) => $col[0] === 'test' && $col[1] === 'Test ticket'), 'the Team list has a Test ticket column', array_column($team['columns'], 1));
[$rows] = $team['list']($pdo, []);
$g = $rows[0]['_group'] ?? [];
$byName = []; foreach ($g['rows'] ?? [] as $r) $byName[$r['name']] = $r['test'] ?? null;
ok(!empty($g['open']), 'a working layer\'s group opens as the page opens (its roles in the page\'s text, not only when pressed)', $g['open'] ?? null);
ok(str_starts_with((string) ($byName['Project Manager'] ?? ''), 'Test ticket: Passed'), 'live shows the staging copy\'s newest result before Publish: "Test ticket: Passed"', $byName);
ok(str_starts_with((string) ($byName['System Architect'] ?? ''), 'Test ticket: Not passed'), '… and "Test ticket: Not passed" for one that didn\'t pass', $byName);
ok(str_starts_with((string) ($byName['Founder'] ?? ''), 'Test ticket: none'), '… the Founder has nothing to test, said', $byName);
ok(str_contains((string) ($g['sub'] ?? ''), 'Test tickets: 1 of 2 passed'), 'the layer\'s line counts its roles\' results', $g['sub'] ?? null);
$sb = array_values(array_filter($rows, fn ($r) => ($r['id'] ?? '') === 'standby'))[0]['_group'] ?? [];
ok($sb !== [] && empty($sb['open']), 'the roles on standby stay folded ("Quiet by default")', $sb);
$c->exec("REPLACE INTO lv_main.team_settings (k, v, who, at) VALUES ('vet:system-architect', '{\"ok\":1,\"run\":9,\"did\":\"wrote the brief\",\"cost\":0}', 'Publish', UTC_TIMESTAMP() + INTERVAL 1 MINUTE)");
if (method_exists('TeamVet', 'forget')) TeamVet::forget();
ok(method_exists('TeamVet', 'cellWords') && str_starts_with(TeamVet::cellWords($pdo, TeamRoster::bySlug($pdo, 'system-architect')), 'Test ticket: Passed'), 'once live\'s own result is newer (a Publish), it is the one shown');
$kit = (string) (@file_get_contents(dirname($app) . '/sync-storage/js/admin-kit.js') ?: @file_get_contents(dirname($app) . '/website/js/admin-kit.js'));   // the mirror's name, or the release check's
ok($kit === '' || (str_contains($kit, 'g.open') && str_contains($kit, "(r._shown ? '' : ' hidden')")), 'the list kit opens a group marked open, its members shown (admin-kit.js)');

// ---- Part C: the staging copy's script, for real, from live's process -------------------------------------------------------
if (property_exists('TeamVet', 'runner')) TeamVet::$runner = null;
Dispatcher::askStandIn($pdo, $j);
foreach (['job_runs', 'job_setup'] as $t) $c->exec("CREATE TABLE IF NOT EXISTS sg_main.$t LIKE lv_main.$t");
$t0 = time(); $real = TeamVet::standInLive($pdo);
ok(is_string($real) && str_starts_with($real, Dispatcher::SCOPED_NOTE . 'on the staging copy: Test tickets: '), 'the real staging script, started by live with live\'s settings in its environment, answers in the same run', $real);
$cnt = function (string $db) use ($c): int { try { return (int) $c->query("SELECT COUNT(*) FROM $db.job_runs WHERE job = 'team_vet_tick'")->fetchColumn(); } catch (Throwable $x) { return -1; } };
ok($cnt('sg_main') >= 1 && $cnt('lv_main') === 0,
    '… it ran on the staging copy\'s database (its run is in sg_main, none in live\'s)');
ok(defined('TeamVet::STAGING_RUN_S') && time() - $t0 <= TeamVet::STAGING_RUN_S + 4, '… within its kill timer');

foreach (['lv_main', 'sg_main'] as $db) $c->exec("DROP DATABASE IF EXISTS $db");
rmrf($base);
echo "\n$n checks, $fails failed\n";
exit($fails ? 1 : 0);
