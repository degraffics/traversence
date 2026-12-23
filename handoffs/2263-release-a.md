# #2263 Release A: the task contract (hand-off, 2026-12-23)

From session_01CXLi5mGCwRe24fGvwRWpx3 (builder). The model is Jason's, approved 2026-12-23 ~16:50 UTC (decisions/0184 §5's note; Planning Go, move 20636).

## Live
**A1 = `task-contract-a1-2263.zip`, release #832, live and byte-checked (PR #2816).** It covers items 1-3 and 7.
- `SupportRun::packet(task)`: the ticket, the step, the files the task names and the tools. Also `packetJson`, `packetText` and `doneWhenOf`.
  - The ticket: its request, current Done-when, tier, priority, full thread, rulings and earlier task results.
  - The step: action, owner, inputs, output form, size, time allowed and completion test (`STEPS`).
  - The files: the site's own copy for `app/`, `website/` and `trvgo/`, and DocsRepo for the docs repo.
  - `toSession` sends it as `client_payload.packet`, and `support-task.yml` writes it to `support-packet.json`. `toBatch` puts it in the prompt.
  - A missing input refuses the start with its reason.
- The return contract: `support_move.py result <task> --ticket --outcome done|nogo|question --evidence --actions '<json>' [--to --question] --session`.
  - It commits to main itself (`checkout.commit_to_main`), so `n` is taken on main's copy.
  - The old done and cannot forms still work.
- `SupportRun::applyActions` is the one applier, for set_field (done_when or tier, with a cite), ruling, task_add, task_withdraw, task_done, move, reply and release.
  - It is used by `api/support.php` (task_add, task_done and the new `actions` act), the code runner in `onTask`, `onBatchAnswer` (its optional `ACTIONS:` line), `onBuildAnswer` and `fromGit`.
  - Every action gets an `Applied (…)` or `Refused (…)` thread line.
- `SupportRun::applyResult` handles the result move: done finishes the task, nogo goes to `onCannot`, and question stops the task with one question and makes one task for the named owner.
- `fromGit` raises an alert on the move's ticket, once per move, for:
  - a move with no `n`;
  - an `n` that another move in the file also holds;
  - an `n` already applied for a different task;
  - any refused move, including a task_done that left the task unchanged.
- `Withdrawn` is a task status. `support_tasks.status` is widened to VARCHAR(12) and `support_tickets.done_when` is added, both in `ensureTaskColumns`, guarded by information_schema.
- `SupportIntake::takeDoneWhen` keeps the Work ticket's current Done-when on the support ticket.

## A2 = `task-states-a2-2263.zip` (PR #2818): live and byte-checked as release #833
From session_01CXLi5mz (builder). Items 4-6.
- 4. True states: `SupportQueue::TASK_STATUSES` = Queued, Running, Done, No-go, Withdrawn.
  - A session call is Queued with its call ("Queued: sent to its session (call …)") until the run's own first step (`support-task.yml`: `support_move.py started <task> --ticket --call --run`) reaches `SupportRun::onStarted` through `fromGit`: only the call the task holds makes it Running.
  - The Batch API's accepted job (toBatch, toBuildJob) is its confirmed start: Running at once. A wait for an event (a release's Live) is Queued with "waiting for …".
  - `agentLine` shows the true state; while paused, any Queued task shows "Queued: the support queue is paused: …".
  - `ensureTaskColumns` moves pre-A2 rows once (Open, Working → Queued; Blocked → No-go; a Working row's call is named as never confirmed), sets the default to Queued and adds `tries` (guarded, safe twice; data_reason in release.json).
  - A sent task no longer picks an Incoming ticket up; its confirmed start does (derive's picked_up reads Running, Done, or code's wait).
- 5. The stop rule (`SupportRun::block`): a No-go or a timeout runs again once at most (`RETRIES` = 1, `tries`), then `handOff` asks ONE question to `HAND_OFF[0]` (the Project Manager) through the applier's new `question` action. No task is made; nothing re-hands it.
  - Timeouts: `lostCalls` (a call older than 90 min that never started, Queued, or never answered, Running) and the watchdog (a wait past 24 h).
  - The owner answers with Run (`rerun`: tries reset), a typed action or a withdrawal. A result's `question` outcome uses the same action, with no task.
  - Legacy: "Resolve task #N" tasks made before A2 still run their parent again when done (`afterResolved`); the watchdog asks the question of any No-go that asks none. `noRunner` goes straight to the question.
  - If the question can't be applied: an alarm (`alarm`), asked again after 24 h.
- 6. `SupportQueue::apply`'s `time_exceeded` raises priority one level (stops at Critical), never the tier; the line says "(now Critical; the tier stays II)". A person's Escalate still raises the tier.
- FAQ: 0020's time-allowed answer corrected; new `app/ui/faq/180-work-queue/0040-support-task-states.md`.
- Tests (MariaDB, mirror 0d654e1 + the zip, pause file left out of the copy): new `tools/support-step5-tests/task_states.php` 37/37 (c, d, e and the row move). Rewritten: no_dead_ends 22/22, lost_calls 4/4. Updated to the new states: task_contract 31, r5 45, r5f 40, r5h 9, r5t 58, test_support_batch_lane 7, test_support_pause 6, test_support_move_result.py. Unchanged and passing: api 50, page 36, r5c 9, r5d 13, r5g 6, r5i 16, ticket 27, step3 gate 100 and page 26.
- These fail the same on the live copy and are not counted: engine 1, r4a 1, r4b 1, r5a 1 (3 on live), r5f3 4, related 1, route 1.

## Not built
- A reply box on a No-go's question (the answer is now Run, a typed action or a withdrawal). Suggest a change to 0184 §5 (see `handoffs/2263-a2-map.json` gaps).

## Not verified
- The site's behaviour live: the pause (`app/data/support-paused.json`) holds every run, so no task has been sent, started, retried or asked a question on live.
- The `support-task.yml` packet step and A2's new start step (`support_move.py started`) in Actions: the workflow is disabled. Whether a push from Actions' token reaches the site's ping as quickly as a session's push is not checked.
- The old rows' move on the live database (it runs on the first SupportQueue::ensure after the release).
- The ticket page at 1280 and 390 with the new chips (Design reviewer).

## What the system learned
- A2: GitHub's 204 for a repository_dispatch only says the call was taken. A task marked Working on it can sit for days with no run (19 Dec). A state is only true when the runner itself reports it: the run's own first step now sends the start.
- A2: a sent call that stays Queued no longer picks an Incoming ticket up, so tests that counted a ticket's lines around a move now also see the playbook's own lines. Count the actor's lines (task_contract.php does now).
- A2: the stop rule needs a count kept on the row (`tries`). Counting thread lines ("Sent again") breaks once lines are reworded.
- A2: a PHP `// comment` put at the end of a line that holds more code swallows that code. Run `php -l` after each scripted edit.
- `releases/support-moves.json` holds a move with no `n` (task 131, st-131-261223075837). `fromGit` filtered it out in silence, which matches the "re-recorded" moves of 2026-12-23. The cause was `n` being computed locally by each session and then pushed. A1 alerts on it, and `support_move.py result` now takes `n` on main.
- The support tests can't run on a copy that holds `support-paused.json`: no runner starts, and 20+ checks fail. Run them on a copy without it; `task_contract.php` says SKIP when it finds the file.
- PHP resolves `__DIR__` through symlinks, so a symlinked test copy still reads the mirror's files. Copy the tree instead.
- The `api.php` test needs a database user with no password. Its stub Database passes `""`.
- send.py's FAILURE-IS-A-TICKET check reads per block. The `SupportIntake::receive('system', …)` call must sit in the same braces as the `error_log` or `ControlAlarms::raise` call.
- The map's `search.found` entries must be bare paths (or `path:fn`), with no notes in brackets.
- These fail the same on the live copy and are not counted: engine 1 (no `app/migrations` on live), r4a 1, r4b 1, r5a 3, route 1, related 1, ticket 3.
- Test harness: `tools/support-step5-tests/task_contract.php <copy>/app`, with `MYSQL_TEST_DSN='mysql:host=127.0.0.1;dbname=lv_main'` and a passwordless user.
