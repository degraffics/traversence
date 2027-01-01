# sm-batch-no-place (support #574), release #968: hand-off

Builder session_01CXLi5gh6WFSgaQ4AFzxAwu, 2027-01-01. It handed off at the point where its release was live, past 170k context.

## Done
- **Ruling carried out:** the CTO's ruling (support move 3548; ticket move 3550).
  - `SupportRun::inFlight` counts a build job (`rel-st…` call) only while it is Queued on its call, meaning it is claimed and not yet confirmed by Batch's create response with a batch id.
  - A confirmed (Running) build job holds no place at any age.
  - The new `lostSends`, run by `lostBuilds`, settles a call left Queued past `BUILD_PLACE_MIN` (90 minutes) by the ledger: sent or done goes on Running at Batch, and anything else goes to `buildFailed`.
  - FAQ 0115 is updated.
- **Shipped:** handover PR #3168 (zip sha256 9d5733c8…) merged at 16:10 UTC and is live as release #968. It is byte-checked: on the mirror at Sync 16:12 (d92b391), SupportRun.php is b065f995.
- **Tests:** `tools/support-step5-tests/build_place.php` was rewritten and passes 23 of 23. `task_states.php`'s code check now counts four places where a task is set Running on Batch's acceptance.
- **Numbers, places held by Batch waits:**

  | When | Places held | Build jobs at Batch | Move |
  |---|---|---|---|
  | Before, 15:25–15:28 UTC | 2, 2 and 1 | — | 3777 |
  | After, 16:18–16:21 UTC | 0, 0 and 0 | 3 to 5 | 3923 |

## Open
- **Docs PR #3172 (the 0184 §5 note):** it touches the guard rails, so release-send won't merge it. Under R19 the session manager merges it after an independent Release & QA review.

## What the system learned
- **A claim outlives its live release.** The claim carried no `--release`, so `checkout.py release-live` never freed the claims of an archived builder whose release was live and byte-checked (#572's claims on `inFlight` and FAQ 0115). The session manager had to release them by hand. Suggest a change to `checkout.py release_live`: also free a claim whose why names a ticket (`#N · `) whose release the delivery log shows live.
- **A test can make a real API call.** A test that sets `ANTHROPIC_API_KEY` and adds a build task reaches `sendBuildJob` inside `addTask` before `BatchRun::$fake` is set, so a real, refused call can leave the test. `build_place.php` now sets the fake first and the key only while a case sends. The same pattern is worth checking in other tests that set the key.
- **Some tests flake on the clock.** `build_job_finish` case 9 and `build_job_retry` cases 4 and 6 flake on both trees: a `rel-st…` call id gets masked as a card number, depending on the clock's digits. They need their own small ticket.
- **Nothing settled an unconfirmed build call.** A build call left Queued on its call had no sweep before `lostSends`: `lostCalls` reads only `st-` calls, and `lostBuilds` only Running ones.
