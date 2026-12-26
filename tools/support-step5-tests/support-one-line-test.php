<?php
// #2527's Done-when, "support-one-line-test passes": runs one_line.php (the one line, its count and lateness, the wheel, the API's read; fails closed)
// and one_line_mask.php (the mask against release 1's real access()) with the same arguments; passes only if both do.
//   MYSQL_TEST_DSN=… php support-one-line-test.php <site root copy>/app <site root copy>/website
declare(strict_types=1);
$a = implode(' ', array_map('escapeshellarg', array_slice($argv, 1, 2)));   // the app, and the website (beside it when not given)
$code = 0;
foreach (['one_line.php', 'one_line_mask.php'] as $t) { passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/' . $t) . ' ' . $a, $c); if ($c !== 0) $code = 1; }
exit($code);
