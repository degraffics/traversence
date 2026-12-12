<?php
// Staging's nightly full pass failed 3 nights ("illegal mix of collations", StagingSync.php passTable), then failed again after
// release #469 with error 1253 (COLLATE utf8mb4_unicode_ci on a binary MD5 hash; #667). Every comparison of stg_base's columns
// with live's values now CONVERTs each side to utf8mb4 before COLLATE. Usage: php collation.php <app folder> [--db]
// The source check needs no database; with --db it also runs the passTable comparisons on a local MySQL/MariaDB (root over the
// socket) under the connection charsets utf8mb4, binary and latin1 (the CEO's review rule of 2026-12-10: SQL is run, not read).
$app = rtrim($argv[1] ?? '', '/'); $s = (string) @file_get_contents("$app/lib/StagingSync.php"); $f = 0;
$t = function (string $n, bool $ok) use (&$f) { echo ($ok ? '  ok  ' : 'FAIL  ') . $n . "\n"; if (!$ok) $f++; };
foreach ([
    "b.tbl = CONVERT(' . \$tn . ' USING utf8mb4) COLLATE utf8mb4_unicode_ci",
    "b.k = CONVERT(' . self::keySql(\$m['pk'], 'l') . ' USING utf8mb4) COLLATE utf8mb4_unicode_ci",
    "k VARCHAR(191) COLLATE utf8mb4_unicode_ci NOT NULL, lh CHAR(32)",
    "COLUMN_NAME = 'k'",
    "CONVERT(b.lh USING utf8mb4) COLLATE utf8mb4_unicode_ci <> CONVERT((' . self::hashSql(\$cols, 'l') . ') USING utf8mb4) COLLATE utf8mb4_unicode_ci",
    "CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci",
] as $n) $t(substr($n, 0, 60) . '…', str_contains($s, $n));
$t('no COLLATE straight on the MD5 hash', !preg_match("/hashSql\\(\\\$cols, 'l'\\) \\. '\\) COLLATE/", $s));
$t('no bare b.tbl = table-name comparison', !preg_match("/b\\.tbl = ' \\. \\\$tn/", $s));
$t('no bare b.k = keySql comparison', !preg_match("/b\\.k = ' \\. self::keySql/", $s));
$t('removed-rows query no longer joins live on keySql(l) (a scan of live per base row: the night never finished, #367)', !preg_match("/LEFT JOIN ' \\. self::q\\(\\\$l, \\\$t\\) \\. ' l ON b\\.k/", $s));
$t('removed-rows check reads the base a chunk at a time and looks live up by its own key', str_contains($s, 'ORDER BY b.k LIMIT') && str_contains($s, "IN (' . implode(',', \$ids)"));
if (in_array('--db', $argv, true)) {
    $hash = "MD5(CONCAT_WS('|', IFNULL(HEX(CAST(l.id AS BINARY)),'N'), IFNULL(HEX(CAST(l.name AS BINARY)),'N')))";
    $u = fn (string $x) => 'CONVERT(' . $x . ' USING utf8mb4) COLLATE utf8mb4_unicode_ci';
    $sql = 'SELECT l.id FROM l LEFT JOIN b ON ' . 'b.tbl = ' . $u("'l'") . ' AND ' . 'b.k = ' . $u('CAST(l.id AS CHAR)')
         . ' WHERE (b.k IS NULL OR ' . $u('b.lh') . ' <> ' . $u('(' . $hash . ')') . ') ORDER BY l.id';
    $pdo = new PDO('mysql:unix_socket=' . (getenv('MYSQL_SOCKET') ?: '/run/mysqld/mysqld.sock'), getenv('MYSQL_USER') ?: 'root', getenv('MYSQL_PASS') ?: '');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec('CREATE DATABASE IF NOT EXISTS stg_collation_test'); $pdo->exec('USE stg_collation_test');
    $pdo->exec('DROP TABLE IF EXISTS b'); $pdo->exec('DROP TABLE IF EXISTS l');
    $pdo->exec('CREATE TABLE b (tbl VARCHAR(64), k VARCHAR(191), lh CHAR(32), PRIMARY KEY (tbl, k)) DEFAULT CHARSET=utf8mb4 COLLATE utf8mb4_unicode_ci');
    $pdo->exec('CREATE TABLE l (id INT, name VARCHAR(20)) DEFAULT CHARSET=utf8mb4 COLLATE utf8mb4_unicode_ci');
    $pdo->exec("INSERT INTO l VALUES (1,'a'),(2,'b')");
    $pdo->exec("INSERT INTO b SELECT 'l', CAST(l.id AS CHAR), " . $hash . " FROM l WHERE l.id = 1");
    foreach (['utf8mb4', 'binary', 'latin1'] as $cs) {
        $pdo->exec('SET NAMES ' . $cs);
        try { $ids = $pdo->query($sql)->fetchAll(PDO::FETCH_COLUMN); $t('runs with the connection at ' . $cs . ', only the changed row', array_map('intval', $ids) === [2]); }
        catch (Throwable $x) { $t('runs with the connection at ' . $cs . ': ' . $x->getMessage(), false); }
    }
    $pdo->exec('DROP DATABASE stg_collation_test');
}
exit($f ? 1 : 0);
