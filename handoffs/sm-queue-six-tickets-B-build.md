# sm-queue-six-tickets, Release B: build hand-off (2027-01-01 ~22:40 UTC)

Ticket: support #644 (key sm-queue-six-tickets). Design: `handoffs/sm-queue-six-tickets-B.md` revision 2 (PR #3185, head 2e11dca9; Release &
QA Go move 4840; CTO 4747, 4750, 4758). Built by session_01CXLi5k18JXK3PKq2fRSvuT on Sync 2027-01-01 21:57 UTC (ee76377, Release A live as
#974). Stopped at a handoff point for context (R6): **not zipped, not handed over, no gates recorded.** Claims held until 2027-01-02 02:06 UTC:
`app/lib/SupportRun.php`, `app/lib/SupportQueue.php`, `app/ui/faq/180-work-queue/0115-support-queue-six-at-once.md` (release sm-queue-six-b-644).

## What is built (in `handoffs/sm-queue-six-b-build/`)

- `app/lib/SupportRun.php`, `app/lib/SupportQueue.php`, the FAQ: the whole live files (ee76377) with the change; `live-to-build.diff` is the
  change itself; `patch_run.py` and `patch_queue.py` re-apply it to a newer live copy (each edit asserts its anchor once) if the Sync moves.
- `release.json.draft`: release.json for the zip ("EVIDENCE" still to fill); the map is `handoffs/644-sm-queue-six-b-map.json`.
- Tests: `tools/support-step5-tests/run_place.php` (new: the design's (a)-(q), each case its own try: 17 of 18 FAIL on live, 49/49 pass on
  the build); `run_cap.php` (23/23), `build_place.php` (23/23), `no_dead_ends.php` (152/152) updated where their words changed (tickets, not
  tasks: `placesHeld`; a ticket's decide task set aside where a test is about something else); `settle_by_code.php` 71/71 unchanged.
- Decisions inside the design: queue move 4929 on the ticket (applyActions' end parks an idle holder after a run ended, not on a question;
  Escalated tickets are in the line only for their "Answer the escalation" task, Pending out; AI_HELD leaves the line only while its hold
  holds; a PM stop's decide task runs on the ticket's own place; run_place in UTC; FAQ 0115 rewritten in place; R&Q 4840's holders pass).

## What is left (the next builder, in order)

1. The whole `tools/support-step5-tests/*.php` suite was run on live and on the build (MariaDB 10.11, one file at a time). These fail on the
   build and pass on live; each is read, and either the test's words change (it counts tasks where the rule now counts tickets) or the code
   is wrong and fixed:
   - `build-job-retry-test.php`: 3 FAIL on the build, 0 on live
   - `build_job_retry.php`: 6 FAIL on the build, 0 on live
   - `founder_wait.php`: 1 FAIL on the build, 0 on live
   - `late_priority.php`: 5 FAIL on the build, 0 on live (its (1) expects A's next task ahead of the 6 holders' next: the new rule runs
     holders first; its (3) reads startReady's old ORDER BY and "one door counts every run alike")
   - `next_step.php`: 2 FAIL on the build, 0 on live ((b) Unread: a Verifying ticket's two readers' tasks, one paid task at a time now)
   - `pause_code_runs.php`: 1 FAIL on the build, 0 on live
   - `r5h.php`: 1 FAIL on the build, 0 on live
   - `sweep_starve.php`: 1 FAIL on the build, 0 on live ("two places free, the sweep fills them with the next two in line")
   Better on the build: `pause_allow.php`, `support-allow-list-test.php`, `test_support_allow_list.php` (1 FAIL on live each), `r5f.php` (4 → 2).
   The question for `next_step.php`, `late_priority.php` and `build_job_retry.php`: a ticket whose several tasks ran at once before (two
   readers, a retry beside another task) now runs them one at a time (the ruling's §2.5): the test's words change, unless a reader's wait
   breaks a Done-when; say which on the ticket.
2. Re-check the Sync (fetch the mirror); if SupportRun.php or SupportQueue.php moved past ee76377, re-apply with the two patch scripts.
3. Zip `app/lib/SupportRun.php`, `app/lib/SupportQueue.php`, the FAQ and release.json (evidence filled), as
   `releases/handover/sm-queue-six-b-644.zip` with `sm-queue-six-b-644.json` (ticket 644, note "… built on Sync: <time>", session,
   tier4_roles cto) on a claude/ PR; record files, release and end on `--key sm-queue-six-tickets`; send the session manager the PR, the
   zip's sha256 and the gates needed (planning, design, build, CTO tier4).

## State

- Designed: yes (rev 2). Built: yes (this folder), its own tests pass. Suite: 8 files to read (above). Zipped: no. Sent: no. Live: no.
- What the system learned: a rule that changes the cap's unit (tasks to tickets) changes every test that counted tasks as places; run the
  whole suite on live and on the build before sizing the release, not only the tests the design names. A line that leaves out held work
  (AI_HELD, Escalated) needs the event that ends the hold to bring it back, or it waits for the clock or forever: the Escalated ticket's
  CEO answer and the budget's return were both found by the old tests, not by the design's.

## Builder 2 (session_01CXLi5jxjSAwxtmy4CVDxmN, 2027-01-01 ~23:05 UTC): the readings, the fixes, the zip

Sync re-checked: the mirror's main is still ee76377; the three files are unchanged, so no rebase. Claims taken over (checkout.py, release
sm-queue-six-b-644). The suite was run on MariaDB 10.11 with `tools/test-db.json` (tv/tv, lv_main): with another DSN `Database::` reads
fail and build_job_retry and founder_wait fail on live too.

The 8 files, each read (the test counted tasks where places are now tickets → the test changes, the live branch kept through
`method_exists($R, 'placesHeld')`; or a real fault → the code changes):
- `sweep_starve.php`: test. "Two places free" were two Done tasks; places are tickets now, so the two holders are aged past HOLD_IDLE_MIN
  (a missed release call) and the sweep's backstop frees them for the next two in line; placesHeld() === 6 checked too.
- `pause_code_runs.php`: test. Its source regex stopped at the first `}`; the sweep's backstop block has braces: read to the next function.
- `r5h.php`: **fault**. A new ticket's `legacy_task_id` is NULL; startableSql's `NOT (… OR k.legacy_task_id > 0)` was NULL, so a flagged
  Confirm (a session's) was never in line and waited for good. Fixed: `COALESCE(k.legacy_task_id, 0) > 0`.
- `founder_wait.php`: test and **fault**. One paid task at a time (and an Escalated ticket's answer first): the two answered briefs run one
  after the other. The second, Jason's own answer, was then closed by code as "already answered" by the first's result: his words never
  ran. Fixed: `answeredBy` returns null for a task his own counting ruling answers (ownRulings/rulingCounts).
- `next_step.php`: test. (b)'s two Unread readers run one at a time: the first is sent, the second waits for it and is sent on its end
  (R38); every Done-when item still needs its reader's Go before Resolved (no Done-when is broken by the wait).
- `late_priority.php`: test. A holder's run ending no longer frees a place (its next task runs on it): a place frees by a holder Resolved
  (after(), as run_place's $resolve). The raise makes A Escalated: it is in line again for the watchdog's "Answer the escalation" task,
  which is first; A's decide task then waits on A's place. The source checks read startReady's new ORDER BY and placesHeld's door.
- `build_job_retry.php` (and `build-job-retry-test.php`, its wrapper): test and **fault**. The re-runs of (6) were forced while the stop's
  decide task was still at work (and the ticket Escalated): the test now answers it first, as a real re-run comes from that answer. The
  task's words said "the tickets before it take the free place", untrue for an Escalated ticket: inPlace now holds it with "its ticket is
  Escalated … runs once the escalation is answered" (move 4929's rule, told truly).
- Also found by the whole suite: `queue_turn.php` (test: the event and two clocks send the ticket's first task once, the other three wait)
  and `r5f.php` (**fault**: a holder's task waiting for its sibling was visited by every startReady pass, spending the sweep's $limit, the
  #399 starve pattern; startReady now leaves it to the sibling's end event, freed's holders pass).
- FAQ 0115: its live heading is kept (the zip check blocked the reworded question as a drop, R16); the body says one paid task of each
  ticket at a time, the Escalated wait and Jason's own answer.
- Pre-existing, not this release: build_job_retry / build_job_finish / build_job_cannot fail one random check now and then on live and
  the build alike (calls named by the second); r5f's 4 live fails stay (page words).

Result: every support-step5 file passes on the build as on live or better (run_place 49/49, run_cap 23/23, build_place, no_dead_ends,
r5f). `live-to-build.diff` is regenerated and is the change; `patch_run.py` is builder 1's and behind it (use the diff if the Sync moves).
Zipped: `releases/handover/sm-queue-six-b-644.zip` with `sm-queue-six-b-644.json` (tier4_roles cto). Not merged; gates to record:
planning, design, build, CTO tier4 (each on the zip's sha256).

What the system learned: a new hold (one paid task at a time) needs the sweep's skip as the old hold (PLACE) had, or waiting siblings
eat its limit; a test suite run with a DSN other than `tools/test-db.json` fails for reasons of its own, so run it with the committed
one; NULL in a negated SQL term drops rows silently (COALESCE every nullable column in a NOT).

## Builder 3 (session_01CXLi5goGaap9HrSohdJBza, 2027-01-02 ~01:40 UTC): release-send's refusal of 5edb8ae694e5

Sync re-checked: mirror main 3146ab7 (23:25 UTC); SupportRun.php, SupportQueue.php and FAQ 0115 unchanged since ee76377 (the build's diff
is the same line for line), so no re-apply. Main merged in.
- Map: the new item `placesHeld`'s `search.found` now cites path:line (handoffs/sm-queue-six-tickets-B.md:52, the definition; this
  release's tests); map_check cited "… (the approved design)" as a path and could not find it. `checked_against` names 3146ab7.
- failure-no-ticket: `placeStep`'s two catches, `release`'s and `parkIfIdle`'s each call `SupportIntake::receive('system', …)` in the
  catch itself (the rules check reads the log call's own block, so a helper function is not seen), keyed per kind:
  `support-run-place-s8`, `support-run-place-release`, `support-run-place-park`; never per ticket or per move (Release A, #974).
  Found by the new test: the place step's ticket looped (receive → ensure → ensureTaskColumns → placeStep, `$ready` is set after it);
  `SupportQueue::$placing` stops the re-entry. New `tools/support-step5-tests/place_fail_ticket.php` 6/6; the suite re-run passes.
- Claims: still held by session_01CXLi5jxjSAwxtmy4CVDxmN for this release (sm-queue-six-b-644, until 02:41 UTC); this session's
  takeover (its check-in) was refused here, so the session manager moves them if needed.

What the system learned: a failure's ticket opened from inside `ensure()`'s own path re-enters it (the intake door calls `ensure`);
any ticket event raised from table set-up needs a re-entry guard. The failure-no-ticket check reads the log call's innermost block
only: the ticket call goes in the catch, not in a helper.
