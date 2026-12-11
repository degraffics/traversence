<?php
// tools/pipeline-repairs-tests/_bench.php — the bench the #1136 tests share (as tools/queue-dispatch-tests/question-verdict.php's):
// a real MariaDB (it resets lv_main; DB_USERNAME/DB_PASSWORD), the site's lib from <root>/app, GitHub stood in by TaskCall::$sender.
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); if (!is_dir($app . '/lib')) { fwrite(STDERR, "usage: php " . basename($argv[0]) . " <root>/app\n"); exit(2); }
putenv('TV_TEST=1');
require_once $app . '/lib/Database.php';
$pdo = Database::connection(); $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('DROP DATABASE IF EXISTS lv_main'); $pdo->exec('CREATE DATABASE lv_main CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'); $pdo->exec('USE lv_main');
$pdo->exec("CREATE TABLE team_roster (id INT AUTO_INCREMENT PRIMARY KEY, slug VARCHAR(60))");
$pdo->exec("CREATE TABLE feature_switches (switch_key VARCHAR(60) PRIMARY KEY, state VARCHAR(10), share_pct INT DEFAULT 0, killed TINYINT DEFAULT 0, note VARCHAR(255), updated_by INT NULL, updated_at DATETIME)");
$pdo->exec("CREATE TABLE ai_batches (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, ticket INT UNSIGNED NOT NULL, name VARCHAR(120) NOT NULL DEFAULT '', jobs_path VARCHAR(255) NOT NULL DEFAULT '',
    jobs TEXT NULL, batch_id VARCHAR(80) NULL, status VARCHAR(20) NOT NULL DEFAULT 'sending', est_micros BIGINT NOT NULL DEFAULT 0, max_micros BIGINT NOT NULL DEFAULT 0, cost_micros BIGINT NULL,
    by_who VARCHAR(80) NOT NULL DEFAULT '', tries INT NOT NULL DEFAULT 0, next_at DATETIME NULL, error VARCHAR(500) NOT NULL DEFAULT '', created_at DATETIME NOT NULL, done_at DATETIME NULL)");
foreach (['GaugeTasks', 'QueueDispatch', 'TaskCall', 'TeamRunner', 'DraftCheck', 'BatchRun', 'Switches', 'Corrections', 'DesignGate', 'PmCommand'] as $c) require_once $app . '/lib/' . $c . '.php';
GaugeTasks::ensure($pdo); QueueDispatch::ensure($pdo); QueueDispatch::ensureRecords($pdo); TeamRunner::ensure($pdo); Corrections::ensure($pdo); DesignGate::ensure($pdo); PmCommand::ensure($pdo);
if (!$pdo->query("SHOW COLUMNS FROM control_gauge_tasks LIKE 'build_brief'")->fetch()) $pdo->exec('ALTER TABLE control_gauge_tasks ADD COLUMN build_brief TEXT NULL');
$pass = 0; $fail = 0;
$t = function (string $n, bool $ok, $got = null) use (&$pass, &$fail) { if ($ok) { $pass++; echo "  ok  $n\n"; } else { $fail++; echo "FAIL  $n" . ($got !== null ? ' — ' . json_encode($got, JSON_UNESCAPED_UNICODE) : '') . "\n"; } };
$sw = function (string $k, string $state) use ($pdo) { $pdo->prepare("REPLACE INTO feature_switches (switch_key, state, killed, updated_at) VALUES (?, ?, 0, UTC_TIMESTAMP())")->execute([$k, $state]); Switches::fresh($pdo, $k); };
$sw('pm_task_calls', 'on'); $sw('team_runner', 'off');
$sent = []; TaskCall::$sender = function (string $ev, array $p) use (&$sent) { $sent[] = $p; return ''; }; TaskCall::$claims = fn () => [];
$pm = 'system · Project Manager';
// a Work ticket: $x may set stage, what, in_scope, done_when, goal, tier, steps (false: none)
$add = function (int $id, array $x = []) use ($pdo) {
    $r = $x + ['stage' => 'confirmation', 'what' => 'Returns ticket ' . $id, 'in_scope' => 'app/lib/Foo.php', 'done_when' => 'the record shows it', 'goal' => 'g', 'steps' => true];
    $pdo->prepare("INSERT INTO control_gauge_tasks (id, gauge, item, what, why, source, kind, ticket, stage, goal, done_when, build_brief, in_scope, owner, session, session_at, at)
        VALUES (?, 'area:records', ?, ?, 'why', '', 'fix', 'work', ?, ?, ?, 'Set A to 2.', ?, 'system · Project Manager', '', NULL, UTC_TIMESTAMP())")
        ->execute([$id, 'w' . $id, $r['what'], $r['stage'], $r['goal'], $r['done_when'], $r['in_scope']]);
    if (isset($r['tier'])) $pdo->prepare('UPDATE control_gauge_tasks SET tier = ? WHERE id = ?')->execute([(int) $r['tier'], $id]);
    if ($r['steps']) $pdo->prepare("INSERT INTO control_gauge_task_steps (task_id, pos, see, do_what, confirm, at, who, tz) VALUES (?, 1, 'the page', 'look', 'it shows', UTC_TIMESTAMP(), 'pm', '')")->execute([$id]);
};
// a call as TaskCall::start leaves it (its record and the claim), $ago minutes ago
$call = function (int $id, string $kind, string $c, int $ago = 0) use ($pdo, $pm) {
    $rid = QueueDispatch::record($pdo, $id, $pm, 'decision', 'Called a task session (' . $kind . ', call ' . $c . '): repository_dispatch pm-task', 'project-manager');
    $as = TaskCall::AS_PREFIX . $c . ')'; $pdo->prepare('UPDATE control_gauge_tasks SET session = ?, session_at = UTC_TIMESTAMP() - INTERVAL ? MINUTE WHERE id = ?')->execute([$as, $ago, $id]);
    if ($ago > 0) $pdo->prepare('UPDATE control_ticket_sessions SET at = UTC_TIMESTAMP() - INTERVAL ? MINUTE WHERE id = ?')->execute([$ago, $rid]);
    return $as;
};
$ask = fn (int $id, string $as, string $q, string $role = 'task call') => QueueDispatch::record($pdo, $id, $as, 'question', $q, $role);
$out = fn (int $id, string $as, string $c, string $st, string $line) => QueueDispatch::record($pdo, $id, $as, 'outcome', 'Task call ' . $c . ': ' . $st . ' · ' . $line . ' · run: https://github.com/x/actions/runs/1', 'task call');
$openQ = fn (int $id, string $like) => (int) $pdo->query("SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = $id AND kind = 'question' AND answered_at IS NULL AND body LIKE " . $pdo->quote($like))->fetchColumn();
$rec = fn (int $id, string $like) => (int) $pdo->query("SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = $id AND body LIKE " . $pdo->quote($like))->fetchColumn();
$inc = fn (int $id, string $etype = '') => (int) $pdo->query("SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = $id AND kind = 'incident'" . ($etype !== '' ? " AND etype = " . $pdo->quote($etype) : ''))->fetchColumn();
$sess = fn (int $id) => (string) $pdo->query("SELECT session FROM control_gauge_tasks WHERE id = $id")->fetchColumn();
$cur = function (int $id) use ($sess) { return preg_match('/\((\S+)\)$/', $sess($id), $m) ? $m[1] : ''; };
// age a ticket's running call (its "Called" record and claim) by $min minutes
$ageCall = function (int $id, string $c, int $min) use ($pdo) {
    $pdo->prepare("UPDATE control_ticket_sessions SET at = at - INTERVAL ? MINUTE WHERE task_id = ? AND kind = 'decision' AND body LIKE ?")->execute([$min, $id, 'Called a task session (%, call ' . $c . ')%']);
    $pdo->prepare('UPDATE control_gauge_tasks SET session_at = session_at - INTERVAL ? MINUTE WHERE id = ?')->execute([$min, $id]);
};
$draft = fn (int $id) => QueueDispatch::record($pdo, $id, $pm, 'result', "Batch msgbatch_$id ended.\nOutput: research/ai-results/site-draft-$id/draft-$id.md.", 'project-manager');
$kindsSent = function (int $id) use (&$sent) { return array_values(array_map(fn ($p) => $p['kind'], array_filter($sent, fn ($p) => (int) $p['ticket'] === $id))); };
$lastBrief = function (int $id) use (&$sent) { $b = ''; foreach ($sent as $p) if ((int) $p['ticket'] === $id) $b = (string) $p['brief']; return $b; };
