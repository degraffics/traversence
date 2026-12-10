PLAN:
- StagingSync::passTable: wrap each of the two key queries (live-vs-base chunk loop, base-vs-live) in try/catch. On a throw: error_log table and message, add 'error_sql' (int count) to the returned counts, carry on with the keys found so far. Assumes: a PDO query that throws mid-loop should end that loop (no retry of the same chunk).
- staging_night_tick.php: wrap each passTable and each followTables call in try/catch (log table and message, record in an errors list, continue). The errors go in the 'night' state and are echoed.
- How the run is recorded (Scheduler::run's shutdown, as the review describes): only a fatal error (E_ERROR, E_USER_ERROR) records ok=0; exit(1) still records ok=1 with the last echoed line as the note. So:
  - Total failure (every table failed): echo the summary, then trigger_error(..., E_USER_ERROR) as the last action, so ok=0 is recorded. The 'night' state is written before it.
  - Partial failure: the last line echoed is the summary and names the failed count ("N tables failed"), so the note the alarm reads shows it. A partly good night still records ok=1, which clears the alarm.
  - No failure: last line is the existing summary.
- "Failed" for a table means the passTable call threw, or it returned 'error_sql' in its counts (the query failed inside it). Each followTables failure is listed in errors and counts toward the failed total, but total failure is judged on the passTable tables (it is a run that did none of its work). Assumes: at least one table exists; if there are none, it is not a total failure.
- Assumes: Scheduler's fatal list includes E_USER_ERROR, as the review states. The script's own `exit` with no code stays for the quiet early exits.

FILES:
app/lib/StagingSync.php @ 64339957b58c1e53
app/scripts/staging_night_tick.php @ ef81867eb52cf5d9

CHANGES:
=== app/lib/StagingSync.php ===
<<<<<<< OLD
        $keys = [];
        // live's rows that differ from the base, or that the base doesn't have. Each side is CONVERTed to utf8mb4 before COLLATE: a hash
=======
        $keys = [];
        $sqlErrors = 0;
        // live's rows that differ from the base, or that the base doesn't have. Each side is CONVERTed to utf8mb4 before COLLATE: a hash
>>>>>>> NEW
<<<<<<< OLD
        $after = null;
        do {
            $sql = 'SELECT '
=======
        $after = null;
        try {
        do {
            $sql = 'SELECT '
>>>>>>> NEW
<<<<<<< OLD
        } while ($m['int'] && count($rows) === $chunk);
        // what the base has that live no longer does
        foreach ($c->query(
=======
        } while ($m['int'] && count($rows) === $chunk);
        } catch (Throwable $e) { error_log('staging pass ' . $t . ' (live vs base keys): ' . $e->getMessage()); $sqlErrors++; }
        // what the base has that live no longer does
        try {
        foreach ($c->query(
>>>>>>> NEW
<<<<<<< OLD
AND l.' . self::c($m['pk'][0]) . ' IS NULL')->fetchAll(PDO::FETCH_COLUMN) as $k) $keys[(string) $k] = true;
        $out = [];
=======
AND l.' . self::c($m['pk'][0]) . ' IS NULL')->fetchAll(PDO::FETCH_COLUMN) as $k) $keys[(string) $k] = true;
        } catch (Throwable $e) { error_log('staging pass ' . $t . ' (base vs live keys): ' . $e->getMessage()); $sqlErrors++; }
        $out = [];
>>>>>>> NEW
<<<<<<< OLD
            $out[$o] = ($out[$o] ?? 0) + 1;
        }
        return $out;
    }

    /** Follows-live tables
=======
            $out[$o] = ($out[$o] ?? 0) + 1;
        }
        if ($sqlErrors) $out['error_sql'] = $sqlErrors;
        return $out;
    }

    /** Follows-live tables
>>>>>>> NEW

=== app/scripts/staging_night_tick.php ===
<<<<<<< OLD
$all = []; $copied = [];
foreach (array_keys(StagingSync::pairs()) as $realm) {
    foreach (StagingSync::tables($realm) as $t) {
        foreach (StagingSync::passTable($realm, $t) as $k => $n) $all[$k] = ($all[$k] ?? 0) + $n;
        usleep(200000);
    }
    $copied = array_merge($copied, StagingSync::followTables($realm));
}
[$refs, $unknown] = StagingSync::saveRefs();
StagingSite::putState($pdo, 'night', ['at' => date('c'), 'counts' => $all, 'copied' => $copied, 'refs' => $refs, 'unknown' => $unknown]);
$words = []; foreach ($all as $k => $n) if ($k !== 'same') $words[] = $n . ' ' . $k;
echo 'Night pass: ' . ($words ? implode(', ', $words) : 'staging was in step') . '; ' . count($copied) . ' reference tables copied again; ' . $refs . ' places record numbers are kept (' . $unknown . ' not known yet).' . "\n";
=======
$all = []; $copied = []; $errors = []; $tried = 0; $failedTables = 0;
foreach (array_keys(StagingSync::pairs()) as $realm) {
    foreach (StagingSync::tables($realm) as $t) {
        $tried++;
        try {
            $counts = StagingSync::passTable($realm, $t);
            foreach ($counts as $k => $n) $all[$k] = ($all[$k] ?? 0) + $n;
            if (!empty($counts['error_sql'])) { $failedTables++; $errors[] = $realm . '.' . $t . ': a key query failed'; }
        } catch (Throwable $e) {
            error_log('staging night pass ' . $realm . '.' . $t . ': ' . $e->getMessage());
            $failedTables++; $errors[] = $realm . '.' . $t . ': ' . $e->getMessage();
        }
        usleep(200000);
    }
    try { $copied = array_merge($copied, StagingSync::followTables($realm)); }
    catch (Throwable $e) {
        error_log('staging night follow ' . $realm . ': ' . $e->getMessage());
        $errors[] = $realm . ' follow tables: ' . $e->getMessage();
    }
}
$refs = 0; $unknown = 0;
try { [$refs, $unknown] = StagingSync::saveRefs(); }
catch (Throwable $e) { error_log('staging night saveRefs: ' . $e->getMessage()); $errors[] = 'register of record numbers: ' . $e->getMessage(); }
StagingSite::putState($pdo, 'night', ['at' => date('c'), 'counts' => $all, 'copied' => $copied, 'refs' => $refs, 'unknown' => $unknown, 'errors' => $errors]);
$words = []; foreach ($all as $k => $n) if ($k !== 'same') $words[] = $n . ' ' . $k;
foreach ($errors as $er) echo 'Failed: ' . $er . "\n";
$total = $tried > 0 && $failedTables === $tried;
$line = 'Night pass: ' . ($words ? implode(', ', $words) : 'staging was in step') . '; ' . count($copied) . ' reference tables copied again; ' . $refs . ' places record numbers are kept (' . $unknown . ' not known yet)'
    . ($errors ? '; ' . count($errors) . ' failed (' . $failedTables . ' of ' . $tried . ' tables)' : '') . '.';
if ($total) {
    echo $line . "\n";
    trigger_error('Night pass: every table failed (' . $tried . ')', E_USER_ERROR);   // Scheduler records ok=0 on a fatal error only
}
echo $line . "\n";
>>>>>>> NEW
