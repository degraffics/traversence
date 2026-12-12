<?php
// Evidence for #372 (its Done when): the migration run twice (second a no-op) and EXPLAIN showing passTable's two queries use
// stg_base's PRIMARY (tbl,k). Runs on a test database (DB_HOST/DB_USERNAME/DB_PASSWORD). Usage: php collation-explain.php <migration.sql>
$mig = (string) @file_get_contents($argv[1] ?? ''); $f = 0;
$t = function (string $n, bool $ok) use (&$f) { echo ($ok ? '  ok  ' : 'FAIL  ') . $n . "\n"; if (!$ok) $f++; };
$t('migration file read', $mig !== '');
$pdo = new PDO('mysql:host=' . (getenv('DB_HOST') ?: '127.0.0.1'), getenv('DB_USERNAME') ?: 'root', getenv('DB_PASSWORD') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('DROP DATABASE IF EXISTS stg_coll_372'); $pdo->exec('CREATE DATABASE stg_coll_372 DEFAULT CHARSET utf8mb4 COLLATE utf8mb4_general_ci'); $pdo->exec('USE stg_coll_372');
$run = function () use ($pdo, $mig) { foreach (array_filter(array_map('trim', preg_split('/;\s*(\n|$)/', preg_replace('/^--.*$/m', '', $mig)))) as $st) { $r = $pdo->query($st); if ($r) $r->fetchAll(); $r = null; } };
$col = fn () => $pdo->query("SELECT COLLATION_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'stg_base' AND COLUMN_NAME = 'k'")->fetchColumn();
$run(); $t('no stg_base: migration skips (no error)', $col() === false);
$pdo->exec('CREATE TABLE stg_base (tbl VARCHAR(64) NOT NULL, k VARCHAR(191) NOT NULL, lh CHAR(32) NOT NULL, sh CHAR(32) NOT NULL, at DATETIME NOT NULL, PRIMARY KEY (tbl, k)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci');
$t('before: k is utf8mb4_general_ci', $col() === 'utf8mb4_general_ci');
$run(); $t('run 1: k is utf8mb4_unicode_ci', $col() === 'utf8mb4_unicode_ci');
$run(); $t('run 2 (no-op): k still utf8mb4_unicode_ci, no error', $col() === 'utf8mb4_unicode_ci');
$pdo->exec('CREATE TABLE l (id INT PRIMARY KEY, name VARCHAR(20)) DEFAULT CHARSET=utf8mb4 COLLATE utf8mb4_unicode_ci');
for ($i = 1; $i <= 2000; $i++) { $pdo->exec("INSERT INTO l VALUES ($i,'n$i')"); $pdo->exec("INSERT INTO stg_base VALUES ('l','$i',MD5('$i'),MD5('$i'),NOW())"); }
$pdo->query('ANALYZE TABLE l, stg_base')->fetchAll();
$u = fn (string $x) => 'CONVERT(' . $x . ' USING utf8mb4) COLLATE utf8mb4_unicode_ci';
$k = 'CAST(l.id AS CHAR)';
$q = [
  'pass 1 (changed/new rows)' => "SELECT $k AS k FROM l LEFT JOIN stg_base b ON b.tbl = " . $u("'l'") . " AND b.k = " . $u($k) . " WHERE (b.k IS NULL OR b.lh <> " . $u("MD5($k)") . ")",
  'pass 2 (rows live lost)' => "SELECT b.k FROM stg_base b LEFT JOIN l ON b.k = " . $u($k) . " WHERE b.tbl = " . $u("'l'") . " AND b.lh <> '' AND l.id IS NULL",
];
foreach ($q as $n => $sql) {
    $keys = [];
    foreach ($pdo->query('EXPLAIN ' . $sql)->fetchAll(PDO::FETCH_ASSOC) as $r) if (($r['table'] ?? '') === 'b') $keys[] = (string) ($r['key'] ?? '');
    $t("EXPLAIN $n: stg_base uses key PRIMARY (got " . implode(',', $keys) . ')', in_array('PRIMARY', $keys, true));
}
$pdo->exec('DROP DATABASE stg_coll_372');
exit($f ? 1 : 0);
