<?php
// the A-fix press test's page: the section as rendered (intake form hidden, panel empty), and one conversation's panel for the fake fetch
//   php afix-press-page.php <the afix.php bench root /tmp/cnt-<pid>> <out folder>
putenv('TV_TEST=1'); putenv('DB_DATABASE=cnt_test'); foreach (['DB_HOST' => '127.0.0.1', 'DB_USERNAME' => 'root', 'DB_PASSWORD' => 'x'] as $k => $v) if (!getenv($k)) putenv("$k=$v");
[$S, $out] = [$argv[1], $argv[2]]; require "$S/app/lib/Database.php"; require "$S/app/lib/DocsRepo.php"; require "$S/app/lib/TicketIntake.php";
$_SERVER['REQUEST_URI'] = '/admin/config/control'; $_SESSION = [];
require_once "$S/app/ui/app-shell.php"; require_once "$S/app/admin/control-console.php";
$pdo = Database::connection(); $wq = tv_cb_workqueue($pdo);
$id = (int) $pdo->query("SELECT d.id FROM control_ticket_drafts d JOIN control_ticket_refs r ON r.draft_id = d.id AND r.removed_at IS NULL WHERE d.state = 'draft' ORDER BY d.id DESC LIMIT 1")->fetchColumn();
$panel = '<div id="cb"><div id="cb-wqi">' . tv_cb_wq_intake($pdo, TicketIntake::get($pdo, $id)) . '</div></div>';
ob_start(); if (!function_exists('tv_theme_tokens')) @include "$S/app/ui/theme-tokens.php"; if (function_exists('tv_theme_tokens')) echo tv_theme_tokens(); include "$S/app/admin/kit-css.php"; echo tv_cb_view_assets(); $css = ob_get_clean();
$page = '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">' . $css . '</head><body><main id="cb" data-csrf="x">' . $wq . '</main></body></html>';
file_put_contents("$out/press-page.html", $page); file_put_contents("$out/press-panel.html", $panel); echo $id;
