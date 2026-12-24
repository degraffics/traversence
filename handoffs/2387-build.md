# #2387: a support ticket's Done-when is never cut silently (hand-off)

Builder: session_01CXLi5jkxGNj998PySqXg77. Work #2387, support ticket TRV-20261224-00012 (queue move 21221; machinery, Jason's rule move 20950).

## What is live
- Site release `donewhen-whole-2387.zip` (sha256 809ac0b1c5f6e52fdafce903f649509e47679abcd711aedf1e3db6aca2cae2c2), handover PR #2888,
  live in Sync 2026-12-24 22:51 UTC (5fead11), byte-checked (move 21457).
  - `SupportRun::applyActions` set_field done_when keeps the Done-when whole up to `DONE_WHEN_MAX` (8,000) and refuses past it or past
    Verify's read (`VERIFY_ITEMS_MAX` 20, `VERIFY_ITEM_MAX` 1,000), naming the limit (`doneWhenProblem`); the Undo pair is checked
    against TEXT's 65,535 bytes; the set and Undo lines say when they are a preview (`doneWhenPreview`).
  - `applyVerify` counts every item sent (hand-run: every Done-when line); missing ones are Unread, never resolved on part.
  - `verifyWhy` holds Verify on a Done-when over its read from elsewhere (`doneWhenHeld`), and `heldOver` asks the PM once and opens one
    system ticket (Resolving and Verifying only).
  - The ticket page: no maxlength, a live size line, every line listed (past 20 marked "not read by Verify"), the held note's ✎, a
    refusal shown once and cleared on typing. FAQ 0050, 0080.
- Repo tools PR #2889 (support_move, support_verify, verifier_read, test_donewhen_whole.py, design/2387): merged.
- Test-db fix PR #2893 (done_when_whole.php and live_rederive.php read tools/test-db.php first; move 21565): merged.
- Ticket 2 resolved at 23:47 UTC on this fix (PM).

## Records
Plan, map A–L, design rounds 1–3: `handoffs/donewhen-whole-plan.md`, `handoffs/2387-map.json`, `handoffs/donewhen-whole-release/`.
Gates: planning 21391, design approve 21296, build 21417 (R&QA), tier4 21415 (CTO session); CTO Build reviews 21398 (No-go), 21416 (Go).

## Open
- `SupportIntake::takeDoneWhen` still keeps 2,000 for a Work ticket's or a session's Done-when (map D): its own ticket and release, which
  also lifts `support_move.py`'s `SESSION_DONE_WHEN_MAX` (2,000) to `DONE_WHEN_MAX`.
- The Work queue's own Done-when cuts (`GaugeTasks::edit` 2,000, TaskCall 2,000, DecidingPm 2,000, TicketIntake 4,000): out of this
  ticket, named in the plan for the PM to ticket.
- The stale-base refusal after a sync that changed none of a handover's files: ticketed (move 21435).

## What the system learned
- **A cut has more than one place.** The bug was one `mb_substr`, but the integration map found nine more (the page's maxlength, the
  page's 20-item list, Verify's reader at 2,000, the result count, the Undo line…); two were found only while drawing the mockup and in
  the CTO's Build review. Map every reader and writer of a value before fixing one.
- **A count must be checked against what was sent.** applyVerify trusted the result's own item count; a short result looked complete.
  Any "every item passed" judgement compares with the sender's count (here the "Verify sent … N items" line).
- **Colour on a page needs its rule.** The page had no `.st-wait` style, so a "wait colour" never showed; the design gate caught it from
  the screenshots. A test of computed colour (done_when_whole.mjs) now guards it.
- **A handover PR carries only the pair, handoffs/ and tests.** Design shots and tools changes go on their own branch or PR (release_send
  EXTRA_OK); a tools change that makes a reader accept more must merge after the site that writes it is live.
- **gates() keeps the latest build-gate record and accepts only Release & QA's.** Other reviewers record plain decisions.
- **One file, one release in flight.** A claim on a shared file blocks another ready release's zip check; release it, let the ready one
  land, rebuild on its live copy.
- **Test databases are shared.** Parallel reviewers on one MariaDB database spoiled each other's runs; run one at a time or give each its
  own database. Every support test reads `tools/test-db.php` before its DSN (test_db_config_test).
