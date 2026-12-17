# #2033: the batch month limit and the usage-limit hold (2026-12-16)

Release `batch-limit-2033.zip` (builder session_01CXLi5iyqNyyJHSSjbKBzR9; Jason, 2026-12-16 ~14:50 UTC: "fix the limit on batch calls immediately").

- `BatchRun::capUsd()` reads Thresholds `batch_month_usd` (109 USD, 0–500); `CAP_USD` (now 109.0) is only its fallback. Read in `send()` and `ApiBalance::earmarks`.
- A refused submit whose line holds "You have reached your specified API usage limits" sets one hold (`search_index_state` `batch_usage_hold`) until the reset it names (else the 1st of next month, UTC): one incident, then every submit and PM draft batch returns `holdLine()` before anything is reserved or called. Changing `batch_month_usd` lifts it.
- Tests: `tools/batch-tests/batchrun_limit_test.php <app root>` (20), `batchrun_run_test.php` (updated cap check), `batchrun_test.php` (cap check updated).

## What the system learned
- A money limit written as a constant can't follow the Console: limits belong in Thresholds, where a director changes them with history.
- An outside service's own "you're out" answer is a hold with an end date, not an incident per try; `fastDraft` (the Messages API) is outside this release and may meet the same refusal: a candidate ticket if it does.
- Pre-existing, not this release: `batchrun_test.php` checks 2 and 3 and its migration read fail on the live code; `draftcheck_test.php` has one failing check; the e2e chain test fails the same 8 checks without this zip.

# r2: the reopen's changes (2026-12-17)

Release `batch-limit-2033-r2.zip` (builder session_01CXLi5gktChW7eYsFnNsyX5), built on Sync 2026-12-17 19:37 UTC, for the reopen of #2033
(a Tier 4 "changes" verdict after Done, items (1)-(5)), approved by the CFO at move 15172; the verify of 19:44 UTC (moves 17980-17982)
failed because none of it was built (an earlier pm-run built an r2 and never sent it: its claims lapsed at 05:19 UTC).

- (1) `BatchRun::send` refuses, under the same lock as the batch cap, when batches this month + `aiKeptUsd()` (the site's AI: its month
  spend or `ai_month_usd`, whichever is more) + the batch would pass `consoleUsd()`. `limitUsd()` is the batches' effective share
  (ApiBalance's earmark reads it).
- (2) `batch_month_usd`: 0-109 USD, default 69 (109 less 40); `Thresholds::set` refuses it above `console_month_usd`.
- (3) `console_month_usd` (109 USD, 0-500): the Console limit recorded as standing, every month, until a new reading; a new reading lifts
  a usage-limit hold too (the hold keeps `console` beside `cap`).
- (4) "the batch's $50" gone from BatchRun.php; team-console.php's and TeamRunner.php's spending lines and FAQ 0890 say the month's batch
  limit under the Console's $109.
- (5) Suggest a change to decisions/0180's note and 0183 §4.4 recorded on #2033 (move 18048), not applied.
- R17: /admin/config/thresholds scrolled to 666px at 390 (the task-tier units in a no-wrap value); now 390.
- #2033's Done when rewritten with its reason (move 18087): the old "batch_month_usd 109" and the reopen's quoted "for December", read as a
  staging check, contradicted items (1) and (3).
- Tests: `batchrun_limit_test.php` 30 (fatal on the live code), `batchrun_run_test.php` 24 (default path now the mirror; was #286's stale
  build, hence "MIN_TRIES undefined"), `batchrun_test.php` 25 (checks 2 and 3 follow the live code; the migration read from its build
  folder). fastlane, e2e chain, cache and draftcheck tests: the same results with and without the zip.

## What the system learned
- A reopen's items quoted into a Done when become staging checks: `donewhen` read "'for December'" from item (3) as "/admin/config/thresholds
  shows 'for December'", the very words the item removes. A reopen should rewrite the Done when, not append to it (candidate check:
  donewhen refuses a quoted phrase in a clause that says to remove or replace it).
- A built release that is never sent is lost with its run: pm-run 49947297846 built r2 at 01:12 UTC and its claims lapsed with nothing in
  the inbox. The run's end should send or record what it built (#2061's claim release covers the claims, not the work).
- A test whose default path is an old build folder (`batchrun_run_test.php` → #286's build) goes stale silently: tests default to the live
  mirror.
- Migrations never sync, so a test reading one from the mirror fails forever; read it from the build folder that shipped it.
