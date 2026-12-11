PLAN:
- Cause for both tickets: a staging sign-in request that never reached staging, not a real access loss. #369's viewer sign-in hit a socket hang up on session.php, and #380's ops-staff sign-in lost its context in staffIn. Neither release touched sign-in. The fix is ba-signin-284 (handoffs/ticket-284-staging-signin.md). The causes themselves are written on the ticket by the apply session (a ticket note, not a file change here).
- #369 resend: app/migrations/2026-12-02_task_seed_10.sql is a new file. Its content is not given anywhere in what I can see: no seed list, no SQL, no table or column names for task_seed_10. Writing it would mean inventing the seeded tickets, which R3 forbids, so I give no CHANGES for it and ask under QUESTIONS.
- #380 resend: I was given the live bytes of app/lib/GaugeTasks.php, app/lib/staging-tables.php and website/api/queue-pull.php, but not the bytes of the build that #380 carried. The brief says to byte-compare each to the live mirror and carry only what differs, and I cannot do that comparison. If live already holds the same bytes, the right outcome is "superseded by the live release", not a resend. Changing the files blindly would risk a no-op or a regression, so I give no CHANGES for them.
- Assumes: the 'replaces' link is made by the resend (the queue move's new.replaces, applied by QueueReview::replaceInto), not by a code change in these files.
- Assumes: the before-and-after check and the test under tools/piece3-tests/ are written and run by the apply session.

FILES:

CHANGES:

QUESTIONS:
- What is the content of #369's change (the build that added app/migrations/2026-12-02_task_seed_10.sql)? I need its SQL, or the list of tickets it seeds, to write the migration (safe twice, with data_reason on any UPDATE/DELETE).
- What are the bytes of the app/lib/GaugeTasks.php, app/lib/staging-tables.php and website/api/queue-pull.php that #380 carried? Without them I cannot tell whether live already holds them (record #380 as superseded by that live release) or what differs (carry only that).
