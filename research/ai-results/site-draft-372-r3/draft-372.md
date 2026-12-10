PLAN:
- StagingSync::ensure creates stg_base with `k VARCHAR(191) COLLATE utf8mb4_unicode_ci`.
- For an existing stg_base, ensure reads k's collation from information_schema.COLUMNS for that realm's staging DB and runs `ALTER TABLE ... CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci` only when it differs (safe twice; no IF NOT EXISTS, no DELIMITER).
- passTable: the bare indexed `b.k` loses its COLLATE so the PK (tbl,k) is used. One explicit `COLLATE utf8mb4_unicode_ci` stays on the keySql() side. Both queries are changed.
- Migration: an information_schema-guarded PREPARE/EXECUTE on DATABASE() that skips when stg_base is absent or k is already unicode_ci. ensure() is the authority for each realm's staging DB; the migration covers only the DB it runs in.
- Test file tools/staging-tests/collation.php is not in my allowed files; the apply session extends it per the brief.

FILES:
app/lib/StagingSync.php @ 68e479b8f315a668
app/migrations/2026-12-09_staging_collation.sql @ new

CHANGES:
=== app/lib/StagingSync.php ===
<<<<<<< OLD
(tbl VARCHAR(64) NOT NULL, k VARCHAR(191) NOT NULL, lh CHAR(32) NOT NULL, sh CHAR(32) NOT NULL, at DATETIME NOT NULL, PRIMARY KEY (tbl, k)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
=======
(tbl VARCHAR(64) NOT NULL, k VARCHAR(191) COLLATE utf8mb4_unicode_ci NOT NULL, lh CHAR(32) NOT NULL, sh CHAR(32) NOT NULL, at DATETIME NOT NULL, PRIMARY KEY (tbl, k)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        $st = $c->prepare("SELECT COLLATION_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'stg_base' AND COLUMN_NAME = 'k'");
        $st->execute([$s]);
        $kc = $st->fetchColumn();
        if ($kc !== false && strtolower((string) $kc) !== 'utf8mb4_unicode_ci') $c->exec('ALTER TABLE ' . self::q($s, 'stg_base') . ' CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
>>>>>>> NEW
<<<<<<< OLD
b.k COLLATE utf8mb4_unicode_ci = ' . self::keySql($m['pk'], 'l') . ' COLLATE utf8mb4_unicode_ci'
                 . ' WHERE (b.k IS NULL
=======
b.k = ' . self::keySql($m['pk'], 'l') . ' COLLATE utf8mb4_unicode_ci'
                 . ' WHERE (b.k IS NULL
>>>>>>> NEW
<<<<<<< OLD
ON b.k COLLATE utf8mb4_unicode_ci = ' . self::keySql($m['pk'], 'l') . ' COLLATE utf8mb4_unicode_ci WHERE b.tbl
=======
ON b.k = ' . self::keySql($m['pk'], 'l') . ' COLLATE utf8mb4_unicode_ci WHERE b.tbl
>>>>>>> NEW

=== app/migrations/2026-12-09_staging_collation.sql ===
<<<<<<< OLD
=======
-- Align stg_base.k to utf8mb4_unicode_ci so StagingSync's pass uses the (tbl,k) primary key.
-- Safe twice: skips when stg_base is absent or k is already utf8mb4_unicode_ci. Covers only the DB it runs in;
-- StagingSync::ensure() does the same per realm staging DB.
SET @stg_need = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'stg_base' AND COLUMN_NAME = 'k' AND COLLATION_NAME <> 'utf8mb4_unicode_ci');
SET @stg_sql = IF(@stg_need > 0, 'ALTER TABLE stg_base CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci', 'SELECT 1');
PREPARE stg_stmt FROM @stg_sql;
EXECUTE stg_stmt;
DEALLOCATE PREPARE stg_stmt;
>>>>>>> NEW

QUESTIONS:
- The EXPLAIN check (key PRIMARY) can only be confirmed by running the extended test against a live staging DB; I cannot verify it here.
