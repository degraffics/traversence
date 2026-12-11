# #1136 release 4: a planned ticket gets its next call (2026-12-11)

Built from the live copy (Sync 2026-12-11 20:30 UTC, `5074743`); sent as `dispatch-next-1136-r4.zip`. `build/` holds `release.json`,
`TaskCall.php` and `DraftCheck.php`; the proof is `tools/pipeline-repairs-tests/brief-apply.php` (24 checks; the untouched live copy fails it).

## The cause

- **No apply without a batch answer.** `TaskCall::decide` refused every apply with no fetched batch answer, and `stallKind` found no call
  for a Building ticket without one. A ticket whose plan names its files and carries a build brief (#51, #222, #224, #237, #698, #708, #13)
  was offered by the drain every hour (`build-requests.json` shows `offered_utc` 20:25–20:45) and nothing started, silently: `offer()` kept
  no reason.
- **workers/ had no path.** #10's fix is `workers/crawler/crawler.py`; the tools-only path (S14) took `tools/` and `.github/` only, so
  `queue.py plan` refused its scope and its collect step asked three times (help request "question rounds").
- **A refusal stood for the verify for good.** `verifyCalledSince` counted "Verify call not started" as the Confirmation's verify call, so
  #367's refusal of 2026-12-10 (a failed call's help request open) meant no verify was ever tried again.
- **Also seen:** `pm-task.yml` was disabled from about 20:05 to 21:08 UTC (its `updated_at` 21:08, not 20:33). The site's dispatches in that
  window got 204 and no run: calls on #47, #218, #614, #1166, #1167, #1170 are recorded as called and come back as lost calls (one retry).
  #1166, #1167, #1170, #218 and #614 are outside the proving set: the session manager checks why they were called.

## What changed

- `TaskCall::briefApply` / `briefState`: no answer, a brief and named files, no draft out → the apply starts, built from the brief
  (`BRIEF_BUILD`; the brief's text in the call); one per "Plan set", a failed or lost call retried once.
- `onReady` says "Apply call not started: …" on the ticket once a day.
- `DraftCheck::TOOLING` += `workers/` (and `queue.py`, `land.py`, `apply_draft.py` on main).
- `verifyCalledSince`: a refusal line stands for an hour only.

## Queue moves after Live

- #10: `plan --scope workers/crawler/crawler.py, workers/crawler/tests/…`, then "Escalation done" for its question-rounds help request.
- #47: "Escalation done" for its draft-check escalation once its lost collect call is cleared.
- #367: `adr 367 0165` (StagingSync is 0165's staging machinery), then "Escalation done" for its failed call's help request: its verify starts.

## What the system learned

- A gate that needs an input nothing asks for (a batch answer for a planned ticket) is a silent stall; every refusal on an hourly path must
  be said on the ticket.
- A "not started" line must never stand for the thing it says didn't happen, beyond the cadence it was said in.
- A disabled workflow still answers repository_dispatch with 204: the site can't tell a call that never ran from one that did until the
  lost-call sweep. Measure: a "Called a task session" with no run in 10 minutes.
