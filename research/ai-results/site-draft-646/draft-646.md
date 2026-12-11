PLAN:
- Part 1 is already live: app/lib/Switches.php::DEFS registers 'pm_task_calls' with default 'off', and TaskCall::SWITCH names it. No code change is needed in Switches.php.
- Setting it Off is a Settings change (System Configuration → Switches, Tier 1-2, PM), not code. Release #454 turned task calls on by Jason's 2026-12-09 direction, so turning them off again needs a fresh decision. I cannot make that choice in code.
- BatchRun::late: MIN_TRIES is 30 and the window is 3 hours. A row put back to 'sent' with tries = 0 gets 30 looks first, and trouble() never ends a row inside KEEP_DAYS (28 days). Rows 1-22 stay collectable. No change is needed.
- BatchRun::finish already builds the answer folder name by sanitising `[^A-Za-z0-9._-]` to '-', so 'site:draft-603' becomes 'site-draft-603'. No change is needed.
- Assumes: ai_batches rows 1-22 were put back to 'sent' by releases #440/#441. I cannot see the live table.
- Assumes: the apply session adds a tools/ test asserting Switches::DEFS['pm_task_calls'][2] === 'off' and BatchRun's name sanitising.
- Follow-up for the PM: confirm on live that ai_batches 1-22 are applied, record it on #603, and set the pm_task_calls switch as decided. If it is already done, close #646 with no release.
FILES:
CHANGES:
QUESTIONS:
- Should pm_task_calls be set Off on live now, given that Jason's 2026-12-09 direction (release #454) turned task calls on? Only a person can answer; it is a Settings change, not code, so it blocks no draft.
