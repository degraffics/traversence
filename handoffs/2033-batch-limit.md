# #2033: the batch month limit and the usage-limit hold (2026-12-16)

Release `batch-limit-2033.zip` (builder session_01CXLi5iyqNyyJHSSjbKBzR9; Jason, 2026-12-16 ~14:50 UTC: "fix the limit on batch calls immediately").

- `BatchRun::capUsd()` reads Thresholds `batch_month_usd` (109 USD, 0–500); `CAP_USD` (now 109.0) is only its fallback. Read in `send()` and `ApiBalance::earmarks`.
- A refused submit whose line holds "You have reached your specified API usage limits" sets one hold (`search_index_state` `batch_usage_hold`) until the reset it names (else the 1st of next month, UTC): one incident, then every submit and PM draft batch returns `holdLine()` before anything is reserved or called. Changing `batch_month_usd` lifts it.
- Tests: `tools/batch-tests/batchrun_limit_test.php <app root>` (20), `batchrun_run_test.php` (updated cap check), `batchrun_test.php` (cap check updated).

## What the system learned
- A money limit written as a constant can't follow the Console: limits belong in Thresholds, where a director changes them with history.
- An outside service's own "you're out" answer is a hold with an end date, not an incident per try; `fastDraft` (the Messages API) is outside this release and may meet the same refusal: a candidate ticket if it does.
- Pre-existing, not this release: `batchrun_test.php` checks 2 and 3 and its migration read fail on the live code; `draftcheck_test.php` has one failing check; the e2e chain test fails the same 8 checks without this zip.
