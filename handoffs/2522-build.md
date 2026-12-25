# #2522: a refused handover is told on its PR and caught before the push (built, 2026-12-25)

**Release:** docs-repo tooling, PR #2955 (branch `claude/2522-refusal-visible`). No site zip. Plan: `2522-plan.md` r1. Gates: start (move 22514),
ADR Go with conditions (22527), Planning Go (22529), design notpage (22530), Build No-go r1 (Release & QA, 22546: the hook read HEAD, not the pushed ref; a refusal whose comment failed was never told), fixed in r2; Build Go r2 (Release & QA, 22556, at a7f561b; its should-fix, told_again's head match untested, tightened after in the test only), Tier 4 (CTO). A1 measured (22537).

## What it does
- **On the PR:** each release-send refusal is posted on the handover PR as a comment, once per head and reason. It is posted from pick (the PR's files,
  the json, the missing start, red checks), from the door (`record_refusal`) and from land's missing gate. A comment carries `<!-- <refusal key> -->`,
  and its text is the ticket record's. The pick job now has `pull-requests: write`. If the comment fails, the run carries on and the ticket is still told.
- **Before the push:** `handover_refusals()` holds candidate()'s refusals before the door, and both the workflow and the pre-flight call it.
  `python3 tools/page-audit/release_send.py preflight` runs it on the branch: exit 1 with each refusal, and "Will wait for" lines for gates not yet Go.
  The hook (`align.py` `handover_preflight`) runs it on the refs a `git push` sends (`git -C` honoured), only those that add `releases/handover/`.
  It allows itself 8 s, then fails open, as it does on any error or a failed fetch of origin/main.
- **A placeholder note** ("YYYY-MM-DD HH:MM") is now named as one, with the fix.
- **The PR's own push:** `release-send-kick.yml` runs on `pull_request` and starts release-send.yml on main with `gh workflow run` (actions: write
  only, no checkout, no secret). The `pull_request_target` trigger is gone. Its runs had ended in startup_failure 37 of 37 times, with no job.
- Test: `tools/release-tests/release-send-refusal-test.py` (17).

## Open
- **Why pull_request_target failed at startup was never read.** The run page's error isn't reachable from a session, and `actions/permissions` is refused.
  Nothing depends on that trigger any more.
- The hook's pre-flight doesn't know the mirror's territories, so a high-risk wait shows only on GitHub. send.py's door (zipcheck, named tests) still runs
  only in the workflow; the pre-flight prints the zipcheck command.
- A refusal recorded on an earlier run whose comment never landed is told on a later run (`told_again`), but only while its record is in the queue
  file's last 6 hours.

## What the system learned
- **A refusal goes where the person acting is looking.** A record only on the ticket left two releases waiting until the session manager noticed.
  The builder watches the PR, so release-send now posts there too.
- **A check that runs late is cheaper to run early.** The rules release-send applies after the push can run locally, so the hook now refuses the push
  instead of a run refusing it 15 minutes later.
- **A trigger that has never started is not a trigger.** 37 of 37 startup_failures went unseen for days, because the schedule covered for them. Count a
  workflow's runs by event and conclusion before relying on an event.
- **A dispatch made with the workflow token starts a run; a push made with it doesn't.** A `pull_request` run that dispatches main's workflow gets the
  PR's push to it without running any PR code.
- **Name a placeholder as a placeholder.** "The note ends 'built on Sync: YYYY-MM-DD HH:MM UTC'" read as satisfied to a builder who had left exactly that.
- **Test what a hook checks against what the command names.** The first hook checked HEAD, so a docs-only push of another branch was blocked
  (Release & QA r1). A hook reads the command's own arguments.
