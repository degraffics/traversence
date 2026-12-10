<?php
// #604 (queue move 1159, item 2; the regression of release #445): the Team's runner can never be blocked by a run that never ended.
// Live, 2026-12-09: after the switch went on at 16:17 UTC every team_tick said "Another run is going" — GET_LOCK('team_tick') was
// held by a connection whose run never finished (no team_runs row after 15:17 UTC), and draftBatch read every Building ticket's
// files from the live mirror (20 s a read, skipped tickets retried each run) before the budgeted loop, holding that lock.
// Checks: the lock is a lease row (team_settings 'tick_lock') per database; a fresh one held means "Another run"; one older than
// LOCK_STALE_S is taken over with "Stale lock cleared" (its words and the logbook); a run that exits gives it back (shutdown);
// a run whose lease was taken over stops (renew false); nested takes are given back by the outermost; MySQL's old
// GET_LOCK('team_tick') held elsewhere blocks nothing; draftBatch collects at most draft_collects (Thresholds) tickets a run, P1 and newest
// first, resumes after where it stopped, never re-collects a waiting ticket whose words are unchanged, and stops at the budget;
// mirror reads get the budget left as their timeout; every step before the loop is inside the budget; TeamVet uses the lease.
// Run: php tick-lease.php <root>/app   (it resets lv_main; MariaDB or MySQL, user tv/tv; a .env naming DB_DATABASE=lv_main)
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); if (!is_dir($app . '/lib')) { fwrite(STDERR, "usage: php tick-lease.php <root>/app\n"); exit(2); }
putenv('TV_TEST=1');
require_once $app . '/lib/Database.php';
$pdo = Database::connection(); $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('DROP DATABASE IF EXISTS lv_main'); $pdo->exec('CREATE DATABASE lv_main CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'); $pdo->exec('USE lv_main');
$pdo->exec("CREATE TABLE team_roster (id INT AUTO_INCREMENT PRIMARY KEY, slug VARCHAR(60))");
$pdo->exec("CREATE TABLE feature_switches (switch_key VARCHAR(60) PRIMARY KEY, state VARCHAR(10), share_pct INT DEFAULT 0, killed TINYINT DEFAULT 0, note VARCHAR(255), updated_by INT NULL, updated_at DATETIME)");
$pdo->exec("CREATE TABLE control_ticket_sessions (id INT AUTO_INCREMENT PRIMARY KEY, task_id INT, session VARCHAR(80), role VARCHAR(60), kind VARCHAR(20), body TEXT, answered_at DATETIME NULL, at DATETIME NULL)");
$pdo->exec("CREATE TABLE ai_batches (id INT AUTO_INCREMENT PRIMARY KEY, ticket INT, status VARCHAR(20))");
require_once $app . '/lib/TeamRunner.php'; require_once $app . '/lib/DraftCheck.php'; require_once $app . '/lib/Switches.php';
TeamRunner::ensure($pdo);
$pass = 0; $fail = 0;
$t = function (string $n, bool $ok, $got = null) use (&$pass, &$fail) { if ($ok) { $pass++; echo "  ok  $n\n"; } else { $fail++; echo "FAIL  $n" . ($got !== null ? ' — ' . json_encode($got, JSON_UNESCAPED_UNICODE) : '') . "\n"; } };
$row = fn () => $pdo->query("SELECT * FROM team_settings WHERE k = 'tick_lock'")->fetch(PDO::FETCH_ASSOC) ?: null;
$deadline = new ReflectionProperty(TeamRunner::class, 'deadline'); $deadline->setAccessible(true);
$lib = $app . '/lib';
$child = function (string $code) use ($lib) {   // another run: a separate PHP process on its own connection
    $f = tempnam(sys_get_temp_dir(), 'tl') . '.php';
    file_put_contents($f, "<?php declare(strict_types=1); putenv('TV_TEST=1'); require '$lib/Database.php'; require '$lib/TeamRunner.php'; \$pdo = Database::connection(); $code");
    $out = (string) shell_exec('php ' . escapeshellarg($f) . ' 2>&1'); @unlink($f); return trim($out);
};

// 1. the lease: taken, held, given back; per database (a table, not MySQL's server-wide GET_LOCK)
$t('a lock is taken when none is held', TeamRunner::lock($pdo, 'test') && $row() !== null && TeamRunner::holds($pdo));
$t('… and a second run is refused while it is fresh', $child('echo TeamRunner::lock($pdo, "child") ? "took" : "refused";') === 'refused');
TeamRunner::unlock($pdo);
$t('… given back: the row is gone', $row() === null && !TeamRunner::holds($pdo));
$t('nested takes in one request (a test step\'s event): given back by the outermost only', TeamRunner::lock($pdo, 'outer') && TeamRunner::lock($pdo, 'inner') && (TeamRunner::unlock($pdo) || true) && $row() !== null && (TeamRunner::unlock($pdo) || true) && $row() === null);

// 2. a run that exits without giving it back: the shutdown gives it back
$t('a run that exits mid-run gives its lock back (shutdown)', $child('TeamRunner::lock($pdo, "child"); exit(0);') === '' && $row() === null);

// 3. a run that hangs or is killed: fresh, it blocks; past LOCK_STALE_S, the next run takes it over and says so
$pdo->exec("INSERT INTO team_settings (k, v, who, at) VALUES ('tick_lock', 'deadbeefdeadbeef', 'the runner (team_tick)', UTC_TIMESTAMP())");
$c = 'x'; $t('a fresh lock held by another run: refused, nothing cleared', !TeamRunner::lock($pdo, 'test', $c) && $c === '' && $row()['v'] === 'deadbeefdeadbeef');
$pdo->exec("UPDATE team_settings SET at = UTC_TIMESTAMP() - INTERVAL " . (TeamRunner::LOCK_STALE_S + 20) . " SECOND WHERE k = 'tick_lock'");
$c = ''; $took = TeamRunner::lock($pdo, 'test', $c);
$t('a stale lock (older than LOCK_STALE_S) is taken over', $took && $row()['v'] !== 'deadbeefdeadbeef' && TeamRunner::holds($pdo));
$t('… recorded: "Stale lock cleared" with its holder and age', str_starts_with($c, 'Stale lock cleared: the runner (team_tick) took it at') && str_contains($c, (string) TeamRunner::LOCK_STALE_S), $c);
$t('… and in the board\'s logbook', (int) $pdo->query("SELECT COUNT(*) FROM control_log WHERE what LIKE '%Stale lock cleared%'")->fetchColumn() === 1);
// the old run, if it wakes: its lease was taken, so it stops
$pdo->exec("UPDATE team_settings SET v = 'someoneelse00000' WHERE k = 'tick_lock'");
$t('a run whose lease was taken over: renew says no (it stops)', !TeamRunner::renew($pdo) && !TeamRunner::holds($pdo));
$pdo->exec("DELETE FROM team_settings WHERE k = 'tick_lock'");
$lease = new ReflectionProperty(TeamRunner::class, 'lease'); $lease->setAccessible(true); $lease->setValue(null, '');
$depth = new ReflectionProperty(TeamRunner::class, 'depth'); $depth->setAccessible(true); $depth->setValue(null, 0);
$t('a stale lock taken over by another process, which then exits: the next run takes it fresh', (function () use ($pdo, $child, $row) {
    $pdo->exec("INSERT INTO team_settings (k, v, who, at) VALUES ('tick_lock', 'old0old0old0old0', 'x', UTC_TIMESTAMP() - INTERVAL 999 SECOND)");
    $a = $child('echo TeamRunner::lock($pdo, "a") ? "took" : "refused"; sleep(1);');   // exits: gives it back
    $b = TeamRunner::lock($pdo, 'b'); $ok = str_ends_with($a, 'took') && $b; TeamRunner::unlock($pdo); return $ok && $row() === null;
})());

// 4. the regression: MySQL's GET_LOCK('team_tick') held by a stuck connection blocks nothing now
$stuck = new PDO('mysql:host=127.0.0.1;dbname=lv_main', 'tv', 'tv'); $stuck->query("SELECT GET_LOCK('team_tick', 0)");
Switches::set($pdo, 'team_runner', 'on', 0, false, 'test', 1);
try { $out = TeamRunner::tick($pdo); } catch (Throwable $x) { $out = 'threw: ' . $x->getMessage(); }
$t('with GET_LOCK(\'team_tick\') held elsewhere (the stuck run of 2026-12-09), a tick still runs', !str_contains($out, 'Another run'), $out);
$t('… and gives its lease back at the end', $row() === null);
$stuck->query("SELECT RELEASE_LOCK('team_tick')"); $stuck = null;
$pdo->exec("INSERT INTO team_settings (k, v, who, at) VALUES ('tick_lock', 'live0live0live00', 'the runner (team_tick)', UTC_TIMESTAMP())");
$t('a tick while another run holds a fresh lease: "Another run is going", and its lease is untouched', str_contains(TeamRunner::tick($pdo), 'Another run is going') && $row()['v'] === 'live0live0live00');
$pdo->exec("UPDATE team_settings SET at = UTC_TIMESTAMP() - INTERVAL 600 SECOND WHERE k = 'tick_lock'");
try { $out = TeamRunner::tick($pdo); } catch (Throwable $x) { $out = 'threw: ' . $x->getMessage(); }
$t('a tick after a stale lease: clears it, runs, and its first line says "Stale lock cleared"', str_starts_with($out, 'Stale lock cleared') && $row() === null, $out);

// 5. draftBatch: bounded, resumes, waits, never past the budget
$tk = function (int $id, int $prio = 2) { return ['id' => $id, 'ticket' => 'work', 'stage' => 'building', 'state' => 'open', 'priority' => $prio, 'goal' => 'g' . $id, 'what' => 'w' . $id, 'done_when' => 'd', 'build_brief' => 'Change app/lib/F' . $id . '.php', 'in_scope' => 'app/lib/F' . $id . '.php', 'cleared_at' => null, 'undone_at' => null]; };
$q = []; for ($i = 1; $i <= 8; $i++) $q[] = $tk($i, $i === 3 ? 1 : 2);
$reads = []; $down = function (string $p) use (&$reads) { $reads[] = $p; return [503, null]; };   // the mirror doesn't answer
$out = TeamRunner::draftBatch($pdo, 0, $q, $down);
$first = $reads;
$t('at most draft_collects (Thresholds) tickets collected a run (3), each read once', count($reads) === DraftCheck::lim('draft_collects') && $out === '', $reads);
$t('… P1 first, then newest first', $first === ['app/lib/F3.php', 'app/lib/F8.php', 'app/lib/F7.php'], $first);
$reads = []; TeamRunner::draftBatch($pdo, 0, $q, $down);
$t('the next run starts after where it stopped, and doesn\'t re-collect the waiting ones', $reads === ['app/lib/F6.php', 'app/lib/F5.php', 'app/lib/F4.php'], $reads);
$reads = []; TeamRunner::draftBatch($pdo, 0, $q, $down); TeamRunner::draftBatch($pdo, 0, $q, $down);
$t('… round the list: every ticket gets its turn, then none is re-collected while it waits', $reads === ['app/lib/F2.php', 'app/lib/F1.php'], $reads);
$pdo->exec("UPDATE team_settings SET v = JSON_SET(v, '$.until', 0) WHERE k = 'tick_draft:5'");
$reads = []; TeamRunner::draftBatch($pdo, 0, $q, $down);
$t('… once its wait has passed, it is tried again', $reads === ['app/lib/F5.php'], $reads);
$q2 = $q; $q2[0]['build_brief'] .= ' (edited)';
$reads = []; TeamRunner::draftBatch($pdo, 0, $q2, $down);
$t('… and a ticket whose words changed is tried at once', in_array('app/lib/F1.php', $reads, true), $reads);
$pdo->exec("DELETE FROM team_settings WHERE k LIKE 'tick_draft%'");
$deadline->setValue(null, time() - 1);
$reads = []; TeamRunner::draftBatch($pdo, 0, $q, $down);
$t('past the budget: nothing is collected', $reads === [], $reads);
$deadline->setValue(null, time() + 2); $reads = [];
$slow = function (string $p) use (&$reads) { $reads[] = $p; sleep(3); return [503, null]; };
$s0 = time(); TeamRunner::draftBatch($pdo, 0, $q, $slow);
$t('a slow mirror: it stops at the budget (one read, not three)', count($reads) === 1 && time() - $s0 < 5, [$reads, time() - $s0]);
$deadline->setValue(null, 0);
$t('the default read gets the budget left as its timeout', str_contains((string) file_get_contents($lib . '/TeamRunner.php'), 'DraftCheck::mirrorRead($p, (int) max(1, min(20, self::left())))') && str_contains((string) file_get_contents($lib . '/DraftCheck.php'), 'CURLOPT_TIMEOUT => max(1, min(20, $timeout))'));
$noBrief = $tk(20); $noBrief['build_brief'] = '';
$reads = []; TeamRunner::draftBatch($pdo, 0, [$noBrief], $down);
$t('a ticket that can\'t be drafted (no Brief) goes back to the PM and reads nothing from the mirror', $reads === []);

// 6. the tick: every step before its loop is inside the budget, the stop is recorded as the job's note
$src = (string) file_get_contents($lib . '/TeamRunner.php');
$a = strpos($src, 'public static function tick('); $tick = substr($src, $a, strpos($src, 'public static function budgetWords(') - $a);
$t('tick: fence, lanes, settling and drafts each start only inside the budget', preg_match_all('/if \(!self::over\(\)\) \{ \$phase = /', $tick) === 4);
$t('tick and the role test: no MySQL GET_LOCK(\'team_tick\'), the lease instead', !preg_match("/GET_LOCK\('team_tick'/", $tick) && !str_contains((string) file_get_contents($lib . '/TeamVet.php'), "GET_LOCK('team_tick'") && str_contains((string) file_get_contents($lib . '/TeamVet.php'), 'TeamRunner::lock($pdo'));
$t('a stop at the budget says why, in the job\'s note (the last line)', str_starts_with(TeamRunner::budgetWords(41, 'batch drafts'), 'Stopped at its time budget (40 s; 41 s in, during batch drafts)') && str_contains($tick, "\$stop !== '' ? [\$stop] : []"));
$t('the budget sits well inside the lease (a live run is never taken for stale)', TeamRunner::TICK_BUDGET_S + 20 + 20 < TeamRunner::LOCK_STALE_S);
$t('rotate: after a ticket, wrapping; unknown: as is', array_column(TeamRunner::rotate([['id' => 1], ['id' => 2], ['id' => 3]], 2), 'id') === [3, 1, 2] && array_column(TeamRunner::rotate([['id' => 1], ['id' => 2]], 9), 'id') === [1, 2]);

echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
