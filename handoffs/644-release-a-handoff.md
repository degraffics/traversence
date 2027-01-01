# #644 Release A (sm-queue-six-a-644): hand-off, 2027-01-01 21:25 UTC

State: handover zip `releases/handover/sm-queue-six-a-644.zip` (sha256 0447203…) on PR #3184 got CTO No-go (move 4812) and design changes (move 4811). Built on Sync 2027-01-01 18:48 UTC; claims released. The zip's `app/lib/SupportRun.php` is the full built file (diff against the mirror: alertMove, foldAlertTickets, one call in fromGit).

Left to fix:
- 4812: `SupportRun::foldAlertTickets` re-merges a ticket after its Undo of merge on the next ping. Pointer: skip a ticket whose thread has a "Merge undone:" line (SupportQueue::unmerge writes it), and add that to test (6) in `tools/support-tests/test_move_fail_no_ticket.php`.
- 4811: FAQ `app/ui/faq/180-work-queue/0188-…` and the fold's merge note cite #407: use #644.

What the system learned: the failure-is-a-ticket door refuses a changed ControlAlarms::raise call with no ticket event beside it, so the one-alarm-per-ticket guard sits in front of the live call unchanged; a failure folded into its own ticket is not a ticket event by that rule's regexes.
