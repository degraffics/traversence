<?php
// tools/deciding-pm-tests/deciding_pm_db.php — ticket #2035 release 1 on a real MariaDB: the live app with this build's files over it.
//   php deciding_pm_db.php <app folder: the live sync-app with the build's app/ copied over it>   (DB_HOST, DB_USERNAME, DB_PASSWORD)
// The deciding PM's move (queue.py pm 2035 on|undo): the stage dispatch's switch off with its state kept, TaskCall::on false, said once,
// refused from a task call; its Undo puts the switch back as it stood, safe twice. The reviewed apply's triage notes: one decision record
// per ticket as the Project Manager's, no Team step or PM event from it, safe twice, a bad note refused, counted in the apply's words.
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/');
if (!is_file("$app/lib/DecidingPm.php")) { fwrite(STDERR, "usage: php deciding_pm_db.php <app folder>\n"); exit(2); }
foreach (['Database', 'ControlLog', 'GaugeTasks', 'QueueTruth', 'QueueReview', 'QueueDispatch', 'TeamRunner', 'Switches', 'TaskCall', 'DecidingPm', 'SearchIndex'] as $c) require_once "$app/lib/$c.php";
$pdo = new PDO('mysql:host=' . (getenv('DB_HOST') ?: 'localhost') . ';charset=utf8mb4', getenv('DB_USERNAME') ?: 't', getenv('DB_PASSWORD') ?: 't', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('DROP DATABASE IF EXISTS dpm_test'); $pdo->exec('CREATE DATABASE dpm_test CHARACTER SET utf8mb4'); $pdo->exec('USE dpm_test');
$f = 0; $n = 0; $ok = function (bool $b, string $w) use (&$f, &$n) { $n++; echo ($b ? '  ok  ' : 'FAIL  ') . $w . "\n"; if (!$b) $f++; };
GaugeTasks::ensure($pdo); ControlLog::ensure($pdo);
$have = array_column($pdo->query('SHOW COLUMNS FROM control_gauge_tasks')->fetchAll(PDO::FETCH_ASSOC), 'Field');
if (!in_array('due_on', $have, true)) $pdo->exec('ALTER TABLE control_gauge_tasks ADD COLUMN due_on DATE NULL');
if (!in_array('build_brief', $have, true)) $pdo->exec('ALTER TABLE control_gauge_tasks ADD COLUMN build_brief TEXT NULL');
QueueDispatch::ensure($pdo); QueueDispatch::ensureRecords($pdo); QueueTruth::ensure($pdo); QueueReview::ensure($pdo); TeamRunner::ensure($pdo);
$pdo->exec("CREATE TABLE IF NOT EXISTS ai_batches (id INT AUTO_INCREMENT PRIMARY KEY, ticket INT, status VARCHAR(12), created_at DATETIME)");
$pdo->exec("CREATE TABLE IF NOT EXISTS feature_switches (switch_key VARCHAR(64) NOT NULL PRIMARY KEY, state VARCHAR(8) NOT NULL DEFAULT 'off', share_pct TINYINT UNSIGNED NOT NULL DEFAULT 0, killed TINYINT(1) NOT NULL DEFAULT 0, note VARCHAR(255) NOT NULL DEFAULT '', updated_by INT NULL, updated_at DATETIME NULL)");
$pdo->exec("CREATE TABLE IF NOT EXISTS search_index_state (k VARCHAR(64) NOT NULL PRIMARY KEY, v MEDIUMTEXT NULL, updated_at DATETIME NULL)");
$mk = fn (string $what, array $set = []) => (function () use ($pdo, $what, $set) { $id = GaugeTasks::add($pdo, 'area:records', $what, 'asked', '', 'tester', 1);
    if ($set) { $k = array_keys($set); $pdo->prepare('UPDATE control_gauge_tasks SET ' . implode(', ', array_map(fn ($c) => "$c = ?", $k)) . ' WHERE id = ?')->execute([...array_values($set), $id]); } return $id; })();
// ticket #2035 itself, so the move's line lands on it
$pdo->exec("ALTER TABLE control_gauge_tasks AUTO_INCREMENT = 2035"); $t2035 = $mk('The PM rebuilt as one deciding agent');
$ok($t2035 === 2035, 'the test ticket is #2035');

// the move: the stage dispatch's switch off, its state kept; TaskCall::on reads it
Switches::set($pdo, 'pm_task_calls', 'on', 0, false, 'turned on by a person', 7);
$ok(TaskCall::on($pdo), 'before: task calls run (pm_task_calls on)');
$mv = fn (int $n, string $who, string $act) => GaugeTasks::fromGit($pdo, json_encode(['moves' => [['n' => $n, 'session' => $who, 'id' => 2035, 'deciding_pm' => $act]]]));
$l = $mv(1, 'PM task call (9-1)', 'on');
$ok(TaskCall::on($pdo) && !DecidingPm::on($pdo) && str_contains(implode(' ', $l), 'never flips the deciding PM'), 'a task call never flips it: refused, nothing changed (' . mb_substr(implode(' ', $l), 0, 90) . ')');
$l = $mv(2, 'Builder (session_test)', 'on');
$sw = Switches::fresh($pdo, 'pm_task_calls');
$ok(!TaskCall::on($pdo) && DecidingPm::on($pdo) && $sw['state'] === 'off' && str_contains($sw['note'], 'queue.py pm 2035 undo'), 'on: pm_task_calls off with its Undo in its note; the deciding PM on');
$ok(str_contains(implode(' ', $l), 'The deciding PM is on (pm-2035-1)'), 'the move\'s line says so with its key');
$recs = $pdo->query("SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = 2035 AND kind = 'decision' AND body LIKE 'The deciding PM is on%'")->fetchColumn();
$ok((int) $recs === 1, 'the flip is recorded on #2035');
$tr = (int) $pdo->query('SELECT COUNT(*) FROM team_runs')->fetchColumn();
$ok(TaskCall::onReady($pdo, ['id' => 2035, 'stage' => 'building']) !== '' && TaskCall::forStall($pdo, 2035) === 'task calls are switched off', 'no stage call starts while it is on');
$l = $mv(3, 'Builder (session_test)', 'on');
$ok(str_contains(implode(' ', $l), 'already on'), 'on twice: said, nothing changed');
// Undo
$l = $mv(4, 'CEO (session_test)', 'undo');
$sw = Switches::fresh($pdo, 'pm_task_calls');
$ok(TaskCall::on($pdo) && !DecidingPm::on($pdo) && $sw['state'] === 'on' && $sw['note'] === 'turned on by a person', 'undo: the switch back as it stood (state and note)');
$l = $mv(5, 'CEO (session_test)', 'undo');
$ok(str_contains(implode(' ', $l), 'nothing to undo') && TaskCall::on($pdo), 'undo twice: nothing to undo');
$l = $mv(6, 'Builder (session_test)', 'on');
$ok(!TaskCall::on($pdo) && str_contains(implode(' ', $l), 'pm-2035-2'), 'on again after an Undo: a new key');
$l = $mv(7, 'Builder (session_test)', 'sideways');
$ok(str_contains(implode(' ', $l), 'on or undo'), 'an unknown act is refused');

// the reviewed apply's triage notes
$a = $mk('Do this one'); $b = $mk('Merge me into the Do one'); $c = $mk('Close me'); $d = $mk('Tier 5 question');
$plan = ['key' => 'triage-2035-t1', 'ticket' => 2035, 'review_move' => 99,
    'groups' => [['anchor' => $a, 'replaces' => [$b]]], 'retire' => [['id' => $c, 'why' => 'PM triage (#2035): Close — a duplicate of nothing live']],
    'keep' => [$d],
    'notes' => [['id' => $a, 'note' => 'PM triage (#2035): Do — x'], ['id' => $b, 'note' => 'PM triage (#2035): Merge into #' . $a], ['id' => $c, 'note' => 'PM triage (#2035): Close — y'], ['id' => $d, 'note' => 'PM triage (#2035): Tier 5 — z'], ['id' => 999999, 'note' => 'PM triage (#2035): Do — no such ticket']]];
$ok(QueueReview::planProblems($plan) === [], 'a plan with notes passes its check');
$ok(count(QueueReview::planProblems(['notes' => [['id' => $a, 'note' => ''], ['id' => $a, 'note' => 'x'], ['id' => $a, 'note' => 'y']]] + $plan)) >= 2, 'a note without words, or a ticket noted twice, is refused');
$tr0 = (int) $pdo->query('SELECT COUNT(*) FROM team_runs')->fetchColumn();
$r = QueueReview::apply($pdo, $plan, 'Project Manager (pm-run test)');
$notes = $pdo->query("SELECT task_id, role, kind, session FROM control_ticket_sessions WHERE body LIKE 'PM triage (#2035): %' ORDER BY task_id")->fetchAll(PDO::FETCH_ASSOC);
$ok(count($notes) === 4 && array_column($notes, 'task_id') == [$a, $b, $c, $d] && count(array_filter($notes, fn ($x) => $x['role'] === 'project-manager' && $x['kind'] === 'decision' && $x['session'] === 'Project Manager (pm-run test)')) === 4, 'one decision record per ticket, as the Project Manager\'s (none for a ticket that isn\'t there)');
$ok((int) $r['counts']['noted'] === 4 && str_contains(QueueReview::words($r['counts']), '4 triage verdicts recorded'), 'counted in the apply\'s words');
$ok((int) $pdo->query('SELECT COUNT(*) FROM team_runs')->fetchColumn() === $tr0, 'no Team step ran from the notes');
$row = fn (int $id) => $pdo->query("SELECT * FROM control_gauge_tasks WHERE id = $id")->fetch(PDO::FETCH_ASSOC);
$ok((int) $row($b)['merged_into'] === $a && $row($c)['retired_at'] !== null && $row($a)['cleared_at'] === null && $row($d)['undone_at'] === null, 'merged, closed (retired, kept as History), Do and Tier 5 left open');
QueueReview::apply($pdo, $plan, 'Project Manager (pm-run test)');
$ok((int) $pdo->query("SELECT COUNT(*) FROM control_ticket_sessions WHERE body LIKE 'PM triage (#2035): %'")->fetchColumn() === 4, 'safe twice: no note recorded again');
$u = QueueReview::undoApply($pdo, 'triage-2035-t1', 'CEO (session_test)');
$ok($row($b)['merged_into'] === null && $row($c)['retired_at'] === null && $row($c)['undone_at'] === null, 'Undo: the merge and the close put back (' . $u . ')');
$ok((int) $pdo->query("SELECT COUNT(*) FROM control_ticket_sessions WHERE body LIKE 'PM triage (#2035): %'")->fetchColumn() === 4, 'the notes stay as History after the Undo');
$pdo->exec('DROP DATABASE dpm_test');
echo $f ? "$f failed\n" : "all $n passed\n"; exit($f ? 1 : 0);
