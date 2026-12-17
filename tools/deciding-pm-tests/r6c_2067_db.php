<?php
// tools/deciding-pm-tests/r6c_2067_db.php — #2067 r6c on a real MariaDB: the live app with this build's files over it.
//   php r6c_2067_db.php <app folder: the live sync-app with the build's app/ copied over it>   (DB_HOST, DB_USERNAME, DB_PASSWORD)
// (a) DecidingPm::confirm closed a ticket only when a live release was on record, so a docs or tools ticket its verifier passed never
//     reached Done: #2109 (verify call 2109-261217195724 passed at move 18119; the independent verifier at move 17967; "Waiting for code
//     to set Done", move 18138) and #2124 (its verify a task call's, no verifier session). Such a ticket now closes on the verifier's pass,
//     citing its commit or PR in main (GitHub's compare: the site's git merge-base --is-ancestor, R2). One whose plan names a site file
//     never closes without its release.
// (b) verifyVerdict read only a record that starts with "Verify:"; a longer record ending "Verify: pass" or "Verify: fail — …" (moves
//     17967, 17949) is read too, never a mention mid-sentence.
// Each case below the pure ones fails on the live copy (before r6c) where it says "live:".
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/');
if (!is_file("$app/lib/GaugeTasks.php")) { fwrite(STDERR, "usage: php r6c_2067_db.php <app folder>\n"); exit(2); }
putenv('TV_TEST=1');
foreach (['UsageMeter', 'AuditClock', 'Database', 'ControlLog', 'GaugeTasks', 'QueueTruth', 'QueueReview', 'QueueDispatch', 'TeamRunner', 'Switches', 'TaskCall', 'DecidingPm', 'SearchIndex', 'DesignGate', 'FlowGuard', 'Dispatcher', 'PmCommand', 'DraftCheck'] as $c) require_once "$app/lib/$c.php";
$f = 0; $n = 0; $ok = function (bool $b, string $w) use (&$f, &$n) { $n++; echo ($b ? '  ok  ' : 'FAIL  ') . $w . "\n"; if (!$b) $f++; };
$pdo = new PDO('mysql:host=' . (getenv('DB_HOST') ?: 'localhost') . ';charset=utf8mb4', getenv('DB_USERNAME') ?: 't', getenv('DB_PASSWORD') ?: 't', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('DROP DATABASE IF EXISTS r6cx2067_test'); $pdo->exec('CREATE DATABASE r6cx2067_test CHARACTER SET utf8mb4'); $pdo->exec('USE r6cx2067_test');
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
$ok(DecidingPm::verifyVerdict("Checked both parts in main.\nVerify: pass.") === ['pass', ''], 'live: a final "Verify: pass." line reads as a pass');
$ok(DecidingPm::verifyVerdict("Done when met, in main. Verify: the PM's verifier.") === ['', ''], 'a builder\'s "Verify: the PM\'s verifier." (move 17325) is no verdict');
$ok(DecidingPm::verifyVerdict('Read the notes: the verifier wrote Verify: pass after (a) only') === ['', ''] && DecidingPm::verifyVerdict('the earlier verifier said Verify: pass') === ['', ''], 'the words mid-sentence are no verdict');
$ok(DecidingPm::verifyVerdict('Done. Verify: pass for (a) only, (c) still open') === ['', ''], 'a "Verify: pass" with more after it is no pass');
$ok(DecidingPm::verifyVerdict('Verify: pass. All three parts.') === ['pass', ''] && DecidingPm::verifyVerdict('Verify: waits on: a real usage hold (verified so far). x')[0] === 'wait', 'a record that starts with "Verify:" reads as before');

// ---- (a) #2109: docs and tooling, its verify passed, its change in main -----------------------------------------------------------
$dw = "research/ai-results/2109/inventory.md holds a table of failure mode for every page and endpoint; handoffs/control-board-plan/step1-requirements.md has the proposed routes";
$a = $mk('#2109: incident routes inventory', ['stage' => 'confirmation', 'stage_at' => '2026-12-17 19:57:24', 'done_when' => $dw,
    'in_scope' => 'tools/batch/ research/ai-results/2109/inventory.md handoffs/control-board-plan/step1-requirements.md']);
$step = GaugeTasks::stepAdd($pdo, $a, 'its words', 'Sketch the wireframe of the screen it names, in the brand\'s tokens, before it\'s built', 'A person has the sketch: it fits 390px, uses only the brand\'s tokens, and each screen has one clear next action', 'system · Public UI/UX Designers');
$rec($a, '2026-12-17 19:39:00', 'Session (session_01CXLi5iaGYkSvLF8fRMouLa)', 'verifier', 'result', $m17949);
$rec($a, '2026-12-17 19:44:00', 'Session (session_01CXLi5iaGYkSvLF8fRMouLa)', 'verifier', 'result', $m17967);
$rec($a, '2026-12-17 19:57:03', 'Builder (pm-run 50142979010, group 000)', 'Builder', 'result', 'PM delivery run 50142979010: already · commit 4ab8490a8; file:line step1-requirements.md:600 · already done: commit 4ab8490a8 (in origin/main) holds inventory.md (342 of 342) and step1-requirements.md:600 holds the routes and gap list');
$call($a, '2109-261217195724', '2026-12-17 19:57:24', '2026-12-17 20:06:41', 'done · inventory.md covers 342/342 files (1928 modes) and step1-requirements.md holds the merged routes and the 1136-mode gap list. (cost $0.13)');
$rec($a, '2026-12-17 20:10:59', 'CEO/PM (session_01CXLi5krRh77NHabCsYD2vG)', '', 'start', 'CEO/PM takes over. The PM\'s verify passed at move 18119. Waiting for code to set Done.');
$reset(); $l = DecidingPm::confirm($pdo);
$h = (string) ($row($a)['done_how'] ?? '');
$ok($done($a), 'live: #2109 closes on its verify call\'s pass (move 18119), with no release (' . implode(' | ', $l) . ')');
$ok(str_contains($h, 'commit 4ab8490a8') && str_contains($h, 'in main') && str_contains($h, 'verifier passed'), 'live: its Done cites its commit in main (' . $h . ')');
$ok((bool) array_filter(GaugeTasks::steps($pdo, $a), fn ($s) => (int) $s['id'] === $step && $s['done_at'] !== null) && $recs($a, 'PM confirm (#2035): step 1 confirmed: no screen to sketch%') === 1, 'live: its sketch step (#2109\'s step 277) is confirmed: no site file, no screen to sketch');
$ok($recs($a, 'PM confirm (#2035): closed: its change is in main (commit 4ab8490a8)%Undo: queue.py pm ' . $a . ' unconfirm') === 1, 'live: said once on the ticket, with its Undo');
$u = DecidingPm::unconfirm($pdo, $a, 'tester');
$ok(!$done($a) && (string) $row($a)['stage'] === 'confirmation', 'its Undo takes the Done back (' . $u . ')');
$reset(); DecidingPm::confirm($pdo);
$ok(!$done($a), 'and the same verifier record never closes it again');
// the independent verifier's own pass at Confirmation (move 17967's words) closes it too, as the record's event
$a2 = $mk('#2109 as the verifier session left it', ['stage' => 'confirmation', 'stage_at' => '2026-12-17 19:43:04', 'done_when' => $dw, 'in_scope' => 'research/ai-results/2109/inventory.md handoffs/control-board-plan/step1-requirements.md']);
$rec($a2, '2026-12-17 19:42:00', 'Session (session_01CXLi5hHQFMD1MvbchdbjAU)', 'Builder', 'result', 'Rework 2: in main as commit 4ab8490a8. Ready for re-verify.');
$v2 = $rec($a2, '2026-12-17 19:44:00', 'Session (session_01CXLi5iaGYkSvLF8fRMouLa)', 'verifier', 'result', $m17967);
$reset(); $l2 = DecidingPm::confirmOne($pdo, $a2);
$ok($done($a2) && str_contains((string) $row($a2)['done_how'], 'record ' . $v2), 'live: the independent verifier\'s "… Verify: pass" (move 17967) closes it (' . $l2 . ')');

// a ticket a PM delivery moved back to Building after its verifier's pass (#2109 at 19:56:29) closes only on a verify since that move
$c = $mk('#2109 moved back to Building', ['stage' => 'building', 'stage_at' => '2026-12-17 19:56:29', 'done_when' => $dw, 'in_scope' => 'research/ai-results/2109/inventory.md']);
$rec($c, '2026-12-17 19:42:00', 'Session (session_b)', 'Builder', 'result', 'commit 4ab8490a8 (in origin/main)');
$rec($c, '2026-12-17 19:44:00', 'Session (session_01CXLi5iaGYkSvLF8fRMouLa)', 'verifier', 'result', $m17967);
$reset(); DecidingPm::confirm($pdo);
$ok(!$done($c), 'a verifier pass from before its move back to Building closes nothing');
$call($c, '2109-261217195725', '2026-12-17 19:57:24', '2026-12-17 20:06:41', 'done · 342/342');
$reset(); DecidingPm::confirm($pdo);
$ok($done($c) && (string) $row($c)['stage'] === 'confirmation', 'live: a verify since that move passes: Done, and at Confirmation with it (the stages a session never moved)');

// ---- (a) #2124: no scope, its verify a task call's, its commit named by the PM's plan ----------------------------------------------
$b = $mk('#2124: the blueprint into the repo', ['stage' => 'confirmation', 'stage_at' => '2026-12-17 18:34:24', 'done_when' => 'claude-docs/ticket-blueprint.md is in main; decisions/0183 has the dated note naming it the reference', 'in_scope' => null]);
$rec($b, '2026-12-17 17:49:17', 'Session (session_01CXLi5hHQFMD1MvbchdbjAU)', 'CEO', 'result', 'Done when met, in main: claude-docs/ticket-blueprint.md and decisions/0183\'s note of 2026-12-17. Verify: the PM\'s verifier.');
$rec($b, '2026-12-17 18:33:29', 'Project Manager (pm-run 50126497261, plan 000)', 'project-manager', 'decision', 'PM plan (#2035): already done — claude-docs/ticket-blueprint.md (240 lines) is in main (commit ea11ed76d, #2549); decisions/0183-the-operating-model.md:286 is the dated note');
$call($b, '2124-261217183424', '2026-12-17 18:34:24', '2026-12-17 18:39:49', 'done · claude-docs/ticket-blueprint.md is in main, and decisions/0183 line 286 has the dated note. (cost $0.09)');
$reset(); DecidingPm::confirm($pdo);
$ok($done($b) && str_contains((string) $row($b)['done_how'], 'commit ea11ed76d'), 'live: #2124 closes on its verify call\'s pass, citing commit ea11ed76d in main (' . (string) $row($b)['done_how'] . '; live closed it "Done: confirmed", no evidence named)');

// ---- (a) a pull request in main is its evidence ----------------------------------------------------------------------------------
$p = $mk('A tools fix merged by its PR', ['stage' => 'confirmation', 'stage_at' => '2026-12-17 20:00:00', 'done_when' => 'test_verifier_gate_2067-test passes', 'in_scope' => 'tools/page-audit/donewhen.py']);
$rec($p, '2026-12-17 20:01:00', 'Session (session_x)', 'Builder', 'result', 'Built: PR #2570 merged.');
$call($p, '9001-261217200200', '2026-12-17 20:02:00', '2026-12-17 20:05:00', 'done · test passes on main');
$reset(); DecidingPm::confirm($pdo);
$ok($done($p) && str_contains((string) $row($p)['done_how'], 'PR #2570'), 'live: a PR GitHub says merged into main closes it, cited (' . (string) $row($p)['done_how'] . ')');

// ---- never without its evidence ----------------------------------------------------------------------------------------------------
$s = $mk('A site fix with no release', ['stage' => 'confirmation', 'stage_at' => '2026-12-17 20:00:00', 'done_when' => '/admin/config/control shows \'Report\'', 'in_scope' => 'app/lib/GaugeTasks.php research/x.md']);
$rec($s, '2026-12-17 20:01:00', 'Session (session_x)', 'Builder', 'result', 'Built on commit abc1234de (in main).');
$rec($s, '2026-12-17 20:03:00', 'Session (session_v)', 'verifier', 'result', 'Read the page. Verify: pass');
$call($s, '9002-261217200200', '2026-12-17 20:02:00', '2026-12-17 20:05:00', 'done · page shows Report');
$reset(); DecidingPm::confirm($pdo);
$ok(!$done($s) && $recs($s, '%no live release of it is on record%') === 1, 'a ticket whose plan names a site file never closes without its release, its commit in main or not');
$z = $mk('Repo files, but a release was named once', ['stage' => 'confirmation', 'stage_at' => '2026-12-17 20:00:00', 'done_when' => 'x-test passes', 'in_scope' => 'tools/x.py']);
$rec($z, '2026-12-17 20:00:30', 'Session (session_x)', 'Builder', 'release', 'x-2067.zip');
$rec($z, '2026-12-17 20:01:00', 'Session (session_x)', 'Builder', 'result', 'commit abc1234de');
$call($z, '9003-261217200200', '2026-12-17 20:02:00', '2026-12-17 20:05:00', 'done · passes');
$reset(); DecidingPm::confirm($pdo);
$ok(!$done($z), 'a ticket a release was named for closes by that release, never this way');
$q = $mk('Repo work whose commit isn\'t in main', ['stage' => 'confirmation', 'stage_at' => '2026-12-17 20:00:00', 'done_when' => 'x-test passes', 'in_scope' => 'tools/x.py']);
$rec($q, '2026-12-17 20:01:00', 'Builder (pm-run 1, group 000)', 'Builder', 'result', 'PM delivery run 1: done · no zip (tools-only): branch pm-task-1, commit 0000000ff · not landed on main');
$call($q, '9004-261217200200', '2026-12-17 20:02:00', '2026-12-17 20:05:00', 'done · passes');
$reset(); DecidingPm::confirm($pdo); $reset(); DecidingPm::confirm($pdo);
$ok(!$done($q) && $recs($q, '%no commit or PR its records name is in main%') === 1, 'a commit only on a branch is no evidence: not closed, said once (R2)');
$rec($q, '2026-12-17 20:09:00', 'Session (session_x)', 'Builder', 'result', 'Merged: in main (abc1234de).');
$reset(); DecidingPm::confirm($pdo);
$ok($done($q) && str_contains((string) $row($q)['done_how'], 'commit abc1234de'), 'once a record names its commit in main, it closes (' . (string) $row($q)['done_how'] . ')');
$g = $mk('GitHub doesn\'t answer', ['stage' => 'confirmation', 'stage_at' => '2026-12-17 20:00:00', 'done_when' => 'x-test passes', 'in_scope' => 'tools/x.py']);
$rec($g, '2026-12-17 20:01:00', 'Session (session_x)', 'Builder', 'result', 'commit dead1234');
$call($g, '9005-261217200200', '2026-12-17 20:02:00', '2026-12-17 20:05:00', 'done · passes');
$reset(); DecidingPm::confirm($pdo);
$ok(!$done($g) && $recs($g, 'PM confirm%') === 0, 'when GitHub gives no answer it is never guessed: open, nothing said, asked on the next event');
$x = $mk('A later verify failed', ['stage' => 'confirmation', 'stage_at' => '2026-12-17 20:00:00', 'done_when' => 'x-test passes', 'in_scope' => 'tools/x.py']);
$rec($x, '2026-12-17 20:01:00', 'Session (session_x)', 'Builder', 'result', 'commit abc1234de');
$rec($x, '2026-12-17 20:03:00', 'Session (session_v)', 'verifier', 'result', 'All parts read. Verify: pass');
$call($x, '9006-261217200400', '2026-12-17 20:04:00', '2026-12-17 20:06:00', 'failed · the test fails on main');
$reset(); DecidingPm::confirm($pdo);
$ok(!$done($x), 'a verify call that failed after the verifier\'s pass keeps it open');
$w = $mk('Only a mention of the words', ['stage' => 'confirmation', 'stage_at' => '2026-12-17 20:00:00', 'done_when' => 'x-test passes', 'in_scope' => 'tools/x.py']);
$rec($w, '2026-12-17 20:01:00', 'Session (session_x)', 'Builder', 'result', 'commit abc1234de');
$rec($w, '2026-12-17 20:03:00', 'Session (session_v)', 'verifier', 'result', 'Read (a) only: the earlier verifier wrote Verify: pass on it, (c) unread');
$reset(); DecidingPm::confirm($pdo);
$ok(!$done($w), 'a verifier record that only mentions "Verify: pass" mid-sentence closes nothing');
$o = $mk('An open step that is no sketch', ['stage' => 'confirmation', 'stage_at' => '2026-12-17 20:00:00', 'done_when' => 'x-test passes', 'in_scope' => 'tools/x.py']);
GaugeTasks::stepAdd($pdo, $o, 'the run', 'Run the job once by hand', 'A person saw it run', 'tester');
$rec($o, '2026-12-17 20:01:00', 'Session (session_x)', 'Builder', 'result', 'commit abc1234de');
$call($o, '9007-261217200200', '2026-12-17 20:02:00', '2026-12-17 20:05:00', 'done · passes');
$reset(); DecidingPm::confirm($pdo);
$ok(!$done($o) && $recs($o, '%closes once its 1 open step is confirmed%') === 1, 'an open step other than the sketch still holds it, said');

echo $f ? "$f of $n failed\n" : "all $n passed\n";
exit($f ? 1 : 0);
