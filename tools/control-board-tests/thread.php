<?php
// tools/control-board-tests/thread.php: a ticket's Thread (Work queue phase 2, release 1; ticket #22): staff posts and the
// ticket's History in one list, oldest first, on a real MariaDB with the live app and this build's files over it.
//   php thread.php <live sync-app> <this build's folder>    (DB_HOST, DB_USERNAME, DB_PASSWORD: a bench login; database th_test)
// The table is made by ensure() (safe twice); an empty post, a post with no staff name and a post on a ticket not in the
// queue are refused; a post is stored and logged once; the thread merges posts with History, oldest first, without the
// post's own log line; another ticket's lines stay out (#2 vs #22); History rows carry kind 'log'; the section renders
// (count, data-spell box, data-tv-time, no box on a closed ticket, words escaped); the table is classed for staging (0165).
declare(strict_types=1);
[$app, $build] = [rtrim($argv[1] ?? '', '/'), rtrim($argv[2] ?? '', '/')];
require_once dirname(__DIR__) . '/args_guard.php'; tv_args_guard('php thread.php <live sync-app> <build root>', ['app' => [$app, 'lib'], 'build' => [$build, 'app']]);   // ticket 405: refuse an empty or unsafe path before any copy
if (!is_file("$app/lib/GaugeTasks.php") || !is_file("$build/app/lib/TaskThread.php")) { fwrite(STDERR, "usage: php thread.php <live sync-app> <build folder>\n"); exit(2); }
$S = sys_get_temp_dir() . '/th-' . getmypid(); @mkdir("$S/app/storage", 0775, true); @mkdir("$S/website", 0775, true);
foreach (['lib', 'admin', 'ui', 'data'] as $d) exec('cp -r ' . escapeshellarg("$app/$d") . ' ' . escapeshellarg("$S/app/$d"));
exec('cp -r ' . escapeshellarg("$build/app") . '/. ' . escapeshellarg("$S/app"));
$root = new PDO('mysql:host=' . (getenv('DB_HOST') ?: 'localhost') . ';charset=utf8mb4', getenv('DB_USERNAME') ?: 't', getenv('DB_PASSWORD') ?: 't', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$root->exec('DROP DATABASE IF EXISTS th_test'); $root->exec('CREATE DATABASE th_test CHARACTER SET utf8mb4');
putenv('TV_TEST=1'); putenv('DB_DATABASE=th_test');
foreach (['DB_HOST' => 'localhost', 'DB_USERNAME' => 't', 'DB_PASSWORD' => 't'] as $k => $v) if (!getenv($k)) putenv("$k=$v");
require_once "$S/app/lib/Database.php"; require_once "$S/app/admin/widgets.php";
$ok = 0; $bad = 0; $t = function (string $w, bool $p) use (&$ok, &$bad) { $p ? $ok++ : $bad++; echo ($p ? 'ok   ' : 'FAIL ') . "$w\n"; };
$throws = function (callable $f): string { try { $f(); return ''; } catch (Throwable $e) { return $e->getMessage(); } };
$pdo = Database::connection();
require_once "$S/app/lib/GaugeTasks.php"; require_once "$S/app/lib/TaskThread.php";
GaugeTasks::ensure($pdo); ControlLog::ensure($pdo);

// 1. the table: ensure() twice, no error
$r = new ReflectionProperty('TaskThread', 'ready'); $r->setAccessible(true);
foreach ([1, 2] as $run) { $r->setValue(null, false); $e = $throws(fn () => TaskThread::ensure($pdo)); $t("ensure() makes the table (run $run)" . ($e ? ": $e" : ''), $e === ''); }
$t('control_gauge_task_posts exists', (int) $pdo->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = 'th_test' AND TABLE_NAME = 'control_gauge_task_posts'")->fetchColumn() === 1);

// two tickets: #a and one whose number starts the same way would be in its History if the match were loose
$a = GaugeTasks::add($pdo, 'area:issues', 'The ticket page shows a thread', 'Staff talk about a ticket on the ticket', 'test', 'Jason', 7, 'America/Denver');
for ($i = 0; $i < 9; $i++) $last = GaugeTasks::add($pdo, 'area:issues', 'Filler ' . $i, 'so a ticket #' . $a . 'N exists', 'test', 'Jason', 7);
$b = (int) ($a . '0') <= $last ? (int) ($a . '0') : 0;
$t('a ticket whose number starts with #' . $a . ' exists (#' . $b . ')', $b > 0);

// 2. refusals
$t('an empty post is refused', $throws(fn () => TaskThread::post($pdo, $a, "  \r\n ", 'Jason', 7)) === 'Write something to post.');
$t('a post with no staff name is refused', str_contains($throws(fn () => TaskThread::post($pdo, $a, 'hello', '', 0)), 'staff member'));
$t('a post on a ticket not in the queue is refused', str_contains($throws(fn () => TaskThread::post($pdo, 999999, 'hello', 'Jason', 7)), 'isn\'t in the queue'));
$t('nothing was stored by a refusal', (int) $pdo->query('SELECT COUNT(*) FROM control_gauge_task_posts')->fetchColumn() === 0);

// 3. a post: stored, logged once, the zone kept (a bad zone dropped)
$pdo->exec("UPDATE control_log SET at = at - INTERVAL 1 MINUTE");   // History before the posts
$p1 = TaskThread::post($pdo, $a, "First <b>post</b>\r\nsecond line", 'Jason', 7, 'America/Denver');
$t('the post is stored', $p1 > 0 && (string) $pdo->query("SELECT body FROM control_gauge_task_posts WHERE id = $p1")->fetchColumn() === "First <b>post</b>\nsecond line");
$t('its zone is kept', (string) $pdo->query("SELECT tz FROM control_gauge_task_posts WHERE id = $p1")->fetchColumn() === 'America/Denver');
$p2 = TaskThread::post($pdo, $a, 'A reply', 'Ana', 9, 'not a zone; DROP');
$t('a bad zone is dropped', (string) $pdo->query("SELECT tz FROM control_gauge_task_posts WHERE id = $p2")->fetchColumn() === '');
$t('each post is logged once', (int) $pdo->query("SELECT COUNT(*) FROM control_log WHERE what LIKE 'Task #$a thread post%'")->fetchColumn() === 2);
TaskThread::post($pdo, $b, 'On the other ticket', 'Jason', 7);
$long = TaskThread::post($pdo, $a, str_repeat('x', TaskThread::MAX + 50), 'Jason', 7);
$t('a long post is cut at MAX', mb_strlen((string) $pdo->query("SELECT body FROM control_gauge_task_posts WHERE id = $long")->fetchColumn()) === TaskThread::MAX);

// 4. History rows carry kind 'log'
$h = GaugeTasks::history($pdo, $a);
$t('History rows carry kind log', $h && !array_filter($h, fn ($r) => ($r['kind'] ?? '') !== 'log'));

// 5. the thread: posts and History, oldest first, no post's own log line, no other ticket's lines
$th = TaskThread::thread($pdo, $a);
$kinds = array_count_values(array_column($th, 'kind'));
$t('the thread holds the 3 posts', ($kinds['post'] ?? 0) === 3);
$t('and the History lines (added)', ($kinds['log'] ?? 0) >= 1 && (bool) array_filter($th, fn ($r) => $r['kind'] === 'log' && str_contains($r['what'], 'Task #' . $a . ' ')));
$t('no post\'s own log line', !array_filter($th, fn ($r) => $r['kind'] === 'log' && str_contains($r['what'], 'thread post')));
$t('no other ticket\'s lines', !array_filter($th, fn ($r) => str_contains($r['what'], 'On the other ticket') || str_contains($r['what'], 'Task #' . $b . ' ')));
$ats = array_column($th, 'at'); $sorted = $ats; sort($sorted);
$t('oldest first', $ats === $sorted && $th[0]['kind'] === 'log');
$t('posts keep their order', array_column(array_values(array_filter($th, fn ($r) => $r['kind'] === 'post')), 'who') === ['Jason', 'Ana', 'Jason']);
$t('the other ticket\'s thread has its one post', count(array_filter(TaskThread::thread($pdo, $b), fn ($r) => $r['kind'] === 'post')) === 1);

// 6. the section
$e = GaugeTasks::add($pdo, 'area:issues', 'Empty one', 'nothing yet', 'test', 'Jason', 7);
$pdo->exec("DELETE FROM control_log WHERE what LIKE 'Task #$e %'");
$html = TaskThread::render($pdo, $a, false);
$t('the section is headed Thread with its count', str_contains($html, '>Thread <small>' . count($th) . ' entries</small>'));
$t('the post box has spell check', str_contains($html, 'data-wqp-tform') && str_contains($html, 'data-spell') && str_contains($html, 'maxlength="' . TaskThread::MAX . '"'));
$t('times are data-tv-time with their zone', str_contains($html, 'data-tv-time') && str_contains($html, 'data-tz="America/Denver"'));
$t('History lines are marked', str_contains($html, '<span class="wqp-tag">History</span>'));
$t('words are escaped, lines kept', str_contains($html, 'First &lt;b&gt;post&lt;/b&gt;<br />') && !str_contains($html, '<b>post</b>'));
$t('a closed ticket has no post box', !str_contains(TaskThread::render($pdo, $a, true), 'data-wqp-tform'));
$t('an empty thread says so', str_contains(TaskThread::render($pdo, $e, false), 'Nothing in the thread yet.') && str_contains(TaskThread::render($pdo, $e, false), '0 entries'));

// the ticket's page: the Thread section, last
$_SERVER['REQUEST_URI'] = '/admin/config/control'; $_SESSION = []; require_once "$S/app/ui/app-shell.php"; require_once "$S/app/admin/control-console.php";
$pg = tv_cb_wq_page($pdo, $a); $at = strpos($pg, 'data-wqp-thread');
$t('the ticket\'s page shows its Thread', $at !== false && str_contains($pg, 'A reply'));
$t('the Thread is the page\'s last section', $at !== false && substr_count(substr($pg, $at), 'class="wqp-h"') === 0);

// the look at 390 and 1280 (thread-look.cjs): the ticket's page in its side panel, with the board's styles
if (($out = getenv('THREAD_OUT')) !== false && $out !== '') {
    ob_start(); if (!function_exists('tv_theme_tokens')) @include "$S/app/ui/theme-tokens.php"; if (function_exists('tv_theme_tokens')) echo tv_theme_tokens();
    include "$S/app/admin/kit-css.php"; echo tv_cb_view_assets(); $css = ob_get_clean(); preg_match_all('~<style\b.*?</style>~s', tv_cb_workqueue($pdo), $sm); $css .= implode('', $sm[0]);
    $inner = preg_replace('~^<div id="cb"><div id="cb-wqp">|</div></div>$~', '', $pg);
    file_put_contents("$out/thread-page.html", '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">' . $css
        . '</head><body><main id="cb" data-csrf="x"><aside class="cb-sp wqp-sp" id="cb-sp-wq" role="dialog" aria-label="A Work queue task"><div class="wqp-body">' . $inner . '</div></aside></main></body></html>');
    file_put_contents("$out/thread-answer.html", $pg);
    foreach (['empty' => TaskThread::render($pdo, $e, false), 'closed' => TaskThread::render($pdo, $a, true)] as $k => $sec)   // every state drawn (R7)
        file_put_contents("$out/thread-$k.html", str_replace(strstr($inner, '<h4 class="wqp-h">Thread'), $sec . '</div></aside></main></body></html>', file_get_contents("$out/thread-page.html")));
}

// 7. staging (decisions/0165 §3): the table has a class, as its ticket's other parts (records), and its links
$reg = (string) file_get_contents("$S/app/lib/staging-tables.php");
$t('control_gauge_task_posts is classed in staging-tables.php', str_contains($reg, "'control_gauge_task_posts'"));
require_once "$S/app/lib/staging-tables.php";
$t('its task_id and uid are in the links', (StagingTables::REFS['control_gauge_task_posts.task_id'] ?? '') === 'control_gauge_tasks' && (StagingTables::REFS['control_gauge_task_posts.uid'] ?? '') === 'users');
$t('it is a Records table, as control_gauge_task_steps', in_array('control_gauge_task_posts', StagingTables::RECORDS, true) && in_array('control_gauge_task_steps', StagingTables::RECORDS, true));
$t('it is in no other class', !in_array('control_gauge_task_posts', array_merge(StagingTables::MONEY, StagingTables::FOLLOWS, StagingTables::OWN, StagingTables::NEVER), true));

exec('rm -rf ' . escapeshellarg($S));
echo "\n$ok passed, $bad failed\n"; exit($bad ? 1 : 0);
