<?php
// tools/queue-dispatch-tests/dispatch.php: the Work queue's push dispatch (Jason, 2026-12-03 §1; QueueDispatch) on a real
// MariaDB, with the live app (lib, admin, ui, data) and this build's files over it, against a fake GitHub (DocsRepo::$fake:
// the decisions' register, no claims). No AI key, so the PM's rules answer ($0); AuditClock asks nobody (no token).
//   php dispatch.php <live sync-app> <this build's folder>    (DB_HOST, DB_USERNAME, DB_PASSWORD: a bench login; database qd_test)
// The migration runs twice; the Founder's Approve dispatches at once to the Project Manager (the single-owner lock), runs the
// Pre-Build Scope Gate and moves a Tier 1–2 ticket that misses nothing to Building (Ready to Run); every other case holds at
// Planning with its exact reason (still missing, Tier 4 territory, Tier 5, a guard's open check, real money, a conversation's
// gap); a person's ticket is never taken; reassignment dispatches; the drain checks each at most once an hour and offers Ready
// to Run hourly; report() exports ready and hold; the approval's Undo still works after the PM's dispatch; the drain job is in
// Scheduler (JOBS, AUTO, not on staging).
declare(strict_types=1);
[$app, $build] = [rtrim($argv[1] ?? '', '/'), rtrim($argv[2] ?? '', '/')];
require_once dirname(__DIR__) . '/args_guard.php'; tv_args_guard('php dispatch.php <live sync-app> <build root>', ['app' => [$app, 'lib'], 'build' => [$build, 'app']]);   // ticket 405: refuse an empty or unsafe path before any copy
if (!is_file("$app/lib/GaugeTasks.php") || !is_file("$build/app/lib/QueueDispatch.php")) { fwrite(STDERR, "usage: php dispatch.php <live sync-app> <build folder>\n"); exit(2); }
$S = sys_get_temp_dir() . '/qd-' . getmypid(); @mkdir("$S/app/storage", 0775, true); @mkdir("$S/website", 0775, true);
foreach (['lib', 'admin', 'ui', 'data', 'scripts'] as $d) exec('cp -r ' . escapeshellarg("$app/$d") . ' ' . escapeshellarg("$S/app/$d"));
exec('cp -r ' . escapeshellarg("$build/app") . '/. ' . escapeshellarg("$S/app"));
$root = new PDO('mysql:host=' . (getenv('DB_HOST') ?: 'localhost') . ';charset=utf8mb4', getenv('DB_USERNAME') ?: 't', getenv('DB_PASSWORD') ?: 't', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$root->exec('DROP DATABASE IF EXISTS qd_test'); $root->exec('CREATE DATABASE qd_test CHARACTER SET utf8mb4');
putenv('TV_TEST=1'); putenv('DB_DATABASE=qd_test');
foreach (['DB_HOST' => 'localhost', 'DB_USERNAME' => 't', 'DB_PASSWORD' => 't'] as $k => $v) if (!getenv($k)) putenv("$k=$v");
require_once "$S/app/lib/Database.php"; require_once "$S/app/lib/DocsRepo.php";
$ok = 0; $bad = 0; $t = function (string $w, bool $p) use (&$ok, &$bad) { $p ? $ok++ : $bad++; echo ($p ? 'ok   ' : 'FAIL ') . "$w\n"; };
$throws = function (callable $f): string { try { $f(); return ''; } catch (Throwable $e) { return $e->getMessage(); } };
$index = "| Num | Title | Status | Replaced by | Notes |\n|---|---|---|---|---|\n| 0179 | [0179: Work queue tickets and the release batch](0179-batch.md) | Accepted |  | 0 |\n| 0180 | [0180: The organization and five-tier governance](0180.md) | Accepted |  | 0 |\n";
DocsRepo::$fake = function ($m, $url, $json) use ($index) {
    if ($m === 'GET' && str_ends_with($url, '/releases/checkouts.json')) return [200, '{"claims":[]}'];
    if ($m === 'GET' && str_ends_with($url, '/decisions/index.md')) return [200, $index];
    return [404, '{"message":"Not Found"}'];
};
$r = new ReflectionClass('DocsRepo'); if ($r->hasMethod('dir')) { $m = $r->getMethod('dir'); $m->setAccessible(true); foreach (glob($m->invoke(null) . '/*.txt') ?: [] as $f) @unlink($f); }
$pdo = Database::connection();
require_once "$S/app/lib/GaugeTasks.php"; require_once "$S/app/lib/TicketIntake.php"; require_once "$S/app/lib/QueueDispatch.php";
TicketIntake::ensure($pdo); GaugeTasks::ensure($pdo);
foreach (['ALTER TABLE control_gauge_tasks ADD COLUMN due_on DATE NULL', "ALTER TABLE control_gauge_tasks ADD COLUMN lane VARCHAR(40) NOT NULL DEFAULT ''", "ALTER TABLE control_gauge_tasks ADD COLUMN handoff VARCHAR(400) NOT NULL DEFAULT ''", "ALTER TABLE control_gauge_tasks ADD COLUMN build_brief TEXT NULL"] as $q) { try { $pdo->exec($q); } catch (Throwable $x) {} }

// 1. the migration: twice, no error, add-only
$mf = "$build/app/migrations/2026-12-03_queue_dispatch.sql"; $sql = (string) file_get_contents($mf);
foreach ([1, 2] as $run) { $e = ''; try { foreach (array_filter(array_map('trim', explode(";\n", preg_replace('/^--.*$/m', '', $sql)))) as $q) $pdo->exec($q); } catch (Throwable $x) { $e = $x->getMessage(); } $t("the migration runs (run $run)" . ($e ? ": $e" : ''), $e === ''); }
$t('the migration changes no rows (no UPDATE, DELETE, DROP)', !preg_match('/\b(UPDATE|DELETE|DROP|TRUNCATE|MODIFY)\b/i', preg_replace('/^--.*$/m', '', $sql)));
$cols = (string) $pdo->query("SELECT GROUP_CONCAT(COLUMN_NAME) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = 'qd_test' AND TABLE_NAME = 'control_gauge_tasks'")->fetchColumn();
$t('the ticket has hold, hold_at and offered_at', str_contains($cols, 'hold') && str_contains($cols, 'hold_at') && str_contains($cols, 'offered_at'));
$PM = QueueDispatch::pm($pdo);
$t('the Project Manager acts as "system · Project Manager"', $PM === 'system · Project Manager');

// 2. the Founder's Approve dispatches at once: Tier 2, nothing missing → Building, Ready to Run
// (design before build, queue move 25: a ticket that changes a page waits for its design review, so this one changes none)
$d1 = TicketIntake::start($pdo, 'The nightly crawl merge runs twice', 'issue', 'The crawl merge job\'s record shows a second run starting before the first ends; it should run once a night.', 'Jason', 7);
TicketIntake::edit($pdo, $d1, ['adrs' => '0179'], 'Jason');
[$tid, $msg] = TicketIntake::approve($pdo, $d1, 'Jason', 7, '', true); $T = GaugeTasks::task($pdo, $tid);
$t('approved: the PM has it (the lock), at Building', $T['owner'] === $PM && $T['stage'] === 'building');
$t('it reads Ready to Run, with no hold', QueueDispatch::ready($T) && (string) $T['hold'] === '' && QueueDispatch::badge($T)[0] === 'Building · ready to run');
$t('the toast says so', str_contains($msg, 'Approved: task #' . $tid) && str_contains($msg, 'ready to run') && str_contains($msg, 'Undo'));
$mv = GaugeTasks::moves($pdo, $tid); $last = end($mv);
$t('its History: Planning → Building by the PM, with the gate\'s reason', $last && $last['to_stage'] === 'building' && $last['who'] === $PM && str_contains($last['why'], 'Pre-Build Scope Gate'));
$t('it was offered (offered_at stamped)', (string) $T['offered_at'] !== '');
$rep = GaugeTasks::report($pdo); $row = array_values(array_filter($rep['requests'], fn ($x) => $x['id'] === $tid))[0] ?? [];
$t('report() exports it ready, with no hold', ($row['ready'] ?? null) === true && ($row['hold'] ?? 'x') === '' && ($row['owner'] ?? '') === $PM);
// its Undo still works: the PM's own dispatch isn't a start
$u = TicketIntake::undo($pdo, $d1, 'Jason');
$t('the approval\'s Undo works after the dispatch', str_contains($u, 'Undone') && GaugeTasks::task($pdo, $tid)['undone_at'] !== null && TicketIntake::get($pdo, $d1)['state'] === 'draft');

// 3. holds: each with its exact reason, at Planning
$mk = function (string $what, string $why, ?int $tier, string $adr = '0179', string $owner = '', array $extra = []) use ($pdo) {
    $id = GaugeTasks::add($pdo, 'area:issues', $what, $why, 'test', 'Jason', 7);
    GaugeTasks::edit($pdo, $id, ['goal' => $what, 'done_when' => 'its check passes'] + $extra, 'Jason');
    if ($adr !== '') GaugeTasks::adrAttach($pdo, $id, $adr, 'Jason');
    if ($tier !== null) $pdo->prepare('UPDATE control_gauge_tasks SET tier = ? WHERE id = ?')->execute([$tier, $id]);
    if ($owner !== '') GaugeTasks::assign($pdo, $id, $owner, 'Jason');
    return $id;
};
$h1 = $mk('Trim the board\'s old log rows', 'the log table grows', 2, '');
$d = QueueDispatch::dispatch($pdo, $h1, 'Jason'); $H = GaugeTasks::task($pdo, $h1);
$t('no decision attached: held, "Still missing: a decision attached"', $d['state'] === 'held' && $H['stage'] === 'planning' && str_contains($H['hold'], 'Still missing: a decision attached') && $H['owner'] === $PM);
$t('the hold is its badge, "Held", with the reason', QueueDispatch::badge($H)[0] === 'Held' && QueueDispatch::badge($H)[1] === $H['hold']);
GaugeTasks::noDecision($pdo, $h1, 'Jason');
$d = QueueDispatch::dispatch($pdo, $h1, 'Jason');
$t('"No decision applies" fixes it: dispatched again, Ready to Run, the hold gone', $d['state'] === 'ready' && GaugeTasks::task($pdo, $h1)['hold'] === '' && GaugeTasks::task($pdo, $h1)['stage'] === 'building');
$h2 = $mk('Change how refunds are approved', 'the refund rule', 2);
$d = QueueDispatch::dispatch($pdo, $h2, 'Jason');
$t('real money (a refund): held with 0180 §4.1', $d['state'] === 'held' && str_contains(GaugeTasks::task($pdo, $h2)['hold'], '0180 §4.1'));
$h3 = $mk('Rule on the new pricing', 'pricing', 5);
$t('Tier 5: held for the Founder\'s ruling', QueueDispatch::dispatch($pdo, $h3, 'Jason')['state'] === 'held' && str_contains(GaugeTasks::task($pdo, $h3)['hold'], 'Tier 5'));
$h4 = $mk('Fix app/lib/QuickBooksPay.php totals', 'QuickBooks totals', 2);
$d = QueueDispatch::dispatch($pdo, $h4, 'Jason');
$t('it touches a territory (QuickBooksPay): held for its Tier 4 review', $d['state'] === 'held' && str_contains(GaugeTasks::task($pdo, $h4)['hold'], 'Tier 4 review'));
$h5 = $mk('Tidy a heading', 'wording', 3);
$t('Tier 3: held for its lane manager', QueueDispatch::dispatch($pdo, $h5, 'Jason')['state'] === 'held' && str_contains(GaugeTasks::task($pdo, $h5)['hold'], 'Tier 3'));
$h6 = $mk('Tidy the steps list', 'wording', 2);
require_once "$S/app/lib/Releases.php"; Releases::ensure($pdo);
$pdo->prepare("REPLACE INTO site_release_settings (k, v) VALUES ('pipeline_paused', ?)")->execute([json_encode(['on' => true, 'name' => 'Jason', 'why' => 'review'])]);
$t('the guard STOP: the release pipeline paused holds it, naming the pause', QueueDispatch::dispatch($pdo, $h6, 'Jason')['state'] === 'held' && str_contains(GaugeTasks::task($pdo, $h6)['hold'], 'Guard STOP: The release pipeline is paused'));
$pdo->exec("DELETE FROM site_release_settings WHERE k = 'pipeline_paused'");
$t('resumed, it goes on', QueueDispatch::dispatch($pdo, $h6, 'Jason')['state'] === 'ready');
require_once "$S/app/lib/TeamRunner.php"; TeamRunner::ensure($pdo);
$h7 = $mk('Tidy the gate words', 'wording', 2);
$pdo->prepare("INSERT INTO team_runs (at, role, task_id, step, did, state) VALUES (UTC_TIMESTAMP(), 'privacy-guards', ?, 'privacy', 'Proposed the privacy check', 'proposed')")->execute([$h7]);
$t('an agent\'s open proposal is no STOP (the ADR manager\'s check: role 25 is a background auditor)', QueueDispatch::dispatch($pdo, $h7, 'Jason')['state'] === 'ready');
// a conversation's gap: an idea with no gate named
$d2 = TicketIntake::start($pdo, 'A new map style', 'idea', 'I want a new map style.', 'Jason', 7);
TicketIntake::edit($pdo, $d2, ['adrs' => '0179', 'tier' => '2'], 'Jason');
[$t2, $m2] = TicketIntake::approve($pdo, $d2, 'Jason', 7, '', true);
$t('a conversation still missing its launch gate: held, "Still missing in its conversation"', GaugeTasks::task($pdo, $t2)['stage'] === 'planning' && str_contains(GaugeTasks::task($pdo, $t2)['hold'], 'Still missing in its conversation') && str_contains($m2, 'stays at Planning'));

// 4. a person's or a session's ticket is never taken; reassignment dispatches
$p1 = $mk('Tidy the gauge legend', 'wording', 2, '0179', 'Sam');
QueueDispatch::dispatch($pdo, $p1, 'Jason', '', true);
$t('a person\'s ticket stays theirs (the lock takes only an empty owner)', GaugeTasks::task($pdo, $p1)['owner'] === 'Sam');
$p2 = $mk('Tidy the toolbar', 'wording', 2);
$a = GaugeTasks::assign($pdo, $p2, 'system · Release & QA Engineering Lead', 'Jason'); $dd = QueueDispatch::dispatch($pdo, $p2, 'Jason', '', false);
$t('given to a role: dispatched, its gate passes, Ready to Run with that role', $dd['state'] === 'ready' && GaugeTasks::task($pdo, $p2)['owner'] === 'system · Release & QA Engineering Lead' && QueueDispatch::ready(GaugeTasks::task($pdo, $p2)));
$t('a closed ticket is skipped', QueueDispatch::dispatch($pdo, $tid, 'Jason')['state'] === 'skip');

// 5. the drain: hourly per ticket; nobody's tickets checked, taken only when they pass
$n1 = $mk('Tidy the footer', 'wording', 2);   // nobody has it, nothing missing but an owner
$n2 = $mk('Tidy the header', 'wording', 2, '');   // nobody has it, no decision
$lines = QueueDispatch::drain($pdo);
$t('the drain moves a ticket nobody had once its gate passes (the PM takes it)', GaugeTasks::task($pdo, $n1)['stage'] === 'building' && GaugeTasks::task($pdo, $n1)['owner'] === $PM);
$t('one that misses something: its hold shown, nobody takes it', GaugeTasks::task($pdo, $n2)['owner'] === '' && str_contains(GaugeTasks::task($pdo, $n2)['hold'], 'a decision attached'));
GaugeTasks::noDecision($pdo, $n2, 'Jason');
QueueDispatch::drain($pdo);
$t('within the hour it isn\'t checked again (the 1-hour cadence)', GaugeTasks::task($pdo, $n2)['stage'] === 'planning');
$pdo->exec("UPDATE control_gauge_tasks SET hold_at = UTC_TIMESTAMP() - INTERVAL 61 MINUTE WHERE id = $n2");
QueueDispatch::drain($pdo);
$t('an hour on, the drain checks it again and moves it', GaugeTasks::task($pdo, $n2)['stage'] === 'building');
$o0 = (string) GaugeTasks::task($pdo, $n1)['offered_at'];
$pdo->exec("UPDATE control_gauge_tasks SET offered_at = UTC_TIMESTAMP() - INTERVAL 61 MINUTE WHERE id = $n1");
$lines = QueueDispatch::drain($pdo);
$t('a Ready to Run ticket is offered again after an hour', (string) GaugeTasks::task($pdo, $n1)['offered_at'] > gmdate('Y-m-d H:i:s', time() - 120) && (bool) array_filter($lines, fn ($l) => str_contains($l, 'offered')));
$t('the drain is $0: no AI job written', (int) $pdo->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = 'qd_test' AND TABLE_NAME = 'ai_jobs'")->fetchColumn() === 0 || (int) $pdo->query('SELECT COUNT(*) FROM ai_jobs')->fetchColumn() === 0);
GaugeTasks::release($pdo, $n1, 'x.zip', 'Jason'); GaugeTasks::queue($pdo);
$t('once its release is named it isn\'t Ready to Run any more (Implementation)', !QueueDispatch::ready(GaugeTasks::task($pdo, $n1)));
// the way back: ✎ Back to Planning with a reason
$b = GaugeTasks::move($pdo, $n2, 'planning', 'Jason', 'not yet');
$t('the way back: Back to Planning with a reason', str_contains($b, 'Back to Planning') && GaugeTasks::task($pdo, $n2)['stage'] === 'planning');

// 6. the Project Manager owns every ticket; a session works it; area role; records; questions on the ticket
$k1 = $mk('Tidy the panel words', 'wording', 2);
QueueDispatch::dispatch($pdo, $k1, 'Jason');
$m = QueueDispatch::takeBySession($pdo, $k1, 'Builder (session_X)');
$K = GaugeTasks::task($pdo, $k1);
$t('a session takes it: the PM stays owner, the session is recorded', $K['owner'] === $PM && $K['session'] === 'Builder (session_X)' && str_contains($m, 'Project Manager stays'));
$t('with a session on it, it is no longer offered as ready to run', !QueueDispatch::ready($K));
$t('setLane: its area role, in its History', str_contains(QueueDispatch::setLane($pdo, $k1, 'accounting-manager', 'CEO'), 'Accounting Manager') && GaugeTasks::task($pdo, $k1)['lane'] === 'accounting-manager');
$t('an unknown lane is refused', str_contains($throws(fn () => QueueDispatch::setLane($pdo, $k1, 'it-boss', 'CEO')), 'area role is one of'));
QueueDispatch::record($pdo, $k1, 'Builder (session_X)', 'question', 'Does Done when include the phone check?');
$t('a question waits on the ticket, open', (QueueDispatch::openQuestions($pdo)[$k1] ?? 0) === 1);
QueueDispatch::record($pdo, $k1, 'Project Manager', 'answer', 'Yes: 390 and 1280.');
$t('an answer closes it', (QueueDispatch::openQuestions($pdo)[$k1] ?? 0) === 0 && count(QueueDispatch::records($pdo, $k1)) === 3);
$t('each record is a History line', (bool) array_filter(GaugeTasks::history($pdo, $k1), fn ($h) => str_contains((string) $h['what'], 'asked: Does Done when')));
$t('a bad record kind is refused', str_contains($throws(fn () => QueueDispatch::record($pdo, $k1, 'x', 'gossip', 'y')), 'A record is one of'));
$rep = GaugeTasks::report($pdo); $row = array_values(array_filter($rep['requests'], fn ($x) => $x['id'] === $k1))[0] ?? [];
$t('report() carries the session and the area role', ($row['session'] ?? '') === 'Builder (session_X)' && ($row['lane'] ?? '') === 'accounting-manager');

// 7. git moves: take, lane, record, ask, free; the session way through the intake's path
$moves = ['moves' => [
    ['n' => 1, 'session' => 'Builder (session_Y)', 'id' => $k1, 'take' => true],
    ['n' => 2, 'session' => 'CEO (session_C)', 'id' => $k1, 'lane' => 'project-manager'],
    ['n' => 3, 'session' => 'Builder (session_Y)', 'id' => $k1, 'record' => ['kind' => 'release', 'body' => 'sent x.zip', 'role' => 'Builder']],
    ['n' => 4, 'session' => 'Builder (session_Y)', 'id' => $k1, 'ask' => 'Which page first?'],
    ['n' => 5, 'session' => 'Builder (session_Y)', 'id' => $k1, 'free' => true, 'note' => 'done for today'],
]];
$lines = GaugeTasks::fromGit($pdo, json_encode($moves)); $K = GaugeTasks::task($pdo, $k1);
$t('git take: the session works it, the PM still owns it', $K['owner'] === $PM && str_contains(implode(' ', $lines), 'Working it: Builder (session_Y)'));
$t('git lane, record and ask applied', $K['lane'] === 'project-manager' && (QueueDispatch::openQuestions($pdo)[$k1] ?? 0) === 1 && (bool) array_filter(QueueDispatch::records($pdo, $k1), fn ($r) => $r['kind'] === 'release'));
$t('git free: the session stops working it, the PM keeps it', $K['session'] === '' && $K['owner'] === $PM);
// the same input, both ways: the same state
$in = ['what' => 'Tidy the history words', 'type' => 'issue', 'words' => 'On /admin/config/control the history line is cut; it should wrap instead.', 'adrs' => '0179'];
$dS = TicketIntake::start($pdo, $in['what'] . ' (system)', 'issue', $in['words'], 'Jason', 7); TicketIntake::edit($pdo, $dS, ['adrs' => '0179'], 'Jason');
[$tS] = TicketIntake::approve($pdo, $dS, 'Jason', 7, '', true);
$lines = GaugeTasks::fromGit($pdo, json_encode(['moves' => [['n' => 6, 'session' => 'CEO (session_C)', 'new' => ['gauge' => 'area:issues', 'what' => $in['what'] . ' (session)', 'why' => 'x', 'type' => 'issue', 'words' => $in['words'], 'adrs' => '0179']]]]));
$tG = (int) $pdo->query("SELECT id FROM control_gauge_tasks WHERE what = " . $pdo->quote($in['what'] . ' (session)'))->fetchColumn();
$A = GaugeTasks::task($pdo, $tS); $B = GaugeTasks::task($pdo, $tG);
$same = fn ($r) => [$r['stage'], $r['owner'], (int) $r['tier'], $r['hold'], $r['gauge'], (string) $r['flag'], QueueDispatch::ready($r)];
$t('two ways in, one conclusion: the same stage, owner, tier, hold, area and readiness', $tG > 0 && $same($A) === $same($B));
$t('the session way\'s ticket came through the intake (a draft, the PM\'s plan)', (int) $pdo->query('SELECT COUNT(*) FROM control_ticket_drafts WHERE task_id = ' . $tG)->fetchColumn() === 1);
$lines = GaugeTasks::fromGit($pdo, json_encode(['moves' => [['n' => 7, 'session' => 'CEO (session_C)', 'new' => ['gauge' => 'area:decisions', 'what' => 'Rule: every ticket names its gate', 'why' => 'x', 'type' => 'rules', 'words' => 'Change 0181 so every ticket names its gate.']]]]));
$t('the session way never skips the Founder: a rule (Tier 5) waits under New tickets', str_contains(implode(' ', $lines), 'waits for the Founder') && (int) $pdo->query("SELECT COUNT(*) FROM control_gauge_tasks WHERE what = 'Rule: every ticket names its gate'")->fetchColumn() === 0);

// 8. the job is in the Scheduler: JOBS, AUTO, never on staging; its script exits on staging
require_once "$S/app/lib/Scheduler.php";
$t('queue_drain_tick is a job, set up by itself, not on staging, every 5 minutes', isset(Scheduler::JOBS['queue_drain_tick']) && in_array('queue_drain_tick', Scheduler::AUTO, true) && in_array('queue_drain_tick', Scheduler::NOT_ON_STAGING, true) && Scheduler::JOBS['queue_drain_tick'][2] === '5min');   // the 5-minute backstop (decisions/0182 release 0)
$t('its script exists and exits on staging first', is_file("$S/app/scripts/queue_drain_tick.php") && strpos((string) file_get_contents("$S/app/scripts/queue_drain_tick.php"), 'Staging::here()') < strpos((string) file_get_contents("$S/app/scripts/queue_drain_tick.php"), 'drain('));

echo "\n$ok passed, $bad failed\n"; exit($bad ? 1 : 0);
