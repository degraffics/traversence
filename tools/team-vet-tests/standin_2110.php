<?php
// tools/team-vet-tests/standin_2110.php — #2110 (decisions/0183 §6, move 10369: "Confirm runs the job at once"; the CEO, move 17970's
// finding: "never wait for a timer"): team_audit_tick's scoped stand-in, team_vet_tick, so a verify waiting on the Team's daily test runs
// TeamVet::runAll at once instead of waiting for the Heavy window.
//   php tools/team-vet-tests/standin_2110.php <app folder> [--dsn mysql:host=localhost] [--user tv] [--pass tvpass]
// Part A, live's side on a real MySQL or MariaDB (it drops and makes lv_main and sg_main): the job is registered as the site's jobs are;
// TaskCall::jobWait asks and wakes it (no "Delayed on a named event"), an ask asked again keeps its moment; live passes the ask to the
// staging copy's database and wakes the job there; staging's answer becomes live's run note, never an answer of before the ask; a staging
// copy whose own jobs are off is said, never a wait with no end; the verify starts on the stand-in's run and its brief names it; a heavy
// job with no stand-in is still Delayed. Part B, the staging copy's side with stubs (no database): runAll's budget leaves roles for the
// next run and wakes the job; its since skips a role already tested in the pass; the finished pass keeps its tally for live.
// On the live mirror (before this release) it fails: team_audit_tick has no stand-in there.
declare(strict_types=1);

$app = rtrim($argv[1] ?? '', '/');
if (!is_file("$app/lib/TeamVet.php")) { fwrite(STDERR, "usage: php standin_2110.php <app folder>\n"); exit(2); }
$opt = getopt('', ['dsn::', 'user::', 'pass::']);
$dsn = $opt['dsn'] ?? 'mysql:host=localhost'; $user = $opt['user'] ?? 'tv'; $pass = $opt['pass'] ?? 'tvpass';
putenv('TV_TEST=1'); putenv('DB_HOST=localhost'); putenv('DB_DATABASE=lv_main'); putenv('DB_USERNAME=' . $user); putenv('DB_PASSWORD=' . $pass);
$fails = 0; $n = 0;
function ok(bool $c, string $what, $got = null): void { global $fails, $n; $n++; echo ($c ? '  ok  ' : 'FAIL  ') . $what . ($c || $got === null ? '' : ' (got ' . json_encode($got) . ')') . "\n"; if (!$c) $fails++; }

// ---- Part A: live's side -------------------------------------------------------------------------------------------------
$c = new PDO($dsn, $user, $pass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false]);
foreach (['lv_main', 'sg_main'] as $db) { $c->exec("DROP DATABASE IF EXISTS $db"); $c->exec("CREATE DATABASE $db CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci"); }
require_once $app . '/lib/Database.php';
require_once $app . '/lib/StagingSync.php';
require_once $app . '/lib/StagingSite.php';
require_once $app . '/lib/Scheduler.php';
require_once $app . '/lib/Dispatcher.php';
require_once $app . '/lib/TaskCall.php';
require_once $app . '/lib/TeamVet.php';
$pdo = Database::connection();

$j = 'team_vet_tick';
ok((Dispatcher::STAND_IN['team_audit_tick'] ?? '') === $j && (Dispatcher::CLASS_OF['team_audit_tick'] ?? '') === 'heavy', 'team_audit_tick (heavy) has a scoped stand-in, team_vet_tick; the nightly audit stays heavy', Dispatcher::STAND_IN);
ok(isset(Scheduler::JOBS[$j]) && in_array($j, Scheduler::AUTO, true) && (Dispatcher::CLASS_OF[$j] ?? '') === 'routine', '… a job (Scheduler::JOBS, AUTO) of the routine class: woken, the next Fast run starts it');
ok(in_array($j, Scheduler::QUIET, true) && !in_array($j, Scheduler::NOT_ON_STAGING, true), '… quiet (it logs only when asked), and it runs on the staging copy too (its test tickets run there)');
ok(is_file("$app/scripts/$j.php"), '… its script is where Dispatcher::spawn looks');
$src = is_file("$app/scripts/$j.php") ? (string) file_get_contents("$app/scripts/$j.php") : '';
ok(preg_match('/standInAsked[\s\S]*if \(\$ask === null\) exit;[\s\S]*Scheduler::run\(\'team_vet_tick\'\);[\s\S]*standInStaging[\s\S]*standInLive[\s\S]*if \(\$line === null\) exit;[\s\S]*Scheduler::run\(\'team_vet_tick\'\)/', $src) === 1 && !str_contains($src, 'TeamRunner::audit') && !str_contains($src, 'Corrections::audit'),
    '… its script records a run only when asked (staging) or answered (live), and runs runAll only: never the findings audit or the tally');
ok(defined('Dispatcher::STAND_IN_WHAT') && str_contains((string) (Dispatcher::STAND_IN_WHAT[$j] ?? ''), 'TeamVet::runAll'), '… what it runs, said for a verify');

if (!method_exists('TeamVet', 'standInLive') || !method_exists('Dispatcher', 'askStandIn')) { ok(false, 'TeamVet::standInLive and Dispatcher::askStandIn exist (the stand-in\'s two halves)'); foreach (['lv_main', 'sg_main'] as $db) $c->exec("DROP DATABASE IF EXISTS $db"); echo "\n$n checks, $fails failed\n"; exit(1); }
$base = sys_get_temp_dir() . '/stg-2110-' . getmypid(); @mkdir($base); file_put_contents("$base/.env", "STAGING=1\n");
StagingSite::ensure($pdo);
$pdo->prepare("REPLACE INTO staging_state (k, v, updated_at) VALUES ('setup', ?, NOW())")->execute([json_encode(['base' => $base, 'dbs' => ['main' => 'sg_main']])]);
StagingSync::usePairs(['main' => [$c, 'lv_main', 'sg_main']]);
Scheduler::ensure($pdo); Dispatcher::ensure($pdo);
$c->exec('CREATE TABLE sg_main.dispatch_state LIKE lv_main.dispatch_state');
$pdo->exec("CREATE TABLE IF NOT EXISTS site_release_settings (k VARCHAR(40) NOT NULL PRIMARY KEY, v TEXT NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
ok(TeamVet::standInLive($pdo) === null && (int) $c->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = 'sg_main' AND TABLE_NAME = 'site_release_settings'")->fetchColumn() === 0, 'nothing asked: live\'s half records nothing and touches nothing on staging');

// the verify's wait
$jr = Database::t('job_runs');
$dw = 'team_audit_tick\'s test tickets have run on the staging copy; /admin/config/team shows no role on standby';
ok(TaskCall::jobsMeant($dw) === ['team_audit_tick'], 'a Done when naming team_audit_tick means it', TaskCall::jobsMeant($dw));
$t = ['id' => 999110, 'rel' => '', 'stage_at' => gmdate('Y-m-d H:i:s', time() - 60), 'done_when' => $dw];
$pdo->exec("INSERT INTO $jr (job, started_at, finished_at, ok, note) VALUES ('team_vet_tick', NOW() - INTERVAL 2 HOUR, NOW() - INTERVAL 2 HOUR, 1, 'Scoped pass: of before')");
$w = TaskCall::jobWait($pdo, $t);
ok($w !== null && $w[0] === TaskCall::WAIT_RUN, 'its verify waits (a stand-in run of before Confirmation never counts)', $w);
ok($w !== null && !str_contains($w[1], 'Delayed on a named event') && str_contains($w[1], 'scoped stand-in team_vet_tick') && str_contains($w[1], 'TeamVet::runAll') && str_contains($w[1], 'runs at once'), '… not Delayed to the night: team_vet_tick runs at once, said with what it runs', $w);
$ask = Dispatcher::standInAsked($pdo, $j);
ok($ask !== null && abs($ask - time()) < 5, '… the stand-in is asked (ask:team_vet_tick, the moment)', $ask);
ok(Dispatcher::scopedAsked($pdo) === null, '… and no scoped pass of the nightly sync is asked for it');
$wk = $pdo->query("SELECT woken_at FROM " . Database::t('dispatch_state') . " WHERE job = 'team_vet_tick'")->fetchColumn();
ok($wk !== false && $wk !== null, '… team_vet_tick is woken on live (the next Fast run starts it)');
$pdo->prepare("UPDATE site_release_settings SET v = ? WHERE k = 'ask:team_vet_tick'")->execute([(string) ($ask - 30)]);
TaskCall::jobWait($pdo, $t);
ok(Dispatcher::standInAsked($pdo, $j) === $ask - 30, 'asked again while it waits: the ask keeps its first moment (its answer is judged against it)');
$ask -= 30;

// live's half: the ask passed to staging
$pdo->exec("UPDATE " . Database::t('dispatch_state') . " SET woken_at = NULL");
ok(TeamVet::standInLive($pdo) === null, 'live\'s half, no answer yet: nothing recorded');
ok($c->query("SELECT v FROM sg_main.site_release_settings WHERE k = 'ask:team_vet_tick'")->fetchColumn() === (string) $ask, '… the ask is on the staging copy\'s database, with the same moment');
ok($c->query("SELECT woken_at FROM sg_main.dispatch_state WHERE job = 'team_vet_tick'")->fetchColumn() !== null, '… team_vet_tick is woken on the staging copy');
ok($pdo->query("SELECT woken_at FROM " . Database::t('dispatch_state') . " WHERE job = 'team_vet_tick'")->fetchColumn() !== null, '… and live\'s woken again, so its next Fast run looks for the answer');
TeamVet::standInLive($pdo);
ok((int) $c->query("SELECT COUNT(*) FROM sg_main.site_release_settings WHERE k = 'ask:team_vet_tick'")->fetchColumn() === 1, 'safe twice: one ask on staging');
$c->prepare("REPLACE INTO sg_main.site_release_settings (k, v) VALUES ('done:team_vet_tick', ?)")->execute([json_encode(['at' => $ask - 10, 'line' => 'Test tickets: of before'])]);
ok(TeamVet::standInLive($pdo) === null, 'an answer from before the ask isn\'t this ask\'s: still waiting');
$c->prepare("REPLACE INTO sg_main.site_release_settings (k, v) VALUES ('done:team_vet_tick', ?)")->execute([json_encode(['at' => time(), 'line' => 'Test tickets: 44 active roles: 40 passed, 1 not passed (x), 0 not run, 3 can\'t be tested (…)'])]);
$line = TeamVet::standInLive($pdo);
ok(is_string($line) && str_starts_with($line, Dispatcher::SCOPED_NOTE . 'on the staging copy: Test tickets: 44 active roles: 40 passed'), 'staging\'s answer is live\'s run note ("Scoped pass: on the staging copy: …")', $line);
ok(Dispatcher::standInAsked($pdo, $j) === null && (int) $c->query("SELECT COUNT(*) FROM sg_main.site_release_settings WHERE k = 'done:team_vet_tick'")->fetchColumn() === 0, '… both cleared: the ask on live and the answer on staging');
ok(TeamVet::standInLive($pdo) === null, '… and nothing more to record');

// the verify starts on the stand-in's run (as the script records it on live), and its brief names it
$pdo->prepare("INSERT INTO $jr (job, started_at, finished_at, ok, note) VALUES ('team_vet_tick', NOW(), NOW(), 1, ?)")->execute([mb_substr((string) $line, 0, 255)]);
ok(TaskCall::jobWait($pdo, $t) === null, 'the stand-in\'s run is the event: the verify may start (no night run needed)');
ok((int) $pdo->query("SELECT COUNT(*) FROM site_release_settings WHERE k = 'verifyjob:999110'")->fetchColumn() === 0 && Dispatcher::standInAsked($pdo, $j) === null, '… its wait cleared, nothing asked again');
$sr = TaskCall::standInRuns($pdo, $t);
ok(str_contains($sr, 'team_vet_tick') && str_contains($sr, 'TeamVet::runAll') && str_contains($sr, '40 passed') && str_contains($sr, 'stands for team_audit_tick') && !str_contains($sr, 'StagingSync::passTable'), 'the verify\'s brief cites the stand-in\'s run, what it runs and its note', $sr);

// a staging copy whose own jobs are off: said, never a wait with no end
Dispatcher::askStandIn($pdo, $j);
$pdo->prepare("REPLACE INTO staging_state (k, v, updated_at) VALUES ('jobs', ?, NOW())")->execute([json_encode(['on' => false])]);
$no = TeamVet::standInLive($pdo);
ok(is_string($no) && str_starts_with($no, 'Not run: ') && str_contains($no, 'own jobs are off') && Dispatcher::standInAsked($pdo, $j) === null, 'staging\'s own jobs off: live records "Not run: …" with the way forward, and the ask ends', $no);
$pdo->exec("DELETE FROM staging_state WHERE k = 'jobs'");
// no answer within the wait: said
Dispatcher::askStandIn($pdo, $j);
$pdo->prepare("UPDATE site_release_settings SET v = ? WHERE k = 'ask:team_vet_tick'")->execute([(string) (time() - TeamVet::STANDIN_WAIT_S - 5)]);
$late = TeamVet::standInLive($pdo);
ok(is_string($late) && str_starts_with($late, 'Not run: ') && str_contains($late, 'didn\'t answer') && Dispatcher::standInAsked($pdo, $j) === null, 'no answer within ' . TeamVet::STANDIN_WAIT_S . ' s: recorded as such, the ask ends', $late);
// the nightly pass's stand-in is asked as before
Dispatcher::askStandIn($pdo, 'staging_scope_tick');
ok(Dispatcher::scopedAsked($pdo) === [] && Dispatcher::standInAsked($pdo, 'staging_scope_tick') === null, 'the nightly sync\'s stand-in is still asked as a scoped pass (#372, unchanged)');
$pdo->exec("DELETE FROM site_release_settings WHERE k = 'scopedpass'");
// a heavy job with no stand-in is still Delayed
$other = ['id' => 999111, 'rel' => '', 'stage_at' => gmdate('Y-m-d H:i:s', time() - 60), 'done_when' => 'The nightly region_tick runs clean'];
$wo = TaskCall::jobWait($pdo, $other);
ok(!isset(Dispatcher::STAND_IN['region_tick']) && $wo !== null && str_contains($wo[1], 'Delayed on a named event: region_tick'), 'a heavy job with no stand-in (region_tick) is still Delayed on its named event', $wo);
foreach (['lv_main', 'sg_main'] as $db) $c->exec("DROP DATABASE IF EXISTS $db");
@unlink("$base/.env"); @rmdir($base);

// ---- Part B: the staging copy's side, with stubs -------------------------------------------------------------------------
$d = sys_get_temp_dir() . '/teamvet-standin-' . getmypid(); @mkdir($d);
copy("$app/lib/TeamVet.php", "$d/TeamVet.php");
foreach (glob(__DIR__ . '/stubs/*.php') as $s) copy($s, $d . '/' . basename($s));
file_put_contents("$d/Dispatcher.php", '<?php final class Dispatcher { const SCOPED_NOTE = \'Scoped pass: \'; public static $woke = 0; public static $done = 0;'
    . ' public static function wake($p, $j) { self::$woke++; } public static function standInDone($p, $j) { self::$done++; } }');
file_put_contents("$d/b.php", <<<'PHP'
<?php require 'TeamVet.php'; require 'Dispatcher.php';
// a role's last test: 'ok' passed; 'busy' not passed at a moment set per case; 'adv' an advocate (can't be tested)
class P extends PDO { function __construct(){} function prepare($q, $o=[]): PDOStatement|false { return new S($q); } }
class S extends PDOStatement { function __construct(public $q){} function execute($a=null): bool { if (str_starts_with($this->q, 'REPLACE INTO site_release_settings')) $GLOBALS['done'] = $a; $GLOBALS['k']=$a[0]??''; return true; }
  function fetch($m=0,$c=0,$o=0): mixed { $k = $GLOBALS['k']; if ($k==='vet:ok') return ['v'=>'{"ok":1}','who'=>'','at'=>'','tz'=>''];
    if ($k==='vet:busy' && isset($GLOBALS['busyAt'])) return ['v'=>'{"ok":0,"did":"its step failed"}','who'=>'','at'=>$GLOBALS['busyAt'],'tz'=>'']; return false; } }
$c = fn ($b) => $b ? 'yes' : 'no';
// 1. since: busy already ran (and failed) in this pass: not run again, counted not passed; nothing left: the tally kept for live
$GLOBALS['busyAt'] = gmdate('Y-m-d H:i:s', time() - 5); TeamRunner::$busy = true;
$out = TeamVet::standInStaging(new P, time() - 60); $last = substr($out, strrpos($out, "\n") + 1);
echo 'A1 ', $c(str_starts_with($last, 'Scoped pass: Test tickets: 3 active roles: 1 passed, 1 not passed (busy), 0 not run, 1 can\'t be tested (')), "\n";
echo 'A2 ', $c(str_contains($out, 'Busy: not passed earlier in this pass') && !str_contains($out, 'not run today')), "\n";
echo 'A3 ', $c(($GLOBALS['done'][0] ?? '') === 'done:team_vet_tick' && Dispatcher::$done === 1 && Dispatcher::$woke === 0), "\n";
$j = json_decode((string) ($GLOBALS['done'][1] ?? ''), true); echo 'A4 ', $c(is_array($j) && $j['line'] === substr($last, strlen('Scoped pass: ')) && $j['at'] >= time() - 5), "\n";
PHP);
$out = shell_exec('cd ' . escapeshellarg($d) . ' && php b.php 2>&1') ?? '';
ok(str_contains($out, "A1 yes"), 'staging: a role already tested since the ask isn\'t run again; the note is the tally of every active role ("Scoped pass: Test tickets: 3 active roles: 1 passed, 1 not passed (busy), …")', $out);
ok(str_contains($out, "A2 yes"), '… said as not passed earlier in this pass');
ok(str_contains($out, "A3 yes"), '… none left: the answer kept for live (done:team_vet_tick) and the ask cleared, not woken again');
ok(str_contains($out, "A4 yes"), '… the answer carries the note\'s tally and its moment');
foreach (glob("$d/*") as $f) @unlink($f); @rmdir($d);
// budget: runAll with a spent budget leaves the roles it didn't reach, said as left for the next run
$d = sys_get_temp_dir() . '/teamvet-budget-' . getmypid(); @mkdir($d);
copy("$app/lib/TeamVet.php", "$d/TeamVet.php");
foreach (glob(__DIR__ . '/stubs/*.php') as $s) copy($s, $d . '/' . basename($s));
file_put_contents("$d/c.php", <<<'PHP'
<?php require 'TeamVet.php';
class P extends PDO { function __construct(){} function prepare($q, $o=[]): PDOStatement|false { return new S($q); } }
class S extends PDOStatement { function __construct(public $q){} function execute($a=null): bool { $GLOBALS['k']=$a[0]??''; return true; } function fetch($m=0,$c=0,$o=0): mixed { return $GLOBALS['k']==='vet:ok' ? ['v'=>'{"ok":1}','who'=>'','at'=>'','tz'=>''] : false; } }
// a budget of 1 s, spent before the first role is reached (the roster's stub sleeps 2 s): busy is left
echo TeamVet::runAll(new P, TeamVet::BY_STANDIN, 1, 0), "\n";
PHP);
// the clock: run it in a process whose first role starts after the budget (a sleeping TeamRoster stub)
file_put_contents("$d/TeamRoster.php", '<?php final class TeamRoster { public static function all($p){ sleep(2); return [
 [\'slug\'=>\'founder\',\'name\'=>\'F\',\'kind\'=>\'founder\',\'status\'=>\'active\'], [\'slug\'=>\'adv\',\'name\'=>\'Adv\',\'kind\'=>\'advocate\',\'status\'=>\'active\'],
 [\'slug\'=>\'ok\',\'name\'=>\'Ok\',\'kind\'=>\'manager\',\'status\'=>\'active\'], [\'slug\'=>\'busy\',\'name\'=>\'Busy\',\'kind\'=>\'manager\',\'status\'=>\'active\']];}
 public static function steps($s){return [\'gate\'];} }');
$out = shell_exec('cd ' . escapeshellarg($d) . ' && php c.php 2>&1') ?? '';
ok(str_contains($out, "0 passed now, 0 not passed, 1 passed before, 1 can't be tested, 1 left for the next run") && str_contains($out, 'LOG: The Team\'s test, run at once for a verify: '), 'staging: a spent budget leaves the roles not reached "for the next run", logged as the test run at once', $out);
foreach (glob("$d/*") as $f) @unlink($f); @rmdir($d);

echo "\n$n checks, $fails failed\n";
exit($fails ? 1 : 0);
