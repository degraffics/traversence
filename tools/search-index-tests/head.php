<?php
// php head.php <root> <lock 1|0> '<json opt for tv_page_start>' — prints the <head> tv_page_start draws (#747's tests).
// Lock 0 defines TV_SEARCH_LOCK false before search-lock.php is read, as the lift would.
declare(strict_types=1);
[$_, $root, $lock, $opt] = $argv + [null, '', '1', '{}'];
if ($lock === '0' && !defined('TV_SEARCH_LOCK')) define('TV_SEARCH_LOCK', false);
$_SERVER['REQUEST_URI'] = '/x'; $_SERVER['HTTP_HOST'] = 'traversence.com';
ob_start();
register_shutdown_function(function () { $o = (string) ob_get_clean(); $i = strpos($o, '</head>'); echo $i === false ? "NOHEAD\n" . substr($o, 0, 400) : substr($o, 0, $i); });
require $root . '/app/ui/page-shell.php';
try { tv_page_start('Test page', json_decode($opt, true) ?: []); } catch (Throwable $e) {}
exit;
