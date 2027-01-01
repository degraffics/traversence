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
