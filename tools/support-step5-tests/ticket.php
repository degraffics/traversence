<?php
// Support queue step 5, r3: the ticket page (app/admin/support-ticket-console.php). Real classes on MariaDB; writes the page to <out dir> for ticket.mjs.
//   MYSQL_TEST_DSN=… php ticket.php <site root>/app <out dir>
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); $out = rtrim($argv[2] ?? '', '/');
if ($out === '' || is_dir($out . '/api')) $out = sys_get_temp_dir() . '/ticket-php-' . getmypid();   // #2525: run with the app alone (or app and website), as the staging look runs a named test, its pages go to a temp folder
if (!is_file($app . '/admin/support-ticket-console.php')) { fwrite(STDERR, "usage: php ticket.php <site root>/app <out dir>\n"); exit(2); }
require_once __DIR__ . '/../test-db.php';   // #2383 item 2: the test database from tools/test-db.json when the environment names none
$dsn = getenv('MYSQL_TEST_DSN') ?: ''; if ($dsn === '') { fwrite(STDERR, "set MYSQL_TEST_DSN\n"); exit(2); }
putenv('TV_TEST=1'); @mkdir($out, 0777, true);
require_once $app . '/admin/widgets.php'; require_once $app . '/admin/support-ticket-console.php';
$pdo = new PDO($dsn, getenv('MYSQL_TEST_USER') ?: 'root', getenv('MYSQL_TEST_PASS') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
foreach (['support_tickets', 'support_ticket_seq', 'support_tasks', 'support_thread', 'support_ticket_links'] as $t) $pdo->exec('DROP TABLE IF EXISTS ' . $t);
SupportQueue::reset(); SupportQueue::$follow = false;   // r5t: one engine move at a time in this test
if (property_exists('SupportQueue', 'viewerTest')) SupportQueue::$viewerTest = ['pm' => true];   // #2525: read by the Project Manager, who reads every ticket (these tickets are a member's, so restricted)
$fails = 0; $n = 0;
$ok = function (string $name, bool $c, $got = null) use (&$fails, &$n) { $n++; echo ($c ? 'PASS ' : 'FAIL ') . $name . (!$c && $got !== null ? ' — ' . mb_substr(json_encode($got, JSON_UNESCAPED_UNICODE), 0, 300) : '') . "\n"; if (!$c) $fails++; };
$S = 'SupportQueue';
$shell = fn (string $body) => '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><style>body{margin:0;font:15px/1.4 Inter,system-ui,sans-serif;background:#E4DCC5;color:#2A1D14}.tv-bleed{margin:0}.wrap{max-width:1240px;margin:0 auto;padding:12px 16px 90px}@media(max-width:767px){.wrap{padding:6px 3px 90px}}</style></head><body><div class="wrap">' . $body . '</div></body></html>';
$page = function (int $id) use ($pdo, $S) { return tv_support_ticket_page($pdo, $S::ticket($pdo, $id)); };

$id = $S::open($pdo, ['channel' => 'Customer', 'category' => 'Question', 'area' => 'local/listings', 'subject' => "Where do I change my listing's hours? <b>x</b>", 'request' => "I can't find it.\nLine <script>alert(1)</script>", 'sent_by' => 'User 4821', 'priority' => 2, 'tier' => 2], 'Code');
foreach (['Confirm which listing and page', 'Find the page that edits opening hours', 'Ask the member for the listing\'s name', 'Reply with the steps', 'Add the steps to the FAQ'] as $i => $task) { $tk = $S::addTask($pdo, $id, $task, 'reply', 'Support agent', 'Support agent'); if ($i < 2) $S::taskDone($pdo, $tk, 'seen', 'Support agent'); }
$S::apply($pdo, $id, 'picked_up', ['owner' => 'Support agent'], 'Code'); $S::apply($pdo, $id, 'cause_found', [], 'Support agent'); $S::apply($pdo, $id, 'tasks_set', [], 'Support agent');
$S::apply($pdo, $id, 'pend', ['kind' => 'requester', 'detail' => 'Asked for the listing\'s name'], 'Support agent');
$h = $page($id); file_put_contents("$out/ticket.html", $shell($h));
$ok('details: ticket #, sent by, channel, status with its sub-class and detail, assigned, priority', strpos($h, 'TRV-') !== false && strpos($h, 'User 4821') !== false && strpos($h, '<th>Channel</th><td>Customer</td>') !== false && strpos($h, 'Pending · Requester reply') !== false && strpos($h, 'Asked for the listing&#039;s name') !== false && strpos($h, '<th>Assigned</th><td>Support agent</td>') !== false && strpos($h, '<th>Priority</th><td>Urgent II</td>') !== false);
$ok('details: Category and Area are selects holding the stored values; Area names the module and section', strpos($h, '<option value="Question" selected>') !== false && strpos($h, '<option value="local/listings" selected>') !== false);
$ok('title: "Support ticket" with a back arrow to the list; no command strip', strpos($h, '<h1>Support ticket</h1>') !== false && strpos($h, 'href="/admin/dashboard/support"') !== false && stripos($h, 'command-strip') === false && stripos($h, 'tv_command_strip') === false);
$ok('badge: the fill is a solid colour, not the shell\'s gradient', strpos($h, 'fill:var(--st-card)') === false && strpos($h, 'fill:var(--tv-card-a,#F6F1E4)') !== false);
$p = ['st-sum', 'st-req', 'st-tasks', 'st-thread']; $pos = array_map(fn ($x) => strpos($h, 'id="' . $x . '"'), $p);
$ok('panels: Details, Request, Resolution tasks, Activity & response thread, in that order, each a folding details (Related tickets sits in the left column under Details)', !in_array(false, $pos, true) && $pos === (function ($x) { sort($x); return $x; })($pos) && substr_count($h, '<details class="blk') === 5 && strpos($h, 'id="st-rel"') > strpos($h, 'id="st-sum"') && strpos($h, 'id="st-rel"') < strpos($h, 'id="st-req"'));
$ok('tasks: "(2/5 complete)", five rows, the done ones carry a tick, none is ticked by a person (r5f)', strpos($h, 'Resolution tasks (2/5 complete)') !== false && substr_count($h, '<span aria-hidden="true">✓</span>') === 2 && substr_count($h, 'class="trow"') === 5);   // r5f: no task is ticked by a person; a done one shows its tick and its evidence
$ok('thread: newest first (the Pending line before "Received"), every status line says from → to', strpos($h, 'Waiting on a named action') < strpos($h, 'Received:') && strpos($h, 'Status Resolving → Pending') !== false);
$nth = count($S::thread($pdo, $id));
$ok('thread: rows past the newest 3 are marked x3 (hidden on desktop), past the newest 1 x1 (hidden at 390); "Show all (n)" is drawn because entries are hidden', preg_match_all('/<tr class="hrow[^"]* x3[ "]/', $h) === $nth - 3 && preg_match_all('/<tr class="hrow[^"]* x1"/', $h) === $nth - 1 && strpos($h, 'Show all (' . $nth . ')') !== false && strpos($h, 'class="st-shall d m"') !== false);
$ok('thread: the newest entry is the "Latest:" line of the folded bar (390)', preg_match('/<span class="latest">Latest: [^<]+<\/span>/', $h) === 1);
$ok('thread: times carry data-tv-time (R27)', substr_count($h, 'data-tv-time') >= 8);
$ok('escaping: markup in the subject and request is text', strpos($h, '<script>alert') === false && strpos($h, '&lt;script&gt;alert(1)') !== false && strpos($h, '<b>x</b>') === false);
$mv = preg_match('/<select id="st-status" data-st="status">(.*?)<\/select>/s', $h, $m) ? $m[1] : '';
$ok('status control: only the legal next statuses for a Pending ticket (the action is done, back to Resolving)', substr_count($mv, '<option') === 2 && strpos($mv, 'value="action_done"') !== false && strpos($mv, 'Back to Resolving') !== false && strpos($mv, 'value="escalate"') === false, $mv);
$ok('buttons: in Pending the Diagnostic and ⋯ → Add a task (r5t) are live; Escalate and Mark Done are greyed with the reason, Respond with its own reason (r4b); none is hidden (R23)', strpos($h, 'data-st="diag">Diagnostic') !== false && strpos($h, 'data-st="tadd"') !== false && strpos($h, 'data-st="tmore"') !== false && strpos($h, 'data-st="tadd" title="Add a task the playbook does not add by itself">Add a task') !== false && strpos($h, 'data-st="esc" disabled title="A ticket in Pending can&#039;t be escalated"') !== false && strpos($h, 'data-st="mdone" disabled title="Mark Done is for a ticket in Resolving; it is in Pending"') !== false && substr_count($h, 'data-st="respond" disabled title="') >= 2 && strpos($h, 'next release') === false);
$ok('save: starts disabled ("Change a field first")', strpos($h, 'data-st="save" disabled title="Change a field first"') !== false);
$ok('phone parts: header with the number, badge and status chip; Change status; a sticky bar with Respond and Save', strpos($h, 'class="st-mh"') !== false && strpos($h, 'data-st="mvopen"') !== false && strpos($h, 'id="st-sbar"') !== false);
$ok('no browser dialogs (R24)', !preg_match('/\b(?:alert|confirm|prompt)\(/', preg_replace('/&lt;script&gt;.*?&lt;\/script&gt;/', '', $h)));
$ok('the page posts to /api/support.php with the CSRF token from /api/auth/session.php', strpos($h, '/api/support.php') !== false && strpos($h, 'X-CSRF-Token') !== false);
// r3 fixes (the Senior CEO, 2026-12-18): one line per task, times through TvTime in the short form, the subject behind the pencil, the Agent column
$grab = function (string $html, string $id) { return preg_match('/<details[^>]*id="' . $id . '".*?<\/details>/s', $html, $m) ? $m[0] : ''; };
$tk = $grab($h, 'st-tasks'); $th = $grab($h, 'st-thread'); $rq = $grab($h, 'st-req');
$ok('fix 1: five task rows, each a one-line row (check, name, status chip, a ▾ button) with its detail row folded', substr_count($tk, 'class="trow"') === 5 && substr_count($tk, 'class="tdet" hidden') === 5 && substr_count($tk, 'data-st="tg" aria-expanded="false"') === 5);
$ok('fix 1: the agent and the time and the evidence are inside the ▾ detail ("Evidence" with the proof or "None yet")', substr_count($tk, '<b>Agent</b>') === 5 && substr_count($tk, '<b>Evidence</b>') === 5 && strpos($tk, 'None yet.') !== false && strpos($tk, 'seen') !== false);
// #2525: the site's pause note (app/data/support-paused.json, typed by a person, e.g. "2026-12-23 ~15:40 UTC: …") shows on a held task; it is words, not a rendered time
$pauseWhy = (string) (json_decode((string) @file_get_contents($app . '/data/support-paused.json'), true)['why'] ?? ''); $pauseWhy = $pauseWhy !== '' ? htmlspecialchars_decode(htmlspecialchars($pauseWhy, ENT_QUOTES)) : "\0";
$ok('fix 2: every time in tasks and thread is <time data-tv-time data-tv-short> with an ISO moment, and no fixed "UTC" text anywhere in either', substr_count($tk, 'data-tv-short') >= 10 && substr_count($th, 'data-tv-short') === count($S::thread($pdo, $id)) && stripos(str_replace($pauseWhy, '', strip_tags($tk . $th)), 'UTC') === false && !preg_match('/<time[^>]*data-tv-time(?![^>]*data-tv-short)[^>]*>[^<]*(?:g:i|:\d\d)/', $tk . $th));
$ok('fix 2: the short form is the server\'s fallback text ("n/j/y g:i A"), e.g. 12/17/26 4:05 PM', preg_match('#<time datetime="\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ" data-tv-time data-tv-short>\d{1,2}/\d{1,2}/\d\d \d{1,2}:\d\d [AP]M</time>#', $tk) === 1);
$ok('fix 3: no editable Subject input inside the Request block; the Subject bar carries the ✎ (Edit the subject) and the one subject input, hidden until it is pressed', stripos(preg_replace('/<summary>.*?<\/summary>/s', '', $rq), '<input') === false && strpos($rq, 'data-st="sjedit"') !== false && substr_count($h, 'id="st-subj"') === 1 && preg_match('/<summary>.*<input id="st-subj" data-f="subject"[^>]* hidden>.*<\/summary>/s', $rq) === 1);
$ok('fix 4: the thread and tasks Agent header and cells carry the ag class (a minimum width, no wrap)', strpos($th, '<th class="ag">Agent</th>') !== false && substr_count($th, '<td class="ag">') === count($S::thread($pdo, $id)) && strpos($h, 'td.ag{min-width:8.5rem;max-width:28rem;white-space:normal;overflow-wrap:anywhere}') !== false);
$ok('r3b: the Related summary\'s chevron is the same svg path as Details\' (the one .ch chevron)', preg_match('/id="st-sum"[^>]*><summary>.*?<span class="ch">(<svg.*?<\/svg>)<\/span>/s', $h, $a) === 1 && preg_match('/id="st-rel"[^>]*><summary>.*?<span class="ch">(<svg.*?<\/svg>)<\/span>/s', $h, $b2) === 1 && $a[1] === $b2[1] && strpos($a[1], 'd="M6 9l6 6 6-6"') !== false);
// a fresh ticket, nothing done: empty tasks, Mark Done reason, no moves for none
$id2 = $S::open($pdo, ['channel' => 'System', 'category' => 'Alert', 'area' => 'backoffice/orders', 'subject' => 'Plain', 'request' => 'r'], 'Code'); $h2 = $page($id2); file_put_contents("$out/fresh.html", $shell($h2));
$ok('a new ticket: Incoming offers one move (picked up); no tasks yet says so; Mark Done says it has no tasks', substr_count(preg_match('/<select id="st-status" data-st="status">(.*?)<\/select>/s', $h2, $mm) ? $mm[1] : '', '<option') === 2 && strpos($h2, 'No tasks yet') !== false && strpos($h2, 'Mark Done is for a ticket in Resolving; it is in Incoming') !== false);
$S::apply($pdo, $id2, 'picked_up', ['owner' => 'J'], 'J'); $S::apply($pdo, $id2, 'closed_set', ['cite' => 'decisions/0184', 'reason' => 'set'], 'J'); $h3 = $page($id2);
$ok('a Closed ticket offers only "the same problem again"', preg_match('/<select id="st-status" data-st="status">(.*?)<\/select>/s', $h3, $m3) === 1 && strpos($m3[1], 'value="reopen_same"') !== false && substr_count($m3[1], '<option') === 2);
$ok('PHP 8.0: no readonly, enum or first-class callable syntax', !preg_match('/\breadonly\b|\benum\s+\w+|\(\.\.\.\)/', (string) file_get_contents($app . '/admin/support-ticket-console.php')));
echo "\n$n checks, $fails failed\n"; exit($fails ? 1 : 0);
