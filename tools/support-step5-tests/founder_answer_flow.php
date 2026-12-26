<?php
// #2529 (support queue release 5a): Jason's answer on the ticket, end to end on the server. support-founder-answer-test.
// A test Founder question goes from the wait to its result: Approve needs no typing and the server quotes what it approves; Change something on a Tier V
// question makes exactly one CEO task (once per ruling line, a resend included), whose revised brief waits on him again; on a CEO brief the one task is the
// brief's own, re-queued; Change my answer withdraws an unstarted change task by code; Review and Decide marks make no thread line and approve nothing;
// only Jason (on the page) and the CEO's or the PM's own tasks withdraw a question asked of him (#2583); no other login's answer approves (#2481 stays true).
// Rulings: moves 22166, 22186 (1)(2), 21931 (1); the ADR gate's conditions, move 22483. Real classes on MariaDB, SAMPLE DATA, founder_answer_guard.php's set-up.
//   php founder_answer_flow.php <site root copy>/app    (FR_TZ=UTC runs it in UTC; the default is live's zone, America/Phoenix)
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/');
if (!is_file($app . '/lib/SupportRun.php')) { fwrite(STDERR, "usage: php founder_answer_flow.php <site root copy>/app [<out dir>]\n"); exit(2); }
require_once __DIR__ . '/../test-db.php';
$dsn = getenv('MYSQL_TEST_DSN') ?: ''; if ($dsn === '') { fwrite(STDERR, "set MYSQL_TEST_DSN\n"); exit(2); }
putenv('TV_TEST=1');
foreach (['/admin/widgets.php', '/admin/support-ticket-console.php', '/admin/Access.php', '/lib/SupportQueue.php', '/lib/SupportRun.php', '/lib/SupportIntake.php'] as $f) require_once $app . $f;
$S = 'SupportQueue'; $R = 'SupportRun';
$pdo = new PDO($dsn, getenv('MYSQL_TEST_USER') ?: 'root', getenv('MYSQL_TEST_PASS') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
if (!method_exists($S, 'founderWait')) { echo "FAIL a wait on Jason never passes the turn: SupportQueue::founderWait is missing\n"; exit(1); }
$R::$staging = false; $R::$runnerState = fn (string $f): ?string => 'active';
$sent = []; $R::$sender = function (string $ev, array $p) use (&$sent) { $sent[] = (int) ($p['task'] ?? 0); return ''; };
/** Who is signed in: the real Access, given a staff row instead of a session. */
require_once __DIR__ . '/founder_login.php';   // #2481: the Founder signs in on his own account, found by its id
$as = function (string $level) use ($pdo) { foreach (['loaded' => true, 'staff' => ($level === 'founder' ? tv_founder_account($pdo, 900001) : []) + ['status' => 'active', 'level' => $level, 'department' => 'svc', 'email' => '', 'role' => $level]] as $k => $v) { $p = new ReflectionProperty('Access', $k); $p->setAccessible(true); $p->setValue(null, $v); } };
if (($argv[2] ?? '') === 'child') { while (microtime(true) < (float) $argv[3]) usleep(200); $S::derive($pdo, (int) $argv[4]); exit(0); }

$fails = 0; $n = 0;
$ok = function (string $name, bool $c, $got = null) use (&$fails, &$n) { $n++; echo ($c ? 'PASS ' : 'FAIL ') . $name . (!$c && $got !== null ? ' — ' . mb_substr((string) json_encode($got, JSON_UNESCAPED_UNICODE), 0, 900) : '') . "\n"; if (!$c) $fails++; };
$pf = $app . '/data/support-paused.json'; $kept = is_file($pf) ? (string) file_get_contents($pf) : null;
$pause = function (?array $allow) use ($pf) { if ($allow === null) { @unlink($pf); return; } @mkdir(dirname($pf), 0777, true); file_put_contents($pf, json_encode(['why' => 'test: one ticket at a time', 'since' => '2026-12-25T00:00:00Z', 'allow' => $allow])); };
$fresh = function () use ($pdo, $S, &$sent, $pause, $as) { foreach (['support_tickets', 'support_ticket_seq', 'support_tasks', 'support_thread', 'support_ticket_links', 'site_release_settings'] as $t) $pdo->exec('DROP TABLE IF EXISTS ' . $t); $S::reset(); $S::ensure($pdo); $sent = []; $pause(null); $as('staff'); $S::$follow = true; };
/** A ticket at rest in $status, no tasks. $esc: the open question that Escalated it. */
$mk = function (string $status, int $tier = 4, string $esc = '', string $resume = '') use ($pdo, $S) {
    $resume = $resume ?: (in_array($status, $S::PHASES, true) ? $status : 'Evaluating');
    $was = $S::$follow; $S::$follow = false;
    $id = $S::open($pdo, ['channel' => 'Staff', 'category' => 'Request', 'area' => 'dashboard/support', 'subject' => 'Sample', 'request' => "Sample.\nDone when: the page answers", 'sent_by' => 'Sample staff', 'priority' => 2, 'tier' => $tier], 'Code');
    $pdo->exec("DELETE FROM support_tasks WHERE ticket_id = $id"); $S::line($pdo, $id, 'status', 'the system', 'Sample move', $resume === 'Diagnosing' ? 'Incoming' : 'Diagnosing', $resume);
    foreach (SupportIntake::stepsFor('Request') as $x) if ($x['part'] !== '' && $x['condition'] === '' && array_search($x['status'], $S::PHASES, true) <= array_search($resume, $S::PHASES, true)) { $pdo->prepare("INSERT INTO support_tasks (ticket_id, at, task, action, agent, status, call_id, next_step, evidence, done_at) VALUES (?, UTC_TIMESTAMP(), ?, ?, ?, 'Done', '', '', 'Sample evidence', '2026-12-24 00:00:00')")->execute([$id, $x['part'], $x['action'], $x['agent']]); $S::line($pdo, $id, 'action', 'the system', 'Task added: ' . $x['part']); }   // its playbook's steps so far are done
    $pdo->exec("UPDATE support_tickets SET status = '$status', tier = $tier, due_at = '2027-01-10 00:00:00', assigned = 'Project Manager', resume_status = '" . ($status === 'Escalated' ? $resume : '') . "' WHERE id = $id");
    if ($status === 'Escalated') $S::line($pdo, $id, 'status', 'the Project Manager', 'Escalated: ' . $esc . ' (now tier ' . $S::TIERS[$tier] . ')', $resume, 'Escalated', '', null, '', '{"question":"open","to":"x"}');
    $S::$follow = $was; return $id;
};
$task = function (int $id, string $words, string $agent = 'Support agent', string $st = 'Done', string $action = 'task') use ($pdo, $S) {
    $pdo->prepare("INSERT INTO support_tasks (ticket_id, at, task, action, agent, status, call_id, next_step, evidence, done_at) VALUES (?, UTC_TIMESTAMP(), ?, ?, ?, ?, '', '', ?, ?)")->execute([$id, $words, $action, $agent, $st, $st === 'Done' ? 'Sample evidence' : '', $st === 'Done' ? gmdate('Y-m-d H:i:s') : null]);
    $t = (int) $pdo->lastInsertId(); $S::line($pdo, $id, 'action', 'the system', 'Task added: ' . $words); return $t;
};
$ask = fn (int $id, int $t, string $q, string $to = 'Jason', string $who = 'CEO') => $R::applyActions($pdo, $id, [['type' => 'question', 'task_id' => $t, 'to' => $to, 'question' => $q]], $who, 'agent');
$act = fn (int $id, array $a, string $who = 'Sample staff', string $src = 'page') => $R::applyActions($pdo, $id, [$a], $who, $src)[0];
$rule = function (int $id, string $text, $brief = null) use ($act, $as) { $as('founder'); $r = $act($id, ['type' => 'ruling', 'mine' => 1, 'text' => $text] + ($brief === null ? [] : ['brief' => $brief]), 'Jason'); $as('staff'); return $r; };
$tk = fn (int $id) => $S::ticket($pdo, $id); $k = fn (int $t) => $R::task($pdo, $t);
$is = fn (int $id) => $tk($id)['status'] . ($tk($id)['pending_kind'] !== '' ? ' · ' . $tk($id)['pending_kind'] : '');
$lines = fn (int $id, string $like = '%') => $pdo->query("SELECT * FROM support_thread WHERE ticket_id = $id AND body LIKE " . $pdo->quote($like) . ' ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
$count = fn (string $sql) => (int) $pdo->query($sql)->fetchColumn();
$ANS = 'Answer the escalation: read the ticket\'s open question and its thread, decide it within your authority (Tier IV: decided here, never sent to Jason), record the answer, and the work goes on.';
$ANS5 = 'Answer the escalation: read the ticket\'s open question and its thread, decide it within your authority (Tier V: a Founder ruling, sent to Jason as a Decision Brief)';
$Q = 'Decision (nothing changes on the site yet): approve the draft as the Done-when asks? Yes closes the ticket; or name what to change.';
/** Ticket 5's shape: Escalated at Tier IV by the clock, two briefs asking Jason. [ticket, first brief, the answer task's brief] */
$five = function (int $tier = 4) use ($mk, $task, $ask, $ANS, $Q, $S) { $S::$follow = false; $id = $mk('Escalated', $tier, 'which draft'); $task($id, 'Draft it'); $a = $task($id, 'Decision Brief to Jason: approve the draft', 'CEO', 'Running', 'decide'); $b = $task($id, $ANS, 'CEO', 'Running', 'decide'); $ask($id, $a, $Q); $S::$follow = true; $ask($id, $b, 'Decision (nothing changes on the site yet): approve the second draft?', 'Jason (via the CEO, Decision Brief, Tier 5)'); return [$id, $a, $b]; };
$packetOf = fn (int $t) => implode("\n", $R::packet($pdo, $k($t))['ticket']['rulings']);
date_default_timezone_set(getenv('FR_TZ') ?: 'America/Phoenix');   // live's zone (move 22162)
$mine = fn (int $id, array $a) => $act($id, ['type' => 'ruling', 'mine' => 1] + $a, 'Jason');
$asJ = function (callable $f) use ($as) { $as('founder'); try { return $f(); } finally { $as('staff'); } };
/** Why it was refused ('' when it wasn't): a thrown reason, or the one applier's refused line with its prefix taken off. */
$try = function (callable $f) { try { $r = $f(); return is_array($r) && isset($r['ok']) && !$r['ok'] ? (string) preg_replace('/^Refused \([^)]*\): [a-z_]+: /', '', (string) $r['line']) : ''; } catch (Throwable $x) { return $x->getMessage(); } };
$undoOf = fn (int $line) => json_decode((string) $pdo->query("SELECT undo_data FROM support_thread WHERE id = $line")->fetchColumn(), true) ?: [];
$revs = fn (int $id, string $st = '') => $count("SELECT COUNT(*) FROM support_tasks WHERE ticket_id = $id AND task LIKE 'Revise the Decision Brief%'" . ($st !== '' ? " AND status = '$st'" : " AND status <> 'Withdrawn'"));
$revId = fn (int $id) => (int) $pdo->query("SELECT MAX(id) FROM support_tasks WHERE ticket_id = $id AND task LIKE 'Revise the Decision Brief%'")->fetchColumn();
$nLines = fn (int $id) => $count("SELECT COUNT(*) FROM support_thread WHERE ticket_id = $id");
/** A Tier IV ticket waiting on one CEO brief. [ticket, brief task] */
$brief = function () use ($mk, $task, $ask, $Q, $S, $pdo) { $S::$follow = false; $id = $mk('Escalated', 4, 'which draft'); $a = $task($id, 'Decision Brief to Jason: approve the draft', 'CEO', 'Running', 'decide'); $S::$follow = true; $ask($id, $a, $Q); $S::derive($pdo, $id); return [$id, $a]; };
/** A Tier V ticket whose question waits for Jason. */
$tier5 = function () use ($mk, $task, $ANS5, $S, $pdo) { $S::$follow = false; $id = $mk('Escalated', 5, 'may a business post photos of its customers?'); $task($id, $ANS5, 'CEO', 'Done', 'decide'); $S::$follow = true; $S::derive($pdo, $id); return $id; };
$waits = fn (int $id) => $is($id) === 'Pending · ' . $S::FOUNDER_KIND;
/** A CEO brief still asks him: its task No-go with his question, and it is among what he can answer. */
$asks = fn (int $id, int $a) => $k($a)['status'] === 'No-go' && (bool) array_filter($R::founderAsks($pdo, $tk($id)), fn ($x) => $x['id'] === $a && !$x['had']);

try {
    // 1. Review, Decide, Approve on a CEO brief
    $fresh(); [$id, $a] = $brief(); $ok('1. the brief asks Jason', $asks($id, $a), $is($id));
    $line = (int) ($R::founderAsks($pdo, $tk($id))[0]['line'] ?? 0); $ok('1. his question has its line', $line > 0);
    $before = $nLines($id); $pk = $packetOf($a);
    $asJ(function () use ($S, $pdo, $id, $line) { $S::markBrief($pdo, $id, $line, 'review', 900001); $S::markBrief($pdo, $id, $line, 'decide', 900001); $S::markBrief($pdo, $id, $line, 'review', 900001); });
    $m = $S::briefMarks($pdo, $id, 900001);
    $ok('1. Review and Decide are marked for his login', isset($m[$line]['review'], $m[$line]['decide']), $m);
    $ok('1. a mark makes no thread line', $nLines($id) === $before, [$before, $nLines($id)]);
    $ok('1. a mark is in no packet and approves nothing', $packetOf($a) === $pk && $asks($id, $a), [$is($id), $k($a)['status']]);
    $ok('1. no other login sees his marks', $S::briefMarks($pdo, $id, 7) === []);
    $as('staff'); $ok('1. a mark from another login is refused, with why', $try(fn () => $S::markBrief($pdo, $id, $line, 'review', 7)) !== '');
    $ok('1. a step that isn\'t Review or Decide is refused', $asJ(fn () => $try(fn () => $S::markBrief($pdo, $id, $line, 'done', 900001))) !== '');
    $r = $asJ(fn () => $mine($id, ['choice' => 'approve', 'text' => '']));
    $ok('1. Approve needs no typing', $r['ok'] === true, $r);
    $ok('1. the server writes Approve and quotes what it approves', strpos($r['line'], 'Approve, as asked: "') !== false, $r['line']);
    $u = $undoOf((int) $r['line_id']); $ok('1. the line keeps the choice he pressed', ($u['choice'] ?? '') === 'approve' && ($u['own'] ?? false) === true, $u);
    $ok('1. the brief\'s task runs with his answer', in_array($a, $sent, true) || in_array($k($a)['status'], ['Queued', 'Running'], true), [$k($a)['status'], $sent]);
    $ok('1. the ticket no longer waits for him', !$asks($id, $a), $is($id));
    $ok('1. Approve makes no CEO task', $revs($id) === 0);

    // 2. Change something on a CEO brief: the brief's own task, re-queued; failures
    $fresh(); [$id, $a] = $brief();
    $ok('2. no choice he can press other than the two', $asJ(fn () => $try(fn () => $mine($id, ['choice' => 'maybe', 'text' => 'x']))) !== '' && strpos($asJ(fn () => $try(fn () => $mine($id, ['choice' => 'maybe', 'text' => 'x']))), 'Choose Approve or Change something') !== false);
    $ok('2. Change with no words is refused, nothing recorded', strpos($asJ(fn () => $try(fn () => $mine($id, ['choice' => 'change', 'text' => '  ']))), 'Write what to change first') !== false && $asks($id, $a));
    $ok('2. words over 1,500 characters are refused', strpos($asJ(fn () => $try(fn () => $mine($id, ['choice' => 'change', 'text' => str_repeat('a', 1501)]))), 'over 1,500') !== false && $asks($id, $a));
    $r = $asJ(fn () => $mine($id, ['choice' => 'change', 'text' => 'Name the owner of each step.']));
    $ok('2. Change on a brief is recorded with his words as typed', $r['ok'] && strpos($r['line'], 'Change something: Name the owner of each step.') !== false, $r['line'] ?? $r);
    $ok('2. on a brief the one CEO task is the brief\'s own, re-queued: none is added', $revs($id) === 0 && in_array($k($a)['status'], ['Queued', 'Running'], true), [$revs($id), $k($a)['status']]);
    $ok('2. an answer from before this release (no choice) still counts', (function () use ($fresh, $brief, $asJ, $mine, $k) { $fresh(); [$id, $a] = $brief(); $r = $asJ(fn () => $mine($id, ['text' => 'Yes, ship it.'])); return $r['ok'] && in_array($k($a)['status'], ['Queued', 'Running'], true); })());

    // 3. Change something on a Tier V question: exactly one CEO task; its revised brief waits on him again
    $fresh(); $id = $tier5(); $ok('3. the Tier V question waits for Jason', $waits($id), $is($id));
    $r = $asJ(fn () => $mine($id, ['choice' => 'change', 'text' => 'Only with each customer\'s written consent.']));
    $ok('3. his change is recorded', $r['ok'], $r);
    $ok('3. exactly one CEO task', $revs($id) === 1, $revs($id));
    $t = $revId($id); $kt = $k($t);
    $ok('3. the task is the CEO\'s and names his line', $S::isCeo((string) $kt['agent']) && strpos((string) $kt['task'], 'thread line #' . (int) $r['line_id']) !== false, $kt);
    $ok('3. the ruling keeps the task\'s id', (int) ($undoOf((int) $r['line_id'])['change_task'] ?? 0) === $t);
    $ok('3. the same line applied twice makes none more', $R::founderChangeTask($pdo, $id, (int) $r['line_id'], (int) $undoOf((int) $r['line_id'])['asked'], 'change') === $t && $revs($id) === 1, $revs($id));
    $ok('3. the CEO reads his words under the server\'s mark', strpos($packetOf($t), '[Jason\'s own answer') !== false && strpos($packetOf($t), 'written consent') !== false, mb_substr($packetOf($t), 0, 200));
    $ok('3. his answer says what happens next', strpos((string) ($r['say'] ?? ''), 'comes back to you as a new question') !== false, $r['say'] ?? '');
    $pdo->exec("UPDATE support_tasks SET status = 'Running', call_id = 'c-1' WHERE id = $t");
    $ask($id, $t, 'Decision (nothing changes on the site yet): approve the revised brief, with written consent?');
    $ok('3. the revised brief waits on him again, never approved', $waits($id), $is($id));
    $q = array_values(array_filter($R::founderAsks($pdo, $tk($id)), fn ($x) => $x['id'] === $t));
    $ok('3. it is a new question, not yet answered', count($q) === 1 && $q[0]['had'] === false, $R::founderAsks($pdo, $tk($id)));

    // 4. Change my answer: an unstarted change task is withdrawn by code; a started one stays and is named
    $fresh(); $id = $tier5();
    $r1 = $asJ(fn () => $mine($id, ['choice' => 'change', 'text' => 'First thought.'])); $t1 = $revId($id);
    $pdo->exec("UPDATE support_tasks SET status = 'Queued', call_id = '' WHERE id = $t1");   // its turn hasn't come
    $ok('4. he may answer again before the work starts', (bool) array_filter($R::founderAsks($pdo, $tk($id)), fn ($x) => $x['asked'] > 0 && $x['had']), $R::founderAsks($pdo, $tk($id)));
    $r2 = $asJ(fn () => $mine($id, ['choice' => 'change', 'text' => 'Second thought.'])); $t2 = $revId($id);
    $ok('4. the newer answer is recorded', $r2['ok'] ?? false, $r2);
    $ok('4. the earlier change task is withdrawn, with why', $k($t1)['status'] === 'Withdrawn' && (bool) $lines($id, '%Jason changed his answer%'), $k($t1)['status']);
    $ok('4. still exactly one CEO task at work', $t2 !== $t1 && $revs($id) === 1, $revs($id));
    $pdo->exec("UPDATE support_tasks SET status = 'Running', call_id = 'c-" . gmdate('ymdHis', time() + 60) . "' WHERE id = $t2");   // started with the second answer
    $r3 = $asJ(fn () => $mine($id, ['choice' => 'approve']));
    $ok('4. after the work started, a newer answer is recorded and names the task already started', ($r3['ok'] ?? false) && $k($t2)['status'] === 'Running' && (bool) $lines($id, '%already started with the earlier answer: task #' . $t2 . '%'), [$k($t2)['status'], array_column($lines($id, 'Jason answered%'), 'body')]);
    $ok('4. Approve after a change adds no CEO task', $revs($id) === 1, $revs($id));
    $fresh(); [$id, $a] = $brief(); $asJ(fn () => $mine($id, ['choice' => 'approve'])); $pdo->exec("UPDATE support_tasks SET status = 'Running', call_id = 'c-9' WHERE id = $a");
    $ok('4. on a brief whose task has started, a newer answer is refused with why', strpos($asJ(fn () => $try(fn () => $mine($id, ['choice' => 'change', 'text' => 'More.', 'brief' => (string) $a]))), 'already started') !== false);

    // 5. No other login's answer approves; who may withdraw a question asked of him
    foreach (['staff' => 'a staff login', 'executive' => 'an Executive login'] as $lv => $nm) {
        $fresh(); [$id, $a] = $brief(); $as($lv);
        $r = $try(fn () => $act($id, ['type' => 'ruling', 'mine' => 1, 'choice' => 'approve', 'text' => 'Approve.', 'by' => 'Jason', 'said_at' => '2026-12-25 10:00'], 'Sample staff'));
        $as('staff');
        $ok("5. $nm's Approve approves nothing", $asks($id, $a) && $revs($id) === 0, [$r, $is($id), $k($a)['status']]);
    }
    $fresh(); [$id, $a] = $brief(); $kb = $k($a);
    // #2583 (PM 23135): on the page only Jason; a staff login (any level) is refused; the CEO and the PM withdraw through their tasks (the agent results below)
    foreach (['staff' => false, 'manager' => false, 'admin' => false, 'founder' => true] as $lv => $may) { $as($lv); $w = $R::mayWithdrawBrief($pdo, $kb); $as('staff'); $ok("5. withdraw his question on the page as $lv: " . ($may ? 'allowed' : 'refused, with why'), $may ? $w === '' : strpos($w, 'Only Jason withdraws a question asked of him') === 0, $w); }
    $res = function (int $id, int $carrier, int $target) use ($R) { try { return $R::applyResult($GLOBALS['pdo'], ['task' => $carrier, 'ticket' => $id, 'outcome' => 'done', 'evidence' => 'checked the brief', 'actions' => [['type' => 'task_withdraw', 'task_id' => $target, 'reason' => 'no longer needed']]], 'Session (sample)'); } catch (Throwable $x) { return 'thrown: ' . $x->getMessage(); } };
    foreach (['Support agent' => false, 'CEO' => true] as $ag => $may) {
        $fresh(); [$id, $a] = $brief(); $c = $task($id, 'Look at the brief', $ag, 'Running'); $res($id, $c, $a);
        $ok("5. an agent's result from a $ag task withdrawing his question: " . ($may ? 'applied' : 'refused, with why'), $may ? $k($a)['status'] === 'Withdrawn' : $k($a)['status'] === 'No-go' && (bool) $lines($id, '%Only the CEO, the Project Manager or Jason withdraws%'), [$k($a)['status'], array_column($lines($id, 'Refused%'), 'body')]);
    }
    $fresh(); [$id, $a] = $brief();
    $other = $task($id, 'Something else', 'Support agent', 'Queued'); $ok('5. any other task is not held by this check', $R::mayWithdrawBrief($pdo, $k($other)) === '');
    $api = (string) file_get_contents($app . '/../website/api/support.php');
    $ok('5. the page\'s door asks the same check before a withdrawal', strpos($api, 'SupportRun::mayWithdrawBrief($pdo, $wk)') !== false && strpos($api, "case 'brief_mark'") !== false);
} catch (Throwable $x) { $ok('the test ran to its end', false, get_class($x) . ': ' . $x->getMessage() . ' at ' . basename($x->getFile()) . ':' . $x->getLine()); }
$pause(null); if ($kept !== null) file_put_contents($pf, $kept);
echo ($fails ? "$fails of $n FAILED" : "all $n passed") . "\n"; exit($fails ? 1 : 0);
