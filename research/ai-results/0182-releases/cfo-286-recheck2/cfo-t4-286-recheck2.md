VERDICT: PASS

Pass:
- tools/batch-tests/batchrun_run_test.php (the `$tick` helper, the `$tick(1, 0)` case): the blocking fix from the second pass is made. The stub's `rowCount()` returns `rcSettle` (0) only for the statement containing `status = 'done'`, and `rc` (1) for every other UPDATE. The claim UPDATE therefore succeeds and the settle loses. The test asserts no `result` note, that the `status = 'done'` statement was issued (so the run reached the settle and did not exit at the claim), and the "already settled" line. It is distinct from the `$tick(0)` case, which exits at the claim. Item 6's second half is now tested, not just read.
- BatchRun.php (`finish()`, the settle): the code the test exercises is as the test expects. The UPDATE is guarded by `status = 'sent'`, `rowCount() !== 1` returns "was already settled", and `self::note(... 'result' ...)` and the blank-incident come after that return, so a lost settle records nothing and opens no incident.
- Unchanged since the second pass, re-read against the code:
  - **Month count:** every row counts, UTC month (`monthMicros`).
  - **-1 refusal:** a refusal before any request books $0; 0 and 5xx keep the reserve with an incident (`http()`, `submit()`).
  - **Late timeout:** books `$usd` (`timeout()`, called from the save-failure path in `finish()`).
  - **Lock and duplicate:** the cap check, duplicate check and INSERT sit under one lock, released in `finally`.
  - **Orphan and claim:** an orphan 'sending' row is closed at its reserve with an incident, and the tick claim is guarded.
  - **Cap and key:** no send past the request's limit or the month's $50, and the key is read only in `http()` and never logged or stored.
  - **Reserve release:** every path settles or releases the reserve, or leaves an incident.
- R29: nothing in the build can charge, pay out, transfer or refund. The only money-adjacent act is creating batches on the site's own key, bounded by the cap and held by `StagingGate::hold()`.

Fix before live:
(none)

Suggested, not blocking:
- Add a test at `month + est == 50.0` exactly (passes) and one micro over (refused), and assert a refused submit leaves no ledger row. The cap-boundary test only proves rejection at 49,999,999 against a $1 request.
- Bind the month start as a parameter in `monthMicros` instead of interpolating `gmdate()`. It is safe now, but reads better.
- The 5-minute orphan window sits above the 120-second HTTP timeout. Revisit it if that timeout is raised.

What the tests still do not cover: the database is a stand-in, so the real `GET_LOCK`, the SQL text, the `COALESCE` sum and the `UTC_TIMESTAMP` comparisons never ran. No real Anthropic API or latency was involved. The real `StagingGate`, `DocsRepo::saveAnswer`, `QueueDispatch`, `Scheduler` and `batch_tick.php` wiring did not run. The full submit, tick and finish path has not run live. I suggest one end-to-end run on the real database with `$fake` before the first live batch, as a release check and not a code fix.

Prior Ruling Check:
- 0180 §4.1: code and accounting stay within the team's authority, while real charges, payouts, transfers and refunds stay person-pressed and connector-guarded. This build moves no real money, and R29 holds.
- 0180 §4.1 notes of 2026-12-02: any refund is authorized by a person at Tier 5. This build has no refund path.
- 0180 §6 batch note: reserve at submit, settle at the result, never submit past the cap, `StagingGate::hold()`, failures counted. The build does each.
- 0180 note of 2026-12-03 ~20:15 UTC: $50 a month, apart from the platform's $40, every job estimated first, naming its ticket and recording its real cost there, new submits stopping at the ceiling. The build matches (`CAP_USD = 50.0`, `build()` requires one ticket, the `start` and `result` notes).
- 0182 release 1 and section 2.4: the site sends batches with its own key, and a failure is an incident, never a retry. Confirmed.
- No billing rule changes here: the $50 cap is Jason's ruling implemented, so this stays at Tier 4 and nothing goes to Tier 5.