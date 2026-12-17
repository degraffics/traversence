PLAN:
Assumes: Releases::fromGitLocked passes `self::planOf($data)['more']` straight to a `?? ''` read, then keeps it only if `is_string`, so a boolean "more" never reaches the `more:<id>` setting; GaugeTasks::moreAfter reads that setting. I did not need its body for the fix.
Fix: add a pure Releases::moreOf, which turns a boolean, number or list "more" into a non-empty string. fromGitLocked uses it, so the setting is stored and GaugeTasks::advance treats r2d as a part, not the last.
Scope: only the Releases.php half of the "more" defect (r2e's first line). The send.py refusal and r2e's other items (repeats, watched conditions, guards, failed runs), r3, r4 and r5 are not done here. The files for send.py and tools/ were not given, and the other sections were not asked for in this brief.
Not changed: DecidingPm.php, QueueDispatch.php, QueueTruth.php. They were carried for reference and need no edit for this fix.
Check: Releases::moreOf already exists in the carried file, as the first function before `fromGitBuild`. Only the call site in fromGitLocked, which still reads the raw value, needs changing.

FILES:
app/lib/Releases.php @ 658084aeeebcf17b

CHANGES:
=== app/lib/Releases.php ===
<<<<<<< OLD
                $more = self::moreOf(self::planOf($data)['more'] ?? '');   // #1126 r5: one part of a multi-release ticket, its later parts named (GaugeTasks::moreAfter)
                if (is_string($more) && trim($more) !== '') {
=======
                $more = self::moreOf(self::planOf($data)['more'] ?? '');   // #1126 r5, #2067 r2e-b: a boolean "more" is kept too (r2d's was dropped)
                if ($more !== '') {
>>>>>>> NEW
