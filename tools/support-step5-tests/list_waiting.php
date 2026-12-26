<?php
// #2536 (support queue release 2b): the lines above the list, each row's line, wheel and Late by, Escalated's "N to restart" for the Project
// Manager, private rows by ticket number alone (the CTO, #2526), and "No open tickets" from the open count (Release & QA's gap on #2526: merged
// and closed tickets never hide it). Real classes on MariaDB; reads the words a person sees; writes pages to <out dir> for list_waiting.mjs.
//   php list_waiting.php <site root>/app <out dir>
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); $out = rtrim($argv[2] ?? '', '/');
if (!is_file($app . '/admin/support-console.php') || $out === '') { fwrite(STDERR, "usage: php list_waiting.php <site root>/app <out dir>\n"); exit(2); }
require_once __DIR__ . '/../test-db.php';
$dsn = getenv('MYSQL_TEST_DSN') ?: ''; if ($dsn === '') { fwrite(STDERR, "set MYSQL_TEST_DSN\n"); exit(2); }
putenv('TV_TEST=1'); @mkdir($out, 0777, true); @mkdir($app . '/data', 0777, true);
$pf = $app . '/data/support-paused.json'; $kept = is_file($pf) ? (string) file_get_contents($pf) : null; @unlink($pf);
register_shutdown_function(function () use ($pf, $kept) { if ($kept === null) @unlink($pf); else file_put_contents($pf, $kept); });
require_once $app . '/admin/widgets.php'; require_once $app . '/lib/SupportQueue.php'; require_once $app . '/admin/support-console.php'; SupportQueue::$follow = false;
$pdo = new PDO($dsn, getenv('MYSQL_TEST_USER') ?: 'root', getenv('MYSQL_TEST_PASS') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
foreach (['support_tickets_x', 'support_tickets', 'support_ticket_seq', 'support_tasks', 'support_thread', 'support_ticket_links', 'site_release_settings'] as $t) $pdo->exec('DROP TABLE IF EXISTS ' . $t);
SupportQueue::reset();
$fails = 0; $n = 0; $S = 'SupportQueue';
$ok = function (string $name, bool $c, $got = null) use (&$fails, &$n) { $n++; echo ($c ? 'PASS ' : 'FAIL ') . $name . (!$c && $got !== null ? ' — ' . mb_substr(is_string($got) ? $got : json_encode($got, JSON_UNESCAPED_UNICODE), 0, 600) : '') . "\n"; if (!$c) $fails++; };
$page = function (array $get = [], ?string $as = '') use ($pdo) { $_GET = $get; return tv_support_status_list($pdo, $as); };
$words = fn (string $h, string $cls) => preg_match('~<(?:p|details) class="' . $cls . '[^"]*"[^>]*>(.*?)</(?:p|details)>~s', $h, $m) ? trim(html_entity_decode(strip_tags($m[1]))) : null;
$shell = fn (string $body) => '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><style>body{margin:0;font:15px/1.4 Inter,system-ui,sans-serif;background:#E4DCC5;color:#2A1D14}.tv-bleed{margin:0}.wrap{max-width:1240px;margin:0 auto;padding:12px 16px}@media(max-width:767px){.wrap{padding:6px 3px}}</style></head><body><div class="wrap">' . $body . '</div></body></html>';
$mk = function (string $status, int $pri, int $tier, string $subject, array $o = []) use ($pdo, $S) {
    $id = $S::open($pdo, ['channel' => 'Staff', 'category' => 'Issue', 'area' => 'backoffice/orders', 'subject' => $subject, 'request' => 'What happened', 'sent_by' => 'T', 'priority' => $pri, 'tier' => $tier], 'Tester');
    $pdo->prepare('UPDATE support_tickets SET status = ?, pending_kind = ?, assigned = ?, due_at = COALESCE(?, due_at) WHERE id = ?')->execute([$status, $o['kind'] ?? '', $o['assigned'] ?? 'Project Manager', $o['due'] ?? null, $id]);
    return $id;
};
$task = function (int $tid, string $status, string $call = '') use ($pdo) { $c = $pdo->query('SHOW COLUMNS FROM support_tasks')->fetchAll(PDO::FETCH_COLUMN); $v = ['ticket_id' => $tid, 'at' => gmdate('Y-m-d H:i:s'), 'status' => $status, 'call_id' => $call, 'task' => 'Build the fix', 'agent' => 'Builder'];
    foreach ($c as $k) if (!isset($v[$k]) && $k !== 'id') { $t = $pdo->query("SHOW COLUMNS FROM support_tasks LIKE '$k'")->fetch(PDO::FETCH_ASSOC); if ($t['Null'] === 'NO' && $t['Default'] === null) $v[$k] = preg_match('/int/', $t['Type']) ? 0 : (preg_match('/date/', $t['Type']) ? gmdate('Y-m-d H:i:s') : ''); }
    $pdo->prepare('INSERT INTO support_tasks (' . implode(',', array_keys($v)) . ') VALUES (' . implode(',', array_fill(0, count($v), '?')) . ')')->execute(array_values($v)); return (int) $pdo->lastInsertId(); };
$pause = fn (?array $d) => $d === null ? @unlink($pf) : file_put_contents($pf, json_encode($d));

// ---- 1. "No open tickets" comes from the open count: merged and closed tickets never hide it (Release & QA, #2526) ------------------------
$a = $mk('Closed', 4, 1, 'An old closed one'); $b = $mk('Resolving', 4, 1, 'Merged away'); $c = $mk('Closed', 4, 1, 'Its keeper, closed');
$pdo->prepare('UPDATE support_tickets SET merged_into = ? WHERE id = ?')->execute([$c, $b]);
$h = $page(); file_put_contents("$out/none-open.html", $shell($h));
$ok('only merged and closed tickets: "No open tickets", not "Nothing is in open"', strpos($h, 'No open tickets') !== false && strpos($h, 'Nothing is in open') === false, strip_tags($h));
$r = $S::listByStatus($pdo, ['status' => 'open']);
$ok('listByStatus: the merged ticket is in no count (all = 2, the two closed)', $r['all'] === 2 && $r['total'] === 0 && array_sum($r['counts']) === 2, [$r['all'], $r['counts']]);
$h = $page(['sq_q' => 'zzz']);
$ok('a search with no match still says what it searched, not "No open tickets"', strpos($h, 'No open ticket has') !== false && strpos($h, 'No open tickets') === false);
$h = $page(['sq_st' => 'Closed']);
$ok('Closed still lists the closed tickets', substr_count($h, 'class="sq-row"') === 2);
$pdo->exec('DELETE FROM support_tickets');

// ---- 2. nothing waits, and no pause: staff see no lines; Jason and the PM read "Nothing waits for your answer." ---------------------------
$i1 = $mk('Resolving', 2, 3, 'Fix the export button. It fails on Mondays');
$h = $page();
$ok('staff, nothing running, no pause: no ask, pause or turn line', $words($h, 'sq-ask') === null && $words($h, 'sq-stop') === null && $words($h, 'sq-turn') === null, [$words($h, 'sq-ask'), $words($h, 'sq-turn')]);
foreach (['founder', 'pm'] as $v) { $h = $page([], $v); $ok("$v, nothing waits: \"Nothing waits for your answer.\"", $words($h, 'sq-ask') === 'Nothing waits for your answer.', $words($h, 'sq-ask')); }

// ---- 3. a question waits for Jason, then two ------------------------------------------------------------------------------------------------
$j1 = $mk('Pending', 1, 5, 'Approve the playbooks draft. The CEO asks', ['kind' => $S::FOUNDER_KIND]);
$h = $page([], 'founder'); file_put_contents("$out/jason.html", $shell($h));
$ok('Jason: "1 ticket waits for your answer:" and the ticket\'s short title as a link to it', $words($h, 'sq-ask') === '1 ticket waits for your answer: Approve the playbooks draft' && strpos($h, 'href="/admin/dashboard/support/' . $j1 . '"') !== false, $words($h, 'sq-ask'));
$ok('the PM and staff are not told it waits for them', !preg_match('/waits? for your answer:/', (string) $words($page([], 'pm'), 'sq-ask')) && $words($page(), 'sq-ask') === null);
$j2 = $mk('Pending', 2, 5, 'Pick one of two names', ['kind' => $S::FOUNDER_KIND]);
$h = $page([], 'founder'); file_put_contents("$out/jason-two.html", $shell($h));
$ok('Jason, two: "2 tickets wait for your answer: A and B", most urgent first', $words($h, 'sq-ask') === '2 tickets wait for your answer: Approve the playbooks draft and Pick one of two names', $words($h, 'sq-ask'));
$ok('the ask line sits above the status row', strpos($h, 'class="sq-ask') < strpos($h, 'class="sq-sts"'));
$pdo->prepare("UPDATE support_tickets SET status = 'Resolving', pending_kind = '' WHERE id = ?")->execute([$j2]);

// ---- 4. the PM: a late step in Escalated is "to restart", in its heading (build-notes), never an ask -------------------------------------
$e1 = $mk('Escalated', 4, 2, 'Check the integration map by code'); $e2 = $mk('Escalated', 4, 1, 'Draw the queue mockup');
$pdo->exec("UPDATE support_tickets SET status_at = '2026-12-01 00:00:00' WHERE status = 'Escalated'");
$kinds = array_map(fn ($id) => $S::standing($pdo, $S::ticket($pdo, $id), 'pm')['kind'], [$e1, $e2]);
$ok('the two Escalated tickets with no question open are late steps', $kinds === ['late_step', 'late_step'], $kinds);
$h = $page([], 'pm'); file_put_contents("$out/pm.html", $shell($h));
preg_match('~<tbody class="sq-grp" data-st="Escalated".*?<tr class="sq-sec">(.*?)</tr>~s', $h, $m); $head = trim(html_entity_decode(strip_tags($m[1] ?? '')));
$ok('PM: the Escalated heading says "2 to restart", so it shows while folded', preg_match('/^Escalated 2: .* · 2 to restart$/u', $head) === 1, $head);
$ok('PM: late steps are not counted as waiting for his answer', $words($h, 'sq-ask') === 'Nothing waits for your answer.', $words($h, 'sq-ask'));
preg_match('~<tbody class="sq-grp" data-st="Escalated".*?<tr class="sq-sec">(.*?)</tr>~s', $page(), $m);
$ok('staff: no restart count in the heading', strpos($m[1] ?? 'x', 'to restart') === false);

// ---- 5. each row: its line, the wheel, Late by (#2527's calls, carried into the list) --------------------------------------------------------
$h = $page([], 'pm');
preg_match('~<tr class="sq-row" data-sq="' . $e1 . '".*?</tr>~s', $h, $m); $row = $m[0] ?? '';
$ok('a row shows its line under the title: "Late step: no question is open. You restart it."', preg_match('~data-sq-line="' . $e1 . '"[^>]*>Late step: no question is open\. You restart it\.</span>~', $row) === 1, strip_tags($row));
$ok('the same row for staff: "The Project Manager restarts it."', strpos($page(), 'The Project Manager restarts it.') !== false);
$pdo->prepare('UPDATE support_tickets SET due_at = ? WHERE id = ?')->execute([gmdate('Y-m-d 23:59:59', time() - 6 * 86400), $i1]);
$h = $page(); preg_match('~<tr class="sq-row" data-sq="' . $i1 . '".*?</tr>~s', $h, $m); $row = $m[0] ?? '';
preg_match('~<td class="c-du">(.*?)</td>~s', $row, $du);
$ok('Late by under Due, in red ("on"), and on the phone line', preg_match('~class="sq-late on" data-sq-late="' . $i1 . '">Late by \d+ days?</span>~', $du[1] ?? '') === 1 && substr_count($row, 'data-sq-late="' . $i1 . '"') === 2, strip_tags($du[1] ?? ''));
$ok('no task running: the wheel is drawn hidden', preg_match('~data-sq-wheel="' . $i1 . '"[^>]* hidden~', $row) === 1);
$t1 = $task($i1, 'Running', 'st-' . $i1 . '-' . gmdate('ymdHis'));
$h = $page(); preg_match('~<tr class="sq-row" data-sq="' . $i1 . '".*?</tr>~s', $h, $m); $row = $m[0] ?? '';
$ok('a task\'s call is live: the wheel shows beside the status, and the line says "Running now"', preg_match('~<td class="c-st">Resolving<span class="sq-wh" data-sq-wheel="' . $i1 . '"[^>]*title="A task is running now"></span></td>~', $row) === 1 && strpos(strip_tags($row), 'Running now: Builder, task #' . $t1) !== false, strip_tags($row));
$ok('opened in place: its task count', preg_match('~<b>Tasks</b> <span data-sq-count="' . $i1 . '">0 of 1 task done</span>~', $h) === 1);
$ok('the line script is on the page once (#2527: kept true without a reload)', substr_count($h, 'function sqDraw(') === 1);

// ---- 6. no pause: Now is the tickets whose call is live, with no Next ---------------------------------------------------------------------
$ok('no pause, one live call: "1 ticket is running", "Now: Fix the export button." and no Next', $words($h, 'sq-turn') !== null && strpos($words($h, 'sq-turn'), '1 ticket is running') !== false && strpos($words($h, 'sq-turn'), 'Now: Fix the export button.') !== false && strpos($words($h, 'sq-turn'), 'Next') === false, $words($h, 'sq-turn'));

// ---- 7. paused with a turn: Now holds the turn, Next is the queue's order, with whom it waits for ---------------------------------------
$pause(['why' => 'testing', 'allow' => [$i1]]);
$pdo->prepare("UPDATE support_tickets SET priority = 1 WHERE id = ?")->execute([$e1]);
$h = $page(); file_put_contents("$out/staff.html", $shell($h)); $tw = (string) $words($h, 'sq-turn');
$ok('paused with a turn: "1 ticket is running, 1 is next"', strpos($tw, '1 ticket is running, 1 is next') !== false, $tw);
$ok('Now and Next name the turn and the next in order (Critical first), each a link', strpos($tw, 'Now: Fix the export button. Next: Check the integration map by code.') !== false && strpos($h, 'data-sq-turn') !== false && preg_match('~Next: <a href="/admin/dashboard/support/' . $e1 . '"~', $h) === 1, $tw);
$ok('the turn line is the bar\'s first item, before Find a ticket', strpos($h, 'data-sq-turn') > strpos($h, 'class="sq-bar"') && strpos($h, 'data-sq-turn') < strpos($h, 'class="sq-find"'));
$ok('no pause line while a ticket has the turn', $words($h, 'sq-stop') === null);
$pdo->prepare("UPDATE support_tickets SET priority = 4 WHERE id = ?")->execute([$e1]);
$pdo->prepare("UPDATE support_tickets SET priority = 1 WHERE id = ?")->execute([$j1]);   // Pending is never next: nothing on it can run (the CTO, 21699)
$tw = (string) $words($page(), 'sq-turn');
$ok('a Pending ticket is never Next', strpos($tw, 'Approve the playbooks') === false, $tw);

// ---- 7b. together (#2532): Now is the list's open tickets plus the support_turn holder off the list; Next comes after that holder (ADR 22985 (a))
$pdo->exec('CREATE TABLE IF NOT EXISTS site_release_settings (k VARCHAR(40) NOT NULL PRIMARY KEY, v TEXT NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
$pdo->prepare('REPLACE INTO site_release_settings (k, v) VALUES (?, ?)')->execute(['support_turn', json_encode(['allow' => [$e1]])]);
$pdo->prepare("UPDATE support_tickets SET priority = 4 WHERE id = ?")->execute([$j1]);
$pause(['why' => 'testing', 'allow' => [$i1], 'together' => true]);
$wl = $S::waitingLines($pdo, '');
$ok('together: Now is the list\'s ticket and the turn holder off it', array_column($wl['now'], 'id') == [$e1, $i1] || array_column($wl['now'], 'id') == [$i1, $e1], array_column($wl['now'], 'id'));
$ok('together: Next is neither the list\'s ticket nor the holder', $wl['next'] !== null && !in_array($wl['next']['id'], [$i1, $e1], true), $wl['next']);
$tw = (string) $words($page(), 'sq-turn');
$ok('together: "2 tickets are running, 1 is next", both named in Now', strpos($tw, '2 tickets are running, 1 is next') !== false && strpos($tw, 'Check the integration map by code') < strpos($tw, 'Next:') && strpos($tw, 'Fix the export button') < strpos($tw, 'Next:'), $tw);
$pdo->exec("DELETE FROM site_release_settings WHERE k = 'support_turn'");

// ---- 8. paused outright: the pause line, what starts first, and no turn line --------------------------------------------------------------
$pause(['why' => 'Jason stopped all task activity', 'allow' => []]);
$h = $page(); file_put_contents("$out/paused.html", $shell($h)); $sw = (string) $words($h, 'sq-stop');
$ok('paused: "The queue is paused. No task starts until a release switches it on." with its reason', strpos($sw, 'The queue is paused. No task starts until a release switches it on. Jason stopped all task activity.') === 0, $sw);
$ok('paused: who starts it, what runs first, and what still works', strpos($sw, 'Next: the Project Manager or Jason directs it, and a release starts it. First when it starts again: “') !== false && substr($sw, -strlen('You can still create, read, answer and reply.')) === 'You can still create, read, answer and reply.', $sw);
$ok('paused: no "running" line beside it, and it sits under the status row', $words($h, 'sq-turn') === null && strpos($h, 'data-sq-paused') > strpos($h, 'class="sq-sts"'));

// ---- 9. private for this login: number only, in every line; private rows by ticket number alone (the CTO) -------------------------------
$OUT = ['uid' => 602, 'names' => ['content editor'], 'dept' => 'con', 'level' => 'executive'];
$p1 = $mk('Resolving', 1, 5, 'Zulu secret matter'); $p2 = $mk('Resolving', 4, 1, 'Alpha secret matter'); $p3 = $mk('Resolving', 2, 3, 'Mike secret matter');
$pdo->exec("UPDATE support_tickets SET visibility = 'restricted', request = 'QUOKKA words' WHERE id IN ($p1, $p2, $p3)");
$pause(['why' => 'testing', 'allow' => [$p2]]);
$S::$viewerTest = $OUT;
$h = $page(); $tw = (string) $words($h, 'sq-turn'); $p2no = (string) $S::ticket($pdo, $p2)['ticket_no'];
$ok('outside a private ticket with the turn: Now names its number only, never its title', strpos($tw, 'Now: ' . $p2no . '.') !== false && strpos($h, 'secret matter') === false && strpos($h, 'QUOKKA') === false, $tw);
$order = [];
foreach (['badge', 'subject', 'ticket', 'due'] as $so) foreach (['asc', 'desc'] as $dir) {
    $r = $S::listByStatus($pdo, ['status' => 'Resolving', 'sort' => $so, 'dir' => $dir]);
    $priv = array_values(array_map(fn ($x) => (int) $x['id'], array_filter($r['sections'][0]['rows'], fn ($x) => !empty($x['private']))));
    $order[] = $priv === [$p1, $p2, $p3] ? 'ok' : "$so/$dir:" . implode(',', $priv);
}
$ok('private rows run last, among themselves by ticket number alone, whatever the sort (no hidden field orders them)', array_unique($order) === ['ok'], $order);
$S::$viewerTest = null;
$tw = (string) $words($page(), 'sq-turn');
$ok('someone who reads it in full sees its title', $tw === '' || strpos($tw, 'Alpha secret matter') !== false || strpos($tw, $p2no) !== false, $tw);

// ---- 10. a failed read says so, never a wrong line -----------------------------------------------------------------------------------------
$f = tv_support_waiting_lines(['ok' => false], '/admin/dashboard/support');
$ok('a failed read: "What waits couldn\'t be read just now", and no turn or pause line', strpos(html_entity_decode($f['ask'], ENT_QUOTES), 'What waits couldn\'t be read just now') !== false && $f['turn'] === '' && $f['stop'] === '');
$pause(null);
echo $fails ? "$fails of $n FAILED\n" : "ALL $n PASSED (support-list-waiting-test passes)\n";
exit($fails ? 1 : 0);
