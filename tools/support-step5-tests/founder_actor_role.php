<?php
// #2583 (CTO 22786 and 23044, ADR 23045 (a), PM 23049; Release & QA's No-go 23134, PM 23135): who may Withdraw or Ask again a question asked of Jason.
// On the page, only Jason (Access::isFounder): the CEO and the Project Manager are agent roles no staff login can hold (StaffLogin::ROLES), so every
// storable staff role is refused, whatever its title. An agent's withdrawal is judged by the role of the task that carries it: an empty carrier is refused,
// never read from the caller's $who (a session's name). founder_actor_role-test (the Done-when). Real classes on MariaDB, SAMPLE DATA, founder_page.php's set-up.
//   php founder_actor_role.php <site root copy>/app
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/');
if (!is_file($app . '/lib/SupportRun.php')) { fwrite(STDERR, "usage: php founder_actor_role.php <site root copy>/app [<out dir>]\n"); exit(2); }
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
$tk = fn (int $id) => $S::ticket($pdo, $id); $k = fn (int $t) => $R::task($pdo, $t);
$lines = fn (int $id, string $like = '%') => $pdo->query("SELECT * FROM support_thread WHERE ticket_id = $id AND body LIKE " . $pdo->quote($like) . ' ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
$Q = 'Decision (nothing changes on the site yet): approve the draft as the Done-when asks? Yes closes the ticket; or name what to change.';
/** Signed in as this staff row (not the Founder): its role, its title, its status. */
$asStaff = function (string $role, string $title = '', string $status = 'active') { foreach (['loaded' => true, 'staff' => ['id' => 77, 'user_id' => 77, 'status' => $status, 'level' => 'staff', 'department' => 'svc', 'email' => '', 'role' => $role, 'title' => $title]] as $k => $v) { $p = new ReflectionProperty('Access', $k); $p->setAccessible(true); $p->setValue(null, $v); } };
$noStaff = function () { foreach (['loaded' => true, 'staff' => null] as $k => $v) { $p = new ReflectionProperty('Access', $k); $p->setAccessible(true); $p->setValue(null, $v); } };
$carrier = new ReflectionProperty($R, 'carrier'); $carrier->setAccessible(true);
/** A Tier IV ticket at Resolving whose one unfinished task is the CEO's brief to Jason. [ticket, brief task] */
$brief = function () use ($mk, $task, $ask, $Q, $S, $pdo) { $S::$follow = false; $id = $mk('Resolving', 4); $a = $task($id, 'Decision Brief to Jason: approve the draft', 'CEO', 'Running', 'decide'); $S::$follow = true; $ask($id, $a, $Q); $S::derive($pdo, $id); return [$id, $a]; };
$open = fn (int $id, int $a) => (bool) array_filter($S::openBriefs($pdo, $id), fn ($b) => $b['id'] === $a);
$NO = 'Only the CEO, the Project Manager or Jason withdraws a question asked of Jason';
$WHY = 'Only Jason withdraws a question asked of him, or asks it again, on this page; the CEO and the Project Manager do it through their own tasks';

try {
    // ---- 1. founderActorWhy: on the page, Jason only; every role a staff login can hold is refused, whatever its title ---------------------------
    $fresh();
    if (!class_exists('StaffLogin')) require_once $app . '/lib/StaffLogin.php';
    $roles = array_keys(StaffLogin::ROLES) === range(0, count(StaffLogin::ROLES) - 1) ? StaffLogin::ROLES : array_keys(StaffLogin::ROLES);
    $ok('1. the set-up: the roles a staff login can hold (StaffLogin::ROLES) include manager and admin', in_array('manager', $roles, true) && in_array('admin', $roles, true), $roles);
    $ok('1. no storable role is the CEO or the Project Manager (they are agent roles)', !preg_grep('/ceo|chief executive|project manager/i', $roles), $roles);
    $as('founder'); $ok('1. Jason, on his own login, may act', $R::founderActorWhy() === '', $R::founderActorWhy()); $as('staff');
    foreach ($roles as $r) { $asStaff($r); $w = $R::founderActorWhy(); $ok("1. a staff login with role '$r' is refused, with the reason", $w === $WHY, $w); }
    foreach ([['manager', 'Project Manager'], ['admin', 'CEO'], ['general', 'Chief Executive Officer']] as [$r, $ti]) { $asStaff($r, $ti); $w = $R::founderActorWhy(); $ok("1. role '$r' with the title '$ti' is refused: a title never counts", $w === $WHY, $w); }
    $noStaff(); $ok('1. no staff login is refused', $R::founderActorWhy() === $WHY); $as('staff');

    // ---- 2. the page's Withdraw door (mayWithdrawBrief, source page) reads the same -----------------------------------------------------------------
    [$id, $a] = $brief(); $t = $k($a);
    $ok('2. the set-up: the CEO\'s brief waits on Jason', $open($id, $a), $S::openBriefs($pdo, $id));
    $asStaff('manager', 'Project Manager'); $w = $R::mayWithdrawBrief($pdo, $t); $ok('2. page: a staff manager titled Project Manager may not withdraw, with the reason', $w === $WHY, $w);
    $asStaff('admin'); $w = $R::mayWithdrawBrief($pdo, $t); $ok('2. page: a staff admin may not withdraw', $w === $WHY, $w);
    $as('founder'); $ok('2. page: Jason may withdraw', $R::mayWithdrawBrief($pdo, $t) === ''); $as('staff');
    $api = (string) file_get_contents(dirname($app) . '/website/api/support.php');
    $ok('2. the api\'s door asks mayWithdrawBrief before a withdrawal, and founderActorWhy before an Ask again', strpos($api, 'SupportRun::mayWithdrawBrief($pdo, $wk)) !== \'\') Response::error') !== false && strpos($api, 'SupportRun::founderActorWhy()) !== \'\') Response::error') !== false);
    $con = (string) file_get_contents($app . '/admin/support-ticket-console.php'); $faq = (string) file_get_contents($app . '/ui/faq/180-work-queue/0130-support-ticket-jasons-answer.md');
    $ok('2. the words say so: the page and the FAQ name Jason on the page, the CEO and the PM through their tasks', strpos($con, 'Only Jason asks a question again or withdraws it here; the CEO and the Project Manager do it through their own tasks.') !== false && strpos($faq, 'On the ticket\'s page, only Jason can withdraw') !== false && strpos($con . $faq, 'Only the CEO, the Project Manager and Jason') === false);

    // ---- 3. an agent's withdrawal: the carrier decides; empty fails closed, never the caller's $who ---------------------------------------------
    $carrier->setValue(null, ''); $w = $R::mayWithdrawBrief($pdo, $t, 'agent', 'CEO');
    $ok('3. agent: an empty carrier is refused, though $who says CEO', $w === $NO, $w);
    $w = $R::mayWithdrawBrief($pdo, $t, 'agent', 'Project Manager'); $ok('3. agent: an empty carrier is refused, though $who says Project Manager', $w === $NO, $w);
    $carrier->setValue(null, 'Support agent'); $w = $R::mayWithdrawBrief($pdo, $t, 'agent', 'CEO'); $ok('3. agent: a Support agent carrier is refused, whatever $who says', $w === $NO, $w);
    $carrier->setValue(null, 'CEO'); $ok('3. agent: the CEO carrier may withdraw', $R::mayWithdrawBrief($pdo, $t, 'agent', '') === '');
    $carrier->setValue(null, 'Project Manager'); $ok('3. agent: the PM carrier may withdraw', $R::mayWithdrawBrief($pdo, $t, 'agent', 'Sample session') === '');
    $carrier->setValue(null, '');
    $r = $act($id, ['type' => 'task_withdraw', 'task_id' => $a, 'reason' => 'Sample: no carrier'], 'CEO', 'agent');
    $ok('3. an agent-source withdrawal outside a result (no carrier), named CEO, is refused; the brief still waits', !$r['ok'] && $open($id, $a) && $k($a)['status'] !== 'Withdrawn', $r);
    $ok('3. its refusal is on the thread with the reason', (bool) $lines($id, 'Refused (agent, CEO): task_withdraw%' . $NO . '%'), $lines($id, 'Refused%'));

    // ---- 4. the CEO's own task withdraws it, through applyResult (the carrier is its row's agent) --------------------------------------------------
    $c = $task($id, 'Withdraw the brief: asked twice', 'CEO', 'Running', 'task');
    $res = $R::applyResult($pdo, ['task' => $c, 'outcome' => 'done', 'evidence' => 'Sample: the brief was asked twice', 'actions' => [['type' => 'task_withdraw', 'task_id' => $a, 'reason' => 'Sample: asked twice']]], 'Sample CEO session', 'agent');
    $ok('4. a CEO task\'s result withdraws the question (the carrier is its row\'s agent)', $k($a)['status'] === 'Withdrawn', [$res, $k($a)['status']]);
} catch (Throwable $x) { $ok('ran without an error', false, $x->getMessage() . ' @ ' . $x->getFile() . ':' . $x->getLine()); }
finally { if ($kept === null) @unlink($pf); else file_put_contents($pf, $kept); }
echo "\n" . ($n - $fails) . " passed, $fails failed\n"; exit($fails ? 1 : 0);
