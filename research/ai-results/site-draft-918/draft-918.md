PLAN:
- The ticket asks for a Tier 4 review record plus one small runner change. The review itself is recorded by the CIO and CTO on the ticket and is not drafted here.
- Live DbUpdates already guards data files in all(), ranAlready() and the autoRun catch. The one gap is the `state === 'run'` branch in autoRun: it clears a file as "already there" without running it. A data file with no log entry and no error would be skipped without ever running, so that branch must require either a matching ok log entry or a non-data file.
- Change: in that branch, clear the file only if it is logged ok with the same hash, or `!DbCopies::writesData($sql)`. Otherwise fall through to the run path: copy first, then run, then log ok only after the statements succeed.
- The fall-through also covers the `'already there'` catch: a data file never gets that status. DbCopies is already required inside the loop later, so I add a `require_once` before the new check.
- ranAlready(): comment only, naming it the single rule for "has this run". Behaviour is unchanged.
- Releases::runMigrationsFirst: confirmed no change needed. A migration counts as ran only if ranAlready() is true, or autoRun lists it in `ran`. With the fix, a data file is never reported in `ran` unless it actually executed or was already logged ok.
- Assumes: DbCopies::writesData(string): bool, as in the reference.
- Assumes: autoRun's `$log[$name]` entries have keys `ok` and `hash`, as the existing code reads them.
- Tests (under tools/migration-tests/) are written by the applying session: a data file whose checks all exist and is not logged runs once and is logged; a failed data file is never logged ok; a DDL file already present is cleared; running twice is safe.

FILES:
app/lib/DbUpdates.php @ 62d862cbf4901e0f

CHANGES:
=== app/lib/DbUpdates.php ===
<<<<<<< OLD
            if (($state[$name] ?? '') === 'run') {   // everything it makes is there already (run by hand before): just cleared
                $pdo->prepare('REPLACE INTO db_updates_log (file, hash, ok, error, ran_at) VALUES (?, ?, 1, \'already there\', NOW())')->execute([$name, $hash]);
                @unlink($f); $out['ran'][] = $name; continue;
            }
=======
            require_once __DIR__ . '/DbCopies.php';
            $loggedOk = $was && (int) $was['ok'] && $was['hash'] === $hash;
            // cleared without running only when it is logged ok as it is, or it only makes structure that is there already;
            // a data file is never marked applied before it has run (#697, #877, decisions/0162)
            if (($state[$name] ?? '') === 'run' && ($loggedOk || !DbCopies::writesData($sql))) {
                $pdo->prepare('REPLACE INTO db_updates_log (file, hash, ok, error, ran_at) VALUES (?, ?, 1, \'already there\', NOW())')->execute([$name, $hash]);
                @unlink($f); $out['ran'][] = $name; continue;
            }
>>>>>>> NEW
<<<<<<< OLD
        $l = self::log($pdo)[basename($name)] ?? null;
        if ($l && (int) $l['ok'] && $l['hash'] === sha1($sql)) return true;
=======
        // the single rule for "has it run": logged ok with the same contents, or (never for a data file) all it makes is there
        $l = self::log($pdo)[basename($name)] ?? null;
        if ($l && (int) $l['ok'] && $l['hash'] === sha1($sql)) return true;
>>>>>>> NEW
