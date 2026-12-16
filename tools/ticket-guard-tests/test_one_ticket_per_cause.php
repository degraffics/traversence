<?php
// #2031 (Jason, 2026-12-16: "a ticket should not spawn multiple tickets that clog the queue"): a system state about a ticket is a state and a
// record on THAT ticket, never a new ticket; at most one open system ticket per cause; a path spawning tickets is alarmed and paused.
// The ticket's Done when, one check each:
//   1. a late (guard:s:) ticket gains a condition and a record, and no ticket is opened;
//   2. over cost: the first trip opens one cause ticket; a second ticket's trip of the same kind opens none and is said on it; both paused;
//      lifting one keeps the shared cause open (its other pause stands); lifting the last closes it;
//   3. a second check on the same subject and kind updates the open ticket ("Seen again"), never a second;
//   4. a check, Unstick or split never targets a system-made ticket about a ticket or a guard's cause ticket (no nesting): refused, said on it;
//   5. the privacy and 0066 check and the Tier 4 data review are steps and records on the ticket itself: no ticket opened;
//   6. the growth check: a simulated flood from one path is alarmed (one ticket) and paused; what it would open is said there; closing it lifts;
//   7. a session's queue move and a person's ticket never pass the guard.
// Real classes on a test MariaDB:  DB_HOST=127.0.0.1 DB_DATABASE=lv_tg DB_USERNAME=… DB_PASSWORD=… php tools/ticket-guard-tests/test_one_ticket_per_cause.php <root>/app
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); if (!is_dir($app . '/lib')) { fwrite(STDERR, "usage: php test_one_ticket_per_cause.php <root>/app\n"); exit(2); }
putenv('TV_TEST=1'); putenv('ANTHROPIC_API_KEY=test-key');
require_once $app . '/lib/Database.php';
$pdo = Database::connection(); $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$db = getenv('DB_DATABASE') ?: 'lv_tg'; if ($db === 'lv_main' || !preg_match('/^lv_/', $db)) { fwrite(STDERR, "a test database (lv_…) only\n"); exit(2); }
$pdo->exec("DROP DATABASE IF EXISTS `$db`"); $pdo->exec("CREATE DATABASE `$db` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"); $pdo->exec("USE `$db`");
$pdo->exec("CREATE TABLE team_roster (id INT AUTO_INCREMENT PRIMARY KEY, slug VARCHAR(60))");
$pdo->exec("CREATE TABLE feature_switches (switch_key VARCHAR(60) PRIMARY KEY, state VARCHAR(10), share_pct INT DEFAULT 0, killed TINYINT DEFAULT 0, note VARCHAR(255), updated_by INT NULL, updated_at DATETIME)");
$pdo->exec("CREATE TABLE site_releases (id INT AUTO_INCREMENT PRIMARY KEY, zip_name VARCHAR(160) NOT NULL, state VARCHAR(20) NOT NULL, at DATETIME NULL)");
$pdo->exec('CREATE TABLE IF NOT EXISTS search_index_state (k VARCHAR(190) PRIMARY KEY, v VARCHAR(200), v_long MEDIUMTEXT NULL)');
foreach (['ControlLog', 'GaugeTasks', 'QueueDispatch', 'QueueReview', 'QueueTruth', 'TaskCall', 'TeamRunner', 'Switches', 'FlowGuard', 'TicketGuard'] as $c) require_once $app . '/lib/' . $c . '.php';
GaugeTasks::ensure($pdo); QueueDispatch::ensure($pdo); QueueDispatch::ensureRecords($pdo); TeamRunner::ensure($pdo); QueueReview::ensure($pdo); QueueTruth::ensure($pdo); ControlLog::ensure($pdo);
foreach (['build_brief' => 'TEXT NULL', 'due_on' => 'DATE NULL'] as $col => $def) if (!$pdo->query("SHOW COLUMNS FROM control_gauge_tasks LIKE '$col'")->fetch()) $pdo->exec("ALTER TABLE control_gauge_tasks ADD COLUMN $col $def");
try { Switches::fresh($pdo); } catch (Throwable $x) {}
$fails = 0; $ok = function (string $n, bool $c, $got = null) use (&$fails) { echo ($c ? 'PASS ' : 'FAIL ') . $n . (!$c && $got !== null ? ' — ' . mb_substr(json_encode($got, JSON_UNESCAPED_UNICODE), 0, 300) : '') . "\n"; if (!$c) $fails++; };
TaskCall::$sender = fn (string $ev, array $p) => '';
$count = fn () => (int) $pdo->query('SELECT COUNT(*) FROM control_gauge_tasks')->fetchColumn();
$recs = function (int $id, string $like) use ($pdo) { $st = $pdo->prepare('SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = ? AND body LIKE ?'); $st->execute([$id, $like]); return (int) $st->fetchColumn(); };
$person = fn (string $what) => GaugeTasks::add($pdo, 'area:alarms', $what, 'e2e', 'Jason', 'Jason', 7);
$close = fn (int $id) => $pdo->prepare('UPDATE control_gauge_tasks SET cleared_at = UTC_TIMESTAMP() WHERE id = ?')->execute([$id]);

$a = $person('Work ticket A'); $b = $person('Work ticket B');

// 1. late: a condition and a record on the ticket, no ticket
$n0 = $count();
$c0 = FlowGuard::trip($pdo, FlowMeasures_SLOW() . $a . ':building', $a, '', 'Urgent at Build for 50 min, past its expected 30 min', FlowGuard::LANE_FLOW, 'Guard rail: #' . $a . ' past its Build time', 'words');
$ok('1. a late ticket opens no ticket', $c0 === 0 && $count() === $n0, [$c0, $count(), $n0]);
$ok('1. … it gains the condition (its guard key) and a record', FlowGuard::get($pdo, 'guard:s:' . $a . ':building') !== null && $recs($a, 'Past its time:%') === 1);
FlowGuard::trip($pdo, 'guard:s:' . $a . ':building', $a, '', 'again', FlowGuard::LANE_FLOW, 'x');
$ok('1. … tripped again: still nothing opened, said once', $count() === $n0 && $recs($a, 'Past its time:%') === 1);

// 2. over cost: one cause ticket per kind of trip
$t1 = 'Guard rail: #' . $a . '\'s calls cost past the norm'; $t2 = 'Guard rail: #' . $b . '\'s calls cost past the norm';
$c1 = FlowGuard::trip($pdo, 'guard:t:' . $a, $a, 'apply', 'its calls cost $9', FlowGuard::LANE_FLOW, $t1);
$n1 = $count();
$c2 = FlowGuard::trip($pdo, 'guard:t:' . $b, $b, 'apply', 'its calls cost $8', FlowGuard::LANE_FLOW, $t2);
$ok('2. the first over-cost trip opens one cause ticket', $c1 > 0 && $n1 === $n0 + 1, [$c1, $n1, $n0]);
$ok('2. … a second ticket\'s trip of the same kind opens none: the same cause ticket', $c2 === $c1 && $count() === $n1, [$c2, $count()]);
$ok('2. … its title names no ticket', !str_contains((string) GaugeTasks::task($pdo, $c1)['what'], '#'), GaugeTasks::task($pdo, $c1)['what']);
$ok('2. … the second offender is said on the cause ticket', $recs($c1, 'Also tripped on #' . $b . '%') === 1);
$ok('2. … both offenders are paused, with a record each', str_starts_with(FlowGuard::pausedWhy($pdo, $a, 'apply'), FlowGuard::PAUSED) && str_starts_with(FlowGuard::pausedWhy($pdo, $b, 'apply'), FlowGuard::PAUSED) && $recs($a, 'Guard rail tripped:%') === 1 && $recs($b, 'Guard rail tripped:%') === 1);
$ok('2. … the proving set\'s review never holds a shared cause ticket', QueueReview::escalationRuns(GaugeTasks::task($pdo, $c1), [$a]));
FlowGuard::lift($pdo, 'guard:t:' . $a, 'e2e: re-measured');
$ok('2. lifting one pause keeps the shared cause open (the other still stands)', GaugeTasks::task($pdo, $c1)['cleared_at'] === null && $recs($c1, 'Lifted on #' . $a . '%') === 1);
FlowGuard::staleCauses($pdo);
$ok('2. … the sweep keeps it open too', GaugeTasks::task($pdo, $c1)['cleared_at'] === null);
FlowGuard::lift($pdo, 'guard:t:' . $b, 'e2e: re-measured');
$ok('2. lifting the last closes it by itself', GaugeTasks::task($pdo, $c1)['cleared_at'] !== null);
$c3 = FlowGuard::trip($pdo, 'guard:t:' . $a, $a, 'apply', 'a runaway loop', FlowGuard::LANE_FLOW, 'Guard rail: a runaway loop of apply calls on #' . $a);
$ok('2. a different kind of trip is a different cause', $c3 > 0 && $c3 !== $c1);

// 3. one open per path and subject
$src = TeamRunner::SIMPLE_SOURCE . $a . ')';
$s1 = GaugeTasks::add($pdo, 'area:alarms', 'Split from task #' . $a . ': part one', 'e2e', $src, 'Jason', 0, '', 'work', $a);
$n3 = $count();
$s2 = GaugeTasks::add($pdo, 'area:alarms', 'Split from task #' . $a . ': part two', 'e2e', $src, 'Jason', 0, '', 'work', $a);
$ok('3. a second split of the same ticket updates the open one', $s2 === $s1 && $count() === $n3 && $recs($s1, 'Seen again on #' . $a . '%') === 1, [$s1, $s2]);
$close($s1);
$s3 = GaugeTasks::add($pdo, 'area:alarms', 'Split from task #' . $a . ': part three', 'e2e', $src, 'Jason', 0, '', 'work', $a);
$ok('3. … once it is closed, a new one may open', $s3 !== $s1 && $s3 > 0);

// 4. no nesting
$n4 = $count(); $err = '';
try { GaugeTasks::add($pdo, 'area:alarms', 'Split from task #' . $s3 . ': x', 'e2e', TeamRunner::SIMPLE_SOURCE . $s3 . ')', 'Jason', 0, '', 'work', $s3); } catch (Throwable $x) { $err = $x->getMessage(); }
$ok('4. a split of a system-made ticket about a ticket is refused', str_starts_with($err, 'Not opened') && $count() === $n4, $err);
$ok('4. … and said on it', $recs($s3, 'Not opened (#2031%') === 1);
$err = '';
try { GaugeTasks::add($pdo, 'area:alarms', 'Privacy and 0066 check for task #' . $c3 . ': x', 'e2e', TeamRunner::PRIVACY_SOURCE . $c3 . ')', 'Jason', 0, '', 'work', $c3); } catch (Throwable $x) { $err = $x->getMessage(); }
$ok('4. a check of a guard\'s cause ticket is refused', str_starts_with($err, 'Not opened') && $count() === $n4, $err);
$ok('4. … no privacy proposal and no stall on a nested ticket', TeamRunner::systemNested(GaugeTasks::task($pdo, $c3)) && TeamRunner::stallFor($pdo, GaugeTasks::task($pdo, $c3)) === null);
$ok('4. … a person\'s ticket is not nested', !TeamRunner::systemNested(GaugeTasks::task($pdo, $a)));
$aud = GaugeTasks::auditOpen($pdo, 'e2e:finding', 'A finding', 'e2e', 2, 'the site audit');
$fix = GaugeTasks::auditConfirm($pdo, $aud, 'the daily audit');
$ok('4. an audit\'s confirmation still opens its Fix ticket (its designed child)', $fix > 0 && $fix !== $aud);

// 5. privacy and Tier 4 data: on the ticket itself
$pdo->prepare("INSERT INTO team_runs (at, role, task_id, step, state, proposal) VALUES (UTC_TIMESTAMP(), 'privacy-guards', ?, 'privacy', 'proposed', ?)")
    ->execute([$b, json_encode(['check' => ['checks' => ['No held name shows on the card', 'No pin on a nation\'s land'], 'surfaces' => ['the card']]])]);
$rid = (int) $pdo->lastInsertId(); $n5 = $count();
$said = TeamRunner::accept($pdo, $rid, 'Jason');
$ok('5. the privacy check opens no ticket', $count() === $n5 && str_contains($said, 'No check ticket'), $said);
$ok('5. … its checks are steps on the ticket, with a record', count(GaugeTasks::steps($pdo, $b)) === 2 && $recs($b, 'Privacy and 0066 check accepted%') === 1, GaugeTasks::steps($pdo, $b));
$pdo->prepare("INSERT INTO team_runs (at, role, task_id, step, state, proposal) VALUES (UTC_TIMESTAMP(), 'cio', ?, 'tier4-data', 'proposed', ?)")
    ->execute([$b, json_encode(['territories' => ['private data'], 'check' => ['Prior Ruling Check: 0066']])]);
$said = TeamRunner::accept($pdo, (int) $pdo->lastInsertId(), 'Jason');
$ok('5. the Tier 4 data review opens no ticket, said on it', $count() === $n5 && $recs($b, 'Tier 4 review accepted%') === 1, $said);

// 6. the growth check
$lim = TicketGuard::limit($pdo); $path = TicketGuard::path('the release watch (#200)'); $ids = [];
for ($i = 1; $i <= $lim; $i++) $ids[] = GaugeTasks::add($pdo, 'area:releases', 'Release flood ' . $i, 'e2e', 'the release watch (#200)', 'the release watch', 0);
$ok('6. up to the limit nothing is paused', TicketGuard::paused($pdo, $path) === null && count(array_unique($ids)) === $lim);
$n6 = $count();
GaugeTasks::add($pdo, 'area:releases', 'Release flood ' . ($lim + 1), 'e2e', 'the release watch (#200)', 'the release watch', 0);
$held = TicketGuard::paused($pdo, $path);
$ok('6. one past it: the path is paused and ONE alarm ticket opened', $held !== null && $count() === $n6 + 2 && str_starts_with((string) GaugeTasks::task($pdo, (int) $held['ticket'])['source'], TicketGuard::SOURCE), $held);
$err = '';
try { GaugeTasks::add($pdo, 'area:releases', 'Release flood more', 'e2e', 'the release watch (#200)', 'the release watch', 0); } catch (Throwable $x) { $err = $x->getMessage(); }
$ok('6. while paused nothing more opens; it is said on the alarm ticket', str_starts_with($err, 'Paused') && $count() === $n6 + 2 && $recs((int) $held['ticket'], 'Held while this path is paused%') === 1, $err);
try { GaugeTasks::add($pdo, 'area:releases', 'Release flood more', 'e2e', 'the release watch (#200)', 'the release watch', 0); } catch (Throwable $x) {}
$ok('6. … the same held ticket retried next tick is said once', $recs((int) $held['ticket'], 'Held while this path is paused%') === 1);
$ok('6. … another path still opens', GaugeTasks::add($pdo, 'area:records', 'Fix the scheduled job x', 'e2e', 'the scheduler (#608)', 'the scheduler (the site)', 0) > 0);
$close((int) $held['ticket']);
$ok('6. closing the alarm ticket lifts the pause', GaugeTasks::add($pdo, 'area:releases', 'Release after the lift', 'e2e', 'the release watch (#200)', 'the release watch', 0) > 0 && TicketGuard::paused($pdo, $path) === null);

// 7. sessions and people never pass the guard
$n7 = $count();
for ($i = 1; $i <= $lim + 5; $i++) GaugeTasks::add($pdo, 'area:queue', 'A session ticket ' . $i, 'e2e', '', 'CEO (session_01abc)', 0, '', 'work', $a);
$ok('7. a session\'s queue moves are never deduped or paused', $count() === $n7 + $lim + 5 && TicketGuard::all($pdo) === []);
$ok('7. … a person\'s ticket never counts', !TicketGuard::systemMade('Jason', 7) && !TicketGuard::systemMade('research/ai-results/618-queue-review/apply.json', 0) && TicketGuard::systemMade('the release watch (#200)', 0, 'the release watch'));

// 8. a check's finding about a release (stopped, couldn't judge, publish refused) is said on the release's own ticket
require_once $app . '/lib/Releases.php';
$pdo->exec('CREATE TABLE IF NOT EXISTS site_release_settings (k VARCHAR(40) NOT NULL PRIMARY KEY, v TEXT NOT NULL)');
$pdo->prepare('REPLACE INTO site_release_settings (k, v) VALUES (?, ?)')->execute(['wqticket:901', (string) $b]);
$n8 = $count();
$on = Releases::onItsTicket($pdo, 901, 'ba:901', 'Release #901 was stopped by the before-and-after check: a view was worse', 'Fix it and send it again.', 2, 'system · before-and-after check');
$ok('8. a release stopped by its check is said on its own ticket, no ticket opened', $on === $b && $count() === $n8 && $recs($b, 'Release #901 was stopped%') === 1, $on);
$on2 = Releases::onItsTicket($pdo, 902, 'ba:902', 'Release #902 was stopped by the before-and-after check: x', 'y', 2, 'system · before-and-after check');
$ok('8. … a release naming no ticket gets its one audit ticket', $on2 > 0 && $on2 !== $b && $count() === $n8 + 1 && Releases::onItsTicket($pdo, 902, 'ba:902', 'Release #902 was stopped by the before-and-after check: x', 'y', 2, 'system · before-and-after check') === $on2);

echo $fails ? "$fails FAILED\n" : "ALL PASS\n";
exit($fails ? 1 : 0);

function FlowMeasures_SLOW(): string { return 'guard:s:'; }
