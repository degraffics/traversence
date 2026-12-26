<?php
// #2569 (PM 23160; design #2487 v5 list-escalated-ceo, moves 22388, 22415; ADR 22985 (b)): the CEO's ask line, "N tickets wait for your answer"
// with each ticket's link, in the CEO task's packet (SupportRun::packet), never on the page: the CEO is an agent role with no staff login
// (StaffLogin::ROLES; FounderMail's byCeo; PM 23135, CTO 23136). Real classes on MariaDB; reads the words the CEO's run reads.
//   php support_ceo_viewer.php <site root>/app
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/');
if (!is_file($app . '/admin/support-console.php')) { fwrite(STDERR, "usage: php support_ceo_viewer.php <site root>/app\n"); exit(2); }
require_once __DIR__ . '/../test-db.php';
$dsn = getenv('MYSQL_TEST_DSN') ?: ''; if ($dsn === '') { fwrite(STDERR, "set MYSQL_TEST_DSN\n"); exit(2); }
putenv('TV_TEST=1'); @mkdir($app . '/data', 0777, true);
$pf = $app . '/data/support-paused.json'; $kept = is_file($pf) ? (string) file_get_contents($pf) : null; @unlink($pf);
register_shutdown_function(function () use ($pf, $kept) { if ($kept === null) @unlink($pf); else file_put_contents($pf, $kept); });
require_once $app . '/admin/widgets.php'; require_once $app . '/lib/SupportQueue.php'; require_once $app . '/lib/SupportRun.php'; require_once $app . '/admin/support-console.php'; SupportQueue::$follow = false;
$pdo = new PDO($dsn, getenv('MYSQL_TEST_USER') ?: 'root', getenv('MYSQL_TEST_PASS') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
foreach (['support_tickets_x', 'support_tickets', 'support_ticket_seq', 'support_tasks', 'support_thread', 'support_ticket_links', 'site_release_settings'] as $t) $pdo->exec('DROP TABLE IF EXISTS ' . $t);
SupportQueue::reset();
$fails = 0; $n = 0; $S = 'SupportQueue'; $R = 'SupportRun';
$ok = function (string $name, bool $c, $got = null) use (&$fails, &$n) { $n++; echo ($c ? 'PASS ' : 'FAIL ') . $name . (!$c && $got !== null ? ' — ' . mb_substr(is_string($got) ? $got : json_encode($got, JSON_UNESCAPED_UNICODE), 0, 600) : '') . "\n"; if (!$c) $fails++; };
$mk = function (string $status, int $tier, string $subject, string $vis = 'staff') use ($pdo, $S) {
    $id = $S::open($pdo, ['channel' => 'Staff', 'category' => 'Issue', 'area' => 'backoffice/orders', 'subject' => $subject, 'request' => 'What happened', 'sent_by' => 'T', 'priority' => 2, 'tier' => $tier], 'Tester');
    $pdo->prepare('UPDATE support_tickets SET status = ?, assigned = ?, visibility = ? WHERE id = ?')->execute([$status, 'Project Manager', $vis, $id]);
    return $id;
};
$task = function (int $tid, string $words, string $agent, string $status = 'Queued', string $action = 'task') use ($pdo) {
    $c = $pdo->query('SHOW COLUMNS FROM support_tasks')->fetchAll(PDO::FETCH_COLUMN);
    $v = ['ticket_id' => $tid, 'at' => gmdate('Y-m-d H:i:s'), 'status' => $status, 'call_id' => '', 'task' => $words, 'agent' => $agent, 'action' => $action, 'next_step' => ''];
    foreach ($c as $k) if (!isset($v[$k]) && $k !== 'id') { $t = $pdo->query("SHOW COLUMNS FROM support_tasks LIKE '$k'")->fetch(PDO::FETCH_ASSOC); if ($t['Null'] === 'NO' && $t['Default'] === null) $v[$k] = preg_match('/int/', $t['Type']) ? 0 : (preg_match('/date|time/', $t['Type']) ? gmdate('Y-m-d H:i:s') : ''); }
    $v = array_intersect_key($v, array_flip($c));
    $pdo->prepare('INSERT INTO support_tasks (' . implode(',', array_keys($v)) . ') VALUES (' . implode(',', array_fill(0, count($v), '?')) . ')')->execute(array_values($v)); return (int) $pdo->lastInsertId(); };
$pk = fn (int $taskId) => $R::packet($pdo, $R::task($pdo, $taskId));
// an escalation as the site makes it (SupportQueue::apply 'escalate': its question open, to the role at its tier), then the CEO's answer task
$esc = function (string $subject, string $vis = 'staff') use ($mk, $task, $S, $pdo) { $id = $mk('Evaluating', 3, $subject, $vis); $S::apply($pdo, $id, 'escalate', ['reason' => $subject . '?'], 'the system');
    $k = $pdo->prepare("SELECT id FROM support_tasks WHERE ticket_id = ? AND task LIKE 'Answer the escalation%' AND status IN ('Queued', 'Running')"); $k->execute([$id]); $a = (int) $k->fetchColumn();
    if ($a > 0) $pdo->prepare("UPDATE support_tasks SET agent = 'CEO' WHERE id = ?")->execute([$a]); else $a = $task($id, 'Answer the escalation: ' . $subject . '?', 'CEO');
    return [$id, $a]; };

// ---- 1. the page never has a 'ceo' reader: no login is the CEO --------------------------------------------------------------------------------
$ok('StaffLogin::ROLES has no CEO role (the page can\'t be read as the CEO)', (function () use ($app) { require_once $app . '/lib/StaffLogin.php'; return !array_filter(array_keys(StaffLogin::ROLES), fn ($r) => stripos($r, 'ceo') !== false) && !array_filter(StaffLogin::ROLES, fn ($r) => preg_match('/\bCEO\b|chief executive/i', $r)); })());
$ok('tv_support_viewer() never answers \'ceo\' (no page viewer was added)', preg_match('/return \'ceo\'/', (string) file_get_contents($app . '/admin/support-console.php')) === 0 && tv_support_viewer() !== 'ceo');

// ---- 2. nothing waits for the CEO: the line is true and says so -------------------------------------------------------------------------------
$a = $mk('Evaluating', 3, 'A ticket the CEO works on'); $t1 = $task($a, 'Look at the integration map and say what is missing', 'CEO');
$p = $pk($t1);
$ok('a CEO task\'s packet is whole (ok)', !empty($p['ok']), $p['missing'] ?? null);
$ok('… and carries waiting_for_you', isset($p['waiting_for_you']['line']), array_keys($p));
$ok('nothing waits: "Nothing open to staff waits for your answer." and no tickets', ($p['waiting_for_you']['line'] ?? '') === 'Nothing open to staff waits for your answer.' && ($p['waiting_for_you']['tickets'] ?? null) === [], $p['waiting_for_you'] ?? null);
$w = $S::waitingLines($pdo, 'ceo', ['uid' => 0, 'founder' => false, 'pm' => false, 'names' => [], 'dept' => '', 'level' => '']);
$ok('waitingLines(\'ceo\'): mine, me is "the CEO", no asks', !empty($w['ok']) && $w['mine'] === true && $w['me'] === 'the CEO' && $w['asks'] === [], $w);

// ---- 3. a Tier 3 escalation waits for the CEO's answer --------------------------------------------------------------------------------------------
[$e, $ans] = $esc('May the export include the totals row');
$st = $S::standing($pdo, $S::ticket($pdo, $e), 'ceo');
$ok('standing() as the CEO: "Waiting for you"', $st['kind'] === 'waiting' && $st['who'] === 'the CEO' && strpos($st['line'], 'Waiting for you') === 0, $st);
$p = $pk($t1); $wf = $p['waiting_for_you'] ?? [];
$no = (string) $S::ticket($pdo, $e)['ticket_no'];
$ok('another CEO task\'s packet: "1 ticket open to staff waits for your answer: <no> <title> <link>."', preg_match('~^1 ticket open to staff waits for your answer: ' . preg_quote($no, '~') . ' .+ https://traversence\.com/admin/dashboard/support/' . $e . '#st-wait\.$~u', (string) ($wf['line'] ?? '')) === 1, $wf);
$ok('… its ticket carries its no, title, line and link', count($wf['tickets'] ?? []) === 1 && $wf['tickets'][0]['id'] === $e && $wf['tickets'][0]['no'] === $no && $wf['tickets'][0]['title'] !== '' && strpos($wf['tickets'][0]['line'], 'Waiting for you') === 0 && $wf['tickets'][0]['link'] === $R::ticketLink($e) && $wf['tickets'][0]['this'] === false, $wf);
$p2 = $pk($ans); $wf2 = $p2['waiting_for_you'] ?? [];
$ok('the answer task\'s own packet names its own ticket "(this one)"', !empty($wf2['tickets'][0]['this']) && strpos((string) $wf2['line'], '(this one)') !== false, $wf2);

// ---- 4. two, most urgent first; a private ticket is never named or counted ---------------------------------------------------------------------
[$e2] = $esc('Which partner page goes first'); [$px] = $esc('A private matter of a person', 'restricted');
$full = new ReflectionMethod($S, 'standingFull'); $full->setAccessible(true); $sp = $full->invoke(null, $pdo, $S::ticket($pdo, $px), 'ceo');
$ok('the private escalation does wait for the CEO when read in full (so leaving it out is the rule, not an accident)', $sp['kind'] === 'waiting' && $sp['who'] === 'the CEO', $sp);
$wf = $pk($t1)['waiting_for_you'] ?? [];
$ok('two open to staff: "2 tickets open to staff wait for your answer:"', strpos((string) ($wf['line'] ?? ''), '2 tickets open to staff wait for your answer: ') === 0 && count($wf['tickets'] ?? []) === 2, $wf);
$ok('the private ticket is neither named nor counted', !in_array($px, array_column($wf['tickets'] ?? [], 'id'), true) && strpos((string) ($wf['line'] ?? ''), 'private matter') === false && strpos((string) ($wf['line'] ?? ''), (string) $S::ticket($pdo, $px)['ticket_no']) === false, $wf);

// ---- 5. only the CEO's tasks carry it; the page's readers are as they were ----------------------------------------------------------------------
$o = $task($a, 'Draft the reply to the requester', 'Support agent');
$ok('another role\'s task: no waiting_for_you in its packet', !array_key_exists('waiting_for_you', $pk($o)));
$h = tv_support_status_list($pdo, '');
$ok('staff on the page: no ask line (unchanged)', strpos($h, 'class="sq-ask') === false);
$h = tv_support_status_list($pdo, 'pm');
$ok('the PM on the page: still "Nothing waits for your answer." (the CEO\'s asks aren\'t the PM\'s)', preg_match('~<p class="sq-ask ok"[^>]*>.*?Nothing waits for your answer\.~s', $h) === 1);

// ---- 6. a failed read says so, never a count -------------------------------------------------------------------------------------------------------
$pdo->exec('RENAME TABLE support_tasks TO support_tasks_off');
try { $w = $S::waitingLines($pdo, 'ceo', ['uid' => 0]); } catch (Throwable $x) { $w = ['ok' => 'threw']; }
$pdo->exec('RENAME TABLE support_tasks_off TO support_tasks');
$ok('waitingLines fails to ok:false (never throws) when it can\'t read', ($w['ok'] ?? null) === false, $w);
$src = (string) file_get_contents($app . '/lib/SupportRun.php');
$ok('the packet\'s failed read says so and gives the list\'s link, never a count', strpos($src, "What waits for your answer couldn\\'t be read just now, so no count is given rather than a wrong one. The support list has it: https://traversence.com/admin/dashboard/support") !== false);

echo ($fails ? "$fails OF $n FAILED" : "ALL $n PASSED (support_ceo_viewer-test passes)") . "\n";
exit($fails ? 1 : 0);
