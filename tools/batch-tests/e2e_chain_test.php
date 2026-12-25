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
//   Live r6:     the live state of 2026-12-12 00:19 UTC (#1136 r6): releases/proving-set.json in force (pm-task.yml's gate) → a ticket
//                outside it at Confirmation (a release in flight, so never paused: #921, #994) gets no call sent; the PM's stall step opens
//                no Unstick ticket for it; an Unstick ticket made for it is born under review (#1174-#1186), a proving ticket's own child
//                is not (#1171); a call sent while pm-task.yml was off (#222, #224 at 22:35) is lost at 20 minutes, not 105, and its
//                apply starts again; a call that recorded its start is not lost early.
//   Review r7:   an agent's release held on staging for its reviews (Releases::agentGate, Jason's ruling #1014 move 6005; #1136 r7): the
//                hold starts a release-review call (TaskCall::onReviewHold) acting as the Design reviewer and the named Tier 4 executive, once;
//                its records are exactly the lines agentGate reads (Releases::agentReviews); a "changes" verdict starts the agent's rework (an
//                apply call with the changes as its brief) when the review call ends; the resend carries the passed review and is reviewed
//                only for what was asked (#534's fast path); a "tier 5" is held for the Founder, never decided by the call.
//   Review r8:   the executive's review counts under the role it is recorded as: its name, slug or initials (#545's COO pass, role "coo",
//                read against "Chief Operating Officer" only, kept #545 held on staging; #1136 r8).
//   Export r10:  a ticket's stage move and its Done ask main's export (build-requests.json) to be written at once (#224 read
//                Implementation on main 8 minutes after it was Done on live; the export was asked for hourly).
//   Chain r13:   a verify starts on the event that makes its Done when visible: its release's byte check (#708), the next run of a
//                recurring job its Done when names (#13); one that ran before is no failure and starts no rework; a release its own checks
//                on staging withdrew starts its agent's rework at once, the checks' words its brief (#698, release #559); Done never closes
//                a ticket whose latest verify failed, and one closed so is reopened at Confirmation with its Undo (#13, the CEO).
//   Chain r14:   calls keep flowing at Building: a ticket's own earlier call's claim and a withdrawn release's claim hold nothing (#698,
//                #222, #370); a failed verify's rework stays the rework on every apply (#367, #372); a workers/ landing is evidence (#10);
//                a failed verify never closes the ticket in its own move, and #13 is reopened on its release (#13); a changed wait is said.
//   Chain r15:   a help request no role answers holds no call the machinery stopped: an apply refused at send for held files (#222, #51) or
//                one that found its draft stale (#379) is not counted and starts again (or is redrafted); the drain answers such requests left on
//                live; send.py in a PM task job knows its call's name, so its ticket's earlier call's claim never blocks it (#222).
//   Chain r12:   a failed verify the live release already met is answered by a test landed on main (#370, #372); send.py takes a rework
//                past a withdrawn release (#222), a stage main's list hasn't caught up with (#367) and a mirror edited in place (#13).
//   Critical now: a ticket entering Critical, whoever sets it, is taken by the PM and its first call starts on that move, within a minute,
//                even outside the proving set (#1200, the Founder's ruling on #1126 move 10376).
//   Publish r8b: a passing review recorded in a web request with no staff session (TaskCall::onRecord) publishes as the system, the
//                grant asPing gives a verdict's ping (#545's publish was refused "Sign in with your staff login first" at 01:42 UTC).
// Staging, before-and-after and publish are the site's Releases page (files, zips, Piece 3's look); here their effect on the ticket
// is what is driven: site_releases' state, as GaugeTasks::advanceOne reads it. Sync + byte-check is ReleaseWatch::check's own line.
// Run: php tools/batch-tests/e2e_chain_test.php <root>/app   (resets lv_main; MariaDB; DB_HOST, DB_DATABASE=lv_main, DB_USERNAME, DB_PASSWORD)
// The pre-send check runs it on every release that touches the pipeline (tools/page-audit/send.py, PIPELINE_FILES).
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); if (!is_dir($app . '/lib')) { fwrite(STDERR, "usage: php e2e_chain_test.php <root>/app\n"); exit(2); }
putenv('TV_TEST=1'); putenv('ANTHROPIC_API_KEY=test-key');
// #2423: nothing outside this machine is asked, and the machine's own settings don't change a result. A web request nobody stubbed meets a closed
// port (mail sockets and name lookups aren't covered); the tests started below use git without this machine's settings.
$outside = getenv('TV_OUTSIDE_PROXY') ?: 'http://127.0.0.1:9';   // chain_repeat_test.py listens on its own port here
if (!preg_match('#^http://127\.0\.0\.1:\d+$#D', $outside)) { fwrite(STDERR, "TV_OUTSIDE_PROXY must be http://127.0.0.1:<port>\n"); exit(2); }
foreach (['http_proxy', 'https_proxy', 'all_proxy', 'HTTP_PROXY', 'HTTPS_PROXY', 'ALL_PROXY'] as $k) putenv($k . '=' . $outside);
putenv('no_proxy='); putenv('NO_PROXY=');
foreach (array_keys(getenv()) as $k) if (str_starts_with($k, 'GIT_CONFIG_')) putenv($k);
putenv('GIT_CONFIG_GLOBAL=/dev/null'); putenv('GIT_CONFIG_NOSYSTEM=1');
require_once $app . '/lib/Database.php';
if (is_file($app . '/lib/BatchRun.php')) { require_once $app . '/lib/BatchRun.php'; if (property_exists('BatchRun', 'oldQueueOff')) BatchRun::$oldQueueOff = '';   // the old queue's batch flows stay checked (#2263, 2026-12-18: stopped on live by BatchRun::$oldQueueOff)
}
try { $pdo = Database::connection(); } catch (Throwable $x) {   // #2423: not a failed check; donewhen.py asks live's copy too
    if (preg_match('/SQLSTATE\[\w+\] \[\d+\]/', ($x->getPrevious() ?? $x)->getMessage(), $m)) fwrite(STDERR, $m[0] . "\n");   // the code alone (Database.php keeps the real error as the previous one): donewhen.py cannot_run() reads it when the test is named
    echo "cannot run: the test database didn't answer\n"; exit(3);
}
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('DROP DATABASE IF EXISTS lv_main'); $pdo->exec('CREATE DATABASE lv_main CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'); $pdo->exec('USE lv_main');
$pdo->exec("CREATE TABLE team_roster (id INT AUTO_INCREMENT PRIMARY KEY, slug VARCHAR(60))");
$pdo->exec("CREATE TABLE feature_switches (switch_key VARCHAR(60) PRIMARY KEY, state VARCHAR(10), share_pct INT DEFAULT 0, killed TINYINT DEFAULT 0, note VARCHAR(255), updated_by INT NULL, updated_at DATETIME)");
$pdo->exec("CREATE TABLE ai_batches (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, ticket INT UNSIGNED NOT NULL, name VARCHAR(120) NOT NULL DEFAULT '', jobs_path VARCHAR(255) NOT NULL DEFAULT '',
    jobs TEXT NULL, batch_id VARCHAR(80) NULL, status VARCHAR(20) NOT NULL DEFAULT 'sending', est_micros BIGINT NOT NULL DEFAULT 0, max_micros BIGINT NOT NULL DEFAULT 0, cost_micros BIGINT NULL,
    by_who VARCHAR(80) NOT NULL DEFAULT '', tries INT NOT NULL DEFAULT 0, next_at DATETIME NULL, error VARCHAR(500) NULL DEFAULT '', created_at DATETIME NOT NULL, done_at DATETIME NULL)");   // error NULL: finish() settles with error = NULL (#2032's batch lane runs it)
$pdo->exec("CREATE TABLE site_releases (id INT AUTO_INCREMENT PRIMARY KEY, zip_name VARCHAR(160) NOT NULL, state VARCHAR(20) NOT NULL, at DATETIME NULL)");
foreach (['ControlLog', 'GaugeTasks', 'QueueDispatch', 'QueueReview', 'QueueTruth', 'TaskCall', 'TeamRunner', 'DraftCheck', 'BatchRun', 'Switches', 'PmCommand'] as $c) require_once $app . '/lib/' . $c . '.php';
// #2423: what the chain reads from GitHub (DocsRepo) is this fixed copy, so the same files give the same result with or without a network: the
// decisions list came back in one run and not in the next, and release-send refused #2415 for it (move 21761). A file not listed here is "not on main".
$docsHas = ['decisions/index.md' => "| 0182 | [0182: The system runs the work](0182-the-system-runs-the-work-pm-in-full-command.md) | accepted | 0183 | 4 | 0 |  |\n"
        . "| 0183 | [0183: The operating model](0183-the-operating-model.md) | accepted | 0184 |  | 0 |  |\n",
    'decisions/0182-the-system-runs-the-work-pm-in-full-command.md' => "# 0182: The system runs the work\n", 'decisions/0183-the-operating-model.md' => "# 0183: The operating model\n"];
$docsCopy = function (string $m, string $url, $json) use ($docsHas) {
    // this repo's main only: a zip that asks another address finds nothing, as it would on live
    $path = preg_match('#^https://raw\.githubusercontent\.com/degraffics/traversence/main/(.+)$#D', $url, $x)
        || preg_match('#^https://api\.github\.com/repos/degraffics/traversence/contents/([^?]+)\?ref=main$#D', $url, $x) ? $x[1] : '';
    if ($m !== 'GET' || !isset($docsHas[$path])) return [404, ''];
    return [200, str_contains($url, '//api.github.com/') ? json_encode(['encoding' => 'base64', 'content' => base64_encode($docsHas[$path])]) : $docsHas[$path]];
};
require_once $app . '/lib/DocsRepo.php'; DocsRepo::$fake = $docsCopy; DocsRepo::forget(...array_keys($docsHas));
if (is_file($app . '/lib/BatchFeeder.php')) { require_once $app . '/lib/BatchFeeder.php'; if (property_exists('BatchFeeder', 'balance')) BatchFeeder::$balance = fn () => ['known' => false]; }   // it keeps its answer 60 s, so a slow run read it again and got another
GaugeTasks::ensure($pdo); QueueDispatch::ensure($pdo); QueueDispatch::ensureRecords($pdo); TeamRunner::ensure($pdo); QueueReview::ensure($pdo); QueueTruth::ensure($pdo); ControlLog::ensure($pdo);
foreach (['build_brief' => 'TEXT NULL', 'due_on' => 'DATE NULL'] as $col => $def)
    if (!$pdo->query("SHOW COLUMNS FROM control_gauge_tasks LIKE '$col'")->fetch()) $pdo->exec("ALTER TABLE control_gauge_tasks ADD COLUMN $col $def");

$steps = []; $fail = 0; $skipped = 0;
// $lacks (#2423): the tool the check needs and this machine hasn't, looked for before it is used, never read from a failure's words
$t = function (string $step, string $n, bool $ok, $got = null, string $lacks = '') use (&$steps, &$fail, &$skipped) {
    if ($lacks !== '') { $skipped++; echo "skip  [$step] $n — $lacks isn't on this machine\n"; return; }
    $steps[$step] = ($steps[$step] ?? true) && $ok; if (!$ok) $fail++;
    echo ($ok ? '  ok  ' : 'FAIL  ') . "[$step] $n" . (!$ok && $got !== null ? ' — ' . mb_substr(json_encode($got, JSON_UNESCAPED_UNICODE), 0, 400) : '') . "\n";
};
$has = function (string $cmd): bool { exec($cmd . ' >/dev/null 2>&1', $o, $rc); return $rc === 0; };
$noPytest = $has('python3 -c "import pytest"') ? '' : 'pytest'; $noPython = $has('python3 -c "import json"') ? '' : 'Python';
$noBrowser = !$has('node --version') ? 'Node' : ($has('cd ' . escapeshellarg(dirname(__DIR__) . '/page-audit') . ' && node --input-type=module -e ' . escapeshellarg("await import('playwright')")) ? '' : 'Playwright');
$sw = function (string $k, string $state) use ($pdo) { $pdo->prepare("REPLACE INTO feature_switches (switch_key, state, killed, updated_at) VALUES (?, ?, 0, UTC_TIMESTAMP())")->execute([$k, $state]); Switches::fresh($pdo, $k); };
$sw('pm_task_calls', 'on'); $sw('team_runner', 'on');
$pdo->exec('CREATE TABLE IF NOT EXISTS search_index_state (k VARCHAR(190) PRIMARY KEY, v VARCHAR(200), v_long MEDIUMTEXT NULL)');   // #1126: the usage hold (UsageMeter::hold)

$setFile = function (array $ids) { if (property_exists('QueueReview', 'setIds')) QueueReview::$setIds = $ids; };   // releases/proving-set.json as the test says (never the real file's)
$setFile([]);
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
$exports = []; if (property_exists('GaugeTasks', 'exportFn')) GaugeTasks::$exportFn = function (int $id, string $why) use (&$exports) { $exports[] = $id . ':' . $why; };   // #1136 r10: main's export asked on each move

// ---------------------------------------------------------------- the Work path
$sent = [];
$id = GaugeTasks::add($pdo, 'area:records', 'E2E chain ticket: set Foo::A to 2', 'the chain test', 'tools/batch-tests/e2e_chain_test.php', $pm, 1);
$pdo->prepare("UPDATE control_gauge_tasks SET owner = ? WHERE id = ?")->execute([$pm, $id]);
$r = $row($id);
$t('intake', 'a Work ticket is made at Planning', $r && (string) $r['ticket'] === 'work' && (string) $r['stage'] === 'planning', $r['stage'] ?? null);

$sc = $callOf($id, 'scope'); $why = $sc ? '' : 'no scope call at intake: ' . json_encode($kinds()) . ' / start: ' . TaskCall::start($pdo, $id, 'scope'); $sc = $sc ?: $callOf($id, 'scope');
$as = TaskCall::AS_PREFIX . (string) ($sc[0]['call'] ?? 'none') . ')';
$out = $mv(['session' => $as, 'id' => $id, 'goal' => 'Foo::A reads 2']) . ' | ' . $mv(['session' => $as, 'id' => $id, 'done_when' => 'foo_a-test passes (Foo::A is 2 on live, synced, byte-checked)'])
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
$t('landed', 'the apply\'s zip reaches releases/inbox on main, also when Actions may not open a PR', $rc === 0, implode("\n", array_slice($o, -3)), $noPytest);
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
// #1136 r13 (#708): the verify call waits for its release's byte check (R20: "live" only when synced and byte-checked), the event that starts it
$t('publish', 'Live: Implementation → Confirmation; its verify call waits for its sync\'s byte check (#708\'s read the mirror before its sync)', (string) $row($id)['stage'] === 'confirmation' && $callOf($id, 'verify') === [], [$row($id)['stage'], $kinds()]);

QueueDispatch::record($pdo, $id, 'system · ReleaseWatch', 'outcome', 'Release #901 synced and byte-checked by the site (https://github.com/degraffics/traverse-3way-sync/commit/abc): this task can close.', 'release');
GaugeTasks::advanceOne($pdo, $id);
$ver = $callOf($id, 'verify');
$t('sync + byte-check', 'the byte-check is on the ticket and starts its verify call; it is not Done before that call says so', PmCommand::byteChecked($pdo, $id) && $row($id)['cleared_at'] === null && count($ver) === 1, [$row($id)['done_how'] ?? null, $kinds()]);

$sent = [];
if ($ver) $end($id, $ver[0], 'failed', 'release #901 is Live and byte-checked, but the nightly full pass raised a trip');
GaugeTasks::advanceOne($pdo, $id);
// #1136 r11 (the CEO, 2026-12-12): a failed verify starts the rework, an apply call with what it found as its brief; before this it raised
// a help request that only a session's answer moved (#367, #370, #372 at 03:27-03:30 UTC: no call followed)
$rw = $callOf($id, 'apply'); $rwb = (string) ($rw[0]['brief'] ?? '');
$t('verify', 'a failed verify keeps it open (#367 closed on its byte-check alone) and starts its rework: back to Building, an apply call whose brief is what the verify found', $row($id)['cleared_at'] === null && (string) $row($id)['stage'] === 'building' && count($rw) === 1 && str_contains($rwb, 'nightly full pass raised a trip') && str_contains($rwb, 'failed verify'), [$row($id)['stage'], $kinds()]);
$t('verify', '… and no new verify call while the rework is built', TaskCall::start($pdo, $id, 'verify') !== '');
$zip2 = 'e2e-' . $id . '-rework.zip';
if ($rw) $end($id, $rw[0], 'done', $zip2 . ' sent; ' . $zip2 . ' is in main (abc1235)');
$mv(['session' => 'PM task call (apply)', 'id' => $id, 'release' => $zip2]);
$sent = [];
$pdo->prepare("INSERT INTO site_releases (zip_name, state, at) VALUES (?, 'live', UTC_TIMESTAMP())")->execute([$zip2]); GaugeTasks::advanceOne($pdo, $id);
QueueDispatch::record($pdo, $id, 'system · ReleaseWatch', 'outcome', 'Release #902 synced and byte-checked by the site (https://github.com/degraffics/traverse-3way-sync/commit/abd): this task can close.', 'release');
$why = ''; $ver2 = $callOf($id, 'verify');
if ($ver2) $end($id, $ver2[0], 'done', 'Foo::A is 2 on live');
GaugeTasks::advanceOne($pdo, $id);
$r = $row($id);
$t('Done', 'a passing verify call → Done, on its byte-check and its verify', count($ver2) === 1 && $r['cleared_at'] !== null && str_contains((string) $r['done_how'], 'verify call passed'), [$why, $r['stage'], $r['done_how'] ?? null, $kinds()]);
// #224 (2026-12-12): Done on live at 02:40 UTC, still Implementation in main's export (build-requests.json) at 02:48: the export was asked
// for hourly and on a ticket's offer only, never on a stage move or Done (R38)
$t('export r10', 'each stage move and the Done ask main\'s export of the queue at once (build-requests.json, gauge-requests.yml)', in_array($id . ':done', $exports, true) && in_array($id . ':moved to confirmation', $exports, true), $exports);

// ---------------------------------------------------------------- the tools-only path
$tid = GaugeTasks::add($pdo, 'area:records', 'E2E tools-only ticket', 'the chain test', 'tools/batch-tests/e2e_chain_test.php', $pm, 1);
$pdo->prepare("UPDATE control_gauge_tasks SET session = '', owner = ?, goal = 'g', done_when = 'x_py-test passes (x.py prints 1)', in_scope = 'tools/e2e/x.py', build_brief = 'Add tools/e2e/x.py.', stage = 'building' WHERE id = ?")->execute([$pm, $tid]);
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
foreach ([$prove, $a, $b, $c] as $x) $pdo->prepare("UPDATE control_gauge_tasks SET session = '', owner = ?, goal = 'g', done_when = 'foo_a-test passes', in_scope = 'app/lib/Foo.php', build_brief = 'Set A.' WHERE id = ?")->execute([$pm, $x]);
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

// ---------------------------------------------------------------- live r6: the proving set's file, the meta loop, a call that never started
$pdo->prepare("UPDATE control_gauge_tasks SET review_at = NULL, review_why = '' WHERE review_why LIKE 'Proving set (chain test)%'")->execute();   // the file alone is in force here
$p6 = GaugeTasks::add($pdo, 'area:records', 'E2E r6 proving ticket at Building (#222)', 'w', 's', $pm, 1);
$o6 = GaugeTasks::add($pdo, 'area:records', 'E2E r6 outside the set at Confirmation (#994)', 'w', 's', $pm, 1);
foreach ([$p6, $o6] as $x) $pdo->prepare("UPDATE control_gauge_tasks SET session = '', owner = ?, goal = 'g', done_when = 'foo_a-test passes', in_scope = 'app/lib/Foo.php', build_brief = 'Set A.', stage = 'building' WHERE id = ?")->execute([$pm, $x]);
$pdo->prepare("UPDATE control_gauge_tasks SET stage = 'confirmation', rel = 'r6-994.zip' WHERE id = ?")->execute([$o6]);
$setFile([$p6]);
$sent = []; $w = TaskCall::start($pdo, $o6, 'verify');
$t('live r6', 'a ticket outside releases/proving-set.json at Confirmation (exempt from the pause) gets no call sent (#1181: skipped jobs came back failed)', $callOf($o6, 'verify') === [] && str_contains($w, 'outside the proving set'), [$w, $kinds()]);
$t('live r6', 'the PM\'s stall step has no work on it (no Unstick ticket for a ticket outside the set)', !TeamRunner::applies($pdo, 'stall', $row($o6)) && method_exists('TeamRunner', 'inProvingSet') && TeamRunner::inProvingSet($pdo, $row($p6)));
$u6 = GaugeTasks::add($pdo, 'area:records', 'Unstick task #' . $o6 . ': E2E r6', 'Stalled', TeamRunner::PM_SOURCE . $o6 . ')', $pm, 0, '', 'work', $o6);
$c6 = GaugeTasks::add($pdo, 'area:records', 'Privacy and 0066 check for task #' . $p6 . ': E2E r6', 'w', 'the Privacy Guards (privacy check of task #' . $p6 . ')', $pm, 0, '', 'work', $p6);
$t('live r6', 'an Unstick ticket for it is born under review (#1174-#1186); a proving ticket\'s own child is not (#1171)', $row($u6)['review_at'] !== null && $row($c6)['review_at'] === null, [$row($u6)['review_at'], $row($c6)['review_at']]);
// a call sent while pm-task.yml was off: nothing came back, not even its start (rows as the site wrote them, 25 minutes ago; no hooks)
$ins = function (int $id, string $session, string $kind, string $body) use ($pdo) { $pdo->prepare("INSERT INTO control_ticket_sessions (task_id, at, session, role, kind, body) VALUES (?, UTC_TIMESTAMP() - INTERVAL 25 MINUTE, ?, 'project-manager', ?, ?)")->execute([$id, $session, $kind, $body]); };
$s6 = GaugeTasks::add($pdo, 'area:records', 'E2E r6 a running call (#224)', 'w', 's', $pm, 1);
$pdo->prepare("UPDATE control_gauge_tasks SET owner = ?, goal = 'g', done_when = 'foo_a-test passes', in_scope = 'app/lib/Foo.php', build_brief = 'Set A.', stage = 'building' WHERE id = ?")->execute([$pm, $s6]);
$setFile([$p6, $s6]);
$lost = $p6 . '-261211223502'; $as6 = TaskCall::AS_PREFIX . $lost . ')';
$run = $s6 . '-261212002003'; $asr = TaskCall::AS_PREFIX . $run . ')';
foreach ([[$p6, $as6, $lost], [$s6, $asr, $run]] as [$x, $xs, $xc]) {
    $pdo->prepare("UPDATE control_gauge_tasks SET session = ?, session_at = UTC_TIMESTAMP() - INTERVAL 25 MINUTE WHERE id = ?")->execute([$xs, $x]);
    $ins($x, $pm, 'decision', 'Called a task session (apply, call ' . $xc . '): repository_dispatch pm-task; limits 40 turns, 45 minutes, $7.50 (decisions/0182 §2).');
}
$ins($s6, $asr, 'start', 'start');   // this one ran: its start came back
$sent = []; $lines = QueueDispatch::lostCalls($pdo);
$t('live r6', 'a call that never started is lost at 20 minutes (not 105) and its apply starts again', count($callOf($p6, 'apply')) === 1 && (string) $row($p6)['session'] !== $as6, [$lines, $kinds(), $row($p6)['session']]);
$t('live r6', 'a call that recorded its start is not lost early', $callOf($s6, 'apply') === [] && (string) $row($s6)['session'] === $asr, [$lines, $row($s6)['session']]);
$setFile([]);

// ---------------------------------------------------------------- review r7: the held release's reviews are agents' calls (#1136 r7)
require_once $app . '/lib/Releases.php';
$pdo->exec('CREATE TABLE IF NOT EXISTS site_release_settings (k VARCHAR(40) NOT NULL PRIMARY KEY, v TEXT NOT NULL)');
foreach (['log' => 'MEDIUMTEXT NULL', 'files' => 'MEDIUMTEXT NULL'] as $col => $def) if (!$pdo->query("SHOW COLUMNS FROM site_releases LIKE '$col'")->fetch()) $pdo->exec("ALTER TABLE site_releases ADD COLUMN $col $def");
$has = fn (string $c, string $m) => method_exists($c, $m);
$rv = GaugeTasks::add($pdo, 'area:records', 'E2E r7 an agent build held for its reviews (#222, release #546)', 'w', 's', $pm, 1);
$setFile([$rv]);   // a proving ticket, as #222 is (releases/proving-set.json)
$pdo->prepare("UPDATE control_gauge_tasks SET review_at = NULL, review_why = '' WHERE id = ?")->execute([$rv]);
$zip7 = 'r7-' . $rv . '.zip';
$pdo->prepare("UPDATE control_gauge_tasks SET session = '', owner = ?, goal = 'g', done_when = 'foo_a-test passes', in_scope = 'app/lib/Foo.php', build_brief = 'Set A.', stage = 'implementation', rel = ? WHERE id = ?")->execute([$pm, $zip7, $rv]);
$pdo->prepare("INSERT INTO site_releases (zip_name, state, at) VALUES (?, 'staging', UTC_TIMESTAMP())")->execute([$zip7]); $rid7 = (int) $pdo->lastInsertId();
$pdo->prepare('REPLACE INTO site_release_settings (k, v) VALUES (?, ?), (?, ?)')->execute(['ticket:' . $rid7, (string) $rv, 'wqticket:' . $rid7, (string) $rv]);
$d7 = ['rid' => $rid7, 'ticket' => $rv, 'zip' => $zip7, 'area' => 'privacy', 'visitor' => ['/faq.php (guest, desktop)'], 'due' => ['design' => 'Design reviewer', 'exec' => 'CIO'], 'resend' => null];
$src = (string) @file_get_contents($app . '/lib/Releases.php');
$sent = []; $w7 = $has('TaskCall', 'onReviewHold') ? TaskCall::onReviewHold($pdo, $d7) : 'no TaskCall::onReviewHold';
$rc = $callOf($rv, 'release-review'); $brief = (string) ($rc[0]['brief'] ?? '');
$t('review r7', 'the hold is the event: Releases::agentHold starts the review calls (TaskCall::onReviewHold), and the agent\'s Tier 4 wait is held for them, not sent to a person', str_contains($src, 'TaskCall::onReviewHold') && str_contains($src, "str_starts_with(\$why4, 'Held: it ')"));
$t('review r7', 'one release-review call starts for the reviews due, acting as the Design reviewer and the named executive (CIO)', count($rc) === 1 && str_contains($brief, 'Design review of release #' . $rid7 . ': pass|changes') && str_contains($brief, 'Tier 4 review of release #' . $rid7 . ': pass|changes|tier 5') && str_contains($brief, '--role design-reviewer') && str_contains($brief, '--role "CIO"') && str_contains($brief, '1280') && str_contains($brief, '390'), [$w7, $kinds()]);
$sent = []; if ($has('TaskCall', 'onReviewHold')) TaskCall::onReviewHold($pdo, $d7);
$t('review r7', 'the hold seen again (the tick) starts no second call while it runs', $callOf($rv, 'release-review') === [], $kinds());
$as7 = TaskCall::AS_PREFIX . (string) ($rc[0]['call'] ?? 'none') . ')';
$mv(['session' => $as7, 'id' => $rv, 'record' => ['kind' => 'decision', 'role' => 'CIO', 'body' => 'Tier 4 review of release #' . $rid7 . ': pass — Prior Ruling Check: decisions/0012 kept']]);
$mv(['session' => $as7, 'id' => $rv, 'record' => ['kind' => 'decision', 'role' => 'design-reviewer', 'body' => 'Design review of release #' . $rid7 . ': changes — the FAQ entry names a button that does not exist; say only "a new password"']]);
$ar = Releases::agentReviews($pdo, $rid7, $rv, 'privacy', ['app/lib/Foo.php']);
$t('review r7', 'its records are exactly what agentGate reads: the CIO\'s pass counts, the Design reviewer\'s changes send it back', $ar['exec'] === true && str_contains((string) $ar['changes'], 'the Design reviewer asked for changes'), $ar);
// Releases::agentBack's effect, as on the site: withdrawn, the PM's record, the carry and the rework
$what7 = (string) $ar['changes'];
$pdo->prepare("UPDATE site_releases SET state = 'withdrawn' WHERE id = ?")->execute([$rid7]);
QueueDispatch::record($pdo, $rv, $pm, 'decision', 'Release #' . $rid7 . ' withdrawn: ' . $what7 . '. Back to the agent: a fixed build answers it (A7).', 'project-manager');
$sent = []; $w7 = $has('TaskCall', 'onReviewChanges') ? TaskCall::onReviewChanges($pdo, $rv, $rid7, $zip7, $what7, ['exec' => ['by' => $as7, 'role' => 'CIO', 'words' => 'Prior Ruling Check: decisions/0012 kept', 'at' => '']], ['app/lib/Foo.php']) : 'no TaskCall::onReviewChanges';
$t('review r7', 'while the review call runs, the rework waits for it (one call on a ticket at a time)', $callOf($rv, 'apply') === [], [$w7, $kinds()]);
if ($rc) $end($rv, $rc[0], 'done', 'Design: changes; CIO: pass');
$ra = $callOf($rv, 'apply'); $rb = (string) ($ra[0]['brief'] ?? '');
$t('review r7', '"changes" → the agent\'s rework: back to Building and an apply call whose brief is the changes asked, resent with "replaces"', count($ra) === 1 && (string) $row($rv)['stage'] === 'building' && str_contains($rb, 'button that does not exist') && str_contains($rb, '"replaces": ["' . $zip7 . '"]'), [$w7, $kinds(), $row($rv)['stage'], TaskCall::start($pdo, $rv, 'apply')]);
if ($ra) $end($rv, $ra[0], 'done', 'resent');
$zip8 = 'r7b-' . $rv . '.zip';
$pdo->prepare("INSERT INTO site_releases (zip_name, state, at) VALUES (?, 'staging', UTC_TIMESTAMP())")->execute([$zip8]); $rid8 = (int) $pdo->lastInsertId();
$pdo->prepare('REPLACE INTO site_release_settings (k, v) VALUES (?, ?), (?, ?)')->execute(['ticket:' . $rid8, (string) $rv, 'wqticket:' . $rid8, (string) $rv]);
$ar8 = Releases::agentReviews($pdo, $rid8, $rv, 'privacy', ['app/lib/Foo.php']);
$c8 = $has('Releases', 'carried') ? Releases::carried($pdo, $rid8, ['app/lib/Foo.php']) : null;
$t('review r7', 'the resend carries the CIO\'s pass (same ticket, no new file): only the Design review is due again', $ar8['exec'] === true && $ar8['design'] === false && $c8 !== null && (int) $c8['rid'] === $rid7, [$ar8, $c8]);
$sent = []; $d8 = ['rid' => $rid8, 'ticket' => $rv, 'zip' => $zip8, 'area' => 'privacy', 'visitor' => ['/faq.php (guest, desktop)'], 'due' => ['design' => 'Design reviewer'], 'resend' => ['rid' => $rid7, 'zip' => $zip7, 'asked' => $what7]];
$pdo->prepare("UPDATE control_gauge_tasks SET session = '' WHERE id = ?")->execute([$rv]);
$w8 = $has('TaskCall', 'onReviewHold') ? TaskCall::onReviewHold($pdo, $d8) : 'no TaskCall::onReviewHold'; $r8 = $callOf($rv, 'release-review'); $b8 = (string) ($r8[0]['brief'] ?? '');
$t('review r7', 'its review call reviews only what was asked (#534\'s resend fast path): the Design reviewer alone, against the earlier zip', count($r8) === 1 && str_contains($b8, 'Review only that') && str_contains($b8, 'Design review of release #' . $rid8) && !str_contains($b8, 'Tier 4 review of release #' . $rid8), [$w8, $kinds()]);
$as8 = TaskCall::AS_PREFIX . (string) ($r8[0]['call'] ?? 'none') . ')';
$mv(['session' => $as8, 'id' => $rv, 'record' => ['kind' => 'decision', 'role' => 'design-reviewer', 'body' => 'Design review of release #' . $rid8 . ': pass — the FAQ entry now says only what the page does']]);
$ar8 = Releases::agentReviews($pdo, $rid8, $rv, 'privacy', ['app/lib/Foo.php']);
$t('review r7', 'both reviews pass on the resend: nothing holds it (it publishes by itself)', $ar8['design'] === true && $ar8['exec'] === true && $ar8['changes'] === '', $ar8);
if ($r8) $end($rv, $r8[0], 'done', 'Design: pass');
$mv(['session' => $as8, 'id' => $rv, 'record' => ['kind' => 'decision', 'role' => 'CIO', 'body' => 'Tier 4 review of release #' . ($rid8 + 50) . ': tier 5 — it sets a new retention rule no decision states']]);
$ar9 = Releases::agentReviews($pdo, $rid8 + 50, $rv, 'privacy', ['app/lib/Foo.php', 'app/lib/New.php']);
$t('review r7', '"tier 5" is never decided by the call: held for the Founder\'s ruling (the CEO\'s Decision Brief), no pass', $ar9['exec'] === false && (string) ($ar9['ruling'] ?? '') !== '', $ar9);
$asks = fn (string $w) => $has('Releases', 'agentWaitAsksFounder') ? Releases::agentWaitAsksFounder($w) : true;   // live: every such wait went to sendForReview (an email)
$t4w = 'task #' . $rv . '\'s build: Held: it touches privacy, so it waits for the CIO\'s Tier 4 review and Prior Ruling Check (decisions/0180 §4), recorded on ticket #' . $rv;
$t5w = 'task #' . $rv . '\'s build: the CIO\'s Tier 4 review found it needs a Founder ruling (Tier 5): a Decision Brief in the Work queue.';
$t('review r7', 'a Design or Tier 4 hold notifies no one (#546 emailed Jason at 00:34 UTC for a CIO review); only a Tier 5 hold goes to the Founder', !$asks($t4w) && !$asks(Releases::AGENT_HOLD . ' ' . $t4w) && !$asks('task #1\'s build hasn\'t been passed by the release check') && $asks($t5w) && str_contains($src, 'if (!self::agentWaitAsksFounder($why))'));
// ---------------------------------------------------------------- review r8: the executive's record counts under its slug (#1136 r8)
// #545 (#224): its Design and Tier 4 reviews were recorded at 01:05 UTC on 2026-12-12 (moves 10039, 10040), the COO's with role "coo",
// but agentReviews matched the role against "Chief Operating Officer" (the roster's name) only, so #545 sat held on staging.
$is = fn (string $w, string $s, string $r) => $has('Releases', 'reviewerIs') ? Releases::reviewerIs($w, $s, $r) : stripos($s . ' ' . $r, $w) !== false;   // live: the name only
$t('review r8', 'the named executive\'s record counts under its name, slug or initials ("coo" for the Chief Operating Officer), never another role\'s', $is('Chief Operating Officer', 'Session (session_01CXLi5i9BvotZMgLbweXvpN)', 'coo') && $is('CTO', 's', 'chief-technology-officer') && $is('CIO', 's', 'CIO') && !$is('COO', 's', 'cto') && !$is('Chief Operating Officer', 's', 'design-reviewer'));
$zip9 = 'r8-' . $rv . '.zip';
$pdo->prepare("INSERT INTO site_releases (zip_name, state, at) VALUES (?, 'staging', UTC_TIMESTAMP())")->execute([$zip9]); $rid9 = (int) $pdo->lastInsertId();
$pdo->prepare('REPLACE INTO site_release_settings (k, v) VALUES (?, ?), (?, ?)')->execute(['ticket:' . $rid9, (string) $rv, 'wqticket:' . $rid9, (string) $rv]);
$sess = 'Session (session_01CXLi5i9BvotZMgLbweXvpN)';
$mv(['session' => $sess, 'id' => $rv, 'record' => ['kind' => 'decision', 'role' => 'design-reviewer', 'body' => 'Design review of release #' . $rid9 . ': pass — no visitor-facing change beyond the staff block\'s POST form']]);
$mv(['session' => $sess, 'id' => $rv, 'record' => ['kind' => 'decision', 'role' => 'accounting-manager', 'body' => 'Tier 4 review of release #' . $rid9 . ': pass — Prior Ruling Check: decisions/0178 kept']]);
$ar10 = Releases::agentReviews($pdo, $rid9, $rv, 'bookkeeper', ['app/lib/Foo.php']);
$t('review r8', '#545\'s case: both reviews recorded, the executive\'s under its slug ("accounting-manager" for the Accounting Manager): nothing holds it', $ar10['design'] === true && $ar10['exec'] === true && $ar10['changes'] === '', $ar10);
// ---------------------------------------------------------------- publish r8b: the review event publishes as the system (#1136 r8b)
// #545: both reviews in, agentReviewed ran from TaskCall::onRecord in a web request with no staff session, and publish() refused it at
// 01:42 UTC ("Sign in with your staff login first"), clearing its hold. A web request with no session is a grant of nothing here.
$setGrant = Closure::bind(function ($g) { self::$grant = $g; }, null, Releases::class);
$getGrant = Closure::bind(function () { return self::$grant; }, null, Releases::class);
$setGrant([]);   // a web request with no staff session: no release permission
$inside = $has('Releases', 'asSystem') ? Releases::asSystem(fn () => Releases::can('releases.publish')[0]) : Releases::can('releases.publish')[0];
$after = $getGrant();
$setGrant(['releases.schedule']);   // a staging-bar call's own grant is kept, not cleared or widened after
$kept = $has('Releases', 'asSystem') ? (Releases::asSystem(fn () => Releases::can('releases.publish')[0]) && $getGrant() === ['releases.schedule']) : false;
$setGrant(null);
$t('publish r8b', 'a review recorded in a request with no staff session publishes as the system (releases.publish), and the grant it found is put back', $inside === true && $after === [] && $kept, [$inside, $after]);
$t('publish r8b', 'Releases::agentReviewed decides and publishes inside asSystem', (bool) preg_match('/function agentReviewed\(.*?return self::asSystem\(function \(\).*?self::autoPublish\(\$pdo, \$rid, 0, false\).*?\}\);/s', $src));
// ---------------------------------------------------------------- chain r11: the live stall of 02:40-04:14 UTC, 2026-12-12 (#1136 r11)
// Read on live (live-read rows, 04:18-04:30 UTC): the ten proving tickets at Building got no call. #373, #374 and #379 were still paused
// by the proving set's review of 2026-12-11 (its words name 10 tickets) though releases/proving-set.json names them; #10, #13, #698 and
// #708 were refused "the draft's check was questions/redraft, not a pass" though each carries a build brief; #51's brief "already had
// its apply call" (its release #548 was withdrawn and it came back to Building). Failed verifies raised a help request and no rework;
// #546's Design "changes" was never read (its after look changed no visitor view, so agentGate said "publish alone").
$mk = function (string $what, string $stage = 'building') use ($pdo, $pm) {
    $x = GaugeTasks::add($pdo, 'area:records', $what, 'w', 's', $pm, 1);
    $pdo->prepare("UPDATE control_gauge_tasks SET session = '', owner = 'system · System Architect', goal = 'g', done_when = 'foo_a-test passes (Foo::A is 2 on live)', in_scope = 'app/lib/Foo.php', build_brief = 'Set Foo::A to 2 in app/lib/Foo.php.', stage = ?, review_at = NULL, review_why = '' WHERE id = ?")->execute([$stage, $x]);
    QueueDispatch::record($pdo, $x, $pm, 'decision', DraftCheck::PLAN . 'app/lib/Foo.php', 'project-manager');
    return $x;
};
$pw = 'Proving set (Jason, 2026-12-11): agents work only the 10 proving tickets (#10, #47, #51, #222, #224, #237, #367, #698, #708, #13) until they reach Done on live; this ticket waits. Undo: unreview.';
// (a) #373: in the file, still under the set's review
$a1 = $mk('E2E r11 #373: a proving ticket the set\'s old review still pauses');
$a2 = $mk('E2E r11 #10: a draft its check sent back, and a build brief');
$a3 = $mk('E2E r11 #51: its release withdrawn, back to Building');
$a4 = $mk('E2E r11 #367: a failed verify waits on its help request');
$setFile([$a1, $a2, $a3, $a4]);
$pdo->prepare('UPDATE control_gauge_tasks SET review_at = UTC_TIMESTAMP() - INTERVAL 8 HOUR, review_why = ?, offered_at = UTC_TIMESTAMP() - INTERVAL 8 HOUR WHERE id = ?')->execute([$pw, $a1]);
// the set's own review move of 2026-12-11 left #373 running for its exemption ("not paused: …"): deferredByProving read it and paused it
// again 4 seconds after r11 lifted it (05:05:02 → 05:05:06 UTC, 2026-12-12)
$pdo->exec("CREATE TABLE IF NOT EXISTS control_gauge_task_git (n INT UNSIGNED NOT NULL PRIMARY KEY, at DATETIME NOT NULL, task_id INT UNSIGNED NULL, session VARCHAR(80) NOT NULL DEFAULT '', result VARCHAR(400) NOT NULL DEFAULT '') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$pdo->prepare("INSERT INTO control_gauge_task_git (n, at, task_id, session, result) VALUES (?, UTC_TIMESTAMP(), ?, 'CEO (session_x)', 'not paused: a release in flight')")->execute([900000 + $a1, $a1]);
$a0 = $mk('E2E r11: a ticket outside the set, still paused by its review (the set stays in force)');
$pdo->prepare('UPDATE control_gauge_tasks SET review_at = UTC_TIMESTAMP() - INTERVAL 8 HOUR, review_why = ? WHERE id = ?')->execute([$pw, $a0]);
// (b) #10: a site draft whose check was questions
QueueDispatch::record($pdo, $a2, 'Batch (site)', 'result', 'Batch msgbatch_r11 ended: research/ai-results/site-draft-' . $a2 . '.md (1 answer)', 'batch');
QueueDispatch::record($pdo, $a2, $pm, 'decision', DraftCheck::PREFIX . 'questions — It asks 1 question(s): which file holds A?', 'project-manager');
// (c) #51: one brief apply done (its release sent, then withdrawn), and the ticket back at Building after it
QueueDispatch::record($pdo, $a3, $pm, 'decision', 'Called a task session (apply, call ' . $a3 . '-261212005325): repository_dispatch pm-task; limits 40 turns, 30 minutes, $2.00 (decisions/0182 §2).', 'project-manager');
QueueDispatch::record($pdo, $a3, TaskCall::AS_PREFIX . $a3 . '-261212005325)', 'outcome', 'Task call ' . $a3 . '-261212005325: done · access-cron-51.zip sent', 'PM task call');
$pdo->prepare("UPDATE control_ticket_sessions SET at = UTC_TIMESTAMP() - INTERVAL 3 HOUR WHERE task_id = ?")->execute([$a3]);
$pdo->prepare("UPDATE control_gauge_tasks SET stage_at = UTC_TIMESTAMP() - INTERVAL 2 HOUR WHERE id = ?")->execute([$a3]);
// (d) #367: at Confirmation, its verify failed (not the machinery's), its help request open and unanswered
$pdo->prepare("UPDATE control_gauge_tasks SET stage = 'confirmation', stage_at = UTC_TIMESTAMP(), rel = 'fix-367-collation.zip' WHERE id = ?")->execute([$a4]);
$pdo->prepare("INSERT INTO site_releases (zip_name, state, at) VALUES ('fix-367-collation.zip', 'live', UTC_TIMESTAMP())")->execute();
$vc = $a4 . '-261212032226'; $vas = TaskCall::AS_PREFIX . $vc . ')';
QueueDispatch::record($pdo, $a4, $pm, 'decision', 'Called a task session (verify, call ' . $vc . '): repository_dispatch pm-task; limits 30 turns, 20 minutes, $1.00 (decisions/0182 §2).', 'project-manager');
QueueDispatch::record($pdo, $a4, 'system · ReleaseWatch', 'outcome', 'Release #469 synced and byte-checked by the site (https://github.com/degraffics/traverse-3way-sync/commit/abe): this task can close.', 'release');
QueueDispatch::incident($pdo, $a4, TaskCall::RULE, $vas, 'its check failed or it gave no verdict: release 469 is live, but the Dec 11 nightly pass still tripped', '', 'not retried; the Project Manager\'s help request raised');
$pdo->prepare("INSERT INTO control_ticket_sessions (task_id, session, kind, body, role, at) VALUES (?, ?, 'outcome', ?, 'PM task call', UTC_TIMESTAMP())")->execute([$a4, $vas, 'Task call ' . $vc . ': failed · release 469 is live, but the Dec 11 nightly pass still tripped "run never finished" and alarm 2061 hasn\'t cleared. (cost $0.13)']);
$pdo->prepare("INSERT INTO control_ticket_sessions (task_id, session, kind, body, role, at) VALUES (?, ?, 'question', ?, 'project-manager', UTC_TIMESTAMP())")->execute([$a4, $pm, TaskCall::helpWords(1, $vc, 'failed')]);
$sent = []; $dr = QueueDispatch::drain($pdo);
$c1 = $callOf($a1, 'apply'); $c2 = $callOf($a2, 'apply'); $c3 = $callOf($a3, 'apply'); $c4 = $callOf($a4, 'apply');
$t('chain r11', '#373: a ticket releases/proving-set.json names is out of the set\'s old review, and the drain starts its apply', count($c1) === 1 && $row($a1)['review_at'] === null, [$dr, $kinds(), TaskCall::start($pdo, $a1, 'apply')]);
$t('chain r11', '… and is never paused again by the set\'s deferred review (a "not paused: …" move of the set): #373 re-paused 4 seconds after its lift', QueueReview::held($pdo, $row($a1)) === '' && $row($a1)['review_at'] === null, $row($a1)['review_why'] ?? null);
$t('chain r11', '#10: a draft its check sent back (questions) is set aside for the build brief: the apply starts from the brief', count($c2) === 1 && str_contains((string) ($c2[0]['brief'] ?? ''), 'Set Foo::A to 2') && !str_contains((string) ($c2[0]['brief'] ?? ''), 'apply_draft.py'), [$dr, TaskCall::start($pdo, $a2, 'apply')]);
$t('chain r11', '#51: back at Building after its release was withdrawn, its brief gets a new apply call', count($c3) === 1, [$dr, TaskCall::start($pdo, $a3, 'apply')]);
$b4 = (string) ($c4[0]['brief'] ?? '');
$t('chain r11', '#367: a failed verify waiting on its help request becomes its rework: back to Building, an apply call with what the verify found', count($c4) === 1 && (string) $row($a4)['stage'] === 'building' && str_contains($b4, 'alarm 2061') && str_contains($b4, 'failed verify'), [$dr, $row($a4)['stage'], $kinds()]);
$t('chain r11', '… its help request is answered by the rework, and the drain seen again starts no second call', (function () use ($pdo, $a4, &$sent, $callOf) { $sent = []; QueueDispatch::drain($pdo); $st = $pdo->prepare("SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = ? AND kind = 'question' AND answered_at IS NULL AND body LIKE 'Help request:%'"); $st->execute([$a4]); return (int) $st->fetchColumn() === 0 && $callOf($a4, 'apply') === []; })());
// (e) #546 (#222): its Design reviewer asked for changes; its after look changed no visitor view; the tick looks at it (no hold of its own)
$a5 = $mk('E2E r11 #222: an agent release whose Design review asked for changes');
$setFile([$a5]);
$z5 = 'email-revert-' . $a5 . '.zip';
$pdo->prepare("UPDATE control_gauge_tasks SET stage = 'implementation', rel = ? WHERE id = ?")->execute([$z5, $a5]);
$pdo->exec('RENAME TABLE site_releases TO site_releases_e2e'); Closure::bind(function () { self::$made = false; }, null, Releases::class)(); Releases::ensure($pdo);   // the site's own table (Releases::ensure)
$pdo->prepare("INSERT INTO site_releases (zip_name, state, created_at, updated_at) VALUES (?, 'staged', UTC_TIMESTAMP(), UTC_TIMESTAMP())")->execute([$z5]); $rid5 = (int) $pdo->lastInsertId();
$chk = json_encode(['ok' => true, 'where' => 'staging', 'items' => [['PHP files parse', true, '1 checked'], ['Release check (before and after)', true, '57 views']]]);
$pdo->prepare("UPDATE site_releases SET checks = ?, checks_ok = 1, files = ? WHERE id = ?")->execute([$chk, json_encode(['app/lib/Foo.php' => ['hash' => 'x', 'size' => 1]]), $rid5]);
$pdo->prepare('REPLACE INTO site_release_settings (k, v) VALUES (?, ?), (?, ?), (?, ?)')->execute(['ticket:' . $rid5, (string) $a5, 'wqticket:' . $rid5, (string) $a5, 'visitor:' . $rid5, '[]']);
$mv(['session' => 'Session (session_01CXLi5i9BvotZMgLbweXvpN)', 'id' => $a5, 'record' => ['kind' => 'decision', 'role' => 'design-reviewer', 'body' => 'Design review of release #' . $rid5 . ': changes — the new FAQ entry names a \'This wasn\'t me\' button that does not exist; say only \'a new password\'.']]);
$sent = []; $tk5 = []; try { $tk5 = Releases::tick($pdo); } catch (Throwable $x) { $tk5 = ['tick: ' . $x->getMessage()]; }
$r5 = Releases::get($pdo, $rid5); $c5 = $callOf($a5, 'apply'); $b5 = (string) ($c5[0]['brief'] ?? '');
$t('chain r11', '#546: the Design reviewer\'s "changes" sends it back though its after look changed no visitor view: withdrawn, and #222\'s rework apply starts with the changes as its brief', (string) ($r5['state'] ?? '') === 'withdrawn' && count($c5) === 1 && str_contains($b5, 'This wasn\'t me') && (string) $row($a5)['stage'] === 'building', [$r5['state'] ?? null, $row($a5)['stage'], $kinds(), array_slice($tk5, 0, 4)]);
$setFile([]);

// ---------------------------------------------------------------- chain r12: the failed calls after r11 (#1136 r12, 2026-12-12 04:43-04:57 UTC)
// #370 and #372: their verify found parts "not shown" while the live release was already right; the rework apply had no way to answer with
// evidence (no zip, a test only), so it failed. Now: the brief says how, every apply of that rework carries it, and a landed test sends
// the ticket back to Confirmation on its live release with a verify call that runs it. #13: the brief says never to edit the mirror in place.
// #222, #367 and #13's send.py refusals are tools/page-audit/test_r12_sends.py (run here).
$a6 = $mk('E2E r12 #370: a failed verify on evidence it could not see, the live release already right');
$setFile([$a6]); $z6 = 't370-queue-groups-' . $a6 . '.zip';
$pdo->prepare("UPDATE control_gauge_tasks SET stage = 'confirmation', stage_at = UTC_TIMESTAMP() - INTERVAL 1 HOUR, rel = ? WHERE id = ?")->execute([$z6, $a6]);
$pdo->prepare("INSERT INTO site_releases (zip_name, state, created_at, updated_at) VALUES (?, 'live', UTC_TIMESTAMP(), UTC_TIMESTAMP())")->execute([$z6]);
QueueDispatch::record($pdo, $a6, 'system · ReleaseWatch', 'outcome', 'Release #506 synced and byte-checked by the site (https://github.com/degraffics/traverse-3way-sync/commit/abe): this task can close.', 'release');
$vc6 = $a6 . '-' . gmdate('ymdHis');   // #1136 r13: started after its byte check, as 370-261212032510 was
QueueDispatch::record($pdo, $a6, $pm, 'decision', 'Called a task session (verify, call ' . $vc6 . '): repository_dispatch pm-task; limits 30 turns, 20 minutes, $1.00 (decisions/0182 §2).', 'project-manager');
$pdo->prepare('UPDATE control_gauge_tasks SET session = ? WHERE id = ?')->execute([TaskCall::AS_PREFIX . $vc6 . ')', $a6]);
$sent = []; $end($a6, ['call' => $vc6], 'failed', 'release #506 is Live and byte-checked; the Done group and phase counts on the live page are not shown by this read. (cost $0.14)');
$c6 = $callOf($a6, 'apply'); $b6 = (string) ($c6[0]['brief'] ?? ''); $ac6 = (string) ($c6[0]['call'] ?? '');
$t('chain r12', '#370: the rework brief says how to answer a verify the live release already meets: a test on the call\'s own branch, no zip', count($c6) === 1 && str_contains($b6, 'evidence: <the test') && str_contains($b6, 'git checkout -b pm-task-' . $ac6), [$kinds(), mb_substr($b6, 0, 200)]);
$t('chain r12', '#13: an apply brief says never to edit the live mirror in place', str_contains($b6, 'Never edit a file in traverse-3way-sync/'));
// the call fails (as 370-261212044503 did): a second apply on the same rework still carries what the verify found
$end($a6, $c6[0] ?? [], 'failed', 'the live mirror already holds the code, so no zip was sent');
$sent = []; $mv(['session' => 'Session (session_r12)', 'id' => $a6, 'record' => ['kind' => 'result', 'role' => 'session', 'body' => TaskCall::DONE . ': the evidence path is in the brief (#1136 r12)']]);
$why6 = $callOf($a6, 'apply') ? '' : TaskCall::onReady($pdo, $row($a6)); $c6b = $callOf($a6, 'apply'); $b6b = (string) ($c6b[0]['brief'] ?? '');
$t('chain r12', '#372: the next apply of the same rework is still the rework (what the verify found, and the evidence path)', count($c6b) === 1 && str_contains($b6b, 'phase counts on the live page') && str_contains($b6b, 'evidence: <the test'), [$why6, $kinds()]);
// it lands its test on main (land.py --from-call, outcome.py: "landed on main with no site release (<sha>)")
$sha6 = str_repeat('ab12', 10); $om = DraftCheck::$onMain; DraftCheck::$onMain = fn (string $s) => $s === $sha6;
$sent = []; $end($a6, $c6b[0] ?? [], 'done', 'evidence: tools/queue-table-tests/groups.php · landed on main with no site release (' . $sha6 . ')');
DraftCheck::$onMain = $om; $r6 = $row($a6); $v6 = $callOf($a6, 'verify'); $vb6 = (string) ($v6[0]['brief'] ?? '');
$t('chain r12', '… a landed test is the live release\'s evidence: back to Confirmation on its release, and a verify call that runs the test', (string) $r6['stage'] === 'confirmation' && (string) $r6['rel'] === $z6 && count($v6) === 1 && str_contains($vb6, 'git show --stat ' . $sha6), [$r6['stage'], $r6['rel'], $kinds()]);
exec('cd ' . escapeshellarg(dirname(__DIR__) . '/page-audit') . ' && python3 -m pytest -q test_r12_sends.py 2>&1', $o12, $rc12);
$t('chain r12', '#222, #367, #13, #708, #698: send.py takes the rework past a withdrawn release and its own earlier call, a lagging stage, a mirror edited in place, a chain check failing on the live copy too, an abandoned branch', $rc12 === 0, implode("\n", array_slice($o12, -4)), $noPytest);
$setFile([]);

// ---------------------------------------------------------------- chain r13: the proving tickets held after r12 (#1136 r13, 2026-12-12 05:38-05:45 UTC)
// #708: release #558 went Live 05:41:02 and its verify call 708-261212054110 started at once, read the mirror before the sync that carried it
// and failed, so its rework began though the release was right. #13: release #557 went Live 05:37 and verify 13-261212053858 read "every
// hourly job runs each hour" 5 minutes later, before any hourly run could show it, and failed. A verify now starts on the event that makes
// its Done when visible (the byte check; the recurring run's due time), and one that ran before is no failure. #698: release #559 withdrew
// itself on its staging checks at 05:38 and nothing started #698's rework: it starts at once now, with what the checks found as its brief.
$a7 = $mk('E2E r13 #708: a release Live before its sync is byte-checked', 'implementation');
$a8 = $mk('E2E r13 #13: spread the hourly jobs', 'implementation');
$a9 = $mk('E2E r13 #698: the gauges with their age', 'implementation');
$setFile([$a7, $a8, $a9]);
$byte = fn (int $x, int $rid) => QueueDispatch::record($pdo, $x, 'system · ReleaseWatch', 'outcome', 'Release #' . $rid . ' synced and byte-checked by the site (https://github.com/degraffics/traverse-3way-sync/commit/abe): this task can close.', 'release');
$helpOpen = function (int $x) use ($pdo) { $st = $pdo->prepare("SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = ? AND kind = 'question' AND answered_at IS NULL AND body LIKE 'Help request:%'"); $st->execute([$x]); return (int) $st->fetchColumn(); };
// (a) #708
$z7 = 'delivery-live-' . $a7 . '.zip';
$pdo->prepare("UPDATE control_gauge_tasks SET rel = ? WHERE id = ?")->execute([$z7, $a7]);
$pdo->prepare("INSERT INTO site_releases (zip_name, state, created_at, updated_at, live_at) VALUES (?, 'live', UTC_TIMESTAMP(), UTC_TIMESTAMP(), UTC_TIMESTAMP())")->execute([$z7]);
$sent = []; GaugeTasks::advanceOne($pdo, $a7);
$t('chain r13', '#708: Live, its sync not byte-checked yet: Confirmation and no verify call (it would read the mirror before the sync carried the release)', (string) $row($a7)['stage'] === 'confirmation' && $callOf($a7, 'verify') === [], [$row($a7)['stage'], $kinds()]);
// the verify as it ran on live: started before the byte check, failed on the stale mirror
$vc7 = $a7 . '-' . gmdate('ymdHis', time() - 300); $pdo->prepare('UPDATE control_gauge_tasks SET session = ? WHERE id = ?')->execute([TaskCall::AS_PREFIX . $vc7 . ')', $a7]);
QueueDispatch::record($pdo, $a7, $pm, 'decision', 'Called a task session (verify, call ' . $vc7 . '): repository_dispatch pm-task; limits 30 turns, 20 minutes, $1.00 (decisions/0182 §2).', 'project-manager');
$byte($a7, 558);
$sent = []; $end($a7, ['call' => $vc7], 'failed', 'the mirror\'s ReleaseWatch.php still hashes to the old live_was sha, and deliveries/delivery-live-708.json reads pending. (cost $0.30)');
$t('chain r13', '#708: a verify that started before the byte check is no failure: it stays at Confirmation, no rework, no help request, nothing counted, and a new verify call starts on the byte-checked release', (string) $row($a7)['stage'] === 'confirmation' && $callOf($a7, 'apply') === [] && count($callOf($a7, 'verify')) === 1 && $helpOpen($a7) === 0 && TaskCall::failures($pdo, $a7) === 0, [$row($a7)['stage'], $kinds(), TaskCall::failures($pdo, $a7)]);
// (b) #13
$z8 = 'spread-hourly-' . $a8 . '.zip';
$pdo->prepare("UPDATE control_gauge_tasks SET rel = ?, done_when = ? WHERE id = ?")->execute([$z8, 'Every hourly job runs each hour, no more than 3 jobs on one minute', $a8]);
$pdo->prepare("INSERT INTO site_releases (zip_name, state, created_at, updated_at, live_at) VALUES (?, 'live', UTC_TIMESTAMP(), UTC_TIMESTAMP(), UTC_TIMESTAMP())")->execute([$z8]);
$sent = []; GaugeTasks::advanceOne($pdo, $a8); $byte($a8, 557); GaugeTasks::advanceOne($pdo, $a8);
$t('chain r13', '#13: Live and byte-checked, its Done when names an hourly run: no verify call until that run is due after Live, and the wait is said on the ticket', (string) $row($a8)['stage'] === 'confirmation' && $callOf($a8, 'verify') === [] && TaskCall::setting($pdo, 'verifyat:' . $a8) !== null, [$row($a8)['stage'], $kinds()]);
$vc8 = $a8 . '-' . gmdate('ymdHis'); $pdo->prepare('UPDATE control_gauge_tasks SET session = ? WHERE id = ?')->execute([TaskCall::AS_PREFIX . $vc8 . ')', $a8]);
QueueDispatch::record($pdo, $a8, $pm, 'decision', 'Called a task session (verify, call ' . $vc8 . '): repository_dispatch pm-task; limits 30 turns, 20 minutes, $1.00 (decisions/0182 §2).', 'project-manager');
$sent = []; $end($a8, ['call' => $vc8], 'failed', 'spread is live, but six hourly jobs show a last run 8-12 hours ago, so "every hourly job runs each hour" isn\'t shown. (cost $0.17)');
$t('chain r13', '#13: a verify 5 minutes after Live on "each hour" is no failure: no rework, no help request, and still no verify before the run is due', (string) $row($a8)['stage'] === 'confirmation' && $callOf($a8, 'apply') === [] && $callOf($a8, 'verify') === [] && $helpOpen($a8) === 0, [$row($a8)['stage'], $kinds()]);
$pdo->prepare("UPDATE site_releases SET live_at = UTC_TIMESTAMP() - INTERVAL 2 HOUR WHERE zip_name = ?")->execute([$z8]);
$pdo->prepare("UPDATE site_release_settings SET v = ? WHERE k = ?")->execute([(string) (time() - 60), 'verifyat:' . $a8]);
$sent = []; $dr8 = QueueDispatch::drain($pdo);
$t('chain r13', '#13: once the hourly run is due, the drain starts its verify call (the run\'s due time is the event)', count($callOf($a8, 'verify')) === 1 && TaskCall::setting($pdo, 'verifyat:' . $a8) === null, [$dr8, $kinds()]);
// (c) #698: its release withdraws itself on its staging checks
$z9 = 'gauges-last-good-' . $a9 . '.zip'; $f9 = 'Release check (before and after): 13 problems: Done when: what the ticket asked for: The Control Board shows the gauges with their age: "Each gauge" isn\'t on the page (new, /admin/control, phone)';
$pdo->prepare("UPDATE control_gauge_tasks SET rel = ? WHERE id = ?")->execute([$z9, $a9]);
$pdo->prepare("INSERT INTO site_releases (zip_name, state, created_at, updated_at) VALUES (?, 'staged', UTC_TIMESTAMP(), UTC_TIMESTAMP())")->execute([$z9]); $rid9 = (int) $pdo->lastInsertId();
$pdo->prepare("UPDATE site_releases SET checks = ?, checks_ok = 0, files = ?, log = ? WHERE id = ?")->execute([json_encode(['ok' => false, 'where' => 'staging', 'items' => [['PHP files parse', true, '2 checked'], ['Release check (before and after)', false, substr($f9, 35)]], 'first_fail' => $f9]),
    json_encode(['app/lib/Foo.php' => ['hash' => 'x', 'size' => 1]]), json_encode([['at' => gmdate('c'), 'by' => 0, 'msg' => 'Came from git: releases/inbox/' . $z9 . ' (git 11cd4e1c6f).']]), $rid9]);
$pdo->prepare('REPLACE INTO site_release_settings (k, v) VALUES (?, ?)')->execute(['ticket:' . $rid9, (string) $a9]);
$sent = []; $w9 = ''; try { $w9 = Releases::selfWithdraw($pdo, Releases::get($pdo, $rid9)); } catch (Throwable $x) { $w9 = 'selfWithdraw: ' . $x->getMessage(); }
$c9 = $callOf($a9, 'apply'); $b9 = (string) ($c9[0]['brief'] ?? '');
$t('chain r13', '#698: a release its own staging checks withdrew sends its ticket back to Building and starts the rework at once, what the checks found as its brief', (string) (Releases::get($pdo, $rid9)['state'] ?? '') === 'withdrawn' && (string) $row($a9)['stage'] === 'building' && count($c9) === 1 && str_contains($b9, 'Each gauge') && str_contains($b9, 'withdrawn by its own checks on staging') && str_contains($b9, $z9), [$w9, $row($a9)['stage'], $kinds(), mb_substr($b9, 0, 300)]);
// (d) #698 as live has it now: withdrawn at 05:38 UTC, back at Building on GaugeTasks::relGone's record alone, no call since
$a10 = $mk('E2E r13 #698 as it is now: back at Building on its withdrawal record only'); $setFile([$a10]);
$z10 = 'gauges-last-good-' . $a10 . '.zip';
$pdo->prepare("INSERT INTO site_releases (zip_name, state, created_at, updated_at) VALUES (?, 'withdrawn', UTC_TIMESTAMP(), UTC_TIMESTAMP())")->execute([$z10]); $rid10 = (int) $pdo->lastInsertId();
$pdo->prepare("INSERT INTO control_ticket_sessions (task_id, at, session, role, kind, body) VALUES (?, UTC_TIMESTAMP(), ?, 'project-manager', 'decision', ?)")->execute([$a10, $pm, 'Release withdrawn: its release ' . $z10 . ' (release #' . $rid10 . ') was withdrawn: ' . mb_strimwidth('Withdrawn by itself: its checks on staging failed (' . $f9 . ' · https://github.com/degraffics/traversence/actions/runs/48937098641). Nothing on the live site changed; the session that built it sends a fixed build (2 files back to live\'s copy on staging).', 0, 220, '…') . '. Back at Building with no release named: a fixed build, named on the ticket, moves it on. To put it back: queue.py release ' . $a10 . ' ' . $z10 . ' (#1136; a withdrawn release never holds a ticket at Implementation).']);   // as live holds it: recorded before r13, its event long past
$pdo->prepare('UPDATE control_gauge_tasks SET offered_at = NULL WHERE id = ?')->execute([$a10]);
$sent = []; $dr10 = QueueDispatch::drain($pdo); $c10 = $callOf($a10, 'apply'); $b10 = (string) ($c10[0]['brief'] ?? '');
$t('chain r13', '#698 now: the drain\'s apply on a ticket its release\'s checks sent back is that release\'s rework, with what they found', count($c10) === 1 && str_contains($b10, 'Each gauge') && str_contains($b10, 'withdrawn by its own checks on staging'), [$dr10, $kinds(), mb_substr($b10, 0, 300)]);
$setFile([]);

// (e) #13's close (the CEO, 2026-12-12): Done on its byte check and confirmed steps while its latest verify had failed (05:43-05:44 UTC)
$a11 = $mk('E2E r13 #13: steps confirmed, its latest verify failed', 'implementation'); $setFile([$a11]);
$z11 = 'spread-hourly-' . $a11 . '.zip';
$pdo->prepare("UPDATE control_gauge_tasks SET rel = ?, done_when = ? WHERE id = ?")->execute([$z11, 'Every hourly job runs each hour', $a11]);
$st11 = GaugeTasks::stepAdd($pdo, $a11, 'the Scheduler page', 'read the hourly minutes', 'no minute has more than 3 jobs', $pm);
$pdo->prepare('UPDATE control_gauge_task_steps SET done_at = UTC_TIMESTAMP(), done_by = ? WHERE id = ?')->execute([$pm, $st11]);
$pdo->prepare("INSERT INTO site_releases (zip_name, state, created_at, updated_at, live_at) VALUES (?, 'live', UTC_TIMESTAMP(), UTC_TIMESTAMP(), UTC_TIMESTAMP() - INTERVAL 2 HOUR)")->execute([$z11]);
$pdo->prepare("UPDATE control_gauge_tasks SET stage = 'confirmation', stage_at = UTC_TIMESTAMP() - INTERVAL 1 HOUR WHERE id = ?")->execute([$a11]);
$vc11 = $a11 . '-' . gmdate('ymdHis'); $pdo->prepare('UPDATE control_gauge_tasks SET session = ? WHERE id = ?')->execute([TaskCall::AS_PREFIX . $vc11 . ')', $a11]);
$pdo->prepare("INSERT INTO control_ticket_sessions (task_id, at, session, role, kind, body) VALUES (?, UTC_TIMESTAMP(), ?, 'project-manager', 'decision', ?)")->execute([$a11, $pm, 'Called a task session (verify, call ' . $vc11 . '): repository_dispatch pm-task; limits 30 turns, 20 minutes, $1.00 (decisions/0182 §2).']);
$pdo->prepare("INSERT INTO control_ticket_sessions (task_id, at, session, role, kind, body) VALUES (?, UTC_TIMESTAMP(), ?, 'PM task call', 'outcome', ?)")->execute([$a11, TaskCall::AS_PREFIX . $vc11 . ')', 'Task call ' . $vc11 . ': failed · six hourly jobs show a last run 8-12 hours ago. (cost $0.17)']);
$pdo->prepare("UPDATE control_gauge_tasks SET session = '' WHERE id = ?")->execute([$a11]);
$byte($a11, 557);   // the byte check's record is the event that closed #13 (05:44 UTC), a minute after its verify failed
GaugeTasks::advanceOne($pdo, $a11);
$t('chain r13', '#13: Done never closes a ticket whose latest verify failed, though its release is byte-checked and its steps confirmed', $row($a11)['cleared_at'] === null, $row($a11)['done_how'] ?? null);
// (f) #13 as live has it: closed that way at 05:44 UTC; the drain reopens it at Confirmation, with the reason and its Undo
$pdo->prepare("UPDATE control_gauge_tasks SET cleared_at = UTC_TIMESTAMP() - INTERVAL 20 MINUTE, done_how = ? WHERE id = ?")->execute(['Done: ' . $z11 . ' is live, byte-checked, and every step is confirmed', $a11]);
$sent = []; $dr11 = QueueDispatch::drain($pdo); $r11 = $row($a11);
$st = $pdo->prepare("SELECT body FROM control_ticket_sessions WHERE task_id = ? AND kind = 'decision' AND body LIKE 'Reopened at Confirmation:%'"); $st->execute([$a11]); $why11 = (string) $st->fetchColumn();
$t('chain r13', '#13 now: a proving ticket closed while its latest verify had failed is reopened at Confirmation, the reason and its Undo on its record, and its verify runs on its event', $r11['cleared_at'] === null && (string) $r11['stage'] === 'confirmation' && str_contains($why11, $vc11) && str_contains($why11, 'Undo') && (count($callOf($a11, 'verify')) === 1 || TaskCall::setting($pdo, 'verifyat:' . $a11) !== null), [$dr11, $r11['stage'], $r11['cleared_at'], $why11, $kinds()]);
$t('chain r13', '… and its Undo puts that Done back', TaskCall::undoReopen($pdo, $a11) === '' && $row($a11)['cleared_at'] !== null);
$setFile([]);

// ---------------------------------------------------------------- chain r14: why so few calls started at Building (#1136 r14, 2026-12-12 05:26-06:31 UTC)
// From live's records: only 2 agent calls started from 06:00 UTC while 11 proving tickets sat at Building, each offered hourly by the drain.
// #698 waited on its own withdrawn release's claim and #222 on its own failed call's (send.py's claims say "release <zip>", never "#<id> ·"),
// #370 on #698's withdrawn claim; #367/#370/#372's second rework apply was refused on an old batch answer (reworkOf is once only); #10's change
// landed on main (workers/ only) and was never read as its evidence; #13 closed in the same second its failed verify sent it back, and the
// waits were said on the ticket once a day, so the new reasons never showed.
$cl = TaskCall::$claims; $claimSet = function (array $c) { TaskCall::$claims = fn () => $c; };
// (a) #698 / #222: its own earlier call's claim, taken at send ("PM task call (<id>-…)" / "<id>-…", why "release <zip>")
$a12 = $mk('E2E r14 #698: its own earlier call holds its file'); $a13 = $mk('E2E r14 #222: its own failed call holds its file'); $setFile([$a12, $a13]);
$sent = []; $claimSet([['path' => 'app/lib/Foo.php', 'session' => $a12 . '-261212052648', 'why' => 'release gauges-last-good-' . $a12 . '.zip', 'release' => 'gauges-last-good-' . $a12 . '.zip']]);
$w12 = TaskCall::onReady($pdo, $row($a12));
$claimSet([['path' => 'app/lib/Foo.php', 'session' => TaskCall::AS_PREFIX . $a13 . '-261212044305)', 'why' => 'release email-revert-' . $a13 . '-2.zip', 'release' => 'email-revert-' . $a13 . '-2.zip']]);
$w13 = TaskCall::onReady($pdo, $row($a13));
$t('chain r14', '#698, #222: a claim its own earlier call took at send never holds the ticket\'s next apply', count($callOf($a12, 'apply')) === 1 && count($callOf($a13, 'apply')) === 1, [$w12, $w13, $kinds()]);
// (b) #370: another ticket's claim whose release was withdrawn holds nothing; one whose release is still in flight does
$a14 = $mk('E2E r14 #370: another ticket\'s withdrawn release claims its file'); $a15 = $mk('E2E r14: a release in flight claims its file'); $setFile([$a14, $a15]);
$pdo->exec("INSERT INTO site_releases (zip_name, state, created_at, updated_at) VALUES ('gauges-last-good-r14w.zip', 'withdrawn', UTC_TIMESTAMP(), UTC_TIMESTAMP()), ('other-r14s.zip', 'staged', UTC_TIMESTAMP(), UTC_TIMESTAMP())");
$claimSet([['path' => 'app/lib/Foo.php', 'session' => '698-261212052648', 'why' => 'release gauges-last-good-r14w.zip', 'release' => 'gauges-last-good-r14w.zip']]);
$sent = []; $w14 = TaskCall::onReady($pdo, $row($a14));
$claimSet([['path' => 'app/lib/Foo.php', 'session' => '51-261212052648', 'why' => 'release other-r14s.zip', 'release' => 'other-r14s.zip']]);
$w15 = TaskCall::onReady($pdo, $row($a15));
$t('chain r14', '#370: a claim whose release was withdrawn holds nothing; a release still in flight holds the file', count($callOf($a14, 'apply')) === 1 && $callOf($a15, 'apply') === [] && str_starts_with($w15, 'held: '), [$w14, $w15, $kinds()]);
TaskCall::$claims = fn () => null;
// (c) #372 / #367: a failed verify's rework whose first apply failed; its old batch answer already had its call: the next apply is still the rework
$a16 = $mk('E2E r14 #372: the second rework apply after an old batch answer'); $setFile([$a16]); $z16 = 'staging-collation-' . $a16 . '.zip';
$pdo->prepare("UPDATE control_gauge_tasks SET stage = 'confirmation', rel = ?, stage_at = UTC_TIMESTAMP() - INTERVAL 1 HOUR WHERE id = ?")->execute([$z16, $a16]);
$pdo->prepare("INSERT INTO site_releases (zip_name, state, created_at, updated_at, live_at) VALUES (?, 'live', UTC_TIMESTAMP(), UTC_TIMESTAMP(), UTC_TIMESTAMP() - INTERVAL 2 HOUR)")->execute([$z16]);
$ins = function (int $x, string $who, string $kind, string $body, int $min = 180) use ($pdo) { $pdo->prepare("INSERT INTO control_ticket_sessions (task_id, at, session, role, kind, body) VALUES (?, UTC_TIMESTAMP() - INTERVAL $min MINUTE, ?, '', ?, ?)")->execute([$x, $who, $kind, $body]); };
$ins($a16, 'Batch (site)', 'result', 'Batch msgbatch_r14 ended: research/ai-results/site-draft-' . $a16 . '.md (1 answer)');
$ins($a16, $pm, 'decision', 'Called a task session (apply, call ' . $a16 . '-261211151700): repository_dispatch pm-task with batch msgbatch_r14\'s answer; limits 40 turns, 45 minutes, $7.50 (decisions/0182 §2).');
$ins($a16, 'system · ReleaseWatch', 'outcome', 'Release #530 synced and byte-checked by the site (https://github.com/degraffics/traverse-3way-sync/commit/abe): this task can close.', 100);   // byte-checked before its verify, as 372-261212032514's
$vc16 = $a16 . '-' . gmdate('ymdHis', time() - 60);
QueueDispatch::record($pdo, $a16, $pm, 'decision', 'Called a task session (verify, call ' . $vc16 . '): repository_dispatch pm-task; limits 30 turns, 20 minutes, $1.00 (decisions/0182 §2).', 'project-manager');
$pdo->prepare('UPDATE control_gauge_tasks SET session = ?, session_at = UTC_TIMESTAMP() WHERE id = ?')->execute([TaskCall::AS_PREFIX . $vc16 . ')', $a16]);
$sent = []; $end($a16, ['call' => $vc16], 'failed', 'release 530 is Live and byte-checked, but EXPLAIN index use and the migration run twice are not shown. (cost $0.14)');
$c16 = $callOf($a16, 'apply'); $end($a16, $c16[0] ?? [], 'failed', 'the session said pass but named no zip on the ticket (queue.py release)');
$sent = []; $mv(['session' => 'Session (session_r14)', 'id' => $a16, 'record' => ['kind' => 'result', 'role' => 'session', 'body' => TaskCall::DONE . ': the evidence path for a verify the live release already meets (#1136 r12)']]);
$w16 = $callOf($a16, 'apply') ? '' : TaskCall::onReady($pdo, $row($a16)); $c16b = $callOf($a16, 'apply'); $b16 = (string) ($c16b[0]['brief'] ?? '');
$t('chain r14', '#372, #367: after its first rework apply failed and the escalation was cleared, the next apply is still the rework, never refused on an old batch answer', count($c16) === 1 && count($c16b) === 1 && str_contains($b16, 'EXPLAIN index use'), [$w16, $kinds()]);
// (d) #10: a tools-only plan that names only workers/: its landing on main is its evidence (Confirmation and its verify call)
$a17 = $mk('E2E r14 #10: a workers/ change landed on main'); $setFile([$a17]);
$pdo->prepare("UPDATE control_gauge_tasks SET in_scope = 'workers/crawler/crawler.py, workers/crawler/tests/test_load_retry.py', build_brief = 'A load batch answered 503 is retried after a pause.' WHERE id = ?")->execute([$a17]);
QueueDispatch::record($pdo, $a17, $pm, 'decision', DraftCheck::PLAN . 'workers/crawler/crawler.py, workers/crawler/tests/test_load_retry.py', 'project-manager');
$sent = []; $w17 = TaskCall::onReady($pdo, $row($a17)); $c17 = $callOf($a17, 'apply');
$sha17 = str_repeat('cd34', 10); $om = DraftCheck::$onMain; DraftCheck::$onMain = fn (string $x) => $x === $sha17;
$sent = []; $end($a17, $c17[0] ?? [], 'done', 'load_batch retries a 503 · landed on main with no site release (' . $sha17 . ')');
DraftCheck::$onMain = $om; $r17 = $row($a17);
$t('chain r14', '#10: a change under workers/ landed on main is its evidence: Confirmation and its verify call', count($c17) === 1 && (string) $r17['stage'] === 'confirmation' && count($callOf($a17, 'verify')) === 1, [$w17, $r17['stage'], $kinds()]);
// (e) #13: a failed verify's own move back to Building never closes the ticket on its still-named, byte-checked release
$a18 = $mk('E2E r14 #13: a failed verify on a byte-checked release with its steps confirmed'); $setFile([$a18]); $z18 = 'spread-hourly-' . $a18 . '.zip';
$st18 = GaugeTasks::stepAdd($pdo, $a18, 'the Scheduler page', 'read the hourly minutes', 'no minute has more than 3 jobs', $pm);
$pdo->prepare("UPDATE control_gauge_tasks SET stage = 'confirmation', rel = ?, stage_at = UTC_TIMESTAMP() - INTERVAL 2 HOUR WHERE id = ?")->execute([$z18, $a18]);
$pdo->prepare('UPDATE control_gauge_task_steps SET done_at = UTC_TIMESTAMP(), done_by = ? WHERE id = ?')->execute([$pm, $st18]);
$pdo->prepare("INSERT INTO site_releases (zip_name, state, created_at, updated_at, live_at) VALUES (?, 'live', UTC_TIMESTAMP(), UTC_TIMESTAMP(), UTC_TIMESTAMP() - INTERVAL 3 HOUR)")->execute([$z18]);
$ins($a18, 'system · ReleaseWatch', 'outcome', 'Release #557 synced and byte-checked by the site (https://github.com/degraffics/traverse-3way-sync/commit/abe): this task can close.');
$vc18 = $a18 . '-' . gmdate('ymdHis', time() - 60);
$pdo->prepare('UPDATE control_gauge_tasks SET session = ?, session_at = UTC_TIMESTAMP() WHERE id = ?')->execute([TaskCall::AS_PREFIX . $vc18 . ')', $a18]);   // as TaskCall::start: the call has it, then its record
QueueDispatch::record($pdo, $a18, $pm, 'decision', 'Called a task session (verify, call ' . $vc18 . '): repository_dispatch pm-task; limits 30 turns, 20 minutes, $1.00 (decisions/0182 §2).', 'project-manager');
$sent = []; $end($a18, ['call' => $vc18], 'failed', 'Foo::A still reads 1 on live. (cost $0.17)'); $r18 = $row($a18);
$t('chain r14', '#13: Done waits while a call works the ticket; a failed verify sends it back to Building for its rework, never closing it as Done in that same move', $r18['cleared_at'] === null && (string) $r18['stage'] === 'building', [$r18['stage'], $r18['done_how'], $kinds()]);
// (f) #13 as live has it (05:43:40 UTC): closed in the second its verify failed, its release cleared, its Confirmation newer than that verify,
// its help request open. The drain reopens it at Confirmation on that release, sets the early verify aside, and its verify starts.
$a19 = $mk('E2E r14 #13 now: closed in the second its early verify failed'); $setFile([$a19]); $z19 = 'spread-hourly-' . $a19 . '.zip';
$pdo->prepare("UPDATE control_gauge_tasks SET done_when = 'Every hourly job runs each hour, no more than 3 jobs on one minute' WHERE id = ?")->execute([$a19]);
$pdo->prepare("INSERT INTO site_releases (zip_name, state, created_at, updated_at, live_at) VALUES (?, 'live', UTC_TIMESTAMP(), UTC_TIMESTAMP(), UTC_TIMESTAMP() - INTERVAL 80 MINUTE)")->execute([$z19]);
$at19 = gmdate('Y-m-d H:i:s', time() - 70 * 60); $vc19 = $a19 . '-' . gmdate('ymdHis', time() - 75 * 60);
$i19 = function (string $at, string $who, string $kind, string $body) use ($pdo, $a19) { $pdo->prepare("INSERT INTO control_ticket_sessions (task_id, at, session, role, kind, body) VALUES (?, ?, ?, '', ?, ?)")->execute([$a19, $at, $who, $kind, $body]); };
$i19(gmdate('Y-m-d H:i:s', time() - 76 * 60), 'system · ReleaseWatch', 'outcome', 'Release #557 synced and byte-checked by the site (https://github.com/degraffics/traverse-3way-sync/commit/abe): this task can close.');
$i19(gmdate('Y-m-d H:i:s', time() - 75 * 60), $pm, 'decision', 'Called a task session (verify, call ' . $vc19 . '): repository_dispatch pm-task; limits 15 turns, 15 minutes, $2.50 (decisions/0182 §2).');
$i19($at19, TaskCall::AS_PREFIX . $vc19 . ')', 'outcome', 'Task call ' . $vc19 . ': failed · six hourly jobs show a last run 8-12 hours ago. (cost $0.17)');
$i19($at19, $pm, 'decision', TaskCall::VERIFY_BACK . $vc19 . ' on ' . $z19 . ' found: six hourly jobs show a last run 8-12 hours ago. Back to the agent: a fixed build on top of the live release answers it (#1136 r11).');
$i19($at19, $pm, 'question', 'Help request: task call ' . $vc19 . ' ended (failed) and is not retried (decisions/0182 §2.4).');
$pdo->prepare("UPDATE control_gauge_tasks SET stage = 'confirmation', rel = '', stage_at = ?, cleared_at = ?, done_how = 'Done: confirmed' WHERE id = ?")->execute([$at19, $at19, $a19]);
$sent = []; $dr19 = QueueDispatch::drain($pdo); $r19 = $row($a19);
$t('chain r14', '#13 now: reopened at Confirmation on its live release, the early verify set aside (no rework, its help request answered), and its verify call starts', $r19['cleared_at'] === null && (string) $r19['stage'] === 'confirmation' && (string) $r19['rel'] === $z19 && $callOf($a19, 'apply') === [] && count($callOf($a19, 'verify')) === 1 && $helpOpen($a19) === 0, [$dr19, $r19['stage'], $r19['rel'], $r19['cleared_at'], $kinds()]);
// (g) a wait is said again whenever its reason changes, not once a day only (R26)
$a20 = $mk('E2E r14: a wait whose reason changed'); $setFile([$a20]);
TaskCall::sayOnce($pdo, $a20, 'Apply call not started: ', 'escalated: 2 task calls failed on it (decisions/0182 §2.4)');
TaskCall::sayOnce($pdo, $a20, 'Apply call not started: ', 'held: app/lib/Foo.php is claimed by release other.zip');
TaskCall::sayOnce($pdo, $a20, 'Apply call not started: ', 'held: app/lib/Foo.php is claimed by release other.zip');
$st = $pdo->prepare("SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = ? AND kind = 'decision' AND body LIKE 'Apply call not started: %'"); $st->execute([$a20]); $n20 = (int) $st->fetchColumn();
$t('chain r14', 'a wait is said on the ticket again when its reason changes (once while it stays the same), so the ticket shows why no call starts now', $n20 === 2, $n20);
TaskCall::$claims = $cl; $setFile([]);
// (h) send.py's check-out (tools/page-audit/checkout.py, on main): the same claims never refuse the ticket's next call at send (#222's 222-261212070718
// and #698's 698-261212070720 were refused at 07:09 UTC on their earlier calls' claims after r14 started them)
exec('cd ' . escapeshellarg(dirname(__DIR__) . '/page-audit') . ' && python3 -m pytest -q test_r14_claims.py 2>&1', $o14, $rc14);
$t('chain r14', '#222, #698: send.py\'s check-out takes a ticket\'s claim over from its own earlier call, and a withdrawn release\'s claim holds nothing', $rc14 === 0, implode("\n", array_slice($o14, -4)), $noPytest);

// ---------------------------------------------------------------- chain r15: no call started after 07:39 UTC (#1136 r15, 2026-12-12 07:09-08:05 UTC)
// From live's records: every Building proving ticket's last call ended on a help request no role answers, and each later start said "waiting on
// the Project Manager's help request". Three of them were the machinery's, read as the ticket's failure: #222's call 222-261212071849 ("send.py
// blocked the send. … is checked out by an earlier call on this ticket"), #51's 51-261212070725 ("send.py BLOCK \"another session's zip, not live
// yet, has the same files\""), and #379's 379-261212070728 ("draft is stale: … live fingerprint d788… ≠ draft's 6ec4…"). And send.py in the PM
// task job knew no session name (no --session, no CLAUDE_CODE_REMOTE_SESSION_ID), so the ticket's own earlier call's claim blocked #222's send.
$setFile([]); TaskCall::$claims = fn () => null;
$runApply = function (int $x) use ($pdo, &$sent, $row, $callOf) { $sent = []; $w = TaskCall::onReady($pdo, $row($x)); return [$w, $callOf($x, 'apply')]; };
// (a) #222 and (b) #51: an apply refused at send for held files: the machinery's, no help request, nothing counted, and the apply starts again
$a21 = $mk('E2E r15 #222: its send refused on its own earlier call\'s claim'); $a22 = $mk('E2E r15 #51: its send refused on another release in flight'); $setFile([$a21, $a22]);
[$w21, $c21] = $runApply($a21); $sent = [];
$end($a21, $c21[0] ?? [], 'refused', 'held: send.py blocked the send. `website/api/auth/email/revert.php` is checked out by an earlier call on this ticket (222-261212044305, zip `email-revert-forced-reset-222-2.zip`) and isn\'t live yet. (cost $0.27)');
$c21b = $callOf($a21, 'apply');
[$w22, $c22] = $runApply($a22); $sent = [];
$end($a22, $c22[0] ?? [], 'refused', 'held: send.py BLOCK "another session\'s zip, not live yet, has the same files": r374 (origin/claude/374-tier4-ticket-tier) holds app/lib/Releases.php. Nothing was sent. (cost $0.31)');
$c22b = $callOf($a22, 'apply');
$t('chain r15', '#222, #51: an apply refused at send only for held files is the machinery\'s: no help request, not counted, and its apply starts again', count($c21) === 1 && count($c22) === 1 && $helpOpen($a21) === 0 && $helpOpen($a22) === 0 && TaskCall::failures($pdo, $a21) === 0 && TaskCall::failures($pdo, $a22) === 0 && count($c21b) === 1 && count($c22b) === 1, [$w21, $w22, $helpOpen($a21), $helpOpen($a22), TaskCall::failures($pdo, $a21), $kinds()]);
// (c) #379: an apply that found its draft stale ("… ≠ …") is redrafted, never a failure or a help request
$a23 = $mk('E2E r15 #379: its draft went stale before the apply'); $setFile([$a23]);
[$w23, $c23] = $runApply($a23); $sent = [];
$end($a23, $c23[0] ?? [], 'failed', 'draft is stale: app/lib/Releases.php live fingerprint d78812915c5e3ec2 ≠ draft\'s 6ec4da66068da58e; nothing written or sent (no PR), needs a redraft on the live copy. (cost $0.08)');
$t('chain r15', '#379: an apply that found its draft stale (live fingerprint ≠ the draft\'s) is redrafted on the live copy: no help request, nothing counted', count($c23) === 1 && $helpOpen($a23) === 0 && TaskCall::failures($pdo, $a23) === 0, [$w23, $helpOpen($a23), TaskCall::failures($pdo, $a23)]);
// (d) #222, #51, #379 as live has them now: the call's outcome read as a failure, its incident untyped, its help request open, the ticket idle.
// The drain answers each by code, the incident typed the machinery's, and the ticket's next call starts (or its redraft).
$now15 = function (string $what, string $line, string $status) use ($pdo, $mk, $pm) {
    $x = $mk($what); $call = $x . '-' . gmdate('ymdHis', time() - 3600); $as = TaskCall::AS_PREFIX . $call . ')';
    $i = function (string $who, string $kind, string $body, array $more = []) use ($pdo, $x) { $pdo->prepare("INSERT INTO control_ticket_sessions (task_id, at, session, role, kind, body, rule, who_ref) VALUES (?, UTC_TIMESTAMP() - INTERVAL 50 MINUTE, ?, '', ?, ?, ?, ?)")->execute([$x, $who, $kind, $body, $more[0] ?? '', $more[1] ?? '']); };
    $i($pm, 'decision', 'Called a task session (apply, call ' . $call . '): repository_dispatch pm-task; limits 40 turns, 45 minutes, $7.50 (decisions/0182 §2).');
    $i($as, 'outcome', 'Task call ' . $call . ': ' . $status . ' · ' . $line);
    $i('system · the queue', 'incident', '0182: ' . $as . ' · task #' . $x . ' · its check failed: ' . $line, [TaskCall::RULE, $as]);
    $i($pm, 'question', 'Help request: task call ' . $call . ' ended (' . $status . ') and is not retried (decisions/0182 §2.4). An answer here lets the Project Manager start one fresh call; a second failure since the last resolution goes to the escalation flow.');
    return $x;
};
$a24 = $now15('E2E r15 #222 now', 'held: send.py blocked the send. `website/api/auth/email/revert.php` is checked out by an earlier call on this ticket (222-261212044305) and isn\'t live yet.', 'refused');
$a25 = $now15('E2E r15 #51 now', 'held: send.py BLOCK "another session\'s zip, not live yet, has the same files": r374 holds app/lib/Releases.php.', 'refused');
$a26 = $now15('E2E r15 #379 now', 'draft is stale: app/lib/Releases.php live fingerprint d78812915c5e3ec2 ≠ draft\'s 6ec4da66068da58e; nothing written or sent.', 'failed');
$a27 = $now15('E2E r15: a real failure still waits', 'Foo::A still reads 1 after the apply; its test fails.', 'failed');
$setFile([$a24, $a25, $a26, $a27]);
$w24 = TaskCall::onReady($pdo, $row($a24));
$sent = []; $dr24 = QueueDispatch::drain($pdo);
$t('chain r15', '#222, #51, #379 now: the drain answers by code a help request a held send or a stale draft left, nothing counted; #222\'s and #51\'s apply starts, #379 is redrafted; a real failure still waits on its help request', str_contains($w24, 'help request') && $helpOpen($a24) === 0 && $helpOpen($a25) === 0 && $helpOpen($a26) === 0 && $helpOpen($a27) === 1 && count($callOf($a24, 'apply')) === 1 && count($callOf($a25, 'apply')) === 1 && $callOf($a27, 'apply') === [] && TaskCall::failures($pdo, $a24) === 0 && TaskCall::failures($pdo, $a26) === 0, [$w24, $dr24, $helpOpen($a24), $helpOpen($a25), $helpOpen($a26), $helpOpen($a27), $kinds()]);
// (f) r15b, live at 08:35-08:50 UTC: the sweep read the 20 oldest open help requests only. Older ones on other tickets (real failures) filled them,
// so #222's never came up. Here 25 older real failures wait first; #222's two (its check-out refusal at 07:10, its held send at 07:21) are still answered.
$old15 = []; for ($k = 0; $k < 25; $k++) $old15[] = $now15('E2E r15b: an older real failure ' . $k, 'Foo::A still reads 1 after the apply; its test fails.', 'failed');
$a28 = $now15('E2E r15b #222: its check-out refusal at 07:10', 'held: send.py\'s check-out refused because call 222-261212044305 still holds the claim on website/api/auth/email/revert.php (release email-revert-forced-reset-222-2.zip).', 'refused');
$a29 = $now15('E2E r15b #222: its held send at 07:21', 'held: send.py blocked the send. `website/api/auth/email/revert.php` is checked out by an earlier call on this ticket (222-261212044305) and isn\'t live yet.', 'refused');
$setFile(array_merge($old15, [$a28, $a29]));
$sent = []; $dr28 = QueueDispatch::drain($pdo);
$t('chain r15', '#222 now (r15b): with 25 older real failures waiting first, its help requests (a check-out refusal, a held send) are still answered by code and its apply starts', $helpOpen($a28) === 0 && $helpOpen($a29) === 0 && count($callOf($a28, 'apply')) === 1 && count($callOf($a29, 'apply')) === 1 && $helpOpen($old15[0]) === 1, [$dr28, $helpOpen($a28), $helpOpen($a29), $kinds()]);
TaskCall::$claims = $cl; $setFile([]);
// (e) send.py in the PM task job: the call's own name (QUEUE_AS, as pm-task.yml sets it) is its session, so its ticket's earlier call's claim never blocks it
exec('cd ' . escapeshellarg(dirname(__DIR__) . '/page-audit') . ' && python3 -m pytest -q test_r15_sends.py 2>&1', $o15, $rc15);
$t('chain r15', '#222: send.py in a PM task job knows the call\'s name (QUEUE_AS), so the earlier call\'s claim on its own ticket never blocks its send', $rc15 === 0, implode("\n", array_slice($o15, -4)), $noPytest);

// ---------------------------------------------------------------- flow r1: real capacity only, and Delayed tickets (#1126 r1; Jason's ruling of 2026-12-12 ~10:35 UTC)
// "I dont want arbitrary numbers holding back work. Work should flow as cheap and as fast as possible always." No cap on calls running at once and
// no spend-per-hour limit: a call waits only on a real signal (the week's stop, or Claude's own refusal of a call). Before r1 a call Claude's usage
// limit stopped mid-call was the ticket's failure (an incident counted, a help request nobody answers, a verify's rework), and every call ran on one
// model. Here: a usage stop mid-call, mid-release and mid-verify keeps the ticket's stage, state and release, counts nothing, holds new calls until
// the reset it named (Delayed, never failed, no Unstick ticket), and the Delayed calls start by themselves when it passes, the highest priority first.
$setFile([999999]); TaskCall::$claims = fn () => null; require_once $app . '/lib/UsageMeter.php';   // no earlier step's ticket starts a call while these are made
UsageMeter::forget();
$hasFlow = method_exists('TaskCall', 'delayed') && method_exists('UsageMeter', 'capacityWhy');
$dl = fn (int $x) => $hasFlow ? TaskCall::delayed($pdo, $x) : null;
$prio = fn (int $x, int $p) => $pdo->prepare('UPDATE control_gauge_tasks SET priority = ? WHERE id = ?')->execute([$p, $x]);
$incOther = function (array $ids) use ($pdo) { $st = $pdo->query("SELECT COUNT(*) FROM control_ticket_sessions WHERE kind = 'incident' AND COALESCE(etype, '') NOT IN ('usage-stopped') AND task_id IN (" . implode(',', array_map('intval', $ids)) . ')'); return (int) $st->fetchColumn(); };
$clearHold = function () use ($pdo) { $pdo->exec("DELETE FROM search_index_state WHERE k = 'claude_usage_hold'"); UsageMeter::$now = null; UsageMeter::forget(); };
$b4 = $mk('E2E flow r1: a P3 ticket waiting longest'); $prio($b4, 3);
$b1 = $mk('E2E flow r1: the first apply'); $b2 = $mk('E2E flow r1: the second apply'); $prio($b2, 2);
$b3 = $mk('E2E flow r1: a P1 ticket'); $prio($b3, 1);
$b5 = $mk('E2E flow r1: stopped mid-release', 'implementation'); $b6 = $mk('E2E flow r1: stopped mid-verify', 'implementation');
$bx = []; for ($k = 0; $k < 6; $k++) $bx[] = $mk('E2E flow r1: one of six at once ' . $k);
$setFile(array_merge([$b1, $b2, $b3, $b4, $b5, $b6], $bx));   // the proving set in force names them (an earlier step's set would hold them under review)
$pdo->exec("UPDATE control_gauge_tasks SET session = '' WHERE session LIKE 'PM task call (%'");   // the earlier steps' calls have ended
// (a) no fixed cap: six calls start at once; each carries its kind's model and effort (Thresholds task_tier_<kind>)
$sent = []; foreach ($bx as $x) TaskCall::onReady($pdo, $row($x));
$t('flow r1', 'no fixed cap on calls running at once: six apply calls start together (Jason\'s ruling, 2026-12-12)', count($sent) === 6, $kinds());
[$w1, $c1] = $runApply($b1); [$w2, $c2] = $runApply($b2);
$t('flow r1', 'an apply call carries its model and effort (task_tier_apply 4: Opus, medium)', count($c1) === 1 && count($c2) === 1 && ($c1[0]['model'] ?? '') === 'opus' && ($c1[0]['effort'] ?? '') === 'medium', [$w1, $w2, $c1[0]['model'] ?? null]);
$t('flow r1', '… and pm-task.yml passes a known model alias on to Claude Code (--model)', str_contains((string) @file_get_contents(dirname(__DIR__, 2) . '/.github/workflows/pm-task.yml'), "format(' --model {0}', github.event.client_payload.model)"));
// (b) mid-call: Claude's usage limit stops #b2's apply. Its ticket keeps Building, nothing counted, no help request; the running call is untouched
$reset = time() + 3600; $sent = [];
$end($b2, $c2[0] ?? [], 'failed', 'the machinery: usage-stopped (Claude\'s usage or rate limit stopped the session before its verdict) (cost $0.20) (limit five_hour rejected, resets ' . gmdate('Y-m-d\TH:i:s\Z', $reset) . ')');
$t('flow r1', 'mid-call: a call Claude\'s usage limit stopped leaves its ticket Delayed at Building: not counted, no help request, nothing started', (string) $row($b2)['stage'] === 'building' && $helpOpen($b2) === 0 && TaskCall::failures($pdo, $b2) === 0
    && ($dl($b2)['kind'] ?? '') === 'apply' && $sent === [] && str_starts_with((string) $row($b1)['session'], TaskCall::AS_PREFIX) && $incOther([$b1, $b2, $b3, $b4]) === 0, [$row($b2)['stage'], $helpOpen($b2), $dl($b2), $kinds(), $incOther([$b1, $b2, $b3, $b4])]);
// (c) while the hold stands, new calls wait Delayed at their stage: nothing counted, no help request, no Unstick ticket for the wait
[$w3, $c3] = $runApply($b3); [$w4, $c4] = $runApply($b4);
$pdo->prepare("UPDATE control_gauge_tasks SET stage_at = UTC_TIMESTAMP() - INTERVAL 3 DAY WHERE id IN (?, ?)")->execute([$b3, $b4]);
$st3 = TeamRunner::stallFor($pdo, $row($b3));
$t('flow r1', 'until the reset it named, a new call is not sent: the ticket is Delayed at its stage, nothing counted, no help request, no Unstick ticket', $c3 === [] && $c4 === [] && str_starts_with($w3, 'paused: Claude usage limit stopped') && $dl($b3) !== null && $dl($b4) !== null
    && (string) $row($b3)['stage'] === 'building' && $helpOpen($b3) === 0 && TaskCall::failures($pdo, $b3) === 0 && $st3 === null, [$w3, $w4, $dl($b3), $st3]);
// (d) the reset passes: the drain starts every Delayed call, the highest priority first (P1, then P2, then the older P3)
UsageMeter::$now = $reset + 60; UsageMeter::forget(); $sent = []; $drF = QueueDispatch::drain($pdo);
$ord = array_values(array_filter(array_map(fn ($p) => (int) ($p['ticket'] ?? 0), $sent), fn ($x) => in_array($x, [$b2, $b3, $b4], true)));
$t('flow r1', '… when the reset passes, the Delayed calls start by themselves in priority order: P1, the stopped P2, then the older P3', $ord === [$b3, $b2, $b4] && $dl($b2) === null && $dl($b4) === null, [$drF, $kinds()]);
$clearHold(); $pdo->exec("UPDATE control_gauge_tasks SET session = '' WHERE session LIKE 'PM task call (%'");
// (e) mid-release: an apply whose release is on staging (the ticket at Implementation) is stopped. Its release and stage stay; nothing is rebuilt
$z5 = 'flow-' . $b5 . '.zip'; $ac5 = $b5 . '-' . gmdate('ymdHis', time() - 600);
$pdo->prepare('UPDATE control_gauge_tasks SET rel = ?, session = ? WHERE id = ?')->execute([$z5, TaskCall::AS_PREFIX . $ac5 . ')', $b5]);
$pdo->prepare("INSERT INTO site_releases (zip_name, state, created_at, updated_at) VALUES (?, 'staging', UTC_TIMESTAMP(), UTC_TIMESTAMP())")->execute([$z5]);
QueueDispatch::record($pdo, $b5, $pm, 'decision', 'Called a task session (apply, call ' . $ac5 . '): repository_dispatch pm-task; limits 40 turns, 45 minutes, $7.50 (decisions/0182 §2).', 'project-manager');
$sent = []; $end($b5, ['call' => $ac5], 'failed', 'Claude AI usage limit reached (cost $1.10)');
$r5 = $row($b5); $rs5 = $pdo->query("SELECT state FROM site_releases WHERE zip_name = " . $pdo->quote($z5))->fetchColumn();
$t('flow r1', 'mid-release: an apply stopped after its release reached staging keeps Implementation and its release; nothing counted, no help request, no rebuild', (string) $r5['stage'] === 'implementation' && (string) $r5['rel'] === $z5 && $rs5 === 'staging'
    && $helpOpen($b5) === 0 && TaskCall::failures($pdo, $b5) === 0 && $callOf($b5, 'apply') === [] && $dl($b5) !== null, [$r5['stage'], $r5['rel'], $rs5, $helpOpen($b5), $kinds()]);
$clearHold(); $sent = []; $drR = QueueDispatch::drain($pdo);
$t('flow r1', '… once capacity returns its wait ends without a rebuild: the release goes on through its own checks', $dl($b5) === null && $callOf($b5, 'apply') === [] && (string) $row($b5)['stage'] === 'implementation', [$drR, $kinds()]);
// (f) mid-verify: a Live, byte-checked ticket's verify is stopped. It stays at Confirmation: no rework, no help request; its verify starts again
$z6 = 'flowv-' . $b6 . '.zip';
$pdo->prepare('UPDATE control_gauge_tasks SET rel = ? WHERE id = ?')->execute([$z6, $b6]);
$pdo->prepare("INSERT INTO site_releases (zip_name, state, created_at, updated_at, live_at) VALUES (?, 'live', UTC_TIMESTAMP(), UTC_TIMESTAMP(), UTC_TIMESTAMP())")->execute([$z6]);
$sent = []; GaugeTasks::advanceOne($pdo, $b6); $byte($b6, 990); $v6 = $callOf($b6, 'verify');
$sent = []; $end($b6, $v6[0] ?? [], 'failed', 'no RESULT line in its answer (cost $0.15) (limit five_hour rejected, resets ' . gmdate('Y-m-d\TH:i:s\Z', time() + 1800) . ')');
$t('flow r1', 'mid-verify: a verify stopped by the usage limit keeps Confirmation: no rework apply, no help request, nothing counted, its verify Delayed', count($v6) === 1 && (string) $row($b6)['stage'] === 'confirmation' && $callOf($b6, 'apply') === []
    && $helpOpen($b6) === 0 && TaskCall::failures($pdo, $b6) === 0 && ($dl($b6)['kind'] ?? '') === 'verify', [count($v6), $row($b6)['stage'], $kinds(), $helpOpen($b6), $dl($b6)]);
$clearHold(); $sent = []; $drV = QueueDispatch::drain($pdo);
$t('flow r1', '… once capacity returns its verify call starts by itself', count($callOf($b6, 'verify')) === 1 && $dl($b6) === null, [$drV, $kinds()]);
// (g) outcome.py names a usage stop as the machinery's, so the site reads it so (tools/pm-task/test_outcome.py's UsageStop)
exec('cd ' . escapeshellarg(dirname(__DIR__) . '/pm-task') . ' && python3 -m pytest -q test_outcome.py -k UsageStop 2>&1', $oF, $rcF);
$t('flow r1', 'outcome.py reads Claude\'s usage limit (its words, or a rejected rate-limit status) as the machinery\'s "usage-stopped"', $rcF === 0 && !preg_grep('/no tests ran/', array_slice($oF, -1)), implode("\n", array_slice($oF, -3)), $noPytest);

// ---------------------------------------------------------------- flow r2: the backlog's clean, the stall said on its ticket, the switch (#1126 r2)
// Jason, 2026-12-12 ~10:00 UTC (move 10329): "the backlog must be grouped and sorted into like kinds, and the Unstick/Privacy loop tickets and
// duplicates eliminated quickly and properly … the gate may open to everywhere as long as the work is monitored". On live: 213 Unstick and 19
// privacy-check tickets open, #767 and #1138 the same title; the stall step opens a new Unstick ticket for every real ticket past its stall hours;
// the proving set is lifted only by hand. Here: (a) the stall step says the stall on the ticket and opens nothing; (b) the clean closes every
// open ticket about a ticket into its root (retired when the root is closed), a privacy check carried onto its root, duplicates into the oldest,
// one with a release in flight kept, the counts before and after on #1126, the rest grouped; its Undo puts every one back; (c) the switch: one move
// lifts the proving set's review, the set reads empty at once, front-end releases hold at Ready to publish; its one Undo puts both back.
$setFile([]); $sent = []; require_once $app . '/lib/Releases.php';
$hasR2 = method_exists('QueueReview', 'cleanBacklog') && method_exists('QueueReview', 'flowSwitch');
$fh = fn () => method_exists('Releases', 'frontHold') && Releases::frontHold($pdo); $so = fn () => method_exists('QueueReview', 'switchOpen') && QueueReview::switchOpen($pdo);
$pdo->exec("CREATE TABLE IF NOT EXISTS site_release_settings (k VARCHAR(80) PRIMARY KEY, v TEXT NULL)");
$pdo->exec("CREATE TABLE IF NOT EXISTS db_copies (id INT AUTO_INCREMENT PRIMARY KEY)");
$child = function (int $parent, string $src, string $what) use ($pdo, $pm) { $x = GaugeTasks::add($pdo, 'area:records', $what, 'w', $src . $parent . ')', $pm, 1, '', 'work', $parent); $pdo->prepare("UPDATE control_gauge_tasks SET review_at = NULL, review_why = '', session = '' WHERE id = ?")->execute([$x]); return $x; };
$open = fn (int $x) => ($r = $row($x)) && $r['cleared_at'] === null && $r['undone_at'] === null;
// (a) the stall step: a real ticket past its stall hours
$s1 = $mk('E2E flow r2: a ticket stalled at Building'); $pdo->prepare("UPDATE control_gauge_tasks SET stage_at = UTC_TIMESTAMP() - INTERVAL 30 HOUR, at = UTC_TIMESTAMP() - INTERVAL 30 HOUR, priority = 3 WHERE id = ?")->execute([$s1]);
$kids = fn (int $x) => (int) $pdo->query("SELECT COUNT(*) FROM control_gauge_tasks WHERE parent_id = " . $x . " AND source LIKE '" . TeamRunner::PM_SOURCE . "%'")->fetchColumn();
$pmRole = ['slug' => 'project-manager', 'name' => 'Project Manager', 'id' => 8, 'status' => 'active', 'kind' => 'agent', 'acts_level' => 'executive', 'dept' => 'operations', 'depts' => ''];
$sa = ''; try { $sa = TeamRunner::run($pdo, $row($s1), 'stall', $pmRole); } catch (Throwable $x) { $sa = 'threw: ' . $x->getMessage(); }
$said = (int) $pdo->query("SELECT COUNT(*) FROM team_runs WHERE task_id = " . $s1 . " AND step = 'stall' AND did LIKE 'Said the stall on the ticket%'")->fetchColumn();
$t('flow r2', 'the stall step says the stall on the ticket (a run and its History line) and opens no Unstick ticket', $kids($s1) === 0 && $said === 1, [$sa, $kids($s1), $said]);
$sb = ''; try { $sb = TeamRunner::run($pdo, $row($s1), 'stall', $pmRole); } catch (Throwable $x) { $sb = 'threw: ' . $x->getMessage(); }
$t('flow r2', '… said once per stage: the next run opens nothing and says nothing new', $kids($s1) === 0 && (int) $pdo->query("SELECT COUNT(*) FROM team_runs WHERE task_id = " . $s1 . " AND step = 'stall' AND did LIKE 'Said the stall%'")->fetchColumn() === 1, [$sb]);
// (b) the clean
$root = $mk('E2E flow r2: a real ticket, open'); $done = $mk('E2E flow r2: a real ticket, done'); $pdo->prepare('UPDATE control_gauge_tasks SET cleared_at = UTC_TIMESTAMP() WHERE id = ?')->execute([$done]);
$u1 = $child($root, TeamRunner::PM_SOURCE, 'Unstick task #' . $root . ': E2E'); $p1 = $child($root, TeamRunner::PRIVACY_SOURCE, 'Privacy check of task #' . $root . ': E2E');
$u2 = $child($done, TeamRunner::PM_SOURCE, 'Unstick task #' . $done . ': E2E');
$u3 = $child($root, TeamRunner::PM_SOURCE, 'Unstick task #' . $root . ': E2E, its release in flight'); $pdo->prepare("UPDATE control_gauge_tasks SET stage = 'implementation', rel = 'e2e-u3.zip' WHERE id = ?")->execute([$u3]);
$d1 = $mk('E2E flow r2: the same title twice'); $d2 = GaugeTasks::add($pdo, 'area:records', 'E2E flow r2: made before the duplicate check', 'w', 's', $pm, 1); $pdo->prepare("UPDATE control_gauge_tasks SET what = 'E2E flow r2: the same title twice', review_at = NULL, review_why = '' WHERE id = ?")->execute([$d2]);   // made before the check that stops it (#767, #1138)
$p1b = $child($u1, TeamRunner::PRIVACY_SOURCE, 'Privacy check of task #' . $u1 . ': E2E nested');
$res = ''; try { $res = $hasR2 ? QueueReview::cleanBacklog($pdo) : ''; } catch (Throwable $x) { $res = 'threw: ' . $x->getMessage(); }
$r = fn (int $x) => $row($x);
$t('flow r2', 'an Unstick ticket and a privacy check of an open ticket are consolidated into it; the check is carried onto it as History', !$open($u1) && (int) $r($u1)['merged_into'] === $root && !$open($p1) && (int) $r($p1)['merged_into'] === $root
    && (int) $pdo->query("SELECT COUNT(*) FROM control_log WHERE what LIKE 'Task #" . $root . ": its privacy and 0066 check (task #" . $p1 . ")%'")->fetchColumn() === 1, [$res, $r($u1)['merged_into'] ?? null, $r($p1)['merged_into'] ?? null]);
$t('flow r2', 'an Unstick ticket of a closed ticket is retired as History; a nested check goes to the real root', !$open($u2) && $r($u2)['retired_at'] !== null && !$open($p1b) && (int) $r($p1b)['merged_into'] === $root, [$r($u2)['retired_at'] ?? null, $r($p1b)['merged_into'] ?? null]);
$t('flow r2', 'the same title twice: the newer is consolidated into the oldest (#1138 into #767); one with its release in flight is kept', !$open($d2) && (int) $r($d2)['merged_into'] === $d1 && $open($d1) && $open($u3) && $open($root), [$d1, $d2, $r($d2)['merged_into'] ?? null]);
$endRec = (string) $pdo->query("SELECT what FROM control_log WHERE what LIKE 'Task #1126: The backlog%' ORDER BY id DESC LIMIT 1")->fetchColumn();
$t('flow r2', 'the counts before and after and the like kinds are recorded on #1126; the clean runs once', (bool) preg_match('/open \d+ → \d+ \(Unstick \d+ → 1, privacy \d+ → 0/', $endRec) && str_contains($endRec, 'like kinds')
    && $hasR2 && QueueReview::cleanBacklog($pdo) === '' && $hasR2 && QueueReview::backlogGroups($pdo, false) !== [], mb_substr($endRec, 0, 300));
$undo = $hasR2 ? QueueReview::undoApply($pdo, QueueReview::BACKLOG_KEY, 'E2E') : '';
$t('flow r2', 'its Undo puts every ticket back open as it stood', $open($u1) && $open($p1) && $open($u2) && $open($d2) && $open($p1b) && $r($u2)['retired_at'] === null && $r($u1)['merged_into'] === null, $undo);
// (c) the switch
$pv = $mk('E2E flow r2: a proving ticket'); $out2 = $mk('E2E flow r2: a ticket the proving set paused');
$setFile([$pv]);
$pdo->prepare("UPDATE control_gauge_tasks SET review_at = UTC_TIMESTAMP(), review_why = ? WHERE id = ?")->execute([QueueReview::PROVING . ' (releases/proving-set.json): agents work only its tickets (#' . $pv . ') until they reach Done on live; this ticket waits. Undo: unreview.', $out2]);
$sent = []; $w0 = TaskCall::start($pdo, $out2, 'apply');
$mvSw = function (string $act, array $set = []) use ($mv, $pdo) { return $mv(['session' => 'Session (CEO E2E)', 'id' => 1126, 'flow_switch' => $act, 'set' => $set]); };
QueueReview::$setIds = null; $pdo->exec("CREATE TABLE IF NOT EXISTS control_gauge_task_git (n INT PRIMARY KEY, task_id INT NULL, result VARCHAR(400) NULL, at DATETIME NULL)");
$lo = $mvSw('open', [$pv]); QueueReview::$setIds = null; $ids = QueueReview::setIds();
$sent = []; $w1 = TaskCall::start($pdo, $out2, 'apply');
$t('flow r2', 'the switch (one move): the set\'s review is lifted, the set reads empty at once, and the paused ticket\'s call starts', $w0 !== '' && $ids === [] && $row($out2)['review_at'] === null && $w1 === '' && count($callOf($out2, 'apply')) === 1, [$lo, $w0, $w1, $ids]);
$t('flow r2', '… front-end releases hold at Ready to publish; monitoring is not touched (the before-and-after check\'s switch as it was)', $fh() && defined('Releases::FRONT_HOLD') && !Releases::agentWaitAsksFounder(Releases::FRONT_HOLD . ' x'), $lo);
$pdo->prepare("UPDATE control_gauge_tasks SET session = '' WHERE id = ?")->execute([$out2]);
$lu = $mvSw('undo'); QueueReview::$setIds = [$pv];
$t('flow r2', 'its one Undo puts back the review pause and the front-end hold as they were', ($row($out2)['review_at'] ?? null) !== null && !$fh() && !$so(), $lu);
$lt = $mvSw('open', [$pv]) . ' | ' . $mvSw('front-off'); $fo = $fh(); $lt .= ' | ' . $mvSw('front-on') . ' | ' . $mvSw('undo');
$t('flow r2', 'it opens again after an Undo; Jason\'s front-off lifts only the front-end hold, front-on is its Undo', !$fo && !$so() && !$fh(), $lt);
$pdo->prepare("UPDATE control_gauge_tasks SET session = 'PM task call (call-other) ', review_at = NULL WHERE id = ?")->execute([$out2]);
$lx = ''; try { $lx = $mv(['session' => 'PM task call (1-1)', 'id' => 1126, 'flow_switch' => 'open']); } catch (Throwable $x) { $lx = $x->getMessage(); }
$t('flow r2', 'a task call never flips the switch', !$so(), $lx);
$setFile([]);

// ---------------------------------------------------------------- critical now: a ticket entering Critical is taken and called at once (#1126)
// The Founder's ruling (#1126 move 10376): "the moment we discuss work and I authorize it as critical I dont want any stalls or waiting around
// actions. The PM should immediately accept a critical ticket and start its processing"; the CEO's correction: the trigger is the Critical state
// itself, whoever or whatever sets it. On live, #1200 was set Critical at 11:48:24 UTC (move 10373): its scope call was refused by a proving-set
// read 10 seconds stale, nothing was said, and the drain would have checked it again only after an hour. Here, on the move itself: the PM has it,
// its scope call (decisions, scope, expectations) is sent, even outside the proving set, and pm-task.yml lets a Critical call through.
$sent = []; $hasCrit = method_exists('QueueDispatch', 'onCritical');
$c1 = GaugeTasks::add($pdo, 'area:records', 'E2E critical now: a ticket set Critical', 'the chain test', 's', $pm, 1);
$pdo->prepare("UPDATE control_gauge_tasks SET owner = '', session = '', review_at = NULL, review_why = '', goal = '', done_when = '', hold = 'Still missing: a goal', hold_at = UTC_TIMESTAMP() WHERE id = ?")->execute([$c1]);
$sent = []; $setFile([999999]);   // a proving set in force that doesn't name it (the stale read #1200 met)
$t0 = microtime(true); $lc = $mv(['session' => 'Session (CEO E2E)', 'id' => $c1, 'level' => 'critical']); $secs = microtime(true) - $t0;
$rc = $row($c1); $sc1 = $callOf($c1, 'scope');
$t('critical now', 'the move that sets it Critical is the event: the Project Manager has it and its scope call is sent within a minute (no drain, no timer)', $hasCrit && $secs < 60
    && str_starts_with((string) $rc['owner'], 'system · ') && count($sc1) === 1 && str_starts_with((string) $rc['session'], TaskCall::AS_PREFIX), [$lc, $rc['owner'] ?? null, $rc['session'] ?? null, $kinds()]);
$t('critical now', '… even while a proving set that doesn\'t name it is in force: the call carries critical, and pm-task.yml\'s gate runs it', !empty($sc1[0]['critical'])
    && str_contains((string) @file_get_contents(dirname(__DIR__, 2) . '/.github/workflows/pm-task.yml'), "crit or not ids"), $sc1[0] ?? null);
$t('critical now', '… and its dispatch carries at most 10 properties, the most GitHub takes (#1200\'s first was refused: "12 were supplied")', $sc1 && count($sc1[0]) <= 10, array_keys($sc1[0] ?? []));
$rec = (string) $pdo->query("SELECT body FROM control_ticket_sessions WHERE task_id = " . $c1 . " AND kind = 'decision' AND body LIKE 'Critical: %' ORDER BY id DESC LIMIT 1")->fetchColumn();
$t('critical now', 'what happened is recorded on the ticket: taken at once, its call running', str_contains($rec, 'taken at once by system · ') && str_contains($rec, 'Its call is running now: ' . TaskCall::AS_PREFIX), $rec);
if ($sc1) $end($c1, $sc1[0], 'done', 'scope filled');
// #1200's state on live: Critical since 11:48 UTC, nobody has it, no call (the old path's refusal). Set Critical again: the event again, its call starts now
$c5 = GaugeTasks::add($pdo, 'area:records', 'E2E critical now: Critical, never called (#1200)', 'the chain test', 's', $pm, 1);
$pdo->prepare("UPDATE control_gauge_tasks SET owner = '', session = '', review_at = NULL, review_why = '', goal = '', level = 'critical', priority = 1, hold = 'Still missing: a goal', hold_at = UTC_TIMESTAMP() WHERE id = ?")->execute([$c5]);
$sent = []; $lc2 = $mv(['session' => 'Session (CEO E2E)', 'id' => $c5, 'level' => 'critical']);
$t('critical now', 'a ticket already Critical with nothing running (#1200), set Critical again: taken and its call started at once', count($callOf($c5, 'scope')) === 1 && str_contains($lc2, 'Critical already') && str_starts_with((string) $row($c5)['owner'], 'system · '), [$lc2, $kinds()]);
$rn = $row($c1); $pdo->prepare("UPDATE control_gauge_tasks SET session = 'Session (someone)' WHERE id = ?")->execute([$c1]); $sent = []; $lc6 = $mv(['session' => 'Session (CEO E2E)', 'id' => $c1, 'level' => 'critical']);
$t('critical now', '… one with a call or session on it is left to it (no second call)', $sent === [] && str_contains($lc6, 'Critical already'), [$lc6, $kinds()]);
// the code sets it (a live alarm, SystemTickets): the same event, whoever sets it; not tied to the expedite flag
$c3 = GaugeTasks::add($pdo, 'area:records', 'E2E critical now: the code sets it Critical', 'the chain test', 's', $pm, 1);
$pdo->prepare("UPDATE control_gauge_tasks SET owner = '', session = '', review_at = NULL, review_why = '', goal = '', expedited_at = NULL WHERE id = ?")->execute([$c3]);
$sent = []; $lc3 = QueueTruth::set($pdo, $c3, 'critical', 'system · the alarms (E2E)', 'live harm that stays down');
$t('critical now', 'the code setting it Critical (a live alarm), not expedited: the same, its first call starts at once', count($callOf($c3, 'scope')) === 1 && str_starts_with((string) $row($c3)['owner'], 'system · '), [$lc3, $kinds()]);
// not Critical: the proving set still holds a ticket it doesn't name (nothing else widened)
$c4 = GaugeTasks::add($pdo, 'area:records', 'E2E critical now: an urgent ticket outside the set', 'the chain test', 's', $pm, 1);
$pdo->prepare("UPDATE control_gauge_tasks SET owner = '', session = '', review_at = NULL, review_why = '', goal = '' WHERE id = ?")->execute([$c4]);
$sent = []; $mv(['session' => 'Session (CEO E2E)', 'id' => $c4, 'level' => 'urgent']); $w4 = TaskCall::start($pdo, $c4, 'scope');
$t('critical now', 'an Urgent ticket outside the proving set still gets no call (only Critical passes it)', $callOf($c4, 'scope') === [] && (str_starts_with($w4, 'outside the proving set') || str_starts_with($w4, 'under review (Proving set')), [$w4, $kinds()]);
$setFile([]);

// ---------------------------------------------------------------- flow r3: the real API balance and guard rails on harm (#1126 r3; decisions/0183 §4.2-4.4, §5)
// Jason's ruling (move 10332): "We watch our money/spend and ensure we are profitable and not spending money we dont have or earmarked for something
// else", and guard rails "to keep overspending or out of bounds processes or routines from causing our system/platform harm". Before r3 the site knew no
// balance (#1126 move 10353): nothing stopped at a floor, allocations were never set against real money, and a loop, a repeated failure or a call
// costing far past its kind's norm ran on until a person saw it. Here: the Founder's console reading by migration, less the spend logged since
// (promotional first, until it expires); the $2 floor stops the site's AI and batches with the reason; allocations over the balance open a ticket in
// the CFO's lane; a runaway loop, a repeated failure and a cost past 2× the norm each pause only the offender, open a ticket in the COO's lane, and
// lift when it closes. Nothing goes to the Founder (move 10368).
$hasBal = class_exists('ApiBalance') || is_file($app . '/lib/ApiBalance.php'); $hasGuard = is_file($app . '/lib/FlowGuard.php');
if ($hasBal) require_once $app . '/lib/ApiBalance.php'; if ($hasGuard) require_once $app . '/lib/FlowGuard.php';
require_once $app . '/lib/Thresholds.php';
$pdo->exec("CREATE TABLE IF NOT EXISTS ai_jobs (id INT AUTO_INCREMENT PRIMARY KEY, kind VARCHAR(40) NOT NULL DEFAULT '', cost_micros BIGINT NOT NULL DEFAULT 0, created_at DATETIME NOT NULL)");
$pdo->exec("CREATE TABLE IF NOT EXISTS site_release_settings (k VARCHAR(40) NOT NULL PRIMARY KEY, v TEXT NOT NULL)");
$pdo->exec("DELETE FROM ai_jobs"); $pdo->exec("DELETE FROM ai_batches");
$mig = $app . '/migrations/2026-12-12_api_balance_reading_1126.sql';
$runSql = function (string $f) use ($pdo) { $sql = (string) @file_get_contents($f); if ($sql === '') return false; foreach (array_filter(array_map('trim', preg_split('/;\s*\n/', preg_replace('/^--.*$/m', '', $sql)))) as $q) $pdo->exec($q); return true; };
$ran = $runSql($mig) && $runSql($mig);   // safe twice
$bal = function () use ($pdo, $hasBal) { if (!$hasBal) return null; ApiBalance::forget(); return ApiBalance::report($pdo); };
if ($hasBal) ApiBalance::$now = (int) strtotime('2026-12-12 12:30:00 UTC');
$b0 = $bal();
$t('flow r3', '(a) the Founder\'s console reading is recorded by migration, once though run twice: promotional $24.63 to 2026-12-27 14:12 UTC, purchased $12.92, auto-reload off', $ran && $b0 && $b0['known'] && count(ApiBalance::readings($pdo)) === 1
    && abs($b0['balance'] - 37.55) < 0.001 && ($b0['reading']['promo_expires'] ?? '') === '2026-12-27 14:12:00' && empty($b0['reading']['auto_reload']), $b0);
$pdo->exec("INSERT INTO ai_jobs (kind, cost_micros, created_at) VALUES ('guide_draft', 3000000, '2026-12-12 09:00:00'), ('guide_draft', 5000000, '2026-12-12 11:00:00')");
$pdo->exec("INSERT INTO ai_batches (ticket, status, est_micros, cost_micros, created_at) VALUES (1, 'sent', 1000000, NULL, '2026-12-12 11:30:00')");
$b1 = $bal();
$t('flow r3', '… less the spend logged since it (the site\'s AI and the batch\'s reserve; not what came before), the promotional credit first', $b1 && abs($b1['spent'] - 6.0) < 0.001 && abs($b1['promo_left'] - 18.63) < 0.001 && abs($b1['purchased_left'] - 12.92) < 0.001 && abs($b1['balance'] - 31.55) < 0.001, $b1);
if ($hasBal) ApiBalance::$now = (int) strtotime('2026-12-28 00:00:00 UTC');
$pdo->exec("INSERT INTO ai_jobs (kind, cost_micros, created_at) VALUES ('guide_draft', 2000000, '2026-12-27 20:00:00')");
$b2 = $bal();
$t('flow r3', '… once the promotional credit expires (Dec 27, 14:12 UTC) it counts for nothing, and later spend comes off the purchased credit', $b2 && $b2['promo_expired'] && $b2['promo_left'] == 0.0 && abs($b2['purchased_left'] - 10.92) < 0.001, $b2);
if ($hasBal) ApiBalance::$now = (int) strtotime('2026-12-12 12:30:00 UTC');
$pdo->exec("DELETE FROM ai_jobs WHERE created_at > '2026-12-13'");
$t('flow r3', 'the floor is a Thresholds setting, $2 by default (0183 §4.3)', isset(Thresholds::GATES['api_floor_usd']) && (float) Thresholds::get($pdo, 'api_floor_usd') === 2.0 && $b1 && (float) $b1['floor'] === 2.0);
// the earmarks: the allocations the system holds (ai_month_usd $40, the Batch API's $50), against the balance above the floor: over, so a CFO-lane ticket
$cfo = fn (string $title) => $pdo->query("SELECT * FROM control_gauge_tasks WHERE what = " . $pdo->quote($title) . " ORDER BY id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC) ?: null;
$w1 = $hasBal ? ApiBalance::stopWhy($pdo) : 'no ApiBalance';
$ov = $cfo('Guard rail: the AI allocations are over the API balance');
$earm = $b1 ? array_column($b1['earmarks'], 'key') : [];
$t('flow r3', 'earmarks are read from each service\'s allocation (ai_month_usd, the Batch API\'s cap); over the balance above the floor, one ticket opens in the CFO\'s lane and spend isn\'t stopped', $b1 && $earm === ['ai_month_usd', 'batch'] && !empty($b1['over'])
    && $w1 === '' && $ov && (string) $ov['lane'] === 'accounting-manager' && (string) ($ov['level'] ?? '') !== 'critical' && $ov['cleared_at'] === null, [$earm, $b1['over'] ?? null, $w1, $ov['lane'] ?? null]);
if ($hasBal) { ApiBalance::forget(); ApiBalance::stopWhy($pdo); }
$t('flow r3', '… once: asked again, the same ticket stands', (int) $pdo->query("SELECT COUNT(*) FROM control_gauge_tasks WHERE what = 'Guard rail: the AI allocations are over the API balance'")->fetchColumn() === 1);
// the floor reached: a new reading under it; the site's AI and the batch stop with the reason; one CFO-lane ticket; a reading above lifts it and the ticket closes by itself
if ($hasBal) ApiBalance::addReading($pdo, 0.0, null, 1.50, false, 'E2E', (int) strtotime('2026-12-12 12:20:00 UTC'));
$w2 = $hasBal ? (ApiBalance::forget() ?? ApiBalance::stopWhy($pdo)) : '';
$bs = BatchRun::submitDraft($pdo, 1, ['ticket' => 1], 5.0, 'pm', 'e2e-floor');
$fl = $cfo('Guard rail: the API balance is at its floor');
$t('flow r3', 'the floor reached ($1.50 left): the site\'s AI and Batch sends stop with the reason, and one ticket opens in the CFO\'s lane, never the Founder', str_starts_with($w2, 'paused: the API balance is $1.50, at or under its floor of $2.00')
    && str_contains($bs, 'the API balance is $1.50') && $fl && (string) $fl['lane'] === 'accounting-manager' && (string) ($fl['level'] ?? '') !== 'critical', [$w2, $bs, $fl['lane'] ?? null]);
if ($hasBal) ApiBalance::addReading($pdo, 20.0, null, 12.92, false, 'E2E', (int) strtotime('2026-12-12 12:25:00 UTC'));
$w3 = $hasBal ? (ApiBalance::forget() ?? ApiBalance::stopWhy($pdo)) : 'x'; $fl2 = $fl ? $row((int) $fl['id']) : null;
$t('flow r3', '… a new reading above it lifts the stop at once, and the floor\'s ticket closes by itself', $w3 === '' && $fl2 && $fl2['cleared_at'] !== null, [$w3, $fl2['done_how'] ?? null]);
// (b) guard rails on harm: each pauses only the offender, opens one ticket in the COO's lane, and lifts when that ticket closes
$setFile([]); $pdo->exec("UPDATE control_gauge_tasks SET session = '' WHERE session LIKE 'PM task call (%'"); TaskCall::$claims = fn () => null;
$called = function (int $x, string $kind, string $call) use ($pdo, $pm) { QueueDispatch::record($pdo, $x, $pm, 'decision', 'Called a task session (' . $kind . ', call ' . $call . '): repository_dispatch pm-task; model opus, effort medium (Thresholds task_tier_' . $kind . ' 4, #1126).', 'project-manager'); };
$guardT = fn (string $k) => $hasGuard ? FlowGuard::get($pdo, $k) : null;
$g1 = $mk('E2E flow r3: a runaway apply loop'); $g2 = $mk('E2E flow r3: its neighbour'); $setFile([$g1, $g2]);
$pdo->prepare("UPDATE control_gauge_tasks SET stage_at = DATE_SUB(UTC_TIMESTAMP(), INTERVAL 1 HOUR) WHERE id IN (?, ?)")->execute([$g1, $g2]);
for ($k = 0; $k < 6; $k++) { $called($g1, 'apply', $g1 . '-loop' . $k); }
if ($hasGuard) FlowGuard::forget();
$sent = []; $wl = TaskCall::start($pdo, $g1, 'apply'); $wn = TaskCall::start($pdo, $g2, 'apply');
$gl = $guardT('guard:t:' . $g1); $cl = $gl ? $row((int) $gl['cause']) : null;
$t('flow r3', '(b) a runaway loop (six apply calls at Building, no stage move): that ticket alone is paused, not Delayed and not counted; its neighbour\'s apply starts', str_starts_with($wl, 'paused: guard rail (a runaway loop') && $callOf($g1, 'apply') === [] && $dl($g1) === null
    && TaskCall::failures($pdo, $g1) === 0 && $helpOpen($g1) === 0 && $wn === '' && count($callOf($g2, 'apply')) === 1, [$wl, $wn, $kinds()]);
$t('flow r3', '… why is recorded on it, and one ticket opens in the COO\'s lane (the Project Manager\'s), never the Founder', $cl && (string) $cl['lane'] === 'project-manager' && (string) ($cl['level'] ?? '') !== 'critical'
    && (int) $pdo->query("SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = " . $g1 . " AND body LIKE 'Guard rail tripped: a runaway loop%'")->fetchColumn() === 1, [$cl['lane'] ?? null, $cl['what'] ?? null]);
if ($cl) $pdo->prepare("UPDATE control_gauge_tasks SET cleared_at = UTC_TIMESTAMP(), done_how = 'Escalation done: the loop\'s cause fixed' WHERE id = ?")->execute([(int) $cl['id']]);
$sent = []; $sw1 = $hasGuard ? FlowGuard::sweep($pdo) : [];
$lifted = (int) $pdo->query("SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = " . $g1 . " AND body LIKE 'Guard rail lifted: its ticket #%'")->fetchColumn(); $wl2 = TaskCall::start($pdo, $g1, 'apply');
$t('flow r3', '… its ticket closed: the pause lifts on the event (the sweep after a call\'s outcome), said on the ticket, and its calls are no longer refused by the guard', $guardT('guard:t:' . $g1) === null && $sw1 === ['guard:t:' . $g1] && $lifted === 1 && !str_starts_with($wl2, 'paused: guard rail'), [$sw1, $lifted, $wl2]);
foreach ([$g1, $g2] as $x) foreach ($callOf($x, 'apply') as $p) $end($x, $p, 'done', 'built');
// a cost past 2× its kind's norm: five done verify calls at $1.00 on other tickets, then one at $3.00
$cv = []; for ($k = 0; $k < 5; $k++) { $x = $mk('E2E flow r3: a verify at the norm ' . $k, 'confirmation'); $called($x, 'verify', $x . '-v' . $k); QueueDispatch::record($pdo, $x, TaskCall::AS_PREFIX . $x . '-v' . $k . ')', 'outcome', 'Task call ' . $x . '-v' . $k . ': done · verified (cost $1.00)', 'PM task call'); $cv[] = $x; }
$g3 = $mk('E2E flow r3: a verify costing past its norm', 'confirmation'); $setFile(array_merge([$g1, $g2, $g3], $cv)); $called($g3, 'verify', $g3 . '-vx');
QueueDispatch::record($pdo, $g3, TaskCall::AS_PREFIX . $g3 . '-vx)', 'outcome', 'Task call ' . $g3 . '-vx: done · verified (cost $3.00)', 'PM task call');
$gc = $guardT('guard:t:' . $g3); $cc = $gc ? $row((int) $gc['cause']) : null;
$t('flow r3', 'a verify costing $3.00, past 2× its kind\'s norm ($1.00 a done call): that ticket alone is paused, one COO-lane ticket; the norm\'s tickets are not', $gc && str_contains((string) $gc['why'], 'cost $3.00') && $cc && (string) $cc['lane'] === 'project-manager'
    && $guardT('guard:t:' . $cv[0]) === null && str_starts_with(TaskCall::start($pdo, $g3, 'verify'), 'paused: guard rail'), [$gc, $cc['lane'] ?? null]);
// a repeated failure: one kind (mockup) failing on three tickets in a row pauses that kind alone
$gf = []; for ($k = 0; $k < 3; $k++) { $x = $mk('E2E flow r3: a mockup failing ' . $k, 'planning'); $called($x, 'mockup', $x . '-m'); QueueDispatch::record($pdo, $x, TaskCall::AS_PREFIX . $x . '-m)', 'outcome', 'Task call ' . $x . '-m: failed · its check failed', 'PM task call'); $gf[] = $x; }
$setFile(array_merge([$g1, $g2, $g3], $cv, $gf)); $gk = $guardT('guard:k:mockup'); $ck = $gk ? $row((int) $gk['cause']) : null;
$t('flow r3', 'mockup calls failing on three tickets in a row: that kind alone is paused (one COO-lane ticket); other kinds still start', $gk && str_contains((string) $gk['why'], 'repeated failure') && $ck && (string) $ck['lane'] === 'project-manager'
    && ($hasGuard && str_starts_with(FlowGuard::pausedWhy($pdo, $g2, 'mockup'), 'paused: guard rail')) && ($hasGuard && FlowGuard::pausedWhy($pdo, $g2, 'apply') === ''), [$gk, $ck['lane'] ?? null]);
$pdo->exec("DELETE FROM site_release_settings WHERE k LIKE 'guard:%'"); if ($hasBal) ApiBalance::$now = null; $setFile([]);

// ---------------------------------------------------------------- flow r4: cost, caching, priority × stage × condition (#1126 r4)
// decisions/0183 §4.6, §9 and its note of 2026-12-12 (afternoon), items 1-3, 5, 7; and two lessons of the day first (the CEO's brief):
// GitHub's 10-property limit on a dispatch (r1's fix silently blocked every agent call from 10:44 to 12:23 UTC) and the proving set
// never read stale (#1200's Critical call refused at 11:48:24 by a copy ten seconds old, move 10378).
$hasFm = is_file($app . '/lib/FlowMeasures.php'); if ($hasFm) require_once $app . '/lib/FlowMeasures.php';
require_once $app . '/lib/AiClient.php'; require_once $app . '/lib/DocsRepo.php';
// lesson 1: every kind's dispatch, Critical, with its model and effort, within GitHub's 10 client_payload properties
$big = []; $was = TaskCall::$sender; TaskCall::$sender = function (string $ev, array $p) use (&$big) { $big[] = $p; return ''; };
foreach (array_keys(TaskCall::KINDS) as $k) TaskCall::send(1, $k, '1-x', TaskCall::AS_PREFIX . '1-x)', 'brief', ['claude-opus-5-5', 'xhigh'], true);
TaskCall::$sender = $was; $over = array_values(array_filter($big, fn ($p) => count($p) > 10));
$t('flow r4', 'lesson: every kind of call\'s dispatch, Critical and carrying its model and effort, has at most 10 properties (GitHub refuses more; r1\'s fix blocked every agent call 10:44-12:23 UTC)', count($big) === count(TaskCall::KINDS) && $over === []
    && !array_filter($big, fn ($p) => ($p['kind'] ?? '') === 'verify' && ($p['read'] ?? 'verify') !== 'verify'), array_map(fn ($p) => ($p['kind'] ?? '?') . ':' . count($p), $over));
// lesson 2: the proving set read fresh before any refusal: the file on main changes; a copy kept from a moment before never refuses the new ticket
$ps = [$g1]; $fetches = 0;
DocsRepo::$fake = function (string $m, string $url, $json) use (&$ps, &$fetches) { $fetches++; $body = json_encode(['tickets' => $ps]);
    return str_contains($url, 'api.github.com') ? [200, json_encode(['encoding' => 'base64', 'content' => base64_encode($body)])] : [200, $body]; };
QueueReview::$setIds = null; DocsRepo::forget(QueueReview::SET_PATH);
$w1 = QueueReview::outsideSet($g2);   // read and kept: [$g1]
$ps = [$g1, $g2];                        // #1200's case: added to the file seconds after
$w2 = QueueReview::outsideSet($g2); $w3 = QueueReview::outsideSet($g3);
$t('flow r4', 'lesson: a ticket added to releases/proving-set.json is never refused on a kept copy of the file (main\'s copy is read before any refusal)', str_starts_with($w1, 'outside the proving set') && $w2 === '' && str_starts_with($w3, 'outside the proving set'), [$w1, $w2, $w3]);
DocsRepo::$fake = $docsCopy; DocsRepo::forget(QueueReview::SET_PATH); $setFile([]);

// the CEO's stall of 12:52 UTC: #1200, Critical, sat Ready to run at Building from 12:32 with no call after its collect call ended done
$fc = $mk('E2E flow r4: a Critical ticket whose collect call just set its plan'); $setFile([]);
$pdo->prepare("UPDATE control_gauge_tasks SET priority = 1, level = 'critical', in_scope = 'app/lib/Foo.php', build_brief = 'Set Foo::A to 3 in app/lib/Foo.php.' WHERE id = ?")->execute([$fc]);
QueueDispatch::record($pdo, $fc, $pm, 'decision', DraftCheck::PLAN . 'app/lib/Foo.php', 'project-manager');
$called($fc, 'collect', $fc . '-c1'); $pdo->prepare("UPDATE control_gauge_tasks SET session = ? WHERE id = ?")->execute([TaskCall::AS_PREFIX . $fc . '-c1)', $fc]);
$sent = []; QueueDispatch::record($pdo, $fc, TaskCall::AS_PREFIX . $fc . '-c1)', 'outcome', 'Task call ' . $fc . '-c1: done · scope (1 site file) and build brief recorded', 'PM task call');
$t('flow r4', 'a collect call that ends done (its plan set) starts the apply on that event, never waiting for an hourly offer (#1200 sat Ready to run 20 minutes)', count($callOf($fc, 'apply')) === 1, [$kinds(), $row($fc)['session'] ?? null, QueueDispatch::ready($row($fc)), TaskCall::callKind($pdo, $fc, $fc . '-c1'), TaskCall::start($pdo, $fc, 'apply')]);
foreach ($callOf($fc, 'apply') as $p) $end($fc, $p, 'done', 'built');

// the CEO's second stall (#1200): an apply that named and landed its zip, then ran out of turns with no RESULT line, is judged by its evidence (done)
$o2 = []; exec('cd ' . escapeshellarg(dirname(__DIR__) . '/pm-task') . ' && python3 -m pytest -q test_outcome.py -k evidence 2>&1', $o2, $rc2);
$t('flow r4', 'an apply out of turns after its zip reached releases/inbox on main is done by its evidence, not failed into rework (#1200, call 1200-261212125405)', $rc2 === 0, implode("\n", array_slice($o2, -3)), $noPytest);

// (d) prompt caching: the fixed prefix (the system) gets one breakpoint; its reads are recorded and billed at the cache rate
$pdo->exec('DROP TABLE IF EXISTS ai_jobs');
$pdo->exec("CREATE TABLE ai_jobs (id INT AUTO_INCREMENT PRIMARY KEY, kind VARCHAR(40) NOT NULL DEFAULT '', ref_id INT NULL, provider VARCHAR(20) NOT NULL DEFAULT '', model VARCHAR(60) NOT NULL DEFAULT '', status VARCHAR(20) NOT NULL DEFAULT '',
    attempts INT NOT NULL DEFAULT 0, result MEDIUMTEXT NULL, error VARCHAR(500) NOT NULL DEFAULT '', tokens_in INT NOT NULL DEFAULT 0, tokens_out INT NOT NULL DEFAULT 0, cost_micros BIGINT NOT NULL DEFAULT 0,
    charged_to VARCHAR(20) NOT NULL DEFAULT '', created_by INT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, started_at DATETIME NULL, done_at DATETIME NULL)");
$cRan = true;   // the column is added by AiClient itself, in ai_jobs' own database (release #578 withdrew on a migration that ran on the main one)
$bodies = []; AiClient::$post = function (array $b) use (&$bodies) { $bodies[] = $b; return ['content' => [['type' => 'text', 'text' => 'ok']], 'stop_reason' => 'end_turn', 'usage' => ['input_tokens' => 100, 'output_tokens' => 50, 'cache_read_input_tokens' => 10000, 'cache_creation_input_tokens' => 0]]; };
$am = null; $aerr = ''; try { $am = AiClient::claudeMessage($pdo, 'pm_draft', ['model' => 'claude-opus-5-5', 'max_tokens' => 100, 'system' => 'The fixed rules.', 'messages' => [['role' => 'user', 'content' => 'one question']]]); } catch (Throwable $x) { $aerr = $x->getMessage(); }
$sys = $bodies[0]['system'] ?? null; $last = is_array($sys) ? end($sys) : null;
$want = (int) ceil(100 * 4.00 + 10000 * 4.00 * 0.05 + 50 * 20.00);   // $0.0034: 100 uncached, 10,000 read at 0.05×, 50 out
$job = $pdo->query("SELECT * FROM ai_jobs ORDER BY id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC) ?: [];
$t('flow r4', '(d) a call\'s fixed prefix (its system) carries one cache breakpoint, never the automatic one after the question (no write premium on bytes never read back)', is_array($last) && ($last['cache_control']['type'] ?? '') === 'ephemeral' && !isset($bodies[0]['cache_control'])
    && !str_contains((string) json_encode($bodies[0]['messages'] ?? []), 'cache_control'), [$aerr, $bodies[0] ?? null]);
$t('flow r4', '… its cache_read_input_tokens are recorded on the call (ai_jobs.tokens_cached) and billed at the cache rate, not left out', $cRan && $am && (int) $am['micros'] === $want && (int) ($job['tokens_cached'] ?? -1) === 10000 && (int) ($job['cost_micros'] ?? 0) === $want, [$aerr, $am['micros'] ?? null, $want, $job['tokens_cached'] ?? null]);
$bodies = []; try { AiClient::claudeMessage($pdo, 'pm_draft', ['model' => 'claude-opus-5-5', 'max_tokens' => 100, 'messages' => [['role' => 'user', 'content' => 'no fixed prefix']]]); } catch (Throwable $x) {}
[$breqs] = BatchRun::build(json_encode(['id' => 'b1', 'model' => 'claude-opus-5-5', 'system' => 'The batch\'s shared rules.', 'prompt' => 'one job', 'ticket' => 1]), 1, fn ($f) => null);
$bsys = $breqs[0]['params']['system'] ?? null;
$t('flow r4', '… a call with no fixed prefix is sent as it was; a batch\'s shared system is cached, and its reads cost the cache rate', !str_contains((string) json_encode($bodies[0] ?? []), 'cache_control')
    && is_array($bsys) && (end($bsys)['cache_control']['type'] ?? '') === 'ephemeral' && abs(BatchRun::cost('claude-opus-5-5', 0, 0, 1000000, 0) - 0.05 * (BatchRun::cost('claude-opus-5-5', 1000000, 0))) < 1e-9, [$bodies[0] ?? null, $breqs[0]['params'] ?? null]);
AiClient::$post = null;

// (c) cost per Done by kind and model, from the calls' own records (r3's verify calls: five at $1.00 and one at $3.00, model opus)
$cpd = $hasFm ? FlowMeasures::costPerDone($pdo) : null; $vo = $cpd['by']['verify|opus'] ?? null;
$t('flow r4', '(c) cost per Done by call kind and model, from the task calls\' records: the verify calls on opus, their count, cost and cost a done call', $vo && $vo['done'] >= 6 && $vo['usd'] >= 8.0 - 1e-9 && abs($vo['per_done'] - $vo['usd'] / $vo['done']) < 1e-3 && isset($cpd['per_done']), $cpd['by'] ?? null);

// the three separate fields and the conditions' ledger (note items 1, 3); stage time with Delayed and Escalated counted apart (item 5)
$T0 = time() - 7200; if ($hasFm) { FlowMeasures::$now = $T0 + 70 * 60; FlowMeasures::forget(); }
$pdo->prepare("REPLACE INTO site_release_settings (k, v) VALUES ('flow:watch_from', ?)")->execute([(string) ($T0 - 4 * 3600)]);
$fw = $mk('E2E flow r4: a Critical build, delayed half an hour', 'planning'); $fe = $mk('E2E flow r4: an Urgent ticket escalated', 'building'); $fo = $mk('E2E flow r4: an old Critical ticket, open before the watch', 'building');
$pdo->prepare("UPDATE control_gauge_tasks SET at = ?, priority = 1 WHERE id = ?")->execute([gmdate('Y-m-d H:i:s', $T0), $fw]);
$pdo->prepare("INSERT INTO control_gauge_task_moves (task_id, at, tz, from_stage, to_stage, who, why) VALUES (?, ?, '', 'planning', 'building', 'system', 'e2e')")->execute([$fw, gmdate('Y-m-d H:i:s', $T0 + 600)]);
$pdo->prepare("UPDATE control_gauge_tasks SET stage = 'building' WHERE id = ?")->execute([$fw]);
$pdo->prepare("UPDATE control_gauge_tasks SET at = ?, priority = 1 WHERE id = ?")->execute([gmdate('Y-m-d H:i:s', $T0 - 5 * 3600), $fo]);
$pdo->prepare("UPDATE control_gauge_tasks SET at = ?, priority = 2 WHERE id = ?")->execute([gmdate('Y-m-d H:i:s', $T0), $fe]);
TaskCall::delay($pdo, $fw, 'apply', 0, 'paused: Claude usage limit stopped the last call');
$pdo->prepare("UPDATE site_release_settings SET v = JSON_SET(v, '$.at', ?) WHERE k = ?")->execute([gmdate('Y-m-d H:i:s', $T0 + 1200), TaskCall::DELAYED . $fw]);
QueueDispatch::record($pdo, $fe, $pm, 'question', 'Help request: two apply calls failed in Building (e2e)', 'project-manager');
$pdo->prepare("UPDATE control_ticket_sessions SET at = ? WHERE task_id = ? AND body LIKE 'Help request: two apply%'")->execute([gmdate('Y-m-d H:i:s', $T0 + 70 * 60 - 3 * 3600), $fe]);
$cn = $hasFm ? FlowMeasures::conditions($pdo, [$fw, $fe, $fo]) : [];
$t('flow r4', 'condition is its own field: a capacity wait is Delayed (its reason), an open help request Escalated, the rest Moving', ($cn[$fw]['cond'] ?? '') === 'delayed:capacity' && ($cn[$fe]['cond'] ?? '') === 'escalated' && ($cn[$fo]['cond'] ?? '') === 'moving', $cn);
$sy = $hasFm ? FlowMeasures::sync($pdo, [['id' => $fw], ['id' => $fe], ['id' => $fo]]) : [];
TaskCall::undelay($pdo, $fw); if ($hasFm) FlowMeasures::$now = $T0 + 50 * 60;   // its wait ended at +50 min: 30 min Delayed
$sy2 = $hasFm ? FlowMeasures::sync($pdo, [['id' => $fw], ['id' => $fe], ['id' => $fo]]) : [];
$led = $hasFm ? $pdo->query("SELECT cond, start_at, end_at FROM control_ticket_conditions WHERE task_id = " . $fw)->fetchAll(PDO::FETCH_ASSOC) : [];
$t('flow r4', '… each condition\'s time is kept apart from the stage\'s: entered when it began, closed on its exit event', in_array('+' . $fw . ':delayed:capacity', $sy, true) && in_array('-' . $fw . ':delayed:capacity', $sy2, true)
    && count($led) === 1 && $led[0]['start_at'] === gmdate('Y-m-d H:i:s', $T0 + 1200) && $led[0]['end_at'] === gmdate('Y-m-d H:i:s', $T0 + 3000), [$sy, $sy2, $led]);
if ($hasFm) { FlowMeasures::$now = $T0 + 70 * 60; FlowMeasures::forget(); }
$bd = $hasFm ? FlowMeasures::board($pdo) : []; $bw = array_values(array_filter($bd, fn ($b) => $b['id'] === $fw))[0] ?? null;
$t('flow r4', 'stage time is work time: Critical at Build for 60 min, 30 of them Delayed, counts 30 against its expected 15 (the seed from 0183\'s table 2), past it', $bw && abs($bw['min'] - 30.0) < 0.01 && (int) $bw['expected'] === 15 && $bw['from'] === 'seed' && $bw['over'] === 'stage', $bw);
$pdo->prepare("UPDATE control_ticket_sessions SET at = ? WHERE kind = 'decision' AND body LIKE 'Guard rail tripped:%'")->execute([gmdate('Y-m-d H:i:s', $T0 + 70 * 60)]);   // #2423: r3's trip is on this clock's day: from 00:00 to 00:50 UTC it was the day after
$trip0 = $hasFm ? FlowMeasures::watch($pdo) : [];
$gs = $hasGuard ? FlowGuard::get($pdo, 'guard:s:' . $fw . ':building') : null; $cs = $gs ? $row((int) $gs['cause']) : null;
$ge = $hasGuard ? FlowGuard::get($pdo, 'guard:s:' . $fe . ':escalated') : null;
// #2031 (Jason, 2026-12-16: "a ticket should not spawn multiple tickets that clog the queue"): late is the ticket's condition and a record on it, no ticket
$t('flow r4', '… past its time trips the guard rail: its condition and a record on the ticket, no ticket opened (#2031), and it pauses nothing (its next call still starts)', $gs && $cs === null && (int) $gs['cause'] === 0 && str_contains((string) $gs['why'], 'past its expected 15 min')
    && (int) $pdo->query("SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = " . $fw . " AND body LIKE 'Past its time: Critical at Build%'")->fetchColumn() === 1 && FlowGuard::pausedWhy($pdo, $fw, 'apply') === '', [$trip0, $gs]);
$t('flow r4', 'Escalated past its expected time (Urgent: 2 h) trips to the COO\'s lane too; a ticket open before the watch began is shown, never tripped', $ge && str_contains((string) $ge['why'], 'Escalated for 180 min, past its expected 120')
    && !array_filter(array_keys(FlowGuard::all($pdo)), fn ($k) => str_starts_with($k, 'guard:s:' . $fo . ':')), [$trip0, $ge]);
$trip1 = $hasFm ? FlowMeasures::watch($pdo) : ['x'];
$pdo->prepare("INSERT INTO control_gauge_task_moves (task_id, at, tz, from_stage, to_stage, who, why) VALUES (?, ?, '', 'building', 'implementation', 'system', 'e2e')")->execute([$fw, gmdate('Y-m-d H:i:s', $T0 + 70 * 60)]);
$pdo->prepare("UPDATE control_gauge_tasks SET stage = 'implementation' WHERE id = ?")->execute([$fw]); if ($hasFm) FlowMeasures::watch($pdo);
$t('flow r4', '… once per ticket and stage (watched again, no second ticket); moved on to Implement, the key is free for its next stage', !in_array('guard:s:' . $fw . ':building', $trip1, true) && $hasGuard && FlowGuard::get($pdo, 'guard:s:' . $fw . ':building') === null
    && (int) $pdo->query("SELECT COUNT(*) FROM control_gauge_tasks WHERE what LIKE 'Guard rail: %past its Build time'")->fetchColumn() === 0, $trip1);
// the seed gives way to the measured norm: five Critical Plan stages of 8 minutes each finished
for ($k = 0; $k < 5; $k++) { $x = $mk('E2E flow r4: a Critical plan ' . $k, 'planning'); $pdo->prepare("UPDATE control_gauge_tasks SET at = ?, priority = 1 WHERE id = ?")->execute([gmdate('Y-m-d H:i:s', $T0), $x]);
    $pdo->prepare("INSERT INTO control_gauge_task_moves (task_id, at, tz, from_stage, to_stage, who, why) VALUES (?, ?, '', 'planning', 'building', 'system', 'e2e')")->execute([$x, gmdate('Y-m-d H:i:s', $T0 + 480)]); }
if ($hasFm) FlowMeasures::forget(); $ex = $hasFm ? FlowMeasures::expected($pdo, 1, 'planning') : null; $ex2 = $hasFm ? FlowMeasures::expected($pdo, 4, 'planning') : null;
$t('flow r4', 'each priority × stage\'s expected time starts from its seed and is replaced by the measured norm once five stages finish (Critical Plan: 8 min measured; Routine Plan still its 240 seed)', $ex && $ex['from'] === 'measured' && abs($ex['min'] - 8.0) < 0.01 && $ex2 && $ex2['from'] === 'seed' && (int) $ex2['min'] === 240, [$ex, $ex2]);
// §9: spinning, read by trend, to the COO's lane
$days = function (array $d, array $u) { $o = []; foreach ($d as $i => $n) $o[] = ['day' => 'd' . $i, 'done' => $n, 'usd' => $u[$i], 'repeat' => 0]; return $o; };
$s1 = $hasFm ? FlowMeasures::spinning($days([4, 4, 4, 3, 3, 3], [4, 4, 4, 6, 6, 6])) : ''; $s2 = $hasFm ? FlowMeasures::spinning($days([2, 2, 2, 4, 4, 4], [4, 4, 4, 4, 4, 4])) : 'x';
$tr = $hasFm ? FlowMeasures::trends($pdo, 7) : []; $today = end($tr) ?: [];
$gsp = $hasGuard ? FlowGuard::get($pdo, 'guard:s:spin') : null; $csp = $gsp ? $row((int) $gsp['cause']) : null;
$t('flow r4', '(e) spinning by trend: Done not rising while cost per Done isn\'t falling, or a repeat failure cause (r3\'s mockup trip today), trips to the COO\'s lane, never the Founder', str_contains($s1, 'not rising') && $s2 === '' && ($today['repeat'] ?? 0) >= 1
    && $csp && (string) $csp['lane'] === 'project-manager' && (string) ($csp['level'] ?? '') !== 'critical', [$s1, $s2, $today, $gsp]);
$pdo->exec("DELETE FROM site_release_settings WHERE k LIKE 'guard:%' OR k LIKE 'delayed:%' OR k = 'flow:watch_from'"); if ($hasFm) FlowMeasures::$now = null;

// ---------------------------------------------------------------- flow r5: the lessons of r3 and r4 first (#1126 r5)
// A ticket built in several releases (#1126: r1-r5) went to Confirmation when r3 (release #577) and again when r4b (#580) went live,
// and its verify judged the parts still to come (moves 10414, 10417). A release whose release.json says "more" is one part: it going
// live keeps the ticket at Building with no release named and no verify call; its last part, sent without "more", takes it on.
$sent = []; $setFile([]);
$mp = $mk('E2E flow r5: a ticket built in parts', 'implementation'); $zp = 'e2e-part1-' . $mp . '.zip';
$pdo->prepare('UPDATE control_gauge_tasks SET rel = ? WHERE id = ?')->execute([$zp, $mp]);
$pdo->prepare("INSERT INTO site_releases (zip_name, state, created_at, updated_at) VALUES (?, 'live', UTC_TIMESTAMP(), UTC_TIMESTAMP())")->execute([$zp]); $rp = (int) $pdo->lastInsertId();
$pdo->prepare('REPLACE INTO site_release_settings (k, v) VALUES (?, ?)')->execute(['more:' . $rp, 'r2: the gates']);   // as Releases::take keeps release.json's "more"
GaugeTasks::advanceOne($pdo, $mp); GaugeTasks::advanceOne($pdo, $mp);
$partSaid = fn (int $x) => (int) $pdo->query("SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = " . $x . " AND kind = 'decision' AND body LIKE 'One part is live: %'")->fetchColumn();
$rp1 = $row($mp);
$t('flow r5', 'lesson: one part of a multi-release ticket going live (its release.json\'s "more") keeps it at Building, no release named, no verify call, said once on the ticket', (string) $rp1['stage'] === 'building' && (string) $rp1['rel'] === '' && $callOf($mp, 'verify') === [] && $partSaid($mp) === 1, [$rp1['stage'], $rp1['rel'], $partSaid($mp), $kinds()]);
$zl = 'e2e-part2-' . $mp . '.zip'; $pdo->prepare("INSERT INTO site_releases (zip_name, state, created_at, updated_at) VALUES (?, 'live', UTC_TIMESTAMP(), UTC_TIMESTAMP())")->execute([$zl]);
$pdo->prepare("UPDATE control_gauge_tasks SET session = '' WHERE id = ?")->execute([$mp]);
GaugeTasks::release($pdo, $mp, $zl, $pm);
$t('flow r5', '… its last part, sent without "more", takes it to Confirmation on its Live', (string) $row($mp)['stage'] === 'confirmation' && $partSaid($mp) === 1, [$row($mp)['stage']]);

// 0183's note item 6 (move 10369, "everything is action-triggered"): Confirm never waits on a schedule. A Done when naming a scheduled job
// had its verify wait the job's whole period after Live (#13: 70 minutes for an hourly job); now the job is run at once (Dispatcher::wake)
// and the verify starts on the event of its run recorded after Live.
require_once $app . '/lib/Scheduler.php'; require_once $app . '/lib/Dispatcher.php'; Scheduler::ensure($pdo); Dispatcher::ensure($pdo);
$sent = []; $jv = $mk('E2E flow r5: a Done when that names a scheduled job', 'implementation'); $zj = 'e2e-job-' . $jv . '.zip';
$pdo->prepare("UPDATE control_gauge_tasks SET done_when = 'sales_tick runs each hour and records its lead scores', rel = ? WHERE id = ?")->execute([$zj, $jv]);
$pdo->prepare("INSERT INTO site_releases (zip_name, state, created_at, updated_at) VALUES (?, 'live', UTC_TIMESTAMP(), UTC_TIMESTAMP())")->execute([$zj]);
GaugeTasks::advanceOne($pdo, $jv);
QueueDispatch::record($pdo, $jv, 'system · ReleaseWatch', 'outcome', 'Release #902 synced and byte-checked by the site (https://github.com/degraffics/traverse-3way-sync/commit/abc): this task can close.', 'release');
GaugeTasks::advanceOne($pdo, $jv); $w1 = TaskCall::onLive($pdo, $jv);
$wk = $pdo->query("SELECT woken_at FROM " . Database::t('dispatch_state') . " WHERE job = 'sales_tick'")->fetchColumn();
$t('flow r5', 'Confirm never waits on a schedule: the job its Done when names (sales_tick) is woken to run at once, the verify waits only for that run', (string) $row($jv)['stage'] === 'confirmation' && $callOf($jv, 'verify') === [] && $wk !== false && $wk !== null && str_contains($w1, 'sales_tick'), [$row($jv)['stage'], $w1, $wk]);
$pdo->prepare('INSERT INTO ' . Database::t('job_runs') . " (job, started_at, finished_at, ok, note) VALUES ('sales_tick', UTC_TIMESTAMP(), UTC_TIMESTAMP(), 1, 'e2e')")->execute();
$ws = TaskCall::waitSweep($pdo);
$t('flow r5', '… its run recorded after Live is the event: the verify call starts on the drain\'s next read, not at the hour', count($callOf($jv, 'verify')) === 1 && $row($jv)['cleared_at'] === null, [$ws, $kinds()]);
$pdo->exec("DELETE FROM site_release_settings WHERE k LIKE 'verifyjob:%' OR k LIKE 'verifyat:%'");

// ---------------------------------------------------------------- flow 1200: the job's run counted in the database's own clock (#1200)
// Live, 2026-12-12: #1200's release #584 went Live 15:42 UTC; scheduler_call ran every minute from ~16:08 UTC and sales_tick at 16:17 UTC,
// yet no verify started. job_runs.started_at is written with NOW(), the host's Arizona clock (job_runs 74572: 09:43:01 = 16:43 UTC), and
// jobWait compared it with a UTC time, so no run counted until ~22:40 UTC; scheduler_call (no class) was also said "heavy". Here the
// database's clock is Arizona's (-07:00), as on the host.
$pdo->exec("SET time_zone = '-07:00'"); Dispatcher::setMode($pdo, 'run');
$sent = []; $jz = $mk('E2E flow 1200: a Done when naming scheduler_call and sales_tick', 'implementation'); $zz = 'e2e-onecall-' . $jz . '.zip';
$pdo->prepare("UPDATE control_gauge_tasks SET done_when = 'scheduler_call runs and every due job runs from it and records in job_runs, sales_tick (Lead scores) included', rel = ? WHERE id = ?")->execute([$zz, $jz]);
$pdo->prepare("INSERT INTO site_releases (zip_name, state, created_at, updated_at) VALUES (?, 'live', UTC_TIMESTAMP(), UTC_TIMESTAMP())")->execute([$zz]);
GaugeTasks::advanceOne($pdo, $jz);
QueueDispatch::record($pdo, $jz, 'system · ReleaseWatch', 'outcome', 'Release #903 synced and byte-checked by the site (https://github.com/degraffics/traverse-3way-sync/commit/abd): this task can close.', 'release');
GaugeTasks::advanceOne($pdo, $jz); $wz = TaskCall::onLive($pdo, $jz);
$t('flow 1200', 'a Done when naming scheduler_call waits for its run after Live, and scheduler_call (the scheduler\'s own job) is never said heavy', $callOf($jz, 'verify') === [] && str_contains($wz, 'scheduler_call runs by itself') && !str_contains($wz, 'scheduler_call is heavy'), [$wz, $kinds()]);
foreach (['scheduler_call', 'sales_tick'] as $jn) $pdo->prepare('INSERT INTO ' . Database::t('job_runs') . " (job, started_at, finished_at, ok, note) VALUES (?, NOW(), NOW(), 1, 'e2e Arizona clock')")->execute([$jn]);
$wsz = TaskCall::waitSweep($pdo);
$t('flow 1200', '… their runs, written in the database\'s Arizona clock (NOW()), count as after Live: the verify call starts on the drain\'s next read', count($callOf($jz, 'verify')) === 1, [$wsz, $kinds()]);
Dispatcher::setMode($pdo, 'measure'); $pdo->exec("SET time_zone = '+00:00'"); $pdo->exec("DELETE FROM site_release_settings WHERE k LIKE 'verifyjob:%' OR k LIKE 'verifyat:%'");
$sent = []; $jo = $mk('E2E flow 1200: scheduler_call named while the one call is off', 'implementation'); $zo = 'e2e-onecall-off-' . $jo . '.zip';
$pdo->prepare("UPDATE control_gauge_tasks SET done_when = 'scheduler_call runs every minute on live', rel = ? WHERE id = ?")->execute([$zo, $jo]);
$pdo->prepare("INSERT INTO site_releases (zip_name, state, created_at, updated_at) VALUES (?, 'live', UTC_TIMESTAMP(), UTC_TIMESTAMP())")->execute([$zo]);
GaugeTasks::advanceOne($pdo, $jo);
QueueDispatch::record($pdo, $jo, 'system · ReleaseWatch', 'outcome', 'Release #904 synced and byte-checked by the site (https://github.com/degraffics/traverse-3way-sync/commit/abe): this task can close.', 'release');
GaugeTasks::advanceOne($pdo, $jo); $wo = TaskCall::onLive($pdo, $jo);
$t('flow 1200', '… with the one call off no scheduler_call run is coming, so its verify starts and judges the Done when as it is (never a wait with no end)', count($callOf($jo, 'verify')) === 1, [$wo, $kinds()]);
$pdo->exec("DELETE FROM site_release_settings WHERE k LIKE 'verifyjob:%' OR k LIKE 'verifyat:%'");

// ---------------------------------------------------------------- flow r6: the plan gate names the job (#1126 r6; #1200's step 4)
// #1200's Done when ("… and #13's Lead scores runs every hour") named no job key, so run-at-once (r5) couldn't apply and its verify
// waited 70 minutes after Live. The plan gate now refuses a Done when that names a recurring run without its job's key: held at
// Planning by the gate, and a move that sets such a Done when is refused with why; naming the key (sales_tick) passes.
$gp = $mk('E2E flow r6: a Done when that names an hourly run and no job', 'planning');
$pdo->prepare("UPDATE control_gauge_tasks SET done_when = 'Lead scores runs every hour on live' WHERE id = ?")->execute([$gp]);
$hasDj = method_exists('GaugeTasks', 'doneWhenJob');
$g1 = GaugeTasks::gate($pdo, $row($gp));
$t('flow r6', 'the plan gate holds a ticket whose Done when names a recurring run but no job key (#1200\'s "Lead scores runs every hour")', (bool) array_filter($g1, fn ($m) => str_contains($m, 'names its job by its key')), $g1);
$o6 = $mv(['session' => 'Builder (session_e2e6)', 'id' => $gp, 'done_when' => 'Lead scores runs each hour after Live']);
$t('flow r6', '… a move setting such a Done when is refused with why, and the Done when is left as it was', str_contains($o6, 'refused: the plan gate refuses this Done when') && (string) $row($gp)['done_when'] === 'Lead scores runs every hour on live', $o6);
$o7 = $mv(['session' => 'Builder (session_e2e6)', 'id' => $gp, 'done_when' => 'sales_tick (Lead scores) runs every hour after Live']);
$g2 = GaugeTasks::gate($pdo, $row($gp));
$t('flow r6', '… naming the job by its key (sales_tick) passes the gate, so Confirm can run it at once', !str_contains($o7, 'refused') && !array_filter($g2, fn ($m) => str_contains($m, 'names its job by its key')) && str_contains((string) $row($gp)['done_when'], 'sales_tick'), [$o7, $g2]);
$t('flow r6', '… and a Done when with no recurring run needs no key', $hasDj && GaugeTasks::doneWhenJob('Foo::A is 2 on live') === '' && GaugeTasks::doneWhenJob('') === '');

// ---------------------------------------------------------------- flow 372: a rework's verify waits for the run after its latest Confirmation
// Live, 2026-12-12: #372's verify 372-261212153002 failed on the Dec 12 nightly; its evidence-only rework landed and the ticket came back
// to Confirmation at 15:41 UTC. Its wait was counted from then plus a whole day (2026-12-13 15:51 UTC), ~6 h after the next nightly
// (staging_night_tick, 09:13 UTC). Now: a run before the latest Confirmation (the one the failed verify judged) never counts, the next
// run's event starts the verify, and a time wait whose Done when now names its job by its key switches to that run's event at once.
if (method_exists('TaskCall', 'waitSince')) {
    $pdo->exec("DELETE FROM site_release_settings WHERE k LIKE 'verifyjob:%' OR k LIKE 'verifyat:%'");
    $sent = []; $jr = $mk('E2E flow 372: a rework back at Confirmation waits for the next nightly', 'implementation'); $zr = 'e2e-rework-' . $jr . '.zip';
    $pdo->prepare("UPDATE control_gauge_tasks SET done_when = 'staging_night_tick (the nightly full pass) finishes after Live', rel = ? WHERE id = ?")->execute([$zr, $jr]);
    $pdo->prepare("INSERT INTO site_releases (zip_name, state, created_at, updated_at) VALUES (?, 'live', UTC_TIMESTAMP() - INTERVAL 1 DAY, UTC_TIMESTAMP() - INTERVAL 1 DAY)")->execute([$zr]);
    try { $pdo->prepare("UPDATE site_releases SET live_at = UTC_TIMESTAMP() - INTERVAL 1 DAY, at = UTC_TIMESTAMP() - INTERVAL 1 DAY WHERE zip_name = ?")->execute([$zr]); } catch (Throwable $x) {}
    QueueDispatch::record($pdo, $jr, 'system · ReleaseWatch', 'outcome', 'Release #905 synced and byte-checked by the site (https://github.com/degraffics/traverse-3way-sync/commit/abf): this task can close.', 'release');
    GaugeTasks::advanceOne($pdo, $jr);
    // the nightly ran after Live (an hour ago), the verify judged it and failed, the rework came back to Confirmation now
    $pdo->prepare('INSERT INTO ' . Database::t('job_runs') . " (job, started_at, finished_at, ok, note) VALUES ('staging_night_tick', UTC_TIMESTAMP() - INTERVAL 1 HOUR, UTC_TIMESTAMP() - INTERVAL 1 HOUR, 1, 'e2e the judged nightly')")->execute();
    QueueDispatch::record($pdo, $jr, $pm, 'decision', 'Verify call ' . $jr . '-261212153002 on ' . $zr . ' found: the nightly full pass still trips. Back to the agent: a fixed build on top of the live release answers it (#1136 r11).', 'project-manager');
    $pdo->prepare("UPDATE control_gauge_tasks SET stage = 'confirmation', stage_at = UTC_TIMESTAMP(), session = '' WHERE id = ?")->execute([$jr]);
    $pdo->exec("DELETE FROM site_release_settings WHERE k LIKE 'verifyjob:%'"); $sent = [];
    $w72 = TaskCall::verifyWait($pdo, $row($jr));
    $t('flow 372', 'a rework back at Confirmation never counts the nightly its failed verify already judged: it waits for the next run', $w72 !== null && str_contains((string) $w72[1], 'staging_night_tick') && $callOf($jr, 'verify') === [], $w72);
    $pdo->prepare('INSERT INTO ' . Database::t('job_runs') . " (job, started_at, finished_at, ok, note) VALUES ('staging_night_tick', UTC_TIMESTAMP(), UTC_TIMESTAMP(), 1, 'e2e the next nightly')")->execute();
    $ws72 = TaskCall::waitSweep($pdo);
    $t('flow 372', '… the next nightly\'s run is the event: the verify call starts on the drain\'s next read', count($callOf($jr, 'verify')) === 1, [$ws72, $kinds()]);
    $t('flow 372', '… a ticket with no failed verify still counts from its Live, as before', TaskCall::waitSince($pdo, ['id' => 999998, 'rel' => '', 'stage_at' => gmdate('Y-m-d H:i:s')]) <= time() + 1);
    // a time wait (verifyat:) set before the Done when named its job's key switches to that job's run at once
    $pdo->exec('DELETE FROM ' . Database::t('job_runs') . " WHERE job = 'staging_night_tick'"); $sent = []; $ja = $mk('E2E flow 372: a time wait whose Done when now names its job', 'implementation'); $za = 'e2e-timewait-' . $ja . '.zip';
    $pdo->prepare("UPDATE control_gauge_tasks SET done_when = 'the staging pass finishes clean each night after Live', rel = ? WHERE id = ?")->execute([$za, $ja]);
    $pdo->prepare("INSERT INTO site_releases (zip_name, state, created_at, updated_at) VALUES (?, 'live', UTC_TIMESTAMP(), UTC_TIMESTAMP())")->execute([$za]);
    GaugeTasks::advanceOne($pdo, $ja);
    QueueDispatch::record($pdo, $ja, 'system · ReleaseWatch', 'outcome', 'Release #906 synced and byte-checked by the site (https://github.com/degraffics/traverse-3way-sync/commit/ac0): this task can close.', 'release');
    GaugeTasks::advanceOne($pdo, $ja);
    $at0 = $pdo->query("SELECT v FROM site_release_settings WHERE k = 'verifyat:" . $ja . "'")->fetchColumn();
    $pdo->prepare("UPDATE control_gauge_tasks SET done_when = 'staging_night_tick (the nightly full pass) finishes after Live' WHERE id = ?")->execute([$ja]);
    TaskCall::waitSweep($pdo);
    $at1 = $pdo->query("SELECT v FROM site_release_settings WHERE k = 'verifyat:" . $ja . "'")->fetchColumn();
    $jw1 = $pdo->query("SELECT v FROM site_release_settings WHERE k = 'verifyjob:" . $ja . "'")->fetchColumn();
    $t('flow 372', '… a time wait whose Done when now names its job (staging_night_tick) waits on that run\'s event instead, at once', $at0 !== false && $at1 === false && $jw1 !== false && $callOf($ja, 'verify') === [], [$at0, $at1, $jw1, $kinds()]);
    $pdo->exec("DELETE FROM site_release_settings WHERE k LIKE 'verifyjob:%' OR k LIKE 'verifyat:%'");
}
// r2: #372's own words name its job by title ("The nightly full pass …" = staging_night_tick, "Staging: the nightly full pass"); its time
// wait, set before this release, switches to that run's event on the drain's next read. A Done when with no recurring run means no job.
if (method_exists('TaskCall', 'jobsMeant')) {
    $w372 = 'The nightly full pass runs clean and uses its index (EXPLAIN shows it); migration tested twice';
    $t('flow 372', 'a Done when that names a recurring run by its job\'s title means that job (#372: staging_night_tick); one with no recurring run means none', TaskCall::jobsMeant($w372) === ['staging_night_tick'] && TaskCall::jobsMeant('Did it arrive is shown on the page') === [] && TaskCall::jobsMeant('sales_tick runs each hour') === ['sales_tick'], [TaskCall::jobsMeant($w372)]);
    $pdo->exec('DELETE FROM ' . Database::t('job_runs') . " WHERE job = 'staging_night_tick'"); $sent = [];
    $jb = $mk('E2E flow 372 r2: #372\'s words, a time wait set before', 'implementation'); $zb = 'e2e-words-' . $jb . '.zip';
    $pdo->prepare("UPDATE control_gauge_tasks SET done_when = ?, rel = ? WHERE id = ?")->execute([$w372, $zb, $jb]);
    $pdo->prepare("INSERT INTO site_releases (zip_name, state, created_at, updated_at) VALUES (?, 'live', UTC_TIMESTAMP(), UTC_TIMESTAMP())")->execute([$zb]);
    GaugeTasks::advanceOne($pdo, $jb);
    QueueDispatch::record($pdo, $jb, 'system · ReleaseWatch', 'outcome', 'Release #907 synced and byte-checked by the site (https://github.com/degraffics/traverse-3way-sync/commit/ac1): this task can close.', 'release');
    GaugeTasks::advanceOne($pdo, $jb);
    $pdo->exec("DELETE FROM site_release_settings WHERE k = 'verifyjob:" . $jb . "'");
    $pdo->prepare("REPLACE INTO site_release_settings (k, v) VALUES (?, ?)")->execute(['verifyat:' . $jb, (string) (time() + 86400)]);
    TaskCall::waitSweep($pdo);
    $b1 = $pdo->query("SELECT v FROM site_release_settings WHERE k = 'verifyat:" . $jb . "'")->fetchColumn();
    $b2 = $pdo->query("SELECT v FROM site_release_settings WHERE k = 'verifyjob:" . $jb . "'")->fetchColumn();
    $t('flow 372', '… #372\'s time wait (a day) becomes a wait on the nightly\'s run event at the drain\'s next read', $b1 === false && $b2 !== false && $callOf($jb, 'verify') === [], [$b1, $b2, $kinds()]);
    $pdo->prepare('INSERT INTO ' . Database::t('job_runs') . " (job, started_at, finished_at, ok, note) VALUES ('staging_night_tick', UTC_TIMESTAMP(), UTC_TIMESTAMP(), 1, 'e2e tonight')")->execute();
    TaskCall::waitSweep($pdo);
    $t('flow 372', '… and that run\'s record starts its verify call', count($callOf($jb, 'verify')) === 1, $kinds());
    $pdo->exec("DELETE FROM site_release_settings WHERE k LIKE 'verifyjob:%' OR k LIKE 'verifyat:%'");
}

// ---------------------------------------------------------------- flow 2032: the Batch lane while Claude's subscription is held (#2032)
// Jason, 2026-12-16 (CEO session, move 13470): "If sessions are required, but not available how do we keep working on non-session required work?"
// On live a usage hold (UsageMeter::hold) Delayed every call of every kind: 0 calls 11:32-14:30 UTC with 166 Building tickets ready, while the
// prepaid API credit sat unused. decisions/0183 note 8: the plan's usage and the API balance are separate pools. Here, with the hold set: (a) a
// scope step (the PM's, with the ADR manager's check) goes by the Batch API, not GitHub; its record says so; the lost-call sweep leaves it to its
// batch; (b) its answer comes back and is applied as the call's records (goal, Done when, decisions), its outcome done, the ticket freed, and no
// "Batch … ended" result that would read as a draft to apply; (c) apply and verify calls stay Delayed, their line naming the reset; (d) the Batch
// API's own usage-limit refusal Delays the next steps with one hold line and one incident, not one a try; (e) a batch that ends with no answer
// ends its call failed and frees the ticket; (f) when the hold passes, the Delayed calls go by session again.
if (method_exists('TaskCall', 'onBatchAnswer')) {
    $clearHold(); $pdo->exec("DELETE FROM search_index_state WHERE k = 'batch_usage_hold'"); $pdo->exec("UPDATE control_gauge_tasks SET session = '' WHERE session LIKE 'PM task call (%'");
    $pdo->exec("DELETE FROM site_release_settings WHERE k LIKE 'delayed:%'");
    TaskCall::$docs = fn (string $p) => null;   // main's files: none in a test (batchFiles is checked on its own below)
    $plan = function (string $what) use ($mk, $pdo) { $x = $mk($what, 'planning'); $pdo->prepare("UPDATE control_gauge_tasks SET goal = '', done_when = '', in_scope = '', build_brief = '' WHERE id = ?")->execute([$x]); return $x; };
    $L1 = $plan('E2E flow 2032: a scope step while the subscription is held'); $L2 = $mk('E2E flow 2032: an apply while held'); $L3 = $mk('E2E flow 2032: a verify while held', 'implementation');
    $L4 = $plan('E2E flow 2032: a scope step when the Batch API refuses too'); $L5 = $plan('E2E flow 2032: a second scope step under the Batch API\'s hold'); $L6 = $plan('E2E flow 2032: a batch that ends with no answer');
    $setFile([$L1, $L2, $L3, $L4, $L5, $L6]);
    $batchApi = []; $answer = "GOAL: Live harm: all agent work stops while Claude's subscription is held (#2032)\nDONE WHEN: With the usage hold set, a scope step is sent by Batch and its answer applied\nDECISIONS: 0182\nRESULT: done — the gate is filled from the ticket's words and decisions/0182";
    BatchRun::$fake = function (string $m, string $url, $json) use (&$batchApi, &$answer) {
        $batchApi[] = $m . ' ' . $url;
        if ($m === 'POST') return [200, json_encode(['id' => 'msgbatch_lane' . count($batchApi), 'processing_status' => 'in_progress'])];
        if (str_contains($url, '/results')) { $cid = $GLOBALS['laneCid'] ?? 'x'; return [200, json_encode(['custom_id' => $cid, 'result' => ['type' => 'succeeded', 'message' => ['content' => [['type' => 'text', 'text' => $answer]], 'stop_reason' => 'end_turn', 'usage' => ['input_tokens' => 4000, 'output_tokens' => 300]]]]) . "\n"]; }
        return [200, json_encode(['id' => 'msgbatch_lane', 'processing_status' => 'ended', 'results_url' => 'https://api.anthropic.com/v1/messages/batches/msgbatch_lane/results'])];
    };
    $saved = []; BatchRun::$save = function (string $path, string $text, string $msg) use (&$saved) { $saved[$path] = $text; return ['ok' => true]; };
    $reset = time() + 5400; UsageMeter::hold($pdo, $reset, 'call e2e-2032 (five_hour rejected)'); UsageMeter::forget();
    $rec = function (int $x, string $like) use ($pdo) { $st = $pdo->prepare('SELECT body FROM control_ticket_sessions WHERE task_id = ? AND body LIKE ? ORDER BY id DESC LIMIT 1'); $st->execute([$x, $like]); return (string) $st->fetchColumn(); };
    $incOf = function (array $ids) use ($pdo) { return (int) $pdo->query("SELECT COUNT(*) FROM control_ticket_sessions WHERE kind = 'incident' AND task_id IN (" . implode(',', array_map('intval', $ids)) . ')')->fetchColumn(); };
    // (a) the scope step goes by Batch
    $sent = []; $batchApi = []; $w1 = TaskCall::start($pdo, $L1, 'scope'); $s1 = (string) $row($L1)['session']; $call1 = preg_match('/^PM task call \((\S+)\)$/', $s1, $cm) ? $cm[1] : '';
    $b1 = $pdo->query("SELECT * FROM ai_batches WHERE name = " . $pdo->quote('site:task-' . $call1))->fetch(PDO::FETCH_ASSOC);
    $t('flow 2032', '(a) with the usage hold set, a scope step is sent by the Batch API (no GitHub run): the ticket names the call, the batch carries it', $w1 === '' && $sent === [] && $call1 !== '' && $b1 && $b1['status'] === 'sent' && count($batchApi) === 1, [$w1, $kinds(), $s1, $b1, $batchApi]);
    $t('flow 2032', '… its record is a call\'s ("Called a task session (scope, call …)") marked by the Batch lane, with why', str_starts_with($rec($L1, 'Called a task session (scope%'), 'Called a task session (scope, call ' . $call1 . ')' . TaskCall::BATCH_LANE . ' (') && TaskCall::callKind($pdo, $L1, $call1) === 'scope', $rec($L1, 'Called a task session%'));
    $pdo->prepare("UPDATE control_ticket_sessions SET at = UTC_TIMESTAMP() - INTERVAL 3 HOUR WHERE task_id = ? AND body LIKE 'Called a task session (scope%'")->execute([$L1]);
    $lc = QueueDispatch::lostCalls($pdo);
    $t('flow 2032', '… the lost-call sweep leaves a Batch-lane call to its batch, however long it takes', !preg_grep('/#' . $L1 . '\b/', $lc) && TaskCall::lostMarked($pdo, $L1, $call1) === false && (string) $row($L1)['session'] === $s1, $lc);
    // (c) apply and verify wait, Delayed, with the reset named
    [$wa, $ca] = $runApply($L2);
    $pdo->prepare("UPDATE control_gauge_tasks SET rel = ? WHERE id = ?")->execute(['lane-' . $L3 . '.zip', $L3]);
    $pdo->prepare("INSERT INTO site_releases (zip_name, state, created_at, updated_at, live_at) VALUES (?, 'live', UTC_TIMESTAMP(), UTC_TIMESTAMP(), UTC_TIMESTAMP())")->execute(['lane-' . $L3 . '.zip']);
    $sent = []; GaugeTasks::advanceOne($pdo, $L3); $byte($L3, 2032); $wv = TaskCall::start($pdo, $L3, 'verify');
    $until = gmdate('Y-m-d H:i', $reset) . ' UTC';
    $t('flow 2032', '(c) apply and verify calls are not sent: Delayed, the ticket\'s line naming the reset they wait for', $ca === [] && $callOf($L3, 'verify') === [] && ($dl($L2)['kind'] ?? '') === 'apply' && ($dl($L3)['kind'] ?? '') === 'verify'
        && str_contains($rec($L2, TaskCall::DELAY_SAID . '%'), 'its apply call waits for capacity until ' . $until) && str_contains($rec($L3, TaskCall::DELAY_SAID . '%'), 'its verify call waits for capacity until ' . $until), [$wa, $wv, $rec($L2, 'Delayed:%'), $rec($L3, 'Delayed:%'), $kinds()]);
    // (b) the answer comes back and is applied as the call's records
    $GLOBALS['laneCid'] = 'task-' . $call1; $pdo->exec("UPDATE ai_batches SET next_at = UTC_TIMESTAMP() - INTERVAL 1 MINUTE WHERE status = 'sent'");
    $tk = BatchRun::tick($pdo); $r1 = $row($L1); $b1 = $pdo->query("SELECT status FROM ai_batches WHERE name = " . $pdo->quote('site:task-' . $call1))->fetchColumn();
    $t('flow 2032', '(b) its answer comes back and is applied as the call\'s own records: goal, Done when and its decision; the outcome done; the ticket freed', $b1 === 'done' && str_contains((string) $r1['goal'], '#2032') && str_contains((string) $r1['done_when'], 'sent by Batch')
        && in_array('0182', array_map(fn ($a) => (string) $a['adr'], GaugeTasks::adrs($pdo, $L1)), true) && str_starts_with($rec($L1, 'Task call ' . $call1 . ':%'), 'Task call ' . $call1 . ': done · the Batch lane') && (string) $r1['session'] === '', [$tk, $r1['goal'], $r1['done_when'], GaugeTasks::adrs($pdo, $L1), $rec($L1, 'Task call%'), $r1['session']]);
    $t('flow 2032', '… its answer is saved beside the batch answers, and no "Batch … ended" result is left that would read as a draft to apply', isset($saved['research/ai-results/site-task-' . $call1 . '/task-' . $call1 . '.md']) && TaskCall::state($pdo, $L1)['answer'] === null && $rec($L1, 'The Batch lane: task call %') !== '', array_keys($saved));
    $t('flow 2032', '… the answer\'s lines are read even dressed up (bold keys, bullets); a scope answer with a question ends "asked"', ($p = TaskCall::parseBatchAnswer("- **GOAL:** g1\n* DECISIONS: 0183, 0182 and 0183\nQUESTION: who sets X?\n`RESULT: question — who sets X?`")) && $p['goal'] === 'g1' && $p['adrs'] === ['0183', '0182'] && $p['question'] === 'who sets X?' && $p['result'][0] === 'question'
        && TaskCall::parseBatchAnswer("DECISION: CTO Tier 4 review: pass — 0182 §2\nRESULT: done — reviewed")['decision'] === 'CTO Tier 4 review: pass — 0182 §2', TaskCall::parseBatchAnswer("- **GOAL:** g1"));
    $idx = "| 0182 | [0182: x](0182-the-system-runs.md) | accepted |\n| 0183 | [0183: y](0183-the-operating-model.md) | accepted |\n";
    $bf = TaskCall::batchFiles($pdo, ['id' => $L1, 'what' => 'per 0183 note 8 and 0999', 'why' => ''], fn (string $p) => $p === 'decisions/index.md' ? $idx : (str_starts_with($p, 'decisions/01') ? 'text' : null));
    $t('flow 2032', '… the ADR manager\'s material travels with it: decisions/index.md, the attached decisions, then those its words name (only ones on main)', $bf === ['decisions/index.md', 'decisions/0182-the-system-runs.md', 'decisions/0183-the-operating-model.md'], $bf);
    // (d) the Batch API refuses with its usage limit: one hold line, one incident, not one a try
    $freeOn = gmdate('Y-m-d', time() + 40 * 86400);   // #2423: always ahead; written as 2027-01-01, it was a check that failed from that day on
    $limit = json_encode(['type' => 'error', 'error' => ['type' => 'invalid_request_error', 'message' => 'You have reached your specified API usage limits. You will regain access on ' . $freeOn . ' at 00:00 UTC.']]);
    $okFake = BatchRun::$fake; BatchRun::$fake = function (string $m, string $url, $json) use (&$batchApi, $limit) { $batchApi[] = $m; return [400, $limit]; };
    $batchApi = []; $sent = []; $i0 = $incOf([$L4, $L5]);
    $w4 = TaskCall::start($pdo, $L4, 'scope'); $w5 = TaskCall::start($pdo, $L5, 'scope'); $w5b = TaskCall::start($pdo, $L5, 'scope');
    $t('flow 2032', '(d) the Batch API\'s usage-limit refusal: those steps wait Delayed with its one hold line (the reset it named), one incident in all, the API asked once', $sent === [] && count($batchApi) === 1 && $incOf([$L4, $L5]) - $i0 === 1 && $dl($L4) !== null && $dl($L5) !== null
        && str_contains($rec($L5, TaskCall::DELAY_SAID . '%'), 'and the Batch API too: Not sent: the Batch API refused') && str_contains($rec($L5, TaskCall::DELAY_SAID . '%'), $freeOn . ' 00:00') && (string) $row($L4)['session'] === '' && TaskCall::isCapacity($w5b), [$w4, $w5, $batchApi, $incOf([$L4, $L5]) - $i0, $rec($L5, 'Delayed:%')]);
    $n5 = (int) $pdo->query("SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = $L5 AND body LIKE 'Delayed:%'")->fetchColumn();
    $rd = TaskCall::resumeDelayed($pdo); $rd2 = TaskCall::resumeDelayed($pdo);
    $t('flow 2032', '… asked again (the drain, every call\'s end), nothing is sent and nothing more is said: the line stands once', $sent === [] && count($batchApi) === 1 && $incOf([$L4, $L5]) - $i0 === 1 && (int) $pdo->query("SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = $L5 AND body LIKE 'Delayed:%'")->fetchColumn() === $n5, [$rd, $rd2, $batchApi]);
    // (e) a batch-lane call whose batch ends with no answer: the call ends failed and its ticket is free
    $pdo->exec("DELETE FROM search_index_state WHERE k = 'batch_usage_hold'"); BatchRun::$fake = $okFake; $pdo->exec("DELETE FROM site_release_settings WHERE k IN ('delayed:$L4', 'delayed:$L5')");
    $w6 = TaskCall::start($pdo, $L6, 'scope'); $s6 = (string) $row($L6)['session']; $call6 = preg_match('/^PM task call \((\S+)\)$/', $s6, $cm) ? $cm[1] : '';
    $pdo->prepare("UPDATE ai_batches SET status = 'failed', error = 'left sending: no record of the answer' WHERE name = ?")->execute(['site:task-' . $call6]);
    $bl = TaskCall::resumeDelayed($pdo);
    $t('flow 2032', '(e) a Batch-lane call whose batch ended with no answer ends failed with the batch\'s own line, and its ticket is free', $w6 === '' && $call6 !== '' && (string) $row($L6)['session'] === '' && str_starts_with($rec($L6, 'Task call ' . $call6 . ':%'), 'Task call ' . $call6 . ': failed · the Batch lane (#2032): its batch ended with no answer: left sending'), [$w6, $bl, $rec($L6, 'Task call%')]);
    // (e2) an approve step's answer: its one verdict recorded as the call's, acted on as any approve call's (verdict()), its outcome done
    $L7 = $plan('E2E flow 2032: an approve step by the Batch lane'); $call7 = $L7 . '-' . gmdate('ymdHis'); $as7 = TaskCall::AS_PREFIX . $call7 . ')';
    $pdo->prepare('UPDATE control_gauge_tasks SET session = ?, session_at = UTC_TIMESTAMP() WHERE id = ?')->execute([$as7, $L7]);
    QueueDispatch::record($pdo, $L7, $pm, 'decision', 'Called a task session (approve, call ' . $call7 . ')' . TaskCall::BATCH_LANE . ' (test): batch site:task-' . $call7 . '.', 'project-manager');
    $st7 = TaskCall::onBatchAnswer($pdo, $L7, $call7, "DECISION: Chief Technology Officer Tier 4 review: changes — decisions/0182 §2.2: its Done when names no check\nRESULT: done — reviewed");
    $t('flow 2032', '(e2) an approve step\'s answer is its verdict, recorded under the call\'s name and read as any approve call\'s; the call ends done', $st7 === 'done' && TaskCall::parseVerdict($rec($L7, 'Chief Technology Officer Tier 4 review:%')) !== null
        && (string) $pdo->query("SELECT session FROM control_ticket_sessions WHERE task_id = $L7 AND body LIKE 'Chief Technology Officer Tier 4 review:%'")->fetchColumn() === $as7 && str_starts_with($rec($L7, 'Task call ' . $call7 . ':%'), 'Task call ' . $call7 . ': done') && (string) $row($L7)['session'] === '', [$st7, $rec($L7, 'Task call%'), $rec($L7, 'Help request%')]);
    // (f) the hold passes: the Delayed apply and verify start by session again
    UsageMeter::$now = $reset + 60; UsageMeter::forget(); $sent = []; $drL = QueueDispatch::drain($pdo);
    $t('flow 2032', '(f) when the reset passes, the Delayed apply and verify calls start by session (GitHub), as before', count($callOf($L2, 'apply')) === 1 && count($callOf($L3, 'verify')) === 1 && $dl($L2) === null && $dl($L3) === null, [$drL, $kinds()]);
    $clearHold(); TaskCall::$docs = null; $pdo->exec("UPDATE control_gauge_tasks SET session = '' WHERE session LIKE 'PM task call (%'");
}

// ---------------------------------------------------------------- gate r16: an admin page's Done-when clause is read as the Executive (#2090)
// #683, #685 and #690 (report-2090*.zip) withdrew themselves though the Executive's 390 screenshot showed every word: donewhen.py parse gave the
// ticket clause's page checks who '' and beforeafter.mjs doneFor ran them for every account, so 11 non-staff sign-in pages "missed" Done and
// In progress (690.json). The clause and the page text are #690's own.
{
    $clause = "(1) /admin/config/control shows 'Report' with the sections 'Objectives', 'Done', 'In progress', 'Needs attention' and 'Numbers' (report-test passes on the live mirror's copy); (2) /listing/x shows 'Open now'";
    $pa = escapeshellarg(dirname(__DIR__) . '/page-audit');
    $o = []; exec('cd ' . $pa . ' && python3 -c ' . escapeshellarg('import json,sys,donewhen; print(json.dumps([c for it in donewhen.parse(sys.argv[1], {}, {}) for c in it["checks"]]))') . ' ' . escapeshellarg($clause) . ' 2>&1', $o, $rc);
    $cs = json_decode(implode("\n", $o), true) ?: [];
    $adm = array_values(array_filter($cs, fn ($c) => ($c['page'] ?? '') === '/admin/config/control'));
    $pub = array_values(array_filter($cs, fn ($c) => ($c['page'] ?? '') === '/listing/x'));
    $t('gate r16', 'the gate reads an admin page\'s Done-when words as the Executive, a public page\'s as everyone (#2090: #683, #685, #690)',
        $rc === 0 && count($adm) === 4 && !array_filter($adm, fn ($c) => ($c['who'] ?? '') !== 'executive') && count($pub) === 1 && ($pub[0]['who'] ?? 'x') === '', implode("\n", array_slice($o, -3)), $noPython);
    // the look's own filter (beforeafter.mjs doneFor) on those checks: a member's read of the admin page runs none of them; the Executive's runs all,
    // and #690's page text (the Report card's heading) has each word
    $js = 'const {doneFor}=await import(process.env.BA);const c=JSON.parse(process.env.CS);const t="report: objectives · done · in progress · needs attention · numbers";'
        . 'console.log(JSON.stringify({member:doneFor(c,"/admin/config/control","phone","member").length,exec:doneFor(c,"/admin/config/control","phone","executive").map(([x])=>t.includes(x.shows.toLowerCase()))}))';
    $o2 = []; exec('cd ' . $pa . ' && BA=' . escapeshellarg(dirname(__DIR__) . '/page-audit/beforeafter.mjs') . ' CS=' . escapeshellarg(json_encode($adm)) . ' node --input-type=module -e ' . escapeshellarg($js) . ' 2>&1', $o2, $rc2);   // its path not in argv: beforeafter.mjs runs its main when argv[1] is itself
    $r2 = json_decode((string) end($o2), true);
    $t('gate r16', '… and the look runs none of them for a member, all of them for the Executive, each word on #690\'s page', $rc2 === 0 && ($r2['member'] ?? -1) === 0 && ($r2['exec'] ?? []) === [true, true, true, true], implode("\n", array_slice($o2, -3)), $noBrowser);
}

echo "\nStep by step:\n"; foreach ($steps as $s => $ok) echo '  ' . ($ok ? 'pass' : 'FAIL') . "  $s\n";
echo "\ne2e chain: " . count(array_filter($steps)) . '/' . count($steps) . " steps pass, $fail check" . ($fail === 1 ? '' : 's') . ' failed' . ($skipped ? ", $skipped skipped" : '') . "\n";   // the last line: donewhen.py's proof that the run finished
exit($fail ? 1 : 0);
