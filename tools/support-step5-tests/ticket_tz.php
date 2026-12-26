<?php
// #2379 (Jason's screenshot 2026-12-24: a task added at 13:15 UTC read "1:15 PM", with no zone): the support ticket page never loaded js/tv-time.js,
// so the server's UTC text showed unlabelled. Every time on the page is a <time data-tv-time> with its ISO moment, and the page loads tv-time.js. Writes the page to <out dir> for ticket_tz.mjs, which reads it in Chromium in Jason's zone (MST) at 1280 and 390.
//   MYSQL_TEST_DSN=… php ticket_tz.php <site root>/app [<out dir>]
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); $out = rtrim($argv[2] ?? '', '/') ?: sys_get_temp_dir() . '/tz-' . bin2hex(random_bytes(3));
if (!is_file($app . '/admin/support-ticket-console.php')) { fwrite(STDERR, "usage: php ticket_tz.php <site root>/app [<out dir>]\n"); exit(2); }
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
$id = $S::open($pdo, ['channel' => 'Agent', 'category' => 'Issue', 'area' => 'local/listings', 'subject' => 'Ticket 2 replayed', 'request' => 'Bring the page to the plan.', 'sent_by' => 'Session', 'priority' => 2, 'tier' => 3], 'Code');
$pdo->exec("INSERT INTO support_tasks (ticket_id, at, task, action, agent, status) VALUES ($id, '2026-12-24 13:15:00', 'Answer the escalation: decide it', 'decide', 'CEO', 'Queued')");
$S::line($pdo, $id, 'action', 'the system', 'Already answered on the thread: task #181 (CEO, done 2026-12-24T13:10:00Z): run Verify again.');
$pdo->exec("UPDATE support_thread SET at = '2026-12-24 13:15:00' WHERE ticket_id = $id ORDER BY id DESC LIMIT 1");
$S::line($pdo, $id, 'action', 'Jason (the Founder)', 'Moved it on from the ticket page.', '', '', 'America/Phoenix');   // R27: a line stored with its device's zone shows in that zone
$pdo->exec("UPDATE support_thread SET at = '2026-12-24 13:20:00' WHERE ticket_id = $id ORDER BY id DESC LIMIT 1");
// release-qa-lead: one coherent timeline (received 13:00, the task 13:15, the answer 13:15, Jason's move 13:20 UTC) and a known Due (the end of 12/25 UTC)
$pdo->exec("UPDATE support_tickets SET at = '2026-12-24 13:00:00', due_at = '2026-12-25 23:59:59' WHERE id = $id");
$pdo->exec("UPDATE support_thread SET at = '2026-12-24 13:00:00' WHERE ticket_id = $id AND body LIKE 'Received:%'");
$h = tv_support_ticket_page($pdo, $S::ticket($pdo, $id));
$ok('the page loads js/tv-time.js (it never did: the times showed the server\'s UTC text)', strpos($h, '<script src="/js/tv-time.js?v=') !== false);
$ok('the task added at 13:15 UTC is a <time data-tv-time> with its ISO moment', strpos($h, '<time datetime="2026-12-24T13:15:00Z" data-tv-time data-tv-short>') !== false);
$ok('a thread line stored with its zone carries data-tz (R27: shown where it happened)', strpos($h, '<time datetime="2026-12-24T13:20:00Z" data-tv-time data-tv-short data-tz="America/Phoenix">') !== false);
$ok('a task (no zone stored) carries no data-tz: the viewer\'s zone', strpos($h, '<time datetime="2026-12-24T13:15:00Z" data-tv-time data-tv-short>') !== false);
$ok('an ISO time inside a thread line is a <time> too', strpos($h, '<time datetime="2026-12-24T13:10:00Z" data-tv-time') !== false);
preg_match_all('/<time ([^>]*)>/', $h, $m);
$noIso = array_values(array_filter($m[1], fn ($x) => !preg_match('/datetime="\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ" data-tv-time/', $x)));
$ok('every time on the page carries its ISO moment and data-tv-time (painted in the viewer\'s zone)', count($m[1]) > 3 && $noIso === [], $noIso);
file_put_contents("$out/tz.html", $shell($h));
// #2379 r2 (the live read after release #843: the queue list scrolled sideways at 1280): the list, its Date and Due as dates, as a full queue of open tickets reads
require_once $app . '/admin/support-console.php';
foreach (['Direct upload r4: before you send lists any missing item', 'The test Founder login reads the Founder pages', 'Every support ticket state has its next step queued by code', 'Support intake follow-ups from the reviews', 'Cart and shop: the result screens in a warmer voice', 'One shared test setup for every workflow that runs the tests', 'Gated releases go out without a person', 'The support queue pause takes an allow list'] as $k => $subj)
    $S::open($pdo, ['channel' => 'Agent', 'category' => $k % 2 ? 'Request' : 'Issue', 'area' => SupportQueue::areas()[$k % count(SupportQueue::areas())], 'subject' => $subj, 'request' => 'Please.', 'sent_by' => 'Session', 'priority' => 1 + $k % 4, 'tier' => 1 + $k % 4], 'Code');
$_GET['sq_st'] = 'Incoming';   // #2526: one status is a page of 25 (All open and 'all' show the first 5 of each status)
$l = tv_admin_mod_support($pdo);
$ok('the queue list: Date and Due are dates with their zone on the title, never painted into clock times (CTO r2, R27)', preg_match_all('/<td class="c-d"><span class="sq-date" title="UTC date">\d{1,2}\/\d{1,2}\/\d\d<\/span>(?:<span class="sq-sub">Active (?:\d{1,2}:\d\d [AP]M UTC|\d{1,2}\/\d{1,2}\/\d\d)<\/span>)?<\/td>/', $l) >= 8 && preg_match_all('/<td class="c-du"><span class="sq-date" title="Due by the end of this day, UTC">\d{1,2}\/\d{1,2}\/\d\d<\/span><\/td>/', $l) >= 8, mb_substr($l, 0, 300));
$ok('the queue list: no <time> in a Date or Due cell, nor anywhere on the list (it shows dates only, so it loads no tv-time.js)', strpos($l, '<td class="c-d"><time') === false && strpos($l, '<td class="c-du"><time') === false && strpos($l, '<time') === false && strpos($l, 'tv-time.js') === false);
file_put_contents("$out/list.html", $shell($l));
echo "out: $out\n" . $n . ' checks, ' . $fails . ' failed' . "\n"; exit($fails ? 1 : 0);
