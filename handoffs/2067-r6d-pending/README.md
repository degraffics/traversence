# #2067 r6d, held for #2033 r3 (2026-12-17 22:28 UTC)

Built on Sync 22:17 UTC (388ac3a); the zip check blocked it on batch-limit-2033-r3's pending zip (DecidingPm.php, TaskCall.php),
and the session manager ruled #2033 r3 goes first. Its TaskCall/DecidingPm claims were released; GaugeTasks::verifyPassed and the
FAQ entry stay claimed. Once #2033 r3 is live and synced: re-claim, apply `r6d.diff` to the newest live copies (R10), re-run
`tools/deciding-pm-tests/r6d_2067_db.php` (24/24 on the build, 15 fail on live) and send `wq2067-r6d.zip` rebuilt.
