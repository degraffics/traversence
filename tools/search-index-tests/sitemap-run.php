<?php
// php sitemap-run.php <root> <lock 1|0> [part] [n] — the sitemap as a search engine reads it (#747's tests)
declare(strict_types=1);
[$_, $root, $lock, $part, $n] = $argv + [null, '', '1', '', '1'];
if ($lock === '0' && !defined('TV_SEARCH_LOCK')) define('TV_SEARCH_LOCK', false);
$_GET = $part !== '' ? ['part' => $part, 'n' => $n] : [];
$_SERVER['REQUEST_URI'] = '/sitemap.php'; $_SERVER['HTTP_HOST'] = 'traversence.com';
require $root . '/website/sitemap.php';
