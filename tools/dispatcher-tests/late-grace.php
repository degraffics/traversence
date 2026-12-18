<?php
// #857, #2028: a job the one scheduler call runs isn't "late" by its old cron line's clock. It gets the call's grace (its class's
// turn plus a minute per run that held it back), is never "missing its line", and one the scheduler set aside is left to its own
// failure alarm. Run: php late-grace.php <root>/app   (test database lv_main)
declare(strict_types=1);
$app = $argv[1]; foreach (["DB_HOST" => "127.0.0.1", "DB_DATABASE" => "lv_main", "DB_USERNAME" => "tv", "DB_PASSWORD" => "tv"] as $k => $v) if (getenv($k) === false) putenv("$k=$v"); require_once $app . '/lib/Database.php'; require_once $app . '/lib/ControlAlarms.php'; require_once $app . '/lib/Dispatcher.php';
$pdo = Database::connection(); $pass = 0; $fail = 0;
$t = function (string $n, bool $ok, $got = null) use (&$pass, &$fail) { if ($ok) { $pass++; echo "  ok  $n\n"; } else { $fail++; echo "FAIL  $n" . ($got !== null ? ' — ' . $got : '') . "\n"; } };
// the check's seeding reads search_index_state; a test database without it (CI's lv_main, 2026-12-18, #761's withdrawal) gets it here
$pdo->exec('CREATE TABLE IF NOT EXISTS search_index_state (k VARCHAR(40) NOT NULL, v VARCHAR(200) NOT NULL DEFAULT \'\', v_long MEDIUMTEXT NULL, PRIMARY KEY (k))');
Scheduler::ensure($pdo); Dispatcher::ensure($pdo); ControlAlarms::ensure($pdo);
$jr = Database::t('job_runs'); $ds = Database::t('dispatch_state');
function reset_(PDO $pdo, int $minsAgo, string $job, string $mode) { $jr = Database::t('job_runs'); $pdo->exec("DELETE FROM $jr"); $pdo->exec('DELETE FROM ' . Database::t('dispatch_state'));
    $pdo->prepare("INSERT INTO $jr (job, started_at, finished_at, ok, note) VALUES (?, NOW() - INTERVAL $minsAgo MINUTE, NOW() - INTERVAL $minsAgo MINUTE, 1, '')")->execute([$job]);
    Dispatcher::setMode($pdo, $mode); }
function open_(PDO $pdo, string $key): bool { $st = $pdo->query("SELECT COUNT(*) FROM " . Database::t('control_alarms') . " WHERE akey = " . $pdo->quote($key) . " AND cleared_at IS NULL"); return (int) $st->fetchColumn() > 0; }
$k = 'joblate:team_tick';
// 1 · measuring (cron lines): 11 minutes on a 5-minute job is late, as before
reset_($pdo, 11, 'team_tick', 'measure'); ControlAlarms::tick($pdo); $t('measuring: 11 min on team_tick is late (unchanged)', open_($pdo, $k));
// 2 · switched over: the call's grace (45 s kill + 0 deferred) keeps 11 min late still (10 + 0.75 < 11)
reset_($pdo, 11, 'team_tick', 'run'); ControlAlarms::tick($pdo); $t('switched over: 11 min is still late', open_($pdo, $k));
// 3 · held back 5 runs: grace 45 + 300 s: 11 min is within 10 min + 5 + 0.75
reset_($pdo, 11, 'team_tick', 'run'); $pdo->prepare("INSERT INTO $ds (job, deferred, updated_at) VALUES ('team_tick', 5, 0)")->execute();
$t('graceFor: kill timer + a minute per deferral', Dispatcher::graceFor($pdo, 'team_tick') === 45 + 300, (string) Dispatcher::graceFor($pdo, 'team_tick'));
ControlAlarms::tick($pdo); $t('switched over, held back 5 runs: 11 min is not raised', !open_($pdo, $k));
$t('deferNote names the held-back runs', str_contains(Dispatcher::deferNote($pdo, 'team_tick'), 'held back 5'));
// 4 · recovery: a late alarm clears by itself when it starts
reset_($pdo, 13, 'team_tick', 'run'); ControlAlarms::tick($pdo); $a = open_($pdo, $k);
$pdo->prepare("INSERT INTO $jr (job, started_at, finished_at, ok, note) VALUES ('team_tick', NOW(), NOW(), 1, '')")->execute(); ControlAlarms::tick($pdo);
$t('late then started: raised, then closed by itself', $a && !open_($pdo, $k));
// 5 · set aside: no late alarm (its failure alarm says it)
reset_($pdo, 30, 'team_tick', 'run'); $pdo->prepare("INSERT INTO $ds (job, aside_until, updated_at) VALUES ('team_tick', ?, 0)")->execute([time() + 600]);
ControlAlarms::tick($pdo); $t('set aside: not also late', !open_($pdo, $k)); $t('deferNote says set aside', str_contains(Dispatcher::deferNote($pdo, 'team_tick'), 'set aside'));
// 6 · a job with no class: no grace
$t('no class, no grace', Dispatcher::graceFor($pdo, 'no_such_job') === 0);
echo "\n$pass passed, $fail failed\n"; exit($fail ? 1 : 0);
