<?php
// #2590's Done-when: the support list fits the admin at 1280. Runs list_status.php on <site root>/app (late rows on the pages; the Date and Due cells
// never kept on one line, only their date), with its exit code. Its browser half, list_status.mjs (the table beside a 240px side rail at 1280), needs
// Chromium, which release-send's runner doesn't have: the builder and Release & QA run it, and live-read support checks it at Verify.
//   MYSQL_TEST_DSN=… php support-list-wrap-test.php <site root>/app [<site root>/website]
declare(strict_types=1);
$out = sys_get_temp_dir() . '/sq-list-wrap-' . getmypid(); @mkdir($out, 0777, true);
passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/list_status.php') . ' ' . escapeshellarg((string) ($argv[1] ?? '')) . ' ' . escapeshellarg($out), $code);
exit($code);
