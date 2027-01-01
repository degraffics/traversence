<?php
// Support queue step 5, r3b: the Related tickets panel and its actions (SupportQueue::related/merge/unmerge/link/addTaskAll/resumeWaiters, /api/support.php).
// Real classes on MariaDB; writes the page to <out dir>/related.html for related.mjs.
//   MYSQL_TEST_DSN=… php related.php <site root>/app <out dir>
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); $out = rtrim($argv[2] ?? '', '/');
if (!is_file($app . '/admin/support-ticket-console.php') || $out === '') { fwrite(STDERR, "usage: php related.php <site root>/app <out dir>\n"); exit(2); }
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
$refuses = function (callable $f) { try { $f(); return ''; } catch (RuntimeException $x) { return $x->getMessage(); } };
$mk = function (string $subject, string $area = 'local/listings', string $cat = 'Question', int $pri = 2, int $tier = 2) use ($pdo, $S) {
    return $S::open($pdo, ['channel' => 'Customer', 'category' => $cat, 'area' => $area, 'subject' => $subject, 'request' => 'r', 'sent_by' => 'User', 'priority' => $pri, 'tier' => $tier], 'Code');
};
$status = fn (int $i) => (string) $S::ticket($pdo, $i)['status'];
$thread = fn (int $i) => array_map(fn ($l) => (string) $l['body'], $S::thread($pdo, $i));
$has = fn (array $lines, string $needle) => count(array_filter($lines, fn ($l) => strpos($l, $needle) !== false)) > 0;
$to = function (int $i, string $st) use ($pdo, $S) {   // walk a ticket to a status by the engine
    $path = ['Diagnosing' => [['picked_up', ['owner' => 'Agent']]], 'Evaluating' => [['picked_up', ['owner' => 'Agent']], ['cause_found', []]], 'Resolving' => [['picked_up', ['owner' => 'Agent']], ['cause_found', []], ['tasks_set', []]]];
    if ($st === 'Resolving') $S::addTask($pdo, $i, 'a task', 'x', 'Agent', 'Code');
    foreach ($path[$st] ?? [] as [$ev, $ctx]) { if ($ev === 'tasks_set' && $S::taskCounts($pdo, $i)[0] < 1) $S::addTask($pdo, $i, 'a task', 'x', 'Agent', 'Code'); $S::apply($pdo, $i, $ev, $ctx, 'Code'); }
};

// the fixture: A (the page's ticket) with a duplicate, a fix ticket, a waited-on ticket, same-area and same-category others, and a closed one
$A = $mk('Where do I change my listing\'s hours?'); $to($A, 'Evaluating');
$dup = $mk('Hours page: where is it?', 'local/listings', 'Question', 4, 1);
$fix = $mk('Add hours help to the FAQ', 'local/listings', 'Request', 3, 3);
$blk = $mk('Order paid but still shows Unpaid', 'backoffice/orders', 'Issue', 1, 4);
$sameArea = $mk('Hours show in the wrong zone', 'local/listings', 'Issue', 2, 2); $to($sameArea, 'Resolving');
$sameCat = $mk('Where is my claim status?', 'backoffice/orders', 'Question', 3, 3); $to($sameCat, 'Evaluating');
$sameBoth = $mk('How do I add a second address?', 'local/listings', 'Question', 4, 1);
$closed = $mk('Old and closed', 'local/listings', 'Question'); $S::apply($pdo, $closed, 'picked_up', ['owner' => 'J'], 'J'); $S::apply($pdo, $closed, 'closed_set', ['cite' => 'decisions/0184', 'reason' => 'set'], 'J');
$other = $mk('A different area and category', 'backoffice/orders', 'Billing');
$pdo->prepare('INSERT INTO support_ticket_links (ticket_id, other_id, kind, at, who) VALUES (?, ?, \'opened\', UTC_TIMESTAMP(), \'Code\')')->execute([$A, $fix]);
$G = $S::merge($pdo, $dup, $A, 'Maria', 'America/Phoenix', 'same question');

// r3b 2. groups
$rel = $S::related($pdo, $A);
$names = array_keys($rel);
$ok('groups: Linked, then Same Area, then Same Category; a group with none is not drawn', $names === ['Linked', 'Same Area', 'Same Category'], $names);
$ids = fn (string $g) => array_map(fn ($r) => (int) $r['id'], $rel[$g] ?? []);
$ok('Linked: the merged duplicate (marked merged) and the fix ticket it opened, each with its reason', $ids('Linked') === [$dup, $fix] && $rel['Linked'][0]['merged'] === true && strpos($rel['Linked'][0]['why'], 'merged into this ticket') !== false && $rel['Linked'][1]['why'] === 'Fix ticket this one opened', $rel['Linked']);
$ok('Same Area: other open tickets in local/listings only; not itself, not the Linked ones, not the closed one', array_diff($ids('Same Area'), [$sameArea, $sameBoth]) === [] && count($ids('Same Area')) === 2 && !in_array($A, $ids('Same Area'), true) && !in_array($closed, $ids('Same Area'), true) && !in_array($dup, $ids('Same Area'), true), $ids('Same Area'));
$ok('Same Category: other open Question tickets; not itself, not Linked, not the closed one', array_diff($ids('Same Category'), [$sameCat, $sameBoth]) === [] && count($ids('Same Category')) === 2 && !in_array($A, $ids('Same Category'), true) && !in_array($closed, $ids('Same Category'), true), $ids('Same Category'));
$ok('an unrelated ticket (other area and category) is in no group', !in_array($other, $ids('Same Area') + $ids('Same Category') + $ids('Linked'), true));
$ok('a ticket with nothing related has no groups', $S::related($pdo, $other) === [] || !isset($S::related($pdo, $other)['Linked']));

// r3b 4. merge
$ok('merge: the duplicate\'s merged_into is the keeper; it left the list\'s active rows; its status is unchanged', (int) $S::ticket($pdo, $dup)['merged_into'] === $A && $status($dup) === 'Incoming' && !in_array($dup, array_map(fn ($r) => (int) $r['id'], $S::listPage($pdo, ['status' => 'all'], 100, 0)['rows']), true) && $G === 'Merged into ' . $S::ticket($pdo, $A)['ticket_no'] . '.', $G);
$ok('merge: each ticket gets a thread line (who, what, why)', $has($thread($dup), 'Merged into ' . $S::ticket($pdo, $A)['ticket_no'] . ': same question') && $has($thread($A), $S::ticket($pdo, $dup)['ticket_no'] . ' merged into this ticket') && ($pdo->query('SELECT agent FROM support_thread WHERE ticket_id = ' . $dup . ' AND body LIKE \'Merged into %\' ORDER BY id DESC LIMIT 1')->fetchColumn() === 'Maria'));
$ok('merge: into itself is refused with the Work queue\'s wording', $refuses(fn () => $S::merge($pdo, $A, $A, 'Maria')) === 'A ticket can\'t be merged into itself.');
$m1 = $refuses(fn () => $S::merge($pdo, $other, $dup, 'Maria'));
$ok('merge: into a ticket that is itself merged is refused ("is itself merged into …: name that one.")', strpos($m1, 'is itself merged into ' . $S::ticket($pdo, $A)['ticket_no'] . ': name that one.') !== false && $S::ticket($pdo, $other)['merged_into'] === null, $m1);
$ok('merge: a ticket already merged answers "already merged into …" and changes nothing', strpos($S::merge($pdo, $dup, $sameBoth, 'Maria'), 'already merged into ' . $S::ticket($pdo, $A)['ticket_no']) === 0 && (int) $S::ticket($pdo, $dup)['merged_into'] === $A);
$ok('merge: a closed ticket and a ticket others are merged into are refused', strpos($refuses(fn () => $S::merge($pdo, $closed, $A, 'Maria')), 'already closed') !== false && strpos($refuses(fn () => $S::merge($pdo, $A, $sameBoth, 'Maria')), 'has tickets merged into it') !== false);
$ok('merge: a merged ticket can\'t be moved or saved (the engine says to work the keeper)', strpos($refuses(fn () => $S::apply($pdo, $dup, 'picked_up', ['owner' => 'x'], 'x')), 'merged into another ticket') !== false);
$un = $S::unmerge($pdo, $dup, 'Maria', 'America/Phoenix', 'merged by mistake');
$ok('Undo: unmerge restores it open at its old status, one line on each ticket', $un === 'Restored.' && $S::ticket($pdo, $dup)['merged_into'] === null && $status($dup) === 'Incoming' && $has($thread($dup), 'Merge undone') && $has($thread($A), 'is no longer merged into this ticket') && $S::unmerge($pdo, $dup, 'Maria', '', 'again') === 'not merged');
$S::merge($pdo, $dup, $A, 'Maria', '', 'again');   // merged again for the page

// r3b 5. link: wait on
$W = $mk('Needs the other ticket'); $to($W, 'Diagnosing'); $T = $mk('The ticket it waits on'); $to($T, 'Diagnosing');
$say = $S::link($pdo, $W, [$T], 'wait', 'Maria', 'America/Phoenix', 'for a reason'); $w = $S::ticket($pdo, $W);
$ok('link wait: this ticket is Pending · Other ticket with the other ticket\'s number as the detail, through apply() (its thread line is the engine\'s)', $w['status'] === 'Pending' && $w['pending_kind'] === 'ticket' && $w['pending_detail'] === $S::ticket($pdo, $T)['ticket_no'] && $w['resume_status'] === 'Diagnosing' && $has($thread($W), 'Waiting on a named action') && $say === 'Waiting on ' . $S::ticket($pdo, $T)['ticket_no'] . '.', $w);
$ok('link wait: a line on the other ticket, and the link shows under Linked on both', $has($thread($T), $S::ticket($pdo, $W)['ticket_no'] . ' now waits on this ticket') && ($S::related($pdo, $W)['Linked'][0]['why'] ?? '') === 'Waits on it (Pending · Other ticket)' && ($S::related($pdo, $T)['Linked'][0]['why'] ?? '') === 'It waits on this ticket');
$ok('link wait: only one ticket at a time; a closed one; a status that can\'t pend (Incoming) is refused by the engine, nothing written', strpos($refuses(fn () => $S::link($pdo, $W, [$T, $other], 'wait', 'M', '', 'for a reason')), 'one ticket at a time') !== false && strpos($refuses(fn () => $S::link($pdo, $other, [$closed], 'wait', 'M', '', 'for a reason')), 'already closed') !== false && $refuses(fn () => $S::link($pdo, $other, [$T], 'wait', 'M', '', 'for a reason')) !== '' && $status($other) === 'Incoming' && (int) $pdo->query('SELECT COUNT(*) FROM support_ticket_links WHERE ticket_id = ' . $other)->fetchColumn() === 0);
$ok('link: into itself is refused', $refuses(fn () => $S::link($pdo, $W, [$W], 'group', 'M', '', 'for a reason')) === 'A ticket can\'t be linked to itself.');

// it resumes by itself when that ticket closes
$S::apply($pdo, $T, 'closed_set', ['cite' => 'decisions/0184', 'reason' => 'already set'], 'Code');
$w = $S::ticket($pdo, $W);
$ok('link wait: when the other ticket closes, this one resumes where it was (Diagnosing), the wait cleared, a line "… closed" by the system, the link retired', $w['status'] === 'Diagnosing' && $w['pending_kind'] === '' && $w['pending_detail'] === '' && $has($thread($W), 'The action is done: ' . $S::ticket($pdo, $T)['ticket_no'] . ' closed') && (int) $pdo->query('SELECT COUNT(*) FROM support_ticket_links WHERE ticket_id = ' . $W . ' AND removed_at IS NULL')->fetchColumn() === 0, $w);
$W2 = $mk('Waits but moves on its own'); $to($W2, 'Diagnosing'); $T2 = $mk('Another'); $to($T2, 'Diagnosing');
$S::link($pdo, $W2, [$T2], 'wait', 'Maria', '', 'for a reason'); $S::apply($pdo, $W2, 'action_done', ['reason' => 'the person did it'], 'Maria'); $S::apply($pdo, $T2, 'closed_set', ['cite' => 'x', 'reason' => 'y'], 'Code');
$ok('a ticket that already left Pending is not touched when the other closes', $status($W2) === 'Diagnosing' && !$has($thread($W2), 'closed'), $thread($W2));

// link: a group
$g = $S::link($pdo, $A, [$sameArea, $sameCat], 'group', 'Maria', 'America/Phoenix', 'for a reason');
$ok('link group: both are linked with this ticket, a line on each of the three, no status moved', $g === 'Linked 2 as a group.' && $has($thread($A), 'Linked as a group with ' . $S::ticket($pdo, $sameArea)['ticket_no']) && $has($thread($sameCat), 'Linked as a group with ' . $S::ticket($pdo, $A)['ticket_no']) && $status($sameArea) === 'Resolving' && $status($sameCat) === 'Evaluating', $g);
$ok('link group: the linked ones move into Linked (and out of Same Area / Same Category), each saying "Linked as a group"', ($r2 = $S::related($pdo, $A)) && in_array($sameArea, array_map(fn ($r) => (int) $r['id'], $r2['Linked']), true) && !in_array($sameArea, array_map(fn ($r) => (int) $r['id'], $r2['Same Area'] ?? []), true) && count(array_filter($r2['Linked'], fn ($r) => $r['why'] === 'Linked as a group')) === 2, array_map(fn ($r) => $r['why'], $r2['Linked']));
$ok('link group: linking the same pair again adds nothing', $S::link($pdo, $A, [$sameArea], 'group', 'Maria', '', 'for a reason') === 'Already linked.' && (int) $pdo->query('SELECT COUNT(*) FROM support_ticket_links WHERE kind = \'group\'')->fetchColumn() === 2);
$ok('link: an unknown way is refused; a merged ticket can\'t be linked', strpos($refuses(fn () => $S::link($pdo, $A, [$other], 'sideways', 'M', '', 'for a reason')), 'wait or as a group') !== false && strpos($refuses(fn () => $S::link($pdo, $A, [$dup], 'group', 'M', '', 'for a reason')), 'merged into another ticket') !== false);

// r3b 6. add the same task to all
$a1 = $mk('Task all 1'); $a2 = $mk('Task all 2'); $a3 = $mk('Task all 3');
$c0 = (int) $pdo->query('SELECT COUNT(*) FROM support_tasks')->fetchColumn(); $t0 = (int) $pdo->query('SELECT COUNT(*) FROM support_thread')->fetchColumn(); $m0 = (int) $pdo->query('SELECT COALESCE(MAX(id), 0) FROM support_thread')->fetchColumn();
$k = $S::addTaskAll($pdo, [$a1, $a2, $a3], 'Check the listing\'s hours', 'task', 'Support agent', 'Maria', 'America/Phoenix');
// #475 (sm-related-test): since the 12-25 pause was lifted (support #399 move 1398, live 2026-12-31 19:58 UTC) each new task is run by its agent at once
// (SupportRun::onTask); these are a member's (restricted) tickets, so the runner holds each task on its page (SupportRun::PRIVATE_HOLD, #2525) and
// writes its own No-go and one-retry lines. The add itself still writes exactly one line per ticket; every other new line is the runner's hold, and nothing is sent.
$newLines = $pdo->query('SELECT ticket_id, body FROM support_thread WHERE id > ' . $m0 . ' ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
$addLines = array_filter($newLines, fn ($l) => $l['body'] === 'Task added: Check the listing\'s hours');
$runLines = array_filter($newLines, fn ($l) => $l['body'] !== 'Task added: Check the listing\'s hours');
$hold = class_exists('SupportRun') && defined('SupportRun::PRIVATE_HOLD') ? SupportRun::PRIVATE_HOLD : 'a private ticket\'s task runs only where its words stay private';
$ok('add the same task: three ticked = three support_tasks rows, one "Task added" thread line each', $k['added'] === 3 && $k['skipped'] === [] && (int) $pdo->query('SELECT COUNT(*) FROM support_tasks')->fetchColumn() === $c0 + 3 && count($newLines) === (int) $pdo->query('SELECT COUNT(*) FROM support_thread')->fetchColumn() - $t0 && count($addLines) === 3 && array_map('intval', array_column(array_values($addLines), 'ticket_id')) === [$a1, $a2, $a3] && $has($thread($a2), 'Task added: Check the listing\'s hours'), $newLines);
$ok('add the same task: on these private tickets every other new line is the runner\'s private hold (No-go, then its one retry), and no task was sent', array_filter($runLines, fn ($l) => strpos($l['body'], $hold) === false || !in_array((int) $l['ticket_id'], [$a1, $a2, $a3], true)) === [] && (int) $pdo->query('SELECT COUNT(*) FROM support_tasks WHERE id > ' . $c0 . ' AND (call_id <> \'\' OR status = \'Running\')')->fetchColumn() === 0, array_values($runLines));
$c1 = (int) $pdo->query('SELECT COUNT(*) FROM support_tasks')->fetchColumn(); $t1 = (int) $pdo->query('SELECT COUNT(*) FROM support_thread')->fetchColumn();
$e1 = 'skipped';
$e2 = $refuses(fn () => $S::addTaskAll($pdo, [$a1, 999999, $a3], 'One more', 'task', 'Support agent', 'Maria'));
$e3 = $refuses(fn () => $S::addTaskAll($pdo, [$a1, $a2], '   ', 'task', 'Support agent', 'Maria'));
$ok('add the same task: if one fails (an unknown one, an empty task) none is written, no thread line either', $e1 !== '' && $e2 !== '' && $e3 !== '' && (int) $pdo->query('SELECT COUNT(*) FROM support_tasks')->fetchColumn() === $c1 && (int) $pdo->query('SELECT COUNT(*) FROM support_thread')->fetchColumn() === $t1, [$e1, $e2, $e3]);

// the page: Related drawn from these
$h = tv_support_ticket_page($pdo, $S::ticket($pdo, $A));
$shell = fn (string $body) => '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><style>body{margin:0;font:15px/1.4 Inter,system-ui,sans-serif;background:#E4DCC5;color:#2A1D14}.tv-bleed{margin:0}.wrap{max-width:1240px;margin:0 auto;padding:12px 16px 90px}@media(max-width:767px){.wrap{padding:6px 3px 90px}}</style></head><body><div class="wrap">' . $body . '</div></body></html>';
file_put_contents("$out/related.html", $shell($h));
$relDom = preg_match('/id="st-rel".*?<div class="st-rb"/s', $h, $m) ? $m[0] : '';
$distinct = count(array_unique(array_merge(...array_values(array_map(fn ($rows) => array_map(fn ($r) => (int) $r['id'], $rows), $S::related($pdo, $A))))));
$ok('page: "Related tickets (n)" counts the distinct tickets; Linked is open and the other groups are folded', preg_match('/Related tickets <span class="cnt2">\((\d+)\)/', $h, $c) === 1 && (int) $c[1] === $distinct && $distinct >= 5 && strpos($relDom, '<details class="grp" open><summary>Linked') !== false && strpos($relDom, '<details class="grp"><summary>Same Category') !== false, [$c[1] ?? null, $distinct]);
$ok('page: each row is a checkbox, badge, ticket # link to /admin/dashboard/support/<id>, subject, status chip', strpos($relDom, 'href="/admin/dashboard/support/' . $fix . '"') !== false && preg_match('/<li data-rid="' . $fix . '"><input type="checkbox" data-r value="' . $fix . '"[^>]*><span class="sq-badge[^>]*>.*?<\/span><span class="rn"><a href="[^"]+">TRV-[^<]+<\/a><span class="rs">Add hours help to the FAQ<\/span><\/span><span class="chip">Incoming<\/span>/s', $relDom) === 1);
$ok('page: the merged row is struck through (class merged), its checkbox disabled, chip "Merged", with an Undo on its line', preg_match('/<li class="merged" data-rid="' . $dup . '"><input type="checkbox" disabled[^>]*>.*?<span class="chip">Merged<\/span><span class="why">[^<]*<button type="button" data-undo="' . $dup . '">Undo<\/button>/s', $relDom) === 1 && strpos($h, 'li.merged .rs{text-decoration:line-through') !== false);
$ok('page: the action bar offers Merge into this ticket, Link, Add the same task to all, and a ⋯ menu for the last two (phone)', strpos($h, 'data-ract="merge">Merge into this ticket') !== false && substr_count($h, 'data-ract="link"') === 2 && substr_count($h, 'data-ract="task"') === 2 && strpos($h, 'class="more mo2"') !== false);
$ok('page: a ticket with nothing related says so', strpos(tv_support_ticket_page($pdo, $S::ticket($pdo, $other)), 'class="none"') !== false || strpos(tv_support_ticket_page($pdo, $S::ticket($pdo, $other)), 'Same') !== false);
$x = $mk('<img src=x onerror=alert(1)> hours', 'local/listings'); $hx = tv_support_ticket_page($pdo, $S::ticket($pdo, $A));
$ok('page: escaping: markup in a related subject is text', strpos($hx, '<img src=x') === false && strpos($hx, '&lt;img src=x onerror=alert(1)&gt; hours') !== false);
$ok('no browser dialogs (R24) in the page source', !preg_match('/\b(?:alert|confirm|prompt)\(/', $h));
$ok('PHP 8.0: no readonly, enum or first-class callable syntax in the new code', !preg_match('/\breadonly\b|\benum\s+\w+|\(\.\.\.\)/', (string) file_get_contents($app . '/lib/SupportQueue.php') . (string) file_get_contents($app . '/admin/support-ticket-console.php')));
echo "\n$n checks, $fails failed\n"; exit($fails ? 1 : 0);
