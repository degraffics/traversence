# Senior CEO hand-off, 2026-12-23 ~03:40 UTC (state only)

From session_01CXLi5m3MWjBp6DLp44FdJm. How to work with Jason: `senior-ceo-2026-12-18.md` §1. Weekly plan reset 2026-12-23 01:00 UTC.

## Live since 2026-12-19b
#829 lost calls are sent again (90 min, twice) · #830 no dead ends (decisions/0184 note 2026-12-23): every stop hands off to a running
task (PM, CEO, then an alarm), `support_move.py cannot`, build tasks by the site's release job, the watchdog on the clock's sweep,
release Live finishes linked support tickets' release tasks. Test: tools/support-step5-tests/no_dead_ends.php (MariaDB).

## Jason's orders (2026-12-23)
"Build it, no half solutions. And then move the queue to zero, before bringing old queue work over." The queue now runs itself; watch
that every open Support ticket reaches Resolved/Closed. Only then the rolling migration (#2334: 10 old tickets at a time, the next 10
when those close, no session) is built and turned on.

## Open
#2328 (tier vs priority: time raises priority, never tier; a task session edited 0184 §2 at 03:27 UTC, check it reads right) ·
#2330 display (Design first) · #2332 queue-file gate · #2333 progress wheel · #2334 migration · r4a/r4b/r5f/route each fail one check
that fails the same on the live copy (pre-existing).
