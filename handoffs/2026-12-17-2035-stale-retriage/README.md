# #2035: stale re-triage, the Batch lane for triage, the daily burn-down (Builder, 2026-12-17)

Order: the CEO, on Jason's direction of 2026-12-17 ~12:20 UTC (#2035, move 16154: "no ticket sits unattended", the 339 open to zero).
Tools only: `tools/pm-run/triage.py`, `.github/workflows/pm-run.yml`, `tools/pm-run/test_stale_2035.py`.

## (1) Why the two first runs' verdicts were "never applied"

They were applied. pm-run 49838208633 sent `apply_review` as move 13809 and 49841708566 as move 13817 (commits a9d4702ee8 and
d759d44ed6 of `releases/queue-moves.json`). The file now keeps moves from 14930 on, so a search of it finds neither. The site ran
both applies: for the second run, 22 consolidated, 5 done, 12 retired, 281 kept and 334 verdicts recorded
(`handoffs/2026-12-16-wq2035-build/README.md`, line 19). The rest stayed open because `QueueReview::apply` keeps any ticket
`QueueReview::exempt()` names: a release in flight (Implementation or Confirmation), Critical, a Resolution waiting for Jason, or the
live draft loop. Those tickets got only the "PM triage (#2035): Close: …" note. `triage.py batches --done` then skipped every triaged
ticket for good, so nothing took them again.

## (2) Built

- `triage.py stale()` / `stale_ids()`: a triaged open ticket is stale when its newest verdict (the History line "PM triage (#2035): …")
  is older than `--stale-hours` and its History has no line after it (beyond the apply's own 15 minutes). `batches --stale-hours N` takes
  those again, each marked `retriage` with why. The brief tells the PM to decide again from what is true now. It also says that a close
  or merge on a ticket the apply keeps (in flight, Critical, Resolution waiting) is not carried out, so such a ticket gets do or tier5.
- The Batch lane for triage (`lane: batch`): `triage.py batch-jobs` makes one job per batch on #2035 (the words, the open queue's
  index and the decisions' names in the prompt; no tools). `batch.py submit --max-usd` sends them, the run polls with backoff,
  `fetch` gets the answers, and `triage.py batch-verdicts` checks them the same way as the session's (`problems()`). The executives'
  spot-check stays a session call with git grep, and the apply is unchanged (one key, one Undo). The lane step records
  "route: batch|session, because …" on #2035. It falls back to session calls when `BATCH_API_KEY` isn't an Actions secret, or when
  batch.py refuses #2035's stage (work only at Planning, Building or Implementation: `tools/page-audit/ticket.py`).
- `triage.py burndown` and the daily schedule (05:17 UTC). One record on #2035 gives: open now; what left since the last burn-down,
  split into merged, closed and done by a triage apply (the apply plans on main), with the rest counted as verified Done by delivery;
  Jason's own requests (asked_by or created_by) open and finished; the open tickets by latest verdict; and how many are stale. The state
  is kept in `research/ai-results/2035-triage/burndown.json`. `mode: burndown` runs it alone, and it needs no Claude capacity.

## What the system learned

- An apply that "ran" isn't a verdict carried out. The site's exemptions silently keep tickets open, and a skip list built from
  "has a verdict" leaves them unattended for good. A skip has to expire: verdict age plus "has anything moved since".
- `releases/queue-moves.json` is a window, not the record. To check whether a move was sent, use the file's commits
  (`gh api repos/…/commits?path=releases/queue-moves.json&since=…`) or the run's log, never a search of today's file.
- batch.py refuses a ticket at Confirmation. A standing PM ticket that the daily Batch lane books to (#2035) has to stay at Planning,
  Building or Implementation. Otherwise the lane falls back to session calls and records why.

## The run of 2026-12-17 (pm-run 50053521885) and r2

- Burn-down before (move 16219): 338 open. By latest verdict: 267 do, 39 close, 17 merge, 14 tier5, 1 none. Jason's own requests: 9 open.
- The History rule alone found 44 stale tickets. Most kept-open close and merge tickets have site lines after their verdict. r2 adds that
  a ticket still open whose latest verdict closes it (close, merge or done) is stale once that verdict is older than `--stale-hours`,
  whatever moved since.
- triage-batch failed: the Actions secret `BATCH_API_KEY` isn't scoped to a workspace, and the Batch API answered 400 ("must include
  the anthropic-workspace-id header"). The session's own key is scoped and answers 200. r2 gives batch.py a `BATCH_WORKSPACE_ID` header
  and has the lane step test the key first (`GET /v1/messages/batches`), falling back to session calls with the HTTP code in its reason.
  To have the Batch lane in Actions, someone with the repository's settings sets `BATCH_WORKSPACE_ID` (or a workspace-scoped key):
  https://github.com/degraffics/traversence/settings/secrets/actions
- `tools/batch/test_batch_records.py` fails on main before this change (`queue.commit` is gone); it is not touched here.

## Outcome (pm-run 50055751623, burn-down 50057371185)

- Re-triage: 93 tickets (92 stale), on the session lane because the Batch key was refused. Verdicts: 46 do, 39 close, 7 merge, 1 done.
  The spot-check agreed with 12 of 12. Applied as `triage-2035-50055751623` (Undo: `queue.py undo-review 2035 triage-2035-50055751623`). Cost $1.15.
- Before (12:34 UTC): 338 open; 267 do, 39 close, 17 merge, 14 tier5. After (12:53 UTC): 330 open; 8 left (2 closed, 1 done by triage,
  5 verified Done by delivery); 280 do, 37 close, 7 merge, 6 tier5. Jason's own requests: 9 open.
- Open: the site kept 37 close verdicts open again. Their reasons are guard-rail or Unstick tickets, which `exemptRow` most likely keeps
  as Critical. This is a site question, not a tools fix. Suggest a change to `QueueReview::apply`: a close the executives spot-checked
  carries out on a Critical ticket (Critical exempts a pause, not a reviewed close). Until then the closing-verdict rule takes them again
  each day.
- #2035 is at Building (move 16195) so batch.py can book the daily Batch lane to it.
