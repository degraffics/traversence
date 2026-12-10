# Hand-off: the dispatcher's switch-over, what it was missing (ticket #744; #608 consolidated into it)

Source: item 6 of research/discussions/2026-12-09-batch-stall-and-scheduler.md (Jason approved 2026-12-09); release #450
(`handoffs/2026-12-09-sched-dispatch-608.md`, the dispatcher measuring). Session: session_01CXLi5itj48zyBVMLyuGDqK.

## Decision (recorded on #744, 2026-12-10): part 2 not safe yet

Live reads 2026-12-10 10:01–10:09 UTC (dispatch_runs #500, 948, 959, 1011, 1027, 1029–1031 of 1031; Scheduled tasks):
- Measuring never counted its own plan as a start, so each run planned the same jobs again: the six Heavy jobs in every
  10-minute Heavy run from 1:00 am; staging_carry, system_start and staging_publish every minute ("8 days late"). The plans
  could not be compared with what cron ran.
- Kill timers were never checked against measured times: staging_carry_tick averages 147.5 s against Fast's 45 s kill.
- The Heavy rule ran every heavy job at 1:00 am, moving staging's nightly pass from 2:13 am.
- No run deferred anything. Cron still runs 15 lines on the old spread (batch_tick */17, founder_mail */16, mail_sync */18,
  control_tick every 15 min, …), and pay_wait_tick, moments_tick and listing_messages_tick missed their :17 starts: the case
  for the switch stands.

## Release: dispatch-ready.zip (only what was missing; still measuring)

- `Dispatcher::tick` (measure mode): a planned job's `last_start` is set, so the next plan forecasts run mode.
- `Dispatcher::dueAt` (heavy): a heavy job whose own schedule falls in the window keeps its time (staging_night_tick 2:13 am);
  the 6:13 am daily ones start at the window's opening, once a night.
- `Dispatcher::check()`: per job, since the check began (job_setup `_dispatch_check`): planned (dispatch_runs), cron starts and
  failures (job_runs), average and longest of the last 20 finished runs against its class's kill timer: `ready`, `longer than
  its kill timer`, `not measured`. One dispatch_runs row, cls `check` (ran = the lines, deferred = the jobs not ready, note =
  the summary), updated by every Routine run. Live read: `rows`, table dispatch_runs, then that row's id.
- Tests: `tools/dispatch-tests/r2.php` (26), `r1.php` (48).

## Next (a fresh session, the switch-over: the rest of the 608 hand-off's release 2 list)

1. Live-read the check row after a night (Heavy) and a day: every Fast and Routine job `ready`; the not-ready ones stay on
   their own cron lines at the switch (or their kill timer becomes a Thresholds setting, suggested for Tier 4 on #744).
2. Then `Scheduler::toDispatcher` / `fromDispatcher` (Undo), `sync()` in run mode, the page's fold, Preflight `site:sched`,
   as listed in the 608 hand-off. Mind Scheduler.php's claims (corrections-1.zip held `run` on 2026-12-10).

## What the system learned

- A measuring mode must simulate its own effect (here, a job's start), or its plans can't be compared with reality.
- A bound set per class (a kill timer) needs a check against what each member measures before it acts on them.
