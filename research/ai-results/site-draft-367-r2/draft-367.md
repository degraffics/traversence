PLAN:
- passTable: wrap the `b.lh <> hashSql` compare in COLLATE utf8mb4_unicode_ci on both sides, and add COLLATE to the `b.tbl = $tn` compares in both queries. The second query also compares `b.lh <> ''`: a string literal is coercible, so it is safe, and I leave it alone.
- ensure: add DEFAULT COLLATE utf8mb4_unicode_ci to the five CREATE TABLEs (the four named plus stg_renumber). After them, one guard per realm reads information_schema.COLUMNS for the four tables in the staging schema. If any string column has a COLLATION_NAME other than utf8mb4_unicode_ci, it runs ALTER TABLE ... CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci for that table. It is safe twice and uses no DELIMITER or IF NOT EXISTS.
- Tests: the check goes in tools/staging-tests/collation.php. The ticket says it extends an existing file I was not given, so I cannot supply a tested edit of it (see QUESTIONS).

FILES:
app/lib/StagingSync.php @ 68e479b8f315a668

CHANGES:
=== app/lib/StagingSync.php ===
<<<<<<< OLD
        $c->exec('CREATE TABLE IF NOT EXISTS ' . self::q($s, 'stg_base') . ' (tbl VARCHAR(64) NOT NULL, k VARCHAR(191) NOT NULL, lh CHAR(32) NOT NULL, sh CHAR(32) NOT NULL, at DATETIME NOT NULL, PRIMARY KEY (tbl, k)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
=======
        $c->exec('CREATE TABLE IF NOT EXISTS ' . self::q($s, 'stg_base') . ' (tbl VARCHAR(64) NOT NULL, k VARCHAR(191) NOT NULL, lh CHAR(32) NOT NULL, sh CHAR(32) NOT NULL, at DATETIME NOT NULL, PRIMARY KEY (tbl, k)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE utf8mb4_unicode_ci');
>>>>>>> NEW
<<<<<<< OLD
mark VARCHAR(8) NOT NULL DEFAULT \'\', PRIMARY KEY (tbl, k), KEY idx_stg_changes_at (at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
=======
mark VARCHAR(8) NOT NULL DEFAULT \'\', PRIMARY KEY (tbl, k), KEY idx_stg_changes_at (at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE utf8mb4_unicode_ci');
>>>>>>> NEW
<<<<<<< OLD
KEY idx_stg_renumber (tbl, old_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
=======
KEY idx_stg_renumber (tbl, old_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE utf8mb4_unicode_ci');
>>>>>>> NEW
<<<<<<< OLD
settled_by INT NULL, PRIMARY KEY (tbl, k)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
=======
settled_by INT NULL, PRIMARY KEY (tbl, k)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE utf8mb4_unicode_ci');
>>>>>>> NEW
<<<<<<< OLD
note VARCHAR(255) NOT NULL DEFAULT \'\', at DATETIME NOT NULL, KEY idx_pub_journal (pub, seq)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        $done[$realm] = true;
=======
note VARCHAR(255) NOT NULL DEFAULT \'\', at DATETIME NOT NULL, KEY idx_pub_journal (pub, seq)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE utf8mb4_unicode_ci');
        // tables made before the collation was pinned: bring any string column that is not utf8mb4_unicode_ci into line (safe twice)
        $st = $c->prepare("SELECT DISTINCT TABLE_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME IN ('stg_base', 'stg_changes', 'stg_conflicts', 'pub_journal') AND COLLATION_NAME IS NOT NULL AND COLLATION_NAME <> 'utf8mb4_unicode_ci'");
        $st->execute([$s]);
        foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $bad) {
            $c->exec('ALTER TABLE ' . self::q($s, (string) $bad) . ' CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        }
        $done[$realm] = true;
>>>>>>> NEW
<<<<<<< OLD
' b ON b.tbl = ' . $tn . ' AND b.k COLLATE utf8mb4_unicode_ci = '
=======
' b ON b.tbl COLLATE utf8mb4_unicode_ci = ' . $tn . ' COLLATE utf8mb4_unicode_ci AND b.k COLLATE utf8mb4_unicode_ci = '
>>>>>>> NEW
<<<<<<< OLD
' WHERE (b.k IS NULL OR b.lh <> ' . self::hashSql($cols, 'l') . ')'
=======
' WHERE (b.k IS NULL OR b.lh COLLATE utf8mb4_unicode_ci <> (' . self::hashSql($cols, 'l') . ') COLLATE utf8mb4_unicode_ci)'
>>>>>>> NEW
<<<<<<< OLD
' COLLATE utf8mb4_unicode_ci WHERE b.tbl = ' . $tn . ' AND b.lh <> \'\'
=======
' COLLATE utf8mb4_unicode_ci WHERE b.tbl COLLATE utf8mb4_unicode_ci = ' . $tn . ' COLLATE utf8mb4_unicode_ci AND b.lh <> \'\'
>>>>>>> NEW

QUESTIONS:
- The ticket says to extend an existing tools/staging-tests file, but none was supplied, so I cannot give a tested edit of it. The new tools/staging-tests/collation.php (source checks on passTable and ensure, plus a flag for any stg_* column not utf8mb4_unicode_ci) needs the existing test harness conventions, which I have not seen.
- My first OLD block for the first join and the second query's WHERE tail may not match the file's exact whitespace around the concatenation. I copied the fragments from the single long lines, and each should occur once.
