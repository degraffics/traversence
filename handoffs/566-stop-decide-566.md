# #566 sm-stopped-question-runner: release stop-decide-566 (builder record)

Builder: session_01CXLi5iYSfS1V6EG7AGuvej. Ticket: support #566 (move 3454), from the CTO's diagnosis move 3451 (3). Ruling it extends:
move 1961 (decisions/0184 §5's note of 2027-01-01). Built on Sync 2027-01-01 11:32 UTC (bcb5cf5); SupportRun.php and SupportQueue.php are
byte-equal there to 05e1e0c (11:11 UTC), the copy this was built from. Handover: `releases/handover/stop-decide-566.zip`. Map: `handoffs/566-map.json` (Go).

## Live, before (numbers only, live-read rows on support_tasks, runs kept)

| Read | Run | Total |
|---|---|---|
| "Question to Project Manager" | 53132947256 | 244 |
| "the Diagnostic gave No-go" | 53132949067 | 185 |
| status = No-go | 53132951106 | 243 |
| "Decide the stopped task" | 53132952939 | 0 |

Four earlier dispatches (53132008663, 53132013881, 53132018942, 53132023908) were cancelled by live-read.yml's one pending slot; with a `call`
each runs in its own group.

## What it does (move 1961's conditions, for any stopped task)

| | Where | Test (no_dead_ends.php §13) |
|---|---|---|
| 1. One decide task per stopped task, queue order, RUN_CAP, AI cap | `handOff` → `decideStep` → `makeDecide($words)` (`addTask`); `stopDecideFor`; `applyResult`'s question outcome | q1, q2, q7 |
| 2. Typed answers only, those its ticket's status takes | `stopMoves`, `stopDecideWords`, `decideCodes($status)`, `decideAnswerRefusal`, `afterDecided` + `movedSince` | q1, q4, q5 |
| 3. No re-handing | `decideStep` → `escalateStop` (its own stop, the task's second stop); a machinery stop of its run is left to the machinery | q4, q14 |
| Code first | `runCode` (the task no longer waits), `answeredBy`; `standDown` on `SupportQueue::derive` withdraws an unstarted one at once | q6, r5t/no_session_verify |
| 5. The backlog | `stopDecideBacklog` in the watchdog: once per task ever, Undo `stop_decide` (`undo`, `undoNext`), Control log count | q8-q11 |
| Not for | a Diagnostic's own No-go, a decide task, another owner, a private ticket (`runsHere`), Escalated/Resolved/Closed (`NO_STOP_DECIDE`) | q3, q9, q13, q15 |

Tests: no_dead_ends 132/132 (stops at §13 on live), session_door 124/124; the rest of support-step5 as on live (build_job_retry,
build-job-retry-test and build_job_finish vary on both). Fixtures changed where they encoded "no task is made" or were held by the decide runs:
task_states, next_step, lost_calls (count the one decide task), no_session_verify (the stop task's decide task is sent), ticket, ticket_layout,
ticket_true (drop the decide rows their runner-less stops make), next_step, live_rederive, founder_wait (capSeam, as no_dead_ends has).

Staff words changed (renders owed for the design gate): the decide task's words ("Decide the stopped task: … choose one: …"), the catch-up's
line and its Undo's, the stand-down line, FAQ `0181-support-stopped-task-question-answered.md`.

## Suggest a change to decisions/0184 §5 (for the CTO's tier4; not applied)

Note, 2027-01-01, later (#566, the CTO's diagnosis 3451 (3)): the 1961 note's decide task is the runner of any stopped task's one question to
the Project Manager, not only a Diagnostic's, with its conditions 1 to 3 and 5. Its answers are the typed moves its ticket's status takes
(none in Incoming or Pending: it runs the task again once). A private ticket's question stays on its page (no run may take it), and an
Escalated ticket's is answered by its escalation's task. A decide task whose run the machinery could not send is left to the machinery's route,
not escalated. A decide task whose stopped task is answered another way is withdrawn before it starts.

## What the system learned

- Outside Diagnosing a stop is often answered by another path (a delivered reply, Verify by code, an owner's Run), so a runner for the question
  must stand down on that event or it holds the ticket (all_tasks_done, phaseWhy): `standDown` on derive.
- A decide task on a private ticket can never be sent (PRIVATE_HOLD); under condition 3 its two refusals escalated the ticket and raised its tier.
  The Diagnostic's decide task has the same exposure on private Diagnosing tickets today (not changed here): advisory for the CTO.
- Under condition 3 a dispatch outage escalates every ticket whose decide task could not start; this release keeps that out for the new kind
  (owner the session manager only), the Diagnostic's kind unchanged: advisory.
- An "Answer the escalation" task that stops still asks the Project Manager with no runner (not in this ticket's ~59: it is a decide task).
- build_job tests flake because a call id's digits pass the card mask's Luhn check at some times (SupportQueue::maskCards).

## r2 (the CTO's No-go, move 3500): the catch-up never starves

Builder: session_01CXLi5gzxo9i2hMHbnv2kbt (took over from the archived builder; start move 3502). Built on Sync 2027-01-01 12:12 UTC (0bcadb2);
SupportRun.php, SupportQueue.php and SupportSettle.php are byte-equal there to bcb5cf5, so r1's changes stand as they were and r2 adds to them.

| | Where | Test (no_dead_ends.php) |
|---|---|---|
| (a) Every exclusion in the SQL: no Diagnostic No-go (diagnose, ADR check, "the Diagnostic gave No-go"), no decide task of either prefix ever made for the task | `stopDecideCandidates` (new), read by `stopDecideBacklog` | q16 (its SQL never reads the 33 Diagnostic No-gos) |
| (b) A kept cursor that wraps, as SupportSettle's sweeps do: task ids above it, then from the top; kept before the tasks are made, only when it moves | `STOP_DECIDE_RUN`, `SupportSettle::cursor` (reused) | q16 (a stop behind the cursor is reached when it wraps, within 3 runs; the cursor row is kept) |
| (c) 31 and more older Diagnostic No-gos (33) and 31 and more older stops answered on the thread (32): every stop it is for still gets exactly one decide task within 3 runs of 30 | the test | q16; on r1's zip 4 of 5 fail (6 runs, none made) |
| A refused answer names only its ticket's moves (the renders showed all four on a Resolving ticket) | `decideAnswerRefusal`, `decideRefusalWords` (`$moves`, from `stopMoves` in `applyResult`); the Diagnostic's unchanged | q5 |

Tests: no_dead_ends 138/138, session_door 124/124, and task_states, next_step, lost_calls, no_session_verify, r5t, r5, live_rederive, founder_wait,
ticket, ticket_layout, ticket_true, settle_by_code, run_cap, settle_work all pass. FAQ 0181: two sentences (the catch-up's batches, a refused answer).

Renders for the design gate: `handoffs/566-renders/` at 1280 and 390, from `tools/support-step5-tests/stop_decide_shots.php` (the real code on
MariaDB, decide_shots.php's bench) and `stop_decide_shots.mjs` (54 of 54): `sd-task` (Queued), `sd-task-done`, `sd-question`, `sd-answered-none`,
`sd-answered-escalate`, `sd-refused`, `sd-sweep-undo`, `sd-undone`, `sd-standdown`, `faq-0181`.

Claims: r1's claims are still in the archived builder's name until they lapse (15:36 and 15:55 UTC); this session's release of them was refused.

### What the system learned (r2)

- A catch-up that filters in PHP after its LIMIT starves whenever the skipped rows are the oldest (the third time: 1706, 1870, 3500): put every
  exclusion that can be SQL in the SQL, and read past a kept cursor that wraps for the ones that can't (answerOf).
- `SupportSettle::cursor` adds a row when set to the value it holds (MySQL's UPDATE counts changed rows, 0 when the same in the same second):
  set it only when it moves. Advisory for SupportSettle's own sweeps (not changed here).
- At 390 the ticket page's thread is a closed `<details>` whose summary isn't reached by clicking visible summaries; the renders open it.
