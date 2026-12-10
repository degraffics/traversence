<?php
// #628 item 1 (Jason 2026-12-09: "go ahead with all four; cut out anything that waits"): every step of the draft chain runs on its
// event (R38, decisions/0182 Settled 1), under the same switches, lease and limits. Checks, on the real classes against MariaDB:
//   - plan set (queue.py plan → GaugeTasks::fromGit → DraftCheck::setPlan) → the batch draft is sent at once (TeamRunner::onPlan);
//     not with the Team's runner switched off; not while another run holds the lease (that run or the backstop takes it);
//   - the batch answer saved → DraftCheck at once (BatchRun, as before) → a passing draft's review request on the ticket at once
//     ("Draft review requested"), only while review-first is on;
//   - "Draft review: approved" by the CEO role → the request is answered and the apply call starts at once; review-first holds
//     until then (no apply on the pass alone);
//   - the release Live (Implementation → Confirmation) → the verify call at once, when the ticket has a step to confirm; none
//     when a session holds it or nothing is left to confirm; a refused start is said on the ticket once a day.
// Run: php tools/batch-tests/chain_test.php <root>/app   (it resets lv_main; MariaDB, user tv/tv; .env as planstep_test.php)
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); if (!is_dir($app . '/lib')) { fwrite(STDERR, "usage: php chain_test.php <root>/app\n"); exit(2); }
putenv('TV_TEST=1'); putenv('ANTHROPIC_API_KEY=test-key');
require_once $app . '/lib/Database.php';
$pdo = Database::connection(); $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('DROP DATABASE IF EXISTS lv_main'); $pdo->exec('CREATE DATABASE lv_main CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'); $pdo->exec('USE lv_main');
$pdo->exec("CREATE TABLE team_roster (id INT AUTO_INCREMENT PRIMARY KEY, slug VARCHAR(60))");
$pdo->exec("CREATE TABLE feature_switches (switch_key VARCHAR(60) PRIMARY KEY, state VARCHAR(10), share_pct INT DEFAULT 0, killed TINYINT DEFAULT 0, note VARCHAR(255), updated_by INT NULL, updated_at DATETIME)");
$pdo->exec("CREATE TABLE ai_batches (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, ticket INT UNSIGNED NOT NULL, name VARCHAR(120) NOT NULL DEFAULT '', jobs_path VARCHAR(255) NOT NULL DEFAULT '',
    jobs TEXT NULL, batch_id VARCHAR(80) NULL, status VARCHAR(20) NOT NULL DEFAULT 'sending', est_micros BIGINT NOT NULL DEFAULT 0, max_micros BIGINT NOT NULL DEFAULT 0, cost_micros BIGINT NULL,
    by_who VARCHAR(80) NOT NULL DEFAULT '', tries INT NOT NULL DEFAULT 0, next_at DATETIME NULL, error VARCHAR(500) NOT NULL DEFAULT '', created_at DATETIME NOT NULL, done_at DATETIME NULL)");
foreach (['GaugeTasks', 'QueueDispatch', 'TaskCall', 'TeamRunner', 'DraftCheck', 'BatchRun', 'Switches'] as $c) require_once $app . '/lib/' . $c . '.php';
GaugeTasks::ensure($pdo); QueueDispatch::ensure($pdo); QueueDispatch::ensureRecords($pdo); TeamRunner::ensure($pdo);
if (!$pdo->query("SHOW COLUMNS FROM control_gauge_tasks LIKE 'build_brief'")->fetch()) $pdo->exec('ALTER TABLE control_gauge_tasks ADD COLUMN build_brief TEXT NULL');
$pass = 0; $fail = 0;
$t = function (string $n, bool $ok, $got = null) use (&$pass, &$fail) { if ($ok) { $pass++; echo "  ok  $n\n"; } else { $fail++; echo "FAIL  $n" . ($got !== null ? ' — ' . json_encode($got, JSON_UNESCAPED_UNICODE) : '') . "\n"; } };

$sw = function (string $k, string $state) use ($pdo) { $pdo->prepare("REPLACE INTO feature_switches (switch_key, state, killed, updated_at) VALUES (?, ?, 0, UTC_TIMESTAMP())")->execute([$k, $state]); Switches::fresh($pdo, $k); };
$sw('pm_task_calls', 'on'); $sw('team_runner', 'on');
$sent = []; TaskCall::$sender = function (string $ev, array $p) use (&$sent) { $sent[] = $p; return ''; };
$api = []; BatchRun::$fake = function (string $m, string $url, $json) use (&$api) { $api[] = [$m, $url]; return [200, json_encode(['id' => 'msgbatch_' . count($api), 'processing_status' => 'in_progress'])]; };
$files = ['app/lib/Foo.php' => "<?php\nfinal class Foo { public const A = 1; }\n"];
DraftCheck::$read = fn (string $p) => $files[$p] ?? null;
$add = function (int $id, array $x = []) use ($pdo) {
    $r = $x + ['stage' => 'building', 'session' => '', 'in_scope' => '', 'owner' => 'system · Project Manager', 'done_when' => 'd'];
    $pdo->prepare("INSERT INTO control_gauge_tasks (id, gauge, item, what, why, source, kind, ticket, stage, goal, done_when, build_brief, in_scope, owner, session, session_at, at)
        VALUES (?, 'area:records', ?, ?, 'why', '', 'fix', 'work', ?, 'g', ?, 'Set A to 2.', ?, ?, ?, UTC_TIMESTAMP(), UTC_TIMESTAMP())")->execute([$id, 'w' . $id, 'Chain ticket ' . $id, $r['stage'], $r['done_when'], $r['in_scope'], $r['owner'], $r['session']]);
};
$rec = fn (int $id, string $like) => (int) $pdo->query("SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = $id AND body LIKE " . $pdo->quote($like))->fetchColumn();
$openQ = fn (int $id, string $like) => (int) $pdo->query("SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = $id AND kind = 'question' AND answered_at IS NULL AND body LIKE " . $pdo->quote($like))->fetchColumn();
$batches = fn (int $id) => $pdo->query("SELECT status, name FROM ai_batches WHERE ticket = $id ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
$mv = function (int $n, array $m) use ($pdo) { $m['n'] = $n; return implode(' | ', GaugeTasks::fromGit($pdo, json_encode(['moves' => [$m]]))); };
$collectCall = function (int $id, string $call) use ($pdo) {   // the ticket's running collect call, as TaskCall::start leaves it
    $pdo->prepare('UPDATE control_gauge_tasks SET session = ? WHERE id = ?')->execute(['PM task call (' . $call . ')', $id]);
    $pdo->prepare("INSERT INTO control_ticket_sessions (task_id, at, session, role, kind, body) VALUES (?, UTC_TIMESTAMP(), 'system · Project Manager', 'project-manager', 'decision', ?)")->execute([$id, 'Called a task session (collect, call ' . $call . '): repository_dispatch pm-task']);
    $pdo->prepare("INSERT INTO control_ticket_sessions (task_id, at, session, role, kind, body) VALUES (?, UTC_TIMESTAMP(), 'system · Project Manager', 'project-manager', 'question', 'Draft needs the Project Manager: Not drafted: its plan names no file of the site.')")->execute([$id]);
};

// 1. plan set → the draft at once
$add(601); $collectCall(601, '601-a');
$r = $mv(1, ['session' => 'PM task call (601-a)', 'id' => 601, 'scope' => 'app/lib/Foo.php']);
$b = $batches(601);
$t('plan set → the batch draft is sent in the same move (no wait for the next run)', count($b) === 1 && $b[0]['status'] === 'sent' && $b[0]['name'] === 'site:draft-601' && count($api) === 1, [$r, $b]);
$t('… the Plan set line says so', str_contains($r, 'its draft is asked now') && str_contains($r, 'batch draft requested'), $r);
$t('… its context kept for the check, the lease given back', $rec(601, 'Draft context: %') === 1 && $pdo->query("SELECT COUNT(*) FROM team_settings WHERE k = 'tick_lock'")->fetchColumn() == 0);

$add(602); $collectCall(602, '602-a'); $sw('team_runner', 'off'); $api = [];
$r = $mv(2, ['session' => 'PM task call (602-a)', 'id' => 602, 'scope' => 'app/lib/Foo.php']);
$t('the Team\'s runner switched off: the plan is set, no draft is sent', $batches(602) === [] && $api === [] && str_contains($r, 'Plan set'), $r);
$sw('team_runner', 'on');
$add(603); $collectCall(603, '603-a');
$pdo->exec("INSERT INTO team_settings (k, v, who, at, tz) VALUES ('tick_lock', 'another-run', 'the runner (team_tick)', UTC_TIMESTAMP(), '')");
$r = $mv(3, ['session' => 'PM task call (603-a)', 'id' => 603, 'scope' => 'app/lib/Foo.php']);
$t('another run holds the lease: no draft here (that run or the backstop takes it), the lease untouched', $batches(603) === [] && $pdo->query("SELECT v FROM team_settings WHERE k = 'tick_lock'")->fetchColumn() === 'another-run', $r);
$pdo->exec("DELETE FROM team_settings WHERE k = 'tick_lock'");
$t('… the next run drafts it', str_contains(TeamRunner::draftBatch($pdo, 603), 'batch draft requested') && count($batches(603)) === 1);

// 2. the answer saved → the check at once → a pass's review request at once
$pdo->exec("UPDATE control_gauge_tasks SET session = '' WHERE id = 601");   // the collect call ended
$pdo->exec("INSERT INTO control_ticket_sessions (task_id, at, session, role, kind, body) VALUES (601, UTC_TIMESTAMP(), 'Batch (site)', 'batch', 'result', 'Batch msgbatch_1 ended. Cost for this ticket\\'s jobs: \$0.0100. BLANK: 0.\nOutput: research/ai-results/site-draft-601/draft-601.md, research/ai-results/site-draft-601/cost.json.\n[draft-601] PLAN')");
$fp = DraftCheck::fp($files['app/lib/Foo.php']);
$answer = "PLAN:\nSet A to 2.\nFILES:\n- app/lib/Foo.php @ $fp\nCHANGES:\n=== app/lib/Foo.php ===\n<<<<<<< OLD\npublic const A = 1;\n=======\npublic const A = 2;\n>>>>>>> NEW\n";
$sent = [];
$res = DraftCheck::onAnswer($pdo, 601, $answer);
$t('a passing draft: its check recorded', $res === 'pass' && $rec(601, 'Draft check: pass%') === 1, $res);
$t('… its review request on the ticket at once (review first on)', $openQ(601, DraftCheck::REVIEW_ASK . '%') === 1);
$t('… and no apply call on the pass alone', $sent === [] && str_contains(DraftCheck::applyGate($pdo, 601), 'review first'));

// 3. the approval → the apply at once, the request answered
$r = $mv(4, ['session' => 'CEO (session_c)', 'id' => 601, 'record' => ['kind' => 'decision', 'body' => 'Draft review: approved — the change is what the ticket asks', 'role' => 'ceo']]);
$t('"Draft review: approved" → the apply call starts at once', count($sent) === 1 && ($sent[0]['kind'] ?? '') === 'apply' && (int) ($sent[0]['ticket'] ?? 0) === 601, [$r, $sent]);
$t('… and the review request is answered', $openQ(601, DraftCheck::REVIEW_ASK . '%') === 0 && $rec(601, DraftCheck::REVIEW_ASK . '%') === 1);
$sw('draft_review_first', 'off');
$add(604); $pdo->exec("UPDATE control_gauge_tasks SET in_scope = 'app/lib/Foo.php' WHERE id = 604");
DraftCheck::keepContext($pdo, 604, ['hash' => DraftCheck::ticketHash(GaugeTasks::task($pdo, 604)), 'files' => ['app/lib/Foo.php' => $fp]]);
$t('review first off: a pass asks for no review', DraftCheck::onAnswer($pdo, 604, str_replace('601', '604', $answer)) === 'pass' && $rec(604, DraftCheck::REVIEW_ASK . '%') === 0);
$sw('draft_review_first', 'on');

// 4. Live → the verify call at once
$adv = new ReflectionMethod(GaugeTasks::class, 'advance'); $adv->setAccessible(true);
$step = function (int $id) use ($pdo) { $pdo->prepare("INSERT INTO control_gauge_task_steps (task_id, pos, see, do_what, confirm, at, who, tz) VALUES (?, 1, 'the page', 'look', 'it shows', UTC_TIMESTAMP(), 'pm', '')")->execute([$id]); };
$add(610, ['stage' => 'implementation']); $step(610); $sent = [];
$adv->invoke(null, $pdo, GaugeTasks::task($pdo, 610), 'release #900', true);
$t('Live: Implementation → Confirmation, and the verify call starts at once', (string) GaugeTasks::task($pdo, 610)['stage'] === 'confirmation' && count($sent) === 1 && ($sent[0]['kind'] ?? '') === 'verify' && (int) $sent[0]['ticket'] === 610, $sent);
$t('… recorded on the ticket with its limits', $rec(610, 'Called a task session (verify, call %') === 1);
// no steps: confirmed against its Done when (TaskCall::onLive, CEO 2026-12-10: #367 reached Confirmation with Done when and no steps)
$add(611, ['stage' => 'implementation']); $sent = [];
$adv->invoke(null, $pdo, GaugeTasks::task($pdo, 611), 'release #901', true);
$t('no step, a Done when: the verify call checks its Done when', count($sent) === 1 && ($sent[0]['kind'] ?? '') === 'verify' && (string) GaugeTasks::task($pdo, 611)['stage'] === 'confirmation', $sent);
$add(619, ['stage' => 'implementation', 'done_when' => '']); $sent = [];
$adv->invoke(null, $pdo, GaugeTasks::task($pdo, 619), 'release #909', true);
$t('no step and no Done when: no verify call', $sent === [] && (string) GaugeTasks::task($pdo, 619)['stage'] === 'confirmation');
$add(612, ['stage' => 'implementation', 'session' => 'Builder (session_b)']); $step(612); $sent = [];
$adv->invoke(null, $pdo, GaugeTasks::task($pdo, 612), 'release #902', true);
$t('a session holds it: the session checks its own (no call, nothing said)', $sent === [] && $rec(612, 'Verify call not started%') === 0);
$add(613, ['stage' => 'implementation']); $step(613); $sw('pm_task_calls', 'off'); $sent = [];
$adv->invoke(null, $pdo, GaugeTasks::task($pdo, 613), 'release #903', true);
$t('task calls switched off: no verify call', $sent === []);
$sw('pm_task_calls', 'on');
$add(614, ['stage' => 'implementation']); $step(614);
foreach (['614-a', '614-b'] as $c) QueueDispatch::incident($pdo, 614, '0182', 'PM task call (' . $c . ')', 'its check failed', '', 'not retried');
$sent = [];
$adv->invoke(null, $pdo, GaugeTasks::task($pdo, 614), 'release #904', true);
$t('a refused verify start is said on the ticket, once a day', $sent === [] && $rec(614, 'Verify call not started: %escalated%') === 1);
$t('… once', TaskCall::onLive($pdo, 614) !== '' && $rec(614, 'Verify call not started%') === 1);

echo "\nchain: $pass passed, $fail failed\n";
exit($fail ? 1 : 0);
