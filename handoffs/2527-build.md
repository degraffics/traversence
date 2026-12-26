# #2527: support queue release 3a, the one true line (built and live, 2026-12-26)

**Live** as Release #870 (merged from PR #2981 at 03:08 UTC), byte-checked against Sync 2026-12-26 03:10 UTC (57ecf82): `support-one-line-2527.zip`, sha256 e091ae6c4d4f3f2f…, built on 44e8c4b after release 7.
Gates: start (22442, again as 22924), ADR Go with conditions A–H (22470), the CTO's Tier IV answer (22476), Planning Go and design approve (the PM), Build Go (Release & QA, 22900, then 22915 on this sha), Tier 4 Go (the CTO, 22898, then 22914). Claims returned.
**Next:** 3b (Details, tasks, thread and titles as drawn) in a fresh session; release 2 places `tv_support_line` in its rows (the list half of the Done-when shows there); release 4 zips on 57ecf82.

**Status:** built and tested against the live mirror at 04e0394 (Sync 2026-12-25 14:45 UTC). **Not handed over yet.** Two of its edits are in functions other releases hold:
`support-ticket-console.php::tv_support_ticket_page` (#2525; agreed: I make my three lines after #2525 is live and rebase) and `website/api/support.php::(top)` (#2528; asked).
`SupportQueue.php` also changes in #2523 (PR #2951, handed over). Before zipping: rebase on the newest live copy, fetch again, rerun the tests (R10).
Plan `2527-plan.md` r2. Gates: start (22442); ADR Go with conditions A–H (22470); Tier IV question B (22476), answered by the CTO (the line names the holder of the answer
task, else roleAt; answerer's own fix is separate); Planning Go and design approve (the PM, after 22476). Draft: `2527-draft.patch`; files `2527-release/files/`; shots `2527-release/shots/`.

## What it does
- `SupportQueue::standing(PDO, array $t, string $viewer = ''): array`: one line for the list and the page. Its kinds are done, running, stopped, waiting, late_step, new, queued, idle and unknown.
  It also gives who, since, over, late, next, tasks and running. The words come from `waitingOn` for Pending and Escalated. A late step is Escalated with no question open (ADR A).
  An Escalated line names the holder of the "Answer the escalation" task, else roleAt (CTO). It masks to status and owner when #2525's `access()` isn't 'full'. It never throws.
- `SupportQueue::lateness(array $t, ?string $now = null)`: "Late by N days" / "Due today" / "in N days", from `due_at`, by the UTC day.
- The wheel is live-call only: a task Queued or Running with an `st-` call inside `LOST_CALL_MIN` (ADR C). It is a span, never a busy control.
- `support-console.php`: `tv_support_line`, `tv_support_late`, `tv_support_count` (+`_words`), `tv_support_wheel`, `tv_support_viewer`, `tv_support_line_css`, `tv_support_line_script`.
  **The list's rows don't call them yet:** release 2 (#2526) owns the rows and places the calls in `tv_support_status_row`, agreed by message. So the list half of the Done-when
  is checked on the helpers here, and on the page in release 2's handover.
- `support-ticket-console.php`: `tv_support_top_line` at the top (`#st-wait` only for waiting and late step, `#st-one` otherwise). The Founder box stays under it while he is waited for.
  The tasks count is `taskCounts` (so "2/3", not "3/5": a withdrawn task and a resolver leave both numbers, move 22183 (8), B9). `TvLine` re-reads every 15 s while running, else 60 s, and at once when the tab shows.
- `/api/support.php {act: standing, ids[]}`: read only, before the one-ticket lookup (ADR D), 1–100 ids, each masked on its own.
- FAQ: new 180/0150 (0130 is #2529's); 180/0080 updated (Tier IV: who holds the answer task).

## Release & QA's review (Go for the build gate, no blocking finding; 2026-12-25 ~15:20 UTC)
Fixed: 1 and 5 (the mask is tested in a child process with a stand-in `access()`; lateness and since are now masked too, while the wheel stays, as #2525 agreed), 2 and 11 (`one_line.mjs` drives the script on a fake clock: 15 s, 60 s, hidden, shown, backoff, the token asked once), 3 (the top line's own UTC `data-tv-time`), 4 ("you" only for the one waited for), 6 (a late step's time is never in the future), 7 (a zero or unreadable due date), 8 (a stale Running task never reads "No task is open"), and 9 (the CEO's reminder words). Open, not blocking: 10 (a running line's Since is the task's `at`), 12 (Since, Next and the id redraw only on a reload), and a test for 9.

## Release & QA's re-review on a3fcafc (Go; 2026-12-25 ~23:05 UTC)
Fixed: 1, a masked ticket has no count (tasks null; never "No tasks yet"). 2, `one_line_mask.php` tests the mask against the real `access()`, via `standing` and the API. 4, junk ids are refused. 5, the mask runs first, so nothing hidden is built. 6, the FAQ says what a private line shows. 3, one_line.php's comment now says a test for the CEO's reminder words is still open. 7: founder_wait and founder_answer_flow need DB_* pointed at the test database, and the website beside the app.

## Tests
`tools/support-step5-tests/one_line.php`: 95 checks pass, in America/Phoenix and in UTC. `ticket_true.php` was updated for the new count and line (15 pass); `page.php` and `founder_wait.php` pass.
The whole support-step5 suite was run on a copy, with and without the change. The only differences are one_line and ticket_true (expected), plus r5 and r5d, which read `scripts/support_tick.php`. That file is outside this sparse copy, so it's an artefact of the copy, not of the change.
Not run: PHP 8.0, MySQL 5.7, the live site, a real browser poll against staging.

## What the system learned
- **Know the release check's versions and test on them.** It pins Playwright 1.48.2, and a fake clock there counts an answer's arrival as one more second; on 1.63 it doesn't. One cause cost two refusals. Reproduce on the pinned version first (`npm install playwright@1.48.2`, `executablePath` to the local Chromium).
- **The queue file keeps only the newest moves.** A start recorded early rotated out, and release-send then said the builder had none. Check it with `release_send.py preflight` after every long wait.
- **A failure is a ticket, at the catch itself.** rules_check reads the literal `SupportIntake::receive('system', …)` in each catch that logs; a helper that opens it isn't seen. Give each one a fixed id, so a page that asks every 15 s makes one ticket.
- **Gates come from separate sessions.** A reviewer agent inside the builder's own session gives findings, never a gate record (the PM, incidents 22836–22838).
- **Never point a test at the mirror through symlinks.** Several support tests write stubs (`Database.php`, `Access.php`, `bootstrap.php`) into the app they are given. Run them on a copy (`cp -r`), or the mirror's real files are overwritten, and so is a stash.
- **A sparse copy hides test inputs.** Tests that read `scripts/` fail only because the folder isn't checked out. Compare with and without the change on the same tree, from `git archive` for the baseline.
- **Parallel releases on one page split by function, then by line.** Claims refused on `tv_support_ticket_page` and `api/support.php::(top)` were settled by naming the exact lines and agreeing who rebases. Six builders on two files need that before the first edit.
