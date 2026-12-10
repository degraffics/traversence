PLAN:
- Checked the three sites against the five checks. The state logic is already right.
  - DbUpdates::all() marks a file 'run' only when its own db_updates_log row is ok with the same sha1. A fully-present data file with no such row is 'notrun'; a schema-only file is cleared by its tables.
  - DbUpdates::ranAlready() returns false for a data file with no log entry (via DbCopies::writesData).
  - The autoRun "already exists" tolerance is skipped for data files (`!DbCopies::writesData($sql)`).
  - DbCopies::writesData is changesData||seedsData. changesData covers UPDATE...SET, DELETE...FROM, TRUNCATE and DROP TABLE/COLUMN. seedsData covers INSERT [INTO] and REPLACE INTO. So UPDATE, DELETE, INSERT and REPLACE are all covered.
- One real gap: DbUpdates::log() is capped at LIMIT 200 (ordered by ran_at DESC). With more than 200 logged files, an older file's entry drops out of the map, so all() and ranAlready() see no entry. A data file is then wrongly 'notrun' and reruns, and a failed-as-is data file in autoRun loses its "wait" break. The fix is to stop capping the lookup. The log has one row per file (file is the primary key), so reading all of it is bounded by the number of migrations ever run.
- Change: log() drops "LIMIT 200". Callers keep their shape, a file => row map. This also removes a number from code (Limits rule), so no Thresholds key is needed.
- Assumes: the log() callers (autoRun, all, ranAlready) only index by file and never rely on the 200 cap. Assumes: no other caller of DbUpdates::log() outside the given files needs a bounded result.
- Tests (written by the applying session, not here): a tools/migration-tests case with a seed file whose tables exist and no log entry gives state notrun, ranAlready false, then it runs and logs. A schema-only file stays cleared. A case with more than 200 logged rows keeps an old data file's entry found.

FILES:
app/lib/DbUpdates.php @ 62d862cbf4901e0f

CHANGES:
=== app/lib/DbUpdates.php ===
<<<<<<< OLD
        try { self::ensureLog($pdo); return array_column($pdo->query('SELECT * FROM db_updates_log ORDER BY ran_at DESC LIMIT 200')->fetchAll(PDO::FETCH_ASSOC), null, 'file'); } catch (Throwable) { return []; }
=======
        // every row, not the newest 200: the table has one row per file, and a data file's only proof it ran is its own entry
        try { self::ensureLog($pdo); return array_column($pdo->query('SELECT * FROM db_updates_log ORDER BY ran_at DESC')->fetchAll(PDO::FETCH_ASSOC), null, 'file'); } catch (Throwable) { return []; }
>>>>>>> NEW
