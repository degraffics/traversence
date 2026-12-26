# tools/dispatch-tests/

Ticket #608's tests: the scheduler's dispatcher (`app/lib/Dispatcher.php`; research/discussions/2026-12-09-batch-stall-and-scheduler.md item 6).

## Index

`r1.php` (release 1, the dispatcher measuring alongside the cron lines: the cron fields, a job's due moment, the night window,
the order (woken first, put-off first, fastest first, ageing), the expiring lock, a measuring run that runs nothing, a running
run with a stand-in runner (the budget, two failures setting a job aside with back-off, one alarm and one ticket, a good run
clearing it), a crash recorded against its job, the real child process (ok, a crash, a kill at its timer); 48 checks on MariaDB).
Run: `DB_HOST=localhost DB_DATABASE=tvtest DB_USERNAME=tv DB_PASSWORD=tv php r1.php <mirror>/sync-app` (the release's app/ laid over it).

`r2.php` (ticket #744, what the switch-over was missing: heavy jobs keep their own time inside the night window and run once a
night; measuring counts a planned job as started, so each plan forecasts run mode; `Dispatcher::check()`, each job's plans
against its cron starts and its longest run against its class's kill timer, ready / longer than its kill timer / not measured,
in one `dispatch_runs` row (cls `check`) each Routine run updates; 26 checks on MariaDB, 7 of them fail on release 1's code).
Run as r1. r1's running section now clears the measuring plan's start first (the plan counts as a start since #744).

`r2626.php` (ticket #2626, the Daily report's late alarm flapping): a class's lock is a lease the live run renews (`Dispatcher::beat()`); a call SIGKILLed mid-job frees its class within `LEASE` (before, Routine stood down for 900 s); its orphaned child's job is never started twice inside its kill window (r2, the CTO's No-go); the call says how it runs and a caught signal as its last line; a job whose own run finished well when the call died takes no strike; 21 checks on MariaDB with real processes (lease and beat shortened to 6 s and 1 s): a child three leases long, a second run refused meanwhile, the longest hold kept (about 40 s). Run as r1.

`r3.php` (ticket #1200, the one scheduler call; decisions/0183 §9): `Dispatcher::callAll()` runs Fast, then Routine, then
Heavy in turn within one total budget (a class's first job keeps its full kill timer) and each class's lock; Lead scores
(`sales_tick`, #13) is Routine, due hourly at :17; staging's refresh, carried on, is Routine (300 s kill); `check()` names the
jobs with no class; a job removed on Scheduled tasks stays off; `Scheduler::toDispatcher()` / `fromDispatcher()` round trip
with a stand-in cPanel (per-job lines removed with their presets saved, put back as they were); `syncLines()` in run mode adds
only the one call; 24 simulated hours of calls, one a minute, miss no due run; 33 checks on MariaDB (about 2 minutes). Run as r1.
r1's "every automatic job has a class" now leaves out `Dispatcher::SELF`; r2's long job is staging_carry_tick at 400 s
against Routine's 300 s (it was 150 s against Fast's 45 s).
