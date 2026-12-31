# Hand-off: sm-liveread-artifact (support move 1236), round 3

**Where it stands.** PR #3091 (`claude/liveread-artifact`, stacked on #3086 `claude/liveread-words`) now seals every workflow artifact
that holds live data. Round 2 (No-go moves 1239/1240) is answered:

| Upload | Now | Its reader |
|---|---|---|
| pm-run: batches, groups, plans, verdicts-*, review | `sealed-upload` | `sealed-download` (name or pattern, merged) in triage, triage-batch, review, apply, deliver, plan |
| pm-run: pm-deliver-* (a call's execution_file) | `sealed-upload` | none (kept a day) |
| beforeafter: ba-before-*, ba-after-* | `sealed-upload` | `sealed-download` with run-id (the after phase) |
| site-checks: screenshots; search-probe: layout-shots | `sealed-upload` | none |
| release-send: handover, sent | allowlisted with reasons | plain download |

- `.github/actions/sealed-upload` now tars files relative to their least common folder, as upload-artifact lays them, so
  `.github/actions/sealed-download` gives a job the same tree a plain download did (sealed.py's basename read is unchanged).
- release-send stays plain on purpose: its ho/ is the public PR's zip and public lines (#2397), and its send job runs a PR's tests
  with no secret: sealing there would hand `LIVE_READ_KEY` to unreviewed code.
- `tools/liveread-artifact-tests/test_every_upload_sealed.py` fails on any unsealed, unlisted upload-artifact in `.github/`.

**Fail closed, intended:** without `LIVE_READ_KEY`, nothing is uploaded and every `sealed-download` fails, so pm-run's chained jobs
(triage, review, apply, deliver, plan) and beforeafter's after phase stop until the secret is set.

**Needed from a person:** the `LIVE_READ_KEY` repository secret
(https://github.com/degraffics/traversence/settings/secrets/actions) before #3091 merges.

## What the system learned
- The repository is public: every log and every artifact of every workflow is readable by anyone signed in to GitHub. A live read is
  safe only as CHECK lines in a log and as a sealed artifact; the artifact rule is now a test over all of `.github/`.
- Sealing needs the key in the job: never seal in a job that runs unreviewed code (release-send's send job); keep such a job's output
  public by construction instead, and say why on the allowlist.
- A cloud container's shallow clone can't `git rebase` onto main: rebuild the branch from `origin/main` and cherry-pick instead.
