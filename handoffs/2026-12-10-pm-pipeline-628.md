# #628: the PM's apply and verify calls fail on the ticket, not the machinery (release pm-pipeline-628)

Builder session_01CXLi5h6TgNtDG8uo3GExZS, sent by the CEO, 2026-12-10. The records are on #628 (moves 1987–1989 and after).

## The 8 failures since 2026-12-09 22:00 UTC, verified

Sources: each run's report-job STATUS/LINE (`gh api repos/degraffics/traversence/actions/runs/<run>/logs`) and the call's own
records on main (`releases/queue-moves.json`, commits "Queue: PM task call (<call>) record <id>").

| Call | Run | Class | Cause, cited |
|---|---|---|---|
| verify #367 04:58 | 48476020676 | correct fail | #469 Live 04:11 UTC; the nightly pass still failed at 04:45 (alarm 2061, error 1253; CEO's 05:16 record on #367). The call couldn't see it: the read was `queue` only. |
| verify #667 05:40 | 48481271683 | machinery | #473 Live 05:35 UTC (commit 3f8e6ab); its Done when needs the next nightly pass. The brief didn't say the mirror was checked out, so collation.php ran "without the live file". |
| apply #22 08:14 | 48502739011 | machinery | Tests 18/18, then send.py refused: queue-review-2 held app/lib/GaugeTasks.php. No claims check before the call. |
| apply #22 08:51 | 48508695626 | correct fail | The draft lacked staging-tables.php (zip check R14). DraftCheck's 'R14 staging' now sends such drafts back (#890). |
| apply #42 09:15 | 48512629680 | machinery, fixed earlier | The brief didn't say where the mirror was; the session tried to clone it. The brief's mirror line is live. |
| verify #744 11:05 | 48531706459 | correct fail | Done when: "the old cron lines are removed"; Dispatcher.php: 'run' mode is release 2. |
| verify #42 11:05 | 48531708721 | correct fail | Done when: "0162 has its note"; decisions/0162's last note is 2026-11-25, "not yet a change". |
| apply #843 13:28 | 48556699456 | session error | "Hunk 2 matches 0 times": all six OLD blocks match once (sha1 64339957b58c1e53 = the draft's). Read as whole lines, hunk 2 is the first block that matches 0 times. |

## What changed

- `app/lib/TaskCall.php` (release pm-pipeline-628.zip): verify payload `read: 'verify'`; the verify brief names live-read/'s
  files and asks what was seen where for each Done-when part; `start('apply')` waits while another release's claim holds a
  scope file (`held()`, `claims()`, `planText()`); the apply brief runs `apply_draft.py` and returns claims when nothing was sent.
- `tools/page-audit/live-read.mjs`: READ `verify` (queue export + Alarms, Scheduled tasks, Thresholds, Switches); a
  read of several pages names each file by its page (`board` and `workflows` kept only their last page before).
- `.github/workflows/pm-task.yml`: default read `verify`; the call's execution file and live-read/ kept as the run's
  artifact for one day. `live-read.yml` offers `verify`.
- `tools/pm-task/apply_draft.py` + `test_apply_draft.py` (7 tests); `task-call-test.php` (36 checks);
  `tools/batch-tests/chain_test.php` updated to the live onLive (a ticket with no steps is verified on its Done when).

Tests: task-call-test 36/36, test_apply_draft 7/7, test_outcome OK, batch-tests on MariaDB 10.11 (planstep 48/48,
chain 20/20, draftcheck 133/133, fastlane 22/22). tools/team-tests/pm-acts.php has 3 failures that are the same on the
unchanged live TaskCall (lane, one draft per ticket, stall flag): not this release's.

## Left open

- Suggest a change to decisions/0182 §2.4 (on #628, for its tier): a verify whose Done when needs an event that can't
  have happened since Live ends `RESULT: wait — until <UTC>: <event>`, with no incident, and is called once more then.
- #42: decisions/0162's note of the change is still unwritten (its Done when).
- #744: its verify will pass only after release 2 (run mode, cron lines removed).

## What the system learned

- A verify can only judge what its live read carries: the read now names the pages a Done when is judged on.
- A draft's OLD block is text, not lines: code applies it, never a session by hand.
- A failed call's cause must be readable later: the session's steps are kept with the run.
- A GitHub run's conclusion says nothing about the call: the STATUS on the ticket does.
