# Hand-off: the scheduler's dispatcher (ticket #608, queue move 1163, item 6)

Source: research/discussions/2026-12-09-batch-stall-and-scheduler.md item 6 (Jason approved building it 2026-12-09).
Session: session_01CXLi5jvspKLumvHD48geMX. Tests: `tools/dispatch-tests/r1.php` (48 checks on MariaDB).

## Release 1: `sched-dispatch-1.zip` (merged in main, PR #2093)

- `app/lib/Dispatcher.php`: three classes (`CLASSES`), each with an expiring lock row (`dispatch_locks`, unix `expires_at`;
  an expired lock is taken over, only its holder unlocks it). `CLASS_OF` lists all 46 `Scheduler::AUTO` jobs: 12 Fast, 28
  Routine, 6 Heavy.
- Each job keeps its own schedule: `dueAt()` = the first moment of its preset's cron fields (Arizona time) after its last
  start (the later of `job_runs` and `dispatch_state.last_start`). Heavy runs once a night from 1:00 am Arizona.
- `order()`: woken first (`wake()`, for events), then the most-deferred, then fastest by measured average (the last 20
  `job_runs`) less ageing (1 s per minute waited). Budget: Fast 50 s, Routine 720 s, Heavy runs until the window ends. The
  first job always starts.
- `start()` runs each job as `php <script>` (`spawn()`, proc_open) under a kill timer: Fast 45 s, Routine 300 s,
  Heavy 1800 s, capped by what's left of the budget. A killed run's open `job_runs` row is closed as `Stopped: …`.
- `result()`: two fails or overruns in a row set a job aside for 10 minutes, the wait doubling up to 6 hours. It raises one
  `ControlAlarms` alarm (`dispatch:<job>`) and one ticket (`GaugeTasks::add`, area:records, the id kept on the job's
  row). A good run clears the strikes and the alarm.
- `crashes()`: a job still marked running whose dispatcher's lock is gone gets a crash recorded against it.
- **Mode**: `job_setup` row `_dispatch` = `measure` (the default) or `run`. In measure mode a run only plans and records
  in `dispatch_runs` (`ran` = the plan with est and waited, `deferred`), and the jobs' own cron lines still run them.
- `Scheduler`: `dispatch_fast` (minute), `dispatch_routine` (15min) and `dispatch_heavy` (new preset `window`: */10, 1–4 h)
  are in JOBS and AUTO, so `Scheduler::sync()` adds their lines through cPanel within the hour (R35).
- `staging-tables.php`: dispatch_state and dispatch_runs are Own; dispatch_locks is Never.

## Release 2: the switch-over, still to build (a fresh session)

1. Read the measurements first: `dispatch_runs` on live (Fast's `ran` within 50 s? which jobs are deferred, and how
   often?). Tune `CLASS_OF` and the kill timers from them, e.g. a Fast job whose average is near 45 s.
2. `Scheduler::toDispatcher(PDO)`: save each live (non-staging) line of the 46 jobs (minute…weekday and command) to a new
   `dispatch_lines` table, remove them through `CPanel::api2('Cron','remove_line')`, mark them in `job_setup` so `sync()`
   doesn't add them back, make sure the three dispatcher lines exist, then `Dispatcher::setMode('run')`.
   `Scheduler::fromDispatcher(PDO)` (Undo): set the mode back to measure, re-add each saved line exactly (skipping a job
   that already has one) and clear the marks.
3. `Dispatcher::cronOf()` reads the saved line's schedule when one exists, so a time changed on the page is kept.
4. `sync()` (change claim): in run mode, never adds lines for `CLASS_OF` jobs.
5. The Scheduled tasks page (`app/admin/sections.php::tv_admin_mod_scheduler`, change claim): a "The scheduler's
   dispatcher" fold at the top (mode, each class's last run, the jobs set aside with their back-off), the button
   "Switch to the dispatcher" (`data-confirm`) and its Undo "Back to one line per job". Each job's line reads "Run by
   the dispatcher (Fast/Routine/Heavy) on its schedule", not "Not set up in cPanel". This goes to the Design reviewer
   (1280 and 390).
6. `Preflight` `site:sched` (change claim): in run mode, ok when the three dispatcher lines exist and the last Fast run
   is under 3 minutes old. `site:jobs` is unchanged: each job still writes its own `job_runs`.
7. Words stay true: each job's description says "every 5 minutes" and so on. Keep them; they still describe the schedule.
   Change `dispatch_*`'s "While it measures" text once it runs.
8. Not in scope, noted: staging's own copies of the jobs (`syncStaging`) keep their lines; they could follow the same
   switch later. TeamRunner wasn't touched; `team_tick` is called as a job like any other. Outside-call timeouts of about
   15 s (item 6) belong to each job's own client (`ServiceHealth` and the like), not the dispatcher; the kill timer is the
   backstop.

## What the system learned

- A job script can `exit()` (`Scheduler::run`'s pause) and registers shutdown functions, so a dispatcher must never
  `require` a job into its own process. One child process per job keeps each job's `job_runs` record and its crash its own.
- `job_runs` times are MySQL `NOW()`; the dispatcher compares in unix seconds through `UNIX_TIMESTAMP()`, the same
  session clock, so neither side guesses a time zone. Schedules match in America/Phoenix, the presets' own words.
- The zip check needs every new table classed in `staging-tables.php` in the same release (R14). Locks are Never; a
  site's own job state is Own.
