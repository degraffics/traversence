<?php
// the Work queue section as rendered from dispatch.php's bench (its database qd_test), for the 390/1280 look:
//   php render-page.php <the dispatch.php bench root /tmp/qd-<pid>> <out folder>
putenv('TV_TEST=1'); putenv('DB_DATABASE=qd_test'); foreach (['DB_HOST' => 'localhost', 'DB_USERNAME' => 't', 'DB_PASSWORD' => 't'] as $k => $v) if (!getenv($k)) putenv("$k=$v");
[$S, $out] = [$argv[1], $argv[2]]; require "$S/app/lib/Database.php"; require "$S/app/lib/DocsRepo.php"; require "$S/app/lib/TicketIntake.php";
$_SERVER['REQUEST_URI'] = '/admin/config/control'; $_SESSION = [];
require_once "$S/app/ui/app-shell.php"; require_once "$S/app/admin/control-console.php";
$pdo = Database::connection(); $wq = tv_cb_workqueue($pdo);
ob_start(); if (!function_exists('tv_theme_tokens')) @include "$S/app/ui/theme-tokens.php"; if (function_exists('tv_theme_tokens')) echo tv_theme_tokens(); include "$S/app/admin/kit-css.php"; echo tv_cb_view_assets(); $css = ob_get_clean();
file_put_contents("$out/wq-page.html", '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">' . $css . '</head><body><main id="cb" data-csrf="x">' . $wq . '</main></body></html>');
echo strlen($wq), "\n";
