<?php
// #2263, the ticket reads true (the Senior CEO's ruling of 2026-12-24, move 20666, on Jason's words "Why do you make me the thing the system relies on,
// unless you are using me here because it's tier 5."): the support ticket page (app/admin/support-ticket-console.php) shows its current Done-when, not the
// words the request came in with; finished hand-off leftovers (withdrawn tasks, answered escalations) fold away; an Escalated ticket names the role it
// waits on at its tier, and Jason only at Tier V. Real classes on MariaDB; writes the pages to <out dir> for ticket_true.mjs.
//   MYSQL_TEST_DSN=… php ticket_true.php <site root>/app [<out dir>]
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); $out = rtrim($argv[2] ?? '', '/') ?: sys_get_temp_dir() . '/tt-' . bin2hex(random_bytes(3));
if (!is_file($app . '/admin/support-ticket-console.php')) { fwrite(STDERR, "usage: php ticket_true.php <site root>/app [<out dir>]\n"); exit(2); }
require_once __DIR__ . '/../test-db.php';   // #2383 item 2: the test database from tools/test-db.json when the environment names none
$dsn = getenv('MYSQL_TEST_DSN') ?: ''; if ($dsn === '') { fwrite(STDERR, "set MYSQL_TEST_DSN\n"); exit(2); }
putenv('TV_TEST=1'); @mkdir($out, 0777, true);
require_once $app . '/admin/widgets.php'; require_once $app . '/admin/support-ticket-console.php';
$pdo = new PDO($dsn, getenv('MYSQL_TEST_USER') ?: 'root', getenv('MYSQL_TEST_PASS') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
foreach (['support_tickets', 'support_ticket_seq', 'support_tasks', 'support_thread', 'support_ticket_links'] as $t) $pdo->exec('DROP TABLE IF EXISTS ' . $t);
SupportQueue::reset(); SupportQueue::$follow = false;
$fails = 0; $n = 0;
$ok = function (string $name, bool $c, $got = null) use (&$fails, &$n) { $n++; echo ($c ? 'PASS ' : 'FAIL ') . $name . (!$c && $got !== null ? ' — ' . mb_substr(json_encode($got, JSON_UNESCAPED_UNICODE), 0, 300) : '') . "\n"; if (!$c) $fails++; };
$S = 'SupportQueue';
$shell = fn (string $body) => '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><style>body{margin:0;font:15px/1.4 Inter,system-ui,sans-serif;background:#E4DCC5;color:#2A1D14}.tv-bleed{margin:0}.wrap{max-width:1240px;margin:0 auto;padding:12px 16px 90px}@media(max-width:767px){.wrap{padding:6px 3px 90px}}</style></head><body><div class="wrap">' . $body . '</div></body></html>';
$page = fn (int $id) => tv_support_ticket_page($pdo, $S::ticket($pdo, $id));

// (b) the current Done-when, not the request's first words
$id = $S::open($pdo, ['channel' => 'Agent', 'category' => 'Issue', 'area' => 'local/listings', 'subject' => 'Direct upload r3', 'request' => "Bring the page to the plan.\nDone when: the old words, from the first design", 'sent_by' => 'Session', 'priority' => 2, 'tier' => 1], 'Code');
$pdo->exec("UPDATE support_tickets SET done_when = '1. #du-pre lists 5 items\n2. Upload manually stays asleep for a held file\n3. The linked ticket opens with the reason' WHERE id = $id");
$h = $page($id);
$ok('Done-when: the Request panel lists the current items (from the ticket), numbered, under the request', preg_match('/<div class="st-dwnow" id="st-dwnow"><b>Done-when now<\/b> <span class="ts">\(3 items, from the ticket\)<\/span><ol><li>#du-pre lists 5 items<\/li><li>Upload manually stays asleep for a held file<\/li><li>The linked ticket opens with the reason<\/li><\/ol><\/div>/', $h) === 1, mb_substr($h, (int) strpos($h, 'st-req'), 900));
$ok('Done-when: the request\'s own first "Done when:" words are not shown once a current one replaced them', strpos($h, 'the old words, from the first design') === false && strpos($h, 'Bring the page to the plan.') !== false);
$ok('Done-when: Details still says where it is from', strpos($h, '3 items · from the ticket') !== false);
$id2 = $S::open($pdo, ['channel' => 'Agent', 'category' => 'Issue', 'area' => 'local/listings', 'subject' => 'Only the request', 'request' => "Fix it.\nDone when: the page answers", 'sent_by' => 'Session', 'priority' => 2, 'tier' => 1], 'Code');
$h2 = $page($id2);
$ok('Done-when: with nothing replacing them, the request\'s words stand and are listed as the current one', strpos($h2, 'Done when: the page answers') !== false && strpos($h2, '(1 item, from the request)') !== false);

// (c) finished hand-offs fold away
$tq = $S::addTask($pdo, $id, 'Build r4', 'build', 'Builder', 'Code');
$tw = $S::addTask($pdo, $id, 'Plan the fix (an earlier hand-off)', 'plan', 'Project Manager', 'Code'); $pdo->exec("UPDATE support_tasks SET status = 'Withdrawn', next_step = 'Withdrawn: replaced by r4' WHERE id = $tw");
$ta = $S::addTask($pdo, $id, 'Answer the escalation: read the ticket\'s open question', 'decide', 'CEO', 'the system'); $S::taskDone($pdo, $ta, 'Decided within Tier IV: fix the page to the plan', 'CEO');
$tr = $S::addTask($pdo, $id, 'Resolve task #' . $tw . ': run it again or withdraw it', 'decide', 'Project Manager', 'the system'); $pdo->exec("UPDATE support_tasks SET status = 'Done', done_at = NOW(), evidence = 'withdrawn' WHERE id = $tr");
$td = $S::addTask($pdo, $id, 'Verify each Done-when item', 'verify', 'Verifier', 'Code'); $S::taskDone($pdo, $td, 'a verify ran', 'Verifier');
$pdo->exec("DELETE FROM support_tasks WHERE action = 'decide' AND task LIKE 'Decide the stopped task #%'");   // sm-stopped-question-runner: the tasks above stop here only because no runner is set in this test; their decide tasks' rows are not what it draws
$h = $page($id); file_put_contents("$out/true.html", $shell($h));
$main = explode('<details class="grp"', explode('id="st-tasks"', $h)[1])[0]; $fold = explode('</details>', explode('id="st-tdone"', $h)[1] ?? '')[0]; $wdf = explode('</details>', explode('id="st-twd"', $h)[1] ?? '')[0];   // #2527 r3b (#2487 B9, t6-running): open tasks as rows, then the Done and Withdrawn folds
$ok('hand-offs: the open task stays in the list; the done work task is in the Done fold (#2487 t6-running)', substr_count($main, 'class="trow"') === 1 && strpos($main, 'Build r4') !== false && strpos($fold, 'Verify each Done-when item') !== false, $main);
$ok('hand-offs: the answered escalation and the old resolver are in the closed Done fold, the withdrawn task in the closed Withdrawn fold, each saying what it holds (F4, B9)', preg_match('/<details class="grp" id="st-tdone"><summary>Done<span class="sp"><\/span><span class="cnt2">2 tasks, and 1 resolving step not counted<\/span>/', $h) === 1 && preg_match('/<details class="grp" id="st-twd"><summary>Withdrawn<span class="sp"><\/span><span class="cnt2">1 set aside, not counted<\/span>/', $h) === 1 && substr_count($fold, 'class="trow"') === 3 && substr_count($wdf, 'class="trow"') === 1 && strpos($wdf, 'Plan the fix (an earlier hand-off)') !== false && strpos($fold, 'Answer the escalation') !== false && strpos($fold, 'Resolve task #') !== false);
$ok('one count (Release & QA 23006): the Done fold\'s number is the heading\'s done number; the resolver stays in the fold, named as not counted', preg_match('/id="st-tcount">(\d+) of \d+ done/', $h, $hc) === 1 && preg_match('/id="st-tdone"><summary>Done<span class="sp"><\/span><span class="cnt2">(\d+) tasks?/', $h, $fc) === 1 && $hc[1] === $fc[1] && substr_count($fold, 'class="trow"') === (int) $fc[1] + 1, [$hc[1] ?? null, $fc[1] ?? null]);
$ok('hand-offs: the count is the list\'s (taskCounts): a withdrawn task and a resolver leave both numbers, so 2 of 3 (#2527; move 22183 (8), design #2487 B9)', strpos($h, 'id="st-tcount">2 of 3 done') !== false && strpos($h, '>2 of 3 tasks done<') !== false);

// (d) an Escalated ticket names the role it waits on at its tier; Jason only at Tier V
$S::apply($pdo, $id, 'picked_up', ['owner' => 'Project Manager'], 'Code');
$S::escalate($pdo, $id, 'Accept the page as built, or fix it to the plan?', 'Project Manager');
$h = $page($id); file_put_contents("$out/escalated.html", $shell($h));
$ok('Escalated at Tier II: "Waiting on: The Project Manager, <the question>" beside its status, and the one line "Waiting for the Project Manager: <the question>" above the tasks (#2527); Jason is not named', preg_match('/<small class="st-wait">Waiting on: The Project Manager, Accept the page as built, or fix it to the plan\?<\/small>/', $h) === 1 && preg_match('/id="st-wait" data-sq-id="\d+"><p style="margin:0"><span class="sq-ln" data-sq-line="\d+" data-sq-kind="waiting">Waiting for the Project Manager: Accept the page as built/', $h) === 1 && strpos(implode(' ', array_map(fn ($l) => $l['body'] . ' ' . $l['evidence'], $S::thread($pdo, $id))), 'Founder') === false, $S::thread($pdo, $id));
$ok('Escalated: the route line and the open question name the same role', count(array_filter($S::thread($pdo, $id), fn ($l) => strpos((string) $l['body'], 'it waits on the Project Manager') !== false)) === 1 && count(array_filter($S::thread($pdo, $id), fn ($l) => strpos((string) $l['evidence'], '"to":"the Project Manager"') !== false)) === 1);
$S::apply($pdo, $id, 'higher_tier_acted', ['reason' => 'fix it'], 'Project Manager'); $S::escalate($pdo, $id, 'Needs the CEO', 'Project Manager');
$ok('Tier III waits on the CEO', strpos($page($id), 'Waiting on: The CEO, Needs the CEO') !== false);
$S::apply($pdo, $id, 'higher_tier_acted', ['reason' => 'x'], 'CEO'); $S::escalate($pdo, $id, 'Money is touched', 'CEO');
$ok('Tier IV waits on the Tier IV executive', strpos($page($id), 'Waiting on: The Tier IV executive (the Senior CEO), Money is touched') !== false);
$S::apply($pdo, $id, 'higher_tier_acted', ['reason' => 'x'], 'CEO'); $S::escalate($pdo, $id, 'A Founder ruling: the price of the Pro plan', 'CEO');
$h5 = $page($id);
$ok('Tier V, and only Tier V, names Jason (the Founder), as a Decision Brief through the CEO', strpos($h5, 'Waiting on: Jason (the Founder), as a Decision Brief through the CEO, A Founder ruling: the price of the Pro plan') !== false);
$ok('a ticket that is not Escalated says nothing of waiting', strpos($h2, 'id="st-wait"') === false && strpos($h2, 'class="st-wait"') === false);
$S::addTask($pdo, $id2, 'x', 'task', 'Project Manager', 'Code');
SupportRun::watchdog($pdo);
$ans = $pdo->query("SELECT agent, task FROM support_tasks WHERE ticket_id = $id AND task LIKE 'Answer the escalation%' ORDER BY id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
$ok('the escalation\'s answer task goes to the role at its tier (the CEO above Tier II), and only Tier V sends it to Jason', is_array($ans) && $ans['agent'] === 'CEO' && strpos($ans['task'], 'Tier V: a Founder ruling, sent to Jason as a Decision Brief') !== false && SupportRun::answerer(1) === 'Project Manager' && SupportRun::answerer(2) === 'Project Manager' && SupportRun::answerer(3) === 'CEO', $ans);
$ok('PHP 8.0: no readonly, enum or first-class callable syntax', !preg_match('/\breadonly\b|\benum\s+\w+|\(\.\.\.\)/', (string) file_get_contents($app . '/admin/support-ticket-console.php') . file_get_contents($app . '/lib/SupportQueue.php') . file_get_contents($app . '/lib/SupportRun.php')));
echo "\n$n checks, $fails failed\n"; exit($fails ? 1 : 0);
