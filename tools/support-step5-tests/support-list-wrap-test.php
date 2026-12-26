<?php
// #2590's Done-when: the support list fits the admin at 1280 beside its side rail, with Late by rows. Runs list_status.php on <site root>/app,
// then list_status.mjs in Chromium on the pages it wrote; the exit code is the first that fails.
//   MYSQL_TEST_DSN=… php support-list-wrap-test.php <site root>/app [<site root>/website]
declare(strict_types=1);
$out = sys_get_temp_dir() . '/sq-list-wrap-' . getmypid(); @mkdir($out, 0777, true);
passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/list_status.php') . ' ' . escapeshellarg((string) ($argv[1] ?? '')) . ' ' . escapeshellarg($out), $code);
if ($code === 0) passthru('node ' . escapeshellarg(__DIR__ . '/list_status.mjs') . ' ' . escapeshellarg($out), $code);
exit($code);
