<?php
// Help plan G1 (#628, releases/help-plan.json; decisions/0182 §2 and §2.4): the stall step's session ask starts the call its ticket's
// stage fits, never a verify before Live, and a stall's help request never holds the ticket's calls. On the real classes (TeamRunner,
// TaskCall, DraftCheck, QueueDispatch, GaugeTasks) against MariaDB:
//   - pure: TaskCall::stallKind picks verify (Implementation, Confirmation), apply (Building with a fetched answer), collect (an open
//     "Draft needs" plan ask), else none, with why;
//   - askHelp on a Planning ticket with no plan ask: no task call, no help request, one "Stall: no task call" decision, said once a stage;
//   - askHelp with a plan ask: a collect call; at Confirmation: a verify call; neither leaves a help request;
//   - TaskCall::state: an open stall help request doesn't hold calls; a failed call's help request and an escalation still do;
//   - the data fix (app/migrations/2026-12-10-help-g1-stall-asks.sql): answers only askHelp's refused-call requests on G1's tickets,
//     backs each up first, is safe twice, and its Undo puts them back.
// Run: php tools/queue-dispatch-tests/stall-route.php <root>/app [the migration]   (it resets lv_main; MariaDB or MySQL, user tv/tv; a .env
// naming DB_DATABASE=lv_main four folders above app/lib, as tools/batch-tests/planstep_test.php)
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); if (!is_dir($app . '/lib')) { fwrite(STDERR, "usage: php stall-route.php <root>/app [migration.sql]\n"); exit(2); }
$mig = $argv[2] ?? $app . '/migrations/2026-12-10-help-g1-stall-asks.sql';
putenv('TV_TEST=1');
require_once $app . '/lib/Database.php';
$pdo = Database::connection(); $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('DROP DATABASE IF EXISTS lv_main'); $pdo->exec('CREATE DATABASE lv_main CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'); $pdo->exec('USE lv_main');
$pdo->exec("CREATE TABLE team_roster (id INT AUTO_INCREMENT PRIMARY KEY, slug VARCHAR(60))");
$pdo->exec("CREATE TABLE feature_switches (switch_key VARCHAR(60) PRIMARY KEY, state VARCHAR(10), share_pct INT DEFAULT 0, killed TINYINT DEFAULT 0, note VARCHAR(255), updated_by INT NULL, updated_at DATETIME)");
$pdo->exec("CREATE TABLE ai_batches (id INT AUTO_INCREMENT PRIMARY KEY, ticket INT, status VARCHAR(20))");
foreach (['GaugeTasks', 'QueueDispatch', 'TaskCall', 'TeamRunner', 'DraftCheck'] as $c) require_once $app . '/lib/' . $c . '.php';
GaugeTasks::ensure($pdo); QueueDispatch::ensure($pdo); QueueDispatch::ensureRecords($pdo); TeamRunner::ensure($pdo);
if (!$pdo->query("SHOW COLUMNS FROM control_gauge_tasks LIKE 'build_brief'")->fetch()) $pdo->exec('ALTER TABLE control_gauge_tasks ADD COLUMN build_brief TEXT NULL');
$pass = 0; $fail = 0;
$t = function (string $n, bool $ok, $got = null) use (&$pass, &$fail) { if ($ok) { $pass++; echo "  ok  $n\n"; } else { $fail++; echo "FAIL  $n" . ($got !== null ? ' — ' . json_encode($got, JSON_UNESCAPED_UNICODE) : '') . "\n"; } };

$pdo->exec("INSERT INTO feature_switches (switch_key, state, killed, updated_at) VALUES ('pm_task_calls', 'on', 0, UTC_TIMESTAMP())");
$sent = []; TaskCall::$sender = function (string $ev, array $p) use (&$sent) { $sent[] = [$ev, $p]; return ''; };
TaskCall::$claims = fn () => [];
$add = function (int $id, string $stage, array $x = []) use ($pdo) {
    $r = $x + ['what' => 'Ticket w' . $id, 'goal' => 'g', 'done_when' => 'It reads right', 'build_brief' => '', 'in_scope' => '', 'owner' => ''];
    $pdo->prepare("INSERT INTO control_gauge_tasks (id, gauge, item, what, why, source, kind, ticket, stage, goal, done_when, build_brief, in_scope, owner, session, at, stage_at)
        VALUES (?, 'area:records', ?, ?, 'why', '', 'fix', 'work', ?, ?, ?, ?, ?, ?, '', UTC_TIMESTAMP() - INTERVAL 3 DAY, UTC_TIMESTAMP() - INTERVAL 2 DAY)")
        ->execute([$id, $r['what'], $r['what'], $stage, $r['goal'], $r['done_when'], $r['build_brief'], $r['in_scope'], $r['owner']]);
    // its gate's decision answered (#628 R3, gate-calls-628): a Planning ticket missing it gets the PM's scope call before any other (Jason's ruling 3)
    if (empty($x['no_adr'])) $pdo->prepare("INSERT INTO control_gauge_task_adrs (task_id, adr, at, who) VALUES (?, 'none', UTC_TIMESTAMP(), 't')")->execute([$id]);
};
$rec = function (int $id, string $kind, string $body, string $at = 'UTC_TIMESTAMP()') use ($pdo) {
    $pdo->prepare("INSERT INTO control_ticket_sessions (task_id, at, session, role, kind, body) VALUES (?, $at, 'system · Project Manager', 'project-manager', ?, ?)")->execute([$id, $kind, $body]);
    return (int) $pdo->lastInsertId();
};
$run = function (int $id, int $child) use ($pdo) {
    $pdo->prepare("INSERT INTO team_runs (at, role, task_id, step, state, proposal) VALUES (UTC_TIMESTAMP(), 'project-manager', ?, 'stall', 'proposed', ?)")
        ->execute([$id, json_encode(['route' => 'session', 'child' => $child, 'ask' => 'Task #' . $id . ' is stalled. What next?'])]);
    return (int) $pdo->lastInsertId();
};
$n = fn (int $id, string $like, string $kind = '') => (int) $pdo->query("SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = $id" . ($kind !== '' ? " AND kind = " . $pdo->quote($kind) : '') . " AND body LIKE " . $pdo->quote($like))->fetchColumn();
$openHelp = fn (int $id) => (int) $pdo->query("SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = $id AND kind = 'question' AND answered_at IS NULL AND body LIKE 'Help request%'")->fetchColumn();

// 1. pure: the call a stage fits
$t('stallKind: Implementation and Confirmation → verify', TaskCall::stallKind('implementation', false, false)[0] === 'verify' && TaskCall::stallKind('confirmation', true, true)[0] === 'verify');
$t('… Building with a fetched answer → apply', TaskCall::stallKind('building', true, false)[0] === 'apply');
$t('… Planning or Building with the plan ask open → collect', TaskCall::stallKind('planning', false, true)[0] === 'collect' && TaskCall::stallKind('building', false, true)[0] === 'collect');
[$k, $why] = TaskCall::stallKind('planning', false, false);
$t('… Planning with no plan ask → none, with why (never a verify before Live, #369)', $k === '' && str_contains($why, 'no task call fits') && str_contains($why, 'in planning') && str_contains($why, 'Live'), $why);
$t('… a verify is never picked before Live, whatever else holds', TaskCall::stallKind('planning', true, true)[0] !== 'verify' && TaskCall::stallKind('building', true, true)[0] !== 'verify' && TaskCall::stallKind('', true, true)[0] === '');

// 2. askHelp at Planning, no plan ask: no call, no help request, one decision a stage
$add(85, 'planning');
$r1 = $run(85, 801); $ok = TeamRunner::askHelp($pdo, $r1);
$t('askHelp (Planning, no plan ask): settled, no task call sent', $ok && count($sent) === 0 && $pdo->query("SELECT settled_at IS NOT NULL FROM team_runs WHERE id = $r1")->fetchColumn() == 1, $sent);
$t('… no help request recorded (the G1 bug: "(no task call: not built yet …)")', $openHelp(85) === 0 && $n(85, '%not built yet%') === 0);
$t('… one "Stall: no task call" decision with why', $n(85, 'Stall: no task call (run #' . $r1 . '): no task call fits%', 'decision') === 1);
$r2 = $run(85, 802); TeamRunner::askHelp($pdo, $r2);
$t('… a second ask (a new Unstick ticket) says nothing again at the same stage', $n(85, 'Stall: no task call%') === 1 && $openHelp(85) === 0);
$t('… askHelp of a settled run does nothing', TeamRunner::askHelp($pdo, $r1) === false);

// 2a. askHelp at Planning with its gate's decision missing: the PM's scope call (#628 R3; help plan G2)
$add(86, 'planning', ['no_adr' => true]); $sent = [];
TeamRunner::askHelp($pdo, $run(86, 806));
$t('askHelp (Planning, a gate field missing): the scope call, no help request', count($sent) === 1 && ($sent[0][1]['kind'] ?? '') === 'scope' && $openHelp(86) === 0, array_map(fn ($s) => $s[1]['kind'], $sent));
$sent = [];

// 3. askHelp with the plan ask: a collect call
$add(372, 'planning'); $rec(372, 'question', 'Draft needs the Project Manager: Not drafted: its plan names no file of the site (app/, website/ or trvgo/). Back to the Project Manager to name them.');
$sent = []; TeamRunner::askHelp($pdo, $run(372, 803));
$t('askHelp (Planning, plan ask open): a collect call, recorded on the ticket', count($sent) === 1 && ($sent[0][1]['kind'] ?? '') === 'collect' && $n(372, 'Called a task session (collect%', 'decision') === 1, array_map(fn ($s) => $s[1]['kind'], $sent));
$t('… no help request', $openHelp(372) === 0);

// 4. askHelp at Confirmation: a verify call
$add(744, 'confirmation');
$sent = []; TeamRunner::askHelp($pdo, $run(744, 804));
$t('askHelp (Confirmation): a verify call', count($sent) === 1 && ($sent[0][1]['kind'] ?? '') === 'verify' && $n(744, 'Called a task session (verify%', 'decision') === 1);

// 5. TaskCall::state: what holds a ticket's calls
$add(367, 'building');
$rec(367, 'question', 'Help request (the Project Manager, from run #2516, for a session): Task #367 is stalled. (no task call: not built yet: it is in planning, and a verify call is only for a Live ticket (Implementation or Confirmation), #369.)');
$t('state: an open stall help request does not hold the calls', TaskCall::state($pdo, 367)['help'] === 0);
$hid = $rec(367, 'question', TaskCall::helpWords(1, '367-261210045852', 'failed'));
$t('… a failed call\'s help request still does (0182 §2.4)', TaskCall::state($pdo, 367)['help'] === 1 && str_contains(TaskCall::decide(TaskCall::state($pdo, 367) + ['fails' => 1], true, 'session', 'verify'), 'help request'));
$pdo->exec("UPDATE control_ticket_sessions SET answered_at = UTC_TIMESTAMP() WHERE id = $hid");
$rec(367, 'question', TaskCall::helpWords(2, '367-261210050000', 'failed'));
$t('… and an escalation does', TaskCall::state($pdo, 367)['help'] === 1);

// 6. the data fix: only askHelp's refused-call requests on G1's tickets, backed up, safe twice, with Undo
if (!is_file($mig)) { echo "  --  the data fix's migration isn't in app/migrations: run and cleared on the live site (DbUpdates::autoRun clears a run file; #499 live 15:05 UTC), so its checks are skipped; its run is in db_updates_log\n"; }
else {
    $pdo->exec('TRUNCATE control_ticket_sessions');
    $stall = fn (int $run, string $why) => 'Help request (the Project Manager, from run #' . $run . ', for a session): Task stalled. (no task call: ' . $why . ')';
    $a = $rec(3, 'question', $stall(1201, 'not built yet: it is in planning, and a verify call is only for a Live ticket (Implementation or Confirmation), #369.'));
    $b = $rec(3, 'question', $stall(1985, 'not built yet: it is in planning, …'));
    $c = $rec(10, 'question', $stall(1300, 'waiting on the Project Manager\'s help request'));
    $esc = $rec(10, 'question', TaskCall::helpWords(2, '10-261210001002', 'failed'));
    $fail1 = $rec(43, 'question', TaskCall::helpWords(1, '43-261210001504', 'failed'));
    $draft = $rec(372, 'question', 'Draft needs the Project Manager: Not drafted: its plan names no file of the site.');
    $old = $rec(41, 'question', 'Help request (the Project Manager, from run #41, for a session): Task #41 is stalled');   // before the refusal was written in
    $notG1 = $rec(756, 'question', $stall(1400, 'not built yet: it is in planning, …'));
    $done = $rec(4, 'question', $stall(1500, 'not built yet …')); $pdo->exec("UPDATE control_ticket_sessions SET answered_at = '2026-12-09 10:00:00' WHERE id = $done");
    $sql = (string) file_get_contents($mig);
    $runMig = function () use ($pdo, $sql) { foreach (preg_split('/;\s*\n/', preg_replace('/^--.*$/m', '', $sql)) as $q) if (trim($q) !== '') $pdo->exec($q); };
    $ans = fn (int $id) => $pdo->query("SELECT answered_at FROM control_ticket_sessions WHERE id = $id")->fetchColumn();
    $runMig();
    $t('data fix: askHelp\'s refused-call requests on G1\'s tickets are answered', $ans($a) !== null && $ans($b) !== null && $ans($c) !== null);
    $t('… the escalation, a failed call\'s request, the "Draft needs" ask, the cut-short one and a ticket outside G1 are left open', $ans($esc) === null && $ans($fail1) === null && $ans($draft) === null && $ans($old) === null && $ans($notG1) === null);
    $t('… one already answered keeps its time', $ans($done) === '2026-12-09 10:00:00');
    $bk = $pdo->query('SELECT id, task_id, was_answered_at FROM help_g1_answered ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
    $t('… backed up first: exactly the rows it answered, each with its answered_at before (none)', array_map(fn ($r) => (int) $r['id'], $bk) === [$a, $b, $c] && count(array_filter($bk, fn ($r) => $r['was_answered_at'] !== null)) === 0, $bk);
    $at1 = $ans($a); sleep(1); $runMig();
    $t('… safe twice: nothing more answered or backed up, times unchanged', (int) $pdo->query('SELECT COUNT(*) FROM help_g1_answered')->fetchColumn() === 3 && $ans($a) === $at1 && $ans($esc) === null);
    $t('… the statements are Bluehost-safe (no DELIMITER, no procedure, no IF NOT EXISTS inside ALTER; R34)', !preg_match('/\bDELIMITER\b|\bPROCEDURE\b|ALTER TABLE[^;]*IF NOT EXISTS/i', preg_replace('/^--.*$/m', '', $sql)));
    preg_match('/^--\s+(UPDATE control_ticket_sessions s JOIN help_g1_answered.*;)\s*$/m', $sql, $u);
    $t('… its Undo is written in the file', isset($u[1]));
    if (isset($u[1])) { $pdo->exec(rtrim($u[1], ';'));
        $t('… and the Undo puts them back open, touching nothing else', $ans($a) === null && $ans($b) === null && $ans($c) === null && $ans($done) === '2026-12-09 10:00:00' && $ans($esc) === null); }
}

echo "\nstall-route: $pass passed, $fail failed\n"; exit($fail ? 1 : 0);
