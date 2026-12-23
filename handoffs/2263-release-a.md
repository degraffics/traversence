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

## Not built: A2 (a fresh session)
- 4. True states: Queued (with its reason), and Running only once the run's start is confirmed. Today `toSession` still sets Working at dispatch.
  - Plan: a `support_move.py started` event, sent from the first step of `support-task.yml`.
  - Rename Open, Working and Blocked to Queued, Running and No-go across SupportRun and SupportQueue, the console page and the tests. That rename is large: size it.
- 5. The stop rule: a No-go or timeout retries once at most, then ONE question to a named owner.
  - `handOff`'s chain (PM, then CEO, then an alarm) and its "Resolve task #N" chains are still live.
  - `no_dead_ends.php` encodes that chain and must be rewritten with it.
- 6. The clock raises priority, never tier: `SupportQueue::apply`'s `time_exceeded` still sets tier+1 (`tick`, around line 1015-1021).

## Not verified
- The site's behaviour live: the pause (`app/data/support-paused.json`) holds every run.
- The `support-task.yml` packet step in Actions.

## What the system learned
- `releases/support-moves.json` holds a move with no `n` (task 131, st-131-261223075837). `fromGit` filtered it out in silence, which matches the "re-recorded" moves of 2026-12-23. The cause was `n` being computed locally by each session and then pushed. A1 alerts on it, and `support_move.py result` now takes `n` on main.
- The support tests can't run on a copy that holds `support-paused.json`: no runner starts, and 20+ checks fail. Run them on a copy without it; `task_contract.php` says SKIP when it finds the file.
- PHP resolves `__DIR__` through symlinks, so a symlinked test copy still reads the mirror's files. Copy the tree instead.
- The `api.php` test needs a database user with no password. Its stub Database passes `""`.
- send.py's FAILURE-IS-A-TICKET check reads per block. The `SupportIntake::receive('system', …)` call must sit in the same braces as the `error_log` or `ControlAlarms::raise` call.
- The map's `search.found` entries must be bare paths (or `path:fn`), with no notes in brackets.
- These fail the same on the live copy and are not counted: engine 1 (no `app/migrations` on live), r4a 1, r4b 1, r5a 3, route 1, related 1, ticket 3.
- Test harness: `tools/support-step5-tests/task_contract.php <copy>/app`, with `MYSQL_TEST_DSN='mysql:host=127.0.0.1;dbname=lv_main'` and a passwordless user.
