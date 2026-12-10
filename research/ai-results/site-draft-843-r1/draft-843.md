PLAN:
- passTable: wrap the live-vs-base key query and the base-vs-live key query each in try/catch. On a throw, error_log table and message, count it in `error_sql`, and carry on with the keys already found. The loop over keys then runs as before.
- The first query is inside a do/while that relies on `$rows` and `$after`. On a throw I set `$rows = []` and `$after = null` so the loop ends cleanly.
- Night script: wrap each passTable call and each followTables call in try/catch, logging table and message and recording them in `$errors`. A table counts as failed when passTable throws, or when it returns `error_sql` (its own try/catch swallowed a query failure). It is still counted in `$all`.
- Exit non-zero only when every attempted unit failed. The ticket says "every table failed"; I read that as every passTable call, with followTables failures noted but not counted as table failures. Otherwise the state is written and the run counts as ran.
- 'night' state gets an `errors` list of `{table, message}`. The errors are echoed.
- On a total failure the state is still written, so the failure is visible, and the script exits 1.
- Assumes: Scheduler::run('staging_night_tick') marks the run as ran unless the script exits non-zero, as the brief says. Assumes `$k = 'error_sql'` is merged into `$all` like the other counts, so it is echoed as "N error_sql".
- The tests under tools/ are written by the apply session.

FILES:
app/lib/StagingSync.php @ 64339957b58c1e53
app/scripts/staging_night_tick.php @ ef81867eb52cf5d9

CHANGES:
=== app/lib/StagingSync.php ===
<<<<<<< OLD
        $keys = [];
        // live's rows that differ from the base, or that the base doesn't have. Each side is CONVERTed
=======
        $keys = [];
        $errSql = 0;
        // live's rows that differ from the base, or that the base doesn't have. Each side is CONVERTed
>>>>>>> NEW
<<<<<<< OLD
            $rows = $c->query($sql)->fetchAll(PDO::FETCH_ASSOC);
            foreach ($rows as $r) $keys[(string) $r['k']] = true;
=======
            try { $rows = $c->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
            catch (Throwable $e) { error_log('staging pass ' . $t . ' (live vs base): ' . $e->getMessage()); $errSql++; $rows = []; $after = null; break; }
            foreach ($rows as $r) $keys[(string) $r['k']] = true;
>>>>>>> NEW
<<<<<<< OLD
        foreach ($c->query('SELECT b.k FROM ' . self::q($s, 'stg_base') . ' b LEFT JOIN '
=======
        $gone = [];
        try { $gone = $c->query('SELECT b.k FROM ' . self::q($s, 'stg_base') . ' b LEFT JOIN '
>>>>>>> NEW
<<<<<<< OLD
AND l.' . self::c($m['pk'][0]) . ' IS NULL')->fetchAll(PDO::FETCH_COLUMN) as $k) $keys[(string) $k] = true;
        $out = [];
=======
AND l.' . self::c($m['pk'][0]) . ' IS NULL')->fetchAll(PDO::FETCH_COLUMN); }
        catch (Throwable $e) { error_log('staging pass ' . $t . ' (base vs live): ' . $e->getMessage()); $errSql++; }
        foreach ($gone as $k) $keys[(string) $k] = true;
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
        if ($errSql) $out['error_sql'] = $errSql;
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
=======
$all = []; $copied = []; $errors = []; $tried = 0; $failed = 0;
foreach (array_keys(StagingSync::pairs()) as $realm) {
    foreach (StagingSync::tables($realm) as $t) {
        $tried++;
        try {
            $res = StagingSync::passTable($realm, $t);
            foreach ($res as $k => $n) $all[$k] = ($all[$k] ?? 0) + $n;
            if (!empty($res['error_sql'])) { $failed++; $errors[] = ['table' => $t, 'message' => 'a key query failed (see the error log)']; }
        } catch (Throwable $e) {
            $failed++;
            error_log('staging night pass ' . $t . ': ' . $e->getMessage());
            $errors[] = ['table' => $t, 'message' => $e->getMessage()];
        }
        usleep(200000);
    }
    try { $copied = array_merge($copied, StagingSync::followTables($realm)); }
    catch (Throwable $e) {
        error_log('staging night follow ' . $realm . ': ' . $e->getMessage());
        $errors[] = ['table' => $realm . ' (follows live)', 'message' => $e->getMessage()];
    }
}
>>>>>>> NEW
<<<<<<< OLD
StagingSite::putState($pdo, 'night', ['at' => date('c'), 'counts' => $all, 'copied' => $copied, 'refs' => $refs, 'unknown' => $unknown]);
=======
StagingSite::putState($pdo, 'night', ['at' => date('c'), 'counts' => $all, 'copied' => $copied, 'refs' => $refs, 'unknown' => $unknown, 'errors' => $errors]);
>>>>>>> NEW
<<<<<<< OLD
' places record numbers are kept (' . $unknown . ' not known yet).' . "\n";
=======
' places record numbers are kept (' . $unknown . ' not known yet).' . "\n";
foreach ($errors as $e) echo 'Failed: ' . $e['table'] . ': ' . $e['message'] . "\n";
if ($tried > 0 && $failed === $tried) { echo "Every table failed.\n"; exit(1); }
>>>>>>> NEW
