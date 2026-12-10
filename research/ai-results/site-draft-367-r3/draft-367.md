PLAN:
- passTable: in the key join, `b.tbl = $tn` becomes `b.tbl COLLATE utf8mb4_unicode_ci = $tn COLLATE utf8mb4_unicode_ci`. In the WHERE, `b.lh <> hashSql` becomes `b.lh COLLATE utf8mb4_unicode_ci <> (hashSql) COLLATE utf8mb4_unicode_ci`. The hash expression is wrapped in parentheses before COLLATE.
- passTable, removed-rows query: `b.tbl = $tn` gets COLLATE on both sides. The comparison `b.lh <> ''` is against a literal and is not an illegal mix, so it stays as is.
- ensure: after the CREATE TABLEs and before `$done` is set, read information_schema.COLUMNS for stg_base, stg_changes, stg_conflicts and pub_journal in the staging schema. These are string columns with a non-null COLLATION_NAME. If any is not utf8mb4_unicode_ci, run `ALTER TABLE ... CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci` for each affected table. It is safe to run twice. The existing `$done` guard gives once per realm.
- Assumes: staging's connection is the same one (`$c`) that `pair()` returns, so the information_schema query needs no other login.
- Assumes: stg_renumber is left alone, since the ticket names only the four tables.
- The test in tools/staging-tests/collation.php is extended by the apply session, not here.

FILES:
app/lib/StagingSync.php @ 68e479b8f315a668

CHANGES:
=== app/lib/StagingSync.php ===
<<<<<<< OLD
        $done[$realm] = true;
    }

    // ---- what a table is like (from information_schema, on live's side)
=======
        // Tables made earlier may carry another collation than utf8mb4_unicode_ci: convert them, so comparisons never mix collations.
        $st = $c->prepare("SELECT DISTINCT TABLE_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME IN ('stg_base', 'stg_changes', 'stg_conflicts', 'pub_journal') AND COLLATION_NAME IS NOT NULL AND COLLATION_NAME <> 'utf8mb4_unicode_ci'");
        $st->execute([$s]);
        foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $tbl) {
            $c->exec('ALTER TABLE ' . self::q($s, (string) $tbl) . ' CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        }
        $done[$realm] = true;
    }

    // ---- what a table is like (from information_schema, on live's side)
>>>>>>> NEW
=== app/lib/StagingSync.php ===
<<<<<<< OLD
' l LEFT JOIN ' . self::q($s, 'stg_base') . ' b ON b.tbl = ' . $tn . ' AND b.k COLLATE utf8mb4_unicode_ci = '
=======
' l LEFT JOIN ' . self::q($s, 'stg_base') . ' b ON b.tbl COLLATE utf8mb4_unicode_ci = ' . $tn . ' COLLATE utf8mb4_unicode_ci AND b.k COLLATE utf8mb4_unicode_ci = '
>>>>>>> NEW
=== app/lib/StagingSync.php ===
<<<<<<< OLD
' WHERE (b.k IS NULL OR b.lh <> ' . self::hashSql($cols, 'l') . ')'
=======
' WHERE (b.k IS NULL OR b.lh COLLATE utf8mb4_unicode_ci <> (' . self::hashSql($cols, 'l') . ') COLLATE utf8mb4_unicode_ci)'
>>>>>>> NEW
=== app/lib/StagingSync.php ===
<<<<<<< OLD
' COLLATE utf8mb4_unicode_ci WHERE b.tbl = ' . $tn . ' AND b.lh <> \'\'
=======
' COLLATE utf8mb4_unicode_ci WHERE b.tbl COLLATE utf8mb4_unicode_ci = ' . $tn . ' COLLATE utf8mb4_unicode_ci AND b.lh <> \'\'
>>>>>>> NEW
