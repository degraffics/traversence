<?php
// #1136 release 5 (the CEO at Jason's direction, 2026-12-11: "no more fixing one live break at a time … one end-to-end chain test"):
// one synthetic ticket taken through every step of the pipeline on the real classes against MariaDB, the way chain_test.php (#742's
// idea) checks the draft chain. Each step prints one line; the run ends with the step-by-step pass list.
//   Work path:   intake → scope (goal, Done when, decision) → approve call → plan (files, brief) → Building → apply call → zip landed
//                on main (tools/pm-task/land.py, incl. "GitHub Actions is not permitted to create … pull requests") → release named →
//                staging → before-and-after → publish (Live) → verify call at once → sync + byte-check recorded → a failed verify keeps
//                it open (#367) → a passing verify → Done.
//   Tools path:  plan names tooling only → "Landed on main" → Confirmation → verify call → its pass → Done.
//   Paused:      while a proving set is in force, a ticket outside it gets no call from any path (TaskCall::start of every kind, the
//                drain, a lost call's retry, a record's event hook, the stall path, the collect ask): one the set's moves marked though
//                its zip was named at Planning (#218, #614), and one the set's moves never named (#1014). A proving ticket still runs.
// Staging, before-and-after and publish are the site's Releases page (files, zips, Piece 3's look); here their effect on the ticket
// is what is driven: site_releases' state, as GaugeTasks::advanceOne reads it. Sync + byte-check is ReleaseWatch::check's own line.
// Run: php tools/batch-tests/e2e_chain_test.php <root>/app   (resets lv_main; MariaDB; DB_HOST, DB_DATABASE=lv_main, DB_USERNAME, DB_PASSWORD)
// The pre-send check runs it on every release that touches the pipeline (tools/page-audit/send.py, PIPELINE_FILES).
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); if (!is_dir($app . '/lib')) { fwrite(STDERR, "usage: php e2e_chain_test.php <root>/app\n"); exit(2); }
putenv('TV_TEST=1'); putenv('ANTHROPIC_API_KEY=test-key');
require_once $app . '/lib/Database.php';
$pdo = Database::connection(); $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('DROP DATABASE IF EXISTS lv_main'); $pdo->exec('CREATE DATABASE lv_main CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'); $pdo->exec('USE lv_main');
$pdo->exec("CREATE TABLE team_roster (id INT AUTO_INCREMENT PRIMARY KEY, slug VARCHAR(60))");
$pdo->exec("CREATE TABLE feature_switches (switch_key VARCHAR(60) PRIMARY KEY, state VARCHAR(10), share_pct INT DEFAULT 0, killed TINYINT DEFAULT 0, note VARCHAR(255), updated_by INT NULL, updated_at DATETIME)");
$pdo->exec("CREATE TABLE ai_batches (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, ticket INT UNSIGNED NOT NULL, name VARCHAR(120) NOT NULL DEFAULT '', jobs_path VARCHAR(255) NOT NULL DEFAULT '',
    jobs TEXT NULL, batch_id VARCHAR(80) NULL, status VARCHAR(20) NOT NULL DEFAULT 'sending', est_micros BIGINT NOT NULL DEFAULT 0, max_micros BIGINT NOT NULL DEFAULT 0, cost_micros BIGINT NULL,
    by_who VARCHAR(80) NOT NULL DEFAULT '', tries INT NOT NULL DEFAULT 0, next_at DATETIME NULL, error VARCHAR(500) NOT NULL DEFAULT '', created_at DATETIME NOT NULL, done_at DATETIME NULL)");
$pdo->exec("CREATE TABLE site_releases (id INT AUTO_INCREMENT PRIMARY KEY, zip_name VARCHAR(160) NOT NULL, state VARCHAR(20) NOT NULL, at DATETIME NULL)");
foreach (['ControlLog', 'GaugeTasks', 'QueueDispatch', 'QueueReview', 'QueueTruth', 'TaskCall', 'TeamRunner', 'DraftCheck', 'BatchRun', 'Switches', 'PmCommand'] as $c) require_once $app . '/lib/' . $c . '.php';
GaugeTasks::ensure($pdo); QueueDispatch::ensure($pdo); QueueDispatch::ensureRecords($pdo); TeamRunner::ensure($pdo); QueueReview::ensure($pdo); QueueTruth::ensure($pdo); ControlLog::ensure($pdo);
foreach (['build_brief' => 'TEXT NULL', 'due_on' => 'DATE NULL'] as $col => $def)
    if (!$pdo->query("SHOW COLUMNS FROM control_gauge_tasks LIKE '$col'")->fetch()) $pdo->exec("ALTER TABLE control_gauge_tasks ADD COLUMN $col $def");

$steps = []; $fail = 0;
$t = function (string $step, string $n, bool $ok, $got = null) use (&$steps, &$fail) {
    $steps[$step] = ($steps[$step] ?? true) && $ok; if (!$ok) $fail++;
    echo ($ok ? '  ok  ' : 'FAIL  ') . "[$step] $n" . (!$ok && $got !== null ? ' — ' . mb_substr(json_encode($got, JSON_UNESCAPED_UNICODE), 0, 400) : '') . "\n";
};
$sw = function (string $k, string $state) use ($pdo) { $pdo->prepare("REPLACE INTO feature_switches (switch_key, state, killed, updated_at) VALUES (?, ?, 0, UTC_TIMESTAMP())")->execute([$k, $state]); Switches::fresh($pdo, $k); };
$sw('pm_task_calls', 'on'); $sw('team_runner', 'on');
$sent = []; TaskCall::$sender = function (string $ev, array $p) use (&$sent) { $sent[] = $p; return ''; };
BatchRun::$fake = fn (string $m, string $url, $json) => [200, json_encode(['id' => 'msgbatch_x', 'processing_status' => 'in_progress'])];
$files = ['app/lib/Foo.php' => "<?php\nfinal class Foo { public const A = 1; }\n", 'tools/e2e/x.py' => "print(1)\n"];
DraftCheck::$read = fn (string $p) => $files[$p] ?? null;
$n = 0; $mv = function (array $m) use ($pdo, &$n) { $m['n'] = ++$n; return implode(' | ', GaugeTasks::fromGit($pdo, json_encode(['moves' => [$m]]))); };
$row = fn (int $id) => GaugeTasks::task($pdo, $id);
$kinds = function () use (&$sent) { return array_map(fn ($p) => ($p['kind'] ?? '?') . '#' . ($p['ticket'] ?? '?'), $sent); };
$callOf = function (int $id, string $kind) use (&$sent) { return array_values(array_filter($sent, fn ($p) => (int) ($p['ticket'] ?? 0) === $id && ($p['kind'] ?? '') === $kind)); };
$end = function (int $id, array $p, string $status, string $line) use ($pdo) {   // a call's outcome as outcome.py posts it: the record, its session freed
    $call = (string) ($p['call'] ?? ''); $as = TaskCall::AS_PREFIX . $call . ')';
    QueueDispatch::record($pdo, $id, $as, 'outcome', 'Task call ' . $call . ': ' . $status . ' · ' . $line, 'PM task call');
    $pdo->prepare('UPDATE control_gauge_tasks SET session = \'\' WHERE id = ? AND session = ?')->execute([$id, $as]);
};
$pm = 'system · Project Manager';

// ---------------------------------------------------------------- the Work path
$sent = [];
$id = GaugeTasks::add($pdo, 'area:records', 'E2E chain ticket: set Foo::A to 2', 'the chain test', 'tools/batch-tests/e2e_chain_test.php', $pm, 1);
$pdo->prepare("UPDATE control_gauge_tasks SET owner = ? WHERE id = ?")->execute([$pm, $id]);
$r = $row($id);
$t('intake', 'a Work ticket is made at Planning', $r && (string) $r['ticket'] === 'work' && (string) $r['stage'] === 'planning', $r['stage'] ?? null);

$sc = $callOf($id, 'scope'); $why = $sc ? '' : 'no scope call at intake: ' . json_encode($kinds()) . ' / start: ' . TaskCall::start($pdo, $id, 'scope'); $sc = $sc ?: $callOf($id, 'scope');
$as = TaskCall::AS_PREFIX . (string) ($sc[0]['call'] ?? 'none') . ')';
$out = $mv(['session' => $as, 'id' => $id, 'goal' => 'Foo::A reads 2']) . ' | ' . $mv(['session' => $as, 'id' => $id, 'done_when' => 'Foo::A is 2 on live (synced, byte-checked)'])
     . ' | ' . $mv(['session' => $as, 'id' => $id, 'adrs' => ['0182']]);
if ($sc) $end($id, $sc[0], 'done', 'gate filled');
$r = $row($id);
$t('scope', 'the scope call starts at intake (R38) and its moves record goal, Done when and its decision', count($sc) === 1 && trim((string) $r['goal']) !== '' && trim((string) $r['done_when']) !== '' && count(GaugeTasks::adrs($pdo, $id)) === 1, [$why, $out]);

// approve: the PM's dispatch reads the filled gate (Tier 1–2 pass the Pre-Build Scope Gate in code; an approve call is for what needs one)
$sent = []; $d = QueueDispatch::dispatch($pdo, $id, $pm); $r = $row($id);
$ap = $callOf($id, 'approve');
$t('approve', 'the filled gate is approved: Building (or its approve call starts)', (string) $r['stage'] === 'building' || count($ap) === 1, [$d, $r['stage'], $kinds()]);
if ($ap) $end($id, $ap[0], 'done', 'approved');

$pdo->prepare("UPDATE control_gauge_tasks SET in_scope = 'app/lib/Foo.php', build_brief = 'Set Foo::A to 2 in app/lib/Foo.php.' WHERE id = ?")->execute([$id]);
QueueDispatch::record($pdo, $id, $pm, 'decision', DraftCheck::PLAN . 'app/lib/Foo.php', 'project-manager');   // queue.py plan, as the PM records it
$out = '';
$r = $row($id);
$t('plan', 'its plan names its files and carries a build brief; it is Building', (string) $r['stage'] === 'building' && str_contains((string) $r['in_scope'], 'app/lib/Foo.php') && trim((string) $r['build_brief']) !== '', [$r['stage'], $out]);

$sent = []; $why = TaskCall::forStall($pdo, $id);
$apl = $callOf($id, 'apply');
if (!$apl) { $sent = []; $why .= ' / onReady: ' . TaskCall::onReady($pdo, $row($id)); $apl = $callOf($id, 'apply'); }
$t('apply', 'the apply call starts from the brief (no batch answer needed)', count($apl) === 1, [$why, $kinds()]);

// the zip landed on main by code (land.py), including the refusal call 51-261211215001 met
$py = escapeshellarg(dirname(__DIR__) . '/pm-task/test_land.py');
exec('cd ' . escapeshellarg(dirname(__DIR__) . '/pm-task') . ' && python3 -m pytest -q ' . $py . ' -k "actions_may_not or clean_pr or rebuilt or no_pr_allowed" 2>&1', $o, $rc);
$t('landed', 'the apply\'s zip reaches releases/inbox on main, also when Actions may not open a PR', $rc === 0, implode("\n", array_slice($o, -3)));
$zip = 'e2e-' . $id . '.zip';
if ($apl) $end($id, $apl[0], 'done', $zip . ' sent; ' . $zip . ' is in main (abc1234)');

$out = $mv(['session' => 'PM task call (apply)', 'id' => $id, 'release' => $zip]);
$r = $row($id);
$t('release named', 'its release is named and it leaves Building for Implementation', (string) $r['rel'] === $zip && (string) $r['stage'] === 'implementation', [$r['stage'], $out]);

$pdo->prepare("INSERT INTO site_releases (zip_name, state, at) VALUES (?, 'staging', UTC_TIMESTAMP())")->execute([$zip]);
GaugeTasks::advanceOne($pdo, $id);
$t('staging', 'on staging it stays in Implementation (not Live yet)', (string) $row($id)['stage'] === 'implementation');
$pdo->prepare("UPDATE site_releases SET state = 'checked' WHERE zip_name = ?")->execute([$zip]); GaugeTasks::advanceOne($pdo, $id);
$t('before-and-after', 'its look checked, still waiting for Publish', (string) $row($id)['stage'] === 'implementation' && $row($id)['cleared_at'] === null);

$sent = [];
$pdo->prepare("UPDATE site_releases SET state = 'live' WHERE zip_name = ?")->execute([$zip]); GaugeTasks::advanceOne($pdo, $id);
$ver = $callOf($id, 'verify');
$t('publish', 'Live: Implementation → Confirmation, and its verify call starts at once', (string) $row($id)['stage'] === 'confirmation' && count($ver) === 1, [$row($id)['stage'], $kinds()]);

QueueDispatch::record($pdo, $id, 'system · ReleaseWatch', 'outcome', 'Release #901 synced and byte-checked by the site (https://github.com/degraffics/traverse-3way-sync/commit/abc): this task can close.', 'release');
GaugeTasks::advanceOne($pdo, $id);
$t('sync + byte-check', 'the byte-check is on the ticket; it is not Done before its verify call says so', PmCommand::byteChecked($pdo, $id) && $row($id)['cleared_at'] === null, $row($id)['done_how'] ?? null);

if ($ver) $end($id, $ver[0], 'failed', 'release #901 is Live and byte-checked, but the nightly full pass raised a trip');
GaugeTasks::advanceOne($pdo, $id);
$t('verify', 'a failed verify keeps it open in Confirmation (#367 closed on its byte-check alone)', $row($id)['cleared_at'] === null && (string) $row($id)['stage'] === 'confirmation', $row($id)['done_how'] ?? null);

$t('verify', '… with a help request for the Project Manager, and no new verify call until it is answered', TaskCall::start($pdo, $id, 'verify') !== '');
$sent = []; QueueDispatch::record($pdo, $id, 'Release & QA Engineering Lead (session_x)', 'result', 'Escalation done: the nightly pass ran clean; the evidence is in live-read', 'verify');
$why = ''; $ver2 = $callOf($id, 'verify');
if ($ver2) $end($id, $ver2[0], 'done', 'Foo::A is 2 on live');
GaugeTasks::advanceOne($pdo, $id);
$r = $row($id);
$t('Done', 'a passing verify call → Done, on its byte-check and its verify', count($ver2) === 1 && $r['cleared_at'] !== null && str_contains((string) $r['done_how'], 'verify call passed'), [$why, $r['done_how'] ?? null]);

// ---------------------------------------------------------------- the tools-only path
$tid = GaugeTasks::add($pdo, 'area:records', 'E2E tools-only ticket', 'the chain test', 'tools/batch-tests/e2e_chain_test.php', $pm, 1);
$pdo->prepare("UPDATE control_gauge_tasks SET session = '', owner = ?, goal = 'g', done_when = 'x.py prints 1', in_scope = 'tools/e2e/x.py', build_brief = 'Add tools/e2e/x.py.', stage = 'building' WHERE id = ?")->execute([$pm, $tid]);
$sent = []; QueueDispatch::record($pdo, $tid, $pm, 'release', DraftCheck::ON_MAIN . 'abc1234 (pm-task-' . $tid . '-261211000000)', 'project-manager');
GaugeTasks::advanceOne($pdo, $tid);
$tv = $callOf($tid, 'verify');
$t('tools-only', 'landed on main → Confirmation and its verify call', (string) $row($tid)['stage'] === 'confirmation' && count($tv) === 1, [$row($tid)['stage'], $kinds(), $tv ? '' : TaskCall::onLive($pdo, $tid)]);
if ($tv) $end($tid, $tv[0], 'done', 'x.py prints 1');
GaugeTasks::advanceOne($pdo, $tid);
$t('tools-only', '… its verify passed → Done', $row($tid)['cleared_at'] !== null, $row($tid)['done_how'] ?? null);

// ---------------------------------------------------------------- a paused ticket gets no call from any path
$set = 'Proving set (chain test): agents work only the proving tickets (#' . ($tid + 1) . ') until they reach Done on live; this ticket waits. Undo: unreview.';
$prove = GaugeTasks::add($pdo, 'area:records', 'E2E proving ticket', 'w', 's', $pm, 1);
$a = GaugeTasks::add($pdo, 'area:records', 'E2E paused, its zip named at Planning (#218)', 'w', 's', $pm, 1);
$b = GaugeTasks::add($pdo, 'area:records', 'E2E outside the set, never named by its moves (#1014)', 'w', 's', $pm, 1);
$c = GaugeTasks::add($pdo, 'area:records', 'E2E the set in force: marks a third ticket', 'w', 's', $pm, 1);
foreach ([$prove, $a, $b, $c] as $x) $pdo->prepare("UPDATE control_gauge_tasks SET session = '', owner = ?, goal = 'g', done_when = 'd', in_scope = 'app/lib/Foo.php', build_brief = 'Set A.' WHERE id = ?")->execute([$pm, $x]);
$pdo->prepare("UPDATE control_gauge_tasks SET rel = ? WHERE id = ?")->execute(['company-identity.zip', $a]);
QueueReview::pause($pdo, [$a, $c], $set, 'the CEO');
$sent = [];
foreach ([$a, $b] as $x) foreach (array_merge(array_keys(TaskCall::KINDS), TaskCall::GATE_KINDS) as $k) TaskCall::start($pdo, $x, $k);
$t('paused', 'TaskCall::start of every kind: no call on either', array_filter($sent, fn ($p) => in_array((int) $p['ticket'], [$a, $b], true)) === [], $kinds());
$sent = []; QueueDispatch::drain($pdo);
$t('paused', 'the drain: no call', array_filter($sent, fn ($p) => in_array((int) $p['ticket'], [$a, $b], true)) === [], $kinds());
$sent = [];
foreach ([$a, $b] as $x) TaskCall::onLost($pdo, $x, 'scope', $x . '-261211220000', 30, 10, 5, true);
$t('paused', 'a lost call\'s retry: no call', array_filter($sent, fn ($p) => in_array((int) $p['ticket'], [$a, $b], true)) === [], $kinds());
$sent = [];
foreach ([$a, $b] as $x) { QueueDispatch::record($pdo, $x, 'Session (s)', 'result', 'Escalation done: cleared', 'session'); QueueDispatch::record($pdo, $x, $pm, 'decision', 'Plan set: app/lib/Foo.php', 'project-manager'); }
$t('paused', 'the event hooks (a result, a decision recorded): no call', array_filter($sent, fn ($p) => in_array((int) $p['ticket'], [$a, $b], true)) === [], $kinds());
$sent = []; foreach ([$a, $b] as $x) { TaskCall::forStall($pdo, $x); DraftCheck::askCollect($pdo, $x); }
$t('paused', 'the stall path and the collect ask: no call', array_filter($sent, fn ($p) => in_array((int) $p['ticket'], [$a, $b], true)) === [], $kinds());
$t('paused', 'both read Under review now', QueueReview::paused($row($a)) && QueueReview::paused($row($b)), [$row($a)['review_at'], $row($b)['review_at']]);
$sent = []; TaskCall::start($pdo, $prove, 'scope');
$t('paused', 'the proving ticket still gets its call', count($callOf($prove, 'scope')) === 1, $kinds());

echo "\nStep by step:\n"; foreach ($steps as $s => $ok) echo '  ' . ($ok ? 'pass' : 'FAIL') . "  $s\n";
echo "\ne2e chain: " . count(array_filter($steps)) . '/' . count($steps) . " steps pass, $fail check" . ($fail === 1 ? '' : 's') . " failed\n";
exit($fail ? 1 : 0);
