<?php
// The plan step (CEO queue move 1190, 2026-12-09): DraftCheck sent #370, #372, #373, #374 back with "Draft needs the Project Manager:
// … its plan names no file of the site" and nothing answered it. Checks, on the real classes (DraftCheck, TaskCall, GaugeTasks::fromGit,
// TeamRunner::draftBatch) against MariaDB:
//   - the PM answers the ask itself: draftBatch starts collect task calls (repository_dispatch pm-task, kind collect), up to 3 a run (#628),
//     one per ticket per UTC day, never for an ask a collect can't answer (Done when; split the ticket), never with calls switched off;
//   - the collect call's brief tells it to read the live mirror, name the files and write the brief, and record them with queue.py plan;
//   - the moves 'scope' and 'build_brief' set in_scope and build_brief, each recorded on the ticket ("Plan set: …"); a scope answers
//     the open "Draft needs" ask; a scope naming no site file is refused; a task call may set them only as the ticket's running collect;
//   - after the call, draftBatch collects the named files and asks the batch draft.
// Run: php tools/batch-tests/planstep_test.php <root>/app   (it resets lv_main; MariaDB or MySQL, user tv/tv; a .env naming DB_DATABASE=lv_main
// four folders above app/lib, as tools/team-tests/tick-lease.php)
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); if (!is_dir($app . '/lib')) { fwrite(STDERR, "usage: php planstep_test.php <root>/app\n"); exit(2); }
putenv('TV_TEST=1');
require_once $app . '/lib/Database.php';
$pdo = Database::connection(); $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('DROP DATABASE IF EXISTS lv_main'); $pdo->exec('CREATE DATABASE lv_main CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'); $pdo->exec('USE lv_main');
$pdo->exec("CREATE TABLE team_roster (id INT AUTO_INCREMENT PRIMARY KEY, slug VARCHAR(60))");
$pdo->exec("CREATE TABLE feature_switches (switch_key VARCHAR(60) PRIMARY KEY, state VARCHAR(10), share_pct INT DEFAULT 0, killed TINYINT DEFAULT 0, note VARCHAR(255), updated_by INT NULL, updated_at DATETIME)");
$pdo->exec("CREATE TABLE ai_batches (id INT AUTO_INCREMENT PRIMARY KEY, ticket INT, status VARCHAR(20))");
foreach (['GaugeTasks', 'QueueDispatch', 'TaskCall', 'TeamRunner', 'DraftCheck'] as $c) require_once $app . '/lib/' . $c . '.php';
GaugeTasks::ensure($pdo); QueueDispatch::ensure($pdo); QueueDispatch::ensureRecords($pdo); TeamRunner::ensure($pdo);
// build_brief comes from a migration on the live database (Piece 2, P2-3): added here as it is there
if (!$pdo->query("SHOW COLUMNS FROM control_gauge_tasks LIKE 'build_brief'")->fetch()) $pdo->exec('ALTER TABLE control_gauge_tasks ADD COLUMN build_brief TEXT NULL');
$pass = 0; $fail = 0;
$t = function (string $n, bool $ok, $got = null) use (&$pass, &$fail) { if ($ok) { $pass++; echo "  ok  $n\n"; } else { $fail++; echo "FAIL  $n" . ($got !== null ? ' — ' . json_encode($got, JSON_UNESCAPED_UNICODE) : '') . "\n"; } };

$pdo->exec("INSERT INTO feature_switches (switch_key, state, killed, updated_at) VALUES ('pm_task_calls', 'on', 0, UTC_TIMESTAMP())");   // On live (decisions/0182)
$sent = []; TaskCall::$sender = function (string $ev, array $p) use (&$sent) { $sent[] = [$ev, $p]; return ''; };
$add = function (int $id, array $x = []) use ($pdo) {
    $r = $x + ['ticket' => 'work', 'stage' => 'building', 'what' => 'Staging collation done right (w' . $id . ')', 'goal' => 'g', 'done_when' => 'd', 'build_brief' => 'Align the compared columns.', 'in_scope' => ''];
    $pdo->prepare("INSERT INTO control_gauge_tasks (id, gauge, item, what, why, source, kind, ticket, stage, goal, done_when, build_brief, in_scope, session, at)
        VALUES (?, 'area:records', ?, ?, 'why', '', 'fix', ?, ?, ?, ?, ?, ?, '', UTC_TIMESTAMP())")->execute([$id, $r['what'], $r['what'], $r['ticket'], $r['stage'], $r['goal'], $r['done_when'], $r['build_brief'], $r['in_scope']]);
};
$ask = function (int $id, string $why) use ($pdo) { $pdo->prepare("INSERT INTO control_ticket_sessions (task_id, at, session, role, kind, body) VALUES (?, UTC_TIMESTAMP(), 'system · Project Manager', 'project-manager', 'question', ?)")->execute([$id, 'Draft needs the Project Manager: ' . $why]); };
$open = fn (int $id) => (int) $pdo->query("SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = $id AND kind = 'question' AND answered_at IS NULL AND body LIKE 'Draft needs%'")->fetchColumn();
$recs = fn (int $id, string $like) => (int) $pdo->query("SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = $id AND body LIKE " . $pdo->quote($like))->fetchColumn();
$task = fn (int $id) => GaugeTasks::task($pdo, $id);
$qOf = fn (array $ids) => array_map(fn ($i) => GaugeTasks::task($pdo, $i) + ['state' => 'open'], $ids);
$none = function (string $p) { return [404, null]; };
$NOFILE = 'Not drafted: its plan names no file of the site (app/, website/ or trvgo/). Back to the Project Manager to name them.';

// 1. pure: when the PM calls a collect session
$t('collectDue: an open "names no file" ask, none today, on → call', DraftCheck::collectDue('Draft needs the Project Manager: ' . $NOFILE, 0, 0, true) === '');
$t('… a missing Brief is a collect task too', DraftCheck::collectDue('Draft needs the Project Manager: Not drafted: the ticket still lacks a Brief. Back…', 0, 0, true) === '');
$t('… Done when is the PM\'s to fill, not a collect', DraftCheck::collectDue('Draft needs the Project Manager: Not drafted: the ticket still lacks Done when.', 0, 0, true) !== '');
$t('… "Split the ticket" is not a collect', DraftCheck::collectDue('Draft needs the Project Manager: Not drafted: its plan names 14 files (at most 12 in one draft). Split the ticket.', 0, 0, true) !== '');
$t('… no ask, no call; calls off, no call', DraftCheck::collectDue('', 0, 0, true) !== '' && str_contains(DraftCheck::collectDue($NOFILE, 0, 0, false), 'switched off'));
$t('… ' . DraftCheck::lim('collect_per_day') . ' per ticket per day (one per draft), no cap a day in all (Jason, 2026-12-09)', DraftCheck::collectDue($NOFILE, DraftCheck::lim('collect_per_day') - 1, 1, true) === '' && str_contains(DraftCheck::collectDue($NOFILE, DraftCheck::lim('collect_per_day'), 1, true), 'today') && DraftCheck::collectDue($NOFILE, 0, 500, true) === '' && !defined('DraftCheck::COLLECT_DAY_MAX'));
$t('… a draft\'s questions are a collect task (CEO, 2026-12-09: #11 sat)', DraftCheck::collectDue('Draft needs the Project Manager: It asks 3 question(s): tools/control-board-tests/loads-receipt.php is not among the files. Fill the ticket…', 1, 1, true) === '');
$t('… a file too large to carry whole is a collect task (#370, #374)', DraftCheck::collectDue('Draft needs the Project Manager: Not drafted: app/lib/Releases.php is 174599 bytes, too large to carry whole. Back to the Project Manager to name the functions or split the ticket.', 1, 1, true) === '');
$t('scopeFns: path::fn1,fn2 (checkout.py\'s notation) keeps each path\'s functions; a plain path names none (#628)', TaskCall::scopeFns("app/admin/control-console.php::tv_cb_development,tv_cb_site_health\nwebsite/admin/client-order.php::paint, app/lib/Foo.php; app/lib/Releases.php::Releases::reviewed,reviewLead.") === ['app/admin/control-console.php' => ['tv_cb_development', 'tv_cb_site_health'], 'website/admin/client-order.php' => ['paint'], 'app/lib/Releases.php' => ['reviewed', 'reviewLead']], TaskCall::scopeFns("app/admin/control-console.php::tv_cb_development,tv_cb_site_health\nwebsite/admin/client-order.php::paint, app/lib/Foo.php; app/lib/Releases.php::Releases::reviewed,reviewLead."));
$t('… scopeOf and sitePaths still give the plain paths', TaskCall::scopeOf('app/admin/sections.php::tv_admin_mod_today, app/lib/Foo.php') === ['app/admin/sections.php', 'app/lib/Foo.php'] && DraftCheck::sitePaths('app/admin/sections.php::a,b website/x.php') === ['app/admin/sections.php', 'website/x.php']);
$t('… the same file twice: its functions joined, each once', TaskCall::scopeFns('app/lib/A.php::x,y and app/lib/A.php::y,z') === ['app/lib/A.php' => ['x', 'y', 'z']]);
$t('sitePaths: only app/, website/ and trvgo/ files', DraftCheck::sitePaths("app/lib/A.php\nwebsite/b.php, tools/x.py; trvgo/c.php") === ['app/lib/A.php', 'website/b.php', 'trvgo/c.php']);

// 2. draftBatch answers the open ask with one collect call (#372 as live: brief written, no file named, an open ask)
$add(372); $add(373); $ask(372, $NOFILE); $ask(373, $NOFILE);
$out = TeamRunner::draftBatch($pdo, 0, $qOf([372, 373]), $none);
$call = $sent[0][1] ?? [];
$t('draftBatch starts a collect task call for each open "Draft needs" ask (#628: up to 3 a run)', count($sent) === 2 && $sent[0][0] === 'pm-task' && ($call['kind'] ?? '') === 'collect' && ($sent[1][1]['kind'] ?? '') === 'collect' && str_contains($out, 'collect task session for each'), [$out, count($sent)]);
$cid = (int) ($call['ticket'] ?? 0); $other = $cid === 372 ? 373 : 372; $ocall = $sent[1][1] ?? [];
$t('… the other ticket\'s call in the same run', $cid > 0 && (int) ($ocall['ticket'] ?? 0) === $other && $recs($other, 'Called a task session (collect%') === 1);
$t('… recorded on the ticket with its limits, and the ticket names the call while it runs', $recs($cid, 'Called a task session (collect, call ' . $call['call'] . ')%') === 1 && (string) $task($cid)['session'] === $call['as']);
$b = (string) ($call['brief'] ?? '');
$t('… its brief: read the live mirror, name the files, write the brief, record with queue.py plan, change no file', str_contains($b, 'traverse-3way-sync') && str_contains($b, 'queue.py plan ' . $cid) && str_contains($b, '--scope') && str_contains($b, '--brief') && str_contains($b, 'change no file') && str_contains($b, 'names no file of the site') && str_contains($b, 'Draft no code'), $b);
$t('… within the collect limits (20 turns, 20 minutes, $3.50)', ($call['max_turns'] ?? 0) === 20 && ($call['minutes'] ?? 0) === 20 && (float) ($call['max_usd'] ?? 0) === 3.5);
$sent = []; TeamRunner::draftBatch($pdo, 0, $qOf([372, 373]), $none);
$t('the next run calls neither again (one per ticket a day)', count($sent) === 0, array_map(fn ($s) => $s[1]['ticket'], $sent));

// 3. the moves: scope and build_brief (GaugeTasks::fromGit → DraftCheck::setPlan)
$mv = function (int $n, array $m) use ($pdo) { $m['n'] = $n; return implode(' | ', GaugeTasks::fromGit($pdo, json_encode(['moves' => [$m]]))); };
$r = $mv(1, ['session' => 'PM task call (someone-else)', 'id' => $cid, 'scope' => 'app/lib/Foo.php']);
$t('a task call that is not the ticket\'s running collect call is refused', str_contains($r, 'refused') && trim((string) $task($cid)['in_scope']) === '', $r);
$r = $mv(2, ['session' => $ocall['as'], 'id' => $cid, 'scope' => 'app/lib/Foo.php']);
$t('… nor may another ticket\'s collect call set it', str_contains($r, 'refused'), $r);
$r = $mv(3, ['session' => $call['as'], 'id' => $cid, 'scope' => 'tools/x.py, releases/y.json']);
$t('a scope naming no file of the site is refused, nothing written, the ask still open', str_contains($r, 'refused') && str_contains($r, 'none named') && $open($cid) === 1, $r);
$r = $mv(4, ['session' => $call['as'], 'id' => $cid, 'scope' => "app/lib/Foo.php\nwebsite/admin/x.php", 'build_brief' => "Foo::a(): compare the collation.\nTest: tools/x."]);
$tk = $task($cid);
$t('the running collect call sets scope and brief', str_contains($r, 'Plan set: scope app/lib/Foo.php, website/admin/x.php; build brief') && $tk['in_scope'] === "app/lib/Foo.php\nwebsite/admin/x.php" && $tk['build_brief'] === "Foo::a(): compare the collation.\nTest: tools/x.", $r);
$t('… recorded on the ticket, and the "Draft needs" ask is answered', $recs($cid, 'Plan set: %') === 1 && $open($cid) === 0 && $recs($cid, '%ask is answered%') === 1);
$r = $mv(5, ['session' => $call['as'], 'id' => $cid, 'scope' => "app/lib/Foo.php\nwebsite/admin/x.php"]);
$t('the same scope again: unchanged, no second record', str_contains($r, 'plan unchanged') && $recs($cid, 'Plan set: %') === 1, $r);
$r = $mv(6, ['session' => 'Builder (session_x)', 'id' => $other, 'build_brief' => 'Only the brief.']);
$t('a session sets a brief alone; the ask stays open until a scope names the files', str_contains($r, 'Plan set: build brief') && $task($other)['build_brief'] === 'Only the brief.' && $open($other) === 1, $r);
$r = $mv(7, ['session' => 'Builder (session_x)', 'id' => $other, 'build_brief' => '  ']);
$t('an empty brief is refused', str_contains($r, 'refused'), $r);

// 4. the call ends; the next run drafts it with the files
$r = $mv(8, ['session' => $call['as'], 'id' => $cid, 'record' => ['kind' => 'outcome', 'body' => 'Task call ' . $call['call'] . ': done · scope and brief set']]);
$t('the call\'s outcome clears the ticket\'s session', (string) $task($cid)['session'] === '', $r);
$files = ['app/lib/Foo.php' => "<?php\nfinal class Foo {}\n", 'website/admin/x.php' => null];
$reads = []; $live = function (string $p) use (&$reads, $files) { $reads[] = $p; return array_key_exists($p, $files) && $files[$p] !== null ? [200, $files[$p]] : [404, null]; };
$sent = []; $out = TeamRunner::draftBatch($pdo, $cid, $qOf([$cid]), $live);   // BatchRun's send needs its own tables and the API: past the collect is enough here
$t('the next run collects the named files for the batch draft: no ask back to the PM, no new collect call', $reads === ['app/lib/Foo.php', 'website/admin/x.php'] && $open($cid) === 0 && $sent === [], [$out, $reads]);

// 5. bounds: one per ticket a day; an ask a collect can't answer; switched off
$pdo->exec("UPDATE control_gauge_tasks SET session = '' WHERE id = $other");
$ask($cid, $NOFILE);
for ($i = 1; $i < DraftCheck::lim('collect_per_day'); $i++) {   // its other collect calls of the day, each ended (so none counts as still running)
    $pdo->exec("INSERT INTO control_ticket_sessions (task_id, at, session, role, kind, body) VALUES ($cid, UTC_TIMESTAMP(), 'pm', 'project-manager', 'decision', 'Called a task session (collect, call d$i): repository_dispatch pm-task')");
    $pdo->exec("INSERT INTO control_ticket_sessions (task_id, at, session, role, kind, body) VALUES ($cid, UTC_TIMESTAMP(), 'pm', 'project-manager', 'outcome', 'Task call d$i: done · x')");
}
$t('its ' . DraftCheck::lim('collect_per_day') . ' collect calls made today: no more on that ticket today', str_contains(DraftCheck::askCollect($pdo, $cid), 'today'));
$add(374); $ask(374, 'Not drafted: the ticket still lacks Done when. Back to the Project Manager to fill.');
$sent = []; $w = DraftCheck::askCollect($pdo, 374);
$t('an ask for Done when gets no collect call', $sent === [] && str_contains($w, 'Project Manager'), $w);
$add(370); $ask(370, $NOFILE);
$pdo->exec("UPDATE feature_switches SET state = 'off' WHERE switch_key = 'pm_task_calls'"); require_once $app . '/lib/Switches.php'; Switches::fresh($pdo, 'pm_task_calls');   // the request's cache read again
$sent = []; $w = DraftCheck::askCollect($pdo, 370);
$t('task calls switched off: no collect call', $sent === [] && $w !== '', $w);

// 7. #628: live, every waiting ticket had an open PM help request, and #372 an apply escalation (2 failed apply calls): TaskCall's
// gate refused the collect for those, and nothing said so. A collect isn't held by them; two failed collect calls still escalate.
$pdo->exec("UPDATE feature_switches SET state = 'on' WHERE switch_key = 'pm_task_calls'"); Switches::fresh($pdo, 'pm_task_calls');
$add(380); $ask(380, $NOFILE);
QueueDispatch::record($pdo, 380, 'system · Project Manager', 'question', 'Help request (the Project Manager, from run #41, for a session): Code couldn\'t settle this.', 'project-manager');
foreach (['380-a', '380-b'] as $c) { QueueDispatch::record($pdo, 380, 'system · Project Manager', 'decision', 'Called a task session (apply, call ' . $c . '): repository_dispatch pm-task', 'project-manager'); QueueDispatch::incident($pdo, 380, '0182', 'PM task call (' . $c . ')', 'its check failed', '', 'not retried'); }   // two failed apply calls (only apply and verify count, #628 R2)
$sent = []; $w = DraftCheck::askCollect($pdo, 380);
$t('an open help request and an apply escalation do not hold a collect call', $w === '' && count($sent) === 1 && $sent[0][1]['kind'] === 'collect', $w);
$t('… while an apply on that ticket is still held by them', str_contains(TaskCall::decide(TaskCall::state($pdo, 380), true, 'session', 'apply'), 'escalated'));
$c1 = $sent[0][1];
TaskCall::outcome($pdo, 380, $c1['as'], 'Task call ' . $c1['call'] . ': failed · no verdict');
QueueDispatch::incident($pdo, 380, '0182', 'PM task call (380-c)', 'x', '', 'y');
$pdo->exec("INSERT INTO control_ticket_sessions (task_id, at, session, role, kind, body) VALUES (380, UTC_TIMESTAMP(), 'pm', 'project-manager', 'decision', 'Called a task session (collect, call 380-c): repository_dispatch pm-task')");
$t('two failed collect calls: escalated, no more collect calls', TaskCall::collectFailures($pdo, 380) === 2 && str_contains(TaskCall::decide(TaskCall::state($pdo, 380), true, 'session', 'collect'), 'collect calls failed'));
$pdo->exec("UPDATE control_ticket_sessions SET at = DATE_SUB(UTC_TIMESTAMP(), INTERVAL 1 DAY) WHERE task_id = 380 AND body LIKE 'Called a task session (collect%'");   // a new day for the per-day bound
$w = DraftCheck::askCollect($pdo, 380); DraftCheck::askCollect($pdo, 380);
$t('a refused collect is said on the ticket once a day, with its reason', $w !== '' && $recs(380, 'Collect call not started: %escalated%') === 1, $w);

// 6. the other kinds' briefs are as before
$ab = TaskCall::briefFrom(['id' => 9, 'what' => 'w'], 'apply', null, ['app/lib/A.php'], 'c', 'PM task call (c)');
$t('an apply brief has no plan step and its paths', !str_contains($ab, 'plan step') && str_contains($ab, 'Paths you may touch: app/lib/A.php'));

// 8. #628 item 3: up to 3 collects a run, 12 a day, and the running ceiling (decisions/0182 Settled 2)
$t('the bounds, Thresholds settings with these defaults: 3 a run, 3 running, no day cap', DraftCheck::lim('collect_per_run') === 3 && DraftCheck::lim('collect_running_max') === 3 && isset(Thresholds::GATES['collect_per_run'], Thresholds::GATES['collect_running_max'], Thresholds::GATES['collect_per_day']) && !defined('DraftCheck::COLLECT_DAY_MAX'));
$t('collectDue: 3 collect sessions possibly running → no fourth (the ceiling)', str_contains(DraftCheck::collectDue($NOFILE, 0, 3, true, 3), 'Settled 2') && DraftCheck::collectDue($NOFILE, 0, 3, true, 2) === '');
$pdo->exec("UPDATE control_ticket_sessions SET at = DATE_SUB(UTC_TIMESTAMP(), INTERVAL 1 DAY) WHERE body LIKE 'Called a task session (collect%'");   // a new day: earlier calls neither count today nor run
foreach ([391, 392, 393, 394] as $i) { $add($i); $ask($i, $NOFILE); }
$sent = []; $out = TeamRunner::draftBatch($pdo, 0, $qOf([391, 392, 393, 394]), $none);
$t('four tickets asking: three collect calls this run, the fourth waits', count($sent) === 3 && str_contains($out, 'collect task session for each'), [$out, array_map(fn ($s) => $s[1]['ticket'], $sent)]);
$fourth = array_values(array_diff([391, 392, 393, 394], array_map(fn ($s) => (int) $s[1]['ticket'], $sent)))[0] ?? 0;
$sent = []; $w = DraftCheck::askCollect($pdo, $fourth);
$t('… and the next run holds it while the three may still be running (the ceiling), said on the ticket', $sent === [] && str_contains($w, 'Settled 2') && $recs($fourth, 'Collect call not started: %Settled 2%') === 1, $w);
$pdo->exec("UPDATE control_ticket_sessions SET at = DATE_SUB(UTC_TIMESTAMP(), INTERVAL 21 MINUTE) WHERE body LIKE 'Called a task session (collect%' AND at > DATE_SUB(UTC_TIMESTAMP(), INTERVAL 1 HOUR)");
$sent = []; $w = DraftCheck::askCollect($pdo, $fourth);
$t('… past their 20 minutes it starts', $w === '' && count($sent) === 1, $w);
$pdo->exec("INSERT INTO control_ticket_sessions (task_id, at, session, role, kind, body) SELECT 900 + n, DATE_SUB(UTC_TIMESTAMP(), INTERVAL 30 MINUTE), 'pm', 'project-manager', 'decision', 'Called a task session (collect, call x): repository_dispatch pm-task' FROM (SELECT 1 n UNION SELECT 2 UNION SELECT 3 UNION SELECT 4 UNION SELECT 5 UNION SELECT 6 UNION SELECT 7 UNION SELECT 8) z");
$add(395); $ask(395, $NOFILE);
$sent = []; $w = DraftCheck::askCollect($pdo, 395);
$t('no day cap in all (Jason, 2026-12-09): a thirteenth collect call of the day starts', $w === '' && count($sent) === 1, $w);

// 9. #628 (2026-12-10): a file too large to carry whole is drafted as the functions its plan names (path::fn1,fn2)
$cb = TaskCall::briefFrom(['id' => 9, 'what' => 'w'], 'collect', null, [], 'c', 'PM task call (c)', 'Draft needs the Project Manager: Not drafted: app/admin/sections.php is 264743 bytes, too large to carry whole.');
$t('the collect brief says to name a large file\'s functions as path::fn1,fn2 (at most ~6), not a smaller file', str_contains($cb, 'name the functions it changes as path::fn1,fn2 (functions or methods, at most ~6 (the CEO\'s #628 brief') && !str_contains($cb, 'name a smaller file instead'));
$big = "<?php\n// a large admin page\n\n" . str_repeat("// pad ......................................................................................\n", (int) (DraftCheck::room() / 90) + 10) . "\nfunction tv_big_one(): string\n{\n    return 'one';\n}\n";
$bigRead = function (string $p) use ($big) { return $p === 'app/admin/big.php' ? [200, $big] : [404, null]; };
$add(396, ['in_scope' => 'app/admin/big.php']); $sent = [];
TeamRunner::draftBatch($pdo, 396, $qOf([396]), $bigRead);
$t('a large file named without functions: back to the PM, the ask naming path::fn1,fn2', $open(396) === 1 && str_contains(DraftCheck::openAsk($pdo, 396), 'app/admin/big.php::fn1,fn2'), DraftCheck::openAsk($pdo, 396));
$r = $mv(30, ['session' => 'Builder (session_x)', 'id' => 396, 'scope' => 'app/admin/big.php::tv_big_one']);
$t('a scope naming its functions is set, said as path::fn, and answers the ask', str_contains($r, 'Plan set: scope app/admin/big.php::tv_big_one') && $open(396) === 0, $r);
$c = DraftCheck::collect($task(396), DraftCheck::scopeFor($pdo, $task(396)), $bigRead, DraftCheck::fnsFor($pdo, $task(396)));
$t('… and the draft carries that function as an excerpt, fingerprinted as the whole file', $c['why'] === '' && ($c['files']['app/admin/big.php']['excerpt'] ?? []) === ['tv_big_one'] && $c['files']['app/admin/big.php']['fp'] === DraftCheck::fp($big) && strlen($c['files']['app/admin/big.php']['text']) < 6000 && DraftCheck::fits($task(396), $c), $c['why']);

// #628: a check that found code assumed and not given ("Draft check: stale — Its PLAN assumes code it was not given: …"): fnsFor reads the
// names back from every such record, and the redraft's collect carries their definitions as read-only references
$pdo->prepare("INSERT INTO control_ticket_sessions (task_id, at, session, role, kind, body) VALUES (396, UTC_TIMESTAMP(), 'pm', 'project-manager', 'decision', ?)")->execute(['Draft check: stale — Its PLAN ' . DraftCheck::ASSUMED . 'Sched::run (app/lib/Sched.php), Svc::COMPANIES (app/lib/Svc.php). The redraft carries their definitions from the live mirror as references (#628; Corrections draft-guessed-api).']);
$fr = DraftCheck::fnsFor($pdo, $task(396));
$t('fnsFor reads the assumed names back from the check record (@refs), beside the plan\'s functions', ($fr['@refs'] ?? []) === ['Sched::run', 'Svc::COMPANIES'] && ($fr['app/admin/big.php'] ?? []) === ['tv_big_one'], json_encode($fr));
$refRead = function (string $p) use ($bigRead) { if ($p === 'app/lib/Sched.php') return [200, "<?php\nfinal class Sched {\n    public static function run(string \$j): void { /* ok=0 only on a fatal error */ }\n}\n"]; if ($p === 'app/lib/Svc.php') return [200, "<?php\nfinal class Svc { public const COMPANIES = ['cf' => ['Cloudflare', [['Billing', 'u']]]]; }\n"]; return $bigRead($p); };
$c = DraftCheck::collect($task(396), DraftCheck::scopeFor($pdo, $task(396)), $refRead, $fr);
$t('… and the redraft carries them as references, never as files', $c['why'] === '' && array_keys($c['refs']) === ['app/lib/Sched.php', 'app/lib/Svc.php'] && $c['ctx']['refs'] === ['Sched::run', 'Svc::COMPANIES'] && array_keys($c['files']) === ['app/admin/big.php'] && str_contains(DraftCheck::prompt($task(396), $c), 'ok=0 only on a fatal error'), $c['why'] . json_encode([array_keys($c['refs']), $c['ctx']['refs'] ?? null, array_keys($c['files'])]));

echo "\nplanstep: $pass passed, $fail failed\n"; exit($fail ? 1 : 0);
