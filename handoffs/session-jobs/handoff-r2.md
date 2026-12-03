# #200 release 2: hand-off (Builder session_01CXLi5kntsJMoy7fLgSSyhy, 2026-12-03)

Plan: `handoffs/session-jobs/plan-200-r2.md` (the ADR manager's answers in it; UI/UX manager: pass, move 234).

## Sent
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
- Watch `queue-silence.zip` to Live; the session manager's sync and byte check; claims returned; this file's "Live" line.
- Release 3 (R6/R10 docs, retiring the hourly trigger) per the plan.
