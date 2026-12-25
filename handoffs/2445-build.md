# #2445: a wait on Jason passes the queue's turn on (release 1, built and live, 2026-12-25)

**Live** as Release #854 (09:13 UTC, byte-checked): `support-founder-wait-2445.zip`, sha256 21a9e850…, PR #2919.
Plan and why: `2445-plan.md`. Words: `2445-build-list.md`. Rule: decisions/0184, note of 2026-12-25 (#2445). Code: `SupportQueue::founderWait`,
`endFounderWait`, `questionMarks`; `SupportRun::packet`, `unmark`, `founderRuling`. Tests: `tools/support-step5-tests/founder_wait.php` and `.mjs`.

## Verified on live (Release & QA, a separate agent of the builder's session; move 22143)
- Ticket 5 shows "Pending · Requester reply (Jason)" and "Its turn is over (Pending: Requester reply (Jason)", stamped 09:15 UTC, at 1280 and 390.
- The turn passed to TRV-20261218-00006, whose waiting task ran at 09:15 UTC.
- `founder_wait.php` 157/0 on the live mirror 13327c5.
- **Not seen:** Jason's own view of the page (read as the test Executive only), screenshots of live, PHP 8.0 and MySQL 5.7.

## Open
- **The queue's list scrolls sideways at 1280** (`/admin/dashboard/support?sq_st=all`, 1398 wide; it fits at 390). Likely this release's longer
  status: `.sq-t td` in `app/admin/support-console.php` never wraps. The list's width before the release isn't known. Needs a ticket.
- No reminder until #2456 (2026-12-27 06:38 UTC for ticket 5, 09:13 UTC for any other); no timed close, Undo of his ruling or Reopen until #2460
  (2026-12-31 06:38 UTC). Their builder has the reviewers' later points: Tier 4's `!Access::isTestFounder()` in `onFounderLogin()` (move 22122),
  the letter case and "Jason (the Founder), via the CEO" (22116), and four on wording.
- Live had this before the release: after his Tier V answer, the clock's escalation gives the CEO a new "Answer the escalation" task (22069). Needs a ticket.
- Every `release-send.yml` run started by a handover PR ends in `startup_failure` (the last 12 looked at). Releases still go, started by the
  gate moves on main and the schedule. Cause not looked into.

## What the system learned
- **A mark that agents trust must be impossible to type.** The packet marks his own words; until `unmark`, a reply could carry the same words. Every
  text the server didn't mark goes through it, and the runner is told where the mark counts, because no pattern catches every lookalike letter.
- **`\R` and `\s` need the `u` flag.** Without it `\R` matches byte 0x85, the last byte of ✅ and Å, and the text is cut in half and lost in JSON.
- **A state only code may end has to refuse every event, not the ones with a button.** `time_exceeded`, sent as a direct request, got out of it.
- **Test the lists a new status appears in, not only its own page.** A longer status widened the queue's list; nobody opened it with one.
- **Ask one reviewer to run inputs, not to read.** Each of the four zips' real faults came from someone's own input, none from the named tests.
- Before deleting a live-read log, match the run by time, inputs and contents: the builder deleted another session's (move 21864).
