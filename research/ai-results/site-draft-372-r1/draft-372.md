PLAN:
- `ensure()`: create `stg_base` with `k` as `utf8mb4_unicode_ci`. For an existing table, read the `k` collation from `information_schema.COLUMNS` and run `ALTER ... CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci` only when it differs. That makes it safe to run twice. No `IF NOT EXISTS` in the ALTER and no `DELIMITER`.
- `passTable()`: drop both per-query `COLLATE utf8mb4_unicode_ci` clauses, so `b.k = keySql(l)` compares bare columns. This only helps the index if live's key column collates the same as `stg_base.k`. That is the follow-up the brief names, so a clash would show as an "illegal mix of collations" error rather than a silent scan.
- Migration: an information_schema-guarded PREPARE/EXECUTE that aligns `stg_base.k` on the fixed live DB. It needs a fixed database name, which I don't have, so it uses `DATABASE()`. It skips when the table is absent or already aligned. Per-realm databases are handled by `ensure()`.
- faq.md and faq.php were not given, so I make no faq change.
- Tests are not written here; the apply session adds them.

FILES:
app/lib/StagingSync.php @ 68e479b8f315a668
app/migrations/2026-12-09_staging_collation.sql @ new

CHANGES:
=== app/lib/StagingSync.php ===
<<<<<<< OLD
        $c->exec('CREATE TABLE IF NOT EXISTS ' . self::q($s, 'stg_base') . ' (tbl VARCHAR(64) NOT NULL, k VARCHAR(191) NOT NULL, lh CHAR(32) NOT NULL, sh CHAR(32) NOT NULL, at DATETIME NOT NULL, PRIMARY KEY (tbl, k)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
=======
        $c->exec('CREATE TABLE IF NOT EXISTS ' . self::q($s, 'stg_base') . ' (tbl VARCHAR(64) NOT NULL, k VARCHAR(191) COLLATE utf8mb4_unicode_ci NOT NULL, lh CHAR(32) NOT NULL, sh CHAR(32) NOT NULL, at DATETIME NOT NULL, PRIMARY KEY (tbl, k)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        // an existing stg_base: align k's collation so the compared columns match (CONVERT only when it differs; safe twice)
        $kc = $c->prepare("SELECT COLLATION_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'stg_base' AND COLUMN_NAME = 'k'");
        $kc->execute([$s]);
        $have = $kc->fetchColumn();
        if ($have !== false && (string) $have !== 'utf8mb4_unicode_ci') {
            $c->exec('ALTER TABLE ' . self::q($s, 'stg_base') . ' CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        }
>>>>>>> NEW
=== app/lib/StagingSync.php ===
<<<<<<< OLD
' AND b.k COLLATE utf8mb4_unicode_ci = ' . self::keySql($m['pk'], 'l') . ' COLLATE utf8mb4_unicode_ci'
=======
' AND b.k = ' . self::keySql($m['pk'], 'l')
>>>>>>> NEW
=== app/lib/StagingSync.php ===
<<<<<<< OLD
' l ON b.k COLLATE utf8mb4_unicode_ci = ' . self::keySql($m['pk'], 'l') . ' COLLATE utf8mb4_unicode_ci WHERE b.tbl = '
=======
' l ON b.k = ' . self::keySql($m['pk'], 'l') . ' WHERE b.tbl = '
>>>>>>> NEW
=== app/migrations/2026-12-09_staging_collation.sql ===
<<<<<<< OLD
=======
-- Align stg_base.k to utf8mb4_unicode_ci so StagingSync's key comparison uses the primary key index.
-- Safe twice: acts only when stg_base exists and k's collation differs. No DELIMITER, no IF NOT EXISTS in ALTER (R34).
SET @stg_need = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'stg_base' AND COLUMN_NAME = 'k' AND COLLATION_NAME <> 'utf8mb4_unicode_ci');
SET @stg_sql = IF(@stg_need > 0, 'ALTER TABLE stg_base CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci', 'SELECT 1');
PREPARE stg_stmt FROM @stg_sql;
EXECUTE stg_stmt;
DEALLOCATE PREPARE stg_stmt;
>>>>>>> NEW

QUESTIONS:
- Does live's key column collation equal `utf8mb4_unicode_ci` for every carried table? If not, the bare compare will error or scan until those columns are aligned (the follow-up).
- Does the migration runner execute against the staging database, where `stg_base` lives? If it runs against live only, the guard makes it a harmless no-op and `ensure()` does the work.
- faq.md and faq.php were not provided; check whether the staging/sync entry is visitor-facing (R16).
