PLAN:
- passTable: each of the two key queries gets its own try/catch. A throw is error_logged with table and message and is returned in the counts as 'error_sql' (1). The pass carries on with the keys found so far, so one table's SQL failure never stops it.
- staging_night_tick.php: each table's passTable call, and each realm's followTables call, is wrapped in try/catch. A failure is logged and recorded as table and message in an $errors list, then the loop continues. The list is stored in the 'night' state as 'errors' and echoed. The script exits non-zero only when every table failed, so a partly good night is marked ran and the alarm clears.
- Assumes: a passTable result that is only 'error_sql' counts as a failed table for the "every table failed" test. Per-key 'error' counts do not.
- Assumes: Scheduler::run marks the run as done or failed from the script's exit status at shutdown, so exit(1) is what marks a failed night, as the brief states.
- Assumes: the 'error_sql' count is added to $all, so the state and the echo show it. The message itself goes in $errors, since counts hold numbers.
- Note: the brief asks for the message "in the returned counts as 'error_sql' (count 1)". The count stays an int so existing callers that add counts keep working. The message is error_logged, and the script's own catch records messages only for throws that escape passTable.
- Note: the first query loop is guarded as a whole, so a failure mid-chunk keeps the keys already found and stops that loop.

FILES:
app/lib/StagingSync.php @ 64339957b58c1e53
app/scripts/staging_night_tick.php @ ef81867eb52cf5d9

CHANGES:
=== app/lib/StagingSync.php ===
<<<<<<< OLD
        $keys = [];
        // live's rows that differ from the base, or that the base doesn't have. Each side is CONVERTed
=======
        $keys = []; $sqlFail = 0;
        // live's rows that differ from the base, or that the base doesn't have. Each side is CONVERTed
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
        } catch (Throwable $e) { error_log('staging pass ' . $t . ' (live vs base): ' . $e->getMessage()); $sqlFail++; }
        // what the base has that live no longer does
        try {
        foreach ($c->query(
>>>>>>> NEW
<<<<<<< OLD
AND l.' . self::c($m['pk'][0]) . ' IS NULL')->fetchAll(PDO::FETCH_COLUMN) as $k) $keys[(string) $k] = true;
        $out = [];
=======
AND l.' . self::c($m['pk'][0]) . ' IS NULL')->fetchAll(PDO::FETCH_COLUMN) as $k) $keys[(string) $k] = true;
        } catch (Throwable $e) { error_log('staging pass ' . $t . ' (base vs live): ' . $e->getMessage()); $sqlFail++; }
        $out = [];
        if ($sqlFail) $out['error_sql'] = $sqlFail;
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
            $r = StagingSync::passTable($realm, $t);
            foreach ($r as $k => $n) $all[$k] = ($all[$k] ?? 0) + $n;
            if (isset($r['error_sql']) && count($r) === 1) { $failed++; $errors[] = $realm . '.' . $t . ': SQL failed (see the error log)'; }
        } catch (Throwable $e) {
            $failed++; $errors[] = $realm . '.' . $t . ': ' . $e->getMessage();
            error_log('staging night ' . $realm . ' ' . $t . ': ' . $e->getMessage());
        }
        usleep(200000);
    }
    try { $copied = array_merge($copied, StagingSync::followTables($realm)); }
    catch (Throwable $e) { $errors[] = $realm . ' follow: ' . $e->getMessage(); error_log('staging night follow ' . $realm . ': ' . $e->getMessage()); }
}
>>>>>>> NEW
<<<<<<< OLD
StagingSite::putState($pdo, 'night', ['at' => date('c'), 'counts' => $all, 'copied' => $copied, 'refs' => $refs, 'unknown' => $unknown]);
=======
StagingSite::putState($pdo, 'night', ['at' => date('c'), 'counts' => $all, 'copied' => $copied, 'refs' => $refs, 'unknown' => $unknown, 'errors' => $errors]);
>>>>>>> NEW
<<<<<<< OLD
' not known yet).' . "\n";
=======
' not known yet).' . "\n";
if ($errors) echo 'Errors: ' . implode('; ', $errors) . "\n";
if ($tried > 0 && $failed === $tried) exit(1);
>>>>>>> NEW

QUESTIONS:
- None.
