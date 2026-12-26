<?php
// #2538's Done-when, "site-share-display-test passes": runs site_share_display.php on <site root>/app, its pages written to a temporary folder,
// with its exit code (the endpoint's checks read <site root>/website/api/site-share.php beside it).
//   MYSQL_TEST_DSN=… php site-share-display-test.php <site root>/app [<site root>/website]
declare(strict_types=1);
$out = sys_get_temp_dir() . '/sq-site-share-' . getmypid(); @mkdir($out, 0777, true);
passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/site_share_display.php') . ' ' . escapeshellarg((string) ($argv[1] ?? '')) . ' ' . escapeshellarg($out), $code);
exit($code);
