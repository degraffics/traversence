PLAN:
- Part (1), the switch: no file change. `pm_task_calls` is already in `Switches::DEFS` with default `'off'`, and `TaskCall::on()` reads `TaskCall::SWITCH`, so it lists Off on System Configuration → Switches. This is confirmed from the carried definitions.
- Part (2), the data fix: I can't write the migration correctly yet. See QUESTIONS.
- Assumes: `Switches::saved` (the table and columns the saved setting is read from); the migration does not touch it, since the switch needs no data change.
- Assumes: the `ai_batches` table (columns, which column holds status, the status values, what "collected" and "paid, not yet collected" are) is not shown in any file I was given. Guessing them would risk writing wrong data to rows that hold money already paid.
- The migration must be data only, safe twice, with no DELIMITER and no IF NOT EXISTS in ALTER (R11, R34). It would:
  - back up the touched `ai_batches` rows into a backup table first;
  - run each UPDATE guarded by a WHERE on current status, with `data_reason` set;
  - provide an Undo that restores from the backup;
  - spend nothing and make no outside call (R29, R36).
- A new backup table would need classing in `app/lib/staging-tables.php` in the same release (R14). I can't edit that file, since it was not given.
- Tests under `tools/` (run twice on a copy, rows, data_reason, backup, Undo) and faq.md are written by the applying session.

QUESTIONS:
- The `ai_batches` schema and the 22 rows are not given. What are its columns (status column, `data_reason` column name, key), and which exact rows and status change does #603's collect fix apply (the 22 paid batch ids or the WHERE that selects them, from status X to Y)? Only the data or the code that defines `ai_batches` can answer this. `app/lib/staging-tables.php` is also needed to class the backup table.
