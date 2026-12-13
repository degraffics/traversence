PLAN:
Cause read from the files: FounderMail::tick fetches batch.json via DocsRepo::raw and ControlGauges::config each run. The ticket says to make that fail soft, make the Dispatcher not starve a 10-min job, and make the lateness reading count a dispatcher run. I change the three files as scoped.
- FounderMail::tick: wrap the gauges read and the batch.json read in try/catch so a failure returns whatever was gathered ('Nothing to send' when empty) and never throws. Scheduler::run records the run before the job body, so every run still logs.
- Dispatcher::order: after the woken key and the deferred key, a job overdue by more than its own period (period from Dispatcher::cronOf spacing, via a new 'period' entry in the jobs array) goes ahead of the ageing key. Deferred count stays the first key after woken.
- Dispatcher::tick: pass a 'period' (seconds) in each $due entry. Period is estimated as the gap between the next two cron matches after the last start. Not a limit setting: it is derived from the job's own schedule.
- ControlAlarms::tick (joblate block): the later of the job_runs start and dispatch_state.last_start is used when the dispatcher runs jobs, so a deferred then taken run is not read as silence.
Assumes: Dispatcher::mode (readable from ControlAlarms), the dispatch_state table has last_start (shown in Dispatcher::ensure).
Assumes: Dispatcher::cronMatch(array,int) as given.
Not verifiable here: whether the real cause is cron or load; live job_runs are not in the mirror.

FILES:
app/lib/FounderMail.php @ 7553d8c81d6e4aa3
app/lib/Dispatcher.php @ 4fd44bac7b7d7650
app/lib/ControlAlarms.php @ c01333069a5f61ba

CHANGES:
=== app/lib/FounderMail.php ===
<<<<<<< OLD
        require_once __DIR__ . '/ControlGauges.php';
        $cfg = ControlGauges::config($pdo, true);
        require_once __DIR__ . '/DocsRepo.php';
        return array_values(array_filter(array_merge([self::batch($pdo, $cfg)], self::messages($pdo, $cfg, DocsRepo::raw('releases/batch.json')))));
=======
        require_once __DIR__ . '/ControlGauges.php';
        $out = [];
        try { $cfg = ControlGauges::config($pdo, true); } catch (Throwable $x) { error_log('founder mail gauges: ' . $x->getMessage()); return []; }
        try { $out[] = self::batch($pdo, $cfg); } catch (Throwable $x) { error_log('founder mail batch: ' . $x->getMessage()); }
        $raw = null;
        try { require_once __DIR__ . '/DocsRepo.php'; $raw = DocsRepo::raw('releases/batch.json'); } catch (Throwable $x) { error_log('founder mail batch.json: ' . $x->getMessage()); }
        try { $out = array_merge($out, self::messages($pdo, $cfg, $raw)); } catch (Throwable $x) { error_log('founder mail messages: ' . $x->getMessage()); }
        return array_values(array_filter($out));
>>>>>>> NEW

=== app/lib/Dispatcher.php ===
<<<<<<< OLD
            if ($da !== $db) return $db <=> $da;   // what didn't fit last run goes first in this one
=======
            if ($da !== $db) return $db <=> $da;   // what didn't fit last run goes first in this one
            $oa = (int) ($jobs[$a]['period'] ?? 0) > 0 && $now - (int) $jobs[$a]['due'] > (int) $jobs[$a]['period'];
            $ob = (int) ($jobs[$b]['period'] ?? 0) > 0 && $now - (int) $jobs[$b]['due'] > (int) $jobs[$b]['period'];
            if ($oa !== $ob) return $oa ? -1 : 1;   // a job overdue by more than its own period goes ahead of the fastest-first ageing
>>>>>>> NEW
<<<<<<< OLD
                $due[$job] = ['avg' => $avg, 'due' => $at ?? $start, 'woken' => $woken, 'deferred' => (int) $s['deferred']];
=======
                $period = 0;
                if ($at !== null) { $cr = self::cronOf($job); $hits = []; for ($m = intdiv($at, 60) * 60 + 60, $lim = $at + 8 * 86400; $m <= $lim && count($hits) < 1; $m += 60) if (self::cronMatch($cr, $m)) $hits[] = $m; $period = $hits ? $hits[0] - $at : 0; }
                $due[$job] = ['avg' => $avg, 'due' => $at ?? $start, 'woken' => $woken, 'deferred' => (int) $s['deferred'], 'period' => $period];
>>>>>>> NEW

=== app/lib/ControlAlarms.php ===
<<<<<<< OLD
                $late = []; $cand = [];
=======
                $late = []; $cand = [];
                $dstate = []; try { if (Dispatcher::mode($pdo) === 'run') $dstate = $pdo->query('SELECT job, last_start FROM ' . Database::t('dispatch_state'))->fetchAll(PDO::FETCH_KEY_PAIR); } catch (Throwable $x) {}
>>>>>>> NEW
<<<<<<< OLD
                    $s0 = (int) strtotime((string) $st0); if (time() > $s0 + $mins * 60 + 300) $cand[$job] = $s0;
=======
                    $s0 = max((int) strtotime((string) $st0), (int) ($dstate[$job] ?? 0)); if (time() > $s0 + $mins * 60 + 300) $cand[$job] = $s0;
>>>>>>> NEW
<<<<<<< OLD
            try { require_once __DIR__ . '/Scheduler.php'; $every = [
=======
            try { require_once __DIR__ . '/Scheduler.php'; require_once __DIR__ . '/Dispatcher.php'; $every = [
>>>>>>> NEW
