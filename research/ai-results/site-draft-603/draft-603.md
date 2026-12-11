PLAN:
- Switch (step 1): no file change. `pm_task_calls` is already in `Switches::DEFS` with default 'off', and `TaskCall::on()` reads it via `Switches::all`. With no saved setting it lists Off on System Configuration → Switches. The apply session verifies this (grep plus `Switches::all`).
- Data fix (step 2): a new data-only migration, safe to run twice.
  - First it creates `ai_batches_bak_603` with `CREATE TABLE IF NOT EXISTS ... AS SELECT` for ids 1–22. A second run leaves the backup untouched, so it stays the Undo source.
  - Then it runs an UPDATE guarded by `status='failed'` and the getaddrinfo error text. A second run matches nothing, because the rows are 'sent' by then.
  - `error` is set to NULL and `cost_micros` to NULL, so the next `BatchRun::tick` look runs `finish()` and records the real cost.
  - `BatchRun::finish` writes `cost_micros` and clears `error` on success, so NULLing both is consistent.
- Assumes: the `ai_batches` columns `status`, `tries`, `next_at`, `error`, `cost_micros`, `done_at` and `batch_id` exist, as `BatchRun::tick` and `BatchRun::finish` use them. `tries` is a numeric column.
- Assumes: `error` and `cost_micros` are nullable (`finish()` sets `error = NULL`).
- Assumes: the live table name carries no prefix (`Database::t('ai_batches')` resolves to `ai_batches`). The ticket names `ai_batches` directly.
- R14: `ai_batches_bak_603` is a table a migration makes. It needs classing in `app/lib/staging-tables.php`, which I was not given. A one-off backup would be "never" or "money". Put under QUESTIONS only if you want it ruled; otherwise the apply session adds it.
- No Thresholds are involved: 1–22 are fixed row ids from the ticket.
- The test (run twice on a scratch table, other rows untouched) is written by the apply session under tools/.

FILES:
app/migrations/2026-12-11_ai_batches_collect_603.sql @ new

CHANGES:
=== app/migrations/2026-12-11_ai_batches_collect_603.sql ===
<<<<<<< OLD
=======
-- #603: collect the 22 paid batch answers (rows 1-22 failed 2026-12-04/05 on 'could not look at the batch: Couldn't reach Claude (getaddrinfo() thread failed to start)').
-- Data only, safe twice. The backup below is the Undo source: restore the rows from ai_batches_bak_603.
-- "data_reason": the answers (about $0.45 paid) wait at Claude until about Jan 2; putting these rows back to 'sent' lets the next batch look fetch them and record the real cost (Jason 2026-12-09: 'Collect the 22 paid answers first').

CREATE TABLE IF NOT EXISTS ai_batches_bak_603 AS SELECT * FROM ai_batches WHERE id BETWEEN 1 AND 22;

UPDATE ai_batches
   SET status = 'sent', tries = 0, next_at = UTC_TIMESTAMP(), error = NULL, cost_micros = NULL, done_at = NULL
 WHERE id BETWEEN 1 AND 22
   AND status = 'failed'
   AND error LIKE '%getaddrinfo() thread failed to start%'
   AND batch_id <> '';
>>>>>>> NEW
