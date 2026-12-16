PLAN:
- Add `Scheduler::repace($pdo,$job)` (a public wrapper) that repairs a PACED job's line from the board's tick, using the existing `keepPace($pdo,$job,true)`, which already re-times only a line that is off its preset, leaves 'changed'/'removed' alone, re-adds nothing, and logs to ControlLog.
- `keepPace` already returns '' when the line is at its preset, so in ControlAlarms::tick the late block calls it first for a PACED job and raises joblate only when the line was NOT just re-timed. A drifted line is re-timed and no alarm is raised; a line at preset with a stale run still raises once under the same key (`joblate:<job>`), so there is no clear/raise churn.
- Change in `Scheduler.php`: none needed beyond what exists; the missing piece is only the board-tick call, so I touch only ControlAlarms.php.
- Assumes: `Scheduler::keepPace` returns a non-empty string only when it re-timed a line, and '' otherwise (as shown in the given file).
- Assumes: with cPanel not connected `keepPace` returns '' and the alarm raises as before.
- The late block already has `$lines` read once; keepPace reads cron again itself only for a PACED candidate (a rare path), after which the new text says the line was fixed.
- Tests (tools/) are added by the applying session.

FILES:
app/lib/ControlAlarms.php @ c01333069a5f61ba

CHANGES:
=== app/lib/ControlAlarms.php ===
<<<<<<< OLD
                    if (in_array('job:' . $job . ':stuck', $stuck, true)) continue;   // one cause, one alarm: its stuck run says it (rollups, css-theme-brand §2)
=======
                    if (in_array('job:' . $job . ':stuck', $stuck, true)) continue;   // one cause, one alarm: its stuck run says it (rollups, css-theme-brand §2)
                    // a paced job that isn't starting can't repair its own line: the board's tick re-times it (Scheduler::keepPace, #2028);
                    // a line just re-timed is on time from its next start, so no alarm is raised or churned this watch
                    if (in_array($job, Scheduler::PACED, true)) {
                        try { $fixed = Scheduler::keepPace($pdo, $job, true); } catch (Throwable $x) { $fixed = ''; error_log('late repace ' . $job . ': ' . $x->getMessage()); }
                        if ($fixed !== '') { $did[] = 'job line re-timed: ' . $job; if (self::openOf($pdo, 'joblate:' . $job)) $late[] = 'joblate:' . $job; continue; }
                    }
>>>>>>> NEW
