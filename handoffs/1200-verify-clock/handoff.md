# #1200's verify that never started: the job wait's clock (#1126 r5 fix), 2026-12-12

Escalation for the CEO on #1200 (Critical). Release #584 went Live 15:42 UTC; by 16:40 no verify call had started.

**Cause (read on live through live-read.yml, read-only).** #1200's Done when names `scheduler_call` and `sales_tick`, so its verify
waits in `TaskCall::jobWait` for each to run after Live (live moves 17574, 17580). Both ran (scheduler_call every minute from ~16:08
UTC, sales_tick 16:17 UTC). `job_runs.started_at` is written with `NOW()`, the host database's Arizona clock (job_runs 74572:
`09:43:01` = 16:43 UTC), while jobWait compared it with `gmdate(Live)`: no run counted until ~22:40 UTC. Not the proving set (#1200
is in it, and Critical passes the gate) and not the PM's half-hourly cadence: the wait itself never ended. scheduler_call, in no
Dispatcher class, was also said "heavy".

**Fix** (`one-call-verify-clock-1200.zip`, ticket #1126, whose r5 jobWait is): compare `UNIX_TIMESTAMP(started_at)` with Live's Unix
time (as `Dispatcher::measure` reads job_runs); `Dispatcher::SELF` jobs are never heavy or woken, and while the one call is off no
scheduler_call run is awaited (R26). Test: `tools/batch-tests/e2e_chain_test.php` step `flow 1200` (database clock at -07:00):
live 3/3 fail, build pass; `flow r3` fails the same on both (pre-existing).

## What the system learned
- Any table written with `NOW()` (job_runs, and others made by `Scheduler`) is in the host's Arizona clock; compare it in SQL
  (`UNIX_TIMESTAMP(col)`, `NOW() - INTERVAL`) or against `UTC_TIMESTAMP()`-written columns only, never with a PHP `gmdate()` string.
- The chain test now runs one step with the database session at `-07:00`, so a UTC-only assumption fails in the test, not on live.
