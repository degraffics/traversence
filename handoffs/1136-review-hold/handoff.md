# #1136 release 2: under review means no call (2026-12-11)

Built from the live copy (Sync 2026-12-11 18:41 UTC, `be5f376`); sent as `review-hold-1136-r2.zip`. `build/` holds
`release.json` and the four lib files; the test is `tools/pipeline-repairs-tests/proving-set.php` (26 checks).

## The cause

- `TaskCall::start` already refused a ticket under review (release 1). The calls on #41, #81, #82, #193 and #603 ran
  because `QueueReview::pause` skipped a ticket exempt at that moment (#618's draft loop: a draft out, a plan set with
  its files) and kept nothing: once the exemption ended, the ticket was neither under review nor remembered.
- #1159–#1166 were made after the proving pause; nothing marks a new ticket.
- `TeamRunner::draftBatch` (fast and batch drafts, paid calls) never checked the review at all.

## What changed

- `pause` keeps the review's words on an exempt ticket (`review_why`, no `review_at`); `QueueReview::held` (at every
  call's start and every draft) marks it under review the moment its exemption ends. While a proving set is in force,
  tickets the set's moves left running before this release are found from `control_gauge_task_git` ("not paused: …").
- `TaskCall::underReview` refuses when the check can't be read (it let calls through before).
- `GaugeTasks::add` → `QueueReview::onNew`: while a proving set is in force (an open ticket under review whose words
  start "Proving set"), a new ticket is born under review, except a live alarm, Critical/row-exempt, or the loop's ticket
  for a parent that runs.
- `resume` (unreview) withdraws a waiting review too.

## What the system learned

- An exemption checked once, at the moment of a bulk pause, silently drops the pause for good. A pause is a standing
  state; its exemptions must be read at each start, not at the pause.
- A "set in force" (the proving set) had no state of its own in code; it is now read from the reviews' own words
  ("Proving set …"), so the CEO's moves stay the one source. If the set's words change prefix, `QueueReview::PROVING`
  must follow.
- Watch: #1126 and #1136 are in the set but not named in the set's words; neither is born new, so `onNew` never touches
  them, but if a proving move ever left one "not paused", `held` would pause it once its exemption ended (unreview it).
