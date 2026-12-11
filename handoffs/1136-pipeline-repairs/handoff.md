# #1136 Pipeline repairs: hand-off (2026-12-11, ~18:20 UTC)

State: **built and tested, nothing sent, nothing live, nothing in `main`.** Everything is on the branch
`claude/pipeline-repairs-1136`.

## Outcome (2026-12-11, 18:41 UTC)

**Live and byte-checked.** The CEO released #735's and #887's claims on Jason's order at 18:31; the mirror was still
d8052a1, so nothing needed rebuilding. The bench was re-run green (the nine #1136 tests; pytest 141), then
`pipeline-repairs-1136.zip` was sent (PR #2244). It went live at 18:40 UTC (release #537: staging checks and the
before-and-after check passed, and its migration ran first). All 11 lib files in Sync 18:41 UTC (`be5f376`) byte-match the
zip; migrations aren't mirrored. The claims are returned and #1136 is at Confirmation. Next: confirm the Done when on live
(step 4 above). #735's and #887's zips are now stale against these files: they must be rebuilt on the live copy before
they're sent (the zip check blocks them as they are).

## What blocked the send (resolved)

`zipcheck.py` blocks the zip on two other zips that are on branches and not live:

- `draftcheck-limit-names-887` (`origin/claude/draftcheck-887`, task call 887-261211143119): `app/lib/DraftCheck.php`.
- `queue-truth-735` (`origin/claude/735-queue-truth`, task call 735-261211150027): `app/lib/GaugeTasks.php`,
  `app/lib/QueueDispatch.php`. Its claims on those two files run to 19:03 UTC.

Neither call landed its zip (the map's G33 case). Until each is live and synced, or withdrawn with its branch closed,
#1136 can't be sent. The intake fix can't go alone: `TicketIntake.php` over the live `GaugeTasks.php` fails 16 of 57
checks in `intake-tier5.php` (a session's ticket reads as its own duplicate), so it ships with `GaugeTasks.php`.

## What is built (all in one zip)

- `handoffs/1136-pipeline-repairs/build/`: `release.json` and `app/lib/` (11 files) plus one add-only migration, merged
  on Sync 2026-12-11 15:55 UTC (`d8052a1`). `release.json` lists each behaviour with its source; its `checks.bench`
  still says "filled in before sending".
- `tools/`: `pipeline-repairs-tests/` (nine tests, `_bench.php`, `merge.sh`), `page-audit/queue.py` (`expedite`, records
  carry the role), `pm-task/` (`apply_draft.py`, `land.py`, `outcome.py` and their tests), four updated tests. These
  must reach `main` with or before the site release, not earlier than the session that sends it decides.
- `handoffs/1136-pipeline-repairs/drafts/a|b|c/`: the three drafts as written, with `a/REPORT.md` and `c/REPORT.md`
  (behaviours and sources, open points) and `c/decision-note-0182.md` (the dated note for decisions/0182 §2.1–2.2; it
  still needs the CEO-approval move number).

Bench results on MariaDB, live `d8052a1` plus the merged files: meta-loop 62, withdrawn 25, tools-only 52,
session-records 18, lost-call 35, questions 38, review-pause 13, intake-tier5 57, expedite 50, all passing; sweep 8,
stall-route 17, gate-calls 34, queue_review_apply_db 33, fastlane 24, stale-apply 12, task-call-test 48,
question-verdict 35, design-calls 34, planstep 45, draftcheck 158; pytest for `tools/pm-task` and `tools/page-audit`
140 passed. Failing the same on the untouched live copy: `dispatch.php` 47 of 51, `create-new-ticket-tests/intake.php`
(39 then a fatal), `queue_review_db` 32 of 33, `test_send_ticket.py` 1, `test_queue_plan` `test_refusals`. The expedite
migration ran twice.

## What the next session does

1. Get #735's and #887's zips landed or withdrawn (the Project Manager or the session manager), then fetch the mirror.
2. Rebuild `DraftCheck.php`, `GaugeTasks.php` and `QueueDispatch.php` on the new live copies: the per-file diffs are in
   `drafts/a/shared.diff`, `drafts/b/shared.diff`, `drafts/c/gaugetasks.diff`, `drafts/c/draftcheck.diff`; `b`'s
   `QueueDispatch.php` is a whole file on the 15:18 sync. `TaskCall.php` and `GaugeTasks.php` in `build/` are three-way
   merges of the drafts. #735 and #756 are older tickets for the same loop fix: check #735's zip doesn't already carry it.
3. Run the tests above (`tools/pipeline-repairs-tests/merge.sh` builds the folder they run on), fill `checks.bench`,
   claim the files (`checkout.py claim --change --ticket 1136 --release pipeline-repairs-1136.zip`), zip
   `release.json` + `app/`, `zipcheck.py`, `send.py`, PR, merge, watch its record to Live and byte-checked.
4. Confirm the Done when on live: a lost call retried; #149 and #169 at Building; no new Unstick/Privacy meta ticket
   for 4 hours and the loop's 71 tickets closed (50 nested, 21 Unsticks of closed tickets; 196 kept; Undo:
   `queue.py undo-review 1136 meta-1136`); an expedited ticket taken next; a session-filed ticket below Tier 5 queued
   with no press.

## Left for later releases

- **The board's "Target: not set · Approve the target"** (the CEO's addition, move 8040): changes an admin page, so its
  own release, held at Ready to publish. Specified in `drafts/a/release-2-target/SPEC.md`. No decision names who sets
  the queue's target: suggest a change before building.
- **`Releases.php` ~1779**: a migration with a `data_reason` "waits in the daily batch for the Founder" (ruling 1,
  2026-11-28), which CLAUDE.md R5 ("data fixes too") and move 7899 no longer support. Not changed here. That is why the
  three replaced drafts are discarded in code (`TicketIntake::REPLACED`, `catchUp`), not by a migration. Suggest a
  change to that ruling's note in decisions/0179.
- Other Founder holds left as found (`drafts/a/REPORT.md`): the reach fence (`ItManager.php:127`, `TeamContent.php:220`),
  a "rules" ticket citing the Founder's own direction still waits as Tier 5, the admin wording ("Needs Founder" thread
  words, team-console "Until R3").
- Not built: S15 (Claude Max limits as machinery), S5/G32 (#1031), a meta ticket inheriting its parent's gate, a
  redraft starting by itself after a withdrawal, `TeamRunner.php` ~2765 can still Unstick a ticket under review.
- `b`'s draft has no REPORT.md; its summary is on #1136's thread.

## What the system learned

- A task call's unmerged zip on a branch blocks every later release on the same files with no alarm and no owner
  (#735, #887): the zip check sees it, nothing clears it. It needs a check that withdraws or lands such a branch when
  its call ends (the map's G33, #1032).
- A data-changing migration still waits for the Founder in code though R5 says it goes live on its checks.
- The account's 5-hour usage limit stopped three drafting agents for two hours; drafting in parallel sessions spends
  that window fast.
- `expedite.php` needs the governance repo passed as a second build folder (it runs `queue.py` from there); with only
  `build/` it reports one failure, "not run".
- A delivery record left pending on an unmerged branch didn't block the zip check here once the claims were released.
  The claim was what blocked it, so releasing a dead call's claims clears the way (G33).

