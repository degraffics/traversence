PLAN:
- Cause of "never ran": Scheduler::run('team_audit_tick') fires in team_audit_tick.php (the run is recorded before the Staging::here() branch), and the job is in AUTO, so cPanel sync adds its line; JOBS shows a 1560-minute late threshold. Nothing in the carried files keeps it from running. The audit itself is what needs hardening.
- Assumes: Dispatcher::CLASS_OF maps team_audit_tick to 'heavy'. This is only a classification for the one scheduler call and the Heavy window (1–5 am Arizona). Heavy runs on its own cron line today (dispatch_heavy, 'window'), and team_audit_tick keeps its own 'daily' line until the one call takes it over. Nothing to change in Scheduler for that, so the Scheduler.php file stays unchanged.
- Assumes: TeamRunner::audit runs on staging only (it returns '' off staging). The live branch of the script is untouched in behaviour.
- Corrections::audit fix 1 (idempotent per day, correct "today" count): the tally row is already one per (day, type, eby) with ON DUPLICATE KEY UPDATE, so reruns are safe. The "today" query used `at < ? + INTERVAL 1 DAY` with a 'Y-m-d' string, which is fine in MariaDB. No change.
- Fix 2 (the real defect): a ticket is opened only when `!$p` (no pattern row), and the pattern row is inserted only after GaugeTasks::add succeeds. If open() returns 0 (add failed), no pattern is written, so the next audit retries. That is correct. But a type with a pattern whose task is withdrawn never reopens and never opens a new ticket. That is acceptable (a person's call stands), so no change.
- Fix 3 (hardening, failed audit exits 1): the script detects failure by string-matching the audit line. Make that robust by having audit() prefix a failure with a constant, `Corrections::FAILED`, and the script test it with str_starts_with. A failed audit also writes the error in the run note, since the last output line is the note.
- Fix 4 (the report trend): the trend compared n_total of the last two audit days, which is a cumulative total, so "up" meant only that more had accumulated, and `new_since_last_audit` was a diff of totals. The ticket asks "vs prior 7 days". Compute it from n_day: the last 7 days of correction_tallies versus the 7 days before, summed per type. Keep the fields `new_since_last_audit` (now = last-7-days sum) and add `prior_7_days`.
- Assumes: correction_tallies.n_day for today is written by audit() each run; days with no run have no row, so sums are of the rows that exist.

FILES:
app/lib/Corrections.php @ a6ef55b5fea3c9a1
app/scripts/team_audit_tick.php @ e1539181235cbbe8

CHANGES:
=== app/lib/Corrections.php ===
<<<<<<< OLD
    public const GAUGE = 'area:corrections';
=======
    public const GAUGE = 'area:corrections';
    /** The audit's line starts with this when the tally couldn't be made (team_audit_tick exits 1 on it). */
    public const FAILED = 'Corrections: the tally couldn\'t be made';
>>>>>>> NEW
<<<<<<< OLD
        } catch (Throwable $x) { error_log('corrections audit: ' . $x->getMessage()); return 'Corrections: the tally couldn\'t be made (' . $x->getMessage() . ')'; }
=======
        } catch (Throwable $x) { error_log('corrections audit: ' . $x->getMessage()); return self::FAILED . ' (' . $x->getMessage() . ')'; }
>>>>>>> NEW
<<<<<<< OLD
            $days = array_map('strval', $pdo->query('SELECT DISTINCT day FROM correction_tallies ORDER BY day DESC LIMIT 2')->fetchAll(PDO::FETCH_COLUMN));
            $dayN = function (string $day) use ($pdo): array { $o = []; if ($day === '') return $o;
                $st = $pdo->prepare('SELECT etype, SUM(n_total) n FROM correction_tallies WHERE day = ? GROUP BY etype'); $st->execute([$day]);
                foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) $o[(string) $r['etype']] = (int) $r['n']; return $o; };
            $last = $dayN($days[0] ?? ''); $prev = $dayN($days[1] ?? '');
=======
            $days = array_map('strval', $pdo->query('SELECT DISTINCT day FROM correction_tallies ORDER BY day DESC LIMIT 2')->fetchAll(PDO::FETCH_COLUMN));
            // the trend: corrections of the last 7 days against the 7 days before (the audit's own n_day rows)
            $span = function (int $from, int $to) use ($pdo): array { $o = [];
                $st = $pdo->prepare('SELECT etype, SUM(n_day) n FROM correction_tallies WHERE day > UTC_DATE() - INTERVAL ? DAY AND day <= UTC_DATE() - INTERVAL ? DAY GROUP BY etype'); $st->execute([$from, $to]);
                foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) $o[(string) $r['etype']] = (int) $r['n']; return $o; };
            $last = $span(7, -1); $prev = $span(14, 7);
>>>>>>> NEW
<<<<<<< OLD
                $was = $prev[$type] ?? null; $now = $last[$type] ?? $total;
=======
                $was = $prev[$type] ?? 0; $now = $last[$type] ?? 0;
>>>>>>> NEW
<<<<<<< OLD
                    'total' => $total, 'new_since_last_audit' => $was === null ? $now : max(0, $now - $was), 'trend' => $was === null ? 'new' : ($now > $was ? 'up' : 'same'),
=======
                    'total' => $total, 'new_since_last_audit' => $now, 'last_7_days' => $now, 'prior_7_days' => $was, 'trend' => $now > $was ? 'up' : ($now < $was ? 'down' : 'same'),
>>>>>>> NEW

=== app/scripts/team_audit_tick.php ===
<<<<<<< OLD
    if (str_contains($line, 'the tally couldn\'t be made')) exit(1);   // a failed audit is a failed run, its error in the run note (#829)
=======
    if (str_starts_with($line, Corrections::FAILED)) exit(1);   // a failed audit is a failed run, its error in the run note (#829)
>>>>>>> NEW
