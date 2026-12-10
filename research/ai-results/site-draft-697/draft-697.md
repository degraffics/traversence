PLAN:
Assumes: DbCopies::writesData already catches INSERT INTO/REPLACE INTO/INSERT IGNORE via seedsData and UPDATE/DELETE/TRUNCATE/DROP via changesData. Its INSERT pattern needs INTO (so INSERT ... SELECT with INTO is caught). A bare `INSERT t SELECT` without INTO is not caught, nor is `INSERT ... ON DUPLICATE KEY UPDATE` without INTO; I make INTO optional in seedsData, and add ON DUPLICATE KEY as an explicit seed marker.
Assumes: Releases.php's ranAlready caller (l.550) is unchanged and only checked.
Assumes: DbUpdates::checks() output shape is unchanged.

1. DbCopies::seedsData: INTO optional for INSERT; REPLACE INTO kept; ON DUPLICATE KEY UPDATE counted via the original SQL (strip() removes it, so test it before strip).
2. DbUpdates::autoRun: the shortcut fires only when state==='run' AND the file is not a data file. A data file is run (not cleared); its log row is written after the last statement. It is safe twice (R11), since data files are written idempotent.
3. DbUpdates::all: a data file with no checks (unknown) or partial stays notrun unless its own log row is ok with the same hash. Partial and unknown data files are reported as notrun, so sayRun cannot clear them.
4. DbUpdates::ranAlready: already refuses for data files; checks unchanged and kept.
5. DbUpdates::clear: refuses to delete a data file unless its own log row is ok with the same hash, even with sayRun; it returns the count and records refusals in a static `$refused` list read by `refusedLast()`.
6. sections.php: the notice says why when files were refused. The bulk clear only passes state==='run' files, so a refused file there is a data file without a log row.
Test tools/migration-tests/test_697.php is written by the apply session.

FILES:
app/lib/DbCopies.php @ 805085b6d6069464
app/lib/DbUpdates.php @ 62d862cbf4901e0f
app/admin/sections.php @ 4199b99bfe0b41f5

CHANGES:
=== app/lib/DbCopies.php ===
<<<<<<< OLD
        $sql = self::strip($sql);
        return (bool) preg_match('~\b(?:INSERT\s+(?:LOW_PRIORITY\s+|DELAYED\s+|HIGH_PRIORITY\s+|IGNORE\s+)*INTO|REPLACE\s+(?:LOW_PRIORITY\s+|DELAYED\s+)*INTO)\b~i', $sql);
=======
        $raw = (string) preg_replace(['~/\*.*?\*/~s', '~^\s*(--|#).*$~m'], '', $sql);
        if (preg_match('~\bON\s+DUPLICATE\s+KEY\s+UPDATE\b~i', $raw)) return true;   // an upsert writes rows
        $sql = self::strip($sql);
        return (bool) preg_match('~\b(?:INSERT\s+(?:LOW_PRIORITY\s+|DELAYED\s+|HIGH_PRIORITY\s+|IGNORE\s+)*(?:INTO\b|`?\w+`?\s*(?:\([^)]*\)\s*)?(?:SELECT|VALUES?|SET)\b)|REPLACE\s+(?:LOW_PRIORITY\s+|DELAYED\s+)*(?:INTO\b|`?\w+`?\s*(?:\([^)]*\)\s*)?(?:SELECT|VALUES?|SET)\b))~i', $sql);
>>>>>>> NEW

=== app/lib/DbUpdates.php ===
<<<<<<< OLD
            elseif (!$checks) $state = 'unknown';
            elseif ($have === count($checks)) $state = DbCopies::writesData($body) ? 'notrun' : 'run';
            else $state = $have ? 'partial' : 'notrun';
=======
            elseif (DbCopies::writesData($body)) $state = 'notrun';   // a data file counts as run only by its own ok=1 log row
            elseif (!$checks) $state = 'unknown';
            elseif ($have === count($checks)) $state = 'run';
            else $state = $have ? 'partial' : 'notrun';
>>>>>>> NEW
<<<<<<< OLD
            if (($state[$name] ?? '') === 'run') {   // everything it makes is there already (run by hand before): just cleared
=======
            if (($state[$name] ?? '') === 'run' && !DbCopies::writesData($sql)) {   // everything it makes is there already; never for a data file: it must run
>>>>>>> NEW
<<<<<<< OLD
    public static function clear(PDO $pdo, array $files, bool $sayRun = false): int
    {
        $byName = array_column(self::all($pdo), null, 'file'); $n = 0;
        foreach ($files as $f) {
            $f = basename((string) $f); $r = $byName[$f] ?? null;
            if (!$r || !($r['state'] === 'run' || ($sayRun && in_array($r['state'], ['unknown', 'partial'], true)))) continue;
            if (@unlink(self::dir() . '/' . $f)) $n++;
        }
        return $n;
    }
=======
    public static function clear(PDO $pdo, array $files, bool $sayRun = false): int
    {
        require_once __DIR__ . '/DbCopies.php';
        self::$refused = [];
        $byName = array_column(self::all($pdo), null, 'file'); $log = self::log($pdo); $n = 0;
        foreach ($files as $f) {
            $f = basename((string) $f); $r = $byName[$f] ?? null;
            if (!$r || !($r['state'] === 'run' || ($sayRun && in_array($r['state'], ['unknown', 'partial'], true)))) continue;
            $path = self::dir() . '/' . $f;
            $body = (string) @file_get_contents($path);
            if (DbCopies::writesData($body)) {   // an unrun data file is never deleted: only its own ok log row clears it
                $l = $log[$f] ?? null;
                if (!($l && (int) $l['ok'] && $l['hash'] === sha1($body))) { self::$refused[] = $f; continue; }
            }
            if (@unlink($path)) $n++;
        }
        return $n;
    }

    private static array $refused = [];

    /** Data files the last clear() kept because they have not run (no ok log row for their contents). */
    public static function refusedLast(): array { return self::$refused; }
>>>>>>> NEW

=== app/admin/sections.php ===
<<<<<<< OLD
            $n = DbUpdates::clear($pdo, $files, $say);
            $msg = '<p data-tv-flash="ok">' . ($n ? 'Cleared '
=======
            $n = DbUpdates::clear($pdo, $files, $say);
            $kept = DbUpdates::refusedLast();
            $msg = ($kept ? '<p data-tv-flash="error">Not cleared: ' . $e(implode(', ', $kept)) . ' changes data and hasn\'t run yet (no record that it ran). It runs by itself within the hour; only then is it cleared.</p>' : '')
                . '<p data-tv-flash="ok">' . ($n ? 'Cleared '
>>>>>>> NEW
