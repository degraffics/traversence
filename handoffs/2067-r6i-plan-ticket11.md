# Ticket TRV-20261218-00011 plan: the verify's judging step on the Batch lane (PM, task #43, 2026-12-23)

Design source: handoffs/2067-r6i-design.md. Prior Ruling Check (task 36): passes, stays Tier 2-4 (0180 "Batched, not real time"; 0180 note 2026-12-03; 0183 §4).

## Scope
- IN: a verify's judging turn goes to the Batch lane as a new thinking-only kind `judge`; the evidence step (live read, named tests) stays on the plan in pm-task.yml and posts one "Evidence of call <call>" record; the answer ends as `TaskCall::outcome(..., 'Task call <call>: done|failed|unread · <line>')` through the existing readers (r6b/r6d/r6h); fall back to the session path when `BatchFeeder::why` holds.
- OUT: the live read and named tests do not move (stay on the plan); r6j (thread save, page steps from Done when) is a separate release; no change to the independent-verifier rule (`independentFail`).

## Done when
1. A verify with the lane open skips the Claude session step, posts one evidence record (pages with their words, each test's pass/fail line, not-read items; a digest within a job's files limit), and a `site:task-<call>` batch job judges it.
2. The answer ending "RESULT: done|failed|unread" is applied as the verifier's outcome; an answer with no RESULT, or a clause the evidence doesn't show, is `unread`, never a pass.
3. A lost evidence post ends the call `call-lost`, not hang; `Corrections::reverify` and the r6h gap still refuse a verify while a gap is open.
4. With the lane held (`BatchFeeder::why`), the verify runs the session path exactly as today.
5. Named tests (each failing before the change): new `tools/deciding-pm-tests/r6i_2067_db.php` (MariaDB: judge kind routing, no-RESULT -> unread, lost evidence -> call-lost, fallback, gap refusal) plus the existing r6b/r6d/r6h tests still pass.
6. FAQ entry under `app/ui/faq/` shipped in the zip; one site release, live and byte-checked.

## Integration map
- app/lib/UsageMeter.php: add `judge` to `BATCH_KINDS`.
- app/lib/BatchFeeder.php: add `judge` to `KINDS`; `why` unchanged (the fallback signal).
- app/lib/TaskCall.php: `KINDS`, the split in `start` (~l.1280-1335), `viaBatch` for judge, `parseBatchAnswer`/`applyBatchAnswer` for judge, `outcome`, evidence-record intake, call-lost on a missing record.
- app/lib/BatchRun.php: `submitTask`/`finish` carry the judge kind (read only unless the kind list is here).
- .github/workflows/pm-task.yml (repo file): verify job with `JUDGE=batch` skips the session step and posts the evidence.
- Readers unchanged: doneUnshown, passHeld, onVerifyUnread, the live-read gap, Corrections::reverify.
- tools/deciding-pm-tests/r6i_2067_db.php (new); app/ui/faq/ new entry; releases/inbox zip via send.py with `ticket` 11.

## Claims (taken by the builder before writing, via checkout.py claim --change; none held now: checked `checkout.py list`, only lost-calls-2263 on SupportRun::sweep is active, no overlap)
app/lib/TaskCall.php::start,viaBatch,parseBatchAnswer,applyBatchAnswer; app/lib/UsageMeter.php::BATCH_KINDS; app/lib/BatchFeeder.php::KINDS; app/lib/BatchRun.php (only if needed); .github/workflows/pm-task.yml; app/ui/faq/ (add).

## Order and size
One builder session, one release, sized under 200k context: (1) tests first, (2) TaskCall/UsageMeter/BatchFeeder, (3) pm-task.yml, (4) FAQ, (5) send.py. If it can't fit, split: evidence step + workflow first, judge kind second.
