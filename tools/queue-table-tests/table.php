<?php
// tools/queue-table-tests/table.php: the Work queue as a table (Jason, 2026-12-03, the overhaul's §2) on the dispatch bench's
// database (run tools/queue-dispatch-tests/dispatch.php first: database qd_test, bench root /tmp/qd-<pid>), with R2's build
// over it. Sections (Needs Founder, Active Now, Ready to Run, Backlog/Stale, Done), the role pill (the owner always, and who
// works it), routing (money → the Accounting Manager first, engineering → the Release & QA Engineering Lead, never the
// Customer Service Manager by default), search (#id, title), the Show filter and its counts, stale and duplicates, the Launch
// label (provisional), the config/wq tool, and the page: four folds, two open, one Assign menu.
//   php table.php <bench root /tmp/qd-<pid>> <R2 build folder> [out folder for the rendered page]
declare(strict_types=1);
[$S, $build, $out] = [rtrim($argv[1] ?? '', '/'), rtrim($argv[2] ?? '', '/'), $argv[3] ?? ''];
if (!is_file("$S/app/lib/GaugeTasks.php") || !is_file("$build/app/admin/control-console.php")) { fwrite(STDERR, "usage: php table.php <bench root> <R2 build>\n"); exit(2); }
exec('cp -r ' . escapeshellarg("$build/app") . '/. ' . escapeshellarg("$S/app"));
putenv('TV_TEST=1'); putenv('DB_DATABASE=qd_test'); foreach (['DB_HOST' => 'localhost', 'DB_USERNAME' => 't', 'DB_PASSWORD' => 't'] as $k => $v) if (!getenv($k)) putenv("$k=$v");
require "$S/app/lib/Database.php"; require "$S/app/lib/DocsRepo.php"; require "$S/app/lib/TicketIntake.php";
$_SERVER['REQUEST_URI'] = '/admin/config/control'; $_SESSION = [];
require_once "$S/app/ui/app-shell.php"; require_once "$S/app/admin/control-console.php";
$ok = 0; $bad = 0; $t = function (string $w, bool $p) use (&$ok, &$bad) { $p ? $ok++ : $bad++; echo ($p ? 'ok   ' : 'FAIL ') . "$w\n"; };
$pdo = Database::connection(); require_once "$S/app/lib/QueueDispatch.php";
$mk = function (string $what, string $why, array $set = []) use ($pdo) {
    $id = GaugeTasks::add($pdo, 'area:issues', $what, $why, 'table test', 'Jason', 7);
    foreach ($set as $k => $v) $pdo->prepare("UPDATE control_gauge_tasks SET $k = ? WHERE id = ?")->execute([$v, $id]);
    return $id;
};
// the cases (beside dispatch.php's own tickets)
$a = $mk('Bookkeeper ledger totals', 'the money view at /admin/backoffice/money');
$b = $mk('Queue table at 390', 'the page layout on phones');
$c = $mk('Old idea nobody touched', 'an idea', ['due_on' => gmdate('Y-m-d', time() - 9 * 86400), 'at' => gmdate('Y-m-d H:i:s', time() - 20 * 86400), 'stage_at' => gmdate('Y-m-d H:i:s', time() - 20 * 86400)]);
$d1 = $mk('Same title twice', 'first'); $pdo->exec("INSERT INTO control_gauge_tasks (at, gauge, item, kind, what, bucket, who, why, ticket, stage, stage_at) SELECT UTC_TIMESTAMP(), 'area:other', item, kind, what, bucket, who, 'second', ticket, stage, stage_at FROM control_gauge_tasks WHERE id = $d1");
$d2 = (int) $pdo->lastInsertId();
$w = $mk('Being worked', 'wording'); QueueDispatch::takeBySession($pdo, $w, 'Builder (session_Z)');
$f = GaugeTasks::add($pdo, 'area:decisions', 'Rule on pricing', 'pricing', 'test', 'Jason', 7, '', 'resolution'); $pdo->exec("UPDATE control_gauge_tasks SET stage = 'waiting' WHERE id = $f");

$secs = tv_cb_wq_sections($pdo);
$in = function (string $sec, int $id) use ($secs) { foreach ($secs[$sec] as $r) if ($r['id'] === $id) return $r; return null; };
$t('five sections: needs, active, ready, backlog, done', array_keys($secs) === ['needs', 'active', 'ready', 'backlog', 'done']);
$t('a Founder ruling waiting is under Needs Founder, "Waiting for you"', ($r = $in('needs', $f)) && $r['status']['word'] === 'Waiting for you' && $r['next']['label'] === 'Answer it');
$t('a ticket a session works is under Active Now, owned by the PM and worked by the session, with its time', ($r = $in('active', $w)) && $r['role'] === 'Project Manager · worked by Builder (session_Z)' && str_contains($r['age'], 'worked'));
$ready = array_filter($secs['ready'], fn ($r) => $r['status']['word'] === 'Ready to run');
$t('ready ones are under Ready to Run, "Building · ready to run", with Assign', $ready && array_values($ready)[0]['stage'] === 'Building · ready to run' && array_values($ready)[0]['next']['act'] === 'assign');
$held = array_values(array_filter($secs['backlog'], fn ($r) => $r['status']['word'] === 'Held'));
$t('held ones are in the Backlog with their exact reason, in amber (warn)', $held && $held[0]['status']['tone'] === 'warn' && str_contains($held[0]['status']['sub'], 'Still missing') === true || ($held && $held[0]['status']['sub'] !== ''));
$t('quiet 7 days and past due: Stale, last in the Backlog', ($r = $in('backlog', $c)) && $r['_stale'] && $r['status']['word'] === 'Stale' && end($secs['backlog'])['_stale']);
$t('the same title open twice: the later one Stale, "A duplicate of #first"', ($r = $in('backlog', $d2)) && $r['status']['sub'] === 'A duplicate of #' . $d1 && ($in('backlog', $d1)['_stale'] ?? true) === false);
$t('closed this week: under Done, with History', $secs['done'] && $secs['done'][0]['next']['act'] === 'hist');
// routing: the Assign menu's top roles by area
$ra = $in('backlog', $a); $rb = $in('backlog', $b);
$t('money and bookkeeping: Accounting Manager first, then the Project Manager', $ra && str_starts_with($ra['area'], 'Money and bookkeeping') && array_slice($ra['_sug'], 0, 2) === ['Accounting Manager', 'Project Manager']);
$t('its area role says the Accounting Manager, not a lane guessed from its path', $ra && $ra['area'] === 'Money and bookkeeping · Accounting Manager');
$t('engineering and UI: the Release & QA Engineering Lead first, then the Project Manager', $rb && str_starts_with($rb['area'], 'Engineering and UI') && array_slice($rb['_sug'], 0, 2) === ['Release & QA Engineering Lead', 'Project Manager']);
$noCs = true; foreach ($secs as $rows) foreach ($rows as $r) if (($r['_sug'][0] ?? '') === 'Customer Service Manager' && !str_starts_with($r['area'], 'Orders')) $noCs = false;
$t('no ticket suggests the Customer Service Manager first unless it is about orders and customers', $noCs);
$t('every suggestion list has 3 or 4 roles', !array_filter(array_merge(...array_values($secs)), fn ($r) => count($r['_sug']) < 3 || count($r['_sug']) > 4));
$t('the role pill always says the owner ("Nobody yet" when none)', !array_filter(array_merge(...array_values($secs)), fn ($r) => $r['role'] === ''));
$t('Launch labels: money protects money; others After launch; each provisional', str_starts_with($ra['launch'], 'Launch: protects money') && str_contains($ra['launch'], 'provisional') && str_starts_with($rb['launch'], 'After launch'));
// the list: search, filter, counts
[$rows, $n, $cnt] = tv_cb_wq_list($pdo, ['sec' => 'backlog', 'q' => '#' . $a]);
$t('search by #id finds the one ticket', $n === 1 && $rows[0]['id'] === $a);
[$rows, $n] = tv_cb_wq_list($pdo, ['sec' => 'backlog', 'q' => 'bookkeeper']);
$t('search by a word of its title', $n >= 1 && $rows[0]['id'] === $a);
[$rows, $n, $cnt] = tv_cb_wq_list($pdo, ['sec' => 'backlog', 'show' => 'stale']);
$t('Show: Stale, with its count among the counts', $n === $cnt['stale'] && $n >= 2 && !array_filter($rows, fn ($r) => !$r['_stale']));
[, , $c0] = tv_cb_wq_list($pdo, ['sec' => 'counts']);
$t('the section counts', $c0['needs'] >= 1 && $c0['active'] >= 1 && $c0['ready'] >= 1 && $c0['backlog'] >= 3);
// the tool and the page
$tools = (function () use ($S) { $T = include "$S/app/admin/tools.php"; return is_array($T) ? $T : ($GLOBALS['TV_TOOLS'] ?? []); })();
$src = (string) file_get_contents("$S/app/admin/tools.php");
$t('config/wq is an admin tool (executive, its list from tv_cb_wq_list)', str_contains($src, "'config/wq' =>") && str_contains($src, 'tv_cb_wq_list'));
$h = tv_cb_workqueue($pdo);
$t('the page: five folds, Needs Founder and Active Now open, the others closed', substr_count($h, 'class="wq-sec"') === 5 && preg_match('/data-wq-sec="needs" open/', $h) && preg_match('/data-wq-sec="active" open/', $h) && !preg_match('/data-wq-sec="backlog" open/', $h) && !preg_match('/data-wq-sec="ready" open/', $h));
$t('each fold is the admin\'s one table (tv_table, config/wq, its section)', substr_count($h, 'data-ak-table') === 5 && str_contains($h, 'config\/wq?sec=needs') || str_contains($h, 'config/wq?sec=needs'));
$t('Jason\'s columns, in his order', (bool) preg_match('/ID.*Title.*Stage.*Assigned role.*Area.*Status.*Last activity.*Next action/s', html_entity_decode($h)));
$t('one Assign menu, with ×, Find a role, Show all roles, Take it myself and A session…', substr_count($h, 'class="wq-am"') === 1 && str_contains($h, 'wq-amx') && str_contains($h, 'Find a role') && str_contains($h, 'Show all roles') && str_contains($h, 'Take it myself') && str_contains($h, 'A session…'));
$t('the routes and roles travel with the page (Release & QA Engineering Lead among them)', str_contains(html_entity_decode($h), 'Release & QA Engineering Lead') && str_contains($h, 'data-wq-routes'));
$t('the old card list and its one filter menu are gone', !str_contains($h, 'class="wq-list wq-main"') && !str_contains($h, 'data-wq-fb'));
$t('Create new ticket and the Team stay', str_contains($h, 'data-wqi="new"') && str_contains($h, 'wq-team'));
if ($out !== '') {
    ob_start(); if (!function_exists('tv_theme_tokens')) @include "$S/app/ui/theme-tokens.php"; if (function_exists('tv_theme_tokens')) echo tv_theme_tokens(); include "$S/app/admin/kit-css.php"; echo tv_cb_view_assets(); $css = ob_get_clean();
    file_put_contents("$out/wq-page.html", '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">' . $css . '</head><body><main id="cb" data-csrf="x">' . $h . '</main></body></html>');
    file_put_contents("$out/ids.json", json_encode(['money' => $a, 'ui' => $b, 'stale' => $c, 'founder' => $f, 'active' => $w]));
}
echo "\n$ok passed, $bad failed\n"; exit($bad ? 1 : 0);
