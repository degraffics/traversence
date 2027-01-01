# #407 sq-refused-407e (builder record)

Builder: session_01CXLi5kxCxNeCS9rCRn7cz6 (the CTO's builder; start move 2786). Ticket: support #407, release 5, from the CTO's diagnosis
(support move 2779 (1); no rule change: 0184 §5's notes of 2026-12-23 ~16:50 UTC and 2027-01-01, conditions of moves 1961 and 2170).
Built on Sync 2027-01-01 06:49 UTC (d22095e; releases #945 and #946 live). Handover: `releases/handover/sq-refused-407e.zip`, sha256 `a8e1f7d3fac49ed90c5e50ccedaaffddcec58a3d652a832f9fcd8aa41a5a0325`.

## What it does

| Ask | Where | Test |
|---|---|---|
| A refused decide answer frees its place at once | `SupportRun::applyResult`: a refusal by `decideAnswerRefusal` is no longer a throw (which left the task Running on its call until `lostCalls`, 90 min); it is `onCannot` at once (`block`: call reset, `freed`) | `no_dead_ends.php` §12: no throw, retry on a new call, `inFlight` unchanged (one place, never two) |
| The refusal's reason on the thread | one line in plain words (`decideRefusalWords`; the PM's move 2078: no code names), the raw reason and the answer in the line's evidence; nothing in the answer applied | §12; `refused_shots.php`/`.mjs` at 1280 and 390 |
| Its next run's brief states the exact shape, one action only | `decideCodes`: always the exact shape (`DECIDE_SHAPE`) and "ONE action only"; on a retry after a refusal, "Your last answer was refused (…)" read from the next step (`DECIDE_REFUSED`) | §12 (the retry's brief, a first brief) |
| Cap the re-asks, then escalate | the stop rule's own cap (`RETRIES` = 1, 0184 §5's ~16:50 UTC note; no new number): a second refusal → `handOff` → `decideStep` → `escalateStop` (condition 3 of move 1961), no second decide task; the freed place starts the next in line | §12 (cap; places, with the cap full) |
| A 'reason' naming a ticket or decision is read as the cite (move 2779 (1)) | `decideCite` (TRV-…, decisions/NNNN [§N], NNNN §N, or #N not a task's) | §12, and through `fromGit` |

Not built: code answering pure duplicate No-gos (2779 (2), waits on a CTO ruling); per-ticket intake keys (2779 (3), a separate release).
The three tasks left Running by refused answers before this (1878, 1873, 1800) are timed out by `lostCalls` as today; their retry now ends cleanly.

Admin's test: a ticket whose decision was refused shows "The Project Manager's decision was refused, so nothing changed: <why>. It is asked once
more with the exact form; a second refusal escalates the ticket." Nothing to press: the retry runs by itself; after a second refusal the ticket is
Escalated and its answerer's "Answer the escalation" task asks it (the open question, as before).

## Tests (live mirror d22095e with the zip laid over; MariaDB 10.11, PHP 8.3)

no_dead_ends 90/90 (78 before), run_cap 22/22, settle_by_code 66/66, settle_work 54/54, queue_turn 62/62, sweep_starve 10/10, lost_calls 4/4,
task_contract 31/31; refused_shots 6/6. zipcheck clean; map_check Go. dispatch_ref, founder_actor_role and founder_answer_flow fail the same
checks with and without the zip (they read website/ files this sparse mirror doesn't hold).

## What the system learned

A refusal thrown out of a result path skips the stop rule that frees the run place: a refusal of a task's answer must be its No-go, never an exception.
