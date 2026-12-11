<?php
// tools/pipeline-repairs-tests/tools-only.php — ticket #1136 (handoffs/pipeline-map-2026-12-11.md §3 S14, §5 order 4; decisions/0182
// §2.1–2.2, note of 2026-12-11): a ticket that fixes the repository's own tooling (tools/, .github/) and touches no site file has a path
// to Done. On the real DraftCheck, TaskCall and GaugeTasks against MariaDB (GitHub and the task-call dispatch are seams):
//   - pure: which paths are tooling, what a draft carries (site files when any are named, else tooling), the guarded workflows;
//   - the plan: a tools-only scope is accepted (it was refused: "touches no site file"); a scope naming nothing is still refused;
//   - the draft: a tools-only plan's files are collected from this repository; a mixed plan's draft carries only the site's files;
//   - the check: a tooling draft passes; one that touches .github/workflows/ is high-risk and waits for its Tier 4 review;
//   - the brief: a tools-only apply is told apply_draft.py --repo, its branch pm-task-<call>, no send.py, no zip; a site apply is as before;
//   - the landing: an outcome "landed on main with no site release (<commit>)" counts only for a tools-only plan and only once GitHub
//     says main holds the commit; then Building → Implementation → Confirmation and the verify call; Done only on evidence (its verify
//     call's pass, or its steps confirmed); a commit not in main fails; GitHub silent waits and is asked again at the backstop;
//   - a mixed scope still needs its site release; a call's own "Landed on main" record is not evidence; back at Building, old evidence doesn't count.
// Run: php tools/pipeline-repairs-tests/tools-only.php <app folder>   (DB_HOST, DB_PORT, DB_USERNAME, DB_PASSWORD, DB_DATABASE: dropped and made again)
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); if (!is_file("$app/lib/DraftCheck.php")) { fwrite(STDERR, "usage: php tools-only.php <app folder>\n"); exit(2); }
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

$tid = 1031;
$mk = function (string $stage, string $scope, array $x = []) use ($pdo, &$tid): int {
    $id = ++$tid;
    $pdo->prepare("INSERT INTO control_gauge_tasks (id, gauge, item, what, why, source, kind, bucket, value, who, uid, ticket, stage, rel, goal, done_when, in_scope, build_brief, owner, session, at, stage_at)
        VALUES (?, 'area:records', ?, ?, 'why', '', 'fix', 'task', '', 't', 0, 'work', ?, ?, 'g', 'land.py lands a zip nobody pushed; its test passes', ?, ?, 'system · System Architect', '', UTC_TIMESTAMP() - INTERVAL 1 HOUR, UTC_TIMESTAMP() - INTERVAL 1 HOUR)")
        ->execute([$id, 'Ticket ' . $id, 'Ticket ' . $id, $stage, $x['rel'] ?? '', $scope, $x['brief'] ?? 'In land.py, commit and push the zip, then land as today.']);
    $pdo->prepare("INSERT INTO control_gauge_task_adrs (task_id, adr, at, who) VALUES (?, 'none', UTC_TIMESTAMP(), 't')")->execute([$id]);
    return $id;
};
$row = fn (int $id) => $pdo->query("SELECT * FROM control_gauge_tasks WHERE id = $id")->fetch(PDO::FETCH_ASSOC);
$moves = fn (int $id) => array_map(fn ($m) => $m['from_stage'] . '>' . $m['to_stage'], $pdo->query("SELECT from_stage, to_stage FROM control_gauge_task_moves WHERE task_id = $id ORDER BY id")->fetchAll(PDO::FETCH_ASSOC));
$recs = fn (int $id, string $like, string $kind = '') => (int) $pdo->query("SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = $id" . ($kind !== '' ? " AND kind = " . $pdo->quote($kind) : '') . " AND body LIKE " . $pdo->quote($like))->fetchColumn();
$fp = fn (string $t) => substr(sha1($t), 0, 16);
$SHA = str_repeat('ab12', 10);

// ---- 1. pure
$ok(DraftCheck::repoPath('tools/pm-task/land.py') && DraftCheck::repoPath('.github/workflows/pm-task.yml') && !DraftCheck::repoPath('app/lib/X.php') && !DraftCheck::repoPath('tools/') && !DraftCheck::repoPath('decisions/0182.md') && !DraftCheck::repoPath('toolsx/a.py'), 'repoPath: tools/… and .github/… only');
$ok(DraftCheck::draftPaths(['tools/pm-task/land.py', '.github/workflows/pm-task.yml']) === ['tools/pm-task/land.py', '.github/workflows/pm-task.yml'], 'draftPaths: a tools-only plan carries its tooling files');
$ok(DraftCheck::draftPaths(['tools/x-tests/t.php', 'app/lib/X.php', 'website/a.php']) === ['app/lib/X.php', 'website/a.php'], 'draftPaths: a plan that names any site file carries only the site\'s files (as before)');
$ok(DraftCheck::draftPaths(['releases/batch.json']) === [], 'draftPaths: releases/ is neither');
$ok(DraftCheck::draftPaths(['workers/crawler/crawler.py', 'releases/batch.json']) === ['workers/crawler/crawler.py'] && DraftCheck::toolsOnly(['workers/crawler/crawler.py']), 'draftPaths: workers/ is this repository\'s own code, a tools-only plan (#1136 r4: #10)');
$ok(DraftCheck::toolsOnly(['tools/a.py']) && !DraftCheck::toolsOnly(['tools/a.py', 'app/lib/X.php']) && !DraftCheck::toolsOnly([]) && !DraftCheck::toolsOnly(['app/lib/X.php']), 'toolsOnly: tooling named and no site file');
$ok(DraftCheck::toolingRisk(['tools/a.py', '.github/workflows/pm-task.yml']) !== '' && DraftCheck::toolingRisk(['tools/a.py', '.github/labeler.yml']) === '', 'toolingRisk: a workflow is guarded (secrets and permissions), other tooling is not');
$ok(preg_match(DraftCheck::LANDED, 'tests pass · landed on main with no site release (' . $SHA . ')', $m) === 1 && $m[1] === $SHA && !preg_match(DraftCheck::LANDED, 'v.zip reached releases/inbox on main (abc1234)'), 'LANDED reads the commit from outcome.py\'s words only');

// ---- 2. the plan (the refusal of move 4874)
$t1 = $mk('building', '', ['brief' => '']);
$bad = ''; try { DraftCheck::setPlan($pdo, $t1, 'the pipeline runner, nothing named', null, 'Session (t)'); } catch (Throwable $x) { $bad = $x->getMessage(); }
$ok(str_contains($bad, 'none named') && str_contains($bad, 'tools/'), 'a scope that names no file at all is still refused, and says both kinds', $bad);
$said = ''; try { $said = DraftCheck::setPlan($pdo, $t1, 'tools/pm-task/land.py, tools/pm-task/test_land.py', 'In land.py, commit and push the zip send.py wrote, then land as today.', 'Session (t)'); } catch (Throwable $x) { $said = 'threw: ' . $x->getMessage(); }
$ok(str_starts_with($said, 'Plan set: scope tools/pm-task/land.py, tools/pm-task/test_land.py') && $row($t1)['in_scope'] === 'tools/pm-task/land.py, tools/pm-task/test_land.py', 'a tools-only scope is accepted and recorded', $said);
$ok(DraftCheck::planPaths('app/lib/X.php, tools/x-tests/t.php') === ['app/lib/X.php'] && DraftCheck::sitePaths('tools/a.py') === [], 'planPaths: a mixed scope is its site files; sitePaths is unchanged');
$ok(QueueReview::exempt($pdo, $row($t1)) === 'in the draft loop: planned with its files', 'the queue review sees a planned tools-only ticket as in the draft loop');

// ---- 3. the draft's input
$LAND = "import os\n\ndef land(z):\n    return on_main(z)\n"; $YML = "name: PM task call\non:\n  repository_dispatch:\n"; $PHP = "<?php\nfinal class X { }\n";
$files = ['tools/pm-task/land.py' => $LAND, '.github/workflows/pm-task.yml' => $YML, 'app/lib/X.php' => $PHP];
$asked = []; DraftCheck::$read = function (string $p) use (&$files, &$asked) { $asked[] = $p; return $files[$p] ?? null; };
$t = GaugeTasks::task($pdo, $t1);
$c = DraftCheck::collect($t, DraftCheck::scopeFor($pdo, $t), null, []);
$ok($c['why'] === '' && array_keys($c['files']) === ['tools/pm-task/land.py', 'tools/pm-task/test_land.py'] && $c['files']['tools/pm-task/land.py']['fp'] === $fp($LAND) && $c['files']['tools/pm-task/test_land.py']['fp'] === 'new', 'collect: a tools-only plan\'s files, from this repository (a new test file may be named)', [$c['why'], array_keys($c['files'])]);
$ok(str_contains(DraftCheck::prompt($t, $c), 'TOOLING: this ticket changes the repository\'s own tooling') && str_contains(DraftCheck::prompt($t, $c), '<file path="tools/pm-task/land.py"'), 'the prompt says the files are the repository\'s tooling and carries them');
$mixed = DraftCheck::collect(['id' => 9, 'what' => 'x', 'build_brief' => 'b', 'done_when' => 'd'], ['app/lib/X.php', 'tools/x-tests/t.php'], null, []);
$ok($mixed['why'] === '' && array_keys($mixed['files']) === ['app/lib/X.php'] && !str_contains(DraftCheck::prompt(['id' => 9], $mixed), 'TOOLING:'), 'collect: a mixed plan\'s draft carries only the site\'s files (its tests stay the apply session\'s)');
$none = DraftCheck::collect(['id' => 9, 'what' => 'x', 'build_brief' => 'b', 'done_when' => 'd'], ['releases/batch.json'], null, []);
$ok(str_contains($none['why'], 'names no file of the site') && str_contains($none['why'], 'tools/, .github/ or workers/'), 'collect: a plan naming neither goes back to the Project Manager, naming both kinds');
$dir = DraftCheck::collect(['id' => 9, 'what' => 'x', 'build_brief' => 'b', 'done_when' => 'd'], ['tools/pm-task'], null, []);
$ok(str_contains($dir['why'], 'is not a file'), 'collect: a tooling folder is refused (name the file)', $dir['why']);
$down = DraftCheck::collect(['id' => 9, 'what' => 'x', 'build_brief' => 'b', 'done_when' => 'd'], ['tools/a.py'], fn ($p) => [502, null], []);
$ok($down['retry'] && str_contains($down['why'], 'The repository did not answer for tools/a.py'), 'collect: the repository not answering is asked again later, said as the repository');
// the real reader's rule for a 404, on the seam for GitHub
DraftCheck::$read = null; $urls = [];
DraftCheck::$get = function (string $url, string $tok, int $t) use (&$urls) { $urls[] = $url; return str_contains($url, '/contents/tools?') ? [200, '[]'] : (str_contains($url, 'land.py') ? [200, 'X'] : [404, null]); };
$ok(DraftCheck::mirrorRead('tools/pm-task/land.py') === [200, 'X'] && str_contains($urls[0], 'repos/degraffics/traversence/contents/tools/pm-task/land.py?ref=main'), 'a tooling path is read from this repository\'s main, not the mirror', $urls);
$ok(DraftCheck::mirrorRead('tools/pm-task/new.py') === [404, null], '… a 404 is "new" only when the repository\'s folder answered');
DraftCheck::$get = fn ($u, $tok, $t) => [404, null];
$ok(DraftCheck::mirrorRead('tools/pm-task/new.py') === [403, null], '… else it is "couldn\'t see it", never a new file');
DraftCheck::$get = fn ($u, $tok, $t) => [200, json_encode(['status' => 'behind'])]; $ok(DraftCheck::onMain($SHA) === true, 'onMain: GitHub\'s compare main...<commit> "behind" or "identical": main holds it');
DraftCheck::$get = fn ($u, $tok, $t) => [200, json_encode(['status' => 'ahead'])]; $ok(DraftCheck::onMain($SHA) === false, 'onMain: "ahead" or "diverged": it doesn\'t');
DraftCheck::$get = fn ($u, $tok, $t) => [502, null]; $ok(DraftCheck::onMain($SHA) === null && DraftCheck::onMain('not-a-sha') === false, 'onMain: GitHub silent is "unknown", never guessed');
DraftCheck::$get = null; DraftCheck::$read = function (string $p) use (&$files) { return $files[$p] ?? null; };

// ---- 4. the check
$answer = fn (string $path, string $fpv, string $old, string $new) => "PLAN:\n- the change\n\nFILES:\n$path @ $fpv\n\nCHANGES:\n=== $path ===\n<<<<<<< OLD\n$old\n=======\n$new\n>>>>>>> NEW\n";
$pdo->exec("UPDATE control_gauge_tasks SET in_scope = 'tools/pm-task/land.py' WHERE id = $t1"); $t = GaugeTasks::task($pdo, $t1);
$c = DraftCheck::collect($t, DraftCheck::scopeFor($pdo, $t), null, []); DraftCheck::keepContext($pdo, $t1, $c['ctx']);
$res = DraftCheck::onAnswer($pdo, $t1, $answer('tools/pm-task/land.py', $fp($LAND), '    return on_main(z)', "    push(z)\n    return on_main(z)"));
$ok($res === 'pass' && $recs($t1, 'Draft check: pass%') === 1, 'a tooling draft, its file unchanged since its fingerprint and inside the plan: pass', $res);
$files['tools/pm-task/land.py'] = $LAND . "# moved\n";
$ok(DraftCheck::onAnswer($pdo, $t1, $answer('tools/pm-task/land.py', $fp($LAND), '    return on_main(z)', 'x')) === 'redraft', '… a tooling file that moved on main since: redrafted (the pipeline\'s, as a site file)');
$files['tools/pm-task/land.py'] = $LAND;
$t2 = $mk('building', '.github/workflows/pm-task.yml'); $t = GaugeTasks::task($pdo, $t2);
$c = DraftCheck::collect($t, DraftCheck::scopeFor($pdo, $t), null, []); DraftCheck::keepContext($pdo, $t2, $c['ctx']);
$res = DraftCheck::onAnswer($pdo, $t2, $answer('.github/workflows/pm-task.yml', $fp($YML), 'name: PM task call', 'name: PM task'));
$ok($res === 'high-risk' && $recs($t2, 'Draft check: high-risk — It touches the repository\'s workflows%') === 1 && $recs($t2, 'Tier 4 review needed before this draft is applied:%', 'question') === 1, 'a draft that touches .github/workflows/ is high-risk: its Tier 4 review comes first', $res);
$pdo->prepare("INSERT INTO control_ticket_sessions (task_id, at, session, role, kind, body) VALUES (?, UTC_TIMESTAMP(), 'system · Project Manager', '', 'result', ?)")->execute([$t2, "Batch b1 ended.\nOutput: research/ai-results/site-draft-$t2/draft-$t2.md."]);
$ok(str_contains(DraftCheck::applyGate($pdo, $t2), 'not been checked yet') || str_contains(DraftCheck::applyGate($pdo, $t2), 'Tier 4 review'), '… and its apply is held until then (applyGate)', DraftCheck::applyGate($pdo, $t2));

// ---- 5. the brief
$call = '1032-261211160000';
$b = TaskCall::briefFrom(GaugeTasks::task($pdo, $t1), 'apply', ['batch' => 'b1', 'record' => 5, 'files' => ['research/ai-results/site-draft-1032/draft-1032.md']], ['tools/pm-task/land.py'], $call, 'PM task call (' . $call . ')');
$ok(str_contains($b, 'apply_draft.py <the draft-<id>.md named above> --repo . --out .') && str_contains($b, 'git checkout -b pm-task-' . $call) && str_contains($b, 'Never push to main') && str_contains($b, 'Release: none: a tools-only ticket has no site release'), 'a tools-only apply\'s brief: apply_draft.py --repo, its branch, the job lands it, no release');
$ok(!str_contains($b, '--team-ticket') && !str_contains($b, '--mirror traverse-3way-sync to send.py') && !str_contains($b, 'queue.py release ' . $t1) && !str_contains($b, 'and send it with send.py'), '… and nothing about send.py, a zip, claims or naming a release');
$b2 = TaskCall::briefFrom(GaugeTasks::task($pdo, $t1), 'apply', ['batch' => 'b1', 'record' => 5, 'files' => []], ['app/lib/X.php', 'tools/x-tests/t.php'], $call, 'PM task call (' . $call . ')');
$ok(str_contains($b2, '--mirror traverse-3way-sync --out build') && str_contains($b2, '--team-ticket') && str_contains($b2, 'send it with send.py as its plan says') && !str_contains($b2, 'Tools-only:'), 'a site (or mixed) apply\'s brief is as before: the mirror, send.py, its zip named');
$b3 = TaskCall::briefFrom(GaugeTasks::task($pdo, $t1), 'collect', null, [], $call, 'PM task call (' . $call . ')', 'Draft needs the Project Manager: names no file');
$ok(str_contains($b3, 'as tools/…, .github/… or workers/… paths only') && str_contains($b3, 'never name a tools/ file beside a site file'), 'a collect call is told a tools-only ticket names its tooling files, and a site ticket never does');

// ---- 6. the landing: evidence, the stage path, Done
$land = function (int $id, string $call, string $detail) use ($pdo) {
    $as = 'PM task call (' . $call . ')';
    QueueDispatch::record($pdo, $id, 'system · Project Manager', 'decision', 'Called a task session (apply, call ' . $call . '): repository_dispatch pm-task', 'project-manager');
    $pdo->prepare("UPDATE control_gauge_tasks SET session = ? WHERE id = ?")->execute([$as, $id]);
    QueueDispatch::record($pdo, $id, $as, 'outcome', 'Task call ' . $call . ': ' . $detail . ' · run: https://github.com/degraffics/traversence/actions/runs/1', 'PM task call');
};
$t3 = $mk('building', 'tools/pm-task/land.py');
GaugeTasks::queue($pdo);
$ok($row($t3)['stage'] === 'building' && !$moves($t3), 'a tools-only ticket with nothing landed stays at Building');
// (a) GitHub says main doesn't hold it: the landing doesn't count
DraftCheck::$onMain = fn (string $s) => false; $sent = [];
$land($t3, $t3 . '-261211160001', 'done · tests pass · landed on main with no site release (' . $SHA . ')');
$ok($row($t3)['stage'] === 'building' && $recs($t3, 'Landed on main:%') === 0 && $recs($t3, '%GitHub says main doesn\'t hold that commit%', 'incident') === 1 && $recs($t3, 'Help request%', 'question') === 1, 'a commit GitHub doesn\'t find in main: no evidence, the call failed the normal way (incident, help request)', [$row($t3)['stage']]);
// (b) GitHub silent: waits, asked again at the backstop, never hammered
$t4 = $mk('building', 'tools/pm-task/land.py, tools/pm-task/test_land.py'); $asks = 0;
DraftCheck::$onMain = function (string $s) use (&$asks) { $asks++; return null; };
$land($t4, $t4 . '-261211160002', 'done · tests pass · landed on main with no site release (' . $SHA . ')');
$ok($row($t4)['stage'] === 'building' && $recs($t4, 'Landing not confirmed yet: GitHub didn\'t answer for commit ' . $SHA . '%', 'decision') === 1 && $recs($t4, 'Help request%') === 0 && $asks === 1, 'GitHub silent: the ticket waits at Building, said on the ticket, no failure');
GaugeTasks::queue($pdo); GaugeTasks::queue($pdo);
$ok($asks === 1 && $row($t4)['stage'] === 'building', '… not asked again before the 5-minute backstop (two reads, no call)', $asks);
$pdo->exec("UPDATE control_ticket_sessions SET at = UTC_TIMESTAMP() - INTERVAL 6 MINUTE WHERE task_id = $t4 AND body LIKE 'Landing not confirmed yet%'");
GaugeTasks::queue($pdo); GaugeTasks::queue($pdo);
$ok($asks === 2 && $row($t4)['stage'] === 'building', '… asked once at the backstop; still silent: once, then the next backstop', $asks);
$pdo->exec("UPDATE control_ticket_sessions SET at = UTC_TIMESTAMP() - INTERVAL 6 MINUTE WHERE task_id = $t4 AND body LIKE 'Landing not confirmed yet%'");
DraftCheck::$onMain = fn (string $s) => true; $sent = [];
GaugeTasks::queue($pdo);
$ok($row($t4)['stage'] === 'confirmation' && $moves($t4) === ['building>implementation', 'implementation>confirmation'] && $recs($t4, 'Landed on main: ' . $SHA . ' —%confirmed at the backstop%', 'release') === 1, '… GitHub answers: the evidence is recorded and the ticket moves on', [$row($t4)['stage'], $moves($t4)]);
// (c) the happy path, on the outcome's own event
$t5 = $mk('building', 'tools/pm-task/land.py'); $sent = [];
$land($t5, $t5 . '-261211160003', 'done · tests pass (cost $1.20) · landed on main with no site release (' . $SHA . ')');
$a = $row($t5);
$ok($a['stage'] === 'confirmation' && $moves($t5) === ['building>implementation', 'implementation>confirmation'] && $a['rel'] === '', 'landed and seen in main: Building → Implementation → Confirmation at once, no release named', [$a['stage'], $moves($t5)]);
$ok($recs($t5, 'Landed on main: ' . $SHA . ' — repository tooling only, no site release: the site saw the commit in main%', 'release') === 1 && $recs($t5, 'Help request%') === 0, '… its evidence is the Project Manager\'s record of the commit');
$v = array_values(array_filter($sent, fn ($p) => (int) $p['ticket'] === $t5));
$ok(count($v) === 1 && $v[0]['kind'] === 'verify', '… and its verify call starts (once)', array_map(fn ($p) => $p['kind'], $v));
GaugeTasks::queue($pdo); GaugeTasks::queue($pdo);
$ok($row($t5)['cleared_at'] === null && count(array_filter($sent, fn ($p) => (int) $p['ticket'] === $t5)) === 1, 'not Done on the landing alone: it waits for its verify call (no second call)');
$vc = $v[0]['call'] ?? 'x'; $pdo->prepare("UPDATE control_gauge_tasks SET session = ? WHERE id = ?")->execute(['PM task call (' . $vc . ')', $t5]);
QueueDispatch::record($pdo, $t5, 'PM task call (' . $vc . ')', 'outcome', 'Task call ' . $vc . ': failed · the test still fails · run: https://github.com/x/y/actions/runs/2', 'PM task call');
GaugeTasks::queue($pdo);
$ok($row($t5)['cleared_at'] === null && $row($t5)['stage'] === 'confirmation', 'a failed verify: still not Done');
QueueDispatch::record($pdo, $t5, 'PM task call (' . $vc . ')', 'outcome', 'Task call ' . $vc . ': done · every part of the Done when shown · run: https://github.com/x/y/actions/runs/3', 'PM task call');
GaugeTasks::queue($pdo);
$a = $row($t5);
$ok($a['cleared_at'] !== null && $a['done_how'] === 'Done: its change is on main (' . $SHA . ') and its verify call passed', 'its verify call passed: Done, on evidence, naming the commit', $a['done_how']);
// (d) with steps: Done once a person confirmed every step (and it landed)
$t6 = $mk('building', 'tools/page-audit/live-read.mjs'); $sid = GaugeTasks::stepAdd($pdo, $t6, 'the reader', 'reads the queue', 'the test passes', 'tester');
$land($t6, $t6 . '-261211160004', 'done · ok · landed on main with no site release (' . $SHA . ')');
GaugeTasks::queue($pdo);
$ok($row($t6)['stage'] === 'confirmation' && $row($t6)['cleared_at'] === null, 'with an open step: at Confirmation, not Done');
$pdo->exec("UPDATE control_gauge_task_steps SET done_at = UTC_TIMESTAMP(), done_by = 'tester' WHERE id = $sid"); GaugeTasks::queue($pdo);
$ok($row($t6)['cleared_at'] !== null && $row($t6)['done_how'] === 'Done: its change is on main (' . $SHA . '), and every step is confirmed', '… every step confirmed: Done', $row($t6)['done_how']);

// ---- 7. what must not count
// a site plan whose call claims a tools-only landing: a site file reaches the site only through a release
$t7 = $mk('building', 'app/lib/X.php'); DraftCheck::$onMain = fn (string $s) => true;
$land($t7, $t7 . '-261211160005', 'done · ok · landed on main with no site release (' . $SHA . ')');
$ok($row($t7)['stage'] === 'building' && $recs($t7, 'Landed on main:%') === 0 && $recs($t7, '%the ticket\'s plan names site files%', 'incident') === 1, 'a site plan: "landed with no site release" never counts (failed, with why)');
// a mixed plan: the same; it needs its release named, then goes the release's way
$t8 = $mk('building', 'app/lib/X.php, tools/x-tests/t.php');
$land($t8, $t8 . '-261211160006', 'done · ok · landed on main with no site release (' . $SHA . ')');
$ok($row($t8)['stage'] === 'building' && $recs($t8, 'Landed on main:%') === 0, 'a mixed plan still needs its site release: a landing alone moves nothing');
$pdo->exec("UPDATE control_ticket_sessions SET answered_at = UTC_TIMESTAMP() WHERE task_id = $t8"); GaugeTasks::release($pdo, $t8, 'mixed-8.zip', 'tester'); GaugeTasks::queue($pdo);
$ok($row($t8)['stage'] === 'implementation', '… its release named: Implementation, and Live and the byte-check decide the rest (as before)');
$pdo->exec("INSERT INTO site_releases (zip_name, state, log, live_at) VALUES ('mixed-8.zip', 'live', '[]', NOW())"); GaugeTasks::queue($pdo);
$ok($row($t8)['stage'] === 'confirmation' && $row($t8)['cleared_at'] === null, '… live without its byte-check: at Confirmation, never Done');
// a call's (or a session's) own "Landed on main" record is not the evidence
$t9 = $mk('building', 'tools/pm-task/land.py');
QueueDispatch::record($pdo, $t9, 'PM task call (' . $t9 . '-261211160007)', 'release', 'Landed on main: ' . $SHA . ' — trust me', 'project-manager');
QueueDispatch::record($pdo, $t9, 'Session (session_x)', 'release', 'Landed on main: ' . $SHA, 'project-manager');
GaugeTasks::queue($pdo);
$ok($row($t9)['stage'] === 'building' && GaugeTasks::landedOnMain($pdo, $row($t9)) === '', 'a call\'s or a session\'s own "Landed on main" record moves nothing: only the site\'s, after its own check');
// sent back to Building after landing: the old evidence doesn't count again
$pdo->exec("UPDATE control_gauge_task_moves SET at = at - INTERVAL 10 MINUTE WHERE task_id = $t4"); $pdo->exec("UPDATE control_ticket_sessions SET at = at - INTERVAL 10 MINUTE WHERE task_id = $t4");
GaugeTasks::move($pdo, $t4, 'building', 'tester', 'its verify found the fix incomplete'); GaugeTasks::queue($pdo);
$ok($row($t4)['stage'] === 'building' && GaugeTasks::landedOnMain($pdo, $row($t4)) === '', 'moved back to Building with a reason: its earlier landing is not evidence for the next one');
// unchanged: a ticket that is not tools-only, no release, at Confirmation with no steps is Done "confirmed" as before
$t10 = $mk('confirmation', 'app/lib/X.php'); GaugeTasks::queue($pdo);
$ok($row($t10)['cleared_at'] !== null && $row($t10)['done_how'] === 'Done: confirmed', '(unchanged) a ticket with no release and no steps at Confirmation is Done "confirmed", as before');

echo "\n$pass passed, $fail failed\n"; exit($fail ? 1 : 0);
