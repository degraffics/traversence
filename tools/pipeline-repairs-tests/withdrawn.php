<?php
// tools/pipeline-repairs-tests/withdrawn.php — ticket #1136 (handoffs/pipeline-map-2026-12-11.md §3 S8, §5 order 13): a ticket whose
// own named release is withdrawn goes back to Building with its release cleared and the reason in its History; a fixed build that
// replaced it ("replaces") is never fought: the ticket names that build. On the real GaugeTasks (advance, on the queue's read, and
// the withdrawal's own event) and Releases::withdrawAs against MariaDB:
//   - withdrawn → Building, rel cleared, which release and why in its move, its History and a record; twice = no change;
//   - a resend under the same zip name (a newer release in flight) leaves it alone; a replacing build under another name: rel points at
//     it (and on to Confirmation when that build is live); a chain of fixed builds is followed;
//   - a live release, a release the site never took, and a pickup's release (not the ticket's own) are untouched;
//   - the event: GaugeTasks::onReleaseWithdrawn, and Releases::withdrawAs itself calls it; the way back: name a release again.
// Run: php tools/pipeline-repairs-tests/withdrawn.php <app folder>   (DB_HOST, DB_PORT, DB_USERNAME, DB_PASSWORD, DB_DATABASE: dropped and made again)
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); if (!is_file("$app/lib/GaugeTasks.php")) { fwrite(STDERR, "usage: php withdrawn.php <app folder>\n"); exit(2); }
putenv('TV_TEST=1');
$db = getenv('DB_DATABASE') ?: 'lv_main'; if (!preg_match('/^[a-z0-9_]+$/', $db)) exit(2);
$p0 = new PDO('mysql:host=' . (getenv('DB_HOST') ?: 'localhost') . ';port=' . (getenv('DB_PORT') ?: '3306') . ';charset=utf8mb4', getenv('DB_USERNAME') ?: 'tv', getenv('DB_PASSWORD') ?: 'tv', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$p0->exec("DROP DATABASE IF EXISTS `$db`"); $p0->exec("CREATE DATABASE `$db` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"); $p0 = null;
foreach (['Database', 'ControlLog', 'GaugeTasks', 'QueueTruth', 'QueueReview', 'QueueDispatch', 'PmCommand', 'DraftCheck', 'TaskCall', 'TeamRunner', 'Releases'] as $c) require_once "$app/lib/$c.php";
$pdo = Database::connection(); $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pass = 0; $fail = 0;
$ok = function (bool $b, string $w, $got = null) use (&$pass, &$fail) { if ($b) { $pass++; echo "  ok  $w\n"; } else { $fail++; echo "FAIL  $w" . ($got !== null ? ' — ' . json_encode($got, JSON_UNESCAPED_UNICODE) : '') . "\n"; } };
$pdo->exec("CREATE TABLE IF NOT EXISTS team_roster (id INT AUTO_INCREMENT PRIMARY KEY, slug VARCHAR(60))");
$pdo->exec("CREATE TABLE IF NOT EXISTS feature_switches (switch_key VARCHAR(60) PRIMARY KEY, state VARCHAR(10), share_pct INT DEFAULT 0, killed TINYINT DEFAULT 0, note VARCHAR(255), updated_by INT NULL, updated_at DATETIME)");
$pdo->exec("INSERT INTO feature_switches (switch_key, state, killed, updated_at) VALUES ('pm_task_calls', 'off', 0, UTC_TIMESTAMP())");   // no call is sent from this test
$pdo->exec("CREATE TABLE IF NOT EXISTS ai_batches (id INT AUTO_INCREMENT PRIMARY KEY, ticket INT, status VARCHAR(20), created_at DATETIME)");
GaugeTasks::ensure($pdo); ControlLog::ensure($pdo); QueueDispatch::ensure($pdo); QueueDispatch::ensureRecords($pdo); QueueTruth::ensure($pdo); QueueReview::ensure($pdo); TeamRunner::ensure($pdo); Releases::ensure($pdo);
$have = array_column($pdo->query('SHOW COLUMNS FROM control_gauge_tasks')->fetchAll(PDO::FETCH_ASSOC), 'Field');
if (!in_array('build_brief', $have, true)) $pdo->exec('ALTER TABLE control_gauge_tasks ADD COLUMN build_brief TEXT NULL');
TaskCall::$sender = fn (string $ev, array $p) => 'not sent (a test)'; TaskCall::$claims = fn () => [];

$tid = 148;
$mk = function (string $stage, string $rel) use ($pdo, &$tid): int {
    $id = ++$tid;
    $pdo->prepare("INSERT INTO control_gauge_tasks (id, gauge, item, what, why, source, kind, bucket, value, who, uid, ticket, stage, rel, goal, done_when, owner, session, at, stage_at)
        VALUES (?, 'area:records', ?, ?, 'why', '', 'fix', 'task', '', 't', 0, 'work', ?, ?, 'g', 'It reads right', 'Release line (session_x)', '', UTC_TIMESTAMP() - INTERVAL 9 DAY, UTC_TIMESTAMP() - INTERVAL 8 DAY)")
        ->execute([$id, 'Ticket ' . $id, 'Ticket ' . $id, $stage, $rel]);
    return $id;
};
$relNew = function (string $zip, string $state, array $log = []) use ($pdo): int {
    $pdo->prepare("INSERT INTO site_releases (title, state, zip_name, files, checks, log, live_at, created_at, updated_at) VALUES (?, ?, ?, '[]', '[]', ?, " . ($state === 'live' ? 'NOW()' : 'NULL') . ", NOW(), NOW())")
        ->execute(['Release ' . $zip, $state, $zip, json_encode(array_map(fn ($m) => ['at' => gmdate('c'), 'by' => 0, 'msg' => $m], $log))]);
    return (int) $pdo->lastInsertId();
};
$row = fn (int $id) => $pdo->query("SELECT * FROM control_gauge_tasks WHERE id = $id")->fetch(PDO::FETCH_ASSOC);
$moves = fn (int $id) => $pdo->query("SELECT from_stage, to_stage, who, why FROM control_gauge_task_moves WHERE task_id = $id ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
$recs = fn (int $id, string $like) => (int) $pdo->query("SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = $id AND body LIKE " . $pdo->quote($like))->fetchColumn();
$hist = fn (int $id) => implode("\n", array_column(GaugeTasks::history($pdo, $id), 'what'));

// 1. the stuck case (#149: releases-parallel.zip, release withdrawn; at Implementation since)
$t1 = $mk('implementation', 'releases-parallel.zip');
$r1 = $relNew('releases-parallel.zip', 'withdrawn', ['Planned.', 'Put on staging.', 'Withdrawn by itself: its checks on staging failed (the zip check: R14). Nothing on the live site changed; the session that built it sends a fixed build.']);
$w = GaugeTasks::relWithdrawn($pdo, 'releases-parallel.zip');
$ok(is_array($w) && $w['id'] === $r1 && $w['next'] === '' && str_starts_with($w['why'], 'Withdrawn by itself'), 'relWithdrawn: the newest release by that name is withdrawn, with its record\'s last line', $w);
GaugeTasks::queue($pdo);   // the catch-up: the queue's read (no hand migration)
$a = $row($t1); $m = $moves($t1);
$ok($a['stage'] === 'building' && $a['rel'] === '', 'a ticket at Implementation whose release was withdrawn is back at Building, its release cleared', [$a['stage'], $a['rel']]);
$ok(count($m) === 1 && $m[0]['from_stage'] === 'implementation' && $m[0]['to_stage'] === 'building' && str_contains($m[0]['why'], 'releases-parallel.zip (release #' . $r1 . ')') && str_contains($m[0]['why'], 'its checks on staging failed'), '… its move says which release and why', $m);
$ok(str_contains($hist($t1), 'Implementation → Building') && str_contains($hist($t1), 'releases-parallel.zip'), '… and so does its History');
$ok($recs($t1, 'Release withdrawn: its release releases-parallel.zip (release #' . $r1 . ') was withdrawn:%To put it back: queue.py release ' . $t1 . ' releases-parallel.zip%') === 1, '… and a record on the ticket, with the way back');
$ok($a['cleared_at'] === null && $a['undone_at'] === null && $a['owner'] === 'Release line (session_x)', '… nothing else on it changed (open, its owner kept)');
GaugeTasks::queue($pdo); GaugeTasks::queue($pdo);
$ok(count($moves($t1)) === 1 && $recs($t1, 'Release withdrawn:%') === 1 && $row($t1)['stage'] === 'building', 'read twice more: no change');

// 2. a resend under the same name is a release in flight: left alone
$t2 = $mk('implementation', 'pulse-one-dialog.zip');
$relNew('pulse-one-dialog.zip', 'withdrawn', ['Replaced by release #999, a fixed build, and withdrawn by itself.']); $relNew('pulse-one-dialog.zip', 'staged', ['Came from git.']);
$ok(GaugeTasks::relWithdrawn($pdo, 'pulse-one-dialog.zip') === null, 'relWithdrawn: a newer release under the same zip name is in flight: not withdrawn');
GaugeTasks::queue($pdo);
$ok($row($t2)['stage'] === 'implementation' && $row($t2)['rel'] === 'pulse-one-dialog.zip' && !$moves($t2), 'a resend under the same name: the ticket is left alone');

// 3. a fixed build under another name replaced it ("replaces"): the ticket names that build
$t3 = $mk('implementation', 'fix-a.zip');
$old = $relNew('fix-a.zip', 'withdrawn', ['Planned.']); $new = $relNew('fix-a-2.zip', 'staged');
$pdo->prepare('UPDATE site_releases SET log = ? WHERE id = ?')->execute([json_encode([['at' => 'x', 'by' => 0, 'msg' => 'Replaced by release #' . $new . ', a fixed build, and withdrawn by itself.']]), $old]);
GaugeTasks::queue($pdo);
$a = $row($t3);
$ok($a['stage'] === 'implementation' && $a['rel'] === 'fix-a-2.zip' && !$moves($t3), 'replaced by a fixed build: the ticket names the new zip and stays at Implementation', [$a['stage'], $a['rel']]);
$ok($recs($t3, 'Release withdrawn: its release fix-a.zip (release #' . $old . ') was withdrawn: replaced by release #' . $new . ' (fix-a-2.zip)%') === 1 && str_contains($hist($t3), 'being fixed in fix-a-2.zip'), '… said on the ticket and in its History');
$pdo->exec("UPDATE site_releases SET state = 'live', live_at = NOW() WHERE id = $new"); GaugeTasks::queue($pdo);
$ok($row($t3)['stage'] === 'confirmation', '… and when that build goes live it moves on to Confirmation, as any release');

// 4. a chain of fixed builds, the last one live already: followed, and on to Confirmation in the same read
$t4 = $mk('implementation', 'ch-1.zip');
$c1 = $relNew('ch-1.zip', 'withdrawn'); $c2 = $relNew('ch-2.zip', 'withdrawn'); $c3 = $relNew('ch-3.zip', 'live');
$pdo->prepare('UPDATE site_releases SET log = ? WHERE id = ?')->execute([json_encode([['msg' => 'Replaced by release #' . $c2 . ', a fixed build, and withdrawn by itself.']]), $c1]);
$pdo->prepare('UPDATE site_releases SET log = ? WHERE id = ?')->execute([json_encode([['msg' => 'Replaced by release #' . $c3 . ', a fixed build, and withdrawn by itself.']]), $c2]);
GaugeTasks::queue($pdo);
$ok($row($t4)['rel'] === 'ch-3.zip' && $row($t4)['stage'] === 'confirmation', 'a chain of fixed builds is followed to the one that stands (live: on to Confirmation)', [$row($t4)['rel'], $row($t4)['stage']]);
// … a chain that ends withdrawn: nothing stands, back to Building
$t4b = $mk('implementation', 'dd-1.zip'); $d1 = $relNew('dd-1.zip', 'withdrawn'); $d2 = $relNew('dd-2.zip', 'withdrawn', ['Withdrawn before it went live.']);
$pdo->prepare('UPDATE site_releases SET log = ? WHERE id = ?')->execute([json_encode([['msg' => 'Replaced by release #' . $d2 . ', a fixed build, and withdrawn by itself.']]), $d1]);
GaugeTasks::queue($pdo);
$ok($row($t4b)['rel'] === '' && $row($t4b)['stage'] === 'building', 'a replacing build that was withdrawn too: back to Building');

// 5. untouched: live, never taken, a pickup's release, a closed ticket
$t5 = $mk('implementation', 'live-one.zip'); $relNew('live-one.zip', 'live');
$t6 = $mk('implementation', 'never-taken.zip');
$t7 = $mk('building', ''); $relNew('picked.zip', 'withdrawn', ['Withdrawn before it went live.']);
$t8 = $mk('implementation', 'gone.zip'); $relNew('gone.zip', 'withdrawn', ['Withdrawn before it went live.']); $pdo->exec("UPDATE control_gauge_tasks SET undone_at = UTC_TIMESTAMP(), done_how = 'Withdrawn: test' WHERE id = $t8");
GaugeTasks::queue($pdo, [$t7 => ['session' => 's', 'release' => 'picked.zip']]);
$ok($row($t5)['stage'] === 'confirmation' && $row($t5)['rel'] === 'live-one.zip', 'a live release: Implementation → Confirmation, as before');
$ok($row($t6)['stage'] === 'implementation' && $row($t6)['rel'] === 'never-taken.zip', 'a release the site never took: left as it is (not withdrawn)');
$ok($row($t7)['stage'] === 'implementation' && $row($t7)['rel'] === '' && $recs($t7, 'Release withdrawn:%') === 0, 'a pickup\'s release is not the ticket\'s own: never cleared by this rule (as before)', $row($t7)['stage']);
$ok($row($t8)['rel'] === 'gone.zip' && !$moves($t8), 'a closed ticket is never touched');

// 6. named at Building and withdrawn before the queue read it: cleared, never moved to Implementation
$t9 = $mk('building', 'early.zip'); $relNew('early.zip', 'withdrawn', ['Withdrawn before it went live.']);
GaugeTasks::queue($pdo);
$ok($row($t9)['stage'] === 'building' && $row($t9)['rel'] === '' && !$moves($t9) && str_contains($hist($t9), 'release cleared: its release early.zip'), 'at Building with a withdrawn release: cleared with why, no stage move');

// 7. the event (R38): GaugeTasks::onReleaseWithdrawn, and Releases::withdrawAs calls it
$t10 = $mk('implementation', 'ev.zip'); $t11 = $mk('implementation', 'ev.zip'); $relNew('ev.zip', 'withdrawn', ['Withdrawn by itself: a review asked for changes. Nothing on the live site changed.']);
$n = GaugeTasks::onReleaseWithdrawn($pdo, 'ev.zip');
$ok($n === 2 && $row($t10)['stage'] === 'building' && $row($t11)['stage'] === 'building' && $row($t10)['rel'] === '', 'the event moves every ticket that names the zip at once, without a queue read', $n);
$ok(GaugeTasks::onReleaseWithdrawn($pdo, 'ev.zip') === 0 && GaugeTasks::onReleaseWithdrawn($pdo, 'live-one.zip') === 0 && GaugeTasks::onReleaseWithdrawn($pdo, '') === 0, '… again, or for a release not withdrawn: nothing');
$t12 = $mk('implementation', 'real.zip'); $rid = $relNew('real.zip', 'planned', ['Planned.']);
$said = '';
try { $rm = new ReflectionMethod('Releases', 'withdrawAs'); $rm->setAccessible(true); $said = (string) $rm->invoke(null, $pdo, Releases::get($pdo, $rid), 0, 'Withdrawn by itself: its checks on staging failed (a test)'); } catch (Throwable $x) { $said = 'threw: ' . $x->getMessage(); }
$ok(str_starts_with($said, 'Withdrawn.') && $row($t12)['stage'] === 'building' && $row($t12)['rel'] === '' && str_contains($moves($t12)[0]['why'] ?? '', 'its checks on staging failed (a test)'), 'Releases::withdrawAs (every withdrawal\'s path) sends its tickets back at once, with its own reason', [$said, $row($t12)['stage']]);
// replaceEarlier's order: the new build exists, then the old one is withdrawn "Replaced by release #N"
$t13 = $mk('implementation', 'rp.zip'); $o = $relNew('rp.zip', 'staged'); $nw = $relNew('rp-fixed.zip', 'planned');
try { $rm->invoke(null, $pdo, Releases::get($pdo, $o), 0, 'Replaced by release #' . $nw . ', a fixed build, and withdrawn by itself'); } catch (Throwable $x) { echo 'threw: ' . $x->getMessage() . "\n"; }
$ok($row($t13)['rel'] === 'rp-fixed.zip' && $row($t13)['stage'] === 'implementation' && !$moves($t13), 'a withdrawal by a replacing build (release.json "replaces") is not fought: the ticket names the new build');

// 8. the way back: a release named again moves it on
GaugeTasks::release($pdo, $t1, 'releases-parallel-2.zip', 'tester'); $relNew('releases-parallel-2.zip', 'planned'); GaugeTasks::queue($pdo);
$ok($row($t1)['stage'] === 'implementation' && $row($t1)['rel'] === 'releases-parallel-2.zip', 'a fixed build named on the ticket moves it to Implementation again');
GaugeTasks::release($pdo, $t9, 'early.zip', 'tester'); GaugeTasks::queue($pdo);
$ok($row($t9)['stage'] === 'building' && $row($t9)['rel'] === '', 'the withdrawn zip named again is cleared again, with why (never a silent hold)');

echo "\n$pass passed, $fail failed\n"; exit($fail ? 1 : 0);
