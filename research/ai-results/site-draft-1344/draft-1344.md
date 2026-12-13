PLAN:
- The scheduler call's own job_runs row spans callAll's whole run, so its duration flaps with how many jobs were due. Each child job records its own run, so its slowness is already watched there.
- In ControlAlarms::tick's jobslow loop, skip jobs in Dispatcher::SELF (scheduler_call and the three class lines) so no slow alarm is raised for them. Because they are never added to $slow, clearOthers('jobslow:', $slow, …) closes the open jobslow:scheduler_call alarm on the next pass, and its ticket closes by itself (close() calls ticket()).
- A call that hangs is still caught by the stuck check (finished_at null over 2 h), a crash by the ok=0 check, and an overrun by CALL_BUDGET.
- Dispatcher.php gets a comment on SELF naming this reason (no code change). SELF is already public, so ControlAlarms only needs to require Dispatcher.php inside the loop.
- Assumes: Dispatcher::SELF is a public const array of job names (shown in the file). Dispatcher.php requires Scheduler.php and Database.php, which ControlAlarms already loads (no circular problem). Requiring it inline is safe.
- Tests are written by the applying session: seed scheduler_call with 20 runs of 1 s then 105 s and assert no jobslow alarm is raised and an open one clears; an ordinary job with the same pattern still raises.

FILES:
app/lib/ControlAlarms.php @ c01333069a5f61ba
app/lib/Dispatcher.php @ 4fd44bac7b7d7650

CHANGES:
=== app/lib/ControlAlarms.php ===
<<<<<<< OLD
            foreach ($pdo->query("SELECT DISTINCT job FROM $t WHERE finished_at IS NOT NULL AND started_at > NOW() - INTERVAL 2 DAY")->fetchAll(PDO::FETCH_COLUMN) as $job) {
                $rs = $pdo->prepare("SELECT TIMESTAMPDIFF(SECOND, started_at, finished_at) FROM $t WHERE job = ? AND finished_at IS NOT NULL ORDER BY id DESC LIMIT 21"); $rs->execute([$job]);
=======
            require_once __DIR__ . '/Dispatcher.php';
            foreach ($pdo->query("SELECT DISTINCT job FROM $t WHERE finished_at IS NOT NULL AND started_at > NOW() - INTERVAL 2 DAY")->fetchAll(PDO::FETCH_COLUMN) as $job) {
                // the scheduler's own rows (the one call, the class lines) last as long as every job they ran, which varies with
                // how many were due; each job's own run is watched under its own name, so these are not judged for slowness (#1344)
                if (in_array((string) $job, Dispatcher::SELF, true)) continue;
                $rs = $pdo->prepare("SELECT TIMESTAMPDIFF(SECOND, started_at, finished_at) FROM $t WHERE job = ? AND finished_at IS NOT NULL ORDER BY id DESC LIMIT 21"); $rs->execute([$job]);
>>>>>>> NEW

=== app/lib/Dispatcher.php ===
<<<<<<< OLD
    /** The scheduler's own jobs, never a class's: the three class lines and the one call that replaces them (#1200). */
=======
    /** The scheduler's own jobs, never a class's: the three class lines and the one call that replaces them (#1200).
     *  Their job_runs rows last as long as every job they ran, so ControlAlarms' slow check skips them (#1344); each job is watched under its own name. */
>>>>>>> NEW
