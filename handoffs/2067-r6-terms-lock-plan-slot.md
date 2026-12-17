# #2067 r6: terms locked at the Plan gate, the plan slot, the Confirmation return, the plan pool on the site (hand-off, 2026-12-17)

Builder session_01CXLi5hv68DDaGbRKDsFjF6, for the blueprint's stage A (decisions/0183's note of 2026-12-17; Jason: "yes, send it
with that order"). Built on Sync 19:08 UTC (51ce90b). PR #2559 (26003799a) is in main. Start move 17768; decisions 17793 and the
"Suggest a change to 0183 note 8" record on #2067; release named on #2067 (move 17861).

## Release `wq2067-r6.zip` (site): release #714, Live 19:34:52 UTC, Sync 19:37 UTC (6ce7e60), all 7 files byte-match

The before-and-after check passed: 57 views, and nothing this release caused got worse.

Files: `app/lib/GaugeTasks.php`, `DecidingPm.php`, `Releases.php`, `QueueReview.php`, `UsageMeter.php`, `website/api/queue-pull.php`,
and FAQ `140-how-the-site-works/0180-can-a-fix-s-goal-change-once-the-work-has-started.md`.

1. **Terms locked at the Plan gate.** This was already set, not new: decisions/0183 §2's Plan exit says "The terms lock at exit: a
   change after it is a recorded change by the ticket's owner (§1.4)". `GaugeTasks::termsLock` and `termsRewritten` apply it in
   `fromGit` before any part of a move applies.
   - At Building, Implementation or Confirmation, a move that rewrites a written goal, Done when or scope is refused, with the reason
     and the way to change it.
   - A move with `terms_why` (`queue.py goal|done-when|plan … --why "…"`) applies, and records "Terms changed after the Plan gate
     (#2067 r6; decisions/0183 §2): … Why: …" on the ticket as its new plan.
   - Filling an empty field is not a rewrite, and Planning is unchanged.
   - The case: pm-run 50129027963 rewrote #2067's Done when at Building (move 17660).
2. **The Confirmation-return gap (move 17500). Cause found:** #215, #274 and #1121 were **Audit** tickets (a stopped release that named
   no ticket). A counted "already done" plan made `DecidingPm::alreadyDone` set them to the Work stage Confirmation. No Audit ticket
   has that stage, so `move()`, goal, Done when and open-work all refused them (move 17370 "didn't take" for this reason). triage.py's
   Audit check came before its Confirmation check, so every run planned them again. The fixes:
   - `alreadyDone` on an Audit ticket opens its Work ticket with its terms (`GaugeTasks::auditToWork`) and makes the claim there. The
     claim goes to Confirmation and is verified, and the Audit ticket waits at Confirmed (it closes when its Work ticket is Done).
   - `advance` heals any Audit ticket already at a Work stage on its next read. #2052 is the one open today.
   - A Work ticket at Confirmation whose new release the before-and-after check stopped returns to Planning by itself
     (`GaugeTasks::onReleaseStopped`, from the stopped path in Releases).
   - `--replaces` consolidates a ticket that has nothing in flight (`QueueReview::stoppedFlight`): an Audit ticket at a Work stage, a
     withdrawn release, or no release named and no call working it.
3. **The plan pool on the site** (Suggest a change to 0183 note 8, recorded before building):
   - `queue-pull.php` reads `releases/plan-pool.json` on each pull (`UsageMeter::readPlanPool`), and `queue-ping.yml` now pings on a
     push of that file.
   - While the pool is out, `capacityWhy` says "paused: Claude usage of the plan pool is out …". New plan-drawn task calls go Delayed,
     and scope and approve take the Batch lane (`batchLane`).
   - When the file says the pool answers again, the Delayed calls start at once.
   - An unread file never clears the state.

## In main (tools, live when merged)

- **The plan slot (move 17277)**:
  - `lock.py spare_next` gives each plan file the run takes a `next` list: up to 2 more candidates that no other run's lock holds.
  - `triage.py plan-take` drops tickets that were taken since the read. When none of its own are left, it takes the first `next` group
    that still has a free ticket, checking main's moves and `pm-locks.json`.
  - `pm-run.yml`'s plan job records "takes its next candidate".
- **The plan step skips Confirmation**: `do_groups` checks `at_confirmation` before the Audit check. It also fixes an
  operator-precedence slip: a take since the read used to hold only at Confirmation, and now it holds at every stage.
- `queue.py --why` carries `terms_why`.

## Tests

- `tools/deciding-pm-tests/r6_2067_db.php`: 25/25 on the build and 18 fail on the live copy. It covers every item, including the
  13:26-style rewrite, the #215 and #1121 patterns, and the 14:49 pool pattern.
- `tools/pm-run/test_plan_slot_2067.py`: 10/10, and all 10 fail on main before r6.
- tools/pm-run: 90 passed. tools/pm-task: 92 passed. Every tools/page-audit test file passes.
- The deciding-pm, queue, queue-dispatch, queue-review, task-call, release, pipeline-repairs, ticket-guard, batch and control-board
  PHP sweeps give the same results on live and on the build, apart from r6 itself. Those sweeps ran on throwaway copies.
- The e2e chain gives 33/36 on both.

## Still to see on live

- The first time a PM run's own plan group was taken since its read: "takes its next candidate" on #2035.
- #2052 (an Audit ticket at Confirmation) gets "Its Work ticket opened (#2067 r6)" on its next read.
- The next plan-pool out: "Plan pool out (#2067 r6)" in a queue pull, and Delayed task calls in place of failed ones.

## What the system learned

- The symptom "a stage move back didn't take" was a type error, not a move error. Two writers could put a ticket where no path out of
  it existed: `alreadyDone` wrote a stage directly instead of going through `move()`'s per-type check, and the reader ordered "is it an
  Audit ticket" before "where is it". A state the type doesn't allow is now healed on read, and it can no longer be written.
- A Python conditional chain `A or B if c else D` binds as `(A or B) if c else D`. The take check sat inside the Confirmation branch,
  so the read honoured takes only there. A whole-folder test run didn't show it. A test that names the case does.
- The repo's own PHP tests read `app/scripts/` as well as `app/lib/`. A sparse mirror with only `lib` made send.py's PRE-STAGE refuse
  the release on a test that passes on live (r2e_b). A builder's mirror needs all of `sync-app/` before sending.
- A one-slot handoff (the read picks one group, and the job later finds it taken) wastes the slot unless the reader also hands over
  what comes next. The fallback is checked against the same takes and locks as the first choice.
