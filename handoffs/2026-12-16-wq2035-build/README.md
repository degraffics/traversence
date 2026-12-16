# #2035: the deciding PM — the build's record and the next release's hand-off

Ticket #2035 (Jason's rulings of 2026-12-16, queue move 13497, through the CEO). Builder session_01CXLi5hwwzgdM6g2VC6LDJq.

## Release 1 (this build): Part 1, triage — sent as `deciding-pm-2035.zip`, built on Sync: 2026-12-16 15:37 UTC

Site (`app/lib`): `DecidingPm.php` (new: `flip()` on/undo of the stage dispatch's switch `pm_task_calls`, its state kept in
`control_queue_apply` as `pm-2035-N`; `note()` a quiet decision record), `GaugeTasks.php::fromGit` (the `deciding_pm` move, refused
from a task call), `QueueReview.php::apply` (a plan's `notes`: each verdict recorded once per key, counted), `app/ui/faq.md` (staff entry).
Docs repo: `.github/workflows/pm-run.yml` (read → triage (matrix, 2 at once) → the executives' review → one apply), `tools/pm-run/triage.py`,
`pm-task.yml`'s proving-set gate retired (always ok), `queue.py pm 2035 on|undo`, `switch 1126 open|undo` refused, `releases/proving-set.json`
marked retired (kept).

**Live**: release #605, Live 15:49 UTC; Sync 2026-12-16 15:50 UTC, all 4 files byte-match. Merged in main as 7afd3f10f (PR #2357).
`queue.py pm 2035 on` (move 13807) applied on live: "The deciding PM is on (pm-2035-1)". Triage runs (both applied on live, checked
through live-read rows of control_gauge_task_git):
- pm-run 49838208633 (2 batches, move 13809): 57 tickets, 44 do / 5 merge / 7 close / 0 done / 1 tier5, spot-check 5/5, $0.46.
- pm-run 49841708566 (the rest, move 13817): 334 tickets, 235 do / 30 merge / 45 close / 5 done / 19 tier5, spot-check 7/9, $2.92.
  Site: 22 consolidated, 5 done, 12 retired, 281 kept, 334 verdicts recorded (the apply's exemptions kept in-flight and Critical ones open).
- 391 tickets is every ticket the live Work queue table lists open (live-read's queue-review); the ~1,052 of the CEO's 14:15 count include
  tickets outside its open sections (On hold, the proving-set holds #2030 is lifting). A later run (`batches=0`) takes any ticket not yet
  decided, so tickets that come back into the open sections are triaged then.
- Tier 5 for the CEO's Decision Briefs: #1160, #113, #124, #127, #131, #134, #135, #702, #703, #705, #706, #739, #748, #749, #758, #1136,
  #1164, #1169, #1321, #1322 (questions in each run's summary.json).
Undo: `queue.py pm 2035 undo`; each run `queue.py undo-review 2035 triage-2035-<run id>`.

## Release 2 (next session): Part 2, delivery, and the trial's measures

0. **Capacity first (the CEO, 2026-12-16 15:37 UTC, on #2032, Jason's own request):** pm-run.yml's PM and executive calls go through
   the same capacity check as task calls, `UsageMeter::capacityWhy` (the week stop and Claude's own hold), and use #2032's Batch lane
   during a usage hold. Never bypass it. Release 1 doesn't check this: the site doesn't expose `capacityWhy` (health.php's
   `claude_week` carries only the week stop), and `UsageMeter.php`/`TaskCall.php` are claimed by #2032 (session_01CXLi5iLst3anfJEs8iHMJS).
   Build it after #2032 is live, on its live copies, with claims through checkout.py. pm-run's read job asks the site (a read-only
   endpoint or health.php field giving capacityWhy and the Batch lane's state). When held, it routes the calls to the Batch lane, or
   records the wait on #2035 as a state (not a ticket) and starts again on the hold's reset event.
1. **Delivery run** (`pm-run.yml` mode `deliver`): for the Do tickets (their notes `PM triage (#2035): Do — … team: …`), one PM run per
   ticket or group: plan → builder call (the existing apply brief, send.py path unchanged) → Design reviewer call only if `design` →
   Tier 4 call only if `tier4` → verifier after Live and the byte check. All within the run (jobs of one workflow), never queue hand-offs.
   The site may start it with `repository_dispatch pm-run` (TaskCall's dispatch path, AuditClock::askGitHub) on a Do ticket's event.
2. **The trial's measures on Operations, beside sessions'**: triage accuracy (the spot-check's agreed/sampled from each run's
   `summary.json`, and later reversals by Undo), Done on live with a passing verify, cost per Done (the runs' `cost` lines on #2035),
   zero session rescues, time to Done. FlowMeasures.php is the likely home (read it first).
3. **#2031's build** (branch `claude/wq2031-one-ticket-per-cause`, 33f3ca4cb; `handoffs/2026-12-16-wq2031-build/`): a guard's trip is a
   state on its ticket, never a new ticket. Rebuild its GaugeTasks/QueueReview changes on the live copies after this release.
4. TeamRunner's $0 stage steps (gate, stall, sequence) are still on: decide with the CEO whether they go off with the delivery run.

## What the system learned

- `QueueDispatch::record` starts a Team step, a PM event and TaskCall::onRecord on every record: a bulk write of verdicts through it
  would start the very loops being retired, so bulk notes go in quietly (`DecidingPm::note`).
- `TaskCall::start` itself doesn't read the switch; its callers do (`on()`), so the switch is the one off point for every stage call.
- `send.py` puts the mirror back from its own commit after zipping: keep the build's files outside the mirror (the zip folder).
