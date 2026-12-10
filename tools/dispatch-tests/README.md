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
