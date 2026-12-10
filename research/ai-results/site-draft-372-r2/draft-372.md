PLAN:
- StagingSync::ensure: create stg_base with k COLLATE utf8mb4_unicode_ci. For an existing table, read k's collation from information_schema.COLUMNS (the staging DB) and ALTER ... CONVERT TO utf8mb4 COLLATE utf8mb4_unicode_ci only when it differs, so a second run changes nothing.
- StagingSync::passTable, the two lines at 605/613: drop COLLATE from the b.k side so the PK (tbl,k) stays usable. Keep one explicit COLLATE utf8mb4_unicode_ci on the keySql() side. That avoids an illegal-mix error whatever the live column collation is.
- New migration, guarded through information_schema with PREPARE/EXECUTE and DATABASE(). It skips when stg_base is absent or k is already utf8mb4_unicode_ci. It is safe twice and has no DELIMITER.
- Not carried out here: the test extension in tools/staging-tests/collation.php. That file was not provided, so I did not write the test, and no test file goes under app/.

FILES:
app/lib/StagingSync.php @ 68e479b8f315a668
app/migrations/2026-12-09_staging_collation.sql @ new

CHANGES:
=== app/lib/StagingSync.php ===
<<<<<<< OLD
        $c->exec('CREATE TABLE IF NOT EXISTS ' . self::q($s, 'stg_base') . ' (tbl VARCHAR(64) NOT NULL, k VARCHAR(191) NOT NULL, lh CHAR(32) NOT NULL, sh CHAR(32) NOT NULL, at DATETIME NOT NULL, PRIMARY KEY (tbl, k)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
=======
        $c->exec('CREATE TABLE IF NOT EXISTS ' . self::q($s, 'stg_base') . ' (tbl VARCHAR(64) NOT NULL, k VARCHAR(191) COLLATE utf8mb4_unicode_ci NOT NULL, lh CHAR(32) NOT NULL, sh CHAR(32) NOT NULL, at DATETIME NOT NULL, PRIMARY KEY (tbl, k)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        // an existing stg_base: align k's collation (only when it differs, so a second run changes nothing)
        $cs = $c->prepare("SELECT COLLATION_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'stg_base' AND COLUMN_NAME = 'k'");
        $cs->execute([$s]);
        $have = $cs->fetchColumn();
        if ($have !== false && strtolower((string) $have) !== 'utf8mb4_unicode_ci') {
            $c->exec('ALTER TABLE ' . self::q($s, 'stg_base') . ' CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        }
>>>>>>> NEW
<<<<<<< OLD
 AND b.k COLLATE utf8mb4_unicode_ci = ' . self::keySql($m['pk'], 'l') . ' COLLATE utf8mb4_unicode_ci'
=======
 AND b.k = ' . self::keySql($m['pk'], 'l') . ' COLLATE utf8mb4_unicode_ci'
>>>>>>> NEW
<<<<<<< OLD
 ON b.k COLLATE utf8mb4_unicode_ci = ' . self::keySql($m['pk'], 'l') . ' COLLATE utf8mb4_unicode_ci WHERE b.tbl
=======
 ON b.k = ' . self::keySql($m['pk'], 'l') . ' COLLATE utf8mb4_unicode_ci WHERE b.tbl
>>>>>>> NEW

=== app/migrations/2026-12-09_staging_collation.sql ===
<<<<<<< OLD
=======
-- Align stg_base.k with utf8mb4_unicode_ci so StagingSync's pass joins use the primary key.
-- Safe twice: skipped when stg_base is absent or k already has that collation. No DELIMITER (R34).
SET @sql = (SELECT IF(
    EXISTS (SELECT 1 FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'stg_base' AND COLUMN_NAME = 'k'
              AND COLLATION_NAME <> 'utf8mb4_unicode_ci'),
    'ALTER TABLE stg_base CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci',
    'SELECT 1'));
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
>>>>>>> NEW

QUESTIONS:
- tools/staging-tests/collation.php was not provided. The apply session needs to extend it as the ticket says: run ensure() twice, assert k's collation, and assert EXPLAIN on the pass query shows key PRIMARY.
- I cannot see which database the migration runner is connected to. The migration assumes it runs inside each staging DB where stg_base lives; ensure() covers the per-realm case.
