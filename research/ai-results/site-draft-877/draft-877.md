PLAN:
- Confirmed by reading DbUpdates and DbCopies::writesData: all() marks a file 'run' only on a db_updates_log row (ok, same hash) or, when every table/column/index it makes is present and DbCopies::writesData is false; ranAlready() returns false for data files; autoRun()'s 1050/1060/1061/1091 catch skips data files and records the failure. No behaviour change needed.
- Change: comments only, on all() and autoRun(), naming decisions/0162 note 2026-12-10, so #697 can move on.
- Zip-check refusal (tools/page-audit/zipcheck.py): ruled out. The runtime always runs a data file, so one whose tables exist is harmless, and zipcheck has no live schema.
- Assumes: DbCopies::writesData returns true for any file that changes or seeds rows (as shown in the reference).
- Test (written by the applying session, under tools/migration-tests): a data file with CREATE TABLE IF NOT EXISTS on an existing table plus INSERT stays 'notrun' and runs its inserts.

FILES:
app/lib/DbUpdates.php @ 62d862cbf4901e0f

CHANGES:
=== app/lib/DbUpdates.php ===
<<<<<<< OLD
    /** Every file: [file, size, state run|notrun|partial|unknown, have, of, missing (words)], oldest first. */
=======
    // decisions/0162 note 2026-12-10: a data file is never 'run' because its tables exist; only its own db_updates_log
    // entry (ok + same hash) counts it run. Its tables being there says nothing about whether its inserts ran.
    /** Every file: [file, size, state run|notrun|partial|unknown, have, of, missing (words)], oldest first. */
>>>>>>> NEW
<<<<<<< OLD
     * copies => [file => DbCopies::before()]].
     */
=======
     * copies => [file => DbCopies::before()]].
     * decisions/0162 note 2026-12-10: a data file is never marked applied unless it ran: all() counts it 'run' only by its
     * own log entry, and the "already there" catch below skips data files (their failure is recorded, not cleared).
     */
>>>>>>> NEW
