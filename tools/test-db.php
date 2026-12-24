<?php
// The local test database for the PHP tests, from tools/test-db.json (#2383 item 2; the Python side is tools/page-audit/testdb.py).
// Every variable the environment doesn't set is filled from tools/test-db.local.json (gitignored, a session's own MariaDB), then
// tools/test-db.json (committed: 127.0.0.1, tv/tv, lv_main, as the site test setup). Loopback or a unix socket only: a file naming any
// other host stops the test, so a config file can never point a test at a live database. PHP 8.0 (R37).
//   require_once __DIR__ . '/../test-db.php';   // before the test's first getenv('MYSQL_TEST_DSN')
(function () {
    $loop = ['127.0.0.1', 'localhost', '::1'];
    $vals = [];
    foreach (['test-db.json', 'test-db.local.json'] as $f) {   // committed first, the local file on top
        $p = __DIR__ . '/' . $f;
        if (!is_file($p)) continue;
        $d = json_decode((string) file_get_contents($p), true);
        if (!is_array($d)) { fwrite(STDERR, "tools/$f isn't valid JSON\n"); exit(2); }
        foreach ($d as $k => $v) if ($k[0] !== '_') $vals[$k] = (string) $v;
    }
    foreach (['DB_HOST', 'BENCH_DB_HOST'] as $k) {
        if (isset($vals[$k]) && !in_array(trim($vals[$k]), $loop, true)) { fwrite(STDERR, "test-db: $k is not loopback (never a live database)\n"); exit(2); }
    }
    if (isset($vals['MYSQL_TEST_DSN']) && strpos($vals['MYSQL_TEST_DSN'], 'unix_socket=') === false) {
        if (!preg_match('/(?:^|[:;])host=([^;]+)/', $vals['MYSQL_TEST_DSN'], $m) || !in_array(trim($m[1]), $loop, true)) {
            fwrite(STDERR, "test-db: MYSQL_TEST_DSN is not loopback (never a live database)\n"); exit(2);
        }
    }
    // a group at a time (MYSQL_TEST_*, BENCH_DB_*, DB_*): a group the environment sets any of is left wholly to it, so a session's own
    // MYSQL_TEST_DSN (a socket, user root) is never paired with the file's user tv
    $group = function ($k) { foreach (['MYSQL_TEST_', 'BENCH_DB_', 'DB_'] as $g) if (strpos($k, $g) === 0) return $g; return $k; };
    $taken = [];
    foreach ($vals as $k => $v) if ((string) getenv($k) !== '') $taken[$group($k)] = true;
    foreach (['MYSQL_TEST_DSN', 'MYSQL_TEST_USER', 'MYSQL_TEST_PASS', 'DB_HOST', 'DB_USERNAME', 'DB_PASSWORD', 'DB_DATABASE', 'BENCH_DB_HOST', 'BENCH_DB_USER', 'BENCH_DB_PASS', 'BENCH_DB_NAME'] as $k)
        if ((string) getenv($k) !== '') $taken[$group($k)] = true;
    foreach ($vals as $k => $v) {
        if (empty($taken[$group($k)]) && (string) getenv($k) === '') putenv("$k=$v");
    }
})();
