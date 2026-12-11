# #1136 release 3: the proving set holds (2026-12-11)

Built from the live copy (Sync 2026-12-11 20:02 UTC, `fdfc21b`); sent as `review-hold-1136-r3.zip` (PR #2250). `build/` holds
`release.json`, `GaugeTasks.php` and `QueueReview.php`; the proof is `tools/pipeline-repairs-tests/review-leak.php` (21 checks;
5 fail on the untouched live copy). `proving-set.php`'s draft-loop cases now use #618's own review words (26 pass).

## The cause

- **The batch never fully reached the site.** `tools/page-audit/queue.py`'s `add()` cut `releases/queue-moves.json` to its newest
  400 moves on every append. The CEO's 548-move proving batch (one commit, `d0d51e2`, move 8618, 17:59 UTC) was written over a file
  of 400, so it landed as moves 8219–8618: the first 148 reviews (every open ticket below #701: #41, #81, #82, #193, #603, #696 …)
  were cut before any read. `GaugeTasks::fromGit` applies what is in the file and had no way to see a gap. Their calls ran on, and
  their loop tickets (#1168, the privacy check of #87) were born running because their parents weren't under review.
- **The draft loop stayed exempt for good.** `QueueReview::pause` left a ticket in #618's draft loop running (a draft out, a draft
  waiting, a plan set). A ticket in the loop is always in one of those steps, so release 2's `held()` never found the exemption
  ended: #726, #769, #920, #1031, #1114 were called through the set.
- `TaskCall::start` (and every path through it) does check `QueueReview::held`, so the call path wasn't the gap.

## What changed

- `queue.py`: keeps every move of the last 6 hours (`KEEP_HOURS`) as well as the newest 400 (on main via PR #2250).
- `GaugeTasks::lostMoves` (from `fromGit`): numbers past the last one read but gone from the file are recorded as refused "lost"
  moves and said once in the log.
- `QueueReview::exempt($pdo, $r, $why)`: a proving set's words hold the draft loop too; only a release in flight, a Resolution
  waiting and Critical stand. #618's own review keeps the loop exemption.
- Re-applied: review moves 9491–9644 for the 144 open tickets below #701 and #1158–#1169 (not alarm #1155 or the Unstick tickets of
  #1155 and #1136), with the set's own words; the record on #1136 is move 9645.

## What the system learned

- A writer that trims a log the reader consumes must never trim what the reader may not have read yet; the reader must see a gap
  rather than trust what it is given. Both now hold.
- An exemption defined by "the loop is running" never ends for a loop; a pause that must hold (a Founder's set) can't carry it.
- Measure: after this goes live, no "Called a task session" on a ticket outside the set except a live alarm, Critical or a release
  in flight; no "Queue moves … were lost" line in the log.
