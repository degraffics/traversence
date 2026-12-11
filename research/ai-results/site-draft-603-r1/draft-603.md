PLAN:
- Switch (1): no file change. `pm_task_calls` is already in `Switches::DEFS` with default 'off', and `TaskCall::on` reads it, so it lists Off on System Configuration → Switches. The apply session verifies this with grep and `Switches::all`.
- Data fix (2): new data-only migration `app/migrations/2026-12-11_ai_batches_collect_603.sql`, safe to run twice.
  - First statement: `CREATE TABLE IF NOT EXISTS ai_batches_bak_603 AS SELECT * FROM ai_batches WHERE id BETWEEN 1 AND 22`. It is the backup and the Undo source. A second run does not overwrite it.
  - Second statement: an UPDATE guarded by `status='failed'`, the getaddrinfo error text and `batch_id<>''`. It sets `status='sent'`, `tries=0`, `next_at=UTC_TIMESTAMP()`, `error=NULL`, `done_at=NULL`, and `cost_micros=NULL`. After a first run the rows no longer match the guard, so a second run changes nothing.
  - `BatchRun::tick` then picks the rows up (`status='sent'`, `next_at<=now`) and `BatchRun::finish` records the real cost and the result on the ticket.
- Assumes: `ai_batches` has the columns `status`, `tries`, `next_at`, `error`, `done_at`, `cost_micros` and `batch_id`. `BatchRun::tick` and `BatchRun::finish` read and write all of these except `tries`, which is named only in the ticket brief. Assumes `error` and `cost_micros` are nullable, because `BatchRun::finish` itself sets `error = NULL`. Assumes `done_at` is nullable. Assumes `Database::t` is not needed: the tables are unmoved and the migration runner uses plain table names. If `ai_batches` has moved to another database, `Database::t('ai_batches')` would give a qualified name, and a plain name in the SQL file would miss it.
- Assumes: the migration runner treats the file as plain statements and honours the `data_reason` marker. R11 requires a "data_reason" for UPDATE, and the ticket brief says to carry one, but its exact syntax is not shown. I use the `-- data_reason:` comment form; the apply session checks it against a neighbouring migration.
- The backup table is classed in app/lib/staging-tables.php under R14, but that file is not given here. The apply session adds `ai_batches_bak_603` to its "never" list, or relies on a FOLLOWS_LIKE pattern if one already covers `_bak_` names.
- The test is written by the apply session, not here.

FILES:
app/migrations/2026-12-11_ai_batches_collect_603.sql @ new

CHANGES:
=== app/migrations/2026-12-11_ai_batches_collect_603.sql ===
<<<<<<< OLD
=======
-- #603: collect the 22 paid batch answers (rows 1-22 failed 2026-12-04/05 on a reach error, not on the batch).
-- data_reason: ai_batches rows 1-22 failed with 'could not look at the batch: Couldn't reach Claude (getaddrinfo() thread failed to start)' while the paid answers still wait at Claude until about 2027-01-02; they go back to 'sent' so the next batch look fetches them (Jason 2026-12-09: 'Collect the 22 paid answers first'). Backed up first in ai_batches_bak_603, which is the Undo source.
CREATE TABLE IF NOT EXISTS ai_batches_bak_603 AS SELECT * FROM ai_batches WHERE id BETWEEN 1 AND 22;

UPDATE ai_batches SET status = 'sent', tries = 0, next_at = UTC_TIMESTAMP(), error = NULL, done_at = NULL, cost_micros = NULL WHERE id BETWEEN 1 AND 22 AND status = 'failed' AND error LIKE '%getaddrinfo() thread failed to start%' AND batch_id <> '';
>>>>>>> NEW
