# #644 Release A2 (sm-queue-six-a2-644): hand-off, 2027-01-01 21:40 UTC

State: handover zip `releases/handover/sm-queue-six-a2-644.zip` (sha256 fe5bafc944e4c8d2a4e2ec373e008d5e244a79046152983c8f3f026aafab6091) on PR #3184 replaces sm-queue-six-a-644 (withdrawn from the branch). Built on Sync 2027-01-01 21:22 UTC (SupportRun.php unchanged since 18:48). Gates needed again: planning, design, build, CTO tier4.

Fixed:
- CTO No-go 4812: `SupportRun::foldAlertTickets` skips a ticket whose thread has a "Merge undone:" line (SupportQueue::unmerge writes it), so Undo of merge sticks. Test (6) in `tools/support-tests/test_move_fail_no_ticket.php` pings after the unmerge and proves it stays unmerged (fails on the first zip, passes now).
- Design changes 4811: the fold's merge note, its comments and FAQ 0188 cite #644.
- Release & QA 4813: the fold reads the open Alert tickets 200 at a time by id (up to 50 pages), so ones that stay never hide later ones, and follows a chain past that window by reading the ticket it names.

Tests: test_move_fail_no_ticket.php 19/19 on the fix (12 FAIL on live, 2 on the first zip); task_contract.php the same 3 FAILs on live and the fix.

What the system learned: a data fix that runs on every ping must honour its own Undo: whatever the Undo writes (here "Merge undone:" on the thread) is the fold's stop mark, and the test proves it with a second ping after the Undo, not only the Undo itself. A fold over a LIMIT window pages by id, or the rows it leaves hide the rest forever.
