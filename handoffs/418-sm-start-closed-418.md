# #418 sm-start-closed-418 (builder record)

Builder: session_01CXLi5iHU1Bmf1H7bevmmLE (the CTO's builder; start move 2276). Tickets: support #418 `sm-start-closed-ticket` (move 1789, from
Release & QA's advisory on sq-settle-407 r2, move 1787) and the CTO's advisory on #407 (move 2170, Tier IV Go on sq-decide-407d). Built on
Sync 2027-01-01 03:29 UTC (1e787df; releases #939, #942, #943, #945 live). Handover: `releases/handover/sm-start-closed-418.zip`.

## What it does

| Ask | Where | Test |
|---|---|---|
| The send re-reads the ticket under the same row lock and stands down if closed or merged | `SupportRun::claimCall` (one transaction: `goneWhy` locks the ticket's task rows FOR UPDATE, the rows `SupportSettle::stillFree` locks, and reads the ticket's status and `merged_into` again; the task read again; the call written), called by `sendSession`, `toBatch` (before its submit; the call taken back on a refusal) and `sendBuildJob` | `settle_by_code.php` §9: closed between the read and the send, merged (the reason names the keeper), the clock never sends it, an open ticket sent as before, the send waits on a close's uncommitted lock and then stands down |
| The start does the same | `SupportRun::onStarted` (the same lock and read; a closed or merged ticket: no Running, the call taken back, `freed`); `packetFor` refuses a closed or merged ticket | §9: no packet once closed; the start stands down with its reason; an open ticket's start is Running as before |
| A stand-down is recorded | the task: Queued, no call, `STOOD_DOWN` ("Queued: stood down: its ticket was closed … nothing was sent"); the thread: "Stood down: … was not sent …" / "… did not start …" | §9 |
| After an Undo of a decide task or a settle line, the thread line points to Run or Escalate as a button that does it (R23, R26) | `SupportRun::undo` → `undoNext` (the Diagnostic the decide task was for, else the ticket's newest No-go task; else Escalate) → `pointNext` (support_thread.evidence `{"next_step": …}`; a merge's on a line of the ticket that came back); `nextOf`; the ticket page draws Run (`data-st=trun`, `SupportRun::rerun`) and Escalate (`data-st=esc`) on the line, greyed with the reason where they can't act | `no_dead_ends.php` §11 (the decide Undo, and Run does it); `settle_by_code.php` §1–3 (merge, close with a stopped task, close with none) |

Staff words changed: the Undo's line (decide task and settle lines), the "Stood down" lines and the task's next step, FAQ 0040 and 0180.
Renders (`next_shots.php` + `.mjs`, 14/14): `handoffs/418-start-closed/undo-decide-{1280,390}.png`, `undo-escalate-{1280,390}.png`,
`stood-down-{1280,390}.png`.

Tests on MariaDB 10.11, fresh database each, against the work copy (live mirror + the zip): settle_by_code 66/66, no_dead_ends 78/78,
run_cap 22/22, settle_work 54/54, queue_turn 62, sweep_starve 10, task_contract 31. On the live copy the new checks fail (no `nextOf`,
no `beforeClaim`). Zip check as this session: clean, 4 files, nothing dropped. map_check Go. php -l clean; nothing past PHP 8.0.

## What the system learned

- A row written in autocommit just before an outside call (the task's call id) is a race with any transaction that reads it: the write and
  the status it depends on belong in one transaction under the lock the other side takes.
- Two lock orders already exist (a close: tasks then ticket; a merge: tickets then tasks). A third path that locks the tasks and only reads
  the ticket (no lock on it) serializes against both without a deadlock; in REPEATABLE READ the plain read after the locking read sees what
  the other side committed.
- An Undo that leaves a question with no runner is a dead end unless its own line carries the next step; the line's evidence is where a
  button reads it from, not its words.
