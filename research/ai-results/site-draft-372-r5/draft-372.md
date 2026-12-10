PLAN:
- StagingSync::ensure: stg_base is created with k VARCHAR(191) COLLATE utf8mb4_unicode_ci (the other tables' k columns stay as they are). The existing table-loop ALTER at ~l.74 is extended in place, not dropped: it already reads each table's COLLATION_NAME from information_schema.COLUMNS in this realm's staging DB and converts only when it differs, so it is safe twice. I add a second, explicit check on stg_base.k, because that check is the one this ticket is about. The first check could also miss a table whose text columns are all utf8mb4_unicode_ci while the table default differs.
- StagingSync::passTable: the two CONVERT(b.k ...) COLLATE wraps on the indexed (tbl,k) PK side are removed. b.tbl and b.k are compared bare, and the single CONVERT(... USING utf8mb4) COLLATE utf8mb4_unicode_ci sits on the other side only (the $tn literal and the keySql() expression). b.lh <> hashSql(l) is not an indexed lookup and does not use the PK, so I leave it as it is. The l.438 comment's 1253 reasoning still holds: every COLLATE is applied after a CONVERT on the non-column side. Comparing a bare utf8mb4_unicode_ci column with an explicitly collated expression is fine, so no error 1253.
- Migration 2026-12-09_staging_collation.sql: information_schema-guarded PREPARE/EXECUTE on DATABASE(). It skips when stg_base is absent or k is already utf8mb4_unicode_ci. There is no DELIMITER, procedure or IF NOT EXISTS in ALTER (R34). It is safe twice (R11). ensure() stays the authority per realm DB.
- No new table is made, so no R14 change. No limits or numbers added.
- Assumes: Database::connection returns the main PDO (given, unchanged). StagingSite::pairs returns realm => [PDO, live DB, staging DB] (given, unchanged); both are only read here.
- Assumes: the migration runner executes a file as separate statements split on ";" at line ends, as other migrations rely on; the migration uses @-variables across statements, which need the same connection.
- Tests (tools/staging-tests/collation.php, with the EXPLAIN on a staging DB) are written by the applying session, not here.

FILES:
app/lib/StagingSync.php @ 64339957b58c1e53
app/migrations/2026-12-09_staging_collation.sql @ new

CHANGES:
=== app/lib/StagingSync.php ===
<<<<<<< OLD
(tbl VARCHAR(64) NOT NULL, k VARCHAR(191) NOT NULL, lh CHAR(32) NOT NULL, sh CHAR(32) NOT NULL, at DATETIME NOT NULL, PRIMARY KEY (tbl, k)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
=======
(tbl VARCHAR(64) NOT NULL, k VARCHAR(191) COLLATE utf8mb4_unicode_ci NOT NULL, lh CHAR(32) NOT NULL, sh CHAR(32) NOT NULL, at DATETIME NOT NULL, PRIMARY KEY (tbl, k)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
>>>>>>> NEW
<<<<<<< OLD
        foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $tbl) {
            $c->exec('ALTER TABLE ' . self::q($s, (string) $tbl) . ' CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        }
=======
        $conv = array_map('strval', $st->fetchAll(PDO::FETCH_COLUMN));
        // stg_base.k is the indexed side of passTable's joins: its own collation is checked too (information_schema), so the PK is usable
        $kc = $c->prepare("SELECT COLLATION_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'stg_base' AND COLUMN_NAME = 'k'");
        $kc->execute([$s]);
        $kcol = $kc->fetchColumn();
        if ($kcol !== false && $kcol !== null && $kcol !== 'utf8mb4_unicode_ci' && !in_array('stg_base', $conv, true)) $conv[] = 'stg_base';
        foreach ($conv as $tbl) {
            $c->exec('ALTER TABLE ' . self::q($s, (string) $tbl) . ' CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        }
>>>>>>> NEW
<<<<<<< OLD
' b ON CONVERT(b.tbl USING utf8mb4) COLLATE utf8mb4_unicode_ci = CONVERT(' . $tn . ' USING utf8mb4) COLLATE utf8mb4_unicode_ci AND CONVERT(b.k USING utf8mb4) COLLATE utf8mb4_unicode_ci = CONVERT(' . self::keySql($m['pk'], 'l') . ' USING utf8mb4) COLLATE utf8mb4_unicode_ci'
=======
' b ON b.tbl = CONVERT(' . $tn . ' USING utf8mb4) COLLATE utf8mb4_unicode_ci AND b.k = CONVERT(' . self::keySql($m['pk'], 'l') . ' USING utf8mb4) COLLATE utf8mb4_unicode_ci'
>>>>>>> NEW
<<<<<<< OLD
' l ON CONVERT(b.k USING utf8mb4) COLLATE utf8mb4_unicode_ci = CONVERT(' . self::keySql($m['pk'], 'l') . ' USING utf8mb4) COLLATE utf8mb4_unicode_ci WHERE CONVERT(b.tbl USING utf8mb4) COLLATE utf8mb4_unicode_ci = CONVERT(' . $tn . ' USING utf8mb4) COLLATE utf8mb4_unicode_ci AND b.lh
=======
' l ON b.k = CONVERT(' . self::keySql($m['pk'], 'l') . ' USING utf8mb4) COLLATE utf8mb4_unicode_ci WHERE b.tbl = CONVERT(' . $tn . ' USING utf8mb4) COLLATE utf8mb4_unicode_ci AND b.lh
>>>>>>> NEW

=== app/migrations/2026-12-09_staging_collation.sql ===
<<<<<<< OLD
=======
-- Staging collation: stg_base.k in utf8mb4_unicode_ci so StagingSync::passTable's (tbl,k) primary key is used. Safe twice (R11);
-- guarded by information_schema, no DELIMITER, no IF NOT EXISTS in ALTER (R34). StagingSync::ensure() does the same per realm's staging DB.
SET @stg_need = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'stg_base' AND COLUMN_NAME = 'k' AND COLLATION_NAME <> 'utf8mb4_unicode_ci');
SET @stg_sql = IF(@stg_need > 0, 'ALTER TABLE stg_base CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci', 'SELECT 1');
PREPARE stg_stmt FROM @stg_sql;
EXECUTE stg_stmt;
DEALLOCATE PREPARE stg_stmt;
>>>>>>> NEW
