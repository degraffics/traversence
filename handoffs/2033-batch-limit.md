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

# r3: the Batch feeder, Done when item h (2026-12-17)

Release `batch-limit-2033-r3.zip` (#731, PR #2591; builder session_01CXLi5hKMKoTEbV3FgBwFXK). Built on Sync 22:17 UTC. Live at 22:42 UTC;
Sync 2ff11ff (22:44 UTC) byte-matches all 7 files.

- `app/lib/BatchFeeder.php`: `why()` is '' while the promotional balance is above 0 (`ApiBalance::report` promo_left), the Batch API has
  no hold, the key is set and the month leaves $2 under `BatchRun::limitUsd`. Otherwise it gives ONE hold line, said once on #2033
  (`search_index_state` `batch_feeder_line`). `first($kind)` covers scope, approve and draft.
- Batch first: `TaskCall::flow` sends scope and approve (UsageMeter::BATCH_KINDS) to the Batch lane even when the plan pool is free.
  `TeamRunner::draftBatch` skips `fastDraft` while it's first, so the site's AI pool (#2144) is never drawn.
- Events, not timers (R38): `BatchRun::tick` calls `BatchFeeder::feed` after each finished batch. It feeds a ready Building ticket's
  draft (`TeamRunner::onPlan`), else a Planning ticket whose gate misses its scope (`TaskCall::start` scope), with at most 3 out.
  `QueueDispatch::drain` is the backstop when the lane is idle.
- `DecidingPm::capacity` (health.php) carries `batch_first` and `batch_first_why`. pm-run's `triage.py route()` (`batch_first`) and
  `pm-run.yml`'s triage lane take the Batch lane while it's on (#2030's classification).
- Where it lives: the site, not pm-run. Under decisions/0180's note the batch path reserves and settles in BatchRun; under 0183 note 8
  the two pools are read apart; a pm-run step is itself a plan call.
- Not built: verify stays a session step because it needs live reads, even though the CEO's message listed verify briefs.
- Tests: `tools/batch-tests/batch_feeder_test.php` passes 21/21 and fails on the copy before r3. `tools/pm-run/test_batch_first_2033.py`
  passes 6/6. batchrun_limit, run and test are unchanged. The e2e chain is 34/36 with and without the zip, the same as before.
- Done when rewritten (move 18380): items e, f, g and h are now readable by the verifier (#2067 r6b): `ai_batches`' newest rows and named tests.

## What the system learned
- A Done when item that names behaviour ("runs continuously") but no code path is reported Done unbuilt. The verifier couldn't read it,
  so Done went in on a partial verify (move 18212). The Plan gate's readable clauses (#2067 r6b) now catch this; item h is one of them.
- Reopening a Done ticket has one path: `queue.py pm <id> reopen`, on a Tier 4 "changes" verdict newer than the last reopen.
  - A plain stage move refuses any ticket with `cleared_at` set (`GaugeTasks::move`).
  - `pm <id> unconfirm` undoes only the deciding PM's own close.
  - Two moves (18286, 18322) silently did nothing before this was found. Candidate check: queue.py refuses a stage move on a Done
    ticket and names the reopen path.
- A delivery record closed by hand (`live_in` says withdrawn) but left at status "pending" blocks every later zip with its files
  (guard-as-state-2035-r3b2, for 30 hours). Closing a record should set its status, which `deliveries.py` should do.
- A claim made after mine on the same file, for another release, blocks my send: zips carry whole files. An expedited release
  needed a session-manager ruling to clear it (move 18518). Claims on the same file for different releases should name their order.
- The e2e chain test needs MariaDB. A cloud session without it can't send a pipeline release until it installs one (apt
  mariadb-server; root user, lv_main).
