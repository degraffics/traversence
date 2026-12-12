# #1126 release 1: the queue's flow, set by code (2026-12-12)

Built from the live copy (Sync 2026-12-12 09:28 UTC, `f0eb28b`). Sent as `flow-r1-1126.zip` (`build/`). Jason's direction is the CEO
decision record on #1126 (move 10329); this session's start record is move 10330.

## What r1 does (part 2, and part 1 as Jason's ruling of ~10:35 UTC replaced it, move 10332)
- No fixed numbers. There is no cap on calls running at once and no hourly limit; a call waits only on real capacity: the week's stop, or a
  hold set by Claude's own refusal of a call (`UsageMeter::capacityWhy`, `hold`). Each call kind gets a model and effort step
  (`task_tier_<kind>`), a starting point to be measured against real cost per Done.
- Delayed. A call real capacity holds, or one Claude's usage limit stopped (mid-call, mid-release or mid-verify), leaves its ticket Delayed.
  Its stage, state and release are kept, nothing is counted, and there is no help request, rework or Unstick ticket. The call resumes in
  priority order (`TaskCall::resumeDelayed`) on every call's outcome and first in every drain.
- e2e: new step 'flow r1' (11 cases). Live: 25/26 steps, 7 flow checks fail. Build: 26/26. usage-meter.php: 48/48.

## Left for r2 (a fresh session; parts 3, 4 and 5's follow-through)
0. **The rest of the ruling (move 10332).** The real API balance: promotional credit first (it expires Dec 27), then purchased credit, with
   a reserve floor, and money earmarked elsewhere is never spent. Guard rails that trip on harm: a runaway loop, repeated failures, a cost far
   past its kind's measured norm, spend reaching an earmark or the floor. A trip pauses only that ticket or kind, records why and opens a
   ticket. The cheapest route and model, measured from cost per Done. Prompt caching on every repeated prefix (fixed tools, rules and
   decisions first, then a cache breakpoint), with cache_read_input_tokens recorded per call. Spend by kind shown on Operations.
1. **Backlog clean (part 3).** The live export (`site-audit/results/build-requests.json`, 10:00 UTC) has 537 open tickets: 213 Unstick
   tickets, 19 privacy-check tickets and 305 real ones. One exact-title duplicate pair is open (#767 and #1138). Build
   `QueueReview::cleanBacklog` (key `backlog-1126`), modelled on `consolidateMeta`: copy the tables first (DbCopies), then consolidate every
   open Unstick or privacy ticket into its root, or retire it when the root is closed. Keep History, record each step in
   `control_queue_apply`, and make Undo `undoApply('backlog-1126')`. A privacy check is carried onto its root as a record: the 0066 check is
   done at its release review (R33). Same-title duplicates go into the oldest. Report the counts before and after on #1126.
   Then stop the loop regenerating itself: `TeamRunner` stall step line ~1062 (`self::unstick(...)`) says the stall on the ticket instead of
   opening a child ticket. If it isn't stopped, about 300 real tickets past their stall hours become new Unstick tickets.
   Group the rest into like kinds (gauge area, files in `in_scope`, release kind) for the brief batching.
2. **The switch (part 4).** One move with one Undo: empty `releases/proving-set.json`, lift the review pause (`QueueReview` `review_at`
   set by the proving set), and keep the front-end releases at Ready to publish (`Releases::agentGate` hold) until Jason lifts that
   himself. The before-and-after check, the live audit and the rollback stay on. The CEO flips it, not a build session.
3. Each new failure cause gets a case in `e2e_chain_test.php`: it must fail on live and pass on the build.

## What the system learned
- A capacity wait is a state, not a failure. A call that couldn't run, or was stopped for usage, must keep its ticket where it was, and the
  wait must end by itself on the event that frees capacity (a call's outcome, a reset reached), in priority order.
- A correction type the code tags must be in `Corrections::TYPES`. `check()` throws on an unknown type, and the tag's try/catch hides it,
  so the stop was counted as the ticket's failure. The e2e's mid-release case caught this.
- A claim made without its release name is never returned by `checkout.py release-live`. r15's claims on QueueDispatch.php and
  Corrections.php held this release until they lapsed at 12:22 UTC.
- Old tests pin old defaults: usage-meter.php assumed a stop of 75 after Jason set 85. Tests set the value they test.
