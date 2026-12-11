<?php
// tools/pipeline-repairs-tests/proving-set.php — #1136 release 2 (the CEO on Jason's proving set, 2026-12-11) on a real MariaDB:
// 1. no task call of any kind, and no draft, starts on a ticket under review; a review that waited on its exemption (#618's: a draft
//    out, a release in flight…) takes effect the moment the exemption ends, at the next call's start (#41, #81, #82, #193, #603 ran on);
// 2. while a proving set is in force a new ticket is born under review, unless a live alarm, Critical, or the loop's ticket for one
//    that runs (#1159–#1166 were worked). #618's exemptions stay. Undo: unreview (resume) clears a waiting review too.
//   php tools/pipeline-repairs-tests/proving-set.php <root>/app     (it resets lv_main; MariaDB)
require __DIR__ . '/_bench.php';
require_once $app . '/lib/QueueReview.php'; QueueReview::ensure($pdo);
$PS = 'Proving set (Jason, 2026-12-11): agents work only the 10 proving tickets (#10, #47); this ticket waits. Undo: unreview.';
$QR = 'the queue review, #618';   // #618's own review: its draft-loop exemption stands (a proving set's doesn't: review-leak.php, release 3)
$row = fn (int $id) => GaugeTasks::task($pdo, $id);
$marked = fn (int $id) => $pdo->query("SELECT review_at FROM control_gauge_tasks WHERE id = $id")->fetchColumn() !== null;
$whyOf = fn (int $id) => (string) $pdo->query("SELECT review_why FROM control_gauge_tasks WHERE id = $id")->fetchColumn();
$batch = function (int $id, string $status) use ($pdo) { $pdo->prepare("INSERT INTO ai_batches (ticket, name, status, created_at) VALUES (?, ?, ?, UTC_TIMESTAMP())")->execute([$id, 'site:draft-' . $id, $status]); };
$pdo->exec("CREATE TABLE IF NOT EXISTS control_gauge_task_git (n INT UNSIGNED NOT NULL PRIMARY KEY, at DATETIME NOT NULL, task_id INT UNSIGNED NULL, session VARCHAR(80) NOT NULL DEFAULT '', result VARCHAR(400) NOT NULL DEFAULT '') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$git = function (int $n, int $id, string $res) use ($pdo) { $pdo->prepare("INSERT INTO control_gauge_task_git (n, at, task_id, session, result) VALUES (?, UTC_TIMESTAMP(), ?, 'Session (s)', ?)")->execute([$n, $id, 'Move ' . $n . ' (Session (s)), task #' . $id . ': ' . $res]); };

// ---- no proving set: nothing changes
$add(10, ['stage' => 'planning', 'goal' => '', 'done_when' => '', 'tier' => 2]);
$t('no proving set in force: provingWhy is empty', QueueReview::provingWhy($pdo) === '');
$n0 = GaugeTasks::add($pdo, 'area:records', 'A ticket before the proving set', 'why', 'a session', 'Session (s)', 0);
$t('… a new ticket is born running', !$marked($n0));

// ---- the proving pause: #300 paused; #301 in the draft loop (a draft out) is left running, its words kept
$add(300, ['stage' => 'planning', 'goal' => '', 'done_when' => '', 'tier' => 2]);
$add(301, ['stage' => 'building']); $batch(301, 'sent');
$p = QueueReview::pause($pdo, [300], $PS, 'Session (s)') ; $p1 = QueueReview::pause($pdo, [301], $QR, 'Session (s)');
$t('the pause marks #300 and #618\'s review leaves #301 running for its exemption (#618\'s stays)', $p['paused'] === [300] && str_starts_with((string) ($p1['exempt'][301] ?? ''), 'in the draft loop'), [$p, $p1]);
$t('… #301 keeps the review\'s words with no review_at (a waiting review)', !$marked(301) && $whyOf(301) === $QR);
$t('a proving set is in force', QueueReview::provingWhy($pdo) === $PS);
$sent = [];
$t('TaskCall::start refuses #300 (under review), any kind', str_starts_with(TaskCall::start($pdo, 300, 'scope'), 'under review (Proving set') && $sent === []);
$t('… a proving ticket (#10, never moved) still starts', TaskCall::start($pdo, 10, 'scope') === '' && count($sent) === 1, $sent);
// while its draft is out #301 runs: the exemption holds
$t('#301 while its draft is out: held() lets it run, unmarked', QueueReview::held($pdo, $row(301)) === '' && !$marked(301));
// its draft comes back: the exemption ends, the waiting review takes effect at the next call's start
$pdo->exec("UPDATE ai_batches SET status = 'ended' WHERE ticket = 301"); $draft(301); $sent = [];
$w = TaskCall::start($pdo, 301, 'apply');
$t('#301 once its draft is back: the call is refused under review, and it is marked now', str_starts_with($w, 'under review (the queue review') && $marked(301) && $sent === [] && $sess(301) === '', $w);
$t('… said in the log', (int) $pdo->query("SELECT COUNT(*) FROM control_log WHERE what LIKE 'Task #301 under review now its exemption has ended%'")->fetchColumn() === 1);

// ---- the set's earlier moves that left a ticket running before pause() kept its words (control_gauge_task_git "not paused: …")
$add(302, ['stage' => 'planning', 'goal' => '', 'done_when' => '', 'tier' => 2]); $git(1, 302, 'not paused: in the draft loop: a draft out');
$add(303, ['stage' => 'planning', 'goal' => '', 'done_when' => '', 'tier' => 2]); $git(2, 303, 'not paused: already under review');
$add(304, ['stage' => 'planning', 'goal' => '', 'done_when' => '', 'tier' => 2]); $git(3, 304, 'given back');
$sent = [];
$t('a ticket the set left running for its exemption (no draft out now): refused and marked (#41\'s case)', str_starts_with(TaskCall::start($pdo, 302, 'scope'), 'under review (Proving set') && $marked(302) && $whyOf(302) === $PS && $sent === []);
$t('… one whose move found it already under review (since resumed): runs', TaskCall::start($pdo, 303, 'scope') === '' && !$marked(303));
$t('… one the set never moved: refused and marked (#1136 r5: #1014 was called through the set at 22:11 UTC)', str_starts_with($w304 = TaskCall::start($pdo, 304, 'scope'), 'under review (Proving set') && $marked(304) && !array_filter($sent, fn ($x) => (int) $x['ticket'] === 304), [$w304 ?? null, $sent]);
$add(305, ['stage' => 'confirmation']); $git(4, 305, 'not paused: a release in flight');
$sent = [];
$t('… one whose release is still in flight: its verify starts (#618\'s exemption stands)', TaskCall::start($pdo, 305, 'verify') === '' && !$marked(305));

// ---- new tickets while the proving set is in force
$n1 = GaugeTasks::add($pdo, 'area:records', 'A new ticket during the proving set', 'why', 'a session', 'Session (s)', 0);
$t('a new ticket is born under review with the set\'s words (#1159–#1166)', $marked($n1) && $whyOf($n1) === $PS && QueueReview::paused($row($n1)));
$sent = [];
$t('… and no call starts on it', str_starts_with(TaskCall::start($pdo, $n1, 'scope'), 'under review (Proving set') && $sent === []);
$n2 = GaugeTasks::add($pdo, 'area:alarms', 'Alarm: the site is down', 'why', QueueReview::ALARM_SOURCE . ' (site-down)', 'the system', 0);
$t('a live alarm\'s ticket is born running', !$marked($n2));
$n3 = GaugeTasks::add($pdo, 'area:records', 'Tier 4 review of task #10', 'why', 'the PM (task #10)', 'system · Project Manager', 0, '', 'work', 10);
$t('the loop\'s ticket for a proving ticket (parent #10 running) is born running', !$marked($n3));
$n4 = GaugeTasks::add($pdo, 'area:records', 'Privacy check for task #300', 'why', 'the PM (task #300)', 'system · Project Manager', 0, '', 'work', 300);
$t('… for a paused ticket (parent #300 under review) it is born under review', $marked($n4));
$pdo->prepare("UPDATE control_gauge_tasks SET level = 'critical' WHERE id = ?")->execute([$n1]);
$t('a ticket made Critical runs (paused() reads its row: #618\'s exemption)', !QueueReview::paused($row($n1)) && QueueReview::held($pdo, $row($n1)) === '');

// ---- drafts: no fast or batch draft on a ticket under review (a paid call too)
$add(406, ['stage' => 'building']); $pdo->exec("UPDATE control_gauge_tasks SET review_at = UTC_TIMESTAMP(), review_why = " . $pdo->quote($PS) . " WHERE id = 406");
$read = function (string $p) { throw new RuntimeException('read on a paused ticket'); };
$q = [$row(406) + ['state' => 'review']];
$w = TeamRunner::draftBatch($pdo, 406, $q, $read);
$t('TeamRunner::draftBatch skips a ticket under review: no collect, no draft, no batch', $w === '' && (int) $pdo->query('SELECT COUNT(*) FROM ai_batches WHERE ticket = 406')->fetchColumn() === 0, $w);

// ---- Undo: unreview clears a waiting review too
$add(407, ['stage' => 'building']); $batch(407, 'sent'); QueueReview::pause($pdo, [407], $QR, 'Session (s)');
$t('a waiting review (#407, draft out) …', !$marked(407) && $whyOf(407) === $QR);
$r = QueueReview::resume($pdo, 407, 'Session (s)', 'in the set after all');
$t('… is withdrawn by unreview', $r === 'Its waiting review withdrawn.' && $whyOf(407) === '' && !$marked(407), $r);
$pdo->exec("UPDATE ai_batches SET status = 'ended' WHERE ticket = 407");
$t('… so it runs once its draft is back', QueueReview::held($pdo, $row(407)) === '' && !$marked(407));
$t('resume of a marked ticket still works', QueueReview::resume($pdo, 300, 'Session (s)') === 'Back from review.' && !$marked(300));

// ---- the proving set ends (every ticket back from review): new tickets are born running again
$pdo->exec("UPDATE control_gauge_tasks SET review_at = NULL, review_why = ''");
$n5 = GaugeTasks::add($pdo, 'area:records', 'A ticket after the proving set', 'why', 'a session', 'Session (s)', 0);
$t('no proving set in force: a new ticket is born running', QueueReview::provingWhy($pdo) === '' && !$marked($n5));

echo "\nproving-set: $pass passed, $fail failed\n";
exit($fail ? 1 : 0);
