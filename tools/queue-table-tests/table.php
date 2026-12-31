<?php
// tools/queue-table-tests/table.php: the Work queue as a table (#186; design/work-queue-table revision 2, the design gate's
// passes, queue moves 95–99; Release & QA's map, move 93) on the dispatch bench's database (run tools/queue-dispatch-tests/
// dispatch.php first: database qd_test, bench root /tmp/qd-<pid>), with this build over it. Sections (Needs Founder holds
// only Tier 5; Active now; Ready to run; Backlog and stale; Done this week), the pill (the role that has it, "· PM"), the
// area-to-role table (the area's Tier 3 manager first, the PM second, then two Tier 4 reports, never the Customer Service
// Manager by default), V12's 36 roles with executives greyed, Stale as set (7+ days quiet and past due, or a duplicate),
// verbs that say what happens now (Decide, Open, Request session), search and Filters with their counts, Request session,
// an assign's Undo, the config/wq tool, and the page: one search and Filters, five folds, two open, one Assign menu.
//   php table.php <bench root /tmp/qd-<pid>> <R2 build folder> [out folder for the rendered page]
declare(strict_types=1);
[$S, $build, $out] = [rtrim($argv[1] ?? '', '/'), rtrim($argv[2] ?? '', '/'), $argv[3] ?? ''];
require_once dirname(__DIR__) . '/args_guard.php'; tv_args_guard('php table.php <bench root> <R2 build>', ['bench root' => [$S, 'app'], 'build' => [$build, 'app']]);   // ticket 405: refuse an empty or unsafe path before any copy
if (!is_file("$S/app/lib/GaugeTasks.php") || !is_file("$build/app/admin/control-console.php")) { fwrite(STDERR, "usage: php table.php <bench root> <R2 build>\n"); exit(2); }
exec('cp -r ' . escapeshellarg("$build/app") . '/. ' . escapeshellarg("$S/app"));
putenv('TV_TEST=1'); putenv('DB_DATABASE=qd_test'); foreach (['DB_HOST' => 'localhost', 'DB_USERNAME' => 't', 'DB_PASSWORD' => 't'] as $k => $v) if (!getenv($k)) putenv("$k=$v");
require "$S/app/lib/Database.php"; require "$S/app/lib/DocsRepo.php"; require "$S/app/lib/TicketIntake.php";
$_SERVER['REQUEST_URI'] = '/admin/config/control'; $_SESSION = [];
require_once "$S/app/ui/app-shell.php"; require_once "$S/app/admin/control-console.php";
$ok = 0; $bad = 0; $t = function (string $w, bool $p) use (&$ok, &$bad) { $p ? $ok++ : $bad++; echo ($p ? 'ok   ' : 'FAIL ') . "$w\n"; };
$throws = function (callable $f): string { try { $f(); return ''; } catch (Throwable $e) { return $e->getMessage(); } };
$pdo = Database::connection(); require_once "$S/app/lib/QueueDispatch.php";
$mk = function (string $what, string $why, array $set = []) use ($pdo) {
    $id = GaugeTasks::add($pdo, 'area:issues', $what, $why, 'table test', 'Jason', 7);
    foreach ($set as $k => $v) $pdo->prepare("UPDATE control_gauge_tasks SET $k = ? WHERE id = ?")->execute([$v, $id]);
    return $id;
};
// the cases (beside dispatch.php's own tickets)
$a = $mk('Bookkeeper ledger totals', 'the money view at /admin/backoffice/money');
$b = $mk('Queue table at 390', 'the page layout on phones');
$cr = $mk('The ledger receipt counts at each crawl endpoint', 'the crawler');
$c = $mk('Old idea nobody touched', 'an idea', ['due_on' => gmdate('Y-m-d', time() - 9 * 86400), 'at' => gmdate('Y-m-d H:i:s', time() - 20 * 86400), 'stage_at' => gmdate('Y-m-d H:i:s', time() - 20 * 86400)]);
$q3 = $mk('Quiet but not due yet', 'an idea', ['due_on' => gmdate('Y-m-d', time() + 9 * 86400), 'at' => gmdate('Y-m-d H:i:s', time() - 20 * 86400), 'stage_at' => gmdate('Y-m-d H:i:s', time() - 20 * 86400)]);
$d1 = $mk('Same title twice', 'first'); $pdo->exec("INSERT INTO control_gauge_tasks (at, gauge, item, kind, what, bucket, who, why, ticket, stage, stage_at) SELECT UTC_TIMESTAMP(), 'area:other', item, kind, what, bucket, who, 'second', ticket, stage, stage_at FROM control_gauge_tasks WHERE id = $d1");
$d2 = (int) $pdo->lastInsertId();
$w = $mk('Being worked', 'wording'); QueueDispatch::takeBySession($pdo, $w, 'Builder (session_01CXLi5jFMGtQ3afM6jcjgh3)');
$f = GaugeTasks::add($pdo, 'area:decisions', 'Rule on pricing', 'pricing', 'test', 'Jason', 7, '', 'resolution'); $pdo->exec("UPDATE control_gauge_tasks SET stage = 'waiting' WHERE id = $f");
$t4 = $mk('Refund flow review', 'money moves: a Tier 4 review', ['hold' => 'Tier 4 review: it touches money, so an executive reviews it first (decisions/0180 §4)']);

$secs = tv_cb_wq_sections($pdo);
$in = function (string $sec, int $id) use ($secs) { foreach ($secs[$sec] as $r) if ($r['id'] === $id) return $r; return null; };
$t('five sections: needs, active, ready, backlog, done', array_keys($secs) === ['needs', 'active', 'ready', 'backlog', 'done']);
$t('a Founder ruling waiting is under Needs Founder: "Your ruling", Decide, the Founder\'s pill with "· PM"', ($r = $in('needs', $f)) && $r['status']['word'] === 'Your ruling' && $r['status']['tone'] === 'call' && $r['next'] === ['label' => 'Decide', 'act' => 'page'] && $r['role']['name'] === 'Founder' && $r['role']['pm'] && $r['role']['ini'] === 'FO');
$t('a Tier 4 hold is not the Founder\'s: it stays with its owner (Backlog, Held), never Needs Founder', !$in('needs', $t4) && ($r = $in('backlog', $t4)) && $r['status']['word'] === 'Held' && str_contains($r['sub'], 'Tier 4'));
$t('only Tier 5 in Needs Founder', !array_filter($secs['needs'], fn ($r) => $r['_tk'] !== 'resolution' && !str_contains($r['sub'], 'Tier 5')));
$t('a ticket a session works: Active now, "Working", Open, the area role\'s pill with "· PM", the session a link to it', ($r = $in('active', $w)) && $r['status']['word'] === 'Working' && $r['next']['label'] === 'Open' && $r['role']['pm'] && $r['sess']['id'] === 'session_01CXLi5jFMGtQ3afM6jcjgh3' && $r['sess']['href'] === 'https://claude.ai/code/session_01CXLi5jFMGtQ3afM6jcjgh3' && $r['sess']['who'] === 'Builder');
$ready = array_values(array_filter($secs['ready'], fn ($r) => $r['status']['word'] === 'Ready'));
$t('Ready to run: "Ready", Stage "Building", the button "Request session" (the verb says what happens now)', $ready && $ready[0]['stage'] === 'Building' && $ready[0]['next'] === ['label' => 'Request session', 'act' => 'request'] && !isset($ready[0]['_off']['request']));
$t('Request session is greyed with its reason on a ticket that isn\'t ready', ($r = $in('backlog', $b)) && str_contains($r['_off']['request'] ?? '', 'scope gate'));
$t('stale: quiet 7+ days and past due (Jason\'s R2 addition), last in the Backlog', ($r = $in('backlog', $c)) && $r['_stale'] && $r['status']['word'] === 'Stale' && end($secs['backlog'])['_stale']);
$t('quiet 20 days but not yet due is not stale', ($r = $in('backlog', $q3)) && !$r['_stale']);
$t('the same title open twice: the later one Stale, "A duplicate of #first"', ($r = $in('backlog', $d2)) && $r['_stale'] && str_starts_with($r['sub'], 'A duplicate of #' . $d1) && !$in('backlog', $d1)['_stale']);
$t('closed this week: under Done, with History', $secs['done'] && $secs['done'][0]['next']['act'] === 'hist');
// the area-to-role table (move 93)
$ra = $in('backlog', $a); $rb = $in('backlog', $b); $rc = $in('backlog', $cr);
$t('Money: Accounting Manager, Project Manager, Finance, Tax & Billing Ops, CFO; its pill the Accounting Manager', $ra && $ra['area'] === 'Money' && $ra['_sug'] === ['Accounting Manager', 'Project Manager', 'Finance, Tax & Billing Ops', 'CFO'] && $ra['role']['name'] === 'Accounting Manager' && $ra['role']['ini'] === 'AM');
$t('Engineering and pages: the Release & QA Engineering Lead first, then the Project Manager (pages add the Public UI/UX Designers)', $rb && $rb['area'] === 'Engineering' && array_slice($rb['_sug'], 0, 3) === ['Release & QA Engineering Lead', 'Project Manager', 'Public UI/UX Designers'] && $rb['role']['ini'] === 'RQ');
$t('Crawler work goes to the Data & Trust Governance Lead (V12), not a "Data & Content Lead"', $rc && $rc['area'] === 'Crawler' && $rc['_sug'][0] === 'Data & Trust Governance Lead');
$noCs = true; foreach ($secs as $rows) foreach ($rows as $r) if (($r['_sug'][0] ?? '') === 'Customer Service Manager' && $r['area'] !== 'Support') $noCs = false;
$t('nothing suggests the Customer Service Manager first unless it is about orders and customers', $noCs);
$t('every area has 4 roles, the Project Manager among the first two (Queue: the PM first)', !array_filter(TV_WQ_AREAS, fn ($x) => count($x[2]) !== 4 || !in_array('Project Manager', array_slice($x[2], 0, 2), true)));
$all = array_merge(...array_values(array_map(fn ($x) => $x[2], TV_WQ_AREAS)));
$t('every suggested role is a V12 role (one name per role)', !array_filter($all, fn ($n) => !isset(TV_WQ_V12[$n])));
$roles = tv_cb_wq_roles($pdo);
$t('V12: 36 roles, no IT Manager, the Release & QA Engineering Lead and the Data & Trust Governance Lead among them', count($roles) === 36 && !in_array('IT Manager', array_column($roles, 0), true) && in_array('Data & Trust Governance Lead', array_column($roles, 0), true));
$why = array_column($roles, 1, 0);
$t('an executive is greyed with its reason ("Only the CEO assigns an executive (0180 §5)"); the Founder through a Tier 5 brief; the rest assignable', $why['CTO'] === 'Only the CEO assigns an executive (0180 §5)' && $why['CFO'] !== '' && str_contains($why['Founder'], 'Tier 5') && $why['Accounting Manager'] === '' && $why['Project Manager'] === '');
$t('a stored older name reads as its V12 name (IT Manager → Release & QA Engineering Lead; Chief Financial Officer → CFO)', tv_cb_wq_v12('system · IT Manager') === 'Release & QA Engineering Lead' && tv_cb_wq_v12('Chief Financial Officer') === 'CFO' && tv_cb_wq_v12('Builder (session_X)') === '');
$t('Launch labels say "Launch Checklist", never "six gates"; each provisional', str_contains(tv_cb_wq_launch(['what' => 'Launch gate 3', 'why' => '']), 'Launch Checklist') && str_contains($rb['sub'], 'provisional') && !str_contains(json_encode($secs), 'six gates'));
$t('ages: a short age and the exact moment (ISO) for its tooltip', ($r = $in('backlog', $c)) && $r['age'] === '20 d' && (bool) strtotime($r['at']) && tv_cb_wq_ago(3900) === '1 h 05' && tv_cb_wq_ago(840) === '14 min');
// the list: search, Filters, counts
[$rows, $n] = tv_cb_wq_list($pdo, ['sec' => 'backlog', 'q' => '#' . $a]);
$t('search by #id finds the one ticket', $n === 1 && $rows[0]['id'] === $a);
[$rows, $n] = tv_cb_wq_list($pdo, ['sec' => 'backlog', 'q' => 'bookkeeper']);
$t('search by a word of its title', $n >= 1 && $rows[0]['id'] === $a);
[$rows, $n] = tv_cb_wq_list($pdo, ['sec' => 'backlog', 'q' => 'accounting manager']);
$t('search by its role', $n >= 1 && in_array($a, array_column($rows, 'id'), true));
[$rows, $n] = tv_cb_wq_list($pdo, ['sec' => 'backlog', 'area' => 'money', 'status' => 'held']);
$t('Filters: Area Money and Status Held together', $n >= 1 && !array_filter($rows, fn ($r) => $r['area'] !== 'Money' || !$r['_hold']));
[, , $cnt] = tv_cb_wq_list($pdo, ['sec' => 'counts']);
[, , $cm] = tv_cb_wq_list($pdo, ['sec' => 'counts', 'area' => 'money']);
$t('the counts: each section, "N of M tickets", and each filter\'s count (the menu)', $cnt['needs'] >= 1 && $cnt['active'] >= 1 && $cnt['backlog'] >= 3 && $cnt['_match'] === $cnt['_total'] && $cm['_match'] < $cm['_total'] && $cm['_match'] === $cnt['area:money'] && isset($cnt['status:stale'], $cnt['launch:after'], $cnt['type:resolution']));
// Request session and an assign's Undo
$rid = $ready[0]['id']; $pdo->exec("UPDATE control_gauge_tasks SET offered_at = UTC_TIMESTAMP() - INTERVAL 3 HOUR WHERE id = $rid");
$m = tv_cb_wq_request($pdo, $rid, 'Jason');
$t('Request session: the session manager is asked now (offered this minute), said so', str_starts_with($m, 'Requested:') && (int) $pdo->query("SELECT TIMESTAMPDIFF(MINUTE, offered_at, UTC_TIMESTAMP()) FROM control_gauge_tasks WHERE id = $rid")->fetchColumn() < 2);
$t('… a ticket that isn\'t ready is refused, saying why', str_contains($throws(fn () => tv_cb_wq_request($pdo, $b, 'Jason')), 'isn\'t Ready to run'));
$was = (string) GaugeTasks::task($pdo, $a)['owner'];
GaugeTasks::assign($pdo, $a, 'system · Accounting Manager', 'Jason');
$t('Undo of an assign: back to the owner it had', str_contains(tv_cb_wq_unassign($pdo, $a, $was, 'system · Accounting Manager', 'Jason'), 'Undone') || (string) GaugeTasks::task($pdo, $a)['owner'] === $was);
$t('… and refused once it has moved on since', str_contains($throws(fn () => tv_cb_wq_unassign($pdo, $a, $was, 'system · Accounting Manager', 'Jason')), 'moved on'));
// the tool and the page
$src = (string) file_get_contents("$S/app/admin/tools.php");
$t('config/wq is an admin tool (executive): its list, Request session and Undo', str_contains($src, "'config/wq' =>") && str_contains($src, 'tv_cb_wq_list') && str_contains($src, 'tv_cb_wq_request') && str_contains($src, 'tv_cb_wq_unassign'));
$h = tv_cb_workqueue($pdo);
$t('the page: one search with "/", one Filters, the count "N of M tickets", New ticket', substr_count($h, 'data-wq-q') === 1 && str_contains($h, '<kbd') && substr_count($h, 'data-wq-flt') === 1 && preg_match('/\d+ of \d+ tickets/', $h) && str_contains($h, 'data-wqi="new"') && str_contains($h, 'New ticket'));
$t('five folds, Needs Founder and Active now open, the others closed', substr_count($h, 'class="wq-sec"') === 5 && preg_match('/data-wq-sec="needs"[^>]* open/', $h) && preg_match('/data-wq-sec="active"[^>]* open/', $h) && !preg_match('/data-wq-sec="backlog"[^>]* open/', $h) && !preg_match('/data-wq-sec="ready"[^>]* open/', $h));
$t('the folds\' words, as the mockup', str_contains($h, 'Tier 5: rulings only you can make') && str_contains($h, 'Request session asks the session manager to start one') && str_contains($h, 'Stale: no activity for 7+ days and past due, or a duplicate'));
$t('the folds load marked busy (loading)', substr_count($h, 'aria-busy="true"') === 5);
$t('one Assign menu: ×, Search roles, "Show all 36 roles", Take it myself, A session…', substr_count($h, 'class="wq-am"') === 1 && str_contains($h, 'wq-amx') && str_contains($h, 'Search roles') && str_contains($h, 'Show all 36 roles') && str_contains($h, 'Take it myself') && str_contains($h, 'A session…'));
$t('the roles, areas and filters travel with the page', str_contains(html_entity_decode($h), 'Only the CEO assigns an executive') && str_contains($h, 'data-wq-areas') && str_contains($h, 'data-wq-filters'));
$t('the old card list and its one filter menu are gone; the corner for answers is there', !str_contains($h, 'class="wq-list wq-main"') && !str_contains($h, 'data-wq-fb') && str_contains($h, 'data-wq-ta'));
$t('the Team stays', str_contains($h, 'wq-team'));
if ($out !== '') {
    ob_start(); if (!function_exists('tv_theme_tokens')) @include "$S/app/ui/theme-tokens.php"; if (function_exists('tv_theme_tokens')) echo tv_theme_tokens(); include "$S/app/admin/kit-css.php"; echo tv_cb_view_assets(); $css = ob_get_clean();
    file_put_contents("$out/wq-page.html", '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">' . $css . '</head><body><main id="cb" data-csrf="x">' . $h . '</main></body></html>');
    file_put_contents("$out/ids.json", json_encode(['money' => $a, 'ui' => $b, 'stale' => $c, 'founder' => $f, 'active' => $w, 'ready' => $rid]));
}
echo "\n$ok passed, $bad failed\n"; exit($bad ? 1 : 0);
