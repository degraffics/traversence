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
// #372 rework: the migration run twice and EXPLAIN of both passTable queries, on a real server (needs --db; the migration is read from
// <app>/migrations/ or the MIGRATION env var, since the mirror holds no migrations folder).
if (in_array('--db', $argv, true)) {
    $mig = (string) @file_get_contents(getenv('MIGRATION') ?: "$app/migrations/2026-12-09_staging_collation.sql");
    $t('migration file found', $mig !== '');
    $pdo->exec('CREATE DATABASE IF NOT EXISTS stg_collation_test'); $pdo->exec('USE stg_collation_test'); $pdo->exec('SET NAMES utf8mb4');
    foreach (['b', 'l', 'stg_base'] as $x) $pdo->exec("DROP TABLE IF EXISTS $x");
    $kcol = function () use ($pdo) { return $pdo->query("SELECT COLLATION_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'stg_base' AND COLUMN_NAME = 'k'")->fetchColumn(); };
    $run = function () use ($pdo, $mig) { foreach (array_filter(array_map('trim', preg_split('/;\\s*\\n/', preg_replace('/^--.*$/m', '', $mig)))) as $q) $pdo->query(rtrim($q, ";"))->fetchAll(); };
    $run(); $t('migration with no stg_base is a no-op', $kcol() === false);
    $pdo->exec('CREATE TABLE stg_base (tbl VARCHAR(64) NOT NULL, k VARCHAR(191) NOT NULL, lh CHAR(32) NOT NULL, sh CHAR(32) NOT NULL, at DATETIME NOT NULL, PRIMARY KEY (tbl, k)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci');
    $t('old table starts in another collation', $kcol() === 'utf8mb4_general_ci');
    $run(); $t('first run converts k to utf8mb4_unicode_ci', $kcol() === 'utf8mb4_unicode_ci');
    $run(); $t('second run is a no-op (still unicode_ci, no error)', $kcol() === 'utf8mb4_unicode_ci');
    $pdo->exec('CREATE TABLE l (id INT PRIMARY KEY, name VARCHAR(20)) DEFAULT CHARSET=utf8mb4 COLLATE utf8mb4_unicode_ci');
    for ($i = 1; $i <= 500; $i++) { $pdo->exec("INSERT INTO l VALUES ($i,'n$i')"); $pdo->exec("INSERT INTO stg_base VALUES ('l','$i','x','x',NOW())"); }
    $pdo->query("ANALYZE TABLE l, stg_base")->fetchAll();
    $key = 'CONVERT(CAST(l.id AS CHAR) USING utf8mb4) COLLATE utf8mb4_unicode_ci';
    $q1 = "SELECT l.id FROM l LEFT JOIN stg_base b ON b.tbl = CONVERT('l' USING utf8mb4) COLLATE utf8mb4_unicode_ci AND b.k = $key WHERE (b.k IS NULL OR b.lh <> 'y')";
    $q2 = "SELECT b.k FROM stg_base b LEFT JOIN l ON b.k = $key WHERE b.tbl = CONVERT('l' USING utf8mb4) COLLATE utf8mb4_unicode_ci AND b.lh <> '' AND l.id IS NULL";
    foreach ([1 => $q1, 2 => $q2] as $n => $q) {
        $rows = $pdo->query('EXPLAIN ' . $q)->fetchAll(PDO::FETCH_ASSOC);
        $b = array_values(array_filter($rows, fn ($r) => $r['table'] === 'b'));
        $t("EXPLAIN of passTable query $n uses key PRIMARY on stg_base" . ($b ? ' (' . $b[0]['key'] . ', ' . $b[0]['type'] . ')' : ''), $b && $b[0]['key'] === 'PRIMARY');
    }
    $pdo->exec('DROP DATABASE stg_collation_test');
}
exit($f ? 1 : 0);
