# #1136 release 12: the failed calls after r11, fixed at their causes (2026-12-12)

Built from the live copy (Sync 2026-12-12 05:16 UTC, `4d8ebec`, r11b live as release #555), sent as `chain-r12-1136.zip` (`build/`).

## Each failed call and its fix
- #370 (370-261212044503) and #372 (372-261212044504): the live release was already right; the verify failed on parts it couldn't see,
  and the rework brief had no way to answer with evidence. `TaskCall` (site): the rework brief gives the evidence path (a test under
  tools/ on `pm-task-<call>`, no zip, `RESULT: pass — evidence`); `verifyRework` keeps the rework's words on every apply while the ticket
  stays at Building; `landed` takes the landed test as the live release's evidence (release named again, back to Confirmation, a verify
  call whose brief runs it: `evidenceOf`).
- #367 (367-261212044505): main's list still said Confirmation after the site moved it to Building. `ticket.py` (`site_apply`): the
  site's own apply call on that ticket (pm-task.yml's KIND/TICKET) is never refused by a lagging list.
- #222 (222-261212044305): the withdrawn #546 zip's delivery record still said pending, and the previous call's claims held the files.
  `zipcheck.py`: a zip its release record says was withdrawn is not in flight; calls on the same ticket never block each other.
- #13 (13-261212045502): the mirror edited in place. `send.py` (`mirror_in_place`) puts the zip's files back from the mirror's commit
  before the checks; the brief says never to edit the mirror (copy to build/).
- e2e: new step 'chain r12' (PHP cases + `tools/page-audit/test_r12_sends.py`). Live 21/22, build 22/22.

## What the system learned
- A verify's "not shown" is an evidence gap, not a code gap: the answer is a check landed on main, not a rebuild. Suggest a change to
  decisions/0182: a verify's evidence gap is answered by a test on main, and the next verify runs it.
- A once-only rework start (reworkOf) loses the rework's words for the next call: what a ticket is being reworked for stays with it
  until it leaves Building.
- Anything read from main's export lags the site's own move by minutes: a call the site itself started is its own evidence.

## r12b (tools only, 05:30 UTC): two refusals seen while r12 was on staging
- #708 (708-261212051504): send.py's pipeline gate refused it for chain r11 checks that failed on the live copy alone (r11b not live
  yet). The chain test on main runs ahead of the site, so `pipeline_check` now runs it on the live copy too and refuses only checks
  the zip adds.
- #698 (698-261212051503): blocked by `release-972-v12-roster`, a delivery record on `claude/972-v12-roster`, pushed 14 hours before and
  never opened as a PR. zipcheck counts a branch as in flight for 6 hours, not 2 days.
