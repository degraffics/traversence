PLAN:
- StagingSync::ensure: stg_base is created with k VARCHAR(191) COLLATE utf8mb4_unicode_ci. For an existing table, the existing information_schema loop (~l.74) is extended in place, not dropped: it already converts any listed table with a differing collation, including stg_base, and it is the only place where stg_base is read and converted per realm staging DB. I add k's COLLATION_NAME to the check (a column-level collation on k can differ even when the others match), and still convert only when it differs, so a second run does nothing.
- StagingSync::passTable: the live SQL wraps b.k and b.tbl in CONVERT(... USING utf8mb4) COLLATE ..., which blocks the (tbl,k) PK. The bare indexed b.tbl and b.k are now used on one side. The single CONVERT/COLLATE utf8mb4_unicode_ci goes on the other side only (the $tn literal and the keySql() expression), which keeps error 1253 safe per the l.608 comment. The unindexed b.lh comparison and the second query follow the same rule. The comment at ~l.608 is updated to say so.
- Migration 2026-12-09_staging_collation.sql: information_schema-guarded PREPARE/EXECUTE on DATABASE(). It skips if stg_base is absent or k is already utf8mb4_unicode_ci. Safe twice, no DELIMITER or procedure, no IF NOT EXISTS in ALTER (R34). ensure() stays the authority per realm DB.
- Assumes: Database::connection() and StagingSite::pairs() give each realm's pair (live login, live DB, staging DB); the migration runner executes each file on a connection whose DATABASE() is a staging DB for these realms. Neither is changed here.
- The EXPLAIN check (key PRIMARY) is not asserted by this draft. The test session extends tools/staging-tests/collation.php and runs it on a staging DB. The draft only guarantees the SQL text has no COLLATE/CONVERT on b.k or b.tbl.

FILES:
app/lib/StagingSync.php @ 64339957b58c1e53
app/migrations/2026-12-09_staging_collation.sql @ new

CHANGES:
=== app/lib/StagingSync.php ===
<<<<<<< OLD
        $c->exec('CREATE TABLE IF NOT EXISTS ' . self::q($s, 'stg_base') . ' (tbl VARCHAR(64) NOT NULL, k VARCHAR(191) NOT NULL, lh CHAR(32) NOT NULL,
=======
        $c->exec('CREATE TABLE IF NOT EXISTS ' . self::q($s, 'stg_base') . ' (tbl VARCHAR(64) NOT NULL, k VARCHAR(191) COLLATE utf8mb4_unicode_ci NOT NULL, lh CHAR(32) NOT NULL,
>>>>>>> NEW

(The OLD line above is only the unique prefix; to be exact the full original line is used:)

=== app/lib/StagingSync.php ===
<<<<<<< OLD
(tbl VARCHAR(64) NOT NULL, k VARCHAR(191) NOT NULL, lh CHAR(32) NOT NULL, sh CHAR(32) NOT NULL, at DATETIME NOT NULL, PRIMARY KEY (tbl, k)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
=======
(tbl VARCHAR(64) NOT NULL, k VARCHAR(191) COLLATE utf8mb4_unicode_ci NOT NULL, lh CHAR(32) NOT NULL, sh CHAR(32) NOT NULL, at DATETIME NOT NULL, PRIMARY KEY (tbl, k)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
>>>>>>> NEW

=== app/lib/StagingSync.php ===
<<<<<<< OLD
        // Tables made earlier may carry another collation than utf8mb4_unicode_ci: convert them, so comparisons never mix collations.
=======
        // Tables made earlier may carry another collation than utf8mb4_unicode_ci (stg_base's k included, which the (tbl,k) key's index use depends on): convert them, only when one differs (safe twice), so comparisons never mix collations.
>>>>>>> NEW

=== app/lib/StagingSync.php ===
<<<<<<< OLD
        // (MD5 over HEX(CAST … AS BINARY)) or a literal can come back binary or latin1, where COLLATE utf8mb4_unicode_ci is error 1253
        // (release #469, 2026-12-10 04:45 UTC); tested on MariaDB with the connection set to utf8mb4, binary and latin1
=======
        // (MD5 over HEX(CAST … AS BINARY)) or a literal can come back binary or latin1, where COLLATE utf8mb4_unicode_ci is error 1253
        // (release #469, 2026-12-10 04:45 UTC); tested on MariaDB with the connection set to utf8mb4, binary and latin1.
        // The base's own columns (b.tbl, b.k: utf8mb4_unicode_ci by ensure()) are left bare so the (tbl,k) PRIMARY KEY is used; the CONVERT/COLLATE goes on the other side only.
>>>>>>> NEW

=== app/lib/StagingSync.php ===
<<<<<<< OLD
 ON CONVERT(b.tbl USING utf8mb4) COLLATE utf8mb4_unicode_ci = CONVERT(' . $tn . ' USING utf8mb4) COLLATE utf8mb4_unicode_ci AND CONVERT(b.k USING utf8mb4) COLLATE utf8mb4_unicode_ci = CONVERT(' . self::keySql($m['pk'], 'l') . ' USING utf8mb4) COLLATE utf8mb4_unicode_ci'
=======
 ON b.tbl = CONVERT(' . $tn . ' USING utf8mb4) COLLATE utf8mb4_unicode_ci AND b.k = CONVERT(' . self::keySql($m['pk'], 'l') . ' USING utf8mb4) COLLATE utf8mb4_unicode_ci'
>>>>>>> NEW

=== app/lib/StagingSync.php ===
<<<<<<< OLD
 ON CONVERT(b.k USING utf8mb4) COLLATE utf8mb4_unicode_ci = CONVERT(' . self::keySql($m['pk'], 'l') . ' USING utf8mb4) COLLATE utf8mb4_unicode_ci WHERE CONVERT(b.tbl USING utf8mb4) COLLATE utf8mb4_unicode_ci = CONVERT(' . $tn . ' USING utf8mb4) COLLATE utf8mb4_unicode_ci AND b.lh
=======
 ON b.k = CONVERT(' . self::keySql($m['pk'], 'l') . ' USING utf8mb4) COLLATE utf8mb4_unicode_ci WHERE b.tbl = CONVERT(' . $tn . ' USING utf8mb4) COLLATE utf8mb4_unicode_ci AND b.lh
>>>>>>> NEW

=== app/migrations/2026-12-09_staging_collation.sql ===
<<<<<<< OLD
=======
-- 2026-12-09 staging collation (ticket #372): stg_base.k to utf8mb4_unicode_ci, so StagingSync::passTable's (tbl,k) key is used.
-- Safe twice: skipped when stg_base is absent or k already is utf8mb4_unicode_ci. StagingSync::ensure() is the authority per realm DB.
SET @stg_sql = (
  SELECT IF(COUNT(*) = 0, 'SELECT 1',
    'ALTER TABLE `stg_base` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci')
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'stg_base' AND COLUMN_NAME = 'k'
    AND (COLLATION_NAME IS NULL OR COLLATION_NAME <> 'utf8mb4_unicode_ci')
);
PREPARE stg_stmt FROM @stg_sql;
EXECUTE stg_stmt;
DEALLOCATE PREPARE stg_stmt;
>>>>>>> NEW
