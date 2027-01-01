# #407 release 4: sq-decide-407d (builder record)

Builder: session_01CXLi5iEVeuFeGmqRkL2dSp (the CTO's builder). Ruling: the CTO's Tier IV Go with six conditions, support move 1961, on the
diagnosis move 1960; decisions/0184 §5's note of 2027-01-01 (PR #3116). Built on Sync 2027-01-01 01:30 UTC (b5afb4c); the three libraries
are byte-equal at 02:44 UTC (936dd0c). Handover: `releases/handover/sq-decide-407d.zip`.

## What it does, by condition

| Condition | Where | Test (no_dead_ends.php §11) |
|---|---|---|
| 1. One PM decide task per stopped Diagnostic, in queue order under RUN_CAP and the AI cap | `SupportRun::handOff` → `decideStep` → `makeDecide` (`SupportQueue::addTask`, so `inPlace`/`aiHeld`); `decideFor`; `reclaim` leaves such a Diagnostic to it | one task, sent in turn; in line when full; none made twice (watchdog, reclaim, a repeated hand-off) |
| 2. Typed answers only | `applyResult` + `decideAnswerRefusal` (one move of closed_duplicate/closed_set with cite, cause_found, escalate; or none = rerun once); `afterDecided` from `afterDone`; a refused answer is `onCannot` | four refusals; rerun; closed_set; cause_found; escalate; refused answer |
| 3. No re-handing | `decideStep` → `escalateStop` (`SupportQueue::apply 'escalate'`) for the decide task's own stop and for a second Diagnostic No-go | second No-go escalates, one "Answer the escalation"; decide task stopping twice |
| 4. The clock | `block` calls `ran()` when a Diagnostic stops | capacity_wait 0 and its line; time_exceeded keeps the tier |
| 5. The backlog, once | `SupportSettle::decideBacklog` / `decideCandidates` / `decideOne` (reuses `backup`, `stillFree`, `undoLineIn`, `BUSY_SQL`, `failed`); Undo `settle_decide`; `SupportQueue::tick` runs it before `SupportRun::sweep` | queue order, busy skipped, backed up, made only, marker and count, safe twice, Undo, sweep starts them, tick order |
| 6. Tests | `tools/support-step5-tests/no_dead_ends.php` §11 (24 checks) | 64/64 |

Words kept true: the question's thread line for a Diagnostic names its runner instead of "No task is made"; the headers of `handOff` and
`block`; new FAQ `app/ui/faq/180-work-queue/0180-support-diagnostic-no-go-answered.md`. Staff-facing words changed: the decide task's
text, that thread line, the sweep's Undo line and the FAQ entry (renders needed for the Support ticket page).

`run_cap.php`'s fixture now sets aside the decide tasks its look-alike tickets make (their Diagnostic stops on the duplicate check); without that,
ticket 1's decide task, first in the queue's order, takes the freed place, which is what the ruling asks.

## What the system learned

- A stop that "asks one question" is only an exit if something runs the question; `no_dead_ends.php` now proves the Diagnostic's does.
- Tests that open several look-alike tickets hit the duplicate check and leave stopped Diagnostics behind: with this release those become runs
  that compete for places, so a cap test must count only its own tasks.
- A decide task's answer that closes the ticket cannot be finished through `taskDone` (it refuses a closed ticket); `applyResult` finishes it
  directly, then withdraws the Diagnostic.

## Hand-off, 2027-01-01 ~02:55 UTC (builder near its context limit; rework asked by the session manager)

State: PR #3122 (branch `claude/sq-decide-407d-handover`, head d27f905), zip sha256 5c2432a0…f350a, not sent. Planning Go move 2052.
The work copy the zip was built from is the live mirror (Sync 02:44 UTC, 936dd0c) plus the zip's four files; the build's three libraries
are in the zip itself (`unzip` it over a fresh mirror copy). Claims are this session's (session_01CXLi5iEVeuFeGmqRkL2dSp, until ~06:28 UTC):
the next builder claims the same functions under its own session.

Open for the rework (the session manager's message of 02:54 UTC):
- (A) the CTO's Tier IV No-go, move 2057, on condition 5: `SupportSettle::decideBacklog` writes its marker even when `decideOne` skipped a
  busy ticket, so that ticket never gets its decide task. The ruling's options: a standing catch-up with a cursor (as `SupportSettle::sweep`'s
  'settle'/'work' cursors), or the marker only once none was skipped; and the watchdog path the alarm in `SupportRun::decideStep` names made
  real (today the watchdog skips a No-go whose next_step holds "Question to", and `alarm()` replaces it with "Alarm raised…", so the 24 h
  re-ask reaches `handOff` → `decideStep`; a test should prove it). Test wanted: a busy ticket skipped on the first pass gets its decide task later.
- (B) the design moves on #407 just after move 2065: plain choices in the decide task's words (`SupportRun::decideWords`), no release name in
  the sweep's line (`SupportSettle::decideOne`), the Diagnostic's question line leading with one short question, no "?.", details behind ▾
  (the `question` case in `SupportRun::applyActions` and `handOff`'s `then`), tasks named by their kind, not "#1"/"#4".
- Renders: `tools/support-step5-tests/decide_shots.php` + `.mjs` rewrite `handoffs/407-decide/*.png` (14 checks; its text matchers follow the
  words, so they change with (B)). Tests: `no_dead_ends.php` §11 (64/64 now; its line matchers also follow the words), `run_cap.php` 22/22.

## Rework, 2027-01-01 ~03:15 UTC (builder session_01CXLi5kMjnMT1PfdhBgNDEt; start move 2090)

Built on Sync 2027-01-01 02:44 UTC (936dd0c); the zip's five files are byte-equal on 999d092 (Sync 03:08 UTC). Zip check clean as this session; map_check Go.

- (A) move 2057, condition 5: `SupportSettle::decideBacklog` is a standing catch-up, no marker: each clock run reads `LIMIT` tickets past its
  cursor (support_settle_backup rule 'cursor', run sq-decide-407d-backlog, wrapping like release 1's 'settle'/'work'), so a ticket busy on one pass
  is read on a later one. One decide task per ticket ever (`decidedEver` counts a withdrawn one, so an Undo holds); each ticket is backed up once,
  just before its task is made; a count row (rule 'count') keeps the total. The alarm's path is real: `alarm()`'s next step ("…its question to the
  Project Manager could not be asked") matched the watchdog's `NOT LIKE '%Question to %'` (LIKE is case-blind), so no alarm was ever asked again;
  the watchdog now also reads a next step starting "Alarm raised" once it is WAIT_HOURS old, and `alarm()` keeps "the Diagnostic gave No-go" in it
  (a private ticket's words leave the reason out), so the re-ask reaches `decideStep` and makes the missing task.
- (B) move 2078: `decideWords` gives plain choices (`DECIDE_CHOICES`); the runner gets the codes (`decideCodes`, in `sendSession` and `toBatch`).
  `SupportRun::staffWords` (called by `tv_support_ticket_page` for task words and thread lines) leaves out a decide task's key and shows a stopped
  task's question line as one short question first, the run's details in the raw line behind its ▾. The lines this release writes name tasks by
  kind and no release; the question case no longer writes "?.".
- Tests: `no_dead_ends.php` 76/76 (new: busy ticket skipped first then made, Undo holds, cursor, the alarm's re-ask after WAIT_HOURS once, the
  words); run_cap 22/22, settle_by_code 48, settle_work 54, queue_turn 62, sweep_starve 10, task_contract 31; the rest of support-step5 the same as
  the live copy or better. Renders: `decide_shots.php` + `.mjs` 22/22, at the same paths plus `decide-question-open-{1280,390}.png` (the ▾ open).

### What the system learned

- A watchdog that tells "asked" from "not asked" by `LIKE '%Question to %'` also matches "question to" in other words: MySQL's LIKE is case-blind
  under the default collation. A state read from words needs a prefix the words can't contain by chance ("Alarm raised" at the start).
- A once-only marker after a pass that skips busy rows is a dead end for those rows; a cursor that wraps is the catch-up's shape (release 1's).
- Plain staff words and a runner's typed codes can both hold when the codes travel in the runner's brief, not in the stored words.
