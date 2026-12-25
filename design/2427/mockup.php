<?php
// #2427, design gate mockup: the real support ticket page (app/admin/support-ticket-console.php) with the proposed words, SAMPLE DATA ONLY.
// Works on its own copy of the app (it changes that copy's pause file and FAQ). Never point it at the live mirror. Database: design2427 only.
//   MYSQL_TEST_DSN="mysql:host=127.0.0.1;dbname=design2427" php mockup.php <COPY of the site>/app <out dir>
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); $out = rtrim($argv[2] ?? '', '/'); $dsn = getenv('MYSQL_TEST_DSN') ?: '';
if (!is_file($app . '/admin/support-ticket-console.php') || $out === '' || strpos($dsn, 'dbname=design2427') === false) { fwrite(STDERR, "usage: MYSQL_TEST_DSN=…dbname=design2427 php mockup.php <copy>/app <out dir>\n"); exit(2); }
if (strpos((string) realpath($app), 'traverse-3way-sync') !== false) { fwrite(STDERR, "that is the live mirror: give a copy\n"); exit(2); }
putenv('TV_TEST=1'); @mkdir($out, 0777, true);
require __DIR__ . '/words.php';

$f = $app . '/ui/faq/180-work-queue/0020-support-queue-ticket-actions.md'; $md = (string) file_get_contents($f);
if (substr_count($md, FAQ_WAS) !== 1) { fwrite(STDERR, "the live FAQ has changed\n"); exit(1); }
file_put_contents($f, str_replace(FAQ_WAS, FAQ_NOW, $md)); copy($f, __DIR__ . '/' . basename($f));

require_once $app . '/admin/widgets.php'; require_once $app . '/admin/support-ticket-console.php';
$pdo = new PDO($dsn, getenv('MYSQL_TEST_USER') ?: 'tv', getenv('MYSQL_TEST_PASS') ?: 'tv', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
foreach (['support_tickets', 'support_ticket_seq', 'support_tasks', 'support_thread', 'support_ticket_links'] as $t) $pdo->exec('DROP TABLE IF EXISTS ' . $t);
$S = 'SupportQueue'; $R = 'SupportRun'; $S::reset(); $S::$follow = false;   // each step below is made on purpose, nothing follows by itself
$R::$sender = fn (string $ev, array $p) => ''; $R::$runnerState = fn (string $file): ?string => 'active';   // nothing is sent anywhere
$js = realpath(dirname($app) . '/website/js');
$shell = fn (string $b) => '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><style>body{margin:0;font:15px/1.4 Inter,system-ui,sans-serif;background:#E4DCC5;color:#2A1D14}.tv-bleed{margin:0}.wrap{max-width:1240px;margin:0 auto;padding:60px 16px 90px}@media(max-width:767px){.wrap{padding:60px 3px 90px}}</style><script src="file://' . $js . '/tv-time.js"></script></head><body><div class="wrap">' . $b . '</div></body></html>';
$pf = $app . '/data/support-paused.json'; $file = json_decode((string) file_get_contents($pf), true); file_put_contents($pf, json_encode(['allow' => [2]] + $file));   // sample ticket 2 has the turn

$stamp = function (string $when) use ($pdo) { foreach (['support_thread', 'support_tasks', 'support_tickets'] as $t) $pdo->exec("UPDATE $t SET at = '$when' WHERE at > '2026-06-01'"); };   // rows made just now get the sample's time
$save = fn (string $name, int $id) => file_put_contents("$out/$name.html", $shell(tv_support_ticket_page($pdo, $S::ticket($pdo, $id))));

/** A sample ticket as the old clock rule left it: intake at Tier I, $raises raises, then ($idle) a clock line at V that raised nothing, then one under today's rule. */
$mk = function (int $n, string $subject, string $request, int $raises, bool $idle) use ($pdo, $S, $stamp) {
    $id = $S::open($pdo, ['channel' => 'Staff', 'category' => 'Issue', 'area' => 'local/listings', 'subject' => $subject, 'request' => $request, 'sent_by' => 'Sample staff', 'priority' => 3, 'tier' => 1], 'Sample staff');
    $pdo->prepare('UPDATE support_tickets SET ticket_no = ? WHERE id = ?')->execute([sprintf('TRV-20260105-%05d', $n), $id]); $stamp('2026-01-05 15:00:00');   // a day before the queue existed: never a real ticket
    $S::apply($pdo, $id, 'picked_up', ['owner' => 'Project Manager'], 'the system'); $stamp('2026-01-05 15:05:00');
    $S::apply($pdo, $id, 'cause_found', ['reason' => 'sample cause'], 'Support agent'); $S::addTask($pdo, $id, 'Write the plan', 'plan', 'Project Manager', 'the system (playbook)'); $stamp('2026-01-05 15:20:00');
    $q = '{"question":"open","to":"sample"}'; $at = strtotime('2026-01-05 19:20:00 UTC');
    $clock = function (string $in, string $end) use ($pdo, $S, $id, $q, &$at, $stamp) { $S::line($pdo, $id, 'status', 'the clock', 'Time allowed passed: ' . ($in === 'Escalated' ? '1440 minutes in Escalated, 1440' : '240 minutes in Evaluating, 240') . ' allowed (' . $end . ')', $in, 'Escalated', '', null, '', $q); $stamp(gmdate('Y-m-d H:i:s', $at)); $at += 86400; };
    for ($i = 1; $i <= $raises; $i++) $clock($i === 1 ? 'Evaluating' : 'Escalated', 'now tier ' . TIER_NO[1 + $i]);
    if ($idle) $clock('Escalated', 'now tier V');
    $pdo->prepare("UPDATE support_tickets SET tier = ?, priority = 2, status = 'Escalated', resume_status = 'Evaluating', status_at = '2026-01-05 19:20:00', due_at = '2026-01-07 23:59:59' WHERE id = ?")->execute([1 + $raises, $id]);
    return [$id, fn () => $clock('Escalated', 'now Urgent; the tier stays ' . TIER_NO[1 + $raises])];
};
/** Its unfinished "Answer the escalation" task for Tier V and the tasks resolving it (the old chain): written as rows, the way they stand, with no runner. */
$chain = function (int $id) use ($pdo, $S, $stamp) {
    $add = function (string $task, string $agent, string $st, string $next) use ($pdo, $S, $id) { $pdo->prepare("INSERT INTO support_tasks (ticket_id, at, task, action, agent, status, next_step) VALUES (?, ?, ?, 'decide', ?, ?, ?)")->execute([$id, gmdate('Y-m-d H:i:s'), $task, $agent, $st, $next]); $k = (int) $pdo->lastInsertId(); $S::line($pdo, $id, 'action', 'the system', 'Task added: ' . $task); return $k; };
    $a = $add('Answer the escalation: read the ticket\'s open question and its thread, decide it within your authority (Tier 5; a Founder ruling goes to Jason), record the answer, and the work goes on.', 'CEO', 'No-go', 'No-go: sample reason · Next: waiting on its resolving task');
    $b = $add('Resolve task #' . $a . ': Answer the escalation (sample: its session did not start)', 'Project Manager', 'No-go', 'No-go: sample reason · Next: waiting on its resolving task');
    $c = $add('Resolve task #' . $b . ': its resolving task stopped too (sample)', 'CEO', 'No-go', 'No-go: sample reason'); $stamp('2026-01-09 20:00:00');
    return [$a, $b, $c];
};
/** The proposed step on one ticket: the wrong-tier tasks withdrawn through the real applier, the resolvers first, then the tier with its line, so the newest line says why. */
$take = function (int $id, int $real, int $n, array $ch) use ($pdo, $S, $R, $stamp) {
    foreach (array_reverse($ch) as $i => $k) { $parent = $ch[count($ch) - 2 - $i] ?? 0; $r = $R::applyActions($pdo, $id, [['type' => 'task_withdraw', 'task_id' => $k, 'reason' => $parent ? resolver_withdrawn($parent) : answer_withdrawn(5, $real, $R::answerer($real))]], 'the system', 'code'); if (!$r[0]['ok']) throw new RuntimeException($r[0]['line']); }
    $was = (int) $S::ticket($pdo, $id)['tier']; $pdo->prepare('UPDATE support_tickets SET tier = ? WHERE id = ?')->execute([$real, $id]);
    $S::line($pdo, $id, 'action', 'the system', tier_line($was, $real, $n), '', '', '', null, '', '{"true_tier":"sample"}'); $stamp('2026-01-11 16:00:00');
};

$req = fn (string $x, string $d) => "$x\nDone when: $d";
[$a, $last] = $mk(1, 'Sample: opening hours show the wrong day', $req('The hours on the sample listing are one day off.', "Monday's hours show on Monday"), 4, true); $ch = $chain($a); $last();
$save('before', $a); $take($a, 1, 4, $ch); $save('taken-back', $a);
[$b, $last] = $mk(2, 'Sample: the map pin is in the wrong place', $req('The sample listing\'s pin is a street away.', 'the pin is at the front door'), 4, false); $ch = $chain($b); $last(); $take($b, 1, 4, $ch);
[$c, $last] = $mk(3, 'Sample: the weekly report misses a column', $req('The sample report has no Town column.', 'the Town column shows'), 1, false); $last(); $take($c, 1, 1, []); $save('once', $c);
$pdo->exec("UPDATE support_tasks SET status = 'Done', done_at = '2026-01-05 16:00:00', evidence = 'sample plan' WHERE ticket_id = $b AND action = 'plan'"); // done before the escalation, so timeOnly still holds it
$R::watchdog($pdo); $stamp('2026-01-11 16:05:00'); $save('question', $b);   // the live watchdog, unchanged: the question goes to the role at the true tier

$say = ['1 raise: ' . tier_line(2, 1, 1), 'several: ' . tier_line(5, 1, 4), 'answer, V to I: ' . answer_withdrawn(5, 1, $R::answerer(1)), 'answer, V to IV: ' . answer_withdrawn(5, 4, $R::answerer(4)), 'resolver: ' . resolver_withdrawn(12), 'FAQ: ' . FAQ_NOW];
foreach ([$a, $b, $c] as $i) { $say[] = "--- $i " . $S::waitingOn($pdo, $S::ticket($pdo, $i)); foreach (array_slice(array_reverse($S::thread($pdo, $i)), 0, 7) as $l) $say[] = "  [{$l['agent']}] {$l['body']}"; }
echo implode("\n", $say) . "\n";
if (preg_match('/Priority .* → /', implode("\n", array_slice($say, 0, 2)))) { fwrite(STDERR, "FAIL: a tier line reads as a priority change\n"); exit(1); }
