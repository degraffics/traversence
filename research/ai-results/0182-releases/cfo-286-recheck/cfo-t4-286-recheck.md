VERDICT: CHANGES

Pass:
- BatchRun.php:99 (`monthMicros`): finding 1 and 7 hold. No status filter, it sums `COALESCE(cost_micros, est_micros)`, UTC month via `gmdate`.
- BatchRun.php:104 and :129-135: fix 1 holds. `http()` returns -1 for no key and for a StagingGate hold, before any request. `submit()` sets `$refused` for 4xx or -1 and books `cost_micros = 0`. Code 0 (a real network failure) and 5xx keep `est_micros`, with an incident.
- BatchRun.php:162-244: fix 2 holds. `timeout()` takes `$usd`. The save-failure path in `finish()` (:223-226) calls it with the real `$usd` when `late()`. The other timeout calls (no results address, fetch failure, no read) keep the estimate, which is correct because the cost is not known there.
- BatchRun.php:117-126: finding 3 holds. The lock wraps the duplicate check, month check and INSERT, released in `finally`.
- BatchRun.php:121: finding 4 holds (open or sent row, or created within 10 minutes).
- BatchRun.php:148-153: finding 5 holds. An orphan 'sending' row closes at `est_micros` with an incident, guarded by `AND status = 'sending'`.
- BatchRun.php:166-168 and :228-230: finding 6 holds. The tick claims by advancing `next_at`, and the settle is `WHERE status = 'sent'`, recorded once.
- BatchRun.php:62, :122-123: no send past the request's limit or the month's $50, checked under the lock. The payload caps `max_usd` at $50.
- Key: read only in `http()` via `claudeKey()`, header only, never logged or stored. `errorLine` returns the API message only.
- Reserve on every path: refused books $0, unclear failure keeps the reserve with an incident, orphan closes with an incident, timeout closes with an incident, done settles at real cost. No row reserves forever without an incident.
- R29: no charge, payout, transfer or refund call anywhere. The path only creates batches on the agents' own key, bounded by the cap.
- batchrun_run_test.php: now behavioural. It covers the cap boundary at 49,999,999 micros, the 4xx booked at $0, codes 0 and 503 keeping the reserve, no key booked at $0, a duplicate refused before any INSERT, settle recorded once (rowCount 1 versus 0), and the late timeout at the real cost.

Fix before live:
1. tools/batch-tests/batchrun_run_test.php (the cap-boundary test). It only proves a rejection at `month = 49999999` against a $1 request. It never tests the exact boundary where `month + est == 50.0` passes, nor that a refused submit leaves no row. Low risk, because the code uses `>` and the rejection and acceptance sides are both exercised. Treat this as a gap to note, not a blocker, so the verdict turns on item 2.
2. tools/batch-tests/batchrun_run_test.php, the tick-race test (`$tick(0)`). With `rc = 0` the claim UPDATE also returns rowCount 0, so the test exits at the claim and never reaches the settle guard. It proves "a claim that lost records nothing", not "a settle that lost records nothing" (item 6's second half). Fix: make the claim succeed and the settle fail, for example by letting the stub return rowCount 1 for the claim statement (`next_at`) and 0 for the `status = 'done'` statement, then assert no `result` note and the "already settled" line.

Suggested, not blocking:
- `monthMicros` interpolates `gmdate()` into SQL. It is safe, but a bound parameter reads better.
- The 5-minute orphan window (:150) sits just above the 120-second HTTP timeout. Revisit it if the timeout is raised.
- Confirm the test's default path matches the build folder it ships from.

What the tests do not cover: the stand-ins replace the database, so the real `GET_LOCK`, the SQL itself, the unique-month sum and `UTC_TIMESTAMP` comparisons are not exercised. There was no real or fake Anthropic API with true latency. The real `StagingGate`, `DocsRepo::saveAnswer`, `QueueDispatch` and `Scheduler` wiring did not run. The full submit, tick and finish path has not run live. Run one end-to-end on staging with `$fake` and a real database before it goes live.

Prior Ruling Check:
- 0180 §4.1: the hard money line. Code and accounting work stay within the team's authority, while real charges, payouts, transfers and refunds stay person-pressed and connector-guarded. This build moves no real money, and R29 holds.
- 0180 §6 batch note: reserve at submit, settle at the result, never past the cap, through `StagingGate::hold()`, failures counted. Confirmed, and the earlier gap on guard-path booking is closed.
- 0180 note of 2026-12-03 ~20:15 UTC: $50 a month, apart from the platform's $40, every job estimated, ticket named, real cost recorded, submits stop at the ceiling. Matches.
- 0182 release 1 and section 2.4: the site sends batches with its own key. A failure is an incident, never a retry. Confirmed.
- A billing rule change would be Tier 5. This build implements the ruled $50 cap and changes no rule.