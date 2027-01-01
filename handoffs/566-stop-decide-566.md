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
