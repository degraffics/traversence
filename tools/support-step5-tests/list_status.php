<?php
// #2526 (support queue release 2a): the list by status. Real classes on MariaDB; renders the list for each status, sort and filter, checks the
// words a person sees, and writes pages to <out dir> for list_status.mjs (Chromium at 1280 and 390: folds, search, phone).
//   MYSQL_TEST_DSN=… php list_status.php <site root>/app <out dir>
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); $out = rtrim($argv[2] ?? '', '/');
if (!is_file($app . '/admin/support-console.php') || $out === '') { fwrite(STDERR, "usage: php list_status.php <site root>/app <out dir>\n"); exit(2); }
require_once __DIR__ . '/../test-db.php';
$dsn = getenv('MYSQL_TEST_DSN') ?: ''; if ($dsn === '') { fwrite(STDERR, "set MYSQL_TEST_DSN\n"); exit(2); }
putenv('TV_TEST=1'); @mkdir($out, 0777, true);
require_once $app . '/admin/widgets.php'; require_once $app . '/lib/SupportQueue.php'; require_once $app . '/admin/support-console.php'; SupportQueue::$follow = false;
$pdo = new PDO($dsn, getenv('MYSQL_TEST_USER') ?: 'root', getenv('MYSQL_TEST_PASS') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
foreach (['support_tickets_x', 'support_tickets', 'support_ticket_seq', 'support_tasks', 'support_thread', 'support_ticket_links'] as $t) $pdo->exec('DROP TABLE IF EXISTS ' . $t);
SupportQueue::reset();
$fails = 0; $n = 0;
$ok = function (string $name, bool $c, $got = null) use (&$fails, &$n) { $n++; echo ($c ? 'PASS ' : 'FAIL ') . $name . (!$c && $got !== null ? ' — ' . mb_substr(json_encode($got, JSON_UNESCAPED_UNICODE), 0, 400) : '') . "\n"; if (!$c) $fails++; };
$page = function (array $get = []) use ($pdo) { $_GET = $get; return tv_support_status_list($pdo); };
$S = 'SupportQueue';
$shell = fn (string $body) => '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><style>body{margin:0;font:15px/1.4 Inter,system-ui,sans-serif;background:#E4DCC5;color:#2A1D14}.tv-bleed{margin:0}.wrap{max-width:1240px;margin:0 auto;padding:12px 16px}@media(max-width:767px){.wrap{padding:6px 3px}}</style></head><body><div class="wrap">' . $body . '</div></body></html>';

// ---- empty, and a failed read ---------------------------------------------------------------------------------------------------------------
$h = $page(); file_put_contents("$out/empty.html", $shell($h));
$ok('empty: "No open tickets" and the status row with every count 0', strpos($h, 'No open tickets') !== false && substr_count($h, '<b>0</b>') === 9);

// ---- a queue in every status ------------------------------------------------------------------------------------------------------------------
$mk = function (string $status, int $pri, int $tier, string $subject, array $o = []) use ($pdo, $S) {
    $id = $S::open($pdo, $o + ['channel' => 'Staff', 'category' => 'Issue', 'area' => 'backoffice/orders', 'subject' => $subject, 'request' => 'What happened', 'sent_by' => 'T', 'priority' => $pri, 'tier' => $tier], 'Tester');
    $pdo->prepare('UPDATE support_tickets SET status = ?, pending_kind = ?, assigned = ? WHERE id = ?')->execute([$status, $o['kind'] ?? '', $o['assigned'] ?? '', $id]);
    return $id;
};
$plan = ['Incoming' => 8, 'Diagnosing' => 0, 'Evaluating' => 1, 'Resolving' => 3, 'Escalated' => 6, 'Pending' => 2, 'Verifying' => 1, 'Resolved' => 2, 'Closed' => 2];
$k = 0;
foreach ($plan as $st => $cnt) for ($i = 0; $i < $cnt; $i++) { $k++; $mk($st, [4, 1, 3, 2][$k % 4], [1, 4, 2, 3, 5][$k % 5], "$st ticket $k: about the queue, item $k", ['category' => $S::CATEGORIES[$k % 4], 'assigned' => $k % 3 ? 'Project Manager' : '', 'kind' => $st === 'Pending' ? ($i === 0 ? 'founder' : 'requester') : '']); }
$mk('Incoming', 4, 1, 'Zebra crossing case. And a second sentence that is not the title');
$open = 8 + 1 + 1 + 3 + 6 + 2 + 1;

// reading what a person sees: the status row, the sections (heading words), the rows' words in order
$tabs = function (string $h): array { preg_match_all('~<a class="[^"]*" href="[^"]*"( aria-current="page")? data-sq-st="([^"]+)">([^<]+) <b>(\d+)</b></a>~', $h, $m, PREG_SET_ORDER); $o = []; foreach ($m as $x) $o[] = [$x[2], html_entity_decode(trim($x[3])), (int) $x[4], $x[1] !== '']; return $o; };
$secs = function (string $h): array { preg_match_all('~<tbody class="sq-grp" data-st="([^"]+)" data-n="(\d+)" data-rows="(\d+)">(.*?)</tbody>~s', $h, $m, PREG_SET_ORDER); $o = [];
    foreach ($m as $x) { preg_match('~<tr class="sq-sec"><th[^>]*>(.*?)</th></tr>~s', $x[4], $hd); preg_match_all('~<tr class="sq-row[^"]*" data-sq="(\d+)" data-st="[^"]+"( data-private="1")?>(.*?)</tr>~s', $x[4], $rr, PREG_SET_ORDER);
        $rows = []; foreach ($rr as $r) { $priv = $r[2] !== ''; $r[2] = $r[3]; preg_match('~<td class="c-st">([^<]*)~', $r[2], $cs); preg_match('~<td class="c-bd">.*?<span class="sq-pw">([^<]*)</span>~s', $r[2], $pw); preg_match('~aria-label="(Critical|Urgent|Due|Routine) ([IV]+)"~', $r[2], $bd); preg_match('~class="sq-ti"[^>]*>([^<]*)</a>~', $r[2], $ti); preg_match('~<td class="c-c">([^<]*)</td>~', $r[2], $cc); preg_match('~<td class="c-n">.*?<span class="sq-no">([^<]*)<b>([^<]*)</b>~s', $r[2], $no);
            $rows[] = ['id' => (int) $r[1], 'status' => explode(' · ', html_entity_decode($cs[1] ?? ''))[0], 'priority' => $pw[1] ?? '', 'tier' => $bd[2] ?? '', 'title' => html_entity_decode($ti[1] ?? ''), 'category' => $cc[1] ?? '', 'no' => ($no[1] ?? '') . ($no[2] ?? ''), 'private' => $priv, 'html' => $r[2]]; }
        $o[] = ['status' => $x[1], 'n' => (int) $x[2], 'head' => trim(html_entity_decode(strip_tags((string) preg_replace('~<a [^>]*>See all \d+</a>~', '', $hd[1] ?? '')))), 'rows' => $rows]; }
    return $o; };
$P = ['Critical' => 1, 'Urgent' => 2, 'Due' => 3, 'Routine' => 4]; $T = ['I' => 1, 'II' => 2, 'III' => 3, 'IV' => 4, 'V' => 5];
$inOrder = function (array $rows, string $sort, string $dir) use ($P, $T): bool {
    $rows = array_values(array_filter($rows, fn ($r) => empty($r['private'])));   // private rows have no words to sort by: they sit last (checked on their own below)
    for ($i = 1; $i < count($rows); $i++) { $a = $rows[$i - 1]; $b = $rows[$i];
        if ($sort === 'badge') { $ka = [$P[$a['priority']], -$T[$a['tier']]]; $kb = [$P[$b['priority']], -$T[$b['tier']]]; }
        else { $ka = [mb_strtolower($a[$sort === 'ticket' ? 'no' : ($sort === 'subject' ? 'title' : 'category')])]; $kb = [mb_strtolower($b[$sort === 'ticket' ? 'no' : ($sort === 'subject' ? 'title' : 'category')])]; }
        $c = $ka <=> $kb; if ($dir === 'desc') $c = -$c; if ($c > 0) return false; }
    return true; };

$h = $page(); file_put_contents("$out/all.html", $shell($h));
$tb = $tabs($h);
$ok('top row: All open, the seven open statuses in 0184 §2\'s order, then Resolved', array_column($tb, 0) === ['open', 'Incoming', 'Diagnosing', 'Evaluating', 'Resolving', 'Escalated', 'Pending', 'Verifying', 'Resolved'], array_column($tb, 0));
$cnt = array_combine(array_column($tb, 0), array_column($tb, 2));
$ok('top row: each count, 0 included; All open is the sum of the seven open statuses; no Closed tab', $cnt['open'] === $open && $cnt['Incoming'] === 9 && $cnt['Diagnosing'] === 0 && $cnt['Resolved'] === 2 && $cnt['open'] === array_sum(array_slice($cnt, 1, 7)), $cnt);
$ok('top row: All open is the current one as the list opens', $tb[0][3] && !in_array(true, array_column(array_slice($tb, 1), 3), true));
$sx = $secs($h);
$ok('All open: a heading for each open status with rows, in order; none for Diagnosing (0), none for Resolved or Closed', array_column($sx, 'status') === ['Incoming', 'Evaluating', 'Resolving', 'Escalated', 'Pending', 'Verifying'], array_column($sx, 'status'));
$allRows = array_merge(...array_map(fn ($s) => $s['rows'], $sx));
$ok('All open: no Resolved or Closed row, and each row sits in its own status\'s section (read from the row\'s words)', !array_filter($sx, fn ($s) => array_filter($s['rows'], fn ($r) => $r['status'] !== $s['status'])) && !array_filter($allRows, fn ($r) => in_array($r['status'], ['Resolved', 'Closed'], true)));
$ok('All open: the first 5 of each, See all N where there are more', count($sx[0]['rows']) === 5 && strpos($h, 'See all 9</a>') !== false && count($sx[3]['rows']) === 5 && strpos($h, 'See all 6</a>') !== false && strpos($h, 'See all 3') === false);
$headOk = true; foreach ($sx as $s) { $by = []; $q = $pdo->prepare("SELECT priority, COUNT(*) FROM support_tickets WHERE status = ? GROUP BY priority"); $q->execute([$s['status']]); foreach ($q->fetchAll(PDO::FETCH_KEY_PAIR) as $p => $c) $by[(int) $p] = (int) $c;
    if ($s['head'] !== $s['status'] . ' ' . $cnt[$s['status']] . ': ' . $S::statusSplit($by) || $s['n'] !== $cnt[$s['status']]) { $headOk = false; $ok('heading: ' . $s['status'], false, $s['head']); } }
$ok('each heading: its name, its count (equal to the top row\'s) and its split, which matches the rows\' priorities in the database', $headOk);
$ok('inside each status: priority, then the highest tier (read from the badge words)', !array_filter($sx, fn ($s) => !$inOrder($s['rows'], 'badge', 'asc')));
preg_match('~data-sq-foot[^>]*>([^<]*)<~', $h, $ft);
$ok('foot line: "N of M shown: the first 5 in each status"', ($ft[1] ?? '') === (array_sum(array_map(fn ($s) => count($s['rows']), $sx))) . ' of ' . $open . ' shown: the first 5 in each status', $ft[1] ?? '');
$ok('a fold button for each heading (aria-expanded, "Fold <status>"), and Fold all', substr_count($h, 'data-sq-fold="') === count($sx) && strpos($h, 'title="Fold Incoming"') !== false && strpos($h, 'data-sq-foldall>Fold all') !== false);
$ok('Status has only its filter, no sort link', !preg_match('~sq_sort=status~', $h) && strpos($h, 'aria-label="Filter status"') !== false);
$ok('the fold key carries this login and the saved folds hold status names only (the script filters to them)', strpos($h, '"tv-sq-fold:"+r.getAttribute("data-sq-me")') !== false && strpos($h, '/^[A-Z][a-z]+$/') !== false);

// ---- every status pressed, every column sorted both ways: rows stay in their status and in order ----------------------------------------------
$sortsOk = true;
foreach (array_merge(['open'], $S::LIST_OPEN, ['Resolved', 'Closed', 'all', 'founder']) as $st) foreach (['badge', 'ticket', 'subject', 'category'] as $so) foreach (['asc', 'desc'] as $dir) {
    $hh = $page(['sq_st' => $st, 'sq_sort' => $so, 'sq_dir' => $dir, 'sq_show' => '100']); $ss = $secs($hh);
    foreach ($ss as $s) { if ($st !== 'open' && $st !== 'all' && $s['status'] !== ($st === 'founder' ? 'Pending' : $st)) $sortsOk = false;
        foreach ($s['rows'] as $r) if ($r['status'] !== $s['status']) $sortsOk = false;
        if (!$inOrder($s['rows'], $so, $dir)) { $sortsOk = false; $ok("order $st $so $dir", false, array_column($s['rows'], $so === 'badge' ? 'priority' : ($so === 'ticket' ? 'no' : ($so === 'subject' ? 'title' : 'category')))); } }
    if ($st === 'all' && array_column($ss, 'status') !== ['Incoming', 'Evaluating', 'Resolving', 'Escalated', 'Pending', 'Verifying', 'Resolved', 'Closed']) $sortsOk = false;
}
$ok('after each status is pressed and each column sorted both ways, every row is in its status and in order (from the words on the row)', $sortsOk);
$h = $page(['sq_st' => 'Incoming']); $sx = $secs($h);
$ok('one status: its rows only, a page at a time, the current tab marked, no fold button', count($sx) === 1 && count($sx[0]['rows']) === 9 && strpos($h, 'data-sq-fold=') === false && (bool) array_filter($tabs($h), fn ($x) => $x[0] === 'Incoming' && $x[3]));
$h = $page(['sq_st' => 'Incoming', 'sq_show' => '10', 'sq_pg' => '1']) ; $h2 = $page(['sq_st' => 'Incoming', 'sq_show' => '10']);
$ok('one status: the foot line counts the page', strpos($h2, '1–9 of 9') !== false);
$h = $page(['sq_st' => 'founder']); $sx = $secs($h);
$ok('Pending: waiting for Jason reads the stored pending_kind: one row, under Pending', count($sx) === 1 && $sx[0]['status'] === 'Pending' && count($sx[0]['rows']) === 1 && strpos($h, 'Requester reply (Jason)') !== false);
$h = $page(['sq_st' => 'Diagnosing']);
$ok('a status with none opens, and says what it means', strpos($h, 'Nothing is in Diagnosing.') !== false && strpos($h, 'while its cause is found') !== false);
$h = $page(['sq_st' => 'Bogus', 'sq_sort' => 'status']);
$ok('an unknown status or sort falls back to All open, most urgent first', count($secs($h)) === 6 && strpos($h, 'class="sq-tag sq-otag"') === false);

// ---- search and filters -----------------------------------------------------------------------------------------------------------------------
$h = $page(['sq_q' => 'zebra']); $sx = $secs($h); file_put_contents("$out/search.html", $shell($h));
$ok('Find a ticket: matches the subject across All open, opens its section, its tag with ×; the top row\'s counts don\'t change', count($sx) === 1 && $sx[0]['rows'][0]['title'] === 'Zebra crossing case' && strpos($h, 'Has <b>“zebra”</b>') !== false && $tabs($h)[0][2] === $open);
$no = (string) $pdo->query("SELECT ticket_no FROM support_tickets WHERE status = 'Escalated' LIMIT 1")->fetchColumn();
$h = $page(['sq_q' => substr($no, -5)]); $sx = $secs($h);
$ok('Find a ticket: matches the number', count($sx) >= 1 && in_array($no, array_column(array_merge(...array_map(fn ($s) => $s['rows'], $sx)), 'no'), true));
$h = $page(['sq_q' => 'zebra', 'sq_st' => 'Escalated']);
$ok('the search stays on when the status changes; no match names it and keeps the row and filters', strpos($h, 'No escalated ticket has “zebra”.') !== false && strpos($h, 'Clear the filter') !== false && strpos($h, 'value="zebra"') !== false && strpos($h, 'class="sq-sts"') !== false);
$h = $page(['sq_cat' => 'Issue', 'sq_st' => 'Escalated']); $sx = $secs($h);
$ok('a filter works inside the chosen status, and the tabs keep it', count($sx) === 1 && !array_filter($sx[0]['rows'], fn ($r) => $r['category'] !== 'Issue' || $r['status'] !== 'Escalated') && strpos($h, 'sq_cat=Issue') !== false);
$ok('Filters (phone) shows the choices in force', (bool) preg_match('~<details class="sq-fil">.*?<option value="Issue" selected>~s', $h));
$ok('the empty search box submits nothing, so Enter clears the search', strpos($h, 'i.value.trim()===""){i.disabled=true;}') !== false);
$h = $page(['sq_sort' => 'subject', 'sq_dir' => 'desc']);
$ok('a chosen order shows its tag, whose × goes back to most urgent first and puts focus on Filters', (bool) preg_match('~<a class="sq-tag sq-otag" href="/admin/dashboard/support"[^>]*>Order: <b>Subject, reversed</b>~', $h) && strpos($h, 'tv-sq-focus') !== false);

// ---- short titles (1219-00002) ------------------------------------------------------------------------------------------------------------
$ok('short title: the first sentence', $S::shortTitle(['subject' => 'Zebra crossing case. And a second sentence']) === 'Zebra crossing case');
$t = $S::shortTitle(['subject' => str_repeat('word ', 40)]);
$ok('short title: at most 90 characters, cut at a word, with …', mb_strlen($t) <= 91 && substr($t, -3) === '…' && substr($t, -4, 1) !== ' ', $t);
$ok('short title: sentence case; a stored title wins', $S::shortTitle(['subject' => 'lower start']) === 'Lower start' && $S::shortTitle(['subject' => 'x', 'title' => 'Given title']) === 'Given title');
$ok('short title: the title is the link and the whole subject is on its hover', (bool) preg_match('~<a class="sq-ti" href="/admin/dashboard/support/\d+" title="Zebra crossing case\. And a second sentence that is not the title">Zebra crossing case</a>~', $page(['sq_q' => 'zebra'])));
$ok('B11: the last activity under Date, with its zone', (bool) preg_match('~<span class="sq-sub">Active \d{1,2}:\d{2} [AP]M UTC</span>~', $page()));

// ---- private rows (#2525), when its functions are there ---------------------------------------------------------------------------------------
// a staff login outside a restricted ticket (an Executive in Content, no task on it) and the Project Manager, who reads it (#2525's viewer, set for the test)
$OUT = ['uid' => 602, 'names' => ['content editor'], 'dept' => 'con', 'level' => 'executive']; $PM = ['uid' => 604, 'pm' => true, 'names' => ['project manager'], 'dept' => 'ops', 'level' => 'manager'];
$priv = function (string $status, int $pri, int $tier, string $subject) use ($mk, $pdo) { $id = $mk($status, $pri, $tier, $subject, ['category' => 'Account', 'assigned' => 'Support agent']);
    $pdo->prepare("UPDATE support_tickets SET visibility = 'restricted', request = 'QUOKKA-REQUEST words' WHERE id = ?")->execute([$id]); return $id; };
$XR = $priv('Resolving', 1, 5, 'Quokka secret matter. Only in its subject'); $XI = $priv('Incoming', 1, 5, 'Quokka second secret');
$xno = (string) $pdo->query("SELECT ticket_no FROM support_tickets WHERE id = $XR")->fetchColumn();
$S::$viewerTest = $OUT;
$lastOk = true;
foreach (['badge', 'ticket', 'subject', 'category', 'assigned', 'date', 'due'] as $so) foreach (['asc', 'desc'] as $dir) foreach (['Resolving', 'Incoming'] as $st) {
    $ss = $secs($page(['sq_st' => $st, 'sq_sort' => $so, 'sq_dir' => $dir, 'sq_show' => '100'])); $rows = $ss[0]['rows'] ?? []; $pv = array_map(fn ($r) => (int) $r['private'], $rows);
    $readOrder = !in_array($so, ['badge', 'ticket', 'subject', 'category'], true) || $inOrder($rows, $so, $dir);   // the readable rows keep their order (the words this test reads)
    if (!$rows || end($pv) !== 1 || array_sum($pv) !== 1 || !$readOrder) { $lastOk = false; $ok("private last: $st $so $dir", false, $pv); } }
$ok('private (outside): a restricted Critical V row sits last in its status, every column sorted both ways', $lastOk);
$h = $page(['sq_st' => 'Resolving']); $sx = $secs($h); $pr = array_values(array_filter($sx[0]['rows'], fn ($r) => $r['private']))[0] ?? ['html' => '', 'title' => '', 'status' => '', 'id' => 0];
preg_match('~<tr class="sq-det" id="sq-d' . $XR . '"[^>]*>(.*?)</tr>~s', $h, $det); $det = $det[1] ?? '';
$ok('private (outside): the row shows its number (as its title), status, owner and the sentence, with the lock and data-private; no subject, category, date, badge or request', $pr['id'] === $XR && $pr['title'] === $xno && $pr['status'] === 'Resolving' && strpos($pr['html'], '<td class="c-a">Support agent</td>') !== false && strpos($pr['html'], $S::PRIVATE_LINE) !== false && strpos($pr['html'], '<rect x="5" y="11"') !== false && strpos($pr['html'], 'Account') === false && strpos($pr['html'], 'sq-date') === false && strpos($pr['html'], 'sq-badge') === false, $pr['html']);
$ok('private (outside): opened in place, it shows the sentence, status and owner, never the request', strpos($det, $S::PRIVATE_LINE) !== false && strpos($det, '<b>Assigned</b> Support agent') !== false && strpos($det, 'QUOKKA') === false && strpos($det, 'Open ticket') === false, $det);
$ok('private (outside): no hidden word anywhere on the list (subject, request, title attribute)', stripos($h, 'quokka') === false && stripos($page(), 'quokka') === false);
$ok('private (outside): its section counts it and its split says "1 private" last', $sx[0]['n'] === 4 && substr($sx[0]['head'], -11) === ', 1 private', $sx[0]['head']);
$sa = $secs($page()); $inc = array_values(array_filter($sa, fn ($s) => $s['status'] === 'Incoming'))[0] ?? ['head' => '', 'rows' => [], 'n' => 0];
$ok('private (outside): on All open, Incoming\'s first 5 stay the most urgent readable rows (the private Critical one is last), and the heading reads "Incoming 10: …, 1 private"', $inc['n'] === 10 && strpos($inc['head'], 'Incoming 10: ') === 0 && substr($inc['head'], -11) === ', 1 private' && !array_filter($inc['rows'], fn ($r) => $r['private']), $inc['head']);
$found = fn (array $get) => array_map(fn ($r) => (int) $r['id'], array_merge([], ...array_map(fn ($s) => $s['rows'], $secs($page($get)))));
$ok('private (outside): a word only in its subject never matches Find a ticket, nor the Subject filter; its Category (Account) never matches', !in_array($XR, $found(['sq_q' => 'quokka']), true) && strpos($page(['sq_q' => 'quokka']), 'No open ticket has “quokka”.') !== false && !in_array($XR, $found(['sq_st' => 'Resolving', 'sq_subject' => 'Quokka']), true) && !in_array($XR, $found(['sq_st' => 'Resolving', 'sq_cat' => 'Account']), true));
$ok('private (outside): its priority, date and due never match a filter', !in_array($XR, $found(['sq_st' => 'Resolving', 'sq_pri' => '1']), true) && !in_array($XR, $found(['sq_st' => 'Resolving', 'sq_date' => gmdate('Y-m-d')]), true) && !in_array($XR, $found(['sq_st' => 'Resolving', 'sq_due' => gmdate('Y-m-d', time() + 0)]), true) && in_array($XR, $found(['sq_st' => 'Resolving']), true));
$ok('private (outside): Find a ticket finds it by its number, and the Assigned filter by its owner', in_array($XR, $found(['sq_q' => substr($xno, -5)]), true) && in_array($XR, $found(['sq_st' => 'Resolving', 'sq_assigned' => 'Support agent']), true));
$S::$viewerTest = $PM;
$h = $page(['sq_q' => 'quokka']); $sx = $secs($h); $rows = array_merge([], ...array_map(fn ($s) => $s['rows'], $sx));
$ok('private (a login that reads it, the PM): found by its words and shown in full, its title from the subject, no private mark, sorted by its priority', count($rows) === 2 && !array_filter($rows, fn ($r) => $r['private']) && in_array('Quokka secret matter', array_column($rows, 'title'), true) && strpos($h, 'data-private="1"') === false && strpos($h, $S::PRIVATE_LINE) === false, array_column($rows, 'title'));
$sx = $secs($page(['sq_st' => 'Resolving']));
$ok('private (the PM): the Critical ticket is first in Resolving, and the split has no "private"', ($sx[0]['rows'][0]['id'] ?? 0) === $XR && strpos($sx[0]['head'], 'private') === false, $sx[0]['head'] ?? '');
file_put_contents("$out/private-pm.html", $shell($page(['sq_st' => 'Resolving']))); $S::$viewerTest = $OUT; file_put_contents("$out/private.html", $shell($page(['sq_st' => 'Resolving'])));
$S::$viewerTest = null; $pdo->exec("DELETE FROM support_tickets WHERE id IN ($XR, $XI)");   // the pages for list_status.mjs are drawn without them, as before

// ---- gaps Release & QA found (move 22790) -----------------------------------------------------------------------------------------------------
$keep = $mk('Incoming', 4, 1, 'Merged away ticket'); $into = (int) $pdo->query("SELECT id FROM support_tickets WHERE status = 'Evaluating' LIMIT 1")->fetchColumn();
$pdo->prepare('UPDATE support_tickets SET merged_into = ? WHERE id = ?')->execute([$into, $keep]);
$ok('a merged ticket is in no count and no row', $S::statusCounts($pdo)['Incoming'] === 9 && stripos($page(['sq_st' => 'Incoming', 'sq_show' => '100']), 'Merged away ticket') === false);
$p1 = array_column($secs($page(['sq_st' => 'Incoming', 'sq_show' => '10']))[0]['rows'], 'id'); $mk('Incoming', 4, 1, 'Page filler a'); $mk('Incoming', 4, 1, 'Page filler b');
$p2 = array_column($secs($page(['sq_st' => 'Incoming', 'sq_show' => '10', 'sq_pg' => '2']))[0]['rows'], 'id');
$ok('one status, page 2 holds the rows after page 1, none of them again', count($p2) === 1 && !array_intersect($p1, $p2), [$p1, $p2]);

// ---- the failed read ------------------------------------------------------------------------------------------------------------------------
$broken = new class ('sqlite::memory:') extends PDO { public function prepare($q, $o = []): PDOStatement|false { throw new PDOException('gone away'); } public function query($q, $m = null, ...$a): PDOStatement|false { throw new PDOException('gone away'); } };
$h = (function () use ($broken) { $_GET = []; return tv_support_status_list($broken); })();
$ok('a list that fails to read draws nothing wrong and says what to do', strpos($h, 'The list didn\'t load') !== false && strpos($h, '<table') === false);

// #2590: a late ticket on the pages the 1280 check reads, so "Late by N days" under Due is in them (2b's line made the list scroll sideways at 1280)
$pdo->exec("UPDATE support_tickets SET due_at = DATE_SUB(UTC_TIMESTAMP(), INTERVAL 12 DAY) WHERE status IN ('Incoming', 'Diagnosing', 'Evaluating', 'Resolving', 'Escalated', 'Pending', 'Verifying') AND visibility = 'staff' ORDER BY id LIMIT 2");
$css = (string) preg_replace('~\s+~', '', implode('', preg_match_all('~<style>(.*?)</style>~s', $page(), $mm) ? $mm[1] : []));
$nowrap = fn (string $cell) => preg_match_all('~([^{}]*)\{[^}]*white-space:nowrap[^}]*\}~', $css, $rr) ? count(array_filter($rr[1], fn ($sel) => preg_match('~(^|,)\.sq-ttd\.' . $cell . '(,|$)~', $sel) === 1)) : 0;
$ok('#2590: the Date and Due cells are never kept on one line (only their date is: .sq-date), so "Active …" and "Late by …" wrap and the list fits the admin at 1280', $nowrap('c-du') === 0 && $nowrap('c-d') === 0 && strpos($css, '.sq-t.sq-date{white-space:nowrap}') !== false, [$nowrap('c-du'), $nowrap('c-d')]);
$ok('#2590: the pages for the browser check hold a "Late by" line under Due', preg_match('~<td class="c-du">.*?Late by \d+ days~s', $page()) === 1);
foreach (['all' => [], 'folded' => [], 'search' => ['sq_q' => 'zebra'], 'incoming' => ['sq_st' => 'Incoming'], 'order' => ['sq_sort' => 'subject']] as $name => $get) file_put_contents("$out/$name.html", $shell($page($get)));
echo ($fails ? "FAILED $fails of $n" : "ALL $n PASSED") . "\n"; exit($fails ? 1 : 0);
