<?php
// #2528's Done-when, "support-action-result-test passes": runs action_result.php (one-time keys, Look now, failures, the save conflict, the
// late step, on MariaDB) and then action_result.mjs (the page in Chromium at 1280 and 390, on the copy action_result.php laid out); passes
// only if both do. node and Playwright come from the release check's own setup.
//   MYSQL_TEST_DSN=… php support-action-result-test.php <site root copy>/app [<site root copy>/website]
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); $web = rtrim($argv[2] ?? '', '/') ?: dirname($app) . '/website';
$out = sys_get_temp_dir() . '/sar-' . bin2hex(random_bytes(3));
passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/action_result.php') . ' ' . escapeshellarg($app) . ' ' . escapeshellarg($web) . ' ' . escapeshellarg($out), $c1);
if ($c1 !== 0) exit(1);
passthru('node ' . escapeshellarg(__DIR__ . '/action_result.mjs') . ' ' . escapeshellarg($out), $c2);
exit($c2 === 0 ? 0 : 1);
