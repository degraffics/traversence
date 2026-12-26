<?php
// #2537's Done-when, "support-founder-page-test passes": founder_page.php (the server half, on its own database) writes the pages, then
// founder_page.mjs reads them in a real browser at 1280 and 390. Both must pass; either failing, or the browser half unable to run, fails it.
//   MYSQL_TEST_DSN=… php support-founder-page-test.php <site root>/app [<shots dir>]
declare(strict_types=1);
$app = (string) ($argv[1] ?? ''); $shots = (string) ($argv[2] ?? '');
$dir = sys_get_temp_dir() . '/founder-page-' . getmypid(); @mkdir($dir, 0777, true);
passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/founder_page.php') . ' ' . escapeshellarg($app) . ' ' . escapeshellarg($dir), $a);
$b = 1; if ($a === 0) passthru('node ' . escapeshellarg(__DIR__ . '/founder_page.mjs') . ' ' . escapeshellarg($dir) . ($shots !== '' ? ' ' . escapeshellarg($shots) : ''), $b);
array_map('unlink', glob($dir . '/*.html') ?: []); @rmdir($dir);
echo $a === 0 && $b === 0 ? "support-founder-page-test passes\n" : "support-founder-page-test FAILED\n"; exit($a === 0 && $b === 0 ? 0 : 1);
