# #1136 release 11: the live stall of 02:40-04:14 UTC (2026-12-12)

Built from the live copy (Sync 2026-12-12 03:00 UTC, `5c5b2e9`), sent as `chain-r11-1136.zip`. `build/` holds release.json and the four files.

## The causes, read on live (live-read rows, runs 48929895728 onward, 04:18-04:30 UTC)
- #373, #374, #379: `review_at` still set by the proving set's review of 2026-12-11 (its words name 10 tickets). The file added them
  (PR #2271), but `QueueReview::held` and the drain read only `review_at`: the drain skips them, each call refused "under review"
  (records 16432, 16434: the session manager's answers at 03:22 started nothing).
- #10, #13, #698, #708: "Apply call not started: the draft's check was questions|redraft, not a pass" (records 16314-16375), though each
  has a build brief. `DraftCheck::applyGate` refused every apply while an old site draft's check failed, and no redraft came.
- #51: its brief apply (call 51-261212005325) was done; release #548 was withdrawn at 01:11 and #51 went back to Building, but
  `briefState` counted that call: "its build brief already had its apply call".
- #237: an open failure help request. #47: two lost apply calls, escalated. Both are the escalation flow's, unchanged here.
- Failed verifies (#367, #370, #372): by design a help request, and no call until a session answered.
- #546: `visitor:546 = []`, no `agenthold:546`, CIO passed (01:05). `agentGate` read the Design reviewer's "changes" only on the
  visitor-facing branch, so it said "publish alone"; the tick acts only on a hold or a send-back, so #546 sat staged.

## The build
- `QueueReview::liftProving` / `liftSet`: a ticket the file names is out of the set's review (the drain's first step, and in `held`).
- `TaskCall::start`: a draft its check refused is set aside for the brief (`draftAside`); `briefState` counts calls since stage_at.
- `TaskCall::onVerifyFailed` (from `outcome`) and `reworkSweep` (the drain): back to Building, "Verify call <call> on <zip> found: ….
  Back to the agent", an apply call with it as the brief. A rework never applies an old draft.
- `Releases::agentGate`: a recorded "changes" sends the release back before any other gate.
- e2e: 'verify' now expects the rework; new step 'chain r11'. Live 17/21, build 21/21.

## What the system learned
- A list in two places (the review's words and releases/proving-set.json) drifts: the file is the one the gate reads, so the review
  must follow it, not the other way. Suggest a change to decisions/0182: the proving set's file is the only list; a review of it
  pauses only tickets outside it.
- A refusal said "once a day" hides a stall: each Building proving ticket said its reason at 00:40-01:00 and then nothing for 3 hours.
  The reasons were all there in the records; nobody read them. Suggest a change to decisions/0182: a proving ticket refused for 1 hour
  is the session manager's alarm.
- A decision that reads only on one branch is lost on the other: put the read where every path meets (as r7 learned for the hold).
- Not fixed here: the tick leaves a staged agent release that agentGate passes with no hold ('' = publish alone) where it is.

## r11b (05:10 UTC)
- Live at 04:55: apply calls on #10 and #13 (moves 10101, 10102); reworks for #222 (10081) and the failed verifies #372, #370 and #367 (10085-10087).
- #373, #374, #379 were lifted at 05:05:02 and paused again at 05:05:06: `held()` read `deferredByProving` (the set's 2026-12-11 "not
  paused: …" moves) right after the lift. r11b: `held()` never pauses a file-listed ticket on the set's account. The test missed it because
  the bench had no other ticket under the set's words and no moves row: both are in 'chain r11' now.
- Seen after r11, not fixed here: #222's rework was refused by send.py (the withdrawn #546 zip on main holds the same files; r7's lesson,
  checkout.py returns no withdrawn release's claims); #367's rework was refused by send.py because main's export still read Confirmation;
  #13's apply edited the mirror in place. Each is on its ticket's own records.

## What's left for the next session (handed off 05:12 UTC at the CEO's word, past 200k context)
r11 is live as release #554; r11b (`chain-r11b-1136.zip`, PR #2273) is in main, not yet live. Once it's live, confirm the applies on #373,
#374 and #379. The calls that failed after r11, each with its cause:
- #222 (rework 222-261212044305, move 10088): send.py blocked it because the withdrawn #546 zip on origin/main still holds the same files
  (even with --allow-pending). Cause: a withdrawn release's zip and claims are never returned (r7's lesson; decisions/0161).
- #370 (rework 370-261212044503, move 10098): the code was already live (release #506); the call added tools/queue-table-tests/groups.php on a
  branch and sent no zip. Cause: the verify failed on evidence it couldn't see (the 1280/390 views), not on code; a rework apply is the
  wrong call for an evidence gap.
- #367 (rework 367-261212044505, move 10099): refused at Confirmation. send.py read the ticket's stage from main's export, which still said
  Confirmation after onVerifyFailed moved it to Building. Cause: the stage move didn't ask main's export to be written (r10's exportFn path)
  before the apply started.
- #372 (rework 372-261212044504, move 10100): no zip named. The live code was already right; the call extended its test only and named
  no release. Cause: the same evidence gap as #370.
- #13 (apply 13-261212045502, move 10110): the in-place edit to the mirror. The call edited traverse-3way-sync/ in place, so send.py saw
  no difference and logged a no-op delivery. Cause: the apply brief says to start from the mirror but doesn't forbid editing it in place.
- #237 (an open help request) and #47 (two lost calls, escalated) are with the escalation flow; r11 didn't change either.
