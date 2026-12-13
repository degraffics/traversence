PLAN:
Assumes: TeamRunner::audit and Scheduler::run semantics are unchanged. The Heavy-class question is not decidable here, because Dispatcher::CLASS_OF and its budgets were not given. The slot that matters is team_audit_tick's 1560-minute lateness bound plus the 'daily' preset (6:13 am); both are already in JOBS and AUTO, so no change is made there.
Assumes: Corrections::audit's tally row writes are idempotent per day via ON DUPLICATE KEY on (day, etype, eby). This was already true; the change below only makes the n_day count correct.
Corrections::audit, bug 1: ensure() adds the etype/eby columns and then guards the KEY add with `if (!isset($have['etype']))`. That is correct and left alone.
Corrections::audit, bug 2: the audit opens a ticket only when `!$p && $total >= REPEAT`. If correction_patterns has a row whose task_id is null or 0 (from an earlier failed open), no ticket ever opens. Fix: treat a pattern with no task_id as absent, and have open() update the row. It already uses ON DUPLICATE KEY UPDATE task_id, so this works.
Corrections::audit, bug 3: if open() throws midway (e.g. GaugeTasks::add), the whole audit returns "the tally couldn't be made" and team_audit_tick exits 1, even though the tallies were written. Fix: wrap open() and reopenIfReturned() per type in try/catch, log the error, and carry on, so one bad type cannot fail the run or block the other types.
Corrections::audit also fails the run when the tally itself cannot be made: that path is kept (the outer catch).
GaugeTasks::report: the corrections block already carries the tally, trend and logic. No change.
team_audit_tick.php: run-first order and exit 1 are already in place. No change.
Scheduler: team_audit_tick is already in AUTO, and JOBS carries its description and preset. No change.
The test file tools/corrections-tests/corrections_db.php is written by the apply session, not here.

FILES:
app/lib/Corrections.php @ a6ef55b5fea3c9a1

CHANGES:
=== app/lib/Corrections.php ===
<<<<<<< OLD
                $p = self::pattern($pdo, $type);
                if (!$p && $total >= self::REPEAT) { $id = self::open($pdo, $type, $bys); if ($id) $opened[] = '#' . $id . ' ' . $type; continue; }
                if ($p && ($r = self::reopenIfReturned($pdo, $type, $p))) $reopened[] = $r;
=======
                $p = self::pattern($pdo, $type);
                if ($p && (int) ($p['task_id'] ?? 0) <= 0) $p = null;   // a pattern row whose ticket never opened is retried, not trusted
                try {
                    if (!$p && $total >= self::REPEAT) { $id = self::open($pdo, $type, $bys); if ($id) $opened[] = '#' . $id . ' ' . $type; continue; }
                    if ($p && ($r = self::reopenIfReturned($pdo, $type, $p))) $reopened[] = $r;
                } catch (Throwable $x) { error_log('corrections ' . $type . ': ' . $x->getMessage()); }   // one type failing never fails the day's tally or the other types
>>>>>>> NEW
