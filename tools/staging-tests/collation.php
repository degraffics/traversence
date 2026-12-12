<?php
// Staging's nightly full pass failed 3 nights ("illegal mix of collations", StagingSync.php passTable), then failed again after
// release #469 with error 1253 (COLLATE utf8mb4_unicode_ci on a binary MD5 hash; #667). Every comparison of stg_base's columns
// with live's values now CONVERTs each side to utf8mb4 before COLLATE. Usage: php collation.php <app folder> [--db]
// The source check needs no database; with --db it also runs the passTable comparisons on a local MySQL/MariaDB (root over the
// socket) under the connection charsets utf8mb4, binary and latin1 (the CEO's review rule of 2026-12-10: SQL is run, not read).
// With --live <repo root>: #372's Done when on the mirror's own code (see below).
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
// --live (#372, rework after its verify, task call 372-261212153524): the evidence on the live mirror's own code, not hand-copied SQL.
// The migration is read from the live release's zip in git (its sha256 checked against deliveries/staging-collation-372.json, as the
// mirror doesn't carry app/migrations/), run twice on a stg_base left in utf8mb4_general_ci; then the mirror's StagingSync::ensure()
// is shown converting such a table itself, and its passTable() is run on a 20,000-row table: every SQL it sends is logged and EXPLAINed
// (stg_base must use PRIMARY), it must finish and find just the changed and the removed row. Test database from DB_HOST/DB_USERNAME/DB_PASSWORD.
//   php collation.php <app folder> --live <repo root>
if (($i = array_search('--live', $argv, true)) !== false) {
    $repo = rtrim($argv[$i + 1] ?? '.', '/');
    $zip = tempnam(sys_get_temp_dir(), 'z372');
    exec('git -C ' . escapeshellarg($repo) . ' show 7dd39165d:releases/inbox/staging-collation-372.zip > ' . escapeshellarg($zip), $o, $rc);
    $mig = $rc === 0 ? (string) @file_get_contents('zip://' . $zip . '#app/migrations/2026-12-09_staging_collation.sql') : '';
    $want = (string) (json_decode((string) @file_get_contents("$repo/deliveries/staging-collation-372.json"), true)['files']['app/migrations/2026-12-09_staging_collation.sql']['sha256'] ?? '');
    $t('migration read from the live release zip, sha256 = the delivery record (' . substr($want, 0, 12) . '…)', $mig !== '' && hash('sha256', $mig) === $want);
    $t('migration: no DELIMITER, no IF NOT EXISTS in ALTER, guarded by information_schema', !preg_match('/DELIMITER|ALTER[^;]*IF NOT EXISTS/i', $mig) && str_contains($mig, 'information_schema.COLUMNS'));
    $o2 = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC];
    $pdo = new class('mysql:host=' . (getenv('DB_HOST') ?: '127.0.0.1') . ';charset=utf8mb4', getenv('DB_USERNAME') ?: 'root', getenv('DB_PASSWORD') ?: '', $o2) extends PDO {
        public array $log = [];
        public function query(string $q, ?int $m = null, mixed ...$a): PDOStatement|false { $this->log[] = $q; return $m === null ? parent::query($q) : parent::query($q, $m, ...$a); }
        public function prepare(string $q, array $o = []): PDOStatement|false { $this->log[] = $q; return parent::prepare($q, $o); }
    };
    foreach (['lv_c372', 'sg_c372'] as $d) { $pdo->exec("DROP DATABASE IF EXISTS $d"); $pdo->exec("CREATE DATABASE $d DEFAULT CHARSET utf8mb4 COLLATE utf8mb4_general_ci"); }
    $col = fn () => $pdo->query("SELECT COLLATION_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = 'sg_c372' AND TABLE_NAME = 'stg_base' AND COLUMN_NAME = 'k'")->fetchColumn();
    $run = function () use ($pdo, $mig) { $pdo->exec('USE sg_c372'); foreach (array_filter(array_map('trim', preg_split('/;\s*(\n|$)/', preg_replace('/^--.*$/m', '', $mig)))) as $st) { $r = $pdo->query($st); if ($r) $r->fetchAll(); $r = null; } };
    try { $run(); $t('migration with no stg_base: skips, no error', $col() === false); } catch (Throwable $x) { $t('migration with no stg_base: ' . $x->getMessage(), false); }
    $old = 'CREATE TABLE sg_c372.stg_base (tbl VARCHAR(64) NOT NULL, k VARCHAR(191) NOT NULL, lh CHAR(32) NOT NULL, sh CHAR(32) NOT NULL, at DATETIME NOT NULL, PRIMARY KEY (tbl, k)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci';
    $pdo->exec($old);
    $t('before: stg_base.k is utf8mb4_general_ci', $col() === 'utf8mb4_general_ci');
    try { $run(); $t('migration run 1: k is utf8mb4_unicode_ci', $col() === 'utf8mb4_unicode_ci'); $run(); $t('migration run 2 (a no-op): still utf8mb4_unicode_ci, no error', $col() === 'utf8mb4_unicode_ci'); }
    catch (Throwable $x) { $t('migration runs: ' . $x->getMessage(), false); }
    $pdo->exec('DROP TABLE sg_c372.stg_base'); $pdo->exec($old);   // as an earlier realm DB the migration never ran in: ensure() is the authority
    putenv('TV_TEST=1'); foreach (['DB_HOST' => '127.0.0.1', 'DB_USERNAME' => 'root', 'DB_PASSWORD' => ''] as $e => $d) if (getenv($e) === false) putenv("$e=$d");
    putenv('DB_DATABASE=lv_c372');   // catchUpKey's own reads of live (Database::connection) go to the test's live database
    require_once "$app/lib/Database.php"; require_once "$app/lib/StagingSync.php";
    (new ReflectionProperty('StagingSync', 'pairs'))->setValue(null, ['main' => [$pdo, 'lv_c372', 'sg_c372']]);
    $pdo->exec('CREATE TABLE lv_c372.entities (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, name VARCHAR(100), about TEXT) DEFAULT CHARSET utf8mb4 COLLATE utf8mb4_general_ci');
    $pdo->exec('CREATE TABLE lv_c372.entity_metadata (entity_id INT UNSIGNED NOT NULL, mkey VARCHAR(40) NOT NULL, mval TEXT, PRIMARY KEY (entity_id, mkey)) DEFAULT CHARSET utf8mb4 COLLATE utf8mb4_general_ci');
    for ($b = 0; $b < 20; $b++) {
        $v = []; $w = [];
        for ($j = 1; $j <= 1000; $j++) { $n = $b * 1000 + $j; $v[] = "($n,'Place $n','About $n')"; $w[] = "($n,'hours','7-$n')"; }
        $pdo->exec('INSERT INTO lv_c372.entities VALUES ' . implode(',', $v)); $pdo->exec('INSERT INTO lv_c372.entity_metadata VALUES ' . implode(',', $w));
    }
    $tested = 0;
    foreach (['entities' => ['id'], 'entity_metadata' => ['entity_id', 'mkey']] as $tb => $pk) {
        $cols = $pdo->query("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = 'lv_c372' AND TABLE_NAME = '$tb' ORDER BY ORDINAL_POSITION")->fetchAll(PDO::FETCH_COLUMN);
        $pdo->exec("CREATE TABLE sg_c372.$tb LIKE lv_c372.$tb"); $pdo->exec("INSERT INTO sg_c372.$tb SELECT * FROM lv_c372.$tb");
        $pdo->exec("INSERT INTO sg_c372.stg_base SELECT '$tb', " . StagingSync::keySql($pk, 'l') . ', ' . StagingSync::hashSql($cols, 'l') . ', ' . StagingSync::hashSql($cols, 'l') . ", NOW() FROM lv_c372.$tb l");
    }
    $pdo->exec("UPDATE lv_c372.entities SET name = 'Changed' WHERE id = 7777"); $pdo->exec('DELETE FROM lv_c372.entities WHERE id = 15000');
    $pdo->exec("UPDATE lv_c372.entity_metadata SET mval = 'x' WHERE entity_id = 42"); $pdo->exec('DELETE FROM lv_c372.entity_metadata WHERE entity_id = 19999');
    $pdo->query('ANALYZE TABLE lv_c372.entities, lv_c372.entity_metadata, sg_c372.stg_base')->fetchAll();
    foreach (['entities', 'entity_metadata'] as $tb) {
        $pdo->log = []; $t0 = microtime(true);
        try { $res = StagingSync::passTable('main', $tb); } catch (Throwable $x) { $res = null; $t("passTable($tb): " . $x->getMessage(), false); continue; }
        $secs = microtime(true) - $t0;
        if ($tb === 'entities') $t('ensure() (the mirror\'s) turned the old stg_base.k to utf8mb4_unicode_ci', $col() === 'utf8mb4_unicode_ci');
        $t(sprintf('passTable(%s) on 20,000 rows finished in %.2fs, 2 keys found (the changed row and the removed one): %s', $tb, $secs, json_encode($res)), array_sum((array) $res) === 2 && !isset($res['error']) && $secs < 30);
        $seen = [];
        foreach ($pdo->log as $q) {
            if (!preg_match('/\bstg_base\b. b\b/', $q) || !preg_match('/^\s*SELECT/i', $q)) continue;
            $kind = str_contains($q, 'LEFT JOIN') ? 'changed/new rows' : 'base chunks (removed rows)';
            foreach ($pdo->query('EXPLAIN ' . str_replace('?', "''", $q))->fetchAll() as $r) if (($r['table'] ?? '') === 'b') $seen[$kind][] = (string) ($r['key'] ?? '') . '/' . ($r['type'] ?? '');
        }
        foreach ($seen as $kind => $keys) {
            $t("EXPLAIN passTable($tb) $kind, " . count($keys) . ' quer' . (count($keys) === 1 ? 'y' : 'ies') . ': stg_base uses PRIMARY every time (' . implode(',', array_unique($keys)) . ')', !array_filter($keys, fn ($k) => !str_starts_with($k, 'PRIMARY/')));
            $tested++;
        }
    }
    $t('both of passTable\'s stg_base queries were EXPLAINed for both tables', $tested >= 4);
    foreach (['lv_c372', 'sg_c372'] as $d) $pdo->exec("DROP DATABASE $d");
    @unlink($zip);
}
exit($f ? 1 : 0);
