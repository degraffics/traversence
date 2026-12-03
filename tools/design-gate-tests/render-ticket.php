<?php
// The ticket page (tv_cb_wq_page) as rendered from gate.php's bench (its database dg_test), for the 1280/390 look of the
// Design review panel: php render-ticket.php <the gate.php bench root /tmp/dg-<pid>> <ticket id> <out.html>
putenv('TV_TEST=1'); putenv('DB_DATABASE=dg_test'); foreach (['DB_HOST' => 'localhost', 'DB_USERNAME' => 't', 'DB_PASSWORD' => 't'] as $k => $v) if (!getenv($k)) putenv("$k=$v");
[$S, $id, $out] = [$argv[1], (int) $argv[2], $argv[3]]; require "$S/app/lib/Database.php"; require "$S/app/lib/DocsRepo.php";
DocsRepo::$fake = fn () => [404, '{}'];
$_SERVER['REQUEST_URI'] = '/admin/config/control'; $_SESSION = [];
require_once "$S/app/ui/app-shell.php"; require_once "$S/app/admin/control-console.php";
$pdo = Database::connection(); $pg = tv_cb_wq_page($pdo, $id);
ob_start(); if (!function_exists('tv_theme_tokens')) @include "$S/app/ui/theme-tokens.php"; if (function_exists('tv_theme_tokens')) echo tv_theme_tokens(); include "$S/app/admin/kit-css.php"; echo tv_cb_view_assets(); $css = ob_get_clean();
file_put_contents($out, '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">' . $css . '</head><body><main data-csrf="x">' . $pg . '</main></body></html>');
echo strlen($pg), ' ', str_contains($pg, 'Design review') ? 'has Design review' : 'NO Design review', "\n";
