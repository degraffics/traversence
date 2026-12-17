# #2067 r5 and r5b: the verifier's own live read; the two-pool rule (hand-off, 2026-12-17)

Builder session_01CXLi5k1tvwR9CUAHK2GkyM, for the blueprint's stage A (decisions/0183's note of 2026-12-17; Jason: "yes, send it
with that order"). Both items are this repo's workflows and tools only: no site file, so no zip and no claim. They are live when
they are in `main`, because the workflows run from `main`. PR #2554 (d041503) is in main.

## r5: the verifier starts its own live read

- `tools/pm-task/verifier_read.py`: `reads()` works out what a verify needs from donewhen.py's pages and the Done when's words:
  - `verify` with the pages, when it names any page;
  - `report` when it names the Report;
  - `expected` when it names expected times or the late count.

  `one()` does each read:
  1. dispatches `live-read.yml` with the job's token, passing `read`, `call`, `order_id` and the pages as the `dw` JSON;
  2. finds the run by its name, `Live read <read> <call>`;
  3. waits up to 12 minutes, polling at 10 to 30 s;
  4. downloads the `live-read` artifact through REST into `live-read/verifier/<read>/`;
  5. judges it.

  The verdicts: **pass** means every page was read and every quoted word is on it, or the Report or the expected summary was read.
  **fail** means a page was read but its quoted words are missing. **unread** means a page wasn't read, the run wasn't found,
  wasn't finished or failed, or the dispatch was refused.

  It writes `live-read/verifier.json` and records `Live read for the verify (#2067 r5): <result> · verify call <c> · <read>: <status>,
  <line> (run: <link>) …` on the ticket (decision, role verifier). The words never start with "Verify:", so
  `DecidingPm::verifyVerdict` never reads them as the verdict.
- `pm-task.yml`:
  - **Dispatch** (step `vread`, verify only): runs after "The pages its Done when names" and before the job's own read.
  - **Pages read once**: when the dispatched read got the pages, the job's own read skips them (`DW_PAGES: none.json`). The pages are
    then copied into `live-read/` where the prompts already point, so the site is read once. When the dispatched read is unread, the
    job reads the pages as before (r2j) as the fallback.
  - **Prompts**: both verifier prompts name `live-read/verifier.json` and ask the verifier to cite the run's link.
- `live-read.yml`:
  - inputs `call` and `dw`, passed through env and never pasted into the script;
  - `run-name: Live read <read> <call>`;
  - a concurrency group per call, so two verifies never cancel each other's pending read (GitHub keeps only one pending run per
    group). Runs started by hand are still one at a time in `live-read`.
- Proven live: live-read run 50130909413, "Live read verify 2067-r5proof1", ended in success with the `dw` input (artifact 8 MB).
  **The full chain is proven live**: verify call 2102-261217185522 (pm-task run 50131815641, 18:55 UTC) dispatched live-read run
  50131980332, read its artifact, and recorded on #2102 at 18:59: "Live read for the verify (#2067 r5): pass · … verify: pass,
  1 page(s) read at 1280 and 390 (run: https://github.com/degraffics/traversence/actions/runs/50131980332)" (commit 322dab9).
  The job's own read then skipped the pages, and the copy step put them where the verifier looks.

## r5b: the two-pool rule (decisions/0183 note 8)

- **What happened**: from 14:49 to 17:00 UTC the plan (subscription) pool was out, but the site's `UsageMeter::capacityWhy` said
  free. Every step was routed to a plan call and failed with `is_error` and an empty `modelUsage` (pm-runs 50082144872 and
  50083129794).
- `tools/pm-run/triage.py`:
  - **Detection**: `plan_out_of()` reads the pattern (error and no model used, a rejected rate-limit status, or usage-limit words).
  - **State**: `plan_out_state()` and `plan-out --commit` write `releases/plan-pool.json` on main through `checkout.commit_to_main`.
    The pool stays out until the call's `resetsAt`, or for an hour when there is none (the assumption is stated in
    `PLAN_OUT_MINUTES`). A later call that uses a model clears it at once.
  - **Routing**: `route(health, step, urgent, plan=)` lays `two_pools()` over the site's route. Only the plan-drawn routes (agent,
    session) change. `triage`, `plan`, `scope` and `analysis` go to `batch`; anything else, such as build, goes to `wait`. Code,
    api and batch routes are never touched.
  - **CLI**: `--plan-state` on `route` and `routes`.
- `pm-run.yml`:
  - **Routes**: the capacity, build and plan routes read `releases/plan-pool.json`.
  - **Triage lane**: while the pool is out, the triage lane takes the Batch lane without being asked.
  - **Triage job**: the claude step has `continue-on-error`, and a `pool` step follows it. When the pool is out, it records "route:
    batch, because …" on #2035, asks pm-run again with mode triage and lane batch, and skips the verdict check. Any other failure
    still fails the check.
  - **Review job**: when the pool is out, it records a wait instead of a failure (the spot-check needs git grep). `apply` then
    doesn't run (`needs.review.outputs.waits != '1'`), so nothing is applied unreviewed.
  - **Plan job**: when the pool is out, it records `PM plan (#2035): route: batch, because …` on each ticket, which the site's
    scope call takes by the Batch API (`DecidingPm::plans`).

## Tests

- `tools/pm-task/test_verifier_read_2067.py`: 6/6. It uses a fake GitHub: a dispatch makes a run named for its call, with an
  unrelated run started by hand beside it. The tests cover pass, missing words, unread, no artifact, a failed run, a refused
  dispatch, and the workflow wiring.
- `tools/pm-run/test_two_pools_2067.py`: 5/5. They cover the 14:49 pattern, triage and plan to batch, build waiting, verify
  staying code, expiry and clearing, the CLI's `route=batch`, and the pm-run wiring.
- `tools/pm-run` and `tools/pm-task` together: 172 passed.

## Not done here, and open

- **Out of scope**: the Plan-gate terms lock, the plan-slot gap and the Confirmation-return gap belong to the second builder.
- **The site still doesn't learn the plan pool**: `UsageMeter::capacityWhy` stays blind to a pm-run's empty `modelUsage`, so
  pm-task calls (verify, approve) still start and fail when the pool is out. Suggest a change to decisions/0183 note 8: the site
  reads `releases/plan-pool.json` (a code-side signal) in `capacityWhy`, so its own routes and task calls follow the same state.
  That is a site release (`UsageMeter.php`), for a later ticket.
- **No Batch route for the review**: the executives' spot-check needs tools, so it waits.
- **No FAQ entry (R16)**: nothing a visitor sees changed; the machinery's FAQ (0120) is a site file.

## What the system learned

- A check that a session can run but an agent can't isn't a check the system has. The verifier's session had no way to start a
  read (403 on dispatch inside the action), so every Done when that needed more than the job's page read became "unread" and waited
  for a session. The job holds the token, so the job does the read and hands the verifier the evidence with its link.
- GitHub keeps one pending run per concurrency group. A shared `live-read` group would let a second verify's read cancel the
  first's while it waits, so each verify's read runs in its own group.
- The pool a call draws on has to be read where the call is made. The site's meter said free while the subscription was out, and
  the only true signal was the call's own result: an error with no model used. That signal now sets the state every route reads,
  and a later call that uses a model clears it, so the state is driven by events, not guessed.
- A named local in a long `main()` (`plan`) shadowed a module function. The existing test suite caught it at once, which is why the
  whole folder's tests run, not only the new file.
