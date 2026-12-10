PLAN:
- DbCopies: add `seedsData(sql)` (INSERT/REPLACE INTO on `strip()`ed text) and `writesData(sql)` = `changesData || seedsData`, placed beside `changesData`.
- DbUpdates::all: add 'logged' (log() ok=1 and hash equals sha1 of the file). State 'run' only when logged, or when schema-only (`!writesData`) with all checks present. An unlogged data file with all tables present is 'notrun'. Some present stays 'partial'. No checks stays 'unknown'.
- DbUpdates::ranAlready: same rule, via a shared private helper.
- DbUpdates::autoRun: the 'already there' clear follows the new state. The catch on 1050/1060/1061/1091 clears only when `!writesData(sql)`, else records ok=0 with the error and stops.
- sections.php: edit only the intro paragraph. A file is cleared only by its own log entry (schema-only files also when all they make exist).
- Assumes: DbCopies.php is loaded by `require_once` inside DbUpdates before use, as autoRun already does. The sections.php intro text is taken from the carried file's literal "Nothing to do by hand…" paragraph.
- Assumes: `ranAlready` calls with `$sql` being the file contents.

FILES:
app/lib/DbCopies.php @ bd6fdc3d1a87aff7
app/lib/DbUpdates.php @ 0386e5420f17d77b
app/admin/sections.php @ f8d9c7117dc832d8

CHANGES:
=== app/lib/DbCopies.php ===
<<<<<<< OLD
    /** Where a table is now: [connection, database, bytes, rows] or null (it doesn't exist yet: nothing to copy). */
=======
    /** Does the migration insert or replace rows (INSERT INTO, REPLACE INTO)? Such a file is only run once its own log entry says so. */
    public static function seedsData(string $sql): bool
    {
        $sql = self::strip($sql);
        return (bool) preg_match('~\b(?:INSERT\s+(?:LOW_PRIORITY\s+|DELAYED\s+|HIGH_PRIORITY\s+|IGNORE\s+)*INTO|REPLACE\s+(?:LOW_PRIORITY\s+|DELAYED\s+)*INTO)\b~i', $sql);
    }

    /** Does the migration write data at all (change or remove rows, or seed them)? */
    public static function writesData(string $sql): bool
    {
        return self::changesData($sql) || self::seedsData($sql);
    }

    /** Where a table is now: [connection, database, bytes, rows] or null (it doesn't exist yet: nothing to copy). */
>>>>>>> NEW

=== app/lib/DbUpdates.php ===
<<<<<<< OLD
    public static function all(PDO $pdo): array
    {
        $s = self::schema($pdo); $out = [];
        foreach (glob(self::dir() . '/*.sql') ?: [] as $f) {
            $checks = self::checks((string) file_get_contents($f)); $have = 0; $miss = [];
=======
    public static function all(PDO $pdo): array
    {
        require_once __DIR__ . '/DbCopies.php';
        $s = self::schema($pdo); $out = []; $log = self::log($pdo);
        foreach (glob(self::dir() . '/*.sql') ?: [] as $f) {
            $body = (string) file_get_contents($f);
            $l = $log[basename($f)] ?? null;
            $logged = $l && (int) $l['ok'] && $l['hash'] === sha1($body);
            $checks = self::checks($body); $have = 0; $miss = [];
>>>>>>> NEW
<<<<<<< OLD
            $state = !$checks ? 'unknown' : ($have === count($checks) ? 'run' : ($have ? 'partial' : 'notrun'));
            $out[] = ['file' => basename($f), 'size' => (int) filesize($f), 'state' => $state, 'have' => $have, 'of' => count($checks), 'missing' => $miss];
=======
            if ($logged) $state = 'run';
            elseif (!$checks) $state = 'unknown';
            elseif ($have === count($checks)) $state = DbCopies::writesData($body) ? 'notrun' : 'run';
            else $state = $have ? 'partial' : 'notrun';
            $out[] = ['file' => basename($f), 'size' => (int) filesize($f), 'state' => $state, 'logged' => $logged, 'have' => $have, 'of' => count($checks), 'missing' => $miss];
>>>>>>> NEW
<<<<<<< OLD
        $l = self::log($pdo)[basename($name)] ?? null;
        return $l && (int) $l['ok'] && $l['hash'] === sha1($sql);
    }
=======
        $l = self::log($pdo)[basename($name)] ?? null;
        if ($l && (int) $l['ok'] && $l['hash'] === sha1($sql)) return true;
        require_once __DIR__ . '/DbCopies.php';
        if (DbCopies::writesData($sql)) return false;
        $checks = self::checks($sql);
        if (!$checks) return false;
        $s = self::schema($pdo);
        foreach ($checks as $c) {
            $ok = $c[0] === 'table' ? isset($s['t'][$c[1]]) : isset($s[$c[0] === 'column' ? 'c' : 'i'][$c[1] . '.' . $c[2]]);
            if (!$ok) return false;
        }
        return true;
    }
>>>>>>> NEW
<<<<<<< OLD
                if (preg_match('/\b(1050|1060|1061|1091)\b|already exists|Duplicate (column|key) name/i', $x->getMessage())) {
=======
                if (!DbCopies::writesData($sql) && preg_match('/\b(1050|1060|1061|1091)\b|already exists|Duplicate (column|key) name/i', $x->getMessage())) {
>>>>>>> NEW

=== app/admin/sections.php ===
<<<<<<< OLD
Nothing to do by hand: a release\'s migrations run as the first step of its Publish,
=======
A file is cleared only by its own log entry (a file that only makes tables, columns or indexes is also cleared when all it makes exist). Nothing to do by hand: a release\'s migrations run as the first step of its Publish,
>>>>>>> NEW
