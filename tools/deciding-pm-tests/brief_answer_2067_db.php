<?php
// tools/deciding-pm-tests/brief_answer_2067_db.php — ticket #2067 r2k on a real MariaDB: the live app with this build's files over it.
//   php brief_answer_2067_db.php <app folder: the live sync-app with the build's app/ copied over it>   (DB_HOST, DB_USERNAME, DB_PASSWORD)
// Jason, 2026-12-17 (#201 move 16304): "Even if I answer here in the session the ticket would still function the same from either
// place. The ticket holds the brief and I address the brief and the ticket moves on." Two doors, one answer: the Decide button
// (GaugeTasks::answer, admin/api.php qanswer) and a session relaying his words (queue.py brief <id> answer a|b|o --note "…", applied by
// GaugeTasks::fromGit through answerRelayed -> answer). Both leave the same rows: the Resolution decided, its answer and his words,
// its precedent ticket (Urgent), its History, the held Work ticket's answer record, and the PM kicked to triage that ticket again
// (DecidingPm::work). The relay is refused unless the ticket is a Resolution waiting with its brief sent. Also r2i's site half:
// RETAKE_MAX_WITHDRAWN = 2 (a second self-withdrawal in a row is the PM's replan step, never a third re-take).
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/');
if (!is_file("$app/lib/DecidingPm.php")) { fwrite(STDERR, "usage: php brief_answer_2067_db.php <app folder>\n"); exit(2); }
foreach (['UsageMeter', 'AuditClock', 'Database', 'ControlLog', 'GaugeTasks', 'QueueTruth', 'QueueReview', 'QueueDispatch', 'TeamRunner', 'Switches', 'TaskCall', 'DecidingPm', 'SearchIndex', 'DesignGate', 'FlowGuard', 'Dispatcher', 'PmCommand'] as $c) require_once "$app/lib/$c.php";
$f = 0; $n = 0; $ok = function (bool $b, string $w) use (&$f, &$n) { $n++; echo ($b ? '  ok  ' : 'FAIL  ') . $w . "\n"; if (!$b) $f++; };
putenv('TV_TEST=1');

// ---- pure: the withdrawals in a row (triage.py withdrawn_in_a_row / replan_choice read the same) -----------------------------------
$D = DecidingPm::DELIVER . 'pm-run 1 delivers it now';
$W = 'Release withdrawn: its release g1.zip (release #700) was withdrawn: Withdrawn by itself: its checks on staging failed (contrast). Back at Building.';
$WD = 'Release withdrawn: its release g2.zip (release #701) was withdrawn: Withdrawn by itself: its Done when isn\'t met on staging (no row). Back at Building.';
$ok(DecidingPm::selfWithdrawn($WD) && DecidingPm::selfWithdrawn($W) && !DecidingPm::selfWithdrawn('Release withdrawn: its release x.zip (release #1) was withdrawn: by a person. Back at Building.'), 'pure: any self-withdrawal counts (checks failed, or its Done when not met: #677, #678), a person\'s never');
$ok(DecidingPm::inARow([$D, $W]) === [1, ''], 'pure: one withdrawal: 1 in a row');
$ok(DecidingPm::inARow([$D, $W, $D, $WD]) === [2, ''], 'pure: two in a row (either cause): 2, no choice yet');
$ok(DecidingPm::inARow([$D, $W, $D, 'PM delivery run 2: done · x.zip', $D, $W]) === [1, ''], 'pure: a delivery that wasn\'t withdrawn breaks the run');
$ok(DecidingPm::inARow([$D, $W, $D, $WD, DecidingPm::REPLAN . 'close — superseded by #9']) === [2, 'close'], 'pure: the PM\'s choice after the last withdrawal');
$ok(DecidingPm::inARow([$D, $W, $D, $WD, DecidingPm::REPLAN . 'rescope — smaller', $D, $W]) === [1, ''], 'pure: a rescope starts the count afresh');
$ok(DecidingPm::RETAKE_MAX_WITHDRAWN === 2 && DecidingPm::RETAKE_MAX === 3, 'RETAKE_MAX_WITHDRAWN 2 (triage.py\'s), RETAKE_MAX 3 still');
$ok(GaugeTasks::FOUNDER_ANSWERED === DecidingPm::FOUNDER_ANSWERED, 'one set of words for the Founder\'s answer record (GaugeTasks, DecidingPm, triage.py)');

// ---- the database --------------------------------------------------------------------------------------------------------------
$pdo = new PDO('mysql:host=' . (getenv('DB_HOST') ?: 'localhost') . ';charset=utf8mb4', getenv('DB_USERNAME') ?: 't', getenv('DB_PASSWORD') ?: 't', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('DROP DATABASE IF EXISTS ba2067_test'); $pdo->exec('CREATE DATABASE ba2067_test CHARACTER SET utf8mb4'); $pdo->exec('USE ba2067_test');
GaugeTasks::ensure($pdo); ControlLog::ensure($pdo); DesignGate::ensure($pdo);
$have = array_column($pdo->query('SHOW COLUMNS FROM control_gauge_tasks')->fetchAll(PDO::FETCH_ASSOC), 'Field');
if (!in_array('due_on', $have, true)) $pdo->exec('ALTER TABLE control_gauge_tasks ADD COLUMN due_on DATE NULL');
if (!in_array('build_brief', $have, true)) $pdo->exec('ALTER TABLE control_gauge_tasks ADD COLUMN build_brief TEXT NULL');
QueueDispatch::ensure($pdo); QueueDispatch::ensureRecords($pdo); QueueTruth::ensure($pdo); QueueReview::ensure($pdo); TeamRunner::ensure($pdo); PmCommand::ensure($pdo);
$pdo->exec("CREATE TABLE IF NOT EXISTS ai_batches (id INT AUTO_INCREMENT PRIMARY KEY, ticket INT, status VARCHAR(12), created_at DATETIME)");
$pdo->exec("CREATE TABLE IF NOT EXISTS feature_switches (switch_key VARCHAR(64) NOT NULL PRIMARY KEY, state VARCHAR(8) NOT NULL DEFAULT 'off', share_pct TINYINT UNSIGNED NOT NULL DEFAULT 0, killed TINYINT(1) NOT NULL DEFAULT 0, note VARCHAR(255) NOT NULL DEFAULT '', updated_at DATETIME NULL, updated_by INT NULL)");
$pdo->exec("CREATE TABLE IF NOT EXISTS search_index_state (k VARCHAR(64) NOT NULL PRIMARY KEY, v MEDIUMTEXT NULL, updated_at DATETIME NULL)");
$pdo->exec('CREATE TABLE IF NOT EXISTS site_release_settings (k VARCHAR(40) NOT NULL PRIMARY KEY, v TEXT NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
$pdo->exec("CREATE TABLE IF NOT EXISTS site_releases (id INT NOT NULL PRIMARY KEY, state VARCHAR(20) NOT NULL DEFAULT 'staged', zip_name VARCHAR(190) NOT NULL DEFAULT '', live_at DATETIME NULL)");
$set = function (int $id, array $set) use ($pdo) { $k = array_keys($set); $pdo->prepare('UPDATE control_gauge_tasks SET ' . implode(', ', array_map(fn ($c) => "$c = ?", $k)) . ' WHERE id = ?')->execute([...array_values($set), $id]); };
$mk = function (string $what, array $s = []) use ($pdo, $set) { $id = GaugeTasks::add($pdo, 'area:records', $what, 'asked', '', 'tester', 1);
    $set($id, $s + ['ticket' => 'work', 'stage' => 'planning', 'session' => '', 'done_when' => 'x-test passes']); return $id; };
$recs = function (int $id, string $like, string $kind = '%') use ($pdo): int { $st = $pdo->prepare('SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = ? AND kind LIKE ? AND body LIKE ?'); $st->execute([$id, $kind, $like]); return (int) $st->fetchColumn(); };
$task = fn (int $id) => GaugeTasks::task($pdo, $id);
$asks = []; $sent = [];
AuditClock::$askFor = function (string $e, array $p) use (&$asks) { $asks[] = [$e, $p]; return ''; };
AuditClock::$runsFor = function (string $file) { return []; };
TaskCall::$sender = function (string $ev, array $p) use (&$sent) { $sent[] = $p; return ''; }; TaskCall::$claims = fn () => [];
$pdo->exec("ALTER TABLE control_gauge_tasks AUTO_INCREMENT = 2035"); $mk('The PM rebuilt as one deciding agent', ['stage' => 'building']);
Switches::set($pdo, 'pm_task_calls', 'on', 0, false, 'on', 7);
GaugeTasks::fromGit($pdo, json_encode(['moves' => [['n' => 1, 'session' => 'Builder (session_test)', 'id' => 2035, 'deciding_pm' => 'on']]]));
if (defined('DecidingPm::PAR_STATE')) SearchIndex::setState($pdo, DecidingPm::PAR_STATE, '{"n":1}');
$ok(DecidingPm::on($pdo), 'setup: the deciding PM is on');
$pm = 'Project Manager (pm-run 50000000001)';
$quiet = function () use ($pdo) { $pdo->prepare('REPLACE INTO search_index_state (k, v, updated_at) VALUES (?, ?, UTC_TIMESTAMP())')->execute([DecidingPm::RUN_STATE, json_encode(['at' => time() - 4000, 'out_at' => time() - 3990, 'sig' => 'none'])]); };

// A Tier 5 Work ticket and its Decision Brief, waiting for the Founder (its brief sent), twice: one per door
$pair = function (string $tag) use ($pdo, $mk, $set, $pm) {
    $w = $mk('Choose the refund window (' . $tag . ')');
    QueueDispatch::record($pdo, $w, $pm, 'decision', DecidingPm::NOTE . 'Tier 5: how long a refund stays open (a money policy). The CEO takes it to Jason as a Decision Brief.', 'project-manager');
    $r = GaugeTasks::add($pdo, 'area:records', 'Decide: the refund window (' . $tag . ')', 'a money policy', 'task #' . $w, 'tester', 1, '', 'resolution', $w);
    $pdo->prepare('INSERT INTO control_gauge_task_briefs (task_id, decision, a_text, b_text) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE decision = VALUES(decision), a_text = VALUES(a_text), b_text = VALUES(b_text)')->execute([$r, 'How long may a buyer ask for a refund?', '14 days', '30 days']);
    $set($r, ['stage' => 'waiting', 'tier' => 5]);
    return [$w, $r];
};
[$w1, $r1] = $pair('button'); [$w2, $r2] = $pair('session');
$quiet(); $asks = [];
$ok(!in_array($w1, DecidingPm::work($pdo)['ids'], true) && !in_array($w2, DecidingPm::work($pdo)['ids'], true), 'before: a Tier 5 ticket waits on the Founder, outside the PM\'s work');

// Door 1: the Decide button (admin/api.php qanswer: the Founder's own login)
$m1 = GaugeTasks::answer($pdo, $r1, 'a', '14 days, as written', 'Jason');
$ok(str_starts_with($m1, 'Decided: A: 14 days.') && str_contains($m1, 'Task #' . $w1 . ', which it held, goes back to the Project Manager.'), 'button: decided, and says the held ticket goes back (' . $m1 . ')');
$k1 = count(array_filter($asks, fn ($a) => $a[0] === 'pm-run'));
$ok($k1 >= 1, 'button: the PM is kicked on that event (' . json_encode($asks) . ')');
$ok(in_array($w1, DecidingPm::work($pdo)['ids'], true) && DecidingPm::work($pdo)['mode'] === 'triage', 'button: the held ticket is triage work again, with the answer');

// Door 2: a session relays his words (queue.py brief <id> answer a --note "…")
$quiet(); $asks = [];
$S = 'Builder 2067 r2k (session_01CXLi5mAc64zLsuuVHBfTxg)';
$out = GaugeTasks::fromGit($pdo, json_encode(['moves' => [['n' => 2, 'session' => $S, 'id' => $r2, 'brief' => ['answer' => ['ans' => 'a', 'words' => '14 days, as written']]]]]));
$ok(count($out) === 1 && str_contains($out[0], 'the Founder\'s answer (relayed): Decided: A: 14 days.') && !str_contains($out[0], 'refused'), 'session: applied through the same answer() (' . ($out[0] ?? '') . ')');
$k2 = count(array_filter($asks, fn ($a) => $a[0] === 'pm-run'));
$ok($k2 === $k1, 'session: the PM is kicked the same way (' . $k2 . ' and ' . $k1 . ')');
$ok(in_array($w2, DecidingPm::work($pdo)['ids'], true), 'session: the held ticket is triage work again');

// The same rows, door by door (ids and who normalised)
$snap = function (int $w, int $r) use ($pdo, $task) {
    $b = GaugeTasks::brief($pdo, $r);
    $st = $pdo->prepare("SELECT id, what, why, stage, ticket, level FROM control_gauge_tasks WHERE parent_id = ? AND ticket = 'work'"); $st->execute([$r]); $p = $st->fetch(PDO::FETCH_ASSOC) ?: [];
    $rs = $pdo->prepare('SELECT kind, role, body FROM control_ticket_sessions WHERE task_id = ? ORDER BY id'); $rs->execute([$w]);
    $lg = $pdo->prepare("SELECT what FROM control_log WHERE what LIKE ? ORDER BY id"); $lg->execute(['Task #' . $r . ' %']);
    $norm = fn ($s) => str_replace(['#' . $w, '#' . $r, '#' . ($p['id'] ?? 0), '(button)', '(session)', 'Jason (relayed by Builder 2067 r2k (session_01CXLi5mAc64zLsuuVHBfTxg))'], ['#W', '#R', '#P', '(x)', '(x)', 'Jason'], (string) $s);
    return ['stage' => $task($r)['stage'], 'answer' => $b['answer'] ?? null, 'words' => $b['answer_words'] ?? null,
        'precedent' => array_map($norm, array_diff_key($p, ['id' => 1])),
        'records' => array_map(fn ($x) => array_map($norm, $x), $rs->fetchAll(PDO::FETCH_ASSOC)),
        'history' => array_map($norm, $lg->fetchAll(PDO::FETCH_COLUMN))];
};
$s1 = $snap($w1, $r1); $s2 = $snap($w2, $r2);
$ok($s1['stage'] === 'decided' && $s1['answer'] === 'a' && $s1['words'] === '14 days, as written', 'button: Resolution decided, answer A, his words kept');
$ok(($s1['precedent']['stage'] ?? '') === 'planning' && str_starts_with((string) ($s1['precedent']['what'] ?? ''), 'Record the precedent of task #R'), 'button: its precedent ticket opened (' . json_encode($s1['precedent']) . ')');
$ok(($s1['precedent']['level'] ?? '') === 'urgent', 'button: the precedent is Urgent (recorded today)');
$ok(count(array_filter($s1['records'], fn ($x) => $x['kind'] === 'answer' && str_starts_with($x['body'], 'The Founder answered its Decision Brief, task #R: A: 14 days.'))) === 1, 'button: the held ticket carries the answer record');
foreach (['stage', 'answer', 'words', 'precedent', 'records', 'history'] as $k)
    $ok($s1[$k] === $s2[$k], 'both doors give the same ' . $k . ($s1[$k] === $s2[$k] ? '' : ': ' . json_encode($s1[$k]) . ' vs ' . json_encode($s2[$k])));
$ab = fn (int $r) => (string) (GaugeTasks::brief($pdo, $r)['answered_by'] ?? '');
$ok($ab($r1) === 'Jason' && $ab($r2) === 'Jason (relayed by ' . $S . ')', 'who: the button is the Founder\'s; the relay is his, relayed by the session (' . $ab($r2) . ')');

// After the triage records its new verdict, the ticket leaves the triage work (the answer is used once)
QueueDispatch::record($pdo, $w1, $pm, 'decision', DecidingPm::NOTE . 'Do — the Founder chose 14 days: set it', 'project-manager');
$wk = DecidingPm::work($pdo);
$ok(!($wk['mode'] === 'triage' && in_array($w1, $wk['ids'], true)), 'the triage work no longer names it (' . json_encode($wk) . ')');

// Refusals: the relay only answers a Resolution waiting with its brief sent, with his words, never a task call
[$w3, $r3] = $pair('brief'); $set($r3, ['stage' => 'brief']);
$try = function (int $nn, int $id, array $ans, string $who = 'Builder 2067 r2k (session_x)') use ($pdo) { return GaugeTasks::fromGit($pdo, json_encode(['moves' => [['n' => $nn, 'session' => $who, 'id' => $id, 'brief' => ['answer' => $ans]]]]))[0] ?? ''; };
$ok(str_contains($try(3, $r3, ['ans' => 'a', 'words' => 'yes']), 'refused: Its brief isn\'t sent yet'), 'refused at Brief (not sent)');
$ok(str_contains($try(4, $r1, ['ans' => 'b', 'words' => 'no, 30']), 'refused: It isn\'t waiting for the Founder (it is decided)'), 'refused once decided (a correction is his own, on the page)');
$ok((string) (GaugeTasks::brief($pdo, $r1)['answer'] ?? '') === 'a', 'the refused relay changed nothing');
$ok(str_contains($try(5, $w3, ['ans' => 'a', 'words' => 'yes']), 'refused: Only a Resolution ticket takes the Founder\'s answer.'), 'refused on a Work ticket');
[$w4, $r4] = $pair('words');
$ok(str_contains($try(6, $r4, ['ans' => 'a', 'words' => '']), 'refused: Quote the Founder\'s exact words'), 'refused without his words');
$ok(str_contains($try(7, $r4, ['ans' => 'x', 'words' => 'yes']), 'refused: The answer is a, b or o'), 'refused on an answer that is not a, b or o');
$ok(str_contains($try(8, $r4, ['ans' => 'a', 'words' => 'yes'], 'PM task call (' . $r4 . '-261217000000)'), 'refused: a task call never moves stages'), 'a task call can\'t relay an answer');
$ok((string) $task($r4)['stage'] === 'waiting', 'still waiting after the refusals');
$o = $try(9, $r4, ['ans' => 'o', 'words' => 'Neither: 21 days, and tell buyers at checkout.']);
$ok(str_contains($o, 'Decided: in their words: Neither: 21 days') && (string) $task($r4)['stage'] === 'decided', 'his own words (o) are the answer (' . $o . ')');
// a brief with no held Work ticket: decided, and the PM still hears of it (the precedent ticket is work)
$r5 = GaugeTasks::add($pdo, 'area:records', 'Decide: standalone', 'a ruling', 'the CEO', 'tester', 1, '', 'resolution');
$pdo->prepare('INSERT INTO control_gauge_task_briefs (task_id, decision, a_text, b_text) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE decision = VALUES(decision), a_text = VALUES(a_text), b_text = VALUES(b_text)')->execute([$r5, 'x?', 'yes', 'no']); $set($r5, ['stage' => 'waiting']);
$o5 = $try(10, $r5, ['ans' => 'b', 'words' => 'no']);
$ok(str_contains($o5, 'Decided: B: no.') && !str_contains($o5, 'which it held'), 'no held ticket: decided, nothing else claimed (' . $o5 . ')');

// ---- RETAKE_MAX_WITHDRAWN on the site (r2i's half): the second self-withdrawal in a row is the replan step --------------------
$quiet(); // the triage work above aside (work() lists deliver work only when nothing waits for triage): each gets a Done verdict, quietly
$pdo->exec("INSERT INTO control_ticket_sessions (task_id, at, session, role, kind, body) SELECT id, UTC_TIMESTAMP(), 'pm', 'project-manager', 'decision', 'PM triage (#2035): Done — aside' FROM control_gauge_tasks WHERE stage = 'planning'");
$deliver = function (int $id) use ($pdo, $pm, $D) { QueueDispatch::record($pdo, $id, $pm, 'decision', $D, 'project-manager'); };
$do = function (string $what) use ($pdo, $mk, $pm, $deliver) { $t = $mk($what, ['stage' => 'building', 'in_scope' => 'app/lib/Guides.php']); QueueDispatch::record($pdo, $t, $pm, 'decision', DecidingPm::NOTE . 'Do — x', 'project-manager'); $deliver($t); return $t; };
$sys = 'system · releases';
$t1 = $do('Once withdrawn'); QueueDispatch::record($pdo, $t1, $sys, 'decision', $W, 'project-manager');
$wk = DecidingPm::work($pdo);
$ok(in_array($t1, $wk['ids'], true), 'one withdrawal: re-taken (deliver work)');
$t2 = $do('Twice withdrawn'); QueueDispatch::record($pdo, $t2, $sys, 'decision', $W, 'project-manager'); $deliver($t2); QueueDispatch::record($pdo, $t2, $sys, 'decision', $WD, 'project-manager');
$ok(in_array($t2, DecidingPm::work($pdo)['ids'], true), 'twice in a row (checks, then Done when): still work, for its replan step');
$ok(DecidingPm::withdrawals($pdo, $t2) === [2, ''], 'twice in a row, read from its records');
QueueDispatch::record($pdo, $t2, $pm, 'decision', DecidingPm::REPLAN . 'split — into #a and #b', 'project-manager');
$ok(!in_array($t2, DecidingPm::work($pdo)['ids'], true), 'the PM chose split: never a third delivery');
$t3 = $do('Twice then closed'); QueueDispatch::record($pdo, $t3, $sys, 'decision', $W, 'project-manager'); $deliver($t3); QueueDispatch::record($pdo, $t3, $sys, 'decision', $W, 'project-manager');
QueueDispatch::record($pdo, $t3, $pm, 'decision', DecidingPm::REPLAN . 'close — not needed', 'project-manager');
$ok(!in_array($t3, DecidingPm::work($pdo)['ids'], true), 'the PM chose close: not delivered again');
$t4 = $do('Twice then rescoped'); QueueDispatch::record($pdo, $t4, $sys, 'decision', $W, 'project-manager'); $deliver($t4); QueueDispatch::record($pdo, $t4, $sys, 'decision', $W, 'project-manager');
QueueDispatch::record($pdo, $t4, $pm, 'decision', DecidingPm::REPLAN . 'rescope — one file only', 'project-manager');
$ok(in_array($t4, DecidingPm::work($pdo)['ids'], true), 'rescoped: its deliveries start afresh (work)');
$deliver($t4); QueueDispatch::record($pdo, $t4, $sys, 'decision', $W, 'project-manager');
$ok(in_array($t4, DecidingPm::work($pdo)['ids'], true) && DecidingPm::withdrawals($pdo, $t4) === [1, ''], 'after the rescope, one withdrawal is a re-take again, not a replan');
$deliver($t4); QueueDispatch::record($pdo, $t4, $sys, 'decision', $WD, 'project-manager');
$ok(DecidingPm::withdrawals($pdo, $t4) === [2, ''] && in_array($t4, DecidingPm::work($pdo)['ids'], true), 'withdrawn twice again after the rescope: its replan step again (3 deliveries since the reopen would have stopped it before)');
$t6 = $do('Done-when withdrawal'); QueueDispatch::record($pdo, $t6, $sys, 'decision', $WD, 'project-manager');
$ok(in_array($t6, DecidingPm::work($pdo)['ids'], true), 'a Done-when self-withdrawal is a re-take too (was missed: only "its checks on staging failed" counted)');

$pdo->exec('DROP DATABASE IF EXISTS ba2067_test');
echo ($f ? "FAILED $f of $n\n" : "all $n pass\n"); exit($f ? 1 : 0);
