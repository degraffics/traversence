# #2392: the rules check quotes text that is never trimmed: hand-off

Builder: session_01CXLi5jsyRqhj3YC57oXJnR (2026-12-25). Queue move 21318. Plan: `handoffs/2392-plan.md` (r3).

## State: merged, at Verifying

PR #2901, reviewed head bd397f4eb, merge commit c8918dd56. A decision note and repo tooling only: no zip, nothing on the live site changed. The verifier is Release & QA, apart from the builder.

- `decisions/0184` §5's note of 2026-12-25 carries the two Tier IV rulings (moves 20500 and 20505 on #2276) and is the source of HANDOFF-NO-PROCEDURE and SESSION-ALIGNMENT in `releases/rules.json`.
- `rules_registry.py` refuses `releases/queue-moves.json` as a rule's source (`TRIMMED`).
- `test_session_hooks.py`: one test drops `GITHUB_ACTIONS` from the environment it gives `align.py`.

**Shown on main at c8918dd56 (move 21689):** `rules_drift.py --base origin/main` says Go, also with `queue-moves.json` emptied; `pytest tools/rules-tests` gives 102 passed, with and without `GITHUB_ACTIONS=true`.

**Way back:** revert PR #2901.

## Reviews (queue moves)

- Planning: CTO 21676, ADR manager 21677, PM Go 21679. Design: notpage 21680.
- Build: No-go first from the CTO (21683) and an open point from the ADR manager (21682), both on the red PR run. At the merged head: ADR manager 21685, CTO 21686, Release & QA gate build Go 21687.
- Tier 4: 21688, the CTO session.

## Left to other tickets

- A rule that cites `queue-moves.json` by an absolute path gets past the refusal. The Project Manager ticketed it as routine.

## Known limits, older than this work

- A quote of only spaces, only bold marks or a single letter passes the quote check, and a source's section name isn't checked (move 21687).
- `tools/corrections-tests/test_queue_corrections.py` has 7 failures, the same count on main (move 21687). Not looked into.

## What the system learned

- **A file that is trimmed is a window, not a source.** A quote from it passes on the day it is merged and fails later on everyone else's PR. A ruling made in a queue move is carried into its decision when a rule is made from it. Now enforced by `TRIMMED`.
- **A check that is always red hides the next failure.** The quote refusals stopped the run at its first step, so the tests never ran on GitHub, and a second fault sat behind them until this PR.
- **A pass in a session doesn't prove a pass on GitHub.** `GITHUB_ACTIONS` changes what `align.py` does. Run `tools/rules-tests` both ways.
- **A green check can be an accident.** Before the merge, main turned green because a review record in the queue file repeated both quotes. Emptying the file in a copy showed the difference.
- **`queue.py record --sha` takes only a zip's 64-character sha256.** A PR's 40-character head is named in the note.
- **Don't unshallow this repo in a session.** The full history had not finished after 110 seconds and left a 1 GB partial pack in `.git`. One old version of a file is quick to read through GitHub's API at its commit.
