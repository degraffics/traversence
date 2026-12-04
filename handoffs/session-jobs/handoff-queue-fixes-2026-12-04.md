# Hand-off 2026-12-04: collation fix and the queue's truth (Jason's ruling, 16:30 UTC)
1. collation-fix.zip (StagingSync::passTable, COLLATE utf8mb4_unicode_ci both sides; tools/staging-tests/collation.php) and queue-truth.zip (#368: QueueDispatch::sweep on events and the drain, drafts chased after 1 h, Today's batch removed; tools/queue-dispatch-tests/sweep.php) are in releases/inbox/ via send.py.
2. Both tests are source checks (no MariaDB in this session); Tier 4 Release & QA review is the site's job per 0182. Not done: 'Ask the PM' ticket (needs design).
3. Next: confirm both go Live and the nightly pass runs clean; then archive this session.
