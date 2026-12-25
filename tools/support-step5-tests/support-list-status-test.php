<?php
// #2526's Done-when, "support-list-status-test passes": runs list_status.php on <site root>/app, its pages written to a temporary folder, with its exit code.
//   MYSQL_TEST_DSN=… php support-list-status-test.php <site root>/app [<site root>/website]
declare(strict_types=1);
$out = sys_get_temp_dir() . '/sq-list-status-' . getmypid(); @mkdir($out, 0777, true);
passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/list_status.php') . ' ' . escapeshellarg((string) ($argv[1] ?? '')) . ' ' . escapeshellarg($out), $code);
exit($code);
