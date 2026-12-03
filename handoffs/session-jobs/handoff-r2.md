# #200 release 2: hand-off (Builder session_01CXLi5kntsJMoy7fLgSSyhy, 2026-12-03)

Plan: `handoffs/session-jobs/plan-200-r2.md` (the ADR manager's answers in it; UI/UX manager: pass, move 234).

## Live
- **#407 `queue-silence.zip`** (PR #1942), live 20:19:16 UTC, its live checks passed (PHP parses, 4 pages answer, no new
  fatal errors). The sync and the byte check are the session manager's (R10); claims returned at Live.
- **`queue-silence.zip`**, built on Sync 19:49 UTC (`8eb682b`), 8 files: `app/lib/QueueDispatch.php` (silence → queue at
  `SILENT_MINUTES` 720, `incident` kind with `incident()`/`incidents()`, `spend()`, `returns()`, `RULE_WORDS`),
  `DesignGate.php` (`autoApprove()` waits for the ADR check and tests; `testsPassed()`), `Preflight.php`
  (`TOKEN_WARN_DAYS` 30, amber + email; test seam `$fake`), `FounderMail.php` (`tokenExpiry()`), `GaugeTasks.php` (record
  move's spend; build-requests `returned`), `ReleaseWatch.php` (incidents as the kind), `admin/control-console.php` (spend
  and the plain-words incident badge), `app/ui/faq.md` (3 entries + 1 sentence).
- Tests: `tools/queue-dispatch-tests/silence.php` 49/49, `tools/release-watch-tests/watch.php` 38/38 (updated to the
  incident kind), `tools/preflight-tests/preflight-stall.php` 12/12; gate.php 35/36 and dispatch.php 50/51 with the same
  one failure on the live files alone (bench only).

## Shipped on its own (the CEO's split, 19:58)
- PR #1940 (merged): live-read's `queue` export reads `/admin/api/config/wq` by open section and each ticket's data-API
  row (`tools/page-audit/live-read-queue.mjs`, `test_live_read_queue.mjs` 11/11); `preflight` read; `queue.py`'s
  `incident` kind and `record end --context --cost` come with this release's PR.

## Left
- The session manager's sync and byte check of #407.
- Release 3 (R6/R10 docs, retiring the hourly trigger) per the plan.

## What the system learned
- Checks added to the site's code: session silence on claimed tickets (`QueueDispatch::silent`, run by `queue_drain_tick`,
  `SILENT_MINUTES` 720 from 0180's 12-hour stall); the PM's design approval waits for the ADR check and the tests
  (`DesignGate::autoApprove`, `testsPassed`); GitHub tokens warned at 30 days with a Founder email
  (`Preflight::TOKEN_WARN_DAYS`, `FounderMail::tokenExpiry`).
- Records added: the `incident` kind with per-rule and per-session history (`QueueDispatch::incident`, `incidents`,
  `RULE_WORDS`); hand-off spend per ticket (`QueueDispatch::spend`; `queue.py record <id> end --context --cost`).
- Tests added: `tools/queue-dispatch-tests/silence.php`, `tools/page-audit/test_live_read_queue.mjs`; the release watch's
  test follows the incident kind (`tools/release-watch-tests/watch.php`).
- Decision notes: the ADR manager's answers (O-a: 12 h is the set value, 120 min only as a "Suggest a change to 0180's note
  of 2026-12-02", the PM's Tier 3 call; O-b: a "Tests: … passed" record; O-c: R6) in `handoffs/session-jobs/plan-200-r2.md`.
- Reference: live-read's queue export reads the Work-queue table's own list (`tools/page-audit/live-read-queue.mjs`).
- Assumption to watch: `queue_drain_tick` is the only check for silence (no event reports it; 0171's note), so a return
  can come up to 10 minutes after the 12 hours.
