<?php
// #2426, design gate mockup: the real support ticket page (app/admin/support-ticket-console.php) with the proposed words, SAMPLE DATA ONLY.
// Works on its own copy of the app: it changes that copy's pause file and one expression in SupportRun::paused(). Never point it at the live mirror.
//   MYSQL_TEST_DSN="mysql:host=127.0.0.1;dbname=t_design2426" MYSQL_TEST_USER=tv MYSQL_TEST_PASS=tv php mockup.php <COPY of the site>/app <out dir>
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); $out = rtrim($argv[2] ?? '', '/'); $dsn = getenv('MYSQL_TEST_DSN') ?: '';
if (!is_file($app . '/admin/support-ticket-console.php') || $out === '' || strpos($dsn, 't_design2426') === false) { fwrite(STDERR, "usage: MYSQL_TEST_DSN=…dbname=t_design2426 php mockup.php <copy>/app <out dir>\n"); exit(2); }
if (strpos((string) realpath($app), 'traverse-3way-sync') !== false) { fwrite(STDERR, "that is the live mirror: give a copy\n"); exit(2); }
putenv('TV_TEST=1'); @mkdir($out, 0777, true);

require_once $app . '/admin/widgets.php'; require_once $app . '/admin/support-ticket-console.php';
$pdo = new PDO($dsn, getenv('MYSQL_TEST_USER') ?: 'tv', getenv('MYSQL_TEST_PASS') ?: 'tv', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
foreach (['support_tickets', 'support_ticket_seq', 'support_tasks', 'support_thread', 'support_ticket_links'] as $t) $pdo->exec('DROP TABLE IF EXISTS ' . $t);
$S = 'SupportQueue'; $R = 'SupportRun'; $S::reset(); $S::$follow = false; $R::$staging = false; $pdo->exec('DROP TABLE IF EXISTS site_release_settings');   // each step below is made on purpose, nothing follows by itself
$R::$sender = fn (string $ev, array $p) => '';                               // nothing is sent anywhere
$js = realpath(dirname($app) . '/website/js');
$shell = fn (string $b) => '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><style>body{margin:0;font:15px/1.4 Inter,system-ui,sans-serif;background:#E4DCC5;color:#2A1D14}.tv-bleed{margin:0}.wrap{max-width:1240px;margin:0 auto;padding:12px 16px 90px}@media(max-width:767px){.wrap{padding:6px 3px 90px}}</style><script src="file://' . $js . '/tv-time.js"></script></head><body><div class="wrap">' . $b . '</div></body></html>';

$pf = $app . '/data/support-paused.json'; $file = json_decode((string) file_get_contents($pf), true);   // the live file's own words; only the copy's allow list changes
$no = fn (int $id) => (string) $S::ticket($pdo, $id)['ticket_no'];
$turn = function (array $ids) use ($pf, $file, $no) { file_put_contents($pf, json_encode(['allow' => $ids] + $file)); $GLOBALS['turnNos'] = array_map($no, $ids); };
$save = function (string $name, int $id) use ($pdo, $S, $out, $shell) {   // the lines a few minutes apart, so the thread reads as it would
    foreach (['support_thread', 'support_tasks'] as $t) $pdo->exec("UPDATE $t SET at = DATE_ADD('2026-01-05 16:00:00', INTERVAL id * 3 MINUTE)");
    $pdo->exec("UPDATE support_tickets SET at = '2026-01-05 16:00:00', due_at = DATE_ADD('2026-01-05 23:59:59', INTERVAL priority - 1 DAY)");
    file_put_contents("$out/$name.html", $shell(tv_support_ticket_page($pdo, $S::ticket($pdo, $id))));
};
$mk = function (int $n, string $subject, string $request, int $pri, int $tier) use ($pdo, $S) {
    $id = $S::open($pdo, ['channel' => 'Staff', 'category' => 'Issue', 'area' => 'local/listings', 'subject' => $subject, 'request' => $request, 'sent_by' => 'Sample staff', 'priority' => $pri, 'tier' => $tier], 'Sample staff');
    $pdo->prepare('UPDATE support_tickets SET ticket_no = ? WHERE id = ?')->execute([sprintf('TRV-20260105-%05d', $n), $id]); return $id;   // a day before the queue existed: never a real ticket
};
$work = function (int $id, array $tasks) use ($pdo, $S) {
    $S::apply($pdo, $id, 'picked_up', ['owner' => 'Project Manager'], 'the system'); $S::apply($pdo, $id, 'cause_found', ['reason' => 'sample cause'], 'Support agent');
    $ids = array_map(fn ($t) => $S::addTask($pdo, $id, $t[0], $t[1], $t[2], 'the system (playbook)'), $tasks);
    $S::apply($pdo, $id, 'tasks_set', [], 'the system'); return $ids;
};

// four sample tickets: A has the turn, B is next (Critical), C is after it, D takes the turn when B waits
$GLOBALS['turnNos'] = [];
$a = $mk(1, 'Sample: opening hours show the wrong day', "The hours on the sample listing are one day off.\nDone when: Monday's hours show on Monday", 2, 1);
$b = $mk(2, 'Sample: the map pin is in the wrong place', "The sample listing's pin is a street away.\nDone when: the pin is at the front door", 1, 2);
$c = $mk(3, 'Sample: the weekly report misses a column', "The sample report has no Town column.\nDone when: the Town column shows", 2, 1);
$turn([]);   // while the sample tasks are made no ticket has the turn, so nothing tries to start a run here (this machine has no runner)
$ta = $work($a, [['Fix the day offset', 'build', 'Builder']]);
$work($b, [['Ask the requester for a photo of the door', 'task', 'Support agent']]);
$work($c, [['Plan the column', 'plan', 'Project Manager'], ['Check the report against its sample', 'task', 'Release & QA Engineering Lead']]);
$turn([$a]);
$save('held', $c);

// 1. A is Resolved: its line, and 2. B's
foreach ($ta as $t) $S::taskDone($pdo, $t, 'sample release live', 'Builder');
$S::apply($pdo, $a, 'all_tasks_done', ['reason' => 'Every task is done'], 'the system');
$S::line($pdo, $a, 'reply', 'the system', 'Your request is done: 1 of 1 checks passed.', '', '', '', 1, 'In their Pulse.');
$S::apply($pdo, $a, 'verify_pass', ['reason' => 'every Done-when item Go (1 of 1)', 'items' => [['item' => "Monday's hours show on Monday", 'go' => true, 'evidence' => 'sample check']]], 'Verify by code');
$started = $R::agentLine($pdo->query("SELECT * FROM support_tasks WHERE ticket_id = $b ORDER BY id LIMIT 1")->fetch(PDO::FETCH_ASSOC));
$save('finished', $a); $save('next', $b);

// 4. B waits on its requester: Pending ends its turn, C gets it
$S::apply($pdo, $b, 'pend', ['kind' => 'requester', 'detail' => 'a photo of the front door', 'reason' => 'the door can\'t be placed without it'], 'Support agent');
$save('pending', $b);

file_put_contents($pf, json_encode($file)); echo $started, "\n";
