# #2423: the chain test gives the same answer every run (2026-12-25)

**State:** at Verifying, with #2405; verifier: Release & QA. In `main`: [PR #2910](https://github.com/degraffics/traversence/pull/2910), merge 5c49d5f7de, head 37d8385b4a32a3acd2391b49cc718e1741c5c82f. Gates: Planning 21859, design 21899, build 22005, Tier 4 22009. Result: move 22025. Tools only, no site release. The plan and its measurements: `2423-plan.md`.

## Cause
`e2e_chain_test.php` read the decisions list from GitHub through `DocsRepo`. With a network it got one answer, without one another, so the same zip gave different "new" failing checks.

## What it does now
- The chain test asks nothing outside the machine: a fixed copy stands in for GitHub, web requests meet a closed port, and the machine's git settings don't reach it. A check whose tool is missing is skipped by name.
- `donewhen.py chain_compare()` always runs the test with the zip and on live's copy. It refuses a check that newly fails, is missing, or is skipped only with the zip, and a zip that stops the test early (#2405). When live's run can't finish, the answer is "could not run", unless the zip's own run is clean.
- `chain_repeat_test.py` runs one broken zip three times and compares. It gets 300 seconds in the release check (`LONGER` in `donewhen.py`); every other named test keeps 120.

## Open
- **What closes both tickets:** the first real pipeline release sent after the merge names no check it didn't break. No real release has gone through the new code yet. The PM watches for it.
- **Never merge `claude/2423-measure-time`.** It only timed a test on GitHub's runners. It has no PR; deleting it was refused (403), and the PM leaves it as it is.
- #2447: seven checks fail on live's own files, so a zip that breaks one of those isn't caught.
- move 22024: a release that changes only `Database.php` skips the chain test, as before this work.
- Way back: revert PR #2910.

## What the system learned
- Run a new test the way the release check runs it (`donewhen.run_tests`): it adds the app's folder to the command, and a bare `unittest.main()` fails on that.
- Time a test on GitHub's runners, several times. The same test took 82 to 183 seconds there: their processors differ twofold.
- Chain runs can't go side by side on one database server: the site's `GET_LOCK` locks are the whole server's.
- A guard needs a case that fails when the guard is taken out. Three of the chain test's guards had none until the review tried it.
- `Database.php` throws its own words and keeps the real error as the previous one. Read `getPrevious()`.
