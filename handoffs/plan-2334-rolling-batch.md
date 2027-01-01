# Plan: #2334 rolling batch (support ticket TRV-20270101-00028; task #2689)

Why earlier jobs answered CANNOT: the build job reads only files whose full path appears in a Done task's evidence or in a handoffs/*.md
plan (first 12000 chars), total 150000 bytes. The whole SupportQueue (274 KB) and QueueTruth (53 KB) never fit, and scripts/ is outside the
packer's path rule. So the excerpts below are in this plan, and the job must build from them alone. Paths are written without the leading
directory on purpose (so the packer does not try to load the oversize files).

Split in two releases (each one Batch job):
- Job A: the rolling linker, `SupportIntake::runRolling` in lib/SupportIntake.php (10 old Work tickets per run).
- Job B: its migration and test under tools/support-tests/.

## Excerpts (verbatim from the live mirror)

support_tickets columns (lib/SupportQueue.php DDL; ensure() at line 175 creates them, open() at 570 inserts):
  category, area, subject, request, sent_by, sender_uid, priority TINYINT, tier TINYINT, status VARCHAR(12), status_at, resume_status,
  pending_kind, pending_detail, pending_until, assigned, due_at, capacity_wait, merged_into INT UNSIGNED NULL, merged_at DATETIME NULL,
  legacy_task_id INT UNSIGNED NULL, closed_reason VARCHAR(400); ticket_no UNIQUE; intake_key (used by numbers/dedupe).
  There is NO "taken by rolling batch" column. A ticket the rolling batch linked is recognised by legacy_task_id > 0 (the old Work ticket's id)
  plus its first thread line; do not add a column: mark it on the first thread line ("Linked from Work ticket #N by the rolling migration").

control_gauge_tasks (lib/GaugeTasks.php line 39): ... who, uid, undone_at DATETIME NULL, cleared_at DATETIME NULL, done_how VARCHAR(255).
  Open = cleared_at IS NULL AND undone_at IS NULL. cleared_at = done; undone_at = withdrawn (done_how 'Withdrawn: <reason>').
  QueueTruth (lib/QueueTruth.php line 101), private:
    private static function closed(array $r): bool { return ($r['cleared_at'] ?? null) !== null || ($r['undone_at'] ?? null) !== null; }
  It is private: the job must not call QueueTruth::closed from outside; repeat the two-column test in SQL
  (WHERE cleared_at IS NULL AND undone_at IS NULL for open Work tickets).

SupportIntake::linkWork (lib/SupportIntake.php ~line 433): opens the support ticket through receive('work_queue') keyed by legacy_task_id;
  never throws; for an old Work ticket found by open-title/duplicate check it does nothing: the rolling migration links it, 10 at a time.

merged duplicates: support_tickets.merged_into IS NULL means a live ticket; queries for live work use "merged_into IS NULL".

scripts/support_tick.php (4.5 KB): the cron entry that runs the clock tick; the rolling batch hooks into that tick, one call per run, idempotent
  (safe twice: skip any Work ticket whose legacy_task_id already has a support_tickets row).

## Job A (code)
Add SupportIntake::runRolling(PDO $pdo, int $limit = 10): int. Select up to $limit open control_gauge_tasks (cleared_at IS NULL AND undone_at
IS NULL) with no support_tickets row whose legacy_task_id = id, oldest first; call linkWork-equivalent receive('work_queue') for each inside
try/catch, never throw, return the count; a failure is recorded with SupportIntake::noGo. Call it once from the tick.
## Job B (test)
tools/support-tests/rolling_batch.php: test DB, 12 open + 1 closed (cleared_at set) + 1 withdrawn Work tickets, run twice: the first links 10,
the second links 2, a third links 0; closed and withdrawn never linked; PASS/FAIL lines.

## Request the jobs
The re-request task names this plan by its path (handoffs/plan-2334-rolling-batch.md) in its text/evidence so the packer inlines it.
