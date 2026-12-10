<?php
// tools/queue-tests/returns-checks.php — ticket #628 release 2 (returns-and-checks; help plan G3) on a real MariaDB. The CEO's Tier 4
// ruling (G3, move 2088): TaskCall counts a ticket's failures, and the help requests that hold its calls, only since its last session
// resolution (a session's "Escalation done" result, or its answer to the help request), and only its own apply and verify calls;
// collect failures stay apart; the machinery's don't count. An escalated ticket returns to the agents once a session clears it, and
// its later calls, verify included, start again. Jason's ruling 1 (move 1990): the draft's check decides, review-first replaced.
//   php tools/queue-tests/returns-checks.php <root>/app   (it resets lv_main; MariaDB, DB_USERNAME/DB_PASSWORD or tv/tv; .env as chain_test.php)
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); if (!is_dir($app . '/lib')) { fwrite(STDERR, "usage: php returns-checks.php <root>/app\n"); exit(2); }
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

// 1. two failed verify calls escalate (as before); a third start is refused
$add(901); $sent = [];
$failCall(901, 'verify', '901-a'); $failCall(901, 'verify', '901-b');
$t('two failed verify calls: counted, the escalation help request raised', TaskCall::failures($pdo, 901) === 2 && $openQ(901, 'Help request (escalation)%') === 1);
$t('… and the next verify is refused while escalated', TaskCall::onLive($pdo, 901) !== '' && $sent === []);
// 2. a session clears the obstacle: "Escalation done" → help answered, the count from there, the verify call at once
QueueDispatch::record($pdo, 901, 'Builder (session_01X)', 'result', 'Escalation done: the nightly pass ran clean (alarm cleared 05:12 UTC)', 'Session');
$t('"Escalation done" by a session: its help requests are answered', $openQ(901, 'Help request%') === 0);
$t('… the failures count from it (none since)', TaskCall::failures($pdo, 901) === 0 && TaskCall::resolvedAt($pdo, 901) > 0);
$t('… and the verify call starts again at once', count($sent) === 1 && $sent[0]['kind'] === 'verify' && (int) $sent[0]['ticket'] === 901, [$sent, TaskCall::resume($pdo, 901)]);
// 3. one more failure after the resolution is a first failure again, not an escalation
$failCall(901, 'verify', '901-c');
$t('a failure after the resolution: the first again (a help request, no escalation)', TaskCall::failures($pdo, 901) === 1 && $openQ(901, 'Help request: task call 901-c%') === 1 && $openQ(901, 'Help request (escalation)%') === 0);

// 4. a person's or the system's words are no resolution; a session's answer to the help request is
$add(902); $sent = [];
$failCall(902, 'apply', '902-a'); $failCall(902, 'verify', '902-b');
$t('apply and verify failures both count', TaskCall::failures($pdo, 902) === 2);
QueueDispatch::record($pdo, 902, 'Jason', 'decision', 'looking at it', '');
QueueDispatch::record($pdo, 902, 'PM task call (902-z)', 'result', 'Escalation done: not mine to say', 'task call');
$t('a note or a task call\'s "Escalation done" resolves nothing', TaskCall::failures($pdo, 902) === 2 && $openQ(902, 'Help request (escalation)%') === 1);
$sent = []; QueueDispatch::record($pdo, 902, 'CEO (session_01C)', 'answer', 'Help intake G3: the obstacle is cleared by release #499; back to the agents', 'CEO');
$t('a session\'s answer to the help request: resolved, and the verify call starts at once', TaskCall::failures($pdo, 902) === 0 && count($sent) === 1 && $sent[0]['kind'] === 'verify', [count($sent), TaskCall::failures($pdo, 902)]);

// 5. collect failures stay apart; the machinery's don't count
$add(903, ['stage' => 'building']); $sent = [];
$failCall(903, 'collect', '903-a'); $failCall(903, 'collect', '903-b');
$t('two failed collect calls: not counted as the ticket\'s apply/verify failures', TaskCall::failures($pdo, 903) === 0 && TaskCall::collectFailures($pdo, 903) === 2);
$t('… they escalate the collect alone (collectFailures, as before)', str_contains(TaskCall::decide($state(903), true, 'session', 'collect'), 'escalated'));
$add(904, ['stage' => 'building']);
$failCall(904, 'apply', '904-a', 'RESULT: refused — send.py refused: app/lib/GaugeTasks.php is held by release queue-review-2.zip');
$failCall(904, 'apply', '904-b', 'RESULT: fail — the live mirror is unreadable in this job');
$t('the machinery\'s failures are typed so on their incidents', (int) $pdo->query("SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = 904 AND kind = 'incident' AND etype IN ('apply-send-blocked', 'mirror-unreadable')")->fetchColumn() === 2);
$t('… and never counted: no escalation', TaskCall::failures($pdo, 904) === 0 && $openQ(904, 'Help request (escalation)%') === 0);
$add(905);
$failCall(905, 'verify', '905-a'); $failCall(905, 'verify', '905-b');
$inc = (int) $pdo->query("SELECT MIN(id) FROM control_ticket_sessions WHERE task_id = 905 AND kind = 'incident'")->fetchColumn();
Corrections::tag($pdo, $inc, 'mirror-unreadable', 'CEO');
$t('a failure typed as the machinery\'s afterwards (queue.py correct) drops out of the count', TaskCall::failures($pdo, 905) === 1);
// the batch's own 0182 incidents (who_ref 'Batch (site)') still don't count (#468)
QueueDispatch::incident($pdo, 905, '0182', 'Batch (site)', 'getaddrinfo failed', '', 'retried');
$t('the batch\'s outage incidents still don\'t count', TaskCall::failures($pdo, 905) === 1);

// 6. the draft's check decides (Jason's ruling 1): failed checks since the resolution escalate; a session's resolution lets drafts resume
$add(906, ['stage' => 'building']);
$pdo->exec("INSERT INTO ai_batches (ticket, name, status, created_at) VALUES (906, 'site:draft-906', 'done', UTC_TIMESTAMP())");
QueueDispatch::record($pdo, 906, 'Batch (site)', 'result', "Batch msgbatch_9 ended. Cost: \$0.01.\nOutput: research/ai-results/site-draft-906/draft-906.md.", 'batch');
QueueDispatch::record($pdo, 906, $pm, 'decision', 'Draft check: pass — ok', 'project-manager');
$t('a passing draft applies with no review record (the check decides)', DraftCheck::applyGate($pdo, 906) === '');
foreach (['stale — a file changed', 'questions — the Brief names no file'] as $w) { QueueDispatch::record($pdo, 906, $pm, 'decision', 'Draft check: ' . $w, 'project-manager'); DraftCheck::escalate($pdo, 906); }
$t('two failed checks: the escalation help request, once', $openQ(906, DraftCheck::ESCALATION . '%') === 1 && DraftCheck::escalated($pdo, 906));
$t('… no draft while a session has it', !DraftCheck::mayDraft($pdo, 906));
QueueDispatch::record($pdo, 906, 'Builder (session_01X)', 'result', 'Escalation done: the Brief names app/lib/Foo.php::a now', 'Session');
$t('"Escalation done": the escalation answered, the checks counted from it, drafts resume', !DraftCheck::escalated($pdo, 906) && DraftCheck::failedChecks($pdo, 906) === 0 && DraftCheck::mayDraft($pdo, 906));

// 7. the review-first switch is gone from the switches and the PM's status
$t('no draft_review_first switch is offered', !isset(Switches::DEFS['draft_review_first']));
$rep = GaugeTasks::report($pdo);
$t('the PM\'s status carries no draft_review flag', !str_contains(json_encode($rep), '"draft_review"'));

echo "\nreturns-checks: $pass passed, $fail failed\n";
exit($fail ? 1 : 0);
