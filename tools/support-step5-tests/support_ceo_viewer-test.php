<?php
// #2569's Done-when, "support_ceo_viewer-test passes": runs support_ceo_viewer.php on <site root>/app, with its exit code.
//   MYSQL_TEST_DSN=… php support_ceo_viewer-test.php <site root>/app
declare(strict_types=1);
passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/support_ceo_viewer.php') . ' ' . escapeshellarg((string) ($argv[1] ?? '')), $code);
exit($code);
