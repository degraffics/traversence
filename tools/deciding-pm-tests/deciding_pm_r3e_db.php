<?php
// tools/deciding-pm-tests/deciding_pm_r3e_db.php — ticket #2035 release 3e on a real MariaDB: the live app with this build's files over it.
//   php deciding_pm_r3e_db.php <app folder: the live sync-app with the build's app/ copied over it>   (DB_HOST, DB_USERNAME, DB_PASSWORD)
// Item 0 of 3e (the CEO's brief, 2026-12-16 ~22:20 UTC): #113 stayed open after #629 went live. Live evidence (control_ticket_sessions
// 26613, 21:45 UTC): "its verifier passed it (record 26589) and release #617 is Live and byte-checked; it closes once its 1 open step is
// confirmed": step 151, the Public UI/UX Designers' pre-build "Draw the flow screen by screen … before it's built", never confirmed though
// its mockups were recorded. #199 (#628) and #284 (#620), built and sent by deliver runs, sat at Planning with their releases Live and
// byte-checked: the system's stage moves start at Building and a verify call is refused before Implementation (#369), so no verify ever
// started. 3e: the recorded mockup confirms the sketch step once the release is Live; a delivered ticket at Planning whose release is
// Live and byte-checked goes to Confirmation and its verify starts; both on their events, with Undo.
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/');
if (!is_file("$app/lib/DecidingPm.php")) { fwrite(STDERR, "usage: php deciding_pm_r3e_db.php <app folder>\n"); exit(2); }
foreach (['UsageMeter', 'AuditClock', 'Database', 'ControlLog', 'GaugeTasks', 'QueueTruth', 'QueueReview', 'QueueDispatch', 'TeamRunner', 'Switches', 'TaskCall', 'DecidingPm', 'SearchIndex', 'DesignGate'] as $c) require_once "$app/lib/$c.php";
$pdo = new PDO('mysql:host=' . (getenv('DB_HOST') ?: 'localhost') . ';charset=utf8mb4', getenv('DB_USERNAME') ?: 't', getenv('DB_PASSWORD') ?: 't', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('DROP DATABASE IF EXISTS dpm3e_test'); $pdo->exec('CREATE DATABASE dpm3e_test CHARACTER SET utf8mb4'); $pdo->exec('USE dpm3e_test');
$f = 0; $n = 0; $ok = function (bool $b, string $w) use (&$f, &$n) { $n++; echo ($b ? '  ok  ' : 'FAIL  ') . $w . "\n"; if (!$b) $f++; };
GaugeTasks::ensure($pdo); ControlLog::ensure($pdo); DesignGate::ensure($pdo);
$have = array_column($pdo->query('SHOW COLUMNS FROM control_gauge_tasks')->fetchAll(PDO::FETCH_ASSOC), 'Field');
if (!in_array('due_on', $have, true)) $pdo->exec('ALTER TABLE control_gauge_tasks ADD COLUMN due_on DATE NULL');
if (!in_array('build_brief', $have, true)) $pdo->exec('ALTER TABLE control_gauge_tasks ADD COLUMN build_brief TEXT NULL');
QueueDispatch::ensure($pdo); QueueDispatch::ensureRecords($pdo); QueueTruth::ensure($pdo); QueueReview::ensure($pdo); TeamRunner::ensure($pdo);
$pdo->exec("CREATE TABLE IF NOT EXISTS ai_batches (id INT AUTO_INCREMENT PRIMARY KEY, ticket INT, status VARCHAR(12), created_at DATETIME)");
$pdo->exec("CREATE TABLE IF NOT EXISTS feature_switches (switch_key VARCHAR(64) NOT NULL PRIMARY KEY, state VARCHAR(8) NOT NULL DEFAULT 'off', share_pct TINYINT UNSIGNED NOT NULL DEFAULT 0, killed TINYINT(1) NOT NULL DEFAULT 0, note VARCHAR(255) NOT NULL DEFAULT '', updated_at DATETIME NULL, updated_by INT NULL)");
$pdo->exec("CREATE TABLE IF NOT EXISTS search_index_state (k VARCHAR(64) NOT NULL PRIMARY KEY, v MEDIUMTEXT NULL, updated_at DATETIME NULL)");
$pdo->exec('CREATE TABLE IF NOT EXISTS site_release_settings (k VARCHAR(40) NOT NULL PRIMARY KEY, v TEXT NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
$pdo->exec("CREATE TABLE IF NOT EXISTS site_releases (id INT NOT NULL PRIMARY KEY, state VARCHAR(20) NOT NULL DEFAULT 'staged', zip_name VARCHAR(190) NOT NULL DEFAULT '', live_at DATETIME NULL)");
$mk = fn (string $what, array $set = []) => (function () use ($pdo, $what, $set) { $id = GaugeTasks::add($pdo, 'area:records', $what, 'asked', '', 'tester', 1);
    if ($set) { $k = array_keys($set); $pdo->prepare('UPDATE control_gauge_tasks SET ' . implode(', ', array_map(fn ($c) => "$c = ?", $k)) . ' WHERE id = ?')->execute([...array_values($set), $id]); } return $id; })();
$recs = function (int $id, string $like) use ($pdo): int { $st = $pdo->prepare('SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = ? AND body LIKE ?'); $st->execute([$id, $like]); return (int) $st->fetchColumn(); };
$task = fn (int $id) => GaugeTasks::task($pdo, $id);
$open = fn (int $id) => count(array_filter(GaugeTasks::steps($pdo, $id), fn ($s) => $s['done_at'] === null));
$verifier = fn (int $id, string $body) => QueueDispatch::record($pdo, $id, 'Verifier (session_01CXLi5kvAfu2aNwQGUCA7H7)', 'result', $body, 'verifier');
$byte = fn (int $id, int $rid) => QueueDispatch::record($pdo, $id, 'system · ReleaseWatch', 'outcome', 'Release #' . $rid . ' synced and byte-checked by the site (https://github.com/x/y/commit/abc): this task can close.', 'release-watch');
// a byte check written with no event (a lost event: the drain's joins() is the backstop)
$byteRaw = fn (int $id, int $rid) => $pdo->prepare("INSERT INTO control_ticket_sessions (task_id, at, session, role, kind, body) VALUES (?, UTC_TIMESTAMP(), 'system · ReleaseWatch', 'release-watch', 'outcome', ?)")->execute([$id, 'Release #' . $rid . ' synced and byte-checked by the site (https://github.com/x/y/commit/abc): this task can close.']);
$sketch = fn (int $id, string $confirm = '') => GaugeTasks::stepAdd($pdo, $id, 'its words', "Draw the flow screen by screen, in the brand's tokens, before it's built", $confirm !== '' ? $confirm : "A person has the sketch: it fits 390px, uses only the brand's tokens, and each screen has one clear next action", 'system · Public UI/UX Designers (accepting system · Public UI/UX Designers)');
$mockup = fn (int $id, string $ref) => $pdo->prepare("INSERT INTO control_design_reviews (task_id, at, kind, role, ref, who) VALUES (?, UTC_TIMESTAMP(), 'mockup', 'ux-prototyper', ?, 'UI/UX designer (27)')")->execute([$id, $ref]);
$deliver = fn (int $id, string $at) => $pdo->prepare("INSERT INTO control_ticket_sessions (task_id, at, session, role, kind, body) VALUES (?, ?, 'Project Manager (pm-run 49884048086)', 'project-manager', 'decision', ?)")->execute([$id, $at, DecidingPm::DELIVER . 'pm-run 49884048086 delivers it now, group "g", P2, team: builder, verifier']);

$pdo->exec("ALTER TABLE control_gauge_tasks AUTO_INCREMENT = 2035"); $t2035 = $mk('The PM rebuilt as one deciding agent');
Switches::set($pdo, 'pm_task_calls', 'on', 0, false, 'on', 7);
GaugeTasks::fromGit($pdo, json_encode(['moves' => [['n' => 1, 'session' => 'Builder (session_test)', 'id' => 2035, 'deciding_pm' => 'on']]]));
$ok($t2035 === 2035 && DecidingPm::on($pdo) && !TaskCall::on($pdo), 'the deciding PM is on, the stage dispatch off');

$h = fn (int $s) => gmdate('Y-m-d H:i:s', time() - $s);
$pdo->prepare("INSERT INTO site_releases (id, state, zip_name, live_at) VALUES (617, 'live', 'legal-texts-113b.zip', ?), (620, 'live', 'nav-json-284.zip', ?), (628, 'live', 'founder-notices-199.zip', ?), (600, 'live', 'old-thing.zip', ?), (640, 'staged', 'held-one.zip', NULL)")
    ->execute([$h(3 * 3600), $h(3 * 3600), $h(3600), $h(30 * 3600)]);
$v113 = "Verify: pass: release #617's 4 files are in Sync 902971e (LegalTexts.php, legal-seed.php, legal-editor.php byte-identical; faq.md since replaced by #625, #113's entries still present). Ticket stage reads planning, not confirmation.";
$plan = ['stage' => 'planning', 'stage_at' => $h(5 * 3600)];

// ---- (A) #113: Planning, #617 Live and byte-checked, its verifier passed; only the pre-build sketch step open, its mockup recorded
$a = $mk('Legal texts: the Terms and Seller Agreement reviewed, then published (F.7)', $plan + ['rel' => 'legal-texts-113b.zip', 'session' => 'Builder (session_01CXLi5i7AdHcaWkcjawFdV3)']);
$sa = $sketch($a); $byteRaw($a, 617);
$pdo->prepare("INSERT INTO control_ticket_sessions (task_id, at, session, role, kind, body) VALUES (?, UTC_TIMESTAMP(), 'Session (session_01CXLi5kvAfu2aNwQGUCA7H7)', 'verifier', 'result', ?)")->execute([$a, $v113]);
$ok($task($a)['cleared_at'] === null && $open($a) === 1, '#113 as on live at 21:45: verified, Live and byte-checked, one open step (the sketch)');
$mockup($a, 'handoffs/2026-12-16-wq113-legal/terms-1280.png handoffs/2026-12-16-wq113-legal/terms-390.png');
$lines = DecidingPm::confirm($pdo); $t = $task($a);
$ok($t['cleared_at'] !== null && $t['stage'] === 'confirmation' && str_contains((string) $t['done_how'], 'legal-texts-113b.zip is live and byte-checked'), '#113: the drain closes it to Done (' . implode(' | ', $lines) . ')');
$s = GaugeTasks::steps($pdo, $a)[0];
$ok($s['done_at'] !== null && $s['done_by'] === DecidingPm::BY, 'its sketch step is confirmed by the deciding PM');
$ok($recs($a, DecidingPm::CONFIRM . 'step 1 confirmed: the sketch before the build is its recorded mockup (handoffs/2026-12-16-wq113-legal/terms-1280.png%release #617) is live.%') === 1, 'the step\'s confirmation names its evidence (the mockup record and the live release) on the ticket');
$ok(str_contains(DecidingPm::unconfirm($pdo, $a, 'tester'), 'undone') && $task($a)['cleared_at'] === null && $task($a)['stage'] === 'planning', 'Undo: the PM\'s Done taken back, at Planning again');
DecidingPm::confirm($pdo);
$ok($task($a)['cleared_at'] === null, 'after the Undo: not closed again on the same verifier record');

// ---- (B) no mockup recorded: the sketch step stays open, the ticket open, said once
$b = $mk('Verified, no mockup', $plan + ['rel' => 'legal-texts-113b.zip']);
$sketch($b); $byte($b, 617); $verifier($b, $v113);
DecidingPm::confirm($pdo); DecidingPm::confirm($pdo);
$ok($task($b)['cleared_at'] === null && $open($b) === 1, 'no mockup on record: the sketch step stays open, the ticket open');
$ok($recs($b, DecidingPm::CONFIRM . '%closes once its 1 open step is confirmed.') === 1, 'its wait is said once');

// ---- (C) a sketch step whose confirm asks a Tier 4 review of the sketch: never confirmed by the PM
$c = $mk('Verified, Tier 4 sketch', $plan + ['rel' => 'legal-texts-113b.zip']);
$sketch($c, "A person has the sketch: it fits 390px, uses only the brand's tokens, and each screen has one clear next action; it touches money, so its Tier 4 review sees the sketch");
$mockup($c, 'design/mockups/c-1280.png'); $byte($c, 617); $verifier($c, $v113);
DecidingPm::confirm($pdo);
$ok($task($c)['cleared_at'] === null && $open($c) === 1, 'a Tier 4 sketch step: left for its review, the ticket open');

// ---- (D) another kind of open step is never touched
$d = $mk('Verified, a person\'s step', $plan + ['rel' => 'legal-texts-113b.zip']);
GaugeTasks::stepAdd($pdo, $d, 'the page', 'Check the Seller Agreement reads as Jason wrote it', 'Jason confirms', 'tester');
$mockup($d, 'design/mockups/d-1280.png'); $byte($d, 617); $verifier($d, $v113);
DecidingPm::confirm($pdo);
$ok($task($d)['cleared_at'] === null && $open($d) === 1, 'a step that isn\'t the pre-build sketch stays open');

// ---- (E) #284: delivered by a deliver run, left at Planning; #620 Live and byte-checked; its wireframe step and mockup
$e = $mk('Immediate actions: live harms first', $plan + ['rel' => 'nav-json-284.zip', 'done_when' => 'a failing admin link shows a page with the reason, never raw JSON']);
$deliver($e, $h(4 * 3600));
GaugeTasks::stepAdd($pdo, $e, 'its words', "Sketch the wireframe of the screen it names, in the brand's tokens, before it's built", "A person has the sketch: it fits 390px, uses only the brand's tokens, and each screen has one clear next action", 'system · Public UI/UX Designers');
$mockup($e, 'design/mockups/284/284-261210232220-1280.png design/mockups/284/284-261210232220-390.png');
$ok(DecidingPm::joinDue($pdo, $e, $task($e), $h(4 * 3600)) === '', 'Live but not yet byte-checked: nothing due');
$byteRaw($e, 620);
$ok(DecidingPm::joinDue($pdo, $e, $task($e), $h(4 * 3600)) === 'advance', 'Live and byte-checked at Planning: its move to Confirmation is due');
$out = DecidingPm::joins($pdo); $hit = array_values(array_filter($out, fn ($l) => str_starts_with($l, '#' . $e . ': to Confirmation')));
$t = $task($e);
$ok($hit !== [] && $t['stage'] === 'confirmation' && $t['cleared_at'] === null, 'the drain moves it to Confirmation, still open (' . ($hit[0] ?? 'nothing') . ')');
$ok($open($e) === 0, 'its pre-build wireframe step is confirmed by its recorded mockup');
$mv = $pdo->prepare("SELECT COUNT(*) FROM control_gauge_task_moves WHERE task_id = ? AND from_stage = 'planning' AND to_stage = 'confirmation'"); $mv->execute([$e]);
$ok((int) $mv->fetchColumn() === 1, 'the move is in its History');
$ok($recs($e, DecidingPm::CONFIRM . 'moved to Confirmation: its release nav-json-284.zip (#620)%Undo: queue.py pm ' . $e . ' unconfirm') === 1, 'said on the ticket, with its Undo');
$ok($recs($e, 'Called a task session (verify%') + $recs($e, 'Verify call%') > 0, 'its verify started on this event, or why not is said on the ticket');
$n0 = $recs($e, '%'); DecidingPm::joins($pdo);
$ok($task($e)['stage'] === 'confirmation' && $recs($e, DecidingPm::CONFIRM . 'moved%') === 1, 'the next drain doesn\'t move or say it again');
$ok(str_contains(DecidingPm::unconfirm($pdo, $e, 'tester'), 'undone: at Planning again') && $task($e)['stage'] === 'planning', 'Undo: back at Planning');
DecidingPm::joins($pdo);
$ok($task($e)['stage'] === 'planning', 'after the Undo: never moved again on that release');

// ---- (F) the event: #199's byte check arrives while it sits at Planning (DecidingPm::onRecord), no step, its Done when
$g = $mk('Notices to Jason only when he must act', $plan + ['rel' => 'founder-notices-199.zip', 'done_when' => 'every founder notice has a verb title and one button']);
$deliver($g, $h(2 * 3600));
$body = 'Release #628 synced and byte-checked by the site (https://github.com/x/y/commit/def): this task can close.';
QueueDispatch::record($pdo, $g, 'system · ReleaseWatch', 'outcome', $body, 'release-watch');
DecidingPm::onRecord($pdo, $g, 'system · ReleaseWatch', 'outcome', $body);
$ok($task($g)['stage'] === 'confirmation' && $task($g)['cleared_at'] === null, '#199\'s byte check moves it to Confirmation on the event (onRecord), open for its verify');

// ---- (G) what never moves: an older release than the delivery, a part with more to come, a session's ticket, a release not Live, not delivered
$o = $mk('Delivered after an older release', $plan + ['rel' => 'old-thing.zip', 'done_when' => 'x']); $deliver($o, $h(2 * 3600)); $byte($o, 600);
$pdo->exec("INSERT INTO site_release_settings (k, v) VALUES ('more:620', 'the second half')");
$p = $mk('One part of more', $plan + ['rel' => 'nav-json-284.zip', 'done_when' => 'x']); $deliver($p, $h(4 * 3600)); $byte($p, 620);
$q = $mk('A session has it', $plan + ['rel' => 'founder-notices-199.zip', 'done_when' => 'x', 'session' => 'Builder (session_x)', 'session_at' => gmdate('Y-m-d H:i:s')]); $deliver($q, $h(2 * 3600)); $byteRaw($q, 628);
$r = $mk('Not Live yet', $plan + ['rel' => 'held-one.zip', 'done_when' => 'x']); $deliver($r, $h(2 * 3600));
$u = $mk('Not the PM\'s', $plan + ['rel' => 'founder-notices-199.zip', 'done_when' => 'x']); $byte($u, 628);
DecidingPm::joins($pdo);
foreach (['an older release' => $o, 'a part with more to come' => $p, 'a session\'s ticket' => $q, 'a release not Live' => $r] as $w => $x)
    $ok($task($x)['stage'] === 'planning', 'never moved: ' . $w);
// #2035 r3f: a ticket the PM didn't deliver whose own release is Live and byte-checked now moves to Confirmation on that byte check and
// its verify starts (DecidingPm::liveVerify: the PM owns Confirmation for every ticket; #2033's miss), with its Undo
$ok($task($u)['stage'] === 'confirmation' && $task($u)['cleared_at'] === null, 'r3f: a ticket the PM didn\'t deliver: to Confirmation on its byte check, open for its verify');
$pdo->exec("DELETE FROM site_release_settings WHERE k = 'more:620'");

// ---- (H) the deciding PM off: nothing moves
GaugeTasks::fromGit($pdo, json_encode(['moves' => [['n' => 2, 'session' => 'Builder (session_test)', 'id' => 2035, 'deciding_pm' => 'undo']]]));
$w2 = $mk('Delivered while the PM is off', $plan + ['rel' => 'founder-notices-199.zip', 'done_when' => 'x']); $deliver($w2, $h(2 * 3600)); $byte($w2, 628);
DecidingPm::resume($pdo);
$ok(!DecidingPm::on($pdo) && $task($w2)['stage'] === 'planning', 'with the deciding PM undone: resume() moves nothing');

echo "\n" . ($n - $f) . "/$n passed\n";
$pdo->exec('DROP DATABASE IF EXISTS dpm3e_test');
exit($f ? 1 : 0);
