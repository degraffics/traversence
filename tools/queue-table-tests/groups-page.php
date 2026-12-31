<?php
// tools/queue-table-tests/groups-page.php: #370's page evidence, the bench half of groups-press.js. Seeds its own database
// (qd_groups_page) with a ticket in every group, renders the Work queue page from the live mirror's code (tv_cb_workqueue,
// its CSS) into <out>/wq-page.html and answers config/wq's list for the browser, as /admin/api/config/wq does.
//   php groups-page.php <live sync-app> <out folder>          (seed and render; DB_HOST, DB_PORT, DB_USERNAME, DB_PASSWORD)
//   php groups-page.php serve <bench root> '<query string>'   (one config/wq answer)
declare(strict_types=1);
foreach (['DB_HOST' => '127.0.0.1', 'DB_PORT' => '3306', 'DB_USERNAME' => 't', 'DB_PASSWORD' => 't'] as $k => $v) if (!getenv($k)) putenv("$k=$v");
putenv('TV_TEST=1'); putenv('DB_DATABASE=qd_groups_page');
$boot = function (string $S) {
    require_once "$S/app/lib/Database.php"; require_once "$S/app/lib/DocsRepo.php";
    DocsRepo::$fake = fn ($m, $url, $json) => str_ends_with($url, '/releases/checkouts.json') ? [200, '{"claims":[]}'] : [404, '{"message":"Not Found"}'];
    $_SERVER['REQUEST_URI'] = '/admin/config/control'; $_SESSION = [];
    require_once "$S/app/lib/GaugeTasks.php"; require_once "$S/app/lib/TicketIntake.php"; require_once "$S/app/lib/QueueDispatch.php";
    require_once "$S/app/ui/app-shell.php"; require_once "$S/app/admin/control-console.php";
    return Database::connection();
};
if (($argv[1] ?? '') === 'serve') {
    ob_start(); $pdo = $boot(rtrim($argv[2], '/')); parse_str($argv[3] ?? '', $in);
    $per = in_array((int) ($in['per'] ?? 50), [10, 25, 50, 100], true) ? (int) ($in['per'] ?? 50) : 50;
    [$rows, $total, $counts] = tv_cb_wq_list($pdo, $in); ob_end_clean();
    echo json_encode(['ok' => true, 'rows' => array_slice($rows, max(0, (int) ($in['page'] ?? 0)) * $per, $per), 'total' => $total, 'capped' => false, 'counts' => (object) $counts, 'per' => $per]);
    exit(0);
}
[$app, $out] = [rtrim($argv[1] ?? '', '/'), rtrim($argv[2] ?? '', '/')];
require_once dirname(__DIR__) . '/args_guard.php'; tv_args_guard('php groups-page.php <live sync-app> <out folder>', ['app' => [$app, 'lib']], ['out' => $out]);   // ticket 405: refuse an empty or unsafe path before any copy
if (!is_file("$app/lib/GaugeTasks.php") || $out === '') { fwrite(STDERR, "usage: php groups-page.php <live sync-app> <out folder>\n"); exit(2); }
$S = sys_get_temp_dir() . '/qgp-' . getmypid(); @mkdir("$S/app/storage", 0775, true); @mkdir("$S/website", 0775, true); @mkdir($out, 0775, true);
foreach (['lib', 'admin', 'ui', 'data', 'scripts'] as $d) exec('cp -r ' . escapeshellarg("$app/$d") . ' ' . escapeshellarg("$S/app/$d"));
$root = new PDO('mysql:host=' . getenv('DB_HOST') . ';port=' . getenv('DB_PORT') . ';charset=utf8mb4', getenv('DB_USERNAME'), getenv('DB_PASSWORD'), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$root->exec('DROP DATABASE IF EXISTS qd_groups_page'); $root->exec('CREATE DATABASE qd_groups_page CHARACTER SET utf8mb4');
ob_start(); $pdo = $boot($S);
TicketIntake::ensure($pdo); GaugeTasks::ensure($pdo); QueueDispatch::ensure($pdo);
foreach (['ALTER TABLE control_gauge_tasks ADD COLUMN due_on DATE NULL', "ALTER TABLE control_gauge_tasks ADD COLUMN lane VARCHAR(40) NOT NULL DEFAULT ''", "ALTER TABLE control_gauge_tasks ADD COLUMN handoff VARCHAR(400) NOT NULL DEFAULT ''", "ALTER TABLE control_gauge_tasks ADD COLUMN build_brief TEXT NULL"] as $q) { try { $pdo->exec($q); } catch (Throwable $x) {} }
$mk = function (string $what, array $set = []) use ($pdo) {
    $id = GaugeTasks::add($pdo, 'area:issues', $what, 'groups page test', 'groups page test', 'Jason', 7);
    foreach ($set as $k => $v) $pdo->prepare("UPDATE control_gauge_tasks SET $k = ? WHERE id = ?")->execute([$v, $id]);
    return $id;
};
$ago = fn (int $d) => gmdate('Y-m-d H:i:s', time() - $d * 86400);
$ids = [
    'planning' => [$mk('Zeta planning', ['stage' => 'planning', 'stage_at' => $ago(1)]), $mk('Alpha planning two', ['stage' => 'planning', 'stage_at' => $ago(6)]), $mk('Mike planning three', ['stage' => 'planning', 'stage_at' => $ago(3)])],
    'building' => [$mk('Alpha building', ['stage' => 'building', 'stage_at' => $ago(3)]), $mk('Zulu building two', ['stage' => 'building', 'stage_at' => $ago(1)])],
    'implementation' => [$mk('Mid implementing', ['stage' => 'implementation', 'stage_at' => $ago(2)])],
    'stuck' => [$mk('Parked one', ['stage' => GaugeTasks::HOLD])],
    'done' => [$mk('Finished one', ['cleared_at' => $ago(1), 'done_how' => 'Done: live']), $mk('Withdrawn one', ['undone_at' => $ago(5), 'done_how' => 'Withdrawn: test'])],
];
$f = GaugeTasks::add($pdo, 'area:decisions', 'Rule on pricing', 'pricing', 'test', 'Jason', 7, '', 'resolution'); $pdo->exec("UPDATE control_gauge_tasks SET stage = 'waiting' WHERE id = $f"); $ids['needs'] = [$f];
$h = tv_cb_workqueue($pdo);
if (!function_exists('tv_theme_tokens')) @include "$S/app/ui/theme-tokens.php"; $css = function_exists('tv_theme_tokens') ? tv_theme_tokens() : '';
ob_start(); include "$S/app/admin/kit-css.php"; $css .= ob_get_clean() . tv_cb_view_assets();
ob_end_clean();
file_put_contents("$out/wq-page.html", '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">' . $css . '</head><body><main id="cb" data-csrf="x">' . $h . '</main></body></html>');
file_put_contents("$out/ids.json", json_encode(['bench' => $S, 'ids' => $ids]));
echo "page and bench ready: $S\n";
