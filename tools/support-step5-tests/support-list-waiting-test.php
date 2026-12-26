<?php
// #2536's Done-when, "support-list-waiting-test passes": runs list_waiting.php on <site root>/app, its pages written to a temporary folder, with its exit code.
//   MYSQL_TEST_DSN=… php support-list-waiting-test.php <site root>/app [<site root>/website]
declare(strict_types=1);
$out = sys_get_temp_dir() . '/sq-list-waiting-' . getmypid(); @mkdir($out, 0777, true);
passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/list_waiting.php') . ' ' . escapeshellarg((string) ($argv[1] ?? '')) . ' ' . escapeshellarg($out), $code);
exit($code);
