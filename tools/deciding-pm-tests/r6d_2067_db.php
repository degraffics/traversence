<?php
// tools/deciding-pm-tests/r6d_2067_db.php — #2067 r6d on a real MariaDB: the live app with this build's files over it.
//   php r6d_2067_db.php <app folder: the live sync-app with the build's app/ copied over it>   (DB_HOST, DB_USERNAME, DB_PASSWORD)
// (a) A verify call's "done" that names a Done-when item "not shown" or "not yet observable" was a pass to GaugeTasks::verifyPassed,
//     TaskCall::lastVerifyFailed and DecidingPm::verifyCallPass: PM task call 2033-261217201827 set #2033 Done at 20:28 UTC on "done · …;
//     not shown: a live over-limit refusal and continuous batches …" (move 18212; the CEO's incident, move 18321). It is no pass now, and
//     the outcome goes into r6b's event wait (verifyevent:<id>), not counted, no rework.
// (b) An independent verifier's "Verify: fail — …" recorded since the call started (#2033 move 18208, 16 s before the call's done)
//     holds the Done; one before the call started, or one a later independent pass answered, doesn't.
// (c) is tools/page-audit/test_verifier_closed_2067.py (queue.py's refusal).
// Each case marked "live:" fails on the live copy (before r6d).
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/');
if (!is_file("$app/lib/GaugeTasks.php")) { fwrite(STDERR, "usage: php r6d_2067_db.php <app folder>\n"); exit(2); }
putenv('TV_TEST=1');
foreach (['UsageMeter', 'AuditClock', 'Database', 'ControlLog', 'GaugeTasks', 'QueueTruth', 'QueueReview', 'QueueDispatch', 'TeamRunner', 'Switches', 'TaskCall', 'DecidingPm', 'SearchIndex', 'DesignGate', 'FlowGuard', 'Dispatcher', 'PmCommand', 'DraftCheck'] as $c) require_once "$app/lib/$c.php";
$f = 0; $n = 0; $ok = function (bool $b, string $w) use (&$f, &$n) { $n++; echo ($b ? '  ok  ' : 'FAIL  ') . $w . "\n"; if (!$b) $f++; };
$pdo = new PDO('mysql:host=' . (getenv('DB_HOST') ?: 'localhost') . ';charset=utf8mb4', getenv('DB_USERNAME') ?: 't', getenv('DB_PASSWORD') ?: 't', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('DROP DATABASE IF EXISTS r6dx2067_test'); $pdo->exec('CREATE DATABASE r6dx2067_test CHARACTER SET utf8mb4'); $pdo->exec('USE r6dx2067_test');
GaugeTasks::ensure($pdo); ControlLog::ensure($pdo); DesignGate::ensure($pdo);
$have = array_column($pdo->query('SHOW COLUMNS FROM control_gauge_tasks')->fetchAll(PDO::FETCH_ASSOC), 'Field');
foreach (['due_on' => 'DATE NULL', 'build_brief' => 'TEXT NULL', 'owner_at' => 'DATETIME NULL', 'session_at' => 'DATETIME NULL', 'level_at' => 'DATETIME NULL', 'audit_key' => "VARCHAR(120) NOT NULL DEFAULT ''", 'tier' => 'TINYINT NULL'] as $c => $d) if (!in_array($c, $have, true)) $pdo->exec("ALTER TABLE control_gauge_tasks ADD COLUMN $c $d");
QueueDispatch::ensure($pdo); QueueDispatch::ensureRecords($pdo); QueueTruth::ensure($pdo); QueueReview::ensure($pdo); TeamRunner::ensure($pdo);
$pdo->exec("CREATE TABLE IF NOT EXISTS feature_switches (switch_key VARCHAR(64) NOT NULL PRIMARY KEY, state VARCHAR(8) NOT NULL DEFAULT 'off', share_pct TINYINT UNSIGNED NOT NULL DEFAULT 0, killed TINYINT(1) NOT NULL DEFAULT 0, note VARCHAR(255) NOT NULL DEFAULT '', updated_at DATETIME NULL, updated_by INT NULL)");
$pdo->exec("CREATE TABLE IF NOT EXISTS search_index_state (k VARCHAR(190) NOT NULL PRIMARY KEY, v MEDIUMTEXT NULL, v_long MEDIUMTEXT NULL, updated_at DATETIME NULL)");
$pdo->exec('CREATE TABLE IF NOT EXISTS site_release_settings (k VARCHAR(40) NOT NULL PRIMARY KEY, v TEXT NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
$pdo->exec("CREATE TABLE IF NOT EXISTS site_releases (id INT NOT NULL PRIMARY KEY, state VARCHAR(20) NOT NULL DEFAULT 'staged', zip_name VARCHAR(190) NOT NULL DEFAULT '', log MEDIUMTEXT NULL, live_at DATETIME NULL)");
GaugeTasks::$exportFn = function () {};
TaskCall::$sender = fn (string $ev, array $p) => ''; TaskCall::$claims = fn () => [];
AuditClock::$askFor = fn (string $e, array $p) => ''; AuditClock::$runsFor = fn (string $file) => [];
// GitHub, as the site asks it: main holds these commits; PR #2570 merged as 16230135a; 0000000ff isn't in main; dead1234 gets no answer
$asked = 0;
DraftCheck::$onMain = function (string $sha) use (&$asked): ?bool { $asked++; if (str_starts_with('dead1234', $sha)) return null; foreach (['4ab8490a8', 'ea11ed76d', '16230135a', 'abc1234de'] as $m) if (str_starts_with($sha, $m)) return true; return false; };
if (property_exists('DraftCheck', 'prSha')) DraftCheck::$prSha = fn (int $n): ?string => $n === 2570 ? '16230135a' : '';
$mk = function (string $what, array $set) use ($pdo): int { $id = GaugeTasks::add($pdo, 'area:records', $what, 'asked', '', 'tester', 1);
    $set += ['ticket' => 'work', 'session' => '', 'goal' => 'g', 'priority' => 3, 'rel' => ''];
    $k = array_keys($set); $pdo->prepare('UPDATE control_gauge_tasks SET ' . implode(', ', array_map(fn ($c) => "$c = ?", $k)) . ' WHERE id = ?')->execute([...array_values($set), $id]);
    $pdo->prepare('DELETE FROM control_ticket_sessions WHERE task_id = ?')->execute([$id]); return $id; };
// a record as the site has it, at a time (raw, so no other event of the test's own runs on it)
$rec = function (int $id, string $at, string $session, string $role, string $kind, string $body) use ($pdo): int {
    $pdo->prepare('INSERT INTO control_ticket_sessions (task_id, at, session, role, kind, body) VALUES (?, ?, ?, ?, ?, ?)')->execute([$id, $at, $session, $role, $kind, $body]); return (int) $pdo->lastInsertId(); };
$row = fn (int $id) => GaugeTasks::task($pdo, $id);
$done = fn (int $id) => ($row($id)['cleared_at'] ?? null) !== null;
$recs = function (int $id, string $like) use ($pdo): int { $st = $pdo->prepare('SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = ? AND body LIKE ?'); $st->execute([$id, $like]); return (int) $st->fetchColumn(); };
$reset = function () { if (property_exists('DecidingPm', 'mainSeen')) DecidingPm::$mainSeen = []; };
$PMC = fn (string $c) => 'PM task call (' . $c . ')';
$call = function (int $id, string $c, string $at, string $outAt, string $outcome) use ($rec, $PMC) {   // a verify call and its outcome
    $rec($id, $at, 'system · Project Manager', 'project-manager', 'decision', 'Called a task session (verify, call ' . $c . ') for #' . $id . ': its Done when on live');
    $rec($id, $outAt, $PMC($c), 'PM task call', 'outcome', 'Task call ' . $c . ': ' . $outcome);
};

// ---- (b) the verifier's closing line ---------------------------------------------------------------------------------------------
$m17967 = "Re-verify 2 (independent), against the snapshot inventory.md names (traverse-3way-sync main, Sync 2026-12-17 19:37 UTC). (a) PASS: 342 .php under sync-storage/ outside vendor/. (b) PASS: Batch lane. (c) PASS: handoffs/control-board-plan/step1-requirements.md L600, in main. Verify: pass";
$m17949 = "Re-verify (independent). (a) FAIL by one file: missing api/client-error.php. (b) PASS. (c) PASS: in main (dc4ea2475). Verify: fail — inventory.md lacks a row for api/client-error.php (live since 19:37 UTC, #2125); add its row(s).";
$ok(DecidingPm::verifyVerdict($m17967) === ['pass', ''], 'live: #2109 move 17967, a longer record ending "Verify: pass", reads as a pass');
$ok(DecidingPm::verifyVerdict($m17949) === ['fail', ''], 'live: move 17949, "… Verify: fail — <reasons>" at its end, reads as a fail');
$vp = new ReflectionMethod('GaugeTasks', 'verifyPassed'); $vp->setAccessible(true);
$passed = fn (int $id) => (bool) $vp->invoke(null, $pdo, $row($id));
$dw = "tools/batch/ holds the batch notes; tools/batch-tests/batchrun_limit_test passes";
$scope = 'tools/batch/ research/ai-results/2033/notes.md';
$o18212 = 'done · Thresholds, the limits, `batchrun_limit_test`, the wording and FAQ 0890 are true on live after #718; not shown: a live over-limit refusal and continuous batches until the promotional balance reads 0. (cost $0.17) (limit five_hour allowed, resets 2026-12-17T22:00:00Z) · run: https://github.com/degraffics/traversence/actions/runs/50148396737';
$m18208 = "Verify: fail — Done when items e, f and h aren't seen on live yet: a batch past 50 USD and the shared Console refusal (the month's batches are at \$25.02), the one hold line on a usage-limit refusal (none has happened), and batches running without a gap since the release (none submitted 20:15-20:30 UTC). Nothing needs rebuilding. Who has it: the Project Manager. Stage not moved by me.";
$commit = fn (int $id) => $rec($id, '2026-12-17 20:10:00', 'Builder (s)', 'Builder', 'result', 'in main (abc1234de); PR #2570');

$du = fn (string $x) => method_exists('TaskCall', 'doneUnshown') ? TaskCall::doneUnshown($x) : null;   // the live copy has none
// ---- (a) a verify call's "done" that names a Done-when item not shown is no pass ---------------------------------------------------
$ok($du(substr($o18212, 7)) === 'a live over-limit refusal and continuous batches until the promotional balance reads 0', 'move 18212\'s outcome names its items not shown');
$ok($du("Thresholds true. NOT shown: continuous batches. Not observed: a live refusal (test only)") === 'continuous batches; a live refusal (test only)' && $du('a, b true; not yet observable: waits on the nightly pass') !== '', 'the verifier\'s own labels (move 18204: "NOT shown", "Not observed"; "not yet observable")');
$ok($du("all seen; the words 'the batch's \$50' are not shown on the page") === '' && $du('every item seen; not shown: none') === '' && $du('everything true on live') === '', 'never "… are not shown" mid-sentence (a Done when that wants words gone), never "not shown: none"');
// #2033 at 20:28 UTC: the call's done set its Done (no independent verifier on this one: only the call's words decide)
$a = $mk('#2033 as call 2033-261217201827 left it', ['stage' => 'confirmation', 'stage_at' => '2026-12-17 20:15:30', 'done_when' => $dw, 'in_scope' => $scope]);
$commit($a); $call($a, '2033-261217201827', '2026-12-17 20:18:27', '2026-12-17 20:28:11', $o18212);
$reset();
$ok(!$passed($a), 'live: GaugeTasks::verifyPassed takes move 18212\'s done (not shown: …) as no pass');
$ok(TaskCall::lastVerifyFailed($pdo, $a, '2026-12-17 20:15:30') === '2033-261217201827', 'live: TaskCall::lastVerifyFailed names that call: Done waits on it');
$ok(DecidingPm::verifyCallPass($pdo, $a, '2026-12-17 20:15:30') === null, 'live: DecidingPm::verifyCallPass gives no pass');
$reset(); $l = DecidingPm::confirmOne($pdo, $a);
$ok(!$done($a), 'live: the deciding PM doesn\'t close #2033 on it (' . $l . ')');
// the same words through the chain: the outcome goes into r6b's event wait, not counted, no rework, no help request
$a3 = $mk('#2033 through its outcome', ['stage' => 'confirmation', 'stage_at' => '2026-12-17 20:15:30', 'done_when' => $dw, 'in_scope' => $scope, 'session' => $PMC('2033-261217201828')]);
$commit($a3); $rec($a3, '2026-12-17 20:18:28', 'system · Project Manager', 'project-manager', 'decision', 'Called a task session (verify, call 2033-261217201828) for #' . $a3 . ': its Done when on live');
$st = TaskCall::outcome($pdo, $a3, $PMC('2033-261217201828'), 'Task call 2033-261217201828: ' . $o18212);
$ok($st === 'early', 'live: the outcome is no "done": it goes into the event wait (' . $st . ')');
$w = TaskCall::verifyWait($pdo, $row($a3));
$ok(is_array($w) && $w[0] === TaskCall::WAIT_EVENT && str_contains($w[1], 'a live over-limit refusal'), 'its verify waits on the items it didn\'t see (r6b\'s event wait), never a timer');
$ok($recs($a3, 'Verify call done, not a pass (#2067 r6d): task call 2033-261217201828%') === 1 && $recs($a3, 'Watched condition (#2061): a live over-limit refusal%') === 1, 'said once on the ticket, and its watched condition set');
$ok($recs($a3, 'Help request%') === 0, 'no help request, no rework: not a failure');
$reset(); GaugeTasks::advanceOne($pdo, $a3); DecidingPm::confirmOne($pdo, $a3);
$ok(!$done($a3), 'and nothing closes it on that call');
// control: a done that saw everything still passes and closes
$c = $mk('a clean pass', ['stage' => 'confirmation', 'stage_at' => '2026-12-17 20:15:30', 'done_when' => $dw, 'in_scope' => $scope]);
$commit($c); $call($c, '2033-261217201900', '2026-12-17 20:19:00', '2026-12-17 20:25:00', 'done · every Done-when item seen on live. (cost $0.12)');
$reset();
$ok($passed($c) && TaskCall::lastVerifyFailed($pdo, $c, '2026-12-17 20:15:30') === '' && DecidingPm::verifyCallPass($pdo, $c, '2026-12-17 20:15:30') !== null, 'a done that saw everything is still a pass for all three readers');
$reset(); DecidingPm::confirmOne($pdo, $c);
$ok($done($c), 'and it closes as before');

// ---- (b) an independent "Verify: fail" since the call started holds the Done ---------------------------------------------------------
$b = $mk('#2033 with move 18208', ['stage' => 'confirmation', 'stage_at' => '2026-12-17 20:15:30', 'done_when' => $dw, 'in_scope' => $scope]);
$commit($b); $rec($b, '2026-12-17 20:18:27', 'system · Project Manager', 'project-manager', 'decision', 'Called a task session (verify, call 2033-261217201829) for #' . $b . ': its Done when on live');
$fr = $rec($b, '2026-12-17 20:27:55', 'Verifier (session_01CXLi5kQDrvXooq42M6VGfb)', 'verifier', 'result', $m18208);
$rec($b, '2026-12-17 20:28:11', $PMC('2033-261217201829'), 'PM task call', 'outcome', 'Task call 2033-261217201829: done · every Done-when item true on live. (cost $0.17)');
$reset();
$ok(!$passed($b), 'live: verifyPassed: an independent fail 16 s before the call\'s done (move 18208) holds it');
$ok(TaskCall::lastVerifyFailed($pdo, $b, '2026-12-17 20:15:30') === '2033-261217201829', 'live: lastVerifyFailed names the call: Done waits');
$ok(DecidingPm::verifyCallPass($pdo, $b, '2026-12-17 20:15:30') === null, 'live: verifyCallPass gives no pass');
$ok(method_exists('TaskCall', 'passHeld') && str_contains(TaskCall::passHeld($pdo, $b, 'Task call 2033-261217201829: done · x', '2026-12-17 20:18:27'), 'record ' . $fr), 'the reason names the verifier\'s record');
$reset(); $l = DecidingPm::confirmOne($pdo, $b);
$ok(!$done($b), 'live: the deciding PM doesn\'t close it (' . $l . ')');
// a fail before the call started, or one a later independent pass answered, doesn't hold it
$b2 = $mk('a fail before the call', ['stage' => 'confirmation', 'stage_at' => '2026-12-17 20:00:00', 'done_when' => $dw, 'in_scope' => $scope]);
$commit($b2); $rec($b2, '2026-12-17 20:05:00', 'Verifier (s9)', 'verifier', 'result', $m18208);
$call($b2, '2033-261217201830', '2026-12-17 20:18:30', '2026-12-17 20:28:11', 'done · every Done-when item true on live, after the rework. (cost $0.17)');
$b3 = $mk('a fail a later pass answered', ['stage' => 'confirmation', 'stage_at' => '2026-12-17 20:00:00', 'done_when' => $dw, 'in_scope' => $scope]);
$commit($b3); $rec($b3, '2026-12-17 20:18:31', 'system · Project Manager', 'project-manager', 'decision', 'Called a task session (verify, call 2033-261217201831) for #' . $b3 . ': its Done when on live');
$rec($b3, '2026-12-17 20:20:00', 'Verifier (s9)', 'verifier', 'result', $m18208);
$rec($b3, '2026-12-17 20:26:00', 'Verifier (s9)', 'verifier', 'result', "(e) seen: batch 31 past 50 USD.\nVerify: pass");
$rec($b3, '2026-12-17 20:28:11', $PMC('2033-261217201831'), 'PM task call', 'outcome', 'Task call 2033-261217201831: done · every item true on live. (cost $0.17)');
$reset();
$ok($passed($b2) && DecidingPm::verifyCallPass($pdo, $b2, '2026-12-17 20:00:00') !== null && TaskCall::lastVerifyFailed($pdo, $b2, '2026-12-17 20:00:00') === '', 'a fail recorded before the call started doesn\'t hold its pass');
$ok($passed($b3) && TaskCall::lastVerifyFailed($pdo, $b3, '2026-12-17 20:00:00') === '', 'an independent fail a later independent pass answered doesn\'t hold it');
// a PM task call's own records (role "PM task call") are never the independent verifier
$b4 = $mk('the call\'s own result', ['stage' => 'confirmation', 'stage_at' => '2026-12-17 20:00:00', 'done_when' => $dw, 'in_scope' => $scope]);
$commit($b4); $rec($b4, '2026-12-17 20:18:32', 'system · Project Manager', 'project-manager', 'decision', 'Called a task session (verify, call 2033-261217201832) for #' . $b4 . ': its Done when on live');
$rec($b4, '2026-12-17 20:20:00', $PMC('2033-261217201832'), 'verifier', 'result', 'Verify: fail — an earlier draft of the check');
$rec($b4, '2026-12-17 20:28:11', $PMC('2033-261217201832'), 'PM task call', 'outcome', 'Task call 2033-261217201832: done · every item true on live. (cost $0.17)');
$reset();
$ok($passed($b4), 'a record of the call itself is not an independent verifier');

$pdo->exec('DROP DATABASE IF EXISTS r6dx2067_test');
echo $f === 0 ? "all $n passed\n" : "$f of $n failed\n";
exit($f === 0 ? 0 : 1);
