<?php
// config/wq's answer for the press test, as /admin/api/<tool>'s list gives it (rows paged, the counts): php serve.php <bench root> '<query string>'
putenv('TV_TEST=1'); putenv('DB_DATABASE=qd_test'); foreach (['DB_HOST' => 'localhost', 'DB_USERNAME' => 't', 'DB_PASSWORD' => 't'] as $k => $v) if (!getenv($k)) putenv("$k=$v");
$S = $argv[1]; parse_str($argv[2] ?? '', $in);
require "$S/app/lib/Database.php"; require "$S/app/lib/DocsRepo.php"; $_SERVER['REQUEST_URI'] = '/admin/config/control'; $_SESSION = [];
require_once "$S/app/ui/app-shell.php"; require_once "$S/app/admin/control-console.php";
$per = in_array((int) ($in['per'] ?? 50), [10, 25, 50, 100], true) ? (int) ($in['per'] ?? 50) : 50;
[$rows, $total, $counts] = tv_cb_wq_list(Database::connection(), $in);
$rows = array_slice($rows, max(0, (int) ($in['page'] ?? 0)) * $per, $per);
echo json_encode(['ok' => true, 'rows' => $rows, 'total' => $total, 'capped' => false, 'counts' => (object) $counts, 'per' => $per, 'sortable' => ['ref', 'title', 'stage', 'role', 'area', 'status', 'last']]);
