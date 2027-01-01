<?php
// #2527 r3b: the ticket page as drawn (#2487 v5: t6-running, t5-thread, t5-thread-system, t2-long; audit B2, B9, C3, C4, F4). Real classes on MariaDB.
// The title is the heading (and the tab, masked when private); Details in the drawn order with Who can see it and no Status or Priority row;
// the tasks' heading count is the line's; Done and Withdrawn fold and say what they hold; system steps wait behind "System steps too"; each thread
// line has its raw record. ticket.mjs and ticket_true.mjs check the same pages in Chromium at 1280 and 390.
//   php ticket_layout.php <site root copy>/app <site root copy>/website
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); if (!is_file($app . '/admin/support-ticket-console.php')) { fwrite(STDERR, "usage: php ticket_layout.php <site root copy>/app\n"); exit(2); }
require_once __DIR__ . '/../test-db.php';
$dsn = getenv('MYSQL_TEST_DSN') ?: ''; if ($dsn === '') { fwrite(STDERR, "set MYSQL_TEST_DSN\n"); exit(2); }
putenv('TV_TEST=1');
require_once $app . '/admin/widgets.php'; require_once $app . '/lib/SupportQueue.php'; require_once $app . '/lib/SupportRun.php'; require_once $app . '/admin/support-ticket-console.php'; require_once $app . '/admin/Access.php'; require_once $app . '/lib/SupportIntake.php'; SupportQueue::$follow = false;
$pdo = new PDO($dsn, getenv('MYSQL_TEST_USER') ?: 'root', getenv('MYSQL_TEST_PASS') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
foreach (['support_tickets', 'support_ticket_seq', 'support_tasks', 'support_thread', 'support_ticket_links'] as $x) $pdo->exec('DROP TABLE IF EXISTS ' . $x);
SupportQueue::reset();
$fails = 0; $n = 0;
$ok = function (string $name, bool $c, $got = null) use (&$fails, &$n) { $n++; echo ($c ? 'PASS ' : 'FAIL ') . $name . (!$c && $got !== null ? ' — ' . mb_substr(json_encode($got, JSON_UNESCAPED_UNICODE), 0, 300) : '') . "\n"; if (!$c) $fails++; };
$S = 'SupportQueue';
$part = fn (string $h, string $id) => explode('</details>', explode('id="' . $id . '"', $h)[1] ?? '')[0];

// ---- system steps (B2) --------------------------------------------------------------------------------------------------------------------
$sys = fn (string $kind, string $body, string $agent) => tv_support_thread_sys(['kind' => $kind, 'body' => $body, 'agent' => $agent]);
$ok('a system step: a task added (by anyone), or queued or picked up by the system or Code', $sys('action', 'Task added: Build r4', 'Code') && $sys('action', 'Task added: Reply', 'Support agent') && $sys('action', 'Queued for its turn', 'the system') && $sys('action', 'Picked up by the queue', 'Code'));
$ok('never a system step: status changes, replies, notes, results, stops, decisions and escalations, whoever wrote them', !$sys('status', 'Task added', 'the system') && !$sys('reply', 'Replied', 'Support') && !$sys('note', 'Kept a note', 'Support') && !$sys('action', 'Task done: Verify each Done-when item', 'Verifier')
    && !$sys('action', 'No-go: no runner for Verifier', 'the system') && !$sys('action', 'Escalated to the CEO', 'the system') && !$sys('action', 'Queued for its turn', 'Project Manager'));

// ---- a running ticket, as t6-running -------------------------------------------------------------------------------------------------------
$id = $S::open($pdo, ['channel' => 'Agent', 'category' => 'Request', 'area' => 'backoffice/orders', 'subject' => 'Releases with a migration are never marked live. ReleaseWatch::markDelivery returns early.', 'request' => 'Why: markDelivery returns early.', 'sent_by' => 'Senior CEO', 'priority' => 1, 'tier' => 4], 'Code');
$t1 = $S::addTask($pdo, $id, 'Plan the fix', 'plan', 'Project Manager', 'Code'); $S::taskDone($pdo, $t1, 'Plan done', 'Project Manager');
$t2 = $S::addTask($pdo, $id, 'Build the fix in one release, and make its test pass', 'build', 'Builder', 'Code');
$t3 = $S::addTask($pdo, $id, 'An earlier hand-off', 'plan', 'Project Manager', 'Code');
$pdo->prepare("UPDATE support_tasks SET status = 'Withdrawn' WHERE id = ?")->execute([$t3]);
$pdo->prepare("UPDATE support_tasks SET status = 'Running' WHERE id = ?")->execute([$t2]);
$pdo->exec("DELETE FROM support_tasks WHERE action = 'decide' AND task LIKE 'Decide the stopped task #%'");   // sm-stopped-question-runner: the tasks above stop here only because no runner is set in this test; their decide tasks' rows are not what it draws
$t = $S::ticket($pdo, $id); $h = tv_support_ticket_page($pdo, $t); $one = $S::standing($pdo, $t, '');
$ok('C4: the heading is the short title, the first sentence, in sentence case; the Subject stays the record', strpos($h, '<h1 id="st-h1">Releases with a migration are never marked live</h1>') !== false && strpos($h, 'ReleaseWatch::markDelivery returns early') !== false);
$ok('C4: the phone shows the same title above the number (#2563: with its pencil and the title\'s form between)', preg_match('~<div class="st-mtt" role="heading" aria-level="1">Releases with a migration are never marked live</div>(<button [^>]*data-st="ttledit"[^>]*>.*?</button></div><div class="st-rf st-ttf"[^>]*>.*?</div></div>)?<div class="st-mh">~s', $h) === 1);
$sum = explode('</table>', explode('id="st-sum"', $h)[1] ?? '')[0];
preg_match_all('~<tr><th>([^<]+)</th>~', $sum, $m);
$ok('Details in the drawn order; Status and Priority show once, by the actions (C3); no Who can see it row of its own (it is 1b\'s, #2543; ADR 22938 (a))', $m[1] === ['Ticket #', 'Sent by', 'Channel', 'Category', 'Area', 'Assigned', 'Date', 'Due', 'Tier', 'Done-when'], $m[1]);
$ok('Date carries its time (R27)', preg_match('~<th>Date</th><td><time [^>]*>\d+/\d+/\d\d \d+:\d\d [AP]M</time>~', $sum) === 1);
$ok('the tasks heading counts as the line does: "1 of 2 done, 1 running" (a withdrawn task leaves both numbers, B9)', $one['tasks'] === [2, 1] && strpos($h, 'id="st-tcount">1 of 2 done, 1 running</span>') !== false, $one['tasks']);
$main = explode('<details class="grp"', explode('id="st-tasks"', $h)[1])[0];
$ok('the open task is a row: its words, "#id · started", Who is its agent, the Running chip', substr_count($main, 'class="trow"') === 1 && strpos($main, '<span class="tw">Build the fix in one release, and make its test pass</span><span class="tu">#' . $t2 . ' · started <time') !== false && strpos($main, '<td class="ag">Builder</td>') !== false && strpos($main, 'Running</span></td>') !== false);
$ok('Done and Withdrawn fold, closed, each saying what it holds (F4)', strpos($h, '<details class="grp" id="st-tdone"><summary>Done<span class="sp"></span><span class="cnt2">1 task</span>') !== false && strpos($h, '<details class="grp" id="st-twd"><summary>Withdrawn<span class="sp"></span><span class="cnt2">1 set aside, not counted</span>') !== false
    && strpos($part($h, 'st-tdone'), 'Plan the fix') !== false && strpos($part($h, 'st-twd'), 'An earlier hand-off') !== false);
$ok('Release & QA 23006 (1): no dead $left closure; the Done fold counts as taskCounts (a resolver kept, not counted)', strpos((string) file_get_contents($app . '/admin/support-ticket-console.php'), '$left = fn') === false);
$ok('Release & QA 23006 (2), PM condition 4: the Status select has no width cap and its row wraps (whole at 1280)', strpos($h, '.st-dd.stat select,.st-dd.stat select[disabled]{max-width:none;') !== false && preg_match('/\.st-top\{display:flex;[^}]*flex-wrap:wrap/', $h) === 1);
$ok('the wheel on the Running chip only while a call is live (ADR C): none here', strpos($main, 'aria-label="Running now"') === ($one['running'] ? strpos($main, 'aria-label="Running now"') : false));
$th = $part($h, 'st-thread'); $lines = $S::thread($pdo, $id); $nsys = count(array_filter($lines, 'tv_support_thread_sys'));
$ok('the thread is "What has happened", When, What, Who, with its line and the switch', strpos($th, '>What has happened<') !== false && strpos($th, '<th>When</th><th>What</th><th class="ag">Who</th>') !== false && strpos($th, 'Decisions, replies, results and status changes, newest first') !== false && strpos($th, 'data-st="sys">System steps too <span class="cnt2">(' . $nsys . ')</span>') !== false && $nsys > 0);
$ok('each system step is marked and hidden until the switch is on; the others are not', substr_count($th, '<tr class="hrow sys x3 x1"') === $nsys && substr_count($th, '<tr class="hrow') === count($lines));
$ok('each line has its ▾ and its raw record: its number, kind, who and its moment as a <time> in its zone (R27)', substr_count($th, 'aria-label="The full record of this line"') === count($lines) && preg_match_all('~<p class="raw">Line \d+ · [a-z_]+ · [^·<]+ · <time datetime="\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ" data-tv-time~', $th) === count($lines) && preg_match('~\d\d:\d\d:\d\dZ~', strip_tags($th)) === 0);

// ---- a private ticket (ADR 22938 (c)): the raw fold and the title only by the access rule, with the real access() ------------------------------
$as = function (?array $w) { foreach (['loaded' => true, 'staff' => $w] as $k => $v) { $p = new ReflectionProperty('Access', $k); $p->setAccessible(true); $p->setValue(null, $v); } };
$X = $S::open($pdo, ['channel' => 'Customer', 'category' => 'Account', 'area' => 'dashboard/support', 'subject' => 'SECRET-T title words. More.', 'request' => 'SECRET-REQ', 'sent_by' => 'Sample', 'priority' => 3], 'Code');
$S::addTask($pdo, $X, 'SECRET-TASK', 'task', 'Support agent', 'Code');
$tx = $S::ticket($pdo, $X);
$as(['user_id' => 602, 'status' => 'active', 'level' => 'executive', 'department' => 'con', 'role' => 'Content editor', 'title' => '', 'name' => 'Sample outside', 'email' => '']);
$acc = $S::access($pdo, $tx); $hx = tv_support_ticket_page($pdo, $tx);
$ok('a private ticket, read by staff outside it: access() is not full, and the page has no raw fold, no title heading, no system-steps switch and none of its words', (string) $tx['visibility'] !== 'staff' && $acc !== 'full' && strpos($hx, 'class="raw"') === false && strpos($hx, 'id="st-h1"') === false && strpos($hx, 'data-st="sys"') === false && strpos($hx, 'SECRET') === false, [$tx['visibility'], $acc]);
$as(['user_id' => 604, 'status' => 'active', 'level' => 'manager', 'department' => 'ops', 'role' => 'Project Manager', 'title' => '', 'name' => 'Sample PM', 'email' => '']);
$hp = tv_support_ticket_page($pdo, $tx);
$ok('read by the Project Manager (full): the title heading and the raw folds show', $S::access($pdo, $tx) === 'full' && strpos($hp, '<h1 id="st-h1">SECRET-T title words</h1>') !== false && strpos($hp, 'class="raw"') !== false);
$as(null);

// The tab (C4) moves to 3c with the title's pencil: rules_check reads website/admin/support-ticket.php as a public page (ticketed).
$ok('PHP 8.0: no readonly, enum or first-class callable syntax', !preg_match('/\breadonly\b|\benum\s+\w+|\w\(\.\.\.\)/', (string) file_get_contents($app . '/admin/support-ticket-console.php')));
echo "\n$n checks, $fails failed\n"; exit($fails ? 1 : 0);
