<?php
// tools/pipeline-repairs-tests/meta-loop.php — ticket #1136 (handoffs/pipeline-map-2026-12-11.md §3 S7, §5 order 10): the Unstick /
// privacy-check loop is stopped and its tickets closed with a copy, a reason and Undo. On the real classes (TeamRunner, QueueReview,
// GaugeTasks, QueueDispatch) against MariaDB:
//   - pure: TeamRunner::metaKind; QueueReview::metaPlan (keep, merge, retire);
//   - the privacy step still proposes on a real ticket (the edge: a real control stays) and its Accept puts the checks on the ticket itself as steps, never a check ticket (#2031);
//     it never proposes on an Unstick ticket or a check ticket;
//   - the stall step still flags a real ticket; never an Unstick ticket, never a privacy-check ticket;
//   - the cleanup (QueueReview::consolidateMeta): nested tickets consolidated into their root, an Unstick of a closed ticket too, a
//     withdrawn root's retired; a first-level privacy check and a first-level Unstick of an open ticket kept; one with a release in
//     flight kept; each closed ticket's History says why and names its root; its open asks and proposals closed; a copy first;
//   - run twice: no change; Undo (QueueReview::undoApply, and the queue move undo_review) reopens every one; never run over an Undo.
// Run: php tools/pipeline-repairs-tests/meta-loop.php <app folder: the live sync-app with this build's app/ over it>
//      (DB_HOST, DB_PORT, DB_USERNAME, DB_PASSWORD, DB_DATABASE: a test database it drops and makes again; MariaDB or MySQL)
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); if (!is_file("$app/lib/QueueReview.php")) { fwrite(STDERR, "usage: php meta-loop.php <app folder>\n"); exit(2); }
putenv('TV_TEST=1');
$db = getenv('DB_DATABASE') ?: 'lv_main'; if (!preg_match('/^[a-z0-9_]+$/', $db)) { fwrite(STDERR, "DB_DATABASE?\n"); exit(2); }
$pdo0 = new PDO('mysql:host=' . (getenv('DB_HOST') ?: 'localhost') . ';port=' . (getenv('DB_PORT') ?: '3306') . ';charset=utf8mb4', getenv('DB_USERNAME') ?: 'tv', getenv('DB_PASSWORD') ?: 'tv', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo0->exec("DROP DATABASE IF EXISTS `$db`"); $pdo0->exec("CREATE DATABASE `$db` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"); $pdo0 = null;
foreach (['Database', 'ControlLog', 'GaugeTasks', 'QueueTruth', 'QueueReview', 'QueueDispatch', 'PmCommand', 'DraftCheck', 'TaskCall', 'TeamRunner', 'TeamRoster'] as $c) require_once "$app/lib/$c.php";
$pdo = Database::connection(); $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pass = 0; $fail = 0;
$ok = function (bool $b, string $w, $got = null) use (&$pass, &$fail) { if ($b) { $pass++; echo "  ok  $w\n"; } else { $fail++; echo "FAIL  $w" . ($got !== null ? ' — ' . json_encode($got, JSON_UNESCAPED_UNICODE) : '') . "\n"; } };
$pdo->exec("CREATE TABLE IF NOT EXISTS team_roster (id INT AUTO_INCREMENT PRIMARY KEY, slug VARCHAR(60))");
$pdo->exec("CREATE TABLE IF NOT EXISTS feature_switches (switch_key VARCHAR(60) PRIMARY KEY, state VARCHAR(10), share_pct INT DEFAULT 0, killed TINYINT DEFAULT 0, note VARCHAR(255), updated_by INT NULL, updated_at DATETIME)");
$pdo->exec("CREATE TABLE IF NOT EXISTS ai_batches (id INT AUTO_INCREMENT PRIMARY KEY, ticket INT, status VARCHAR(20), created_at DATETIME)");
GaugeTasks::ensure($pdo); ControlLog::ensure($pdo); QueueDispatch::ensure($pdo); QueueDispatch::ensureRecords($pdo); QueueTruth::ensure($pdo); QueueReview::ensure($pdo); QueueReview::ensureApply($pdo); TeamRunner::ensure($pdo);
$have = array_column($pdo->query('SHOW COLUMNS FROM control_gauge_tasks')->fetchAll(PDO::FETCH_ASSOC), 'Field');
if (!in_array('build_brief', $have, true)) $pdo->exec('ALTER TABLE control_gauge_tasks ADD COLUMN build_brief TEXT NULL');
if (!in_array('due_on', $have, true)) $pdo->exec('ALTER TABLE control_gauge_tasks ADD COLUMN due_on DATE NULL');
TaskCall::$sender = fn (string $ev, array $p) => 'not sent (a test)'; TaskCall::$claims = fn () => [];

$next = 100;
// a ticket as the code makes it: its source and parent (TeamRunner::unstick, accept()'s privacy branch), idle 3 days at Planning
$mk = function (string $what, array $set = []) use ($pdo, &$next): int {
    $id = max($next, 1 + (int) $pdo->query('SELECT COALESCE(MAX(id), 0) FROM control_gauge_tasks')->fetchColumn()); $next = $id + 1;
    $r = $set + ['source' => '', 'parent_id' => null, 'stage' => 'planning', 'rel' => '', 'why' => 'why', 'priority' => null];
    $pdo->prepare("INSERT INTO control_gauge_tasks (id, gauge, item, what, why, source, kind, bucket, value, who, uid, ticket, stage, rel, parent_id, priority, goal, done_when, owner, session, at, stage_at)
        VALUES (?, 'area:records', ?, ?, ?, ?, 'fix', 'task', '', 't', 0, 'work', ?, ?, ?, ?, 'g', 'It reads right', 'system · Project Manager', '', UTC_TIMESTAMP() - INTERVAL 4 DAY, UTC_TIMESTAMP() - INTERVAL 3 DAY)")
        ->execute([$id, mb_substr($what, 0, 255), $what, $r['why'], $r['source'], $r['stage'], $r['rel'], $r['parent_id'], $r['priority']]);
    return $id;
};
$unstick = fn (int $of, string $words, array $set = []) => $mk('Unstick task #' . $of . ': ' . $words, ['source' => TeamRunner::PM_SOURCE . $of . ')', 'parent_id' => $of] + $set);
$check = fn (int $of, string $words, array $set = []) => $mk('Privacy and 0066 check for task #' . $of . ': ' . $words, ['source' => TeamRunner::PRIVACY_SOURCE . $of . ')', 'parent_id' => $of] + $set);
$row = fn (int $id) => $pdo->query("SELECT * FROM control_gauge_tasks WHERE id = $id")->fetch(PDO::FETCH_ASSOC);
$isOpen = fn (int $id) => ($r = $row($id)) && $r['cleared_at'] === null && $r['undone_at'] === null && $r['retired_at'] === null && $r['merged_into'] === null;
$hist = fn (int $id) => implode("\n", array_column(GaugeTasks::history($pdo, $id), 'what'));

// ---- 1. pure
$ok(TeamRunner::metaKind(['source' => TeamRunner::PM_SOURCE . '5)']) === 'unstick' && TeamRunner::metaKind(['source' => TeamRunner::PRIVACY_SOURCE . '5)']) === 'privacy', 'metaKind: an Unstick ticket and a privacy-check ticket, by their source lines');
$ok(TeamRunner::metaKind(['source' => 'the session manager, 2026-12-02']) === '' && TeamRunner::metaKind([]) === '' && TeamRunner::metaKind(['source' => TeamRunner::SIMPLE_SOURCE . '5)']) === '', 'metaKind: any other ticket is not one');
$real = fn (int $id, array $x = []) => $x + ['id' => $id, 'meta' => '', 'closed' => false, 'undone' => false, 'merged_into' => 0];
$meta = fn (int $id, string $k) => ['id' => $id, 'meta' => $k, 'closed' => false, 'undone' => false, 'merged_into' => 0];
$p = QueueReview::metaPlan('privacy', [$real(7)]);
$ok($p[0] === 'keep' && str_contains($p[1], 'decisions/0066'), 'metaPlan: a privacy and 0066 check of a real ticket is kept (a real control)', $p);
$p = QueueReview::metaPlan('privacy', [$real(7, ['closed' => true])]);
$ok($p[0] === 'keep', 'metaPlan: … also when its ticket is closed (never closed by the cleanup)', $p);
$p = QueueReview::metaPlan('unstick', [$real(7)]);
$ok($p[0] === 'keep' && str_contains($p[1], 'still open'), 'metaPlan: an Unstick of a real ticket still open is kept', $p);
$p = QueueReview::metaPlan('unstick', [$real(7, ['closed' => true])]);
$ok($p[0] === 'merge' && $p[1] === 7 && str_contains($p[2], 'nothing is left to unstick') && str_contains($p[2], 'Its root: #7'), 'metaPlan: an Unstick of a closed (done) ticket is consolidated into it', $p);
$p = QueueReview::metaPlan('unstick', [$real(7, ['closed' => true, 'undone' => true])]);
$ok($p[0] === 'retire' && $p[1] === 7 && str_contains($p[2], 'withdrawn'), 'metaPlan: … of a withdrawn ticket is retired (nothing to consolidate into)', $p);
$p = QueueReview::metaPlan('unstick', [$real(7, ['closed' => true, 'merged_into' => 9])]);
$ok($p[0] === 'merge' && $p[1] === 9, 'metaPlan: … of a ticket consolidated into #9 goes into #9', $p);
$p = QueueReview::metaPlan('privacy', [$meta(8, 'unstick'), $real(7)]);
$ok($p[0] === 'merge' && $p[1] === 7 && str_contains($p[2], 'itself an Unstick ticket (#8)') && str_contains($p[2], 'Its root: #7') && str_contains($p[2], '#1136'), 'metaPlan: a privacy check of an Unstick ticket is nested: into its root, with why', $p);
$p = QueueReview::metaPlan('unstick', [$meta(8, 'privacy'), $meta(6, 'unstick'), $meta(5, 'privacy'), $real(7)]);
$ok($p[0] === 'merge' && $p[1] === 7 && str_contains($p[2], 'itself a privacy-check ticket (#8)'), 'metaPlan: 4 deep: into the real root, not the ticket above it', $p);
$p = QueueReview::metaPlan('unstick', [$meta(8, 'privacy'), $meta(6, 'unstick')]);
$ok($p[0] === 'keep' && str_contains($p[1], 'root wasn\'t found'), 'metaPlan: a chain that doesn\'t end at a real ticket is kept (never guessed)', $p);
$ok(QueueReview::metaPlan('', [$real(7)])[0] === 'keep' && QueueReview::metaPlan('unstick', [])[0] === 'keep', 'metaPlan: not a ticket about a ticket, or no parent: kept');

// ---- 2. the steps (the loop's two links)
$r1 = $mk('A personal email address shows on the members page');           // a real ticket whose words touch privacy
$t = GaugeTasks::task($pdo, $r1);
$ok(TeamRunner::privacyFor($pdo, $t) !== null && TeamRunner::applies($pdo, 'privacy', $t), 'the privacy step still proposes its check on a real ticket (decisions/0066, R33)');
// its Accept opens the check ticket, as before
$pdo->prepare("INSERT INTO team_runs (at, role, task_id, step, state, proposal) VALUES (UTC_TIMESTAMP(), 'privacy-guards', ?, 'privacy', 'proposed', ?)")
    ->execute([$r1, json_encode(['check' => TeamRunner::privacyFor($pdo, $t)])]);
$rid = (int) $pdo->lastInsertId(); $msg = '';
try { $msg = TeamRunner::accept($pdo, $rid, 'tester'); } catch (Throwable $x) { $msg = 'threw: ' . $x->getMessage(); }
$p1 = TeamRunner::privacyTicket($pdo, $r1);
$ok($p1 === 0 && str_contains($msg, 'No check ticket is opened') && count(GaugeTasks::steps($pdo, $r1)) > 0, '… and accepting it puts its checks on task #' . $r1 . ' as steps, no check ticket (#2031)', $msg);
if ($p1 <= 0) $p1 = $check($r1, 'A personal email address shows on the members page');
$pdo->exec("UPDATE control_gauge_tasks SET at = UTC_TIMESTAMP() - INTERVAL 4 DAY, stage_at = UTC_TIMESTAMP() - INTERVAL 3 DAY, goal = 'g', done_when = 'd' WHERE id = $p1");
$tp = GaugeTasks::task($pdo, $p1);
$ok(TeamRunner::metaKind($tp) === 'privacy' && !TeamRunner::applies($pdo, 'privacy', $tp), 'the privacy step never proposes on its own check ticket (as before)');
$ok(TeamRunner::stallFor($pdo, $tp) === null && !TeamRunner::applies($pdo, 'stall', $tp), 'the stall step skips a privacy-check ticket, idle 3 days (the loop\'s first link, S7)');
$u1 = $unstick($r1, 'A personal email address shows on the members page');
$tu = GaugeTasks::task($pdo, $u1);
$ok(TeamRunner::privacyFor($pdo, $tu) !== null, '(an Unstick ticket repeats its parent\'s words, so the privacy rule alone would match it)');
$ok(!TeamRunner::applies($pdo, 'privacy', $tu), 'the privacy step skips an Unstick ticket (the loop\'s second link, S7)');
$ok(TeamRunner::stallFor($pdo, $tu) === null && !TeamRunner::applies($pdo, 'stall', $tu), 'no Unstick of an Unstick (as before)');
$r2 = $mk('Fix a typo on the FAQ');
$s = TeamRunner::stallFor($pdo, GaugeTasks::task($pdo, $r2));
$ok(is_array($s) && $s['level'] === 'ticket', 'the stall step still flags a real ticket idle past its limit', $s);
// #1126 r2: the stall is said on the ticket itself (a 'stall' run), never an Unstick ticket; still idle as long again, its session ask follows
$s = TeamRunner::stallFor($pdo, GaugeTasks::task($pdo, $r1));
$ok(is_array($s) && $s['level'] === 'ticket', 'a real ticket idle past its limit whose stall wasn\'t said yet: said on the ticket first (#1126 r2), whatever Unstick ticket it has', $s);
$pdo->prepare("INSERT INTO team_runs (at, role, task_id, step, did, state) VALUES (UTC_TIMESTAMP() - INTERVAL 2 DAY, 'project-manager', ?, 'stall', ?, 'done')")->execute([$r1, TeamRunner::STALL_SAID . ': 1 day at Planning']);
$said = (int) $pdo->lastInsertId();
$s = TeamRunner::stallFor($pdo, GaugeTasks::task($pdo, $r1));
$ok(is_array($s) && $s['level'] === 'session' && (int) $s['child'] === $said, 'a real ticket whose stall was said and stayed idle as long again still gets its session ask (#1126 r2)', $s);

// ---- 3. the cleanup
$u2 = $unstick($p1, 'Privacy and 0066 check for task #' . $r1 . ': A personal email address shows');            // nested, depth 2
$p2 = $check($u2, 'Unstick task #' . $p1 . ': Privacy and 0066 check for task #' . $r1 . ': A personal');          // depth 3
$u3 = $unstick($p2, 'Privacy and 0066 check for task #' . $u2 . ': Unstick task #' . $p1, ['stage' => 'building']);   // depth 4
$r3 = $mk('A done ticket about private data'); $pdo->exec("UPDATE control_gauge_tasks SET cleared_at = UTC_TIMESTAMP(), done_how = 'Done: x.zip is live' WHERE id = $r3");
$u4 = $unstick($r3, 'A done ticket about private data');     // first-level, its ticket done
$p4 = $check($r3, 'A done ticket about private data');       // first-level privacy check: kept whatever
$r5 = $mk('A withdrawn ticket'); $pdo->exec("UPDATE control_gauge_tasks SET undone_at = UTC_TIMESTAMP(), done_how = 'Withdrawn: a duplicate' WHERE id = $r5");
$u5 = $unstick($r5, 'A withdrawn ticket');                  // root withdrawn: retired
$p5 = $check($u5, 'Unstick task #' . $r5 . ': A withdrawn ticket');   // nested, root withdrawn: retired
$r7 = $mk('The ticket that replaced another'); $r6 = $mk('An old ticket');
QueueReview::consolidate($pdo, $r6, $r7, 'tester');
$u6 = $unstick($r6, 'An old ticket');                       // its ticket consolidated into r7
$u8 = $unstick($p4, 'Privacy and 0066 check for task #' . $r3, ['stage' => 'implementation', 'rel' => 'x-fix.zip']);   // nested, a release in flight: kept
QueueDispatch::record($pdo, $u2, 'system · Project Manager', 'question', 'Draft needs the Project Manager: Not drafted: its plan names no file of the site.');
$pdo->prepare("INSERT INTO team_runs (at, role, task_id, step, state, proposal) VALUES (UTC_TIMESTAMP(), 'project-manager', ?, 'gate', 'proposed', '{}')")->execute([$p2]);
$prop = (int) $pdo->lastInsertId();
$openQ = fn (int $id) => (int) $pdo->query("SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = $id AND kind = 'question' AND answered_at IS NULL")->fetchColumn();
$before = $pdo->query("SELECT id, undone_at, cleared_at, done_how, merged_into, retired_at, stage, rel FROM control_gauge_tasks ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);

$line = QueueReview::consolidateMeta($pdo);
$ok(str_contains($line, 'ran: 5 consolidated into their roots, 2 retired (root withdrawn), 1 kept') && str_contains($line, 'undo-review 1136 meta-1136'), 'the cleanup ran and says what it did, with its Undo', $line);
foreach ([[$u2, $r1], [$p2, $r1], [$u3, $r1]] as [$id, $root]) { $r = $row($id);
    $ok($r['undone_at'] !== null && (int) $r['merged_into'] === $root && $r['done_how'] === 'Consolidated into #' . $root, '#' . $id . ' (nested) is consolidated into its root #' . $root, [$r['merged_into'], $r['done_how']]);
    $h = $hist($id);
    $ok(str_contains($h, 'Task #' . $id . ' closed: ') && str_contains($h, 'Its root: #' . $root) && str_contains($h, 'no longer make a ticket about a ticket') && str_contains($h, 'Undo: queue.py undo-review 1136 meta-1136'), '… its History says why, names its root and its Undo', $h); }
$r = $row($u4); $ok($r['undone_at'] !== null && (int) $r['merged_into'] === $r3 && str_contains($hist($u4), 'nothing is left to unstick'), 'an Unstick of a done ticket is consolidated into it, with why', $r['done_how']);
$r = $row($u6); $ok((int) $r['merged_into'] === $r7, 'an Unstick of a ticket consolidated into #' . $r7 . ' goes into #' . $r7, $r['merged_into']);
foreach ([$u5, $p5] as $id) { $r = $row($id); $ok($r['undone_at'] !== null && $r['retired_at'] !== null && $r['merged_into'] === null && str_starts_with((string) $r['done_how'], 'Retired: ') && str_contains($hist($id), 'Its root: #' . $r5 . ', which is withdrawn'), '#' . $id . ' (its root withdrawn) is retired as History, with why', $r['done_how']); }
$ok($isOpen($p1) && $isOpen($p4), 'a privacy and 0066 check of a real ticket stays open (open ticket, and done ticket)');
$ok($isOpen($u1), 'a first-level Unstick of a real ticket still open stays');
$ok($isOpen($u8) && (string) $row($u8)['rel'] === 'x-fix.zip', 'a nested one with a release in flight is kept, as it stood');
$ok($isOpen($r1) && $isOpen($r2) && $isOpen($r7) && $row($r3)['cleared_at'] !== null, 'no real ticket changed');
$ok($openQ($u2) === 0 && $pdo->query("SELECT settled_at IS NOT NULL FROM team_runs WHERE id = $prop")->fetchColumn() == 1, 'a closed ticket\'s open ask is answered and its open proposal closed, with the reason');
$ok((int) $pdo->query("SELECT COUNT(*) FROM control_gauge_tasks")->fetchColumn() === count($before), 'no row deleted');
$cp = $pdo->query("SELECT result FROM control_queue_apply WHERE plan = 'meta-1136' AND step = 'copy'")->fetchColumn();
$ok(is_string($cp) && preg_match('/^copy \d{8}-\d{6}-[0-9a-f]{6}: .*control_gauge_tasks/', $cp) === 1, 'a copy of the tables was made first (decisions/0162)', $cp);
$q = GaugeTasks::queue($pdo); $ids = array_map(fn ($x) => (int) $x['id'], array_filter($q, fn ($x) => in_array($x['state'], ['withdrawn', 'done'], true) === false));
$ok(!array_intersect([$u2, $p2, $u3, $u4, $u5, $p5, $u6], $ids) && in_array($p1, $ids, true) && in_array($u1, $ids, true), 'the open queue no longer lists them; the kept ones are still there');
$ok($row($u4)['retired_at'] !== null, 'the one consolidated into a done ticket retires with it (QueueReview::retireDone, the queue\'s read)');
// the loop does not start again on what is left
$made = (int) $pdo->query("SELECT COUNT(*) FROM control_gauge_tasks")->fetchColumn();
foreach ([$p1, $u1, $p4, $u8] as $id) { $t = GaugeTasks::task($pdo, $id); $ok(!TeamRunner::applies($pdo, 'stall', $t) && !TeamRunner::applies($pdo, 'privacy', $t), '#' . $id . ' (kept): neither step makes a ticket about it'); }

// ---- 4. twice: no change
$snap = fn () => json_encode([$pdo->query("SELECT id, undone_at IS NULL u, cleared_at IS NULL c, done_how, merged_into, retired_at IS NULL r FROM control_gauge_tasks ORDER BY id")->fetchAll(PDO::FETCH_ASSOC),
    (int) $pdo->query("SELECT COUNT(*) FROM control_queue_apply")->fetchColumn(), (int) $pdo->query("SELECT COUNT(*) FROM control_log")->fetchColumn(), (int) $pdo->query("SELECT COUNT(*) FROM control_ticket_sessions")->fetchColumn()]);
$s1 = $snap(); $again = QueueReview::consolidateMeta($pdo);
$ok($again === '' && $snap() === $s1, 'run twice: nothing changes, nothing is said', $again);
$late = $unstick($p1, 'made after the cleanup');   // (the code no longer makes one; a hand-made one is not swept by a second run)
$ok(QueueReview::consolidateMeta($pdo) === '' && $isOpen($late), 'it runs once: its end is recorded, later runs do nothing');
$pdo->exec("UPDATE control_gauge_tasks SET undone_at = UTC_TIMESTAMP(), done_how = 'Withdrawn: test' WHERE id = $late");

// ---- 5. Undo reopens
$mv = ['moves' => [['n' => 1, 'session' => 'Session (test)', 'id' => 1136, 'undo_review' => 'meta-1136']]];
$l = GaugeTasks::fromGit($pdo, json_encode($mv));
$ok(isset($l[0]) && str_contains($l[0], 'Undone: ') && !str_contains($l[0], 'refused'), 'Undo by its queue move (queue.py undo-review 1136 meta-1136)', $l);
foreach ([$u2, $p2, $u3, $u4, $u5, $p5, $u6] as $id) { $r = $row($id); $b = current(array_filter($before, fn ($x) => (int) $x['id'] === $id));
    $ok($isOpen($id) && (string) $r['done_how'] === (string) $b['done_how'] && $r['stage'] === $b['stage'], '#' . $id . ' is open again, as it stood', [$r['undone_at'], $r['merged_into'], $r['retired_at'], $r['done_how']]); }
$ok($openQ($u2) === 1 && $pdo->query("SELECT settled_at IS NULL FROM team_runs WHERE id = $prop")->fetchColumn() == 1, 'its ask and proposal are open again');
$ok(str_contains($hist($u2), 'back as it stood: Undo'), 'the Undo is in its History');
$ok(QueueReview::consolidateMeta($pdo) === '' && $isOpen($u2), 'the cleanup never runs over its Undo');
$ok(QueueReview::undoApply($pdo, 'meta-1136', 'tester') === 'Nothing to undo.', 'Undo twice: nothing to undo');
foreach ([$u2, $p2] as $id) { $t = GaugeTasks::task($pdo, $id); $ok(!TeamRunner::applies($pdo, 'stall', $t) && !TeamRunner::applies($pdo, 'privacy', $t), '#' . $id . ' reopened: still no ticket about it (the loop stays stopped)'); }

// ---- 6. nothing to close: it ends without a copy
$pdo->exec('DELETE FROM control_queue_apply'); $pdo->exec("UPDATE control_gauge_tasks SET undone_at = UTC_TIMESTAMP() WHERE source LIKE 'the Project Manager (stall%' AND parent_id NOT IN ($r1)");
$pdo->exec("UPDATE control_gauge_tasks SET undone_at = UTC_TIMESTAMP() WHERE source LIKE 'the Privacy Guards%' AND parent_id NOT IN ($r1, $r3)");
$line = QueueReview::consolidateMeta($pdo);
$ok(str_contains($line, 'ran: 0 consolidated') && (int) $pdo->query("SELECT COUNT(*) FROM control_queue_apply WHERE step = 'copy'")->fetchColumn() === 0, 'only first-level tickets open: nothing closed, no copy needed, its end recorded', $line);

echo "\n$pass passed, $fail failed\n"; exit($fail ? 1 : 0);
