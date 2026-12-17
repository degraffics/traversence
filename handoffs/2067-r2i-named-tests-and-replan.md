# #2067 r2i: a named test must be in the commit; twice withdrawn goes to the PM (hand-off, 2026-12-17)

Ticket #2067 (Builder). Tools only: `tools/page-audit/donewhen.py`, `tools/page-audit/send.py`, `tools/pm-task/land.py`,
`tools/pm-run/triage.py`, `.github/workflows/pm-run.yml`.

## What changed
1. **A named test travels with its zip, or the zip doesn't land.** `donewhen.named_tests` reads the tests a release's checks
   will run, before they exist: the ticket's Done when ("<name>-test passes", or a `tools/…-tests/…` path) and release.json's
   `done_when` tests. `donewhen.test_found` matches a name to `tools/<area>-tests/<name>.*` (the name, or the name without its
   -test), or a `tools/<name>/` folder ("team-tests passes").
   - `send.py` refuses at PRE-STAGE when the working tree lacks one ("… which is not in this working tree"): nothing claimed or sent.
   - `land.py test_gate` reads release.json from the zip in the commit being landed and the ticket's Done when from main's
     `build-requests.json`, and refuses a branch (committed, or made by `commit_sent`) or a PR whose commit lacks one, naming each
     test. The refusal is the builder's result: `land.py` now writes `line=not landed on main: …` for a refused zip, which
     pm-run appends to the result, and `triage.delivery` re-takes it with "its release was refused at landing, never sent to
     staging: <why>".
2. **Two self-withdrawals in a row: the PM decides.** `WITHDRAWN` now matches any self-withdrawal (its checks failed, or its
   Done when isn't met on staging: #677 and #678's kind). `RETAKE_MAX_WITHDRAWN = 2`: one withdrawal is re-taken with its findings
   as before; the second consecutive one makes `delivery()` return `replan` and the ticket goes to the plan step
   (`do_groups` puts it in the plan groups, apart from the rest; `plan_brief` gives `replan_brief`; pm-run.yml sends a
   replan group to an agent, never the Batch scope call). The PM records `PM replan (#2067): split|rescope|close — <why>`:
   split or close keep it out of delivery; rescope starts its deliveries afresh. A replan step routed twice with no choice
   escalates once (a question), never a third route. RETAKE_MAX (3 deliveries) still holds. Cites decisions/0183 §5 (two in a
   stage trips a guard rail that pauses only the offender) and the senior CEO's steer (2026-12-17 11:41).

## Tests
- `tools/pm-task/test_land.py` 31 (4 new: a release.json test missing is refused and nothing lands; the ticket's
  "critical-lines-test passes" refused without the test and landed with it beside the zip; a PR whose commit lacks
  tree-ruling-test is refused unmerged, then merges once the test is pushed; a refused zip's `line=not landed on main: …`).
- `tools/page-audit/test_named_tests_2067.py` 4 (the pure reads, and send.py's PRE-STAGE refusal).
- `tools/pm-run/test_triage.py` 3 new (two withdrawals in a row -> replan, not consecutive -> not, split/close/rescope;
  the replan plan group and its brief, the escalation after two routes; a zip refused at landing re-taken with its why).
- `tools/pm-run/` and `tools/pm-task/` all pass (128); `tools/piece3-tests/donewhen-2067.test.mjs` passes.

## What the system learned
- A gate that runs a test should prove the test exists where the gate will look, at the earliest point that can see both the
  ticket and the commit (send, then landing), not at the staging look after a release has been built and taken.
- "Withdrawn by itself" has more than one cause; a re-take counter that matched only one ("its checks on staging failed") let
  Done-when withdrawals escape it. Counting by the state (self-withdrawn), not the wording of one cause, keeps the guard whole.
- A second withdrawal in a row is evidence the ticket, not the build, is wrong: the next step is the PM's (split, rescope,
  close), not another builder.

## Next
- The site's `DecidingPm::work()` still counts self-withdrawn deliveries against its own RETAKE_MAX 3 (mirror `app/lib`); a
  site release that reads `PM replan (#2067)` the same way would keep both sides in step (Suggest a change for #2067's next release).
