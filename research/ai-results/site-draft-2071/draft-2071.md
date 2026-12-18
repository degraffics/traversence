PLAN:
The alarm rel:job:quiet fires when releases_tick has not logged a run in 30 minutes. I cannot see the server, so I cannot tell why it went quiet. Reading the code, I found one defect that makes the alarm flap and that I can fix from these files.

Cause 1: releases_tick is in `Scheduler::QUIET` ("logs only when a release is waiting"), yet its script has called `Scheduler::run('releases_tick')` on every run since 2026-11-27. The QUIET comment is stale. It also means the lateness watch skips this job, so nothing else covers it.

Cause 2: the quiet alarm reads `Releases::lastLooked()`. I was not given that function, so I do not know how it computes 'the 10-minute job'. It may only advance when a build is taken. The script's pace is also 10 minutes while idle, and `BeforeAfter::tickPace` may stretch or shift the line. A 30-minute threshold against a 10-minute job leaves little slack when cron lags, so the alarm raises and clears repeatedly. The alarm should therefore judge the job by its own `job_runs` row, which the script now writes on every run, instead of by `lastLooked`.

Change: in `ControlAlarms::tick`, take `$jl` as the newer of `lastLooked`'s value and the last `job_runs` start for `releases_tick`. The threshold stays 30 minutes, which is 3x the job's pace, so no new limit is added. The comment in `Scheduler::QUIET` is left as is, because removing releases_tick from it would also arm the lateness alarm, which is a separate decision.

Assumes: Releases::lastLooked returns a list of [label, unix time] pairs, as the existing code uses it.
Assumes: Database::t('job_runs') names the job_runs table and started_at is a DATETIME in UTC, as in the Scheduler::lastRuns query.
Assumes: this does not fix a cron line that is actually missing. The alarm still raises then, and its button (Set them up now) is the fix. If the alarm persists after this release, the cron line needs checking on Scheduled tasks.

FILES:
app/lib/ControlAlarms.php @ dade5218ec1f0bf1

CHANGES:
=== app/lib/ControlAlarms.php ===
<<<<<<< OLD
foreach (Releases::lastLooked($pdo) as $lk) if ($lk[0] === 'the 10-minute job') $jl = (int) $lk[1];
=======
foreach (Releases::lastLooked($pdo) as $lk) if ($lk[0] === 'the 10-minute job') $jl = (int) $lk[1];
                // the job logs every run since 2026-11-27 (Scheduler::run in releases_tick), so its own last start counts as looking too
                try { $jr = $pdo->prepare('SELECT MAX(started_at) FROM ' . Database::t('job_runs') . ' WHERE job = ?'); $jr->execute(['releases_tick']);
                    $js = (string) ($jr->fetchColumn() ?: ''); if ($js !== '') $jl = max($jl, (int) strtotime($js . ' UTC')); } catch (Throwable $x) {}
>>>>>>> NEW
