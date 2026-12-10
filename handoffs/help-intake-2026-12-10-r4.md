# Help intake, round 4, 2026-12-10

By the help-intake session, round 4 (session_01CXLi5i8AuNyeKBaWHJLqXB), sent by the CEO (session_01CXLi5ikaekh9wqHbiZfE3e) on Jason's direction (all help requests taken in at once, reviewed, made non-redundant and ordered). Each open help request's failed call was read, its verified cause classified, and checked against what is live (G21b–G30, G13, G10). Nothing was built. The machine-readable record is in `releases/help-plan.json`: `round4` and groups G31–G34. Rounds 1–3: `handoffs/help-intake-2026-12-10.md`, `-r2.md`, `-r3.md`. #628 is closed, so the summary is on #1014.

## Sources

- `site-audit/results/build-requests.json` at 2026-12-10T23:05:28Z: 16 tickets with open help.
- `releases/queue-moves.json` and its history on main (moves 2613–4205): each call's records, design moves and outcome.
- pm-task job logs: runs 48645450931 (#46), 48648748719 (#139), 48660721378 (#711), 48666383672 (#618).
- Live reads (`live-read.yml`, rows): `control_gauge_task_git` 3227, 3228, 3232, 3483; `control_ticket_sessions` 6010–6017.
- The live mirror, Sync 2026-12-10 22:21 UTC (ec77d13): `TaskCall.php`, `DesignGate.php`, `QueueDispatch.php`, `GaugeTasks.php`.

## Causes (16 tickets)

| Cause | Tickets | Where it goes |
|---|---|---|
| **A design review whose roles ask for changes ends "fail"**: the brief's "a failed check is fail" and no other result for a "changes" verdict. The same records ended "done" on #618 and #704. | #139, 284, 838, 862, 705 | answered (#705 left: G6, Tier 5); **G31** |
| **Design rounds don't converge**: each new mockup is reviewed from scratch, and a role that passed raises new points (#837's UI/UX reviewer: pass in round 2, three new changes in round 3) | #201, 837, 162 | left: the PM settles each (DesignGate's help request); #162 with G5; **G34** |
| **A call's move after its own "end" is refused**: `QueueDispatch::sweep` returns the claim on "end", then `mayGate` refuses the call's goal (live 3232: refused) | #770 (also #1023, #727 with no help request) | answered; **G32** |
| **An apply's zip never committed or pushed**: the brief says "the job lands your PR"; land.py found no PR or branch | #711 | left: **G33** |
| Own miss: a Simplicity Guardian pass claimed, never recorded; the gate check was right | #618 | answered |
| The R5 link question (already ruled, #628 move 1990 (3)); the call's queue writes were refused inside it | #46 | answered (G18) |
| The pipeline's redraft counted 2 minutes before G22 went live (check 6016 "assumes code it was not given", escalation 6017 at 20:34:15) | #379 | answered (G22) |
| Waits on staging's nightly pass | #367, 667 | left: G7 |
| The PM's own Tier 3 review asked changes: FounderMail's two other kinds are outside its Done when | #704 | left: the PM (Tier 3) |

## Answered here (moves 4265–4276)

8 `answer` records, each citing its cause and group: #46, #139, #284, #838, #862, #618, #770, #379. Each lets the Project Manager start one fresh call (the designer's new mockup for the G31 four; the scope call for #46 and #770; the redraft for #379).

## The new groups, in order

| Order | Group | Tickets | Tier | Size |
|---|---|---|---|---|
| 31 | **G31** A design review's "changes" counted as a failed call | #139, 284, 838, 862 (+#705) | none (G17's precedent) | short: `TaskCall::outcome` and the brief's result line (site release) |
| 32 | **G32** A call's gate or design move after its own "end" is refused | #770 (+#1023, 727, 618) | none | short: `QueueDispatch::sweep` leaves a task call's claim to its outcome (site release) |
| 33 | **G33** An apply's sent zip is never committed or pushed | #711 | none | short: `land.py --from-call` commits and lands what send.py wrote (main) |
| 34 | **G34** Design rounds don't converge | #201, 837 (+#162) | Tier 3 (the PM's lane, within 0180 §8's note) | one brief paragraph with G31's release; the PM settles #201 and #837 |

Each group's route follows Jason's direction of ~23:20 UTC (#1014 move 4235 (3)): a pipeline obstacle becomes a ticket the agents plan. The tickets aren't opened yet: the CEO opens them after the ADR manager's check (R3).

## What the system learned

- **A verdict isn't a failure.** A review that records "changes" has done its job; the result line must have a word for it, or the model picks "fail" and the PM asks for help with work that's already moving (G31, as G17 for questions).
- **"End" must be last, or nothing may follow it.** The sweep treats a call's "end" as its hand-off, so a field the call writes after it is refused. Either the call's claim lasts until its outcome, or a later field is lost without a word (G32).
- **A brief that says "the job lands your PR" must say who makes the PR.** The session read it as "the job does it". The code should do the routine step itself (G33, R0).
- **A reviewer asked again from scratch finds something new.** Re-reviews should check what they asked for and what changed, or rounds never converge (G34).
- **The live read's search lists labels only.** For a row's body, read the rows by id (`order_id` "3227,3232"), with `to_log` on, one dispatch at a time: the workflow's concurrency keeps one pending run and cancels the rest.
