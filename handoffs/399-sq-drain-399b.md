# Hand-off: support #399, release sq-drain-399b (the concurrency cap; the pause lifted)

From session_01CXLi5kMCXnnTmjFzRDVhLu (builder of sq-drain-399, PR #3099), handing off at 237k context (R6) before starting 399b.

## The ask (the session manager, 2026-12-31 ~18:59 UTC, citing Jason's ruling recorded on #399)
Lift the 12-25 pause and run session work on any ticket in queue order, at most 6 at once, inside the AI cap. Build as a second
release `sq-drain-399b`, after `sq-drain-399` (PR #3099, in Release & QA's build gate; build on its branch `claude/sq-drain-399` or after it merges):
1. A concurrency cap of 6 in `SupportRun::startReady` and every path that starts a session or a build job; count Running (and sent,
   not yet confirmed) session tasks; hold the rest Queued in queue order. One constant or setting, with its reason.
2. Remove `app/data/support-paused.json` (or turn it off), citing the ruling. Verify the ruling's move on #399 first (R20).
3. Keep the full stop working (an empty allow list still holds everything).
4. A test: a 7th task is held and starts when one finishes, on that event (R38).
5. R36: if the AI cap's budget is spent, hold.

## What the code is (live mirror, Sync 2026-12-31 18:46 UTC)
- `sync-app/lib/SupportRun.php`:
  - `startTask` (via `onTask`, under a per-task GET_LOCK) is the one door. Code-settled tasks first (`runCode`, `answeredBy`,
    the Diagnostic, a delivered reply). After sq-drain-399 the pause check comes after them (`held()`, `CODE_TRIED`). Then the paid routes:
    `toBuildJob` (action build), `toSession` (SESSION_ACTIONS), and `toBatch` from `toSession` when `UsageMeter::planOut`.
    **Put the cap check right before those three**, so code work is never capped.
  - `toSession` sets `call_id` (`st-<task>-<ymdHis>`) and leaves the task Queued until `onStarted`. So "in flight" = Running, plus Queued
    with `call_id <> ''` and `next_step LIKE 'Queued: sent to its session%'` (`SENT`). Count both, or a burst overshoots.
  - Callers that start runs: `startReady` (sweep, passTurn), `rerun`, `watchdog` (the runner-active requeue), `lostCalls`/`reclaim`
    (retries), `afterResolved`/`afterDone`, and `SupportQueue::addTask` → `onTask` at once. A cap inside `startTask` covers them all.
  - A held task needs a next_step that `startReady` will select again: it must not start with `waiting for ` (that is excluded), and its call_id
    must be ''. E.g. `Queued: waiting its place: 6 runs at once (…)`. Name the constant, e.g. `RUN_CAP = 6`, with Jason's ruling in its comment.
  - **The event (R38):** when a session task ends (`onStarted` → Running; finish in `applyActions` task_done / `onCannot` / `block` / build
    finish `onBuildAnswer`, `BuildJob` finish), call `startReady($pdo, 0, <free slots>)` so the next in order starts at once. `startReady`
    orders by `t.id`; change it to queue order (`ORDER BY k.priority, k.tier DESC, k.due_at, k.id, t.id`, as `codeReady`).
  - The pause machinery: `pause()`, `paused()`, `pauseSql()`, `advance()` (the turn) and `SupportQueue::passTurn`. With the file gone, `pause()` is
    null and all of these are no-ops. Keep the code: the full stop still works by restoring the file with no allow list (0184 §1's note, item 3).
- R36: check the plan and the AI cap before a start. `UsageMeter::planOut` already routes to Batch; Batch is capped by `BatchRun`/`AiClient::allow`.
  If neither the plan nor the budget allows it, hold it (next_step says so). Grep `AiClient::allow` and `UsageMeter` for the month's cap read.
- `Scheduler::JOBS['support_tick']` (5 min) is only the backstop (`SupportQueue::tick` → `SupportRun::sweep`).

## Release mechanics that worked for sq-drain-399
- Tests on a copy: `cp -r <mirror>/sync-app <scratch>/site/app`; MariaDB from apt (`apt-get update; apt-get install -y mariadb-server`,
  `mysqld_safe &`, user tv/tv on 127.0.0.1, db lv_main). Run `php tools/support-step5-tests/<t>.php <scratch>/site/app`.
  Many suites fail on the unchanged code too, so diff the results before and after your change. Do this with the pause file both present and removed.
- release.json needs `ticket`, `scope` (paths), `evidence`, `tests`, and a `done_when` list: each item has `what`, plus `test`, or `page` + `shows`
  with page/account/width/element/expected/stage/tool (`live-read:support`). A removed file needs `"drops"` in the handover json and the
  Tier 4 Prior Ruling Check (R3), or ship the file emptied/off instead. Check this with Release & QA.
- Never write `send.py` in a command (the hook refuses the whole command). Use `python3 tools/page-audit/release_send.py preflight --mirror <mirror>`
  on the branch with `releases/handover/<stem>.zip` and `.json`.
- Claim first: `checkout.py claim "app/lib/SupportRun.php::<fns>" --change --ticket 399 …` (this session's claim on startTask and sweep lapses or is released at Live).

## What the system learned
- A pause that holds tasks before code can settle them stops even $0 work, and the queue's SLA clock then escalates what nobody could pick up.
  sq-drain-399 fixed this at the cause: code runs first, and the pause holds only runs.
- "16 running" on the queue page was the pause's together list (15) plus its one turn, not a cap in code.
- With no pause, `startReady` had no concurrency limit (50 tasks a sweep, each a session). 399b's cap must land before, or with, the file's removal.
