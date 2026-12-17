# #2061: the deciding PM proven, functional and reliable — the build's record and the next release's hand-off

Ticket #2061 (the CEO's order, move 14248; #2035's remaining work, Jason's rulings on #2035: moves 13497, 13860, 14087, 14096, 14097,
14102, 14104, 14228). Builder session_01CXLi5mHsPUzcdarjQA4yA8, 2026-12-17. Design carried from `handoffs/2026-12-16-wq2035-build/README.md`
("Next (3g-2b)"). Every release here carries `"ticket": 2061`; from r1 on its `release.json` carries `"more"` (#1126 r5), so a part going
live leaves #2061 at Building with no verify call; the last release goes without `"more"`.

## r0 (Live): a ticket moved back stays where its current work is — `wq2061-r0.zip`, release #637

- `GaugeTasks::move`: a Work ticket moved back to Planning or Building has its earlier release cleared before the move (its History says
  which), as `TaskCall::onVerifyFailed` already did (#1136 r14).
- `GaugeTasks::advance`: a release that went live before the ticket's latest move back into its stage (unhold moves skipped) never moves
  it on (`movedBackSince`, pure `isBackAfter`); a claim's pickup can still name that release. Said once on the ticket (`EARLIER_LIVE`).
- Test: `tools/queue-tests/queue-moved-back-2061.php` 22/22 on MariaDB (11 fail on the old live copy); queue-advance and the deciding PM's
  r1–r3g2 DB tests pass; the e2e chain fails the same 7 checks on the live copy without the zip.
- Live 02:21:34 UTC, Sync 2026-12-17 02:23 UTC (edee482), both files byte-match. PR #2422 (9be1105c8) in main.
- Proven on #2061 itself: its r0 Live took it to Confirmation (it had no `"more"`), its verify 2061-261217022314 failed on the parts still
  to come (move 14297), and the move back (14307) held: Building at the 02:32 export.
- Also: `deliveries/queue-truth-1b.json` closed as withdrawn (its own note said so since Dec 10; it had no release record, so
  `deliveries.py verify` never closed it, and the zip check blocked every GaugeTasks.php zip as "in flight").

## r1 (Live): the rescue counter — `wq2061-r1.zip`, release #639

- `app/lib/Rescues.php` (new): `bySession`/`isRescue` (pure: a Claude Code session's move on a ticket; not a PM run, a task call, site code,
  a ticket's creation or a refused move), `ensure` (add-only `rescue TINYINT NULL` on `control_gauge_task_git`, information_schema guard),
  `mark` (marks every unmarked applied move; the first read marks the whole history), `delivered` (a Done on live or on main, not a review's
  close), `streak` (tickets in a row, newest Done first, with no rescue; the last rescued; rescues in 24 h), `line` (the Board's words).
- `GaugeTasks::fromGit` calls `Rescues::mark` after applying its moves. The System Control Board's Work queue draws `Rescues::line` under
  its reading (`tv_cb_workqueue`). `DecidingPm::measures`' own "Session rescues" (Operations) is unchanged.
- Test: `tools/control-board-tests/rescues-2061.php` 20/20 on MariaDB. PR #2424 (1a2102b3b) in main.
- Live (release #639), Sync 2026-12-17 02:47 UTC (5e0e9e6), all 4 files byte-match; the site's byte check recorded it. With `"more"`
  #2061 stayed at Building (02:46 export), no verify call. Its first Board read marks the whole move history, so the count is honest from
  the start: expect 0 now (sessions touched every recent ticket); it rises only as the PM closes tickets alone.

Hand-off point: both releases Live and synced, claims end with their verified Live (checkout.py), #2061 given back at Building (r2 next).

## Next (r2 onward): what's left of #2061, each its own small release

Order from the CEO's brief:
2. Stall fixes (split if large):
   - an agent question routes at once to its answerer (the PM, a Tier 3–4 lane, or a session help request) and kicks the PM on the answer.
     Where: questions are `QueueDispatch::record(..., 'question', ...)` (TaskCall.php:1654 from a call's QUESTION line; answers mark
     `answered_at` at QueueDispatch.php:395); tests to start from: `tools/queue-dispatch-tests/question-verdict.php`, `stall-route.php`.
   - "already done" checked at the plan step; a ticket found done goes to the verifier and closes on a pass (#82, #89), never re-taken:
     `DecidingPm::plans()` / `tools/pm-run/triage.py plan-brief`, closing through `DecidingPm`'s verifier close (CONFIRM, DecidingPm.php ~870).
   - a tools-only delivery lands on main and closes on its verify (#81): `GaugeTasks::advance`'s `landedOnMain` / `TaskCall::confirmLanding`.
   - the queue read becomes a direct, token-authenticated JSON read with no browser (today ~5 of a run's ~10 minutes go on `pw-install.sh`):
     `pm-run.yml`'s read job and `tools/page-audit/live-read-queue.mjs`; the health part already reads with `HEALTH_TOKEN` as Bearer (r3).
3. Every ticket change kicks the PM (once per request, never from the backstop) and one `QueueDispatch::insertRecord()` used by every writer
   (who/what/where/when/why): the design is in `handoffs/2026-12-16-wq2035-build/README.md` "Next (3g-2b)" items 1 and 4, unchanged.
4. Result vs time on the backstop slot, recorded as a state on the ticket (Jason's moves 14102, 14104).
5. The audit path: the PM reads Audit tickets that need a Work decision; any audit stage move that was a now-dead task call becomes code or
   a PM step. Also: every failed GitHub workflow run recorded on its ticket or for its lane (Jason turned off GitHub's failure emails).

## What the system learned

- A ticket named a release once and kept it after being moved back, so every read of the queue re-applied the old release's Live
  (fixed in r0). The system path (onVerifyFailed) cleared it; the person and session path didn't: one rule now covers both.
- A multi-release ticket must say `"more"` in each part's `release.json`, or its first part's Live takes it to Confirmation and its verify
  judges parts not built yet (#2061 r0, move 14297). send.py could warn when a ticket's Done when names several items and the zip has no
  `"more"`: a suggestion for the next tooling ticket, not built (R5).
- A stage move sent while a task call holds the ticket (move 14285, during verify 2061-261217022314) didn't take; sent again after the call
  ended (14307) it did. The refusal is only in the site's History, never in git: a session can't see it without a live read.
- A delivery record left "pending" for a week blocks every zip on its files: `deliveries.py verify` closes only what has a release record.
