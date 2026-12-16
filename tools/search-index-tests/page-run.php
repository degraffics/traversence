<?php
// php page-run.php <root> <lock 1|0> <page under website/> '<query json>' — the robots tag a real page prints in its <head> (#747's tests):
// "noindex" or "index" (no robots tag), or "ERROR …" when the page didn't draw its head.
declare(strict_types=1);
[$_, $root, $lock, $page, $q] = $argv + [null, '', '1', '', '{}'];
if ($lock === '0' && !defined('TV_SEARCH_LOCK')) define('TV_SEARCH_LOCK', false);
$_GET = json_decode($q, true) ?: [];
$_SERVER['REQUEST_URI'] = '/' . $page . ($_GET ? '?' . http_build_query($_GET) : ''); $_SERVER['QUERY_STRING'] = http_build_query($_GET);
$_SERVER['HTTP_HOST'] = 'traversence.com'; $_SERVER['REQUEST_METHOD'] = 'GET';
ob_start();
register_shutdown_function(function () {
    $o = (string) ob_get_clean(); $i = strpos($o, '</head>');
    if ($i === false) { $e = error_get_last(); echo 'ERROR ' . ($e['message'] ?? substr(strip_tags($o), 0, 200)) . "\n"; return; }
    $h = substr($o, 0, $i);
    echo (preg_match('/<meta name="robots" content="noindex/', $h) ? 'noindex' : 'index') . (preg_match('/rel="canonical" href="([^"]+)"/', $h, $m) ? ' ' . $m[1] : '') . "\n";
});
chdir(dirname($root . '/website/' . $page));
require $root . '/website/' . $page;
