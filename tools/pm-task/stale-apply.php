<?php
// tools/pm-task/stale-apply.php — #628 (2026-12-10) on a real MariaDB: an apply refused only because the draft's fingerprint no longer
// matches the live file is redrafted on the live copy, and counted as neither a failure nor a help request. Calls 4-261210163002 and
// 891-261210163003 failed with "apply_draft refused: the draft's fingerprint … doesn't match the live file" and each became a help request.
//   php tools/pm-task/stale-apply.php <root>/app   (it resets lv_main; MariaDB, DB_USERNAME/DB_PASSWORD or tv/tv; .env as chain_test.php)
// Its setup is returns-checks.php's (tools/queue-tests/).
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); if (!is_dir($app . '/lib')) { fwrite(STDERR, "usage: php stale-apply.php <root>/app\n"); exit(2); }
putenv('TV_TEST=1');
require_once $app . '/lib/Database.php';
$pdo = Database::connection(); $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('DROP DATABASE IF EXISTS lv_main'); $pdo->exec('CREATE DATABASE lv_main CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'); $pdo->exec('USE lv_main');
$pdo->exec("CREATE TABLE team_roster (id INT AUTO_INCREMENT PRIMARY KEY, slug VARCHAR(60))");
$pdo->exec("CREATE TABLE feature_switches (switch_key VARCHAR(60) PRIMARY KEY, state VARCHAR(10), share_pct INT DEFAULT 0, killed TINYINT DEFAULT 0, note VARCHAR(255), updated_by INT NULL, updated_at DATETIME)");
$pdo->exec("CREATE TABLE ai_batches (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, ticket INT UNSIGNED NOT NULL, name VARCHAR(120) NOT NULL DEFAULT '', jobs_path VARCHAR(255) NOT NULL DEFAULT '',
    jobs TEXT NULL, batch_id VARCHAR(80) NULL, status VARCHAR(20) NOT NULL DEFAULT 'sending', est_micros BIGINT NOT NULL DEFAULT 0, max_micros BIGINT NOT NULL DEFAULT 0, cost_micros BIGINT NULL,
    by_who VARCHAR(80) NOT NULL DEFAULT '', tries INT NOT NULL DEFAULT 0, next_at DATETIME NULL, error VARCHAR(500) NOT NULL DEFAULT '', created_at DATETIME NOT NULL, done_at DATETIME NULL)");
foreach (['GaugeTasks', 'QueueDispatch', 'TaskCall', 'TeamRunner', 'DraftCheck', 'BatchRun', 'Switches', 'Corrections'] as $c) require_once $app . '/lib/' . $c . '.php';
GaugeTasks::ensure($pdo); QueueDispatch::ensure($pdo); QueueDispatch::ensureRecords($pdo); TeamRunner::ensure($pdo); Corrections::ensure($pdo);
if (!$pdo->query("SHOW COLUMNS FROM control_gauge_tasks LIKE 'build_brief'")->fetch()) $pdo->exec('ALTER TABLE control_gauge_tasks ADD COLUMN build_brief TEXT NULL');
$pass = 0; $fail = 0;
$t = function (string $n, bool $ok, $got = null) use (&$pass, &$fail) { if ($ok) { $pass++; echo "  ok  $n\n"; } else { $fail++; echo "FAIL  $n" . ($got !== null ? ' — ' . json_encode($got, JSON_UNESCAPED_UNICODE) : '') . "\n"; } };
$sw = function (string $k, string $state) use ($pdo) { $pdo->prepare("REPLACE INTO feature_switches (switch_key, state, killed, updated_at) VALUES (?, ?, 0, UTC_TIMESTAMP())")->execute([$k, $state]); Switches::fresh($pdo, $k); };
$sw('pm_task_calls', 'on'); $sw('team_runner', 'on');
$sent = []; TaskCall::$sender = function (string $ev, array $p) use (&$sent) { $sent[] = $p; return ''; }; TaskCall::$claims = fn () => [];
$add = function (int $id, array $x = []) use ($pdo) {
    $r = $x + ['stage' => 'confirmation', 'session' => ''];
    $pdo->prepare("INSERT INTO control_gauge_tasks (id, gauge, item, what, why, source, kind, ticket, stage, goal, done_when, build_brief, in_scope, owner, session, session_at, at)
        VALUES (?, 'area:records', ?, ?, 'why', '', 'fix', 'work', ?, 'g', 'the page shows it', 'Set A to 2.', 'app/lib/Foo.php', 'system · Project Manager', ?, UTC_TIMESTAMP(), UTC_TIMESTAMP())")
        ->execute([$id, 'w' . $id, 'Returns ticket ' . $id, $r['stage'], $r['session']]);
    // a step left to confirm keeps a Confirmation ticket open (the PM clears one with nothing left)
    $pdo->prepare("INSERT INTO control_gauge_task_steps (task_id, pos, see, do_what, confirm, at, who, tz) VALUES (?, 1, 'the page', 'look', 'it shows', UTC_TIMESTAMP(), 'pm', '')")->execute([$id]);
};
$pm = 'system · Project Manager';
// a call that ran and failed, as TaskCall::start and pm-task.yml leave it: "Called a task session (<kind>, call <call>)", then its outcome
$failCall = function (int $id, string $kind, string $call, string $line = 'RESULT: fail — its check failed') use ($pdo, $pm) {
    QueueDispatch::record($pdo, $id, $pm, 'decision', 'Called a task session (' . $kind . ', call ' . $call . '): repository_dispatch pm-task', 'project-manager');
    $as = TaskCall::AS_PREFIX . $call . ')'; $pdo->prepare('UPDATE control_gauge_tasks SET session = ? WHERE id = ?')->execute([$as, $id]);
    QueueDispatch::record($pdo, $id, $as, 'outcome', 'Task call ' . $call . ': failed · ' . $line . ' · run: https://github.com/degraffics/traversence/actions/runs/1', 'task call');
};
$openQ = fn (int $id, string $like) => (int) $pdo->query("SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = $id AND kind = 'question' AND answered_at IS NULL AND body LIKE " . $pdo->quote($like))->fetchColumn();
$rec = fn (int $id, string $like) => (int) $pdo->query("SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = $id AND body LIKE " . $pdo->quote($like))->fetchColumn();
$state = fn (int $id) => TaskCall::state($pdo, $id);

// a site draft, checked and passed: the apply call starts on it
$draft = function (int $id) use ($pdo, $pm) {
    $pdo->exec("INSERT INTO ai_batches (ticket, status, created_at) VALUES ($id, 'done', UTC_TIMESTAMP())");
    QueueDispatch::record($pdo, $id, $pm, 'result', "Batch msgbatch_$id ended.\nOutput: research/ai-results/site-draft-$id/draft-$id.md.", 'project-manager');
    QueueDispatch::record($pdo, $id, $pm, 'decision', 'Draft check: pass — fits', 'project-manager');
};
$sw('team_runner', 'off');   // onPlan's redraft would read the live mirror: off here, so it asks nothing (the 5-minute run is the backstop)

// 1. the session's words (call 4-261210163002), posted as "failed"
$add(41, ['stage' => 'building']); $draft(41);
$failCall(41, 'apply', '41-261210163002', "apply_draft refused: the draft's fingerprint 0123456789abcdef doesn't match the live file");
$t('a stale fingerprint is not an incident', $rec(41, '%') > 0 && (int) $pdo->query("SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = 41 AND kind = 'incident'")->fetchColumn() === 0);
$t('… nor a help request', $openQ(41, 'Help request%') === 0);
$t('… nor a failure (TaskCall::failures)', TaskCall::failures($pdo, 41) === 0);
$t('the reason is carried on the ticket as the stale draft\'s check', $rec(41, DraftCheck::AT_APPLY . 'task call 41-261210163002: apply_draft refused%') === 1);
$t('… so the redraft starts (mayDraft) and the stale draft is not applied', DraftCheck::mayDraft($pdo, 41) && str_contains(DraftCheck::applyGate($pdo, 41), 'stale'));
$t('… and it is not a failed check', DraftCheck::failedChecks($pdo, 41) === 0);
$t('the call is cleared from the ticket', (string) $pdo->query('SELECT session FROM control_gauge_tasks WHERE id = 41')->fetchColumn() === '');

// 2. outcome.py's own status: "stale"
$add(42, ['stage' => 'building']); $draft(42);
QueueDispatch::record($pdo, 42, $pm, 'decision', 'Called a task session (apply, call 42-261210163003): repository_dispatch pm-task', 'project-manager');
$as = TaskCall::AS_PREFIX . '42-261210163003)'; $pdo->prepare('UPDATE control_gauge_tasks SET session = ? WHERE id = 42')->execute([$as]);
QueueDispatch::record($pdo, 42, $as, 'outcome', 'Task call 42-261210163003: stale · Refused (stale): app/lib/Foo.php: the draft names fingerprint 0123456789abcdef, the live file is fedcba9876543210 · run: https://github.com/x/actions/runs/1', 'task call');
$t('a "stale" outcome redrafts the same way', $rec(42, DraftCheck::AT_APPLY . '%') === 1 && $openQ(42, 'Help request%') === 0 && TaskCall::failures($pdo, 42) === 0);

// 3. anything else stays a failure: an OLD block that no longer matches, or a verify that mentions a fingerprint
$add(43, ['stage' => 'building']); $draft(43);
$failCall(43, 'apply', '43-261210163004', 'app/lib/Foo.php block 2 (OLD begins "x") occurs 0 times in the live file, not exactly once');
$t('an OLD block that does not match is a failure and a help request', TaskCall::failures($pdo, 43) === 1 && $openQ(43, 'Help request: task call 43-%') === 1 && $rec(43, DraftCheck::AT_APPLY . '%') === 0);
$add(44, ['stage' => 'confirmation']);
$failCall(44, 'verify', '44-261210163005', "the fingerprint doesn't match the live file");
$t('a verify is never stale', TaskCall::failures($pdo, 44) === 1 && $rec(44, DraftCheck::AT_APPLY . '%') === 0);
$add(45, ['stage' => 'confirmation']);
QueueDispatch::record($pdo, 45, $pm, 'decision', 'Called a task session (verify, call 45-261210163006): repository_dispatch pm-task', 'project-manager');
$as = TaskCall::AS_PREFIX . '45-261210163006)'; $pdo->prepare('UPDATE control_gauge_tasks SET session = ? WHERE id = 45')->execute([$as]);
QueueDispatch::record($pdo, 45, $as, 'outcome', 'Task call 45-261210163006: stale · x', 'task call');
$t('… and a stale status on another kind is a failure', TaskCall::failures($pdo, 45) === 1);

// 4. a redraft that fails its own check goes the normal way: two failed checks since the resolution escalate
QueueDispatch::record($pdo, 41, $pm, 'decision', 'Draft check: stale — app/lib/Foo.php changed', 'project-manager'); DraftCheck::escalate($pdo, 41);
QueueDispatch::record($pdo, 41, $pm, 'decision', 'Draft check: questions — Brief unclear', 'project-manager'); DraftCheck::escalate($pdo, 41);
$t('a redraft that fails its checks goes the normal way (escalation after two)', DraftCheck::failedChecks($pdo, 41) === 2 && DraftCheck::escalated($pdo, 41));

echo "\nstale-apply: $pass passed, $fail failed\n";
exit($fail ? 1 : 0);
