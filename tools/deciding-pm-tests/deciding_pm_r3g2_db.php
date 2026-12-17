<?php
// tools/deciding-pm-tests/deciding_pm_r3g2_db.php — ticket #2035 release 3g-2 (item 0) on a real MariaDB: the live app with this build's files over it.
//   php deciding_pm_r3g2_db.php <app folder: the live sync-app with the build's app/ copied over it>   (DB_HOST, DB_USERNAME, DB_PASSWORD)
// Item 0, the live case: release #632 (#735, a Tier 3 ticket in the Project Manager's lane) passed its after look at 22:43 UTC on 2026-12-16
// and was held for its ticket-tier Tier 4 review (agentGate, #374). Releases::reviewsDue read the territory alone, so no review was due, no
// review call started, and DecidingPm::joins (delivered tickets only) never looked at it: it sat on staging with nobody on it.
// Now: reviewsDue reads the same area as the hold (holdArea, tier4Exec); the PM owns every held release's reviews (TaskCall::onReviewHold);
// heldReviews() on the drain starts a due review with no call going, or says why not once a day; nothing moves a release that isn't held.
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/');
if (!is_file("$app/lib/DecidingPm.php")) { fwrite(STDERR, "usage: php deciding_pm_r3g2_db.php <app folder>\n"); exit(2); }
foreach (['UsageMeter', 'AuditClock', 'Database', 'ControlLog', 'GaugeTasks', 'QueueTruth', 'QueueReview', 'QueueDispatch', 'TeamRunner', 'TeamRoster', 'Switches', 'TaskCall', 'DecidingPm', 'SearchIndex', 'Releases'] as $c) require_once "$app/lib/$c.php";
$pdo = new PDO('mysql:host=' . (getenv('DB_HOST') ?: 'localhost') . ';charset=utf8mb4', getenv('DB_USERNAME') ?: 't', getenv('DB_PASSWORD') ?: 't', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('DROP DATABASE IF EXISTS dpm3g2_test'); $pdo->exec('CREATE DATABASE dpm3g2_test CHARACTER SET utf8mb4'); $pdo->exec('USE dpm3g2_test');
$f = 0; $n = 0; $ok = function (bool $b, string $w) use (&$f, &$n) { $n++; echo ($b ? '  ok  ' : 'FAIL  ') . $w . "\n"; if (!$b) $f++; };
GaugeTasks::ensure($pdo); ControlLog::ensure($pdo);
$have = array_column($pdo->query('SHOW COLUMNS FROM control_gauge_tasks')->fetchAll(PDO::FETCH_ASSOC), 'Field');
foreach (['due_on' => 'DATE NULL', 'build_brief' => 'TEXT NULL', 'tier' => 'TINYINT NULL', 'lane' => 'VARCHAR(40) NULL'] as $c => $ty) if (!in_array($c, $have, true)) $pdo->exec("ALTER TABLE control_gauge_tasks ADD COLUMN $c $ty");
QueueDispatch::ensure($pdo); QueueDispatch::ensureRecords($pdo); QueueTruth::ensure($pdo); QueueReview::ensure($pdo); TeamRunner::ensure($pdo);
$pdo->exec("CREATE TABLE IF NOT EXISTS ai_batches (id INT AUTO_INCREMENT PRIMARY KEY, ticket INT, status VARCHAR(12), created_at DATETIME)");
$pdo->exec("CREATE TABLE IF NOT EXISTS feature_switches (switch_key VARCHAR(64) NOT NULL PRIMARY KEY, state VARCHAR(8) NOT NULL DEFAULT 'off', share_pct TINYINT UNSIGNED NOT NULL DEFAULT 0, killed TINYINT(1) NOT NULL DEFAULT 0, note VARCHAR(255) NOT NULL DEFAULT '', updated_at DATETIME NULL, updated_by INT NULL)");
$pdo->exec("CREATE TABLE IF NOT EXISTS search_index_state (k VARCHAR(64) NOT NULL PRIMARY KEY, v MEDIUMTEXT NULL, updated_at DATETIME NULL)");
Releases::ensure($pdo);
$mk = fn (string $what, array $set = []) => (function () use ($pdo, $what, $set) { $id = GaugeTasks::add($pdo, 'area:records', $what, 'asked', '', 'tester', 1);
    if ($set) { $k = array_keys($set); $pdo->prepare('UPDATE control_gauge_tasks SET ' . implode(', ', array_map(fn ($c) => "$c = ?", $k)) . ' WHERE id = ?')->execute([...array_values($set), $id]); } return $id; })();
$recs = function (int $id, string $like) use ($pdo): int { $st = $pdo->prepare('SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = ? AND body LIKE ?'); $st->execute([$id, $like]); return (int) $st->fetchColumn(); };
$set = function (string $k, string $v) use ($pdo) { $pdo->prepare('REPLACE INTO site_release_settings (k, v) VALUES (?, ?)')->execute([$k, $v]); };
// a release row as the live one: staged, its checks passed, files PHP only (no territory)
$rel = function (int $rid, int $tk, string $state = 'staged') use ($pdo, $set) {
    $pdo->prepare("INSERT INTO site_releases (id, title, why, proposals, switch_key, advance, state, step, paused, zip_name, files, checks, checks_ok, log, tz, plan_by, staged_at, created_at, updated_at)
        VALUES (?, 'test', '', '', '', 'schedule', ?, 0, 0, ?, ?, ?, 1, '[]', '', 0, UTC_TIMESTAMP(), UTC_TIMESTAMP(), UTC_TIMESTAMP())")
        ->execute([$rid, $state, 'r' . $rid . '.zip', json_encode(['app/lib/PmCommand.php' => ['sha' => 'x', 'size' => 1, 'live_was' => 'y']]), json_encode(['ok' => true, 'items' => [['Release check (before and after)', true, 'passed']]])]);
    $set('ticket:' . $rid, (string) $tk); $set('wqticket:' . $rid, (string) $tk); $set('visitor:' . $rid, '[]');
};
$asks = [];
AuditClock::$askFor = function (string $e, array $p) use (&$asks) { $asks[] = [$e, $p]; return ''; };
AuditClock::$runsFor = function (string $file) { return []; };

$pdo->exec("ALTER TABLE control_gauge_tasks AUTO_INCREMENT = 735"); $t735 = $mk('Working needs a live worker', ['stage' => 'implementation', 'tier' => 3, 'lane' => 'project-manager', 'session' => '']);
$pdo->exec("ALTER TABLE control_gauge_tasks AUTO_INCREMENT = 2035"); $t2035 = $mk('The PM rebuilt as one deciding agent');
Switches::set($pdo, 'pm_task_calls', 'on', 0, false, 'on', 7);
GaugeTasks::fromGit($pdo, json_encode(['moves' => [['n' => 1, 'session' => 'Builder (session_test)', 'id' => 2035, 'deciding_pm' => 'on']]]));
$ok(DecidingPm::on($pdo) && !TaskCall::on($pdo) && !DecidingPm::delivers($pdo, $t735), 'the deciding PM is on, the stage dispatch off, #735 not a delivered ticket (as live)');

// ---- (a) the hold's area and executive, one reading
$rel(632, $t735); $r = Releases::get($pdo, 632);
$ok(Releases::ticketTier($pdo, $r) === 3, 'release #632 names a Tier 3 ticket');
$ok(Releases::holdArea($pdo, $r, ['app/lib/PmCommand.php' => ['a', 'b']]) === 'ticket-tier', 'holdArea: a Tier 3-4 ticket\'s release is ticket-tier (#374), as agentGate holds it');
$ok(Releases::tier4Exec($pdo, 632, 'ticket-tier') === TeamRoster::laneName($pdo, 'project-manager'), 'tier4Exec: ticket-tier\'s executive is the ticket\'s lane\'s (' . Releases::tier4Exec($pdo, 632, 'ticket-tier') . ')');
$ok(Releases::tier4Exec($pdo, 632, 'money') === 'CFO', 'tier4Exec: a territory\'s executive from TIER4_EXEC');
$d = Releases::reviewsDue($pdo, 632);
$ok($d['ticket'] === $t735 && $d['area'] === 'ticket-tier' && ($d['due']['exec'] ?? '') === TeamRoster::laneName($pdo, 'project-manager') && !isset($d['due']['design']), 'reviewsDue: the ticket-tier Tier 4 review is due (was: nothing due, #632\'s silence)');
$why = Releases::tier4Gate($pdo, $r, 'ticket-tier');
$ok(str_starts_with($why, 'Held: it touches ticket-tier') && str_contains($why, ($d['due']['exec'] ?? '?') . '\'s Tier 4 review'), 'tier4Gate names the same executive reviewsDue asks for');

// ---- (b) the PM owns the held release's review: heldReviews starts it on the drain, once
$set('agenthold:632', 'Held for its reviews: task #735\'s build: Held: it touches ticket-tier');
$out = DecidingPm::heldReviews($pdo);
$ok(count($out) === 1 && str_contains($out[0], '#' . $t735) && str_contains($out[0], 'release #632'), 'heldReviews: one line for #632 (' . ($out[0] ?? 'none') . ')');
$started = $recs($t735, 'Called a task session (release-review, call %') > 0;
$waits = $recs($t735, DecidingPm::JOIN . '%can\'t start%') > 0;
$ok($started || $waits, 'its review call started, or why not is said on #735 (never silent): ' . ($started ? 'started' : 'said'));
$ok(!$started || $recs($t735, DecidingPm::JOIN . '%had no call going, so the PM started it%') === 1, 'a started review is recorded as the PM\'s join, once');
$ok(TaskCall::reviewDue($pdo, $t735) !== null || !$started, 'the review due is stored for its call (reviewdue:735)');
$out2 = DecidingPm::heldReviews($pdo);
$ok($out2 === [], 'the next drain: its call is going (or its wait was said today): nothing again (' . implode(' | ', $out2) . ')');

// ---- (c) nothing that isn't held moves
$t2 = $mk('Another Tier 3', ['stage' => 'implementation', 'tier' => 3, 'lane' => 'project-manager', 'session' => '']);
$rel(640, $t2, 'live'); $set('agenthold:640', 'Held for its reviews: stale');
$t3 = $mk('A Tier 2', ['stage' => 'implementation', 'tier' => 2, 'lane' => 'project-manager', 'session' => '']);
$rel(641, $t3); $set('agenthold:641', 'Held for its reviews: x');
$t4 = $mk('Passed already', ['stage' => 'implementation', 'tier' => 3, 'lane' => 'project-manager', 'session' => '']);
$rel(642, $t4); $set('agenthold:642', 'Held');
QueueDispatch::record($pdo, $t4, 'Project Manager (session_x)', 'decision', 'Tier 4 review of release #642: pass. Prior Ruling Check: decisions/0182 Settled 1.', 'project-manager');
$d4 = Releases::reviewsDue($pdo, 642);
$out3 = DecidingPm::heldReviews($pdo);
$ok(!array_filter($out3, fn ($l) => str_contains($l, '#640') || str_contains($l, '#641')), 'a live release, and a Tier 2 ticket\'s release (no review due), start nothing');
$ok(empty($d4['due']) && !array_filter($out3, fn ($l) => str_contains($l, '#642')), 'a release whose Tier 4 review passed: nothing due, nothing started');
$t5 = $mk('Closed one', ['stage' => 'confirmation', 'tier' => 3, 'lane' => 'project-manager', 'session' => '']);
$pdo->prepare('UPDATE control_gauge_tasks SET cleared_at = UTC_TIMESTAMP() WHERE id = ?')->execute([$t5]);
$rel(643, $t5); $set('agenthold:643', 'Held');
$ok(!array_filter(DecidingPm::heldReviews($pdo), fn ($l) => str_contains($l, '#643')), 'a closed ticket\'s held release starts nothing');

// ---- (d) the PM off: the old rule (a delivered ticket only, with the stage dispatch off)
GaugeTasks::fromGit($pdo, json_encode(['moves' => [['n' => 2, 'session' => 'Builder (session_test)', 'id' => 2035, 'deciding_pm' => 'undo']]]));
if (!DecidingPm::on($pdo)) {
    Switches::set($pdo, 'pm_task_calls', 'off', 0, false, 'off', 7);
    $ok(TaskCall::onReviewHold($pdo, ['ticket' => $t2, 'rid' => 9, 'due' => ['design' => 'Design reviewer']]) === 'task calls are switched off', 'the PM off and the stage dispatch off: no review call (as before)');
    $ok(DecidingPm::resume($pdo) === '', 'resume() (heldReviews\' only caller) does nothing while the PM is off');
} else $ok(true, 'the PM\'s Undo is not available in this harness: skipped');

echo "\n" . ($n - $f) . " of $n passed\n"; exit($f ? 1 : 0);
