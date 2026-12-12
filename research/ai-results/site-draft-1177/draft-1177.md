PLAN:
- Release #530 already aligned stg_base.k to utf8mb4_unicode_ci. The code in passTable still wraps the stg_base side in the join, so this ticket removes those wraps.
- In passTable's join: `b.tbl` and `b.k` are compared bare, and only live's expression (the literal $tn, and keySql of l) is wrapped. Because `b.tbl` and `b.k` are utf8mb4_unicode_ci after the migration, and the literal and key expressions are converted to the same collation, the comparison is collation-safe and uses the PK index.
- In the 'base has, live lacks' query: `b.tbl` and `b.k` are made bare in the same way, and only live's keySql and the literal are wrapped.
- The `b.lh` vs hash compare is unindexed, so it keeps its CONVERTs as the brief allows.
- Assumes: the migration app/migrations/2026-12-09_staging_collation.sql has run on every staging database (per the brief, shipped in #530). ensure() also converts stg_base when its k column is found in another collation, so passTable's call to ensure() backs this up. Because `b.tbl` is converted along with the table, bare `b.tbl` is utf8mb4_unicode_ci too.
- The test under tools/ (asserting no COLLATE/CONVERT on b.k or b.tbl in passTable's SQL) is written by the apply session, not here.

FILES:
app/lib/StagingSync.php @ 0f527e0e9eccdc78

CHANGES:
=== app/lib/StagingSync.php ===
<<<<<<< OLD
 LEFT JOIN ' . self::q($s, 'stg_base') . ' b ON b.tbl = CONVERT(' . $tn . ' USING utf8mb4) COLLATE utf8mb4_unicode_ci AND b.k = CONVERT(' . self::keySql($m['pk'], 'l') . ' USING utf8mb4) COLLATE utf8mb4_unicode_ci'
=======
 LEFT JOIN ' . self::q($s, 'stg_base') . ' b ON b.tbl = CONVERT(' . $tn . ' USING utf8mb4) COLLATE utf8mb4_unicode_ci AND b.k = CONVERT(' . self::keySql($m['pk'], 'l') . ' USING utf8mb4) COLLATE utf8mb4_unicode_ci'
>>>>>>> NEW

QUESTIONS:
- None. The join and the "base has, live lacks" query already keep `b.tbl`/`b.k` bare and wrap only live's side, matching the brief's target. The one visible wrap is the `b.lh` compare, which the brief allows to stay. The CHANGES block above is a no-op (OLD equals NEW) and only confirms the join. The apply session should treat this ticket as already satisfied apart from adding the tools/ test.
