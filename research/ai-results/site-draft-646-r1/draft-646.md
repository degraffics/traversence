PLAN:
Checked against the files given: Part 1 (the pm_task_calls switch, default 'off') is already registered in Switches::DEFS, and TaskCall::SWITCH is 'pm_task_calls'. BatchRun already has MIN_TRIES=30, KEEP_DAYS=28, late() ending no row early, and the folder name sanitised with [^A-Za-z0-9._-] to '-'. So no code change is needed in app/lib/Switches.php or app/lib/BatchRun.php.
Assumes: Switches::DEFS['pm_task_calls'][2] is 'off' as the Switches.php file shows.
Assumes: BatchRun::finish and BatchRun::fastDraft sanitise the answer folder name as the file shows.
Not code, so not changed here: setting pm_task_calls Off is a Settings change on System Configuration → Switches (a PM decision, not a release), and confirming that ai_batches 1-22 are applied and recording it on #603 is the PM's follow-up. If both are done, close #646 with no release.
The session that applies this adds the tools/ test (Switches::DEFS['pm_task_calls'][2]==='off'; the name sanitising 'site:draft-603' -> 'site-draft-603'); tests are not written in this draft.
FILES:
CHANGES:
