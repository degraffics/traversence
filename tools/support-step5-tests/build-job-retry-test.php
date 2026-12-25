<?php
// #2523's Done-when, "build-job-retry-test passes": runs build_job_retry.php (and through it build_job_finish.php) with the same arguments and exit code.
//   MYSQL_TEST_DSN=… php build-job-retry-test.php <site root>/app
declare(strict_types=1);
passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/build_job_retry.php') . ' ' . implode(' ', array_map('escapeshellarg', array_slice($argv, 1))), $code);
exit($code);
