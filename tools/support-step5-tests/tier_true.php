<?php
// #2427 (decisions/0184 §2; CTO 21734 and 21759, ADR manager 21731 and 21765): an open ticket's tier follows its real condition, never time passing.
// The old clock rule's raises are taken back with a line naming who and why; a task asking the wrong role to answer an escalation is withdrawn.
// Real SupportQueue/SupportRun on MariaDB:  MYSQL_TEST_DSN=… php tier_true.php <site root>/app
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); $fails = 0; $n = 0;
$ok = function (string $name, bool $c, $i = null) use (&$fails, &$n) { $n++; echo ($c ? 'PASS ' : 'FAIL ') . $name . ($c || $i === null ? '' : ' — ' . mb_substr(json_encode($i, JSON_UNESCAPED_UNICODE), 0, 900)) . "\n"; if (!$c) $fails++; };
require_once __DIR__ . '/../test-db.php';
$dsn = getenv('MYSQL_TEST_DSN') ?: ''; if ($dsn === '') { fwrite(STDERR, "set MYSQL_TEST_DSN\n"); exit(2); }
putenv('TV_TEST=1'); require_once $app . '/lib/SupportIntake.php'; require_once $app . '/lib/SupportRun.php'; require_once $app . '/lib/ControlAlarms.php';
$db = fn () => new PDO($dsn, getenv('MYSQL_TEST_USER') ?: 'root', getenv('MYSQL_TEST_PASS') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo = $db();
$pdo->exec('DROP TRIGGER IF EXISTS t2427');
foreach (['support_tickets', 'support_ticket_seq', 'support_tasks', 'support_thread', 'support_ticket_links', 'support_moves_applied', 'users', 'control_log', 'control_alarms'] as $t) $pdo->exec("DROP TABLE IF EXISTS $t");
$pdo->exec('CREATE TABLE users (id INT AUTO_INCREMENT PRIMARY KEY, email VARCHAR(190) NOT NULL DEFAULT \'\', display_name VARCHAR(120) NOT NULL DEFAULT \'\', is_suspended TINYINT NOT NULL DEFAULT 0)');
$pdo->exec("INSERT INTO users (id, email, display_name) VALUES (7, 'sample@example.com', 'Sample')");
$S = 'SupportQueue'; $R = 'SupportRun'; $S::ensure($pdo); ControlAlarms::ensure($pdo);
$R::$sender = fn (string $ev, array $p): string => ''; $S::$adrSeam = fn (array $t) => ['answer' => 'open', 'line' => 'nothing set', 'by' => 'test', 'src' => []];
$N = [1 => 'I', 'II', 'III', 'IV', 'V']; $V5 = 'Answer the escalation: read it, decide it within your authority (Tier V: a Founder ruling, sent to Jason as a Decision Brief), record the answer, and the work goes on.';
$as = fn (int $k) => str_replace('Tier V: a Founder ruling, sent to Jason as a Decision Brief', 'Tier ' . $N[$k] . ': decided here, never sent to Jason', $V5);
$mk = function (int $tier = 1) use ($pdo, $S) { $S::$follow = false; $id = $S::open($pdo, ['channel' => 'Staff', 'category' => 'Request', 'area' => $S::areas()[0], 'subject' => 'Sample ' . uniqid(), 'request' => 'Please look.', 'sender_uid' => 7, 'priority' => 2, 'tier' => $tier], 'test'); $pdo->exec("DELETE FROM support_tasks WHERE ticket_id = $id"); $S::$follow = true; return $id; };
$tk = fn (int $id) => $pdo->query("SELECT * FROM support_tickets WHERE id = $id")->fetch(PDO::FETCH_ASSOC);
$tier = fn (int $id) => (int) $tk($id)['tier'];
$old = '2026-01-05 08:00:00';
// one old clock line, as live has them (r5a to r5t: the numeral is written at V too, where nothing was raised)
$clock = function (int $id, int $times = 1, string $from = 'Resolving') use ($pdo, $tk, $N, $old, $S) { for ($i = 0; $i < $times; $i++) { $to = min(5, (int) $tk($id)['tier'] + 1); $pdo->exec("UPDATE support_tickets SET tier = $to, status = 'Escalated', resume_status = 'Resolving', status_at = '$old' WHERE id = $id");
    $S::line($pdo, $id, 'status', 'the clock', 'Time allowed passed: 120 minutes in ' . $from . ', 120 allowed (now tier ' . $N[$to] . ')', $i ? 'Escalated' : $from, 'Escalated', '', null, '', '{"question":"open","to":"x"}'); } $pdo->exec("UPDATE support_thread SET at = '$old' WHERE ticket_id = $id"); };
$esc = function (int $id, string $who = 'a person') use ($pdo, $tk, $N, $S) { $to = (int) $tk($id)['tier'] + 1; $pdo->exec("UPDATE support_tickets SET tier = $to, status = 'Escalated', resume_status = 'Resolving' WHERE id = $id"); $S::line($pdo, $id, 'status', $who, 'Escalated: it needs a decision (now tier ' . $N[$to] . ')', 'Resolving', 'Escalated', '', null, '', '{"question":"open","to":"x"}'); };
$set = function (int $id, int $v) use ($pdo, $R, $S) { $S::$follow = false; $a = $R::applyActions($pdo, $id, [['type' => 'set_field', 'field' => 'tier', 'value' => $v, 'cite' => 'a sample ruling']], 'a person', 'agent')[0]; $S::$follow = true; return (int) $a['line_id']; };
$undo = function (int $id, int $line) use ($pdo, $R, $S) { $S::$follow = false; $a = $R::applyActions($pdo, $id, [['type' => 'undo', 'line' => $line, 'line_id' => $line, 'reason' => 'a test']], 'a person', 'page')[0]; $S::$follow = true; return $a; };
$task = function (int $id, string $words, string $agent, string $status = 'No-go', string $call = '') use ($pdo) { $pdo->prepare('INSERT INTO support_tasks (ticket_id, at, task, action, agent, status, call_id) VALUES (?, UTC_TIMESTAMP(), ?, \'decide\', ?, ?, ?)')->execute([$id, $words, $agent, $status, $call]); return (int) $pdo->lastInsertId(); };
$st = fn (int $k) => (string) $pdo->query("SELECT status FROM support_tasks WHERE id = $k")->fetchColumn();
$bodies = fn (int $id) => $pdo->query("SELECT body FROM support_thread WHERE ticket_id = $id ORDER BY id")->fetchAll(PDO::FETCH_COLUMN);
$mine = fn (int $id) => $pdo->query("SELECT * FROM support_thread WHERE ticket_id = $id AND evidence LIKE '%true_tier%' ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
$call = fn (int $min) => 'st-1-' . gmdate('ymdHis', time() - $min * 60);
$snap = fn (int $id) => [$tk($id), $pdo->query("SELECT * FROM support_tasks WHERE ticket_id = $id ORDER BY id")->fetchAll(PDO::FETCH_ASSOC), $bodies($id)];

// ---- the replay -----------------------------------------------------------------------------------------------------------------------------
$a = $mk(1); $clock($a, 4); $S::deriveAll($pdo); $l = $mine($a);
$ok('four old clock raises, I to V: Tier I after one clock run', $tier($a) === 1, $tk($a));
$ok('one line, by the system, says who, why and the way back', count($l) === 1 && $l[0]['agent'] === 'the system' && $l[0]['body'] === 'Tier V → I, set by the system: the old clock rule had raised it 4 times, only because time passed, and time alone never changes a tier (decisions/0184 §2). The Project Manager or the Founder can set another (Details, Tier ✎).', $l);
$ok('its evidence holds the old and new tier and the clock\'s lines', count(json_decode((string) ($l[0]['evidence'] ?? ''), true)['true_tier']['lines'] ?? []) === 4, $l);
$c = count($bodies($a)); $S::deriveAll($pdo); $S::derive($pdo, $a); $ok('a second run writes nothing', count($bodies($a)) === $c && $tier($a) === 1);
$ok('"Waiting on" names the Project Manager, not Jason', strpos($S::waitingOn($pdo, $tk($a)), 'Waiting on: The Project Manager') === 0, $S::waitingOn($pdo, $tk($a)));
$a = $mk(1); $clock($a, 1); $S::derive($pdo, $a); $ok('one raise says once', strpos((string) $mine($a)[0]['body'], 'Tier II → I, set by the system: the old clock rule had raised it once, only') === 0, $mine($a));
$a = $mk(1); $clock($a, 8); $S::derive($pdo, $a); $ok('clock lines at Tier V that raised nothing are not counted: base I reads I', $tier($a) === 1 && strpos((string) $mine($a)[0]['body'], 'raised it 4 times') > 0 && count(json_decode((string) $mine($a)[0]['evidence'], true)['true_tier']['lines']) === 4, $mine($a));
$a = $mk(2); $clock($a, 6); $S::derive($pdo, $a); $ok('base II reads II', $tier($a) === 2, $tk($a));
$a = $mk(1); $clock($a, 1); $esc($a); $clock($a, 1); $S::derive($pdo, $a); $ok('a person\'s Escalate between clock raises keeps its one', $tier($a) === 2, $tk($a));
$a = $mk(1); $clock($a, 1); $esc($a, 'the system'); $S::derive($pdo, $a); $ok('an escalation for a real event (code\'s) keeps its one', $tier($a) === 2, $tk($a));
$a = $mk(1); for ($i = 0; $i < 4; $i++) $esc($a); $clock($a, 2); $S::derive($pdo, $a); $ok('a Tier V reached by Escalates stays V, whatever the clock wrote there', $tier($a) === 5 && !$mine($a), $tk($a));
$a = $mk(1); $clock($a, 4); $x = $set($a, 4); $S::derive($pdo, $a); $ok('a tier a person set after the clock is final', $tier($a) === 4 && !$mine($a), $tk($a));
$r = $undo($a, $x); $S::derive($pdo, $a); $ok('that one undone: the clock\'s raises come off', !empty($r['ok']) && $tier($a) === 1 && count($mine($a)) === 1, [$r, $tk($a)]);
$a = $mk(1); $x = $set($a, 3); $undo($a, $x); $S::derive($pdo, $a); $ok('an undone set with no clock raise: nothing', $tier($a) === 1 && !$mine($a));
$a = $mk(1); $x = $set($a, 5); $clock($a, 2); $S::derive($pdo, $a); $ok('a Tier V a person set is never touched', $tier($a) === 5 && !$mine($a));
$a = $mk(1); $clock($a, 4); $x = $set($a, 3); $pdo->exec("UPDATE support_thread SET undo_data = NULL WHERE id = $x"); $S::derive($pdo, $a); $ok('a set line that kept no Undo data is read by its words', $tier($a) === 3 && !$mine($a), $bodies($a));
$a = $mk(1); $clock($a, 3); $pdo->exec("UPDATE support_tickets SET tier = 5 WHERE id = $a"); $S::derive($pdo, $a); $S::derive($pdo, $a); $ok('the thread doesn\'t end at the ticket\'s tier: untouched, and said once on the Control log', $tier($a) === 5 && !$mine($a) && (int) $pdo->query("SELECT COUNT(*) FROM control_log WHERE what LIKE '%tier of ticket #$a was left at V%'")->fetchColumn() === 1, $tk($a));
$a = $mk(1); $clock($a, 4); $w = $S::windowPriority($pdo, $tk($a)); $S::derive($pdo, $a); $ok('the time allowed\'s priority doesn\'t change', $S::windowPriority($pdo, $tk($a)) === $w && (int) $tk($a)['priority'] === 2);
foreach (['Resolved', 'Closed'] as $x) { $a = $mk(1); $clock($a, 4); $pdo->exec("UPDATE support_tickets SET status = '$x' WHERE id = $a"); $S::deriveAll($pdo); $S::derive($pdo, $a); $S::trueTier($pdo, $a); $ok($x . ': untouched', $tier($a) === 5); }
$a = $mk(1); $clock($a, 4); $b = $mk(1); $pdo->exec("UPDATE support_tickets SET merged_into = $b WHERE id = $a"); $S::deriveAll($pdo); $S::trueTier($pdo, $a); $ok('merged: untouched', $tier($a) === 5);
$pdo->exec("UPDATE support_tickets SET merged_into = NULL WHERE id = $a"); $S::deriveAll($pdo); $ok('unmerged: put right', $tier($a) === 1);
$a = $mk(1); $clock($a, 4); $pdo->exec("UPDATE support_tickets SET status = 'Pending', pending_kind = 'requester', pending_detail = 'x' WHERE id = $a"); $S::deriveAll($pdo); $ok('Pending: put right, still Pending', $tier($a) === 1 && $tk($a)['status'] === 'Pending', $tk($a));
$a = $mk(1); $clock($a, 4); $pdo->beginTransaction(); $S::trueTier($pdo, $a); $in = $pdo->inTransaction(); $pdo->rollBack(); $ok('inside a caller\'s transaction: nothing, and the caller\'s stays open', $in && $tier($a) === 5);

$a = $mk(1); $clock($a, 3); $esc($a); $S::line($pdo, $a, 'status', 'a person', 'Escalated: again (now tier V)', 'Resolving', 'Escalated', '', null, '', '{"question":"open","to":"x"}'); $S::derive($pdo, $a); $ok('an old Escalate written at Tier V is no jump: what the clock added comes off', $tier($a) === 3 && count($mine($a)) === 1, $tk($a));
$a = $mk(1); $clock($a, 2); $pdo->exec("UPDATE support_tickets SET tier = 4 WHERE id = $a"); $clock($a, 1); $S::derive($pdo, $a); $u = $tier($a); $set($a, 2); $c = (int) $pdo->query('SELECT COUNT(*) FROM control_log')->fetchColumn(); $S::derive($pdo, $a); $r = $S::clockRaises($pdo, $tk($a));
$ok('a jump is not proven, and a person\'s set settles it: no No-go after it', $u === 5 && $tier($a) === 2 && !empty($r['ok']) && $c === (int) $pdo->query('SELECT COUNT(*) FROM control_log')->fetchColumn(), [$u, $r]);

// ---- the tier line's own Undo (R23) ---------------------------------------------------------------------------------------------------------
$a = $mk(1); $clock($a, 4); $S::derive($pdo, $a); $l = $mine($a)[0]; $R::watchdog($pdo); $k = (int) $pdo->query("SELECT MAX(id) FROM support_tasks WHERE ticket_id = $a")->fetchColumn();
$pdo->exec("UPDATE support_tasks SET call_id = '" . $call(1) . "' WHERE id = $k");   // just sent, also on a copy that holds live's pause file, where nothing is sent
$ok('the tier line keeps its Undo: old V, new I', json_decode((string) $l['undo_data'], true) === ['type' => 'set_field', 'field' => 'tier', 'old' => 5, 'new' => 1], $l);
$u = $undo($a, (int) $l['id']); $ok('one Undo puts Tier V back', !empty($u['ok']) && $tier($a) === 5, $u);
$x = $S::trueTier($pdo, $a); $S::deriveAll($pdo); $S::trueTier($pdo, $a); $ok('and it stays V: a person\'s Undo is final', $tier($a) === 5 && count($mine($a)) === 1, $tk($a));
$ok('the question just sent at Tier I is under way: left alone', $st($k) === 'Queued', $st($k));
$pdo->exec("UPDATE support_tasks SET call_id = '" . $call(200) . "' WHERE id = $k"); $S::trueTier($pdo, $a); $ok('its call lost: withdrawn, as Tier V is Jason\'s', $st($k) === 'Withdrawn', $st($k)); $u = $undo($a, (int) $l['id']); $ok('a second Undo is refused', empty($u['ok']) && $tier($a) === 5, $u);
$S::$follow = false; $d = $task($a, 'Write the note', 'Project Manager', 'Done'); $pdo->exec("UPDATE support_tasks SET done_at = UTC_TIMESTAMP() WHERE id = $d"); $S::$follow = true; $S::derive($pdo, $a); $ok('work done since doesn\'t end the escalation: Tier V is asked first', $tk($a)['status'] === 'Escalated', $tk($a)['status']);
$b = $mk(1); $clock($b, 4); $S::derive($pdo, $b); $set($b, 3); $u = $undo($b, (int) $mine($b)[0]['id']); $ok('an old Undo never overwrites a tier set since', empty($u['ok']) && $tier($b) === 3, $u);
$set($a, 2); $S::derive($pdo, $a); $ok('a tier set after the Undo is final too', $tier($a) === 2 && count($mine($a)) === 1);

// an Undo counts from when it was pressed, not from where its line stands (CTO 21787, Release & QA 21790)
$done = function (int $id) use ($task, $pdo, $S) { $S::$follow = false; $d = $task($id, 'Write the note', 'Project Manager', 'Done'); $pdo->exec("UPDATE support_tasks SET done_at = UTC_TIMESTAMP() WHERE id = $d"); $S::$follow = true; $S::derive($pdo, $id); };
$left = fn (int $id) => (int) $pdo->query("SELECT COUNT(*) FROM control_log WHERE what LIKE '%The tier of ticket #$id was left at%'")->fetchColumn();
$a = $mk(1); $clock($a, 4); $S::trueTier($pdo, $a); $l = (int) $mine($a)[0]['id'];
$S::line($pdo, $a, 'status', 'the system', 'Back to work', 'Escalated', 'Resolving'); $S::line($pdo, $a, 'status', 'the clock', 'Time allowed passed: 120 minutes in Resolving, 120 allowed (now Urgent; the tier stays I)', 'Resolving', 'Escalated', '', null, '', '{"question":"open","to":"x"}');
$pdo->exec("UPDATE support_thread SET at = '$old' WHERE ticket_id = $a"); $u = $undo($a, $l); $done($a);
$ok('Undo after the clock escalated it anew: Tier V holds the ticket until it is asked', !empty($u['ok']) && $tier($a) === 5 && $tk($a)['status'] === 'Escalated' && $left($a) === 0, [$u, $tk($a)['status'], $left($a)]);
foreach ([4, 3] as $v) { $a = $mk(1); $clock($a, 4); $S::trueTier($pdo, $a); $l = (int) $mine($a)[0]['id']; $set($a, $v); $set($a, 1); $u = $undo($a, $l); $done($a);
    $ok("Undo after a person set Tier $N[$v], then I: Tier V holds the ticket, and nothing is logged as unproven", !empty($u['ok']) && $tier($a) === 5 && $tk($a)['status'] === 'Escalated' && $left($a) === 0, [$u, $tk($a)['status'], $left($a)]); }
$a = $mk(1); $clock($a, 4); $S::trueTier($pdo, $a); $l = (int) $mine($a)[0]['id']; $undo($a, $l); $set($a, 1); $done($a); $ok('Tier I set again after the Undo: work done since moves the ticket on', $tier($a) === 1 && $tk($a)['status'] !== 'Escalated', $tk($a)['status']);

// ---- time never raises a tier ---------------------------------------------------------------------------------------------------------------
foreach (['Incoming', 'Diagnosing', 'Evaluating', 'Resolving', 'Verifying', 'Escalated'] as $x) { $a = $mk(2); $pdo->exec("UPDATE support_tickets SET status = '$x', status_at = '$old', resume_status = 'Resolving' WHERE id = $a"); $S::$follow = false; for ($i = 0; $i < 4; $i++) { $S::tick($pdo, gmdate('Y-m-d H:i:s', time() + 86400 * 9 * ($i + 1))); } $S::$follow = true; $ok('the clock escalates from ' . $x . ' and the tier stays', $tier($a) === 2 && count(preg_grep('/^Time allowed passed/', $bodies($a))) > 0, $bodies($a)); $pdo->exec("UPDATE support_tickets SET status = 'Closed' WHERE id = $a"); }

// ---- the tasks that ask the wrong role ------------------------------------------------------------------------------------------------------
$pair = function (int $named, int $at, string $agent) use ($mk, $set, $task, $as, $V5, $S, $pdo, $st) { $a = $mk($at === 1 ? 2 : 1); $k = $task($a, $named === 5 ? $V5 : $as($named), $agent); $set($a, $at); $S::derive($pdo, $a); return $st($k); };
foreach ([[5, 4, 'CEO', 1], [4, 5, 'CEO', 1], [3, 4, 'CEO', 1], [1, 3, 'Project Manager', 1], [4, 1, 'CEO', 1], [4, 3, 'CEO', 0], [2, 1, 'Project Manager', 0], [1, 2, 'Project Manager', 0], [3, 3, 'CEO', 0]] as [$x, $y, $who, $gone]) $ok("a Tier $N[$x] task ($who) on a Tier $N[$y] ticket " . ($gone ? 'is withdrawn' : 'stays'), ($z = $pair($x, $y, $who)) === ($gone ? 'Withdrawn' : 'No-go'), $z);

// ticket 3's shape: V by the clock alone; the old Tier 5 task No-go, its resolvers, alarms
$shape = function () use ($mk, $clock, $task, $pdo) { $a = $mk(1); $clock($a, 5); $k = $task($a, 'Answer the escalation: read the ticket\'s open question and its thread, decide it within your authority (Tier 5; a Founder ruling goes to Jason), record the answer.', 'CEO'); $r = $task($a, "Resolve task #$k: Answer the escalation", 'CEO', 'Queued'); $r2 = $task($a, "Resolve task #$r: Resolve task", 'CEO'); foreach ([$k, $r, $r2] as $x) ControlAlarms::raise($pdo, 'support:task:' . $x, 'support', 'warning', 'held', 'Sample'); return [$a, $k, $r, $r2]; };
[$a, $k, $r1, $r2] = $shape(); $S::derive($pdo, $a); $b = $bodies($a);
$ok('the Tier V task and its whole resolver chain are withdrawn', [$st($k), $st($r1), $st($r2)] === ['Withdrawn', 'Withdrawn', 'Withdrawn']);
$t4 = array_slice($b, -4); $ok('the deepest first, the tier\'s line newest', count($t4) === 4 && strpos($t4[0], "task #$r2 ") > 0 && strpos($t4[1], "task #$r1 ") > 0 && strpos($t4[2], "task #$k ") > 0 && strpos($t4[3], 'Tier V → I') === 0, $t4);
$ok('its reason names both tiers and who is asked', strpos($t4[2] ?? '', 'superseded: it was made for Tier V, and this ticket is Tier I. If its question is still open, a new task asks the Project Manager (was: No-go)') > 0, $t4);
$ok('the resolver\'s names the task it only resolves', strpos($t4[1] ?? '', "superseded: it only resolves task #$k, which is withdrawn too (was: Queued)") > 0, $t4);
$ok('their alarms are cleared', !ControlAlarms::openOf($pdo, "support:task:$k") && !ControlAlarms::openOf($pdo, "support:task:$r1") && !ControlAlarms::openOf($pdo, "support:task:$r2"));
$ok('still Escalated: nothing was done since, its question is open', $tk($a)['status'] === 'Escalated');
$R::watchdog($pdo); $q = $pdo->query("SELECT * FROM support_tasks WHERE ticket_id = $a AND status <> 'Withdrawn'")->fetchAll(PDO::FETCH_ASSOC);
$ok('the watchdog asks the Project Manager once, at Tier I', count($q) === 1 && $q[0]['agent'] === 'Project Manager' && strpos($q[0]['task'], '(Tier I: decided here') > 0, $q);
$R::watchdog($pdo); $S::derive($pdo, $a); $ok('and never twice', (int) $pdo->query("SELECT COUNT(*) FROM support_tasks WHERE ticket_id = $a")->fetchColumn() === 4);
if ($q) { $S::taskDone($pdo, (int) $q[0]['id'], 'Decided: go on with the work.', 'Project Manager'); $R::afterAnswered($pdo, (int) $q[0]['id']); } $ok('its answer moves the ticket on', $tk($a)['status'] !== 'Escalated', $tk($a));

$a = $mk(1); $k = $task($a, $as(3), 'CEO'); $esc($a); $esc($a); $set($a, 4); $S::derive($pdo, $a); $R::watchdog($pdo); $q = $pdo->query("SELECT task FROM support_tasks WHERE ticket_id = $a AND status <> 'Withdrawn'")->fetchAll(PDO::FETCH_COLUMN);
$ok('III on IV: asked once more, at Tier IV', $st($k) === 'Withdrawn' && count($q) === 1 && strpos($q[0], '(Tier IV: ') > 0, $q);

foreach ([['no call', '', 1], ['a young call', $call(20), 0], ['a lost call', $call(120), 1]] as [$x, $y, $gone]) { $a = $mk(1); $clock($a, 4); $k = $task($a, $V5, 'CEO', 'Queued', $y); $S::derive($pdo, $a); $ok("Queued with $x " . ($gone ? 'is withdrawn' : 'stays') . ', the tier put right either way', $st($k) === ($gone ? 'Withdrawn' : 'Queued') && $tier($a) === 1, $st($k)); }
$a = $mk(1); $clock($a, 4); $k = $task($a, $V5, 'CEO', 'Running', $call(200)); $r1 = $task($a, "Resolve task #$k: x", 'CEO'); $S::derive($pdo, $a); $ok('a Running one is never touched, nor what resolves it', [$st($k), $st($r1), $tier($a)] === ['Running', 'No-go', 1], $st($k));
$a = $mk(1); $clock($a, 4); $k = $task($a, $V5, 'CEO', 'Queued'); $S::derive($pdo, $a); $x = (int) $pdo->query("SELECT id FROM support_thread WHERE ticket_id = $a AND undo_data LIKE '%task_withdraw%'")->fetchColumn(); $u = $undo($a, $x); $S::derive($pdo, $a); $S::deriveAll($pdo);
$ok('a person\'s Undo of a withdrawal stands', !empty($u['ok']) && $st($k) === 'Queued', [$u, $st($k)]);
$a = $mk(1); $clock($a, 4); $k = $task($a, $V5, 'CEO'); $S::derive($pdo, $a); $r1 = $task($a, "Resolve task #$k: x", 'CEO'); $S::derive($pdo, $a); $ok('a resolver left of a task withdrawn earlier goes on the next run', $st($r1) === 'Withdrawn');

// ---- paused: the tier is put right, no task's session starts ----------------------------------------------------------------------------------
$pf = $app . '/data/support-paused.json'; $kept = is_file($pf) ? (string) file_get_contents($pf) : null; file_put_contents($pf, json_encode(['why' => 'a test', 'allow' => [999999]])); $sent = 0; $was = $R::$sender; $R::$sender = function (string $ev, array $p) use (&$sent): string { $sent++; return ''; };
[$a, $k] = $shape(); $S::deriveAll($pdo); $R::watchdog($pdo); $q = $pdo->query("SELECT status FROM support_tasks WHERE ticket_id = $a AND status <> 'Withdrawn'")->fetchAll(PDO::FETCH_COLUMN);
$ok('paused: the tier is put right and the new question waits, Queued and not sent', $R::paused($a) !== '' && $tier($a) === 1 && $q === ['Queued'] && $sent === 0, [$q, $sent]);
$R::$sender = $was; if ($kept === null) unlink($pf); else file_put_contents($pf, $kept);

// ---- all or nothing, and the next run -------------------------------------------------------------------------------------------------------
[$a, $k] = $shape(); $before = $snap($a); $pdo->exec("CREATE TRIGGER t2427 BEFORE INSERT ON support_thread FOR EACH ROW BEGIN IF NEW.body LIKE '%task_withdraw: task #$k %' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'sample failure'; END IF; END");
$S::trueTier($pdo, $a); $ok('a thread line that fails during a withdrawal: the tier, the tasks and the thread are as they were', $snap($a) === $before && !$pdo->inTransaction(), $bodies($a));
$ok('and the Control log says so', (int) $pdo->query("SELECT COUNT(*) FROM control_log WHERE what LIKE '%tier of ticket #$a was not put right%'")->fetchColumn() === 1);
$pdo->exec('DROP TRIGGER t2427'); $S::derive($pdo, $a); $ok('the next run finishes it', $tier($a) === 1 && $st($k) === 'Withdrawn');
[$a, $k] = $shape(); $pdo->exec("CREATE TRIGGER t2427 BEFORE INSERT ON support_thread FOR EACH ROW BEGIN IF NEW.evidence LIKE '%true_tier%' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'sample failure'; END IF; END");
$before = $snap($a); $S::trueTier($pdo, $a); $ok('the tier\'s own line failing takes the withdrawals back too', $snap($a) === $before); $pdo->exec('DROP TRIGGER t2427'); $S::derive($pdo, $a);
ControlAlarms::raise($pdo, 'support:task:' . $k, 'support', 'warning', 'held', 'Sample'); $S::derive($pdo, $a); $ok('an alarm left by a stop after the commit is cleared by the next run', !ControlAlarms::openOf($pdo, "support:task:$k"));

// ---- who holds an Escalated ticket (timeOnly) -------------------------------------------------------------------------------------------------
$held = function (?int $to, bool $back = false) use ($mk, $clock, $task, $set, $undo, $V5, $as, $S, $pdo, $tk) { $a = $mk(1); $clock($a, 1); $S::trueTier($pdo, $a); $k = $task($a, $to === 1 ? $as(3) : $as(1), $to === 1 ? 'CEO' : 'Project Manager'); $d = $task($a, 'Write the note', 'Project Manager', 'Done'); $pdo->exec("UPDATE support_tasks SET done_at = UTC_TIMESTAMP() WHERE id = $d"); if ($to === 1) $pdo->exec("UPDATE support_tickets SET tier = 1 WHERE id = $a"); elseif ($to) { $l = $set($a, $to); if ($back) $undo($a, $l); } $S::derive($pdo, $a); return [$a, $k, (string) $tk($a)['status']]; };
[$a, $k, $x] = $held(1); $ok('the last No-go task withdrawn at the lower tier: work was done since, so the ticket moves on', $x !== 'Escalated' && $st($k) === 'Withdrawn', $x);
$pdo->exec("UPDATE support_tickets SET status = 'Closed' WHERE status = 'Escalated'");   // the watchdog reads 30 Escalated tickets a run: the samples above are done with
foreach ([4, 5] as $to) { [$a, $k, $x] = $held($to); $ok("raised by a person to Tier $N[$to]: it stays Escalated until the new role answers", $x === 'Escalated' && $st($k) === 'Withdrawn', [$x, $st($k)]); $R::watchdog($pdo); $q = $pdo->query("SELECT task FROM support_tasks WHERE ticket_id = $a AND status NOT IN ('Withdrawn', 'Done')")->fetchAll(PDO::FETCH_COLUMN); $S::derive($pdo, $a); $ok("and Tier $N[$to] is asked once", count($q) === 1 && strpos($q[0], "(Tier $N[$to]: ") > 0 && $tk($a)['status'] === 'Escalated', $q); }
[$a, $k, $x] = $held(4, true); $pdo->exec("UPDATE support_tasks SET status = 'Withdrawn' WHERE id = $k"); $S::derive($pdo, $a); $ok('an undone raise holds nothing', $tk($a)['status'] !== 'Escalated', $tk($a)['status']);
[$a, $k, $x] = $held(2); $ok('raised I to II: the Project Manager\'s task stays and is the asking', $x === 'Escalated' && $st($k) === 'No-go', $x); $R::watchdog($pdo); $ok('no second task', (int) $pdo->query("SELECT COUNT(*) FROM support_tasks WHERE ticket_id = $a AND task LIKE 'Answer%'")->fetchColumn() === 1);
foreach ([[4, 5], [2, 4], [4, 3, 5], [2, 3]] as $path) { $a = $mk(1); $clock($a, 4); foreach ($path as $v) $set($a, $v); $d = $task($a, 'Write the note', 'Project Manager', 'Done'); $pdo->exec("UPDATE support_tasks SET done_at = UTC_TIMESTAMP() WHERE id = $d"); $S::derive($pdo, $a); $ok('lowered from V and raised again (V to ' . implode(' to ', array_map(fn ($v) => $N[$v], $path)) . '): held until the new role answers', $tk($a)['status'] === 'Escalated', $tk($a)['status']); }
$a = $mk(1); $clock($a, 4); $set($a, 4); $d = $task($a, 'Write the note', 'Project Manager', 'Done'); $pdo->exec("UPDATE support_tasks SET done_at = UTC_TIMESTAMP() WHERE id = $d"); $S::derive($pdo, $a); $ok('only lowered (V to IV): it moves on', $tk($a)['status'] !== 'Escalated', $tk($a)['status']);
$a = $mk(4); $esc($a); $set($a, 4); $pdo->exec("UPDATE support_thread SET evidence = '' WHERE ticket_id = $a"); $S::derive($pdo, $a); $ok('an escalation with no question kept: it was open only at Tier V, so it moves on', $tk($a)['status'] !== 'Escalated', $tk($a)['status']);
echo $n . ' checks, ' . $fails . " failed\n"; exit($fails ? 1 : 0);
