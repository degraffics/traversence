# #1126 release 5: parts and schedules (2026-12-12)

Build session: session_01CXLi5i8aho8JzbPBvfYEq8, started by the CEO (session_01CXLi5i9BvotZMgLbweXvpN). Start record: move 10445.
Built on Sync 2026-12-12 13:21 UTC (`0056b3a`, release #580 in it). Sent as `flow-r5-1126.zip` (`build/`).

## What r5 does
- **Lesson of r3/r4 first: a part of a multi-release ticket.** A release.json may say `"more": "<what later releases build>"`.
  `Releases` keeps it as `site_release_settings` `more:<release>`; `GaugeTasks::advance` (`moreAfter`, `PART_LIVE`) keeps the ticket at
  Building (or sets it back from Implementation), clears `rel`, starts no verify, and records "One part is live: <zip>." once.
  The last part, sent without `more`, goes to Confirmation as before.
- **0183's note item 6: Confirm never waits on a schedule.** `TaskCall::jobsNamed` reads `Scheduler::JOBS` keys in the Done when;
  `jobWait` wakes each non-heavy one (`Dispatcher::wake`) and waits on its `job_runs` row after Live (`verifyjob:<id>`, read by
  `waitSweep`), instead of the job's whole period (`recurringWait`). Heavy: Delayed on that named event. In measure mode (until #1200's
  switch) the wake runs nothing; the job's own next run is the event.
- **PRE-STAGE at send (tools, on main):** `send.py` refuses a migration naming a table that `DataMove::GROUPS` moves out of the main
  database (release #578's lesson, R34). Test: `tools/page-audit/test_send_prestage.py` (fails on the old send.py).

## Tests
- e2e step 'flow r5', 4 cases. Live: 30/31 steps, 4 failing. Build: 31/31.
- MariaDB set-up: `apt-get install mariadb-server php-mysql`, `mysqld_safe &`, a user `t`/`t`, `CREATE DATABASE lv_main`; root =
  rsync of `sync-app` plus `handoffs/1126-flow-r3/build/app/migrations` (send.py's own run on the bare mirror fails flow r3's 9 checks
  for want of that migration, the same on live: not this zip's).
- Careful: running the old send.py in a "fails on the old code" test sends for real. test_send_prestage.py calls `send.guard` in-process.

## After r5 goes live (this release's own Live)
- r5's own Releases.php arrives with it, so its "more" isn't kept on its take: #1126 may move to Confirmation once more. Set it back to
  Building (incident, as move 10417). From r6 on, send each part with `"more"`.

## Left for r6 (a fresh session, under 200k)
- **Item 1, first: #1200's switch (the CEO, after r5 live; plan change move 10459; Founder's authority move 10372).** The ticket is
  at Confirmation and its verify waits for the hourly run (about 14:25 UTC). Its Done when ("Lead scores runs every hour") names no job
  key. Steps:
  1. Acting as the escalation role, have #1200's verify run now. It judges what's true: the dispatcher isn't in run mode and the 48 lines
     remain. It fails with that reason, and code moves the ticket back to Building.
  2. At Building the plan owner's new Done when applies: run mode on; one cPanel line; the 48 lines removed, with Undo; the after check
     triggers the one call, and every due job runs and records, `sales_tick` included; the 24-hour watch moves to the live audit after
     Done. (The queue refused the CEO's Done-when change at Confirmation.)
  3. The rework apply ships the switch as a release: a migration setting `_dispatch=run` (`job_setup`, in its own database: R34, find
     it first), plus `Scheduler::sync` placing the one line and removing the 48, with `fromDispatcher` as its Undo.
  4. Add a chain case: a Done when that names no job key (so run-at-once can't apply) is refused by the plan gate.
- Note: this session's brief said "Don't flip the switch". The CEO reads #1200's switch as the ticket's own work, authorized by the
  Founder. Here it ships as #1200's rework release, through its gates, never by hand.
- (g) BEFORE saves its expectations; the AFTER audit checks them on live; Done set only on the AFTER pass.
- (h) The ticket, agent and gate controls (move 10357).
- Claims: `faq.md` by section; check-in on the byte check; the stale-base refusal at PRE-STAGE; Delayed's claim reason
  (`delayed:claim` in `FlowMeasures::CONDS`).
- PRE-STAGE: only in-scope files (needs `in_scope` in main's export, `site-audit/results/build-requests.json`, which lacks it).
- Code-only steps keep moving when plan usage is out (note item 8); the two pools read apart.
- Priority raised and lowered by code on evidence (note item 1).

## What the system learned
- **A ticket built in parts needs the parts named.** Without `"more"` the site can't tell a part from the whole; now the release says it.
- **A Done when that names a job names its event.** The job's key is enough for the system to run it and wait on its record.
- **A "fails on the old code" test must not have side effects on the old code.** Running the old send.py end to end recorded a
  delivery and put a zip in the inbox (removed before commit); tests of send.py's checks call the check itself.
