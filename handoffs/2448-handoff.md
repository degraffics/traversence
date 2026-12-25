# #2448: release-send no longer refuses its own rebuild (2026-12-25)

**State:** at Verifying; verifier: Release & QA (the PM's ruling). In `main`: [PR #2911](https://github.com/degraffics/traversence/pull/2911), merge a1b3d32fa1, head 2090302b606b6c775ca846de451bf42142cacbd8. Gates: Planning 21878, design notpage 21879, build 21933, Tier 4 21938. Result: move 21941. Tools only, no site release.

## Cause
Run 51739584130's land job pushed PR #2899's outputs (0ccb8a05b4de), then `land.py`'s rebuild of them (d3fd8513043e). GitHub's API still gave the first head, so `land()` took its own push for someone else's and refused it. `cmd_next` then skipped that head until a new push. No PM task call ran: "PM task call" is only the commit author `land.py` uses.

## What it does now
- `land()` checks a head that isn't the verified one against git's branch tip. If the tip is the verified sha, it reads again, or asks for the merge again at that sha, for up to 120 seconds. It merges only the verified sha.
- A merge refused only for a coded passing reason (`land.py` `PASSING`: `stale-head`, `main-moving`) gets one retry per zip sha256, with no push, at least 60 seconds later. The retry is recorded before it is sent.
- However that retry ends, the head it leaves waits for a new commit on the branch, and the ticket asks the session manager once. `own_head()` knows such a head by its commit subject, so an amend or rebase that keeps the subject also waits.

## Open
- **What closes the ticket:** the next real handover that needs a rebuild merges with no push. In its land job's log, look for a rebuild followed by "is in main". Real GitHub lag has been seen only in tests.
- #2899 merged at 07:11:52 UTC, before this fix, after a handoffs-only push by #2415's session. It is not evidence for the fix.
- Ticketed separately by the PM: `land_branch`'s same lag, and the session hook refusing any command that names `land.py`.
- Way back: revert PR #2911.

## What the system learned
- GitHub's API can give a PR's old head, and that head's `mergeable`, for seconds after a push. git's branch tip decides who moved it.
- A commit's author names the code that wrote it, not the workflow that ran. Read the run's log before naming a cause.
- `releases/queue-moves.json` is trimmed, so a "once only" rule read from it renews itself. Read it from git history (`moves_history`), and record the try before making it.
- A fake GitHub that merges any sha proves nothing about a pinned merge: `FakeGH.merge` now refuses a sha that isn't the tip.
