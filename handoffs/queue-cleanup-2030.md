# #2030 The Work queue's cleanup: hand-off, 2026-12-16

Builder session_01CXLi5mBYPWpEVnX5vDUWv8, started by the CEO at Jason's word (Founder-approved ~14:15 UTC: "Yes, queue the
cleanup release"). ADR manager: rests on 0183 (§5 guard rails), 0162 (a copy first), 0182 Settled 7, 0180 §5, and the queue's
own consolidate-and-retire rules (#618; "Retire them, don't delete", Jason 2026-12-09) and #1126 r2's backlog clean.

## Release #603: Live (queue-cleanup-2030.zip, PR #2353; Live 15:21 UTC; Sync 2026-12-16 15:22 UTC 8e407f7, both files byte-match)

- `app/lib/QueueReview.php` (adds only): `cleanQueue()` (key `clean-2030`), `guardOf()`, `cleanPlan()`, `cleanEnd()`,
  `cleanCounts()`. One move does, after a DbCopies copy: (1) each open "Guard rail: #N past its … time" ticket Consolidated into
  #N (through #N's consolidations; a guard's guard to its ticket), retired as History when #N is closed or gone; (2) each open
  Unstick / privacy-check ticket by `backlogPlan`, its root resolved the same way; (3) while `releases/proving-set.json` lists
  none, every ticket under the proving set's review (or with it waiting) back from review. Exempt tickets kept. Resumable
  (200 s per move). Counts before/after recorded on #2030. Undo: `queue.py undo-review 2030 clean-2030`.
- `app/lib/GaugeTasks.php` (+4): fromGit's `{"clean_queue": 2030}` move; a PM task call is refused.
- docs: `queue.py clean 2030`; test `tools/queue-review-tests/queue_clean_2030_db.php` (31/31 on MariaDB).

## The clean ran in full (move 13513, ~15:28 UTC)

Jason's ruling, relayed by the CEO: ~15:22 UTC "if the queue cleanup on staging will help the rebuilt PM with having less noise
you can release it live"; ~15:25 UTC "remove the proving set so it doesn't gate our work any more" (move 13512). Earlier the
CEO had held the move (the ~791 proving holds); that hold was replaced by this ruling, so no skip-lift option was built.

Result (build-requests.json): open 1058 (15:27:34 UTC) → 391 (15:33:51 UTC). None 'Paused for Proving set'; no old guard
rails; 42 Unstick and 7 privacy-check tickets kept by exempt() (Building, in the draft loop or a release in flight), as #618 and
#1126 keep them. Two new guard rails (#2036, #2037, "past its Confirm time") were born at 15:30: the cause is #2031's. Recorded
on #2030 (move 13635). Undo: `queue.py undo-review 2030 clean-2030`; the tables' copy is 'queue-review-clean-2030'.

## What the system learned

- A pause message can arrive after a zip is merged: the inbox takes a release within a minute and publishes it once its checks
  pass, so "send nothing" after a merge means withdraw on the Releases page; say the state plainly instead of assuming it.
- The zip check blocks on another session's claims that name a release not yet sent (#2031's one-ticket-per-cause-2031); the
  order is the CEO's to name, and the other session releases its claims; never `--allow-pending` a zip that doesn't exist.
- send.py's e2e chain test needs DB_HOST/DB_DATABASE/DB_USERNAME/DB_PASSWORD set (a local MariaDB in a session); it fails the
  same 8 checks on the live code (flow r2 stall, flow r3 console reading).
- A rebase conflict in deliveries/README.md is fixed by regenerating it (`deliveries.write_readme()`), not by hand.
