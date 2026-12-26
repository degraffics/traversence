<?php
// #2543's Done-when, "support-visibility-details-test passes": runs test_support_visibility_details.php with the same arguments and exit code.
//   MYSQL_TEST_DSN=… php support-visibility-details-test.php <site root>/app [<site root>/website]
declare(strict_types=1);
passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/test_support_visibility_details.php') . ' ' . implode(' ', array_map('escapeshellarg', array_slice($argv, 1))), $code);
exit($code);
