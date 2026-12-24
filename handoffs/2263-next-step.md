# #2263: every support ticket state has its next step queued by code (release next-step-2263.zip)

The finding of Jason's one-ticket run (2026-12-24, #2263 move 20668: "unpause only one ticket to see it the system fixes it"; only ticket 2 on the
pause's allow list, release #838). From session_01CXLi5mEDsutj7vJcoqUXXx (builder). Built on Sync 2026-12-24 13:44 UTC (mirror 406360e).
Map: `handoffs/2263-next-map.json`. Release folder: `handoffs/next-step-2263/`.

## Why ticket 2 stalled (the live read, run 51596704797, 13:38 UTC)
Ticket 2 was Escalated (the clock's time escalation), its playbook verify task No-go, the Done-when changed at 13:29 UTC (move 243), and task
#181 "Answer the escalation" Queued on call st-181-261224131501 with no run. Three causes, all in the machine:
1. **Unread left no task.** `SupportRun::applyVerify`'s Unread branch only wrote "the status stays …; Next: …": no task, no owner (move 240).
2. **A Done-when change queued nothing.** `applyActions`' set_field wrote the field; no code sent a Verify for the new items (move 243).
3. **A call to a disabled runner.** The watchdog's call st-181 went out at 13:15:01 UTC; support-task.yml was enabled at 13:15:34. GitHub
   answers 204 to a repository_dispatch whatever the workflow's state, so no run started; only the 90-minute lost-call timeout would catch it.

## What it does
- **A Done-when change on a ticket past Building queues a Verify** (`nextVerify`, called by set_field done_when and its Undo): sent at once
  when the ticket is in Verifying, or in Resolving with no build or release task open and its release done or a Verify already sent. Otherwise
  queued, said once on the thread with what it waits for: the ticket being back in Resolving or Verifying (`SupportQueue::after` sends it on
  that move), the call that is reading the old Done-when (`applyVerify` sends it when that call's results come; those results are kept as
  evidence only), or support-live-read.yml being on.
- **An Unread item is one task to the role that reads it as a person** (`unreadTasks`; #2162's rule, `TeamRunner::auditReader`: the playbook's
  verify owner, the Operations & Reconciliation Manager): action verify, sent to its session at once. An open task for the same item is kept;
  one whose item is no longer Unread ends. When every Unread item has its reader's Go (and the rest were Go by code), the round passes through
  the engine (`afterRead` → `passVerify`, B2's own path); the next code round ends the reader tasks it settles.
- **The stop rule throughout:** a reader's No-go runs once more, then ONE question to the Project Manager (`block`, unchanged); a Verify that
  can't start runs once more, then ONE question and an alert (`alertMove`); never a third start.
- **Never a call no run takes:** `toSession` and `verifyNow` read the workflow's state first (`AuditClock::workflowState`, `runnerOff`); a task
  stays Queued with no call and the reason (no try spent), and the sweep sends it once the workflow is active.
  *Replaced in part by #2379 (Done-when 1, PM move 20967): a task whose workflow is off is raised at once as No-go, "no runner for <role>", owner the session manager; the watchdog runs it again (its tries kept) once GitHub says the workflow is active.*
- **The catch-up** (`nextSteps`, in the watchdog, allowed tickets only): a Done-when changed after the last Verify and an Unread round with no
  reader task are found and acted on. This is what moves ticket 2, whose events came before this release, with no hand push.
- A second Verify in the same second gets its own call; a call's item lines count as its answer (`verifyOpen`). FAQ 0060 updated.

## Tests (MariaDB 10.11, live mirror 406360e + this zip, a copy without the pause file)
New `tools/support-step5-tests/next_step.php` 26/26. Updated `b2_verify.php` 31/31 (Unread now makes the reader task). Unchanged and passing:
task_contract 31, task_states 37, no_dead_ends 22, lost_calls 4, r5 45, r5d 13, r5f 40, r5g 6, r5h 9, r5i 16, r5t 59, b1_actions 35,
ticket_true 15, pause_allow 12, ticket 27, page 36, api 50, test_support_verify_ticket.py 17. r5c needs `releases/support-intake-map.json`
at the repo root: the same on the live copy, not counted.

## Not verified
- Nothing live yet. After the byte check, ticket 2 should show a "Verify sent by code" line from the catch-up or from its move back into
  Verifying, then Resolved or a named next owner. The reply guard still holds: a ticket reaches Resolved only with a delivered reply.
- Task #181's call st-181 will hit the 90-minute lost-call timeout (about 14:45 UTC) and be sent once more by the stop rule; that is the
  existing path, unchanged.

## What the system learned
- GitHub's 204 for a repository_dispatch says nothing about the workflow: a dispatch to a disabled workflow is accepted and starts no run. A
  sender reads the workflow's state first (`AuditClock::workflowState`).
- A verdict that is "nobody's" (Unread: "the machinery's, never the ticket's") still needs an owner: a state with words and no task is a dead
  end. Every verdict now maps to a task, a move or one question.
- A change to what decides a ticket (its Done-when) is an event: whatever reads it must run again, or the ticket waits on nothing.
- PHP arrow functions capture by value: a test helper that reads a list the test keeps appending to must be a `function () use (&$x)`.
- A support test run against a symlinked copy writes its stand-ins (Database.php, Access.php, bootstrap.php) into the mirror itself: copy
  with `cp -rL`, and `git status` the mirror before trusting it.
- Two Verify calls for one ticket in the same second shared one call id (`sv-<id>-<ymdHis>`), so the second's results were refused as
  "already applied".
