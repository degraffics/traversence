# #2032: the Batch lane while Claude's subscription is held (2026-12-16)

Release `batch-lane-2032.zip` (builder session_01CXLi5iLst3anfJEs8iHMJS; Jason, 2026-12-16, CEO move 13470: "If sessions are required, but not available how do we keep working on non-session required work?"; decisions/0183 note 8).

- `UsageMeter::BATCH_KINDS` (scope, approve) and `batchLane()`: while `capacityWhy` is short, those kinds go by the Batch API; every other kind stays Delayed.
- `TaskCall::start`: the batch lane takes the call as any call (session column, record `Called a task session (<kind>, call <call>) by the Batch lane (…)`), sends it with `viaBatch` (brief + section 6's answer lines; `decisions/index.md` and up to 3 decisions as files; model/effort from `modelFor`). If the Batch API is short too (`batchWhy`, or the submit refused), the ticket is Delayed with that one line (`BATCH_SAID`).
- `BatchRun::submitTask` (same cap, #2033 hold, balance floor, ledger; names the batch `site:task-<call>`) and `finish()`: a task batch's answer goes to `TaskCall::onBatchAnswer` (goal, Done when, decisions, question, verdict/answer recorded under the call's name, then its outcome), never a `Batch … ended` result. `finish()` also carries #2034's agreed cache lines.
- `QueueDispatch::lostCalls` skips Batch-lane calls; `TaskCall::batchLost` (run from `resumeDelayed`) ends a call whose batch failed.
- `delay()` names the reset (`delayUntil`); `resumeDelayed` lets the batch kinds pass held session kinds.
- Tests: `tools/batch-tests/e2e_chain_test.php` step "flow 2032" (13 checks; its `ai_batches.error` is now NULL-able, since `finish()` settles with NULL).

## What the system learned
- One capacity check for every kind stopped all work when only one pool ran dry: a capacity check names the pool a call draws on (0183 note 8).
- Two releases on one file wait on each other (zip check vs. claims): the order is agreed between builders, and the second rebuilds on the first's live copy with `--allow-pending` naming it.
- Open: the deciding PM (#2035, `pm-run.yml`) turns `pm_task_calls` off, so TaskCall's kinds (and this lane) sit idle while it runs. A Batch lane for the deciding PM's own runs is not built here: a candidate ticket.
- Pre-existing, not this release: e2e `flow r3` (its migration file is not in the live mirror) and `critical now` fail on the live copy too.
