<?php
// tools/pipeline-repairs-tests/brief-apply.php — ticket #1136 release 4 (the CEO, 2026-12-11: the proving tickets at Building with a brief got no
// call from 18:56 UTC; #367 at Confirmation got no verify). On the real TaskCall, DraftCheck and GaugeTasks against MariaDB (the dispatch is a seam):
//   - a Ready ticket with no fetched batch answer, whose plan names its files and carries a build brief, gets its apply call, built from the brief;
//   - once per plan (a failure or a lost call gets its retry); a draft out waits for its answer; no brief: refused, and said on the ticket once a day;
//   - a tools-only plan naming workers/… (#10) is built in this repository and landed on main; the stall step's route fits it (stallKind);
//   - a "Verify call not started" line holds the Confirmation's verify for an hour only (verifyCalledSince), so #367's starts once its wait ends;
//   - a session's "Escalation done" on a Confirmation ticket with a help request open starts its verify call.
// Run: php tools/pipeline-repairs-tests/brief-apply.php <app folder>   (DB_HOST, DB_PORT, DB_USERNAME, DB_PASSWORD, DB_DATABASE: dropped and made again)
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); if (!is_file("$app/lib/DraftCheck.php")) { fwrite(STDERR, "usage: php brief-apply.php <app folder>\n"); exit(2); }
putenv('TV_TEST=1');
$db = getenv('DB_DATABASE') ?: 'lv_main'; if (!preg_match('/^[a-z0-9_]+$/', $db)) exit(2);
$p0 = new PDO('mysql:host=' . (getenv('DB_HOST') ?: 'localhost') . ';port=' . (getenv('DB_PORT') ?: '3306') . ';charset=utf8mb4', getenv('DB_USERNAME') ?: 'tv', getenv('DB_PASSWORD') ?: 'tv', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$p0->exec("DROP DATABASE IF EXISTS `$db`"); $p0->exec("CREATE DATABASE `$db` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"); $p0 = null;
foreach (['Database', 'ControlLog', 'GaugeTasks', 'QueueTruth', 'QueueReview', 'QueueDispatch', 'PmCommand', 'DraftCheck', 'TaskCall', 'TeamRunner', 'BatchRun'] as $c) require_once "$app/lib/$c.php";
$pdo = Database::connection(); $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pass = 0; $fail = 0;
$ok = function (bool $b, string $w, $got = null) use (&$pass, &$fail) { if ($b) { $pass++; echo "  ok  $w\n"; } else { $fail++; echo "FAIL  $w" . ($got !== null ? ' — ' . json_encode($got, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : '') . "\n"; } };
$pdo->exec("CREATE TABLE IF NOT EXISTS team_roster (id INT AUTO_INCREMENT PRIMARY KEY, slug VARCHAR(60))");
$pdo->exec("CREATE TABLE IF NOT EXISTS feature_switches (switch_key VARCHAR(60) PRIMARY KEY, state VARCHAR(10), share_pct INT DEFAULT 0, killed TINYINT DEFAULT 0, note VARCHAR(255), updated_by INT NULL, updated_at DATETIME)");
$pdo->exec("INSERT INTO feature_switches (switch_key, state, killed, updated_at) VALUES ('pm_task_calls', 'on', 0, UTC_TIMESTAMP())");
$pdo->exec("CREATE TABLE IF NOT EXISTS ai_batches (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, ticket INT UNSIGNED NOT NULL, name VARCHAR(120) NOT NULL DEFAULT '', jobs_path VARCHAR(255) NOT NULL DEFAULT '',
    jobs TEXT NULL, batch_id VARCHAR(80) NULL, status VARCHAR(20) NOT NULL DEFAULT 'sending', est_micros BIGINT NOT NULL DEFAULT 0, max_micros BIGINT NOT NULL DEFAULT 0, cost_micros BIGINT NULL,
    by_who VARCHAR(80) NOT NULL DEFAULT '', tries INT NOT NULL DEFAULT 0, next_at DATETIME NULL, error VARCHAR(500) NOT NULL DEFAULT '', created_at DATETIME NOT NULL, done_at DATETIME NULL)");   // the ledger, as tools/batch-tests/fastlane_test.php makes it
$pdo->exec("CREATE TABLE IF NOT EXISTS site_releases (id INT AUTO_INCREMENT PRIMARY KEY, zip_name VARCHAR(190), state VARCHAR(20), log MEDIUMTEXT, live_at DATETIME NULL)");
GaugeTasks::ensure($pdo); ControlLog::ensure($pdo); QueueDispatch::ensure($pdo); QueueDispatch::ensureRecords($pdo); QueueTruth::ensure($pdo); QueueReview::ensure($pdo); TeamRunner::ensure($pdo);
$have = array_column($pdo->query('SHOW COLUMNS FROM control_gauge_tasks')->fetchAll(PDO::FETCH_ASSOC), 'Field');
if (!in_array('build_brief', $have, true)) $pdo->exec('ALTER TABLE control_gauge_tasks ADD COLUMN build_brief TEXT NULL');
$sent = []; TaskCall::$sender = function (string $ev, array $p) use (&$sent) { $sent[] = $p; return ''; }; TaskCall::$claims = fn () => [];

$tid = 2000;
$mk = function (string $stage, string $scope, array $x = []) use ($pdo, &$tid): int {
    $id = ++$tid;
    $pdo->prepare("INSERT INTO control_gauge_tasks (id, gauge, item, what, why, source, kind, bucket, value, who, uid, ticket, stage, rel, goal, done_when, in_scope, build_brief, owner, session, at, stage_at)
        VALUES (?, 'area:records', ?, ?, 'why', '', 'fix', 'task', '', 't', 0, 'work', ?, ?, 'g', 'the fix holds on live', ?, ?, 'system · Project Manager', '', UTC_TIMESTAMP() - INTERVAL 1 HOUR, UTC_TIMESTAMP() - INTERVAL 1 HOUR)")
        ->execute([$id, 'Ticket ' . $id, 'Ticket ' . $id, $stage, $x['rel'] ?? '', $scope, $x['brief'] ?? 'In X.php, guard the revert with a forced reset; add the test it names.']);
    $pdo->prepare("INSERT INTO control_gauge_task_adrs (task_id, adr, at, who) VALUES (?, 'none', UTC_TIMESTAMP(), 't')")->execute([$id]);
    return $id;
};
$row = fn (int $id) => GaugeTasks::task($pdo, $id);
$recs = fn (int $id, string $like, string $kind = '') => (int) $pdo->query("SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = $id" . ($kind !== '' ? " AND kind = " . $pdo->quote($kind) : '') . " AND body LIKE " . $pdo->quote($like))->fetchColumn();
$free = fn (int $id) => $pdo->exec("UPDATE control_gauge_tasks SET session = '', session_at = NULL WHERE id = $id");

// pure
$base = ['answer' => null, 'calls' => 0, 'fails_since' => 0, 'fails' => 0, 'help' => 0, 'asked' => 0, 'lost' => []];
$ok(TaskCall::decide($base, true, 'session', 'apply') === 'no fetched batch answer to apply', '(unchanged) decide with no answer and no brief state: no fetched batch answer');
$ok(TaskCall::decide(['brief' => ''] + $base, true, 'session', 'apply') === '', 'decide: no answer, a brief ready, no call yet: the apply starts');
$ok(str_contains(TaskCall::decide(['brief' => '', 'brief_calls' => 1, 'brief_fails' => 0] + $base, true, 'session', 'apply'), 'already had its apply call'), 'decide: one apply call per brief');
$ok(TaskCall::decide(['brief' => '', 'brief_calls' => 1, 'brief_fails' => 1] + $base, true, 'session', 'apply') === '', 'decide: a failed or lost brief apply gets its retry');
$ok(str_contains(TaskCall::decide(['brief' => '', 'help' => 1] + $base, true, 'session', 'apply'), 'help request'), 'decide: a help request still holds it');
$ok(TaskCall::stallKind('building', false, false, '', true)[0] === 'apply' && TaskCall::stallKind('building', false, false)[0] === '', 'stallKind: Building with a brief is an apply; without one, as before');

// a site ticket with a brief and no batch answer (#222's shape): its apply starts from the drain's offer (onReady)
$a = $mk('building', 'website/api/auth/email/revert.php, app/ui/faq.md');
$sent = []; $w = TaskCall::onReady($pdo, $row($a));
$ok($w === '' && count($sent) === 1 && $sent[0]['kind'] === 'apply', 'a Ready ticket with a brief and no batch answer: the apply call starts', $w);
$br = (string) ($sent[0]['brief'] ?? '');
$ok(str_contains($br, 'No draft: build the change from the ticket\'s build brief') && str_contains($br, 'guard the revert with a forced reset') && !str_contains($br, 'apply_draft.py <the draft') && str_contains($br, '--team-ticket') && str_contains($br, 'Build the change its build brief describes onto the live mirror'), 'its brief builds from the build brief on the mirror and sends with send.py; no apply_draft.py');
$ok($recs($a, 'Called a task session (apply,%', 'decision') === 1, 'the call is recorded on the ticket');
$free($a); $sent = []; $w = TaskCall::onReady($pdo, $row($a));
$ok(str_contains($w, 'already had its apply call') && !$sent, 'the same brief gets no second call', $w);
$ok($recs($a, 'Apply call not started: %') === 1, 'why it waits is said on the ticket');
TaskCall::onReady($pdo, $row($a)); $ok($recs($a, 'Apply call not started: %') === 1, '... once a day');
$pdo->prepare("INSERT INTO control_ticket_sessions (task_id, at, session, kind, body, rule, who_ref) VALUES (?, UTC_TIMESTAMP(), 'system · the queue', 'incident', 'lost', ?, ?)")->execute([$a, TaskCall::RULE, 'PM task call (' . $a . '-x)']);
$sent = []; $ok(TaskCall::onReady($pdo, $row($a)) === '' && count($sent) === 1, 'after its call failed (or was lost), one more call');
// a new plan is a new brief: one more call
$free($a); QueueDispatch::record($pdo, $a, 'system · Project Manager', 'decision', 'Plan set: website/api/auth/email/revert.php', 'project-manager');
$sent = []; $ok(TaskCall::onReady($pdo, $row($a)) === '' && count($sent) === 1, 'a plan set again: its new brief gets its call');

// no brief: refused and said
$b = $mk('building', 'app/lib/X.php', ['brief' => '']);
$sent = []; $w = TaskCall::onReady($pdo, $row($b));
$ok(str_contains($w, 'no build brief') && !$sent && $recs($b, 'Apply call not started: no fetched batch answer%') === 1, 'no brief: no call, and the ticket says why', $w);
// a draft out: wait for it
$c = $mk('building', 'app/lib/X.php');
$pdo->prepare("INSERT INTO ai_batches (ticket, status, created_at) VALUES (?, 'sent', UTC_TIMESTAMP())")->execute([$c]);
$sent = []; $w = TaskCall::onReady($pdo, $row($c));
$ok(str_contains($w, 'a draft of it is out') && !$sent, 'a draft out: its answer is applied when it comes', $w);
// a fetched answer still goes the answer's way
$d = $mk('building', 'app/lib/X.php');
$sent = []; QueueDispatch::record($pdo, $d, 'system · Project Manager', 'result', 'Batch msgbatch_T ended: 1 answer saved (draft-' . $d . '.md)', 'project-manager');
$br = (string) ($sent[0]['brief'] ?? '');
$ok(count($sent) === 1 && str_contains($br, 'apply_draft.py') && !str_contains($br, 'No draft: build'), '(unchanged) a fetched answer starts the apply of its draft at once', $sent);

// tools-only from workers/ (#10)
$e = $mk('building', 'workers/crawler/crawler.py, workers/crawler/tests/test_load_retry.py', ['brief' => 'load_batch retries HTTPError 502/503/504 after pauses like GEOFABRIK_WAITS; test under workers/crawler/tests/.']);
$sent = []; $w = TaskCall::onReady($pdo, $row($e)); $br = (string) ($sent[0]['brief'] ?? '');
$ok($w === '' && str_contains($br, 'Tools-only:') && str_contains($br, 'No draft: build') && str_contains($br, 'pm-task-') && !str_contains($br, '--team-ticket'), 'a workers/ plan is tools-only: built in this repository from its brief, landed on main, no send.py', $w);
$ok(TaskCall::stallKind('building', false, false, '', TaskCall::briefApply($pdo, $row($e)) === '')[0] === 'apply', 'the stall step routes it to apply');

// verify at Confirmation (#367's shape)
$f = $mk('confirmation', 'app/lib/StagingSync.php', ['rel' => 'fix-367-collation.zip']);
QueueDispatch::record($pdo, $f, 'system · Project Manager', 'decision', 'Verify call not started: waiting on the Project Manager\'s help request', 'project-manager');
$pdo->exec("UPDATE control_ticket_sessions SET at = UTC_TIMESTAMP() - INTERVAL 30 MINUTE WHERE task_id = $f");
$ok(TaskCall::verifyCalledSince($pdo, $f, '1970-01-01 00:00:00'), 'a refusal said within the hour stands for the call (no call each tick)');
$pdo->exec("UPDATE control_ticket_sessions SET at = UTC_TIMESTAMP() - INTERVAL 3 HOUR WHERE task_id = $f");
$ok(!TaskCall::verifyCalledSince($pdo, $f, '1970-01-01 00:00:00'), 'a refusal older than an hour no longer stands for it: the verify is tried again');
// its release synced and byte-checked, as #367's #469 was (#1136 r13: a verify waits for its release's byte check)
$pdo->prepare("INSERT INTO control_ticket_sessions (task_id, at, session, kind, body) VALUES (?, UTC_TIMESTAMP(), 'system · ReleaseWatch', 'outcome', 'Release #469 synced and byte-checked by the site (https://github.com/degraffics/traverse-3way-sync/commit/abe): this task can close.')")->execute([$f]);
$pdo->prepare("INSERT INTO control_ticket_sessions (task_id, at, session, kind, body) VALUES (?, UTC_TIMESTAMP(), 'system · Project Manager', 'question', 'Help request: task call x ended (failed) and is not retried')")->execute([$f]);
$sent = []; $w = TaskCall::onLive($pdo, $f); $ok(str_contains($w, 'help request') && !$sent, 'its open help request holds the verify', $w);
QueueDispatch::record($pdo, $f, 'Release & QA (session_01TEST)', 'result', 'Escalation done: the failed call\'s cause is fixed in release 4; No decision applies recorded', 'release-qa-lead');
$ok(count($sent) === 1 && $sent[0]['kind'] === 'verify', 'a session\'s "Escalation done" starts its verify call at once');
$sent = []; $free($f); $ok(TaskCall::verifyCalledSince($pdo, $f, '1970-01-01 00:00:00'), 'the verify call made stands for this Confirmation');

echo "\n$pass passed, $fail failed\n"; exit($fail ? 1 : 0);
