# Help intake, round 3, 2026-12-10

By the help-intake session, round 3 (session_01CXLi5iC3aHT6oeNnvJojrW), sent by the CEO (session_01CXLi5ikaekh9wqHbiZfE3e) on Jason's direction of 2026-12-10 (#628 move 2002): every open help request taken in at once, its failed call's outcome read, the verified cause classified, checked against what went live since round 2 (G17, G15, G20, G16, G2, G14), and the rest grouped. Nothing was built. The machine-readable record is `releases/help-plan.json`: `round3` and groups G22-G25. Rounds 1 and 2: `handoffs/help-intake-2026-12-10.md`, `help-intake-2026-12-10-r2.md`.

## Sources

- `site-audit/results/build-requests.json` at 2026-12-10T19:42:58Z: 27 tickets with open help (21 failed task calls, 5 draft-check escalations, #22's PM request).
- `releases/queue-moves.json` and its history on main (moves 1148-3048): each call's start, result, end and outcome.
- Live reads (read-only, `live-read.yml` rows of `control_ticket_sessions`): runs 48632086505, 48632090671 (the "Draft check:" rows), 48632651716, 48632674168, 48633274376 (the rows behind the 5 escalations).
- The live mirror, Sync 2026-12-10 19:34 UTC (3fd27b6): `sync-app/lib/DraftCheck.php`, `TaskCall.php`, `QueueDispatch.php`; run 48614468338's log; `pm-task.yml` (ec52e2f8).

## Causes (27 tickets)

| Cause | Tickets | Where it goes |
|---|---|---|
| A scope call recorded its one question and ended "fail" before #510 (G17's cause; #512's data fix covered only G17's 14) | #218, 265, 41, 456, 755, 762, 764, 803, 804 | answered; each question stays open for its decider (G18, G19, PM, G4) |
| "The live site could not be read" was the live read's 0-ticket exit after #506 renamed the queue's sections (fixed by PR #2193, 18:37 UTC) | #370, 628, 6, 744 | answered (#744 left in G12); G25 for the wrong label |
| A stale draft at apply, before G15 (#510, 18:40) | #4, 891, 843 (#843: OLD block read as lines, #497 live) | answered |
| The verify had no bench database (pm-task.yml has one since 17:23) | #42 | answered |
| **Draft checks counted the pipeline's redrafts as failures** | #373, 678, 698, 760, 822 | escalations cleared; **G22** |
| Waits on staging's nightly pass | #367, 667 | left: G7 |
| Own work: an existing test asserts the code the draft replaces | #372 | left: **G23** |
| The sandbox's QuickBooks keys (Jason's) | #21 | left: G21 |
| Records (the CEO's ruling, move 1968) | #22 | left: round-1 G8 |

## The "2 draft checks failed (questions or stale)" escalations: the pipeline's

Read live: of the 10 checks behind the 5 escalations, 9 were the pipeline's, one a real question already answered.

| Ticket | Check 1 | Check 2 |
|---|---|---|
| #373 | 4450 stale: PLAN assumes GaugeTasks::task (not given) | 4747 stale: assumes TeamRunner::TERRITORIES (not given) |
| #760 | 4589 stale: assumes Response::error, Thresholds::GATES | 5098 stale: assumes Response::json |
| #698 | 5090 stale: control-console.php moved on the live site | 5164 questions: the redraft only asked whether to trust the new fingerprint |
| #678 | 5092 questions: "none" parsed as a question | 5489 stale: TaskCall.php moved on the live site |
| #822 | 5095 a real question (answered, move 2819) | 5492 stale: TaskCall.php moved on the live site |

`DraftCheck::failedChecks` counts every "questions" and "stale" (only AT_APPLY is excluded); the guessed-API return (check() line 76) and the moved-file return (line 55) are worded "stale", and `parse()` (428) takes "- none" as a question. The same rows appear on #792, #637, #800, #372, #379 and #43.

## Answered here (moves up to 3118)

Each by a `result` "Escalation done: …" (`TaskCall::onRecord`): it answers only the ticket's help requests and resumes its next call, so the calls' own questions stay open for their deciders (an `answer` record would have closed those too, QueueDispatch.php 337). #6 was also moved back to Building: its apply recorded `paid-ledger-6.zip` though the PR failed and the zip never reached main; branch `claude/paid-ledger-6` is left unmerged (older than the live files).

**Checked on the live export (build-requests.json 20:03:54 UTC):** 9 tickets with open help, down from 27. 19 of the 21 stayed clear. #370's and #628's verify calls started on the resolution and now ran (the machinery cause is gone) but failed on their own Done when: #370 (move 3148) the queue page at 1280 and 390 and the sort clicks not shown, its test groups.php missing; #628 (move 3150) #372, #373 and #374 not drafted. Those are the tickets' own work, for their next steps, not this round's. #201 is new (three mockups sent back, DesignGate).

## The new groups, in order

| Order | Group | Tickets | Tier | Size |
|---|---|---|---|---|
| 22 | **G22** The draft check counts the pipeline's own redrafts as the draft's failures | #373, 678, 698, 760, 822 | Tier 4 (COO/CTO; carries out ruling G3, move 2088) | one short session, DraftCheck.php |
| 23 | **G23** An apply ends "fail" when an existing test asserts the code the draft replaces | #372 | none | one brief line in TaskCall.php |
| 24 | **G24** An apply records its release before the zip is in main | #6 | none | short: the brief and the site's release move |
| 25 | **G25** A live-read reader fault is posted as "the live site could not be read" | (#370, 628, 744, 6) | none | short: live-read.mjs, pm-task.yml, outcome.py, TaskCall::machinery |

Also: G18 gains #218, 265, 41, 456, 803, 804 (the same ruled R5 question); G19 gains #755 (attempt limits and cooldowns, Tier 4 security).

## What the system learned

- **A redraft the pipeline causes isn't the draft's failure.** A file another release moved, or a reference the collect step didn't carry, was counted like a bad draft, so five tickets escalated for the pipeline's own work. The count must measure the draft's fault only (G22), the same rule G3 set for calls and AT_APPLY for applies.
- **"None" is not a question.** A parser that counts any non-empty line under QUESTIONS turns a model's "none" into a failure.
- **A data fix scoped to a list misses what comes after the list.** #512 answered G17's 14 tickets; 9 more were raised in the 40 minutes before #510 went live. A fix for a cause answers every request of that cause up to its Live time.
- **An answer record closes every open question on the ticket.** Use the "Escalation done" result to clear help requests while the decider's question stays open.
- **A release move is a claim that something will go live.** Recording it before the zip is in main moved #6 to Implementation with nothing to verify (G24).
