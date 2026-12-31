# Hand-off: sm-liveread-artifact (support move 1236), round 2

**Where it stands.** PR #3091 (`claude/liveread-artifact`, stacked on #3086 `claude/liveread-words`) seals live-read.yml's and
pm-task.yml's artifacts with `.github/actions/sealed-upload` (tar, then `openssl enc -aes-256-cbc -pbkdf2 -iter 200000` to the
`LIVE_READ_KEY` secret; nothing is uploaded without the key). `tools/page-audit/sealed.py` opens them; `verifier_read.py` opens and
deletes the artifact once read. Release & QA (move 1239) and the Guard (move 1240) found the sealing sound but gave a No-go: other
workflows still upload live data unsealed. The builder handed off at a handoff point (context), with nothing half-done on the branch.

**What's left (the No-go's list, checked with `git grep upload-artifact`):**

| Upload | Its consumer (download-artifact) | Note |
|---|---|---|
| `pm-run.yml:233, 239, 245` (batches, groups, plans) | `pm-run.yml:289, 355, 406, 410, 476, 480, 485, 557` | consumers in later jobs need an unseal step after download |
| `pm-run.yml:331, 379, 451` (verdicts, review…) | as above | from the live queue |
| `pm-run.yml:697` (a call's execution_file) | `pm-run.yml:734`? check | a Claude transcript: live data |
| `beforeafter.yml:110` (ba-before: ba-*.json, ba-shots) | `beforeafter.yml:128-131` (found by name through the API, then download-artifact) | signed in |
| `beforeafter.yml:191` (after) | none found | signed in |
| `site-checks.yml:162` (screenshots, looks) | check | admin pages? |
| `search-probe.yml:72` | check | public search: maybe allowlist with a reason |
| `release-send.yml:83, 111` | `release-send.yml:99, 132, 134` | release zips and handover facts: likely an allowlist with a reason (code that goes to the public repo anyway), check it |

**The plan.**
1. A companion action `.github/actions/sealed-download` (download-artifact, then `python3 tools/page-audit/sealed.py <file> <dir>`
   with `LIVE_READ_KEY`), so each consumer swaps one step. Keep the extracted paths the same as the plain artifact's (sealed.py today
   flattens to basenames: add a mode that keeps relative paths for these, since pm-run's consumers expect folders).
2. Every upload through `sealed-upload` with `key: ${{ secrets.LIVE_READ_KEY }}`, or on an allowlist in the test, each entry with its
   written reason that it holds no private data.
3. A test (`tools/liveread-artifact-tests/`) that walks every `.github/workflows/*.yml` and `.github/actions/*/action.yml` and FAILS on
   any `actions/upload-artifact` step that isn't inside `sealed-upload` and isn't allowlisted.
4. The same rule as today: no key, nothing uploaded. That means pm-run's chained jobs fail closed until `LIVE_READ_KEY` is set: say so
   in the PR, since that's a stop for pm-run, not just for the verifier.

**Needed from a person:** the `LIVE_READ_KEY` repository secret
(https://github.com/degraffics/traversence/settings/secrets/actions) before #3091 merges.

## What the system learned
- The repository is public: every log and every artifact of every workflow is readable by anyone signed in to GitHub. A live read is
  safe only as CHECK lines (counts, PASS/FAIL) in a log and as a sealed artifact; a test should scan for both (the log rule is
  `tools/liveread-words-tests/`; the artifact rule is the scan in step 3).
- Fixing only the one place you were pointed at leaves the rest: start a privacy fix with `git grep` over every workflow.
- A cloud container's shallow clone can't `git rebase` onto main (it tries to replay the whole history): rebuild the branch from
  `origin/main` and cherry-pick instead.
