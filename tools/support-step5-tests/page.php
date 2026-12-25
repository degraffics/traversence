<?php
// Support queue step 5, r2 (2026-12-18): Back-Office → Support, the queue list (app/admin/support-console.php; mockup design/support-queue-mockup.html v3).
// Real classes on MariaDB; renders the page for several queries and writes them to <out dir> for page.mjs (Chromium at 1280 and 390).
//   MYSQL_TEST_DSN=… php page.php <site root>/app <out dir>
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); $out = rtrim($argv[2] ?? '', '/');
if (!is_file($app . '/admin/support-console.php') || $out === '') { fwrite(STDERR, "usage: php page.php <site root>/app <out dir>\n"); exit(2); }
require_once __DIR__ . '/../test-db.php';   // #2383 item 2: the test database from tools/test-db.json when the environment names none
$dsn = getenv('MYSQL_TEST_DSN') ?: ''; if ($dsn === '') { fwrite(STDERR, "set MYSQL_TEST_DSN\n"); exit(2); }
putenv('TV_TEST=1'); @mkdir($out, 0777, true);
require_once $app . '/admin/widgets.php'; require_once $app . '/lib/SupportQueue.php'; require_once $app . '/admin/support-console.php'; SupportQueue::$follow = false;   // r5t: this test walks one engine move at a time; r5t.php tests the status following the work
$pdo = new PDO($dsn, getenv('MYSQL_TEST_USER') ?: 'root', getenv('MYSQL_TEST_PASS') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
foreach (['support_tickets', 'support_ticket_seq', 'support_tasks', 'support_thread', 'support_ticket_links'] as $t) $pdo->exec('DROP TABLE IF EXISTS ' . $t);
SupportQueue::reset();
$fails = 0; $n = 0;
$ok = function (string $name, bool $c, $got = null) use (&$fails, &$n) { $n++; echo ($c ? 'PASS ' : 'FAIL ') . $name . (!$c && $got !== null ? ' — ' . mb_substr(json_encode($got, JSON_UNESCAPED_UNICODE), 0, 300) : '') . "\n"; if (!$c) $fails++; };
$page = function (array $get = []) use ($pdo) { $_GET = $get; return tv_admin_mod_support($pdo); };
$S = 'SupportQueue';
$mk = fn (array $o) => $S::open($pdo, $o + ['channel' => 'Staff', 'category' => 'Issue', 'area' => 'backoffice/orders', 'subject' => 'A subject', 'request' => 'What happened', 'sent_by' => 'T'], 'Tester');
$shell = fn (string $body) => '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><style>body{margin:0;font:15px/1.4 Inter,system-ui,sans-serif;background:#E4DCC5;color:#2A1D14}.tv-bleed{margin:0}.wrap{max-width:1240px;margin:0 auto;padding:12px 16px}@media(max-width:767px){.wrap{padding:6px 3px}}</style></head><body><div class="wrap">' . $body . '</div></body></html>';

// ---- the wiring ---------------------------------------------------------------------------------------------------------------------------
$m = require $app . '/admin/manifests.php'; $sec = $m['dashboard']['sections']['support'] ?? null;
$ok('manifest: the Dashboard has the section "Support queue", live, drawn by tv_admin_mod_support', $sec && $sec['label'] === 'Support queue' && $sec['status'] === 'live' && $sec['widgets'] === [['html', 'tv_admin_mod_support']] && function_exists('tv_admin_mod_support'));
$ok('manifest: Back-Office no longer has a Support section and still opens on Orders', !isset($m['backoffice']['sections']['support']) && array_key_first($m['backoffice']['sections']) === 'orders');
$ok('manifest: the area "dashboard/support" is one a ticket can name', in_array('dashboard/support', $S::areas(), true));
$ok('sections.php requires the console', strpos((string) file_get_contents($app . '/admin/sections.php'), "support-console.php") !== false);

// ---- empty --------------------------------------------------------------------------------------------------------------------------------
$h = $page(); file_put_contents("$out/empty.html", $shell($h));
$ok('empty: "No open tickets" and what happens next, the status row kept, no table (#2526: list-empty)', strpos($h, 'No open tickets') !== false && strpos($h, 'A new one shows here by itself') !== false && strpos($h, 'class="sq-sts"') !== false && strpos($h, '<table') === false);

// ---- order, columns, badge ----------------------------------------------------------------------------------------------------------------
$r1 = $mk(['subject' => 'Routine one', 'priority' => 4, 'tier' => 1]); $c3 = $mk(['subject' => 'Critical three', 'priority' => 1, 'tier' => 3]);
$c4 = $mk(['subject' => 'Critical four <b>x</b>', 'priority' => 1, 'tier' => 4, 'request' => "Line one\nLine <script>alert(1)</script>"]); $u2 = $mk(['subject' => 'Urgent two', 'priority' => 2, 'tier' => 2]);
$h = $page(); file_put_contents("$out/short.html", $shell($h));
preg_match_all('/<td class="c-s"><a class="sq-ti" [^>]*>(.*?)<\/a>/', $h, $mm); $subs = array_map('html_entity_decode', $mm[1]);   // #2526: the short title is the link (a.sq-ti); the order is inside each status (all four are Incoming)
$ok('order (inside Incoming): Critical IV, Critical III, Urgent II, Routine I', $subs === ['Critical four <b>x</b>', 'Critical three', 'Urgent two', 'Routine one'] && strpos($h, '<tbody class="sq-grp" data-st="Incoming" data-n="4"') !== false, $subs);
preg_match('/<thead><tr>(.*?)<\/tr><\/thead>/s', $h, $th); preg_match_all('/<span class="sq-hd"><a [^>]*>([^<▲▼]*)/', $th[1], $hh);
preg_match_all('/<th[^>]*><span class="sq-hd">(?:<a [^>]*>)?([^<▲▼]*)/', $th[1], $hn);
$ok('columns: Ticket #, Subject, Category, Assigned, Status, Date, Due, Priority (the wireframe\'s)', array_map('trim', $hn[1]) === ['Ticket #', 'Subject', 'Category', 'Assigned', 'Status', 'Date', 'Due', 'Priority'], $hn[1]);
$ok('headers (r3; #2526): every one of the 8 has a filter funnel; all but Status have a sort control (Status has only its filter, Jason 22354)', substr_count($th[1], 'class="sq-hf') === 8 && substr_count($th[1], 'class="sq-so"') === 7 && $hh[1] === ['Ticket #', 'Subject', 'Category', 'Assigned', 'Date', 'Due', 'Priority'], [substr_count($th[1], 'class="sq-hf'), substr_count($th[1], 'class="sq-so"')]);
$ok('headers (r3): the default order has no arrow; the Priority header names it "Inside each status: Critical first, then the highest tier, then the due date"', strpos($th[1], 'class="ar"') === false && strpos($th[1], 'title="Inside each status: Critical first, then the highest tier, then the due date"') !== false);
$exp = $page(['sq_sort' => 'badge', 'sq_dir' => 'desc']); preg_match('/<thead>(.*?)<\/thead>/s', $exp, $th2);
$ok('headers (r3): a sort the person chose shows its arrow (▼ for reverse) and aria-sort', substr_count($th2[1], 'class="ar"') === 1 && strpos($th2[1], '▼') !== false && strpos($th2[1], 'aria-sort="descending"') !== false && strpos($th2[1], 'Inside each status: Critical first') === false);
$ok('columns: the ticket number is a link to /admin/dashboard/support/<id>', strpos($h, 'href="/admin/dashboard/support/' . $c4 . '"') !== false);
$ok('badge: Critical is a hexagon with the word and numeral ("Critical IV"), title "Critical, tier IV"', strpos($h, 'aria-label="Critical IV" title="Critical, tier IV"') !== false && strpos($h, 'M12 2l9 5v10l-9 5-9-5V7z') !== false && strpos($h, '<text x="12" y="15.5">IV</text>') !== false);
$ok('badge: the fill of the lower priorities is a solid colour, never var(--sq-card) (the shell\'s --tv-card is a gradient, and an SVG fill can\'t take one: the icons drew black)', strpos($h, '.sq-b2 svg{fill:var(--tv-card-a,#F6F1E4)') !== false && strpos($h, 'fill:var(--sq-card)') === false);
$ok('badge: Urgent diamond, Due rounded square, Routine circle', strpos($h, 'M12 2l10 10-10 10L2 12z') !== false && strpos($page(['sq_st' => 'all']), 'aria-label="Routine I"') !== false);
$ok('escaping: markup in a subject or request is text', strpos($h, '<script>alert') === false && strpos($h, '&lt;script&gt;alert(1)') !== false && strpos($h, '<b>x</b>') === false);
$ok('times: Date and Due are dates with their zone on the title (#2379 r2: painted clock times widened the list past 1280; R27: "UTC date", Due "end of this day, UTC")', substr_count($h, '<span class="sq-date" title="UTC date">') >= 4 && substr_count($h, '<span class="sq-date" title="Due by the end of this day, UTC">') >= 4 && strpos($h, '<time') === false);
$ok('rows open in place: each ticket has a ▾ button (two: the number cell, and the phone\'s at right) with aria-expanded=false and a hidden detail row with its request, channel, area and Open ticket', substr_count($h, 'class="sq-tg" type="button" aria-expanded="false"') === 8 && substr_count($h, 'aria-controls="sq-d') === 8 && substr_count($h, 'class="sq-det"') === 4 && strpos($h, '<b>Area</b> Back-Office › Orders') !== false && substr_count($h, 'Open ticket') === 4, [substr_count($h, 'aria-expanded="false"'), substr_count($h, 'Open ticket')]);
$ok('count (#2526): "4 of 4 shown: the first 5 in each status"; one status: "1–4 of 4" and Show 25', strpos($h, '>4 of 4 shown: the first 5 in each status<') !== false && strpos($inc = $page(['sq_st' => 'Incoming']), '>1–4 of 4<') !== false && strpos($inc, '<option value="25" selected') !== false);
$ok('phone parts: each row has the badge cell, the number cell and the second line (status, due, short number)', substr_count($h, 'class="c-bm"') === 4 && substr_count($h, 'class="c-m"') === 4);
$ok('no browser dialogs (R24): no alert(, confirm( or prompt( outside escaped text', !preg_match('/\b(?:alert|confirm|prompt)\(/', preg_replace('/&lt;script&gt;.*?&lt;\/script&gt;/', '', $h)));

// ---- paging, sort, filter, count (120 rows) ------------------------------------------------------------------------------------------------
for ($i = 0; $i < 116; $i++) { $id = $mk(['subject' => 'Bulk ' . $i, 'priority' => 1 + $i % 4, 'tier' => 1 + $i % 5, 'category' => $i % 2 ? 'Question' : 'Issue']); if ($i % 3 === 0) $pdo->exec("UPDATE support_tickets SET status = 'Resolving' WHERE id = $id"); }
$rows = fn (string $x) => substr_count($x, 'class="sq-row"');
$nInc = (int) $pdo->query("SELECT COUNT(*) FROM support_tickets WHERE status = 'Incoming'")->fetchColumn(); $I = ['sq_st' => 'Incoming'];   // #2526: paging is on one status (All open shows the first 5 of each)
$pgN = fn (int $show) => (int) ceil($nInc / $show);
$ok('paging (one status): default 25 a page: "1–25 of N", 25 rows, a page bar to the last page', $nInc > 25 && $rows($page($I)) === 25 && strpos($page($I), '>1–25 of ' . $nInc . '<') !== false && strpos($page($I), 'sq_pg=' . $pgN(25) . '"') !== false && strpos($page($I), 'sq_pg=' . ($pgN(25) + 1) . '"') === false, $nInc);
$ok('paging (one status): Show 10 gives 10 rows and "1–10 of N"; page 3 says "21–30 of N"', $rows($page($I + ['sq_show' => '10'])) === 10 && strpos($page($I + ['sq_show' => '10', 'sq_pg' => '3']), '>21–30 of ' . $nInc . '<') !== false);
$ok('paging (one status): Show 100 gives every row; an absurd show or page is clamped, never an error', $rows($page($I + ['sq_show' => '100'])) === min(100, $nInc) && $rows($page($I + ['sq_show' => '7', 'sq_pg' => '999'])) > 0 && $rows($page($I + ['sq_pg' => '-4'])) === 25);
$ok('paging (All open): the first 5 of each status, See all N, no page bar', $rows($page()) === 10 && strpos($page(), 'See all ' . $nInc . '</a>') !== false && strpos($page(), 'class="sq-pgs"') === false);
$f = $page(['sq_st' => 'Resolving']); preg_match('/>1–(\d+) of (\d+)</', $f, $c); $nRes = (int) $pdo->query("SELECT COUNT(*) FROM support_tickets WHERE status = 'Resolving'")->fetchColumn();
$ok('filter: Status = Resolving (its tab) says "1–25 of n", the n in the tab, and lists only those rows', !empty($c) && (int) $c[2] === $nRes && substr_count($f, '<td class="c-st">Resolving</td>') === min(25, $nRes) && strpos($f, 'aria-current="page" data-sq-st="Resolving">Resolving <b>' . $nRes . '</b>') !== false, $c);
$fc = $page(['sq_st' => 'Incoming', 'sq_cat' => 'Question', 'sq_pri' => '2', 'sq_show' => '100']);   // #2526: Urgent (the bulk rows hold Question + Urgent; Question + Critical matched none, so the old check counted 0 rows)
$ok('filter: Category and Priority together inside a status; their funnels (and the Status one) are marked on, their tags show, Filters says (on)', substr_count($fc, 'class="sq-hf on"') === 3 && strpos($fc, 'data-sq-ftag="sq_cat">Category is <b>“Question”</b>') !== false && strpos($fc, 'data-sq-ftag="sq_pri">Priority is <b>“Urgent”</b>') !== false && strpos($fc, 'Filters (on)') !== false && !preg_match('/<td class="c-c">Issue<\/td>/', $fc) && $rows($fc) === (int) $pdo->query("SELECT COUNT(*) FROM support_tickets WHERE status = 'Incoming' AND category = 'Question' AND priority = 2")->fetchColumn() && $rows($fc) > 0);
$ok('filter: an unknown filter value is ignored, never an error (All open, as with none)', $rows($page(['sq_st' => 'Nonsense', 'sq_cat' => 'x', 'sq_pri' => '77', 'sq_sort' => 'drop table'])) === $rows($page()) && $rows($page()) > 0);
$s = $page(['sq_sort' => 'due', 'sq_dir' => 'desc', 'sq_pg' => '2', 'sq_st' => 'Incoming']);
$ok('sort: Due, reverse, keeps its place in the header links; Status is never a sort (#2526: it falls back to most urgent first)', strpos($s, 'aria-sort="descending"') !== false && strpos($s, 'sq_sort=due') !== false && strpos($page(['sq_sort' => 'status', 'sq_dir' => 'desc']), 'aria-sort="descending"') === false && strpos($page(), 'sq_sort=status') === false);
$ok('sort: a header link back to page 1 carries no sq_pg', preg_match('/<th[^>]*><span class="sq-hd"><a href="([^"]*sq_sort=due[^"]*)"/', $page(['sq_pg' => '3', 'sq_st' => 'Incoming']), $lk) === 1 && strpos(html_entity_decode($lk[1]), 'sq_pg') === false, $lk);
$ok('sort: ticket numbers ascending', (function () use ($page, $nInc) { preg_match_all('/<td class="c-n">.*?<a href="[^"]*"><span class="sq-no">(TRV-[\d-]+)<b>(\d+)<\/b>/', $page(['sq_st' => 'Incoming', 'sq_sort' => 'ticket', 'sq_show' => '100']), $m); $x = array_map(fn ($a, $b) => $a . $b, $m[1], $m[2]); $y = $x; sort($y); return $x === $y && count($x) === min(100, $nInc); })());   // inside the status
// ---- r3: the text and date filters, on the headers ---------------------------------------------------------------------------------------------
$pdo->exec("UPDATE support_tickets SET assigned = 'Jason' WHERE id = $c4"); $pdo->exec("UPDATE support_tickets SET at = '2026-01-05 10:00:00' WHERE id = $u2");
$one = fn (array $g) => $rows($page($g + ['sq_show' => '100', 'sq_st' => 'all']));   // open and closed, by status: every row is drawn up to 100 a status
$ok('filter (r3): Subject contains "Critical three" finds one; a % or _ in the text is literal, never a wildcard', $one(['sq_subject' => 'Critical three']) === 1 && $one(['sq_subject' => '%']) === 0 && $one(['sq_subject' => '_ritical']) === 0);
$ok('filter (r3): Ticket # contains, Assigned contains (Jason: 1), Date on 2026-01-05: 1, Due on today: the Critical ones', $one(['sq_ticket' => '-00001']) >= 1 && $one(['sq_assigned' => 'Jason']) === 1 && $one(['sq_date' => '2026-01-05']) === 1 && $one(['sq_due' => gmdate('Y-m-d')]) >= 2);
$ok('filter (r3): a bad date is ignored, never an error', $one(['sq_date' => 'yesterday']) > 0);
$fl = $page(['sq_subject' => 'Critical three']);
$ok('filter (r3): the header funnel of a column that is filtered is marked on, and its tag\'s × clears it (#2526: the tag replaces "Clear all filters")', strpos($fl, 'class="sq-hf on"') !== false && (bool) preg_match('~<a class="sq-tag" href="/admin/dashboard/support" data-sq-ftag="sq_subject">Subject has <b>“Critical three”</b><span class="x" aria-label="Clear this filter">×</span></a>~', $fl));
$ok('filter (r3): the popover form carries the other filters and a page 1', preg_match('/<details class="sq-hf[^"]*"><summary[^>]*aria-label="Filter status".*?<\/details>/s', $fl, $pf) === 1 && strpos($pf[0], 'name="sq_subject" value="Critical three"') !== false && strpos($pf[0], 'sq_pg') === false);
file_put_contents("$out/page1.html", $shell($page(['sq_show' => '10', 'sq_st' => 'Incoming'])));   // #2526: a page of one status file_put_contents("$out/filtered.html", $shell($f));
$pdo->exec("UPDATE support_tickets SET status = 'Pending', pending_kind = 'ticket', pending_detail = 'TRV-1' WHERE id = $c3"); $pdo->exec("UPDATE support_tickets SET merged_into = $c3 WHERE id = $r1");
$p = $page(['sq_st' => 'Pending']);
$ok('pending: the status reads "Pending · Other ticket"; a merged ticket is not listed', strpos($p, 'Pending · Other ticket') !== false && strpos($page(['sq_st' => 'all', 'sq_show' => '100']), 'Routine one') === false);
$ok('PHP 8.0: no readonly, enum or first-class callable syntax', !preg_match('/\breadonly\b|\benum\s+\w+|\(\.\.\.\)/', (string) file_get_contents($app . '/admin/support-console.php')));
echo "\n$n checks, $fails failed\n"; exit($fails ? 1 : 0);
