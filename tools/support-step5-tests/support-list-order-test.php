<?php
// #2570's Done-when, "one order function used by listByStatus, listPage and nextInOrder; list_status.php and page.php pass": runs list_order.php
// (the two lists agree, the source uses listOrder alone), list_status.php and page.php on <site root>/app, their pages written to a temporary folder;
// exits non-zero if any fails.
//   MYSQL_TEST_DSN=… php support-list-order-test.php <site root>/app [<site root>/website]
declare(strict_types=1);
$app = (string) ($argv[1] ?? ''); $code = 0;
foreach (['list_order.php' => false, 'list_status.php' => true, 'page.php' => true] as $t => $needsOut) {
    $out = sys_get_temp_dir() . '/sq-list-order-' . getmypid() . '-' . basename($t, '.php'); if ($needsOut) @mkdir($out, 0777, true);
    passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/' . $t) . ' ' . escapeshellarg($app) . ($needsOut ? ' ' . escapeshellarg($out) : ''), $c);
    echo "$t: exit $c\n"; if ($c !== 0) $code = 1;
}
echo $code ? "support-list-order-test FAILED\n" : "support-list-order-test passes\n"; exit($code);
