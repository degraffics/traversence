<?php
// The support queue's step 5, r1 (2026-12-18): the data model and the status engine (SupportQueue; decisions/0184 §1-§2).
// Real class on MariaDB (10.x), no seams except where a status is set directly to start a case.
//   MYSQL_TEST_DSN='mysql:unix_socket=/path/m.sock;dbname=t' MYSQL_TEST_USER=root php tools/support-step5-tests/engine.php <site root>/app
//   (the live mirror's app/ with this build laid over it)
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); if (!is_file($app . '/lib/SupportQueue.php')) { fwrite(STDERR, "usage: php engine.php <site root>/app\n"); exit(2); }
require_once __DIR__ . '/../test-db.php';   // #2383 item 2: the test database from tools/test-db.json when the environment names none
$dsn = getenv('MYSQL_TEST_DSN') ?: ''; if ($dsn === '') { fwrite(STDERR, "set MYSQL_TEST_DSN\n"); exit(2); }
putenv('TV_TEST=1');
require_once $app . '/lib/SupportQueue.php'; require_once $app . '/lib/GaugeTasks.php'; SupportQueue::$follow = false;   // r5t: this test walks one engine move at a time; r5t.php tests the status following the work
$pdo = new PDO($dsn, getenv('MYSQL_TEST_USER') ?: 'root', getenv('MYSQL_TEST_PASS') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
foreach (['support_tickets', 'support_ticket_seq', 'support_tasks', 'support_thread', 'support_ticket_links', 'control_gauge_tasks', 'control_log'] as $t) $pdo->exec('DROP TABLE IF EXISTS ' . $t);
$fails = 0; $n = 0;
$ok = function (string $name, bool $c, $got = null) use (&$fails, &$n) { $n++; echo ($c ? 'PASS ' : 'FAIL ') . $name . (!$c && $got !== null ? ' — ' . mb_substr(json_encode($got, JSON_UNESCAPED_UNICODE), 0, 300) : '') . "\n"; if (!$c) $fails++; };
$refused = function (callable $f): string { try { $f(); return ''; } catch (RuntimeException $x) { return $x->getMessage(); } };
$cols = fn (string $t) => $pdo->query("SELECT column_name, column_type, is_nullable, column_default FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = '$t' ORDER BY ordinal_position")->fetchAll(PDO::FETCH_NUM);
$S = 'SupportQueue';
$area = 'backoffice/orders';
$new = fn (array $o = []) => $S::open($pdo, $o + ['channel' => 'Staff', 'category' => 'Issue', 'area' => $area, 'subject' => 'A subject', 'request' => 'What happened', 'sent_by' => 'Test', 'priority' => 3], 'Tester');
$status = fn (int $id) => (string) $pdo->query("SELECT status FROM support_tickets WHERE id = $id")->fetchColumn();
$threadN = fn (int $id) => (int) $pdo->query("SELECT COUNT(*) FROM support_thread WHERE ticket_id = $id")->fetchColumn();

// ---- the Work queue first: its table and its reads, before and after ------------------------------------------------------------------
GaugeTasks::ensure($pdo);
$pdo->exec("INSERT INTO control_gauge_tasks (at, gauge, kind, what, who, ticket, stage) VALUES (UTC_TIMESTAMP(), 'area:records', 'fix', 'fixture', 'T', 'work', 'planning')");
$qBefore = json_encode(GaugeTasks::queue($pdo));   // the Work queue's own reads add their columns first; the snapshot is after them
$before = $cols('control_gauge_tasks'); $showBefore = $pdo->query('SHOW CREATE TABLE control_gauge_tasks')->fetchColumn(1);

// ---- 4. the migration: runs twice, same schema, only what is allowed --------------------------------------------------------------------
$mig = $app . '/migrations/2026-12-18_support_queue.sql'; $sql = (string) file_get_contents($mig);
$strip = preg_replace('/^\s*--.*$/m', '', $sql);
$run = function () use ($pdo, $strip) { foreach (array_filter(array_map('trim', explode(";\n", $strip))) as $s) $pdo->exec($s); };
$run(); $s1 = []; foreach (['support_tickets', 'support_ticket_seq', 'support_tasks', 'support_thread', 'support_ticket_links'] as $t) $s1[$t] = $cols($t);
$run(); $s2 = []; foreach (array_keys($s1) as $t) $s2[$t] = $cols($t);
$ok('migration: runs twice without error and leaves the same columns', $s1 === $s2 && count($s1['support_tickets']) >= 24);
$ok('migration: no DELIMITER, ALTER, UPDATE, DELETE or IF NOT EXISTS inside an ALTER (R11, R34)', !preg_match('/\b(DELIMITER|ALTER|UPDATE|DELETE|DROP)\b/i', $strip));
$ok('migration: every statement is CREATE TABLE IF NOT EXISTS', count(array_filter(array_map('trim', explode(";\n", $strip)))) === preg_match_all('/CREATE TABLE IF NOT EXISTS/', $strip));
foreach (array_keys($s1) as $t) $pdo->exec("DROP TABLE $t");
$S::reset(); $S::ensure($pdo); $S::ensure($pdo); $S::reset(); $S::ensure($pdo);
$s3 = []; foreach (array_keys($s1) as $t) $s3[$t] = $cols($t);
$ok('ensure(): makes the same tables as the migration, safe twice', $s3 === $s1);

// ---- 5. the old queue is untouched -------------------------------------------------------------------------------------------------
$ok('old queue: control_gauge_tasks has the same columns and definition', $cols('control_gauge_tasks') === $before && $pdo->query('SHOW CREATE TABLE control_gauge_tasks')->fetchColumn(1) === $showBefore);
$ok('old queue: GaugeTasks::queue() reads the same', json_encode(GaugeTasks::queue($pdo)) === $qBefore);
$ok('old queue: no SQL in SupportQueue.php touches control_gauge*', !preg_match('/(FROM|INTO|UPDATE|JOIN|TABLE)\s+control_gauge/i', (string) file_get_contents($app . '/lib/SupportQueue.php')));

// ---- 3. numbers ------------------------------------------------------------------------------------------------------------------------
$nos = []; for ($i = 0; $i < 20; $i++) $nos[] = $pdo->query('SELECT ticket_no FROM support_tickets WHERE id = ' . $new())->fetchColumn();
$ok('number: 20 in a loop are unique, match TRV-YYYYMMDD-NNNNN, count from 00001', count(array_unique($nos)) === 20 && !array_filter($nos, fn ($x) => !preg_match('/^TRV-\d{8}-\d{5}$/', $x)) && substr($nos[0], -5) === '00001' && substr($nos[19], -5) === '00020', $nos);
$m = new ReflectionMethod($S, 'nextNo'); $m->setAccessible(true);
$pdo->beginTransaction(); $a = $m->invoke(null, $pdo, '20300101'); $b = $m->invoke(null, $pdo, '20300102'); $pdo->commit();
$ok('number: the first of a new UTC day is -00001', $a === 'TRV-20300101-00001' && $b === 'TRV-20300102-00001', [$a, $b]);
$child = __DIR__ . '/engine_child.php'; $procs = [];
for ($i = 0; $i < 4; $i++) $procs[] = proc_open([PHP_BINARY, $child, $app, $dsn, getenv('MYSQL_TEST_USER') ?: 'root'], [1 => ['pipe', 'w']], $pipes[$i]);
$got = []; foreach ($procs as $i => $p) { $got = array_merge($got, array_filter(explode("\n", stream_get_contents($pipes[$i][1])))); proc_close($p); }
$ok('number: 4 processes taking 8 each at once get 32 different numbers', count($got) === 32 && count(array_unique($got)) === 32, count(array_unique($got)));

// ---- intake: a ticket can't enter without a category and an area -------------------------------------------------------------------
$ok('intake: no category is refused', $refused(fn () => $new(['category' => ''])) !== '');
$ok('intake: an unknown category is refused', $refused(fn () => $new(['category' => 'Development'])) !== '');
$ok('intake: no area is refused', $refused(fn () => $new(['area' => ''])) !== '');
$ok('intake: an area not in the manifests is refused', $refused(fn () => $new(['area' => 'backoffice/nowhere'])) !== '');
$ok('intake: an unknown channel, no subject, no request, priority 9, tier 9 are refused', $refused(fn () => $new(['channel' => 'Mars'])) !== '' && $refused(fn () => $new(['subject' => ' '])) !== '' && $refused(fn () => $new(['request' => ''])) !== '' && $refused(fn () => $new(['priority' => 9])) !== '' && $refused(fn () => $new(['tier' => 9])) !== '');
$id = $new(['priority' => 1, 'tier' => 3]); $t = $S::ticket($pdo, $id);
$ok('intake: Incoming, a Received line on the thread, Critical III', $t['status'] === 'Incoming' && $threadN($id) === 1 && $S::badge((int) $t['priority'], (int) $t['tier'])['label'] === 'Critical III' && $S::thread($pdo, $id)[0]['to_status'] === 'Incoming');
$due = fn (int $p) => (string) $pdo->query('SELECT due_at FROM support_tickets WHERE id = ' . $new(['priority' => $p]))->fetchColumn();
$ok('intake: due by priority (Critical today, Urgent +1, Due +3, Routine +7)', substr($due(1), 0, 10) === gmdate('Y-m-d') && substr($due(2), 0, 10) === gmdate('Y-m-d', time() + 86400) && substr($due(3), 0, 10) === gmdate('Y-m-d', time() + 3 * 86400) && substr($due(4), 0, 10) === gmdate('Y-m-d', time() + 7 * 86400));

// ---- 1. every row of TRANSITIONS, and every pair not in it -------------------------------------------------------------------------
$prep = function (string $st, string $event) use ($pdo, $new, $S) {   // a ticket at $st ready for $event (a status set directly: the engine is what's tested)
    $id = $new(); $resume = ''; $pk = ''; $pd = '';
    if ($st === 'Escalated') $resume = 'Resolving';
    if ($st === 'Pending') { $resume = 'Resolving'; $pk = $event === 'closed_no_reply' ? 'requester' : 'ticket'; $pd = 'TRV-20261218-00001'; }
    if (in_array($event, ['tasks_set'], true)) $S::addTask($pdo, $id, 'a task', 'reply', 'Tester', 'Tester');
    if ($event === 'all_tasks_done') { $tk = $S::addTask($pdo, $id, 'a task', 'reply', 'Tester', 'Tester'); $S::taskDone($pdo, $tk, 'seen', 'Tester'); }
    $pdo->prepare('UPDATE support_tickets SET status = ?, resume_status = ?, pending_kind = ?, pending_detail = ? WHERE id = ?')->execute([$st, $resume, $pk, $pd, $id]);
    if ($event === 'verify_pass') $S::line($pdo, $id, 'reply', 'Tester', 'Fixed', '', '', '', 1, 'email and inbox');
    return $id;
};
$ctxFor = fn (string $e) => ['reason' => 'because', 'owner' => 'Jason', 'cite' => 'decisions/0184 §2', 'kind' => 'service', 'detail' => 'Provider asked', 'items' => [['item' => 'page', 'go' => true, 'evidence' => 'read /admin']]];
$fine = 0; $total = 0; $badRow = [];
foreach ($S::TRANSITIONS as $st => $evs) foreach ($evs as $ev => $dest) {
    $total++; $id = $prep($st, $ev); $tb = $threadN($id); $tierB = (int) $S::ticket($pdo, $id)['tier'];
    $r = $S::apply($pdo, $id, $ev, $ctxFor($ev), 'Tester');
    $want = $dest === '=resume' ? 'Resolving' : $dest; $lines = $threadN($id) - $tb;
    $row = $S::thread($pdo, $id)[count($S::thread($pdo, $id)) - 1];
    if ($status($id) === $want && $r['to'] === $want && $lines === 1 && $row['from_status'] === $st && $row['to_status'] === $want && $row['agent'] === 'Tester' && $row['at'] !== '') $fine++; else $badRow[] = "$st/$ev";
}
$ok("transitions: all $total allowed (status, event) pairs move the ticket and write exactly one thread line (from, to, agent, time)", $fine === $total, $badRow);
$refusedN = 0; $pairs = 0; $leak = [];
foreach ($S::STATUSES as $st) foreach (array_keys($S::EVENT_WORDS) as $ev) {
    if (isset($S::TRANSITIONS[$st][$ev])) continue;
    $pairs++; $id = $prep($st, $ev); $tb = $threadN($id);
    $msg = $refused(fn () => $S::apply($pdo, $id, $ev, $ctxFor($ev), 'Tester'));
    if ($msg !== '' && $status($id) === $st && $threadN($id) === $tb) $refusedN++; else $leak[] = "$st/$ev";
}
$ok("transitions: all $pairs other (status, event) pairs are refused in words, with the status and thread unchanged", $refusedN === $pairs, $leak);
$ok('transitions: the table is the 0184 §2 list (9 statuses, each in the table, no event leads to an unknown status)', count($S::STATUSES) === 9 && array_keys($S::TRANSITIONS) === $S::STATUSES && !array_filter($S::TRANSITIONS, fn ($e) => array_filter($e, fn ($d) => $d !== '=resume' && !in_array($d, $S::STATUSES, true))));
$ok('transitions: an unknown event and a missing ticket are refused', $refused(fn () => $S::apply($pdo, $new(), 'teleport', [], 'T')) !== '' && $refused(fn () => $S::apply($pdo, 999999, 'picked_up', [], 'T')) !== '');

// ---- 2. guards ------------------------------------------------------------------------------------------------------------------------------
$at = function (string $st) use ($pdo, $new) { $id = $new(); $pdo->exec("UPDATE support_tickets SET status = '$st' WHERE id = $id"); return $id; };
$id = $at('Incoming'); $ok('guard: picked_up needs an owner', $refused(fn () => $S::apply($pdo, $id, 'picked_up', [], 'T')) !== '' && $status($id) === 'Incoming');
$kinds = ['requester' => 'Asked for the URL', 'ticket' => 'TRV-20261218-00001', 'service' => 'Provider: Stripe, asked for the payout', 'date' => 'Wait for the launch'];
foreach ($kinds as $k => $detail) {
    $id = $at('Resolving');
    $a = $refused(fn () => $S::apply($pdo, $id, 'pend', ['detail' => $detail], 'T')); $b = $refused(fn () => $S::apply($pdo, $id, 'pend', ['kind' => $k], 'T'));
    $ok("guard: pend with no kind or no detail is refused ($k)", $a !== '' && $b !== '' && $status($id) === 'Resolving', [$a, $b]);
    $r = $S::apply($pdo, $id, 'pend', ['kind' => $k, 'detail' => $detail, 'until' => '2026-12-30'], 'T'); $t = $S::ticket($pdo, $id);
    $ok("guard: pend ($k) with its detail goes to Pending, remembering Resolving", $t['status'] === 'Pending' && $t['resume_status'] === 'Resolving' && $t['pending_kind'] === $k && $t['pending_detail'] === $detail);
    $S::apply($pdo, $id, 'action_done', ['reason' => 'it arrived'], 'T');
    $ok("guard: action_done ($k) goes back to Resolving and clears the pending fields", $status($id) === 'Resolving' && $S::ticket($pdo, $id)['pending_kind'] === '');
}
$id = $at('Resolving'); $ok('guard: pend with a bad kind, or "date" with no date, or "ticket" with no number, is refused', $refused(fn () => $S::apply($pdo, $id, 'pend', ['kind' => 'soon', 'detail' => 'x'], 'T')) !== '' && $refused(fn () => $S::apply($pdo, $id, 'pend', ['kind' => 'date', 'detail' => 'x'], 'T')) !== '' && $refused(fn () => $S::apply($pdo, $id, 'pend', ['kind' => 'ticket', 'detail' => 'the other one'], 'T')) !== '');
$id = $at('Verifying'); $items = [['item' => 'page', 'go' => true, 'evidence' => 'read']];
$ok('guard: verify_pass with no delivered reply is refused', stripos($refused(fn () => $S::apply($pdo, $id, 'verify_pass', ['items' => $items], 'T')), 'reply') !== false && $status($id) === 'Verifying');
$S::line($pdo, $id, 'reply', 'T', 'Fixed', '', '', '', 0, 'bounced');
$ok('guard: a bounced reply is not delivered', stripos($refused(fn () => $S::apply($pdo, $id, 'verify_pass', ['items' => $items], 'T')), 'reply') !== false);
$S::line($pdo, $id, 'reply', 'T', 'Fixed', '', '', '', 1, 'email and inbox');
$ok('guard: verify_pass with an item that has no evidence, or is not Go, is refused', $refused(fn () => $S::apply($pdo, $id, 'verify_pass', ['items' => [['item' => 'page', 'go' => true, 'evidence' => '']]], 'T')) !== '' && $refused(fn () => $S::apply($pdo, $id, 'verify_pass', ['items' => [['item' => 'page', 'go' => false, 'evidence' => 'x']]], 'T')) !== '' && $refused(fn () => $S::apply($pdo, $id, 'verify_pass', ['items' => []], 'T')) !== '');
$S::apply($pdo, $id, 'verify_pass', ['items' => $items], 'T'); $ok('guard: verify_pass with a delivered reply and every item Go with evidence reaches Resolved', $status($id) === 'Resolved');
$id = $at('Resolving'); $tk = $S::addTask($pdo, $id, 'one', 'reply', 'T', 'T'); $S::addTask($pdo, $id, 'two', 'reply', 'T', 'T'); $S::taskDone($pdo, $tk, 'seen', 'T');
$ok('guard: all_tasks_done with an open task is refused, naming the count', stripos($refused(fn () => $S::apply($pdo, $id, 'all_tasks_done', [], 'T')), '1 of 2') !== false && $status($id) === 'Resolving');
$ok('guard: a task is done only with evidence', $refused(fn () => $S::taskDone($pdo, $tk + 1, ' ', 'T')) !== '');
$id = $at('Resolving'); $ok('guard: all_tasks_done with no tasks is refused', $refused(fn () => $S::apply($pdo, $id, 'all_tasks_done', [], 'T')) !== '');
$id = $at('Evaluating'); $ok('guard: tasks_set with no task is refused', $refused(fn () => $S::apply($pdo, $id, 'tasks_set', [], 'T')) !== '');
$id = $at('Diagnosing'); $pdo->exec("UPDATE support_tickets SET category = '' WHERE id = $id");
$ok('guard: cause_found with no category is refused; with no area too', $refused(fn () => $S::apply($pdo, $id, 'cause_found', [], 'T')) !== '' && ($pdo->exec("UPDATE support_tickets SET category = 'Issue', area = '' WHERE id = $id") !== false) && $refused(fn () => $S::apply($pdo, $id, 'cause_found', [], 'T')) !== '' && $status($id) === 'Diagnosing');
$id = $at('Diagnosing'); $ok('guard: closed_duplicate needs what it duplicates and a reason', $refused(fn () => $S::apply($pdo, $id, 'closed_duplicate', ['reason' => 'x'], 'T')) !== '' && $refused(fn () => $S::apply($pdo, $id, 'closed_duplicate', ['cite' => 'TRV-1'], 'T')) !== '');
$S::apply($pdo, $id, 'closed_set', ['cite' => 'decisions/0184 §2', 'reason' => 'already set'], 'T'); $ok('guard: closed_set keeps the citation', strpos((string) $S::ticket($pdo, $id)['closed_reason'], 'decisions/0184') === 0 && $status($id) === 'Closed');
$S::apply($pdo, $id, 'reopen_same', ['reason' => 'reported again'], 'T'); $ok('guard: Closed reopens only with a reason, to Diagnosing', $status($id) === 'Diagnosing' && $S::ticket($pdo, $id)['closed_reason'] === '');
$id = $at('Diagnosing'); $ok('escalate: needs a reason', $refused(fn () => $S::apply($pdo, $id, 'escalate', [], 'T')) !== '');
$pdo->exec("UPDATE support_tickets SET priority = 1, tier = 3 WHERE id = $id"); $S::apply($pdo, $id, 'escalate', ['reason' => 'needs the lane manager'], 'T'); $t = $S::ticket($pdo, $id);
$ok('escalate: Critical III becomes Critical IV, Escalated, remembering Diagnosing', $t['tier'] == 4 && $t['status'] === 'Escalated' && $t['resume_status'] === 'Diagnosing' && $S::badge((int) $t['priority'], (int) $t['tier'])['label'] === 'Critical IV');
$S::apply($pdo, $id, 'time_exceeded', [], 'the clock'); $ok('time_exceeded from Escalated raises the tier again and stays; resume is kept', $status($id) === 'Escalated' && $S::ticket($pdo, $id)['tier'] == 5 && $S::ticket($pdo, $id)['resume_status'] === 'Diagnosing');
$ok('escalate: refused at Tier V (Jason decides)', $status($id) === 'Escalated' && $refused(fn () => $S::apply($pdo, $id, 'time_exceeded', [], 'the clock')) === '' && (int) $S::ticket($pdo, $id)['tier'] === 5);
$S::apply($pdo, $id, 'higher_tier_acted', ['reason' => 'Jason decided'], 'Jason'); $ok('higher_tier_acted goes back to Diagnosing', $status($id) === 'Diagnosing');
$id = $at('Pending'); $pdo->exec("UPDATE support_tickets SET pending_kind = 'service', resume_status = 'Resolving' WHERE id = $id");
$ok('closed_no_reply: only for a ticket waiting on the requester', $refused(fn () => $S::apply($pdo, $id, 'closed_no_reply', [], 'T')) !== '' && $status($id) === 'Pending');
$id = $at('Resolved'); $S::apply($pdo, $id, 'not_fixed', ['reason' => 'still broken'], 'requester'); $ok('Resolved → "not fixed" goes back to Diagnosing', $status($id) === 'Diagnosing');
$id = $at('Pending'); $ok('merged tickets take no event', ($pdo->exec("UPDATE support_tickets SET merged_into = 1, pending_kind = 'ticket' WHERE id = $id") !== false) && $refused(fn () => $S::apply($pdo, $id, 'action_done', [], 'T')) !== '');

// ---- r3: pend from Diagnosing (the blueprint's "can't be reproduced"), moves(), save() -------------------------------------------------------------
$id = $at('Diagnosing'); $S::apply($pdo, $id, 'pend', ['kind' => 'requester', 'detail' => 'Asked how to reproduce it'], 'T'); $t = $S::ticket($pdo, $id);
$ok('r3: a Diagnosing ticket that can\'t be reproduced goes to Pending · Requester reply, remembering Diagnosing', $t['status'] === 'Pending' && $t['resume_status'] === 'Diagnosing' && $t['pending_kind'] === 'requester');
$S::apply($pdo, $id, 'action_done', ['reason' => 'they replied'], 'T'); $ok('r3: action_done returns it to Diagnosing', $status($id) === 'Diagnosing' && $S::ticket($pdo, $id)['pending_kind'] === '');
$ok('r3: pend from Diagnosing still needs a kind and detail', $refused(fn () => $S::apply($pdo, $id, 'pend', ['kind' => 'requester'], 'T')) !== '' && $status($id) === 'Diagnosing');
$mv = fn (string $st, string $resume = '') => array_keys($S::moves(['status' => $st, 'resume_status' => $resume]));
$ok('r3: moves() lists only the legal next statuses (Incoming: one; Diagnosing: five; Closed: reopen)', $mv('Incoming') === ['picked_up'] && $mv('Diagnosing') === ['cause_found', 'closed_duplicate', 'closed_set', 'pend'] && $mv('Closed') === ['reopen_same']);
$ok('r3: moves() never offers escalate, all_tasks_done, verify_pass or time_exceeded (their own controls, or the clock\'s)', !array_intersect(['escalate', 'all_tasks_done', 'verify_pass', 'time_exceeded'], array_merge(...array_map(fn ($x) => $mv($x, 'Resolving'), $S::STATUSES))));
$m = $S::moves(['status' => 'Pending', 'resume_status' => 'Diagnosing']); $ok('r3: a Pending ticket\'s move names where it goes back to', $m['action_done'][1] === 'Diagnosing' && strpos($m['action_done'][0], 'Diagnosing') !== false);
$bad = []; $cnt = 0;
foreach ($S::STATUSES as $stt) foreach ($S::moves(['status' => $stt, 'resume_status' => 'Resolving']) as $ev => [$lbl, $to]) { $cnt++; if (!isset($S::TRANSITIONS[$stt][$ev]) || !($S::TRANSITIONS[$stt][$ev] === $to || $S::TRANSITIONS[$stt][$ev] === '=resume')) $bad[] = "$stt/$ev"; }
$ok("r3: all $cnt moves offered by moves() are transitions the engine allows, to the status named", $cnt >= 14 && !$bad, $bad);
$id = $new(['priority' => 4, 'subject' => 'Old subject']);
$say = $S::save($pdo, $id, ['subject' => 'New subject', 'priority' => 2, 'reason' => 'a customer is waiting'], 'Jason'); $t = $S::ticket($pdo, $id); $last = $S::thread($pdo, $id); $last = end($last);
$ok('r3: save changes subject and priority, writes ONE thread line "Priority Routine → Urgent" with who and the reason', $t['subject'] === 'New subject' && (int) $t['priority'] === 2 && $last['kind'] === 'action' && strpos($last['body'], 'Priority Routine → Urgent') !== false && strpos($last['body'], 'a customer is waiting') !== false && $last['agent'] === 'Jason' && strpos($say, 'Subject changed') !== false, $last);
$n0 = $threadN($id); $ok('r3: save with nothing changed writes nothing', $S::save($pdo, $id, ['subject' => 'New subject', 'priority' => 2], 'Jason') === '' && $threadN($id) === $n0);
$ok('r3: save refuses an unknown category, area or priority, and an empty subject; status and tier are not editable', $refused(fn () => $S::save($pdo, $id, ['category' => 'Dev'], 'J')) !== '' && $refused(fn () => $S::save($pdo, $id, ['area' => 'x/y'], 'J')) !== '' && $refused(fn () => $S::save($pdo, $id, ['priority' => 9], 'J')) !== '' && $refused(fn () => $S::save($pdo, $id, ['subject' => ' '], 'J')) !== '');
$S::save($pdo, $id, ['status' => 'Closed', 'tier' => 5], 'J'); $ok('r3: save ignores status and tier', $status($id) === 'Incoming' && (int) $S::ticket($pdo, $id)['tier'] === 1);
$ok('r3: save on a missing ticket is refused', $refused(fn () => $S::save($pdo, 999999, ['subject' => 'x'], 'J')) !== '');

// ---- the full life, by code only -------------------------------------------------------------------------------------------------------
$id = $new(['priority' => 2]); $seq = [];
$step = function (string $ev, array $ctx) use ($S, $pdo, $id, &$seq) { $seq[] = $S::apply($pdo, $id, $ev, $ctx + ['reason' => 'step'], $ev === 'verify_pass' ? 'Verifier' : 'Tester')['to']; };
$step('picked_up', ['owner' => 'Jason']); $step('cause_found', []); $S::addTask($pdo, $id, 'fix it', 'reply', 'Jason', 'Jason'); $step('tasks_set', []);
$step('escalate', []); $step('higher_tier_acted', []); $step('pend', ['kind' => 'requester', 'detail' => 'asked for the URL']); $step('action_done', []);
$S::taskDone($pdo, (int) $pdo->query("SELECT id FROM support_tasks WHERE ticket_id = $id")->fetchColumn(), 'seen', 'Jason'); $step('all_tasks_done', []);
$S::line($pdo, $id, 'reply', 'Jason', 'Fixed', '', '', '', 1, 'email and inbox'); $step('verify_pass', ['items' => [['item' => 'page', 'go' => true, 'evidence' => 'read']]]); $step('confirmed', []);
$ok('life: Incoming → … → Closed through Escalated and Pending, by code', $seq === ['Diagnosing', 'Evaluating', 'Resolving', 'Escalated', 'Resolving', 'Pending', 'Resolving', 'Verifying', 'Resolved', 'Closed'], $seq);
$ok('life: every move wrote its thread line, in order', count(array_filter($S::thread($pdo, $id), fn ($l) => $l['kind'] === 'status')) === 11);
$ok('badge: the four shapes and the title', $S::badge(1, 3)['shape'] === 'hexagon' && $S::badge(4, 1)['title'] === 'Routine, tier I');
$ok('PHP 8.0: no readonly, enum or first-class callable syntax in SupportQueue.php', !preg_match('/\breadonly\b|\benum\s+\w+|\(\.\.\.\)/', (string) file_get_contents($app . '/lib/SupportQueue.php')));
echo "\n$n checks, $fails failed\n"; exit($fails ? 1 : 0);
