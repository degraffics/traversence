PLAN:
- app/lib/DbCopies.php: add seedsData(sql) (INSERT/REPLACE INTO, matched on the strip()ed text, so comments and ON DUPLICATE KEY clauses don't mislead) and writesData(sql) = changesData || seedsData. changesData and its callers are left as they are.
- app/lib/DbUpdates.php::all: add a 'logged' flag from log() (ok=1 and the logged hash equals sha1 of the file). State is 'run' only when logged, or when the file is schema-only (writesData false) and all its checks exist. A data file with no log entry and every check present becomes 'notrun'; with some checks present it stays 'partial'. A file with no checks stays 'unknown'.
- app/lib/DbUpdates.php::ranAlready: same rule (logged, or schema-only with checks present).
- app/lib/DbUpdates.php::autoRun: the "already there" clear before running follows the state from all(), which no longer says 'run' for an unlogged data file, so such a file always runs. The catch on 1050/1060/1061/1091 clears as "already there" only when !writesData(sql); otherwise it records ok=0 with the error and stops.
- app/admin/sections.php::tv_admin_mod_dbupdates: the intro note states that a file is cleared only by its own log entry (schema-only files may also be cleared when everything they make is there). Clear (state==='run') needs no logic edit.
- Assumes: DbUpdates and DbCopies are loaded via require_once as in autoRun (DbCopies::strip is private, so the new methods live inside DbCopies). Assumes `log()` keys the hash as 'hash' (as the REPLACE statements write it).
- Assumes: the 0162 note (decisions/) and the tools/ test for #284's case are written by the applying session, as the brief says.

FILES:
app/lib/DbCopies.php @ bd6fdc3d1a87aff7
app/lib/DbUpdates.php @ 0386e5420f17d77b
app/admin/sections.php @ f8d9c7117dc832d8

CHANGES:
=== app/lib/DbCopies.php ===
<<<<<<< OLD
    /** Where a table is now: [connection, database, bytes, rows] or null (it doesn't exist yet: nothing to copy). */
=======
    /** Does the migration insert or replace rows (INSERT/REPLACE INTO)? Seeds data; never cleared as "already there" unrun. */
    public static function seedsData(string $sql): bool
    {
        $sql = self::strip($sql);
        return (bool) preg_match('~\b(?:INSERT\s+(?:LOW_PRIORITY\s+|DELAYED\s+|HIGH_PRIORITY\s+|IGNORE\s+)*INTO|REPLACE\s+(?:LOW_PRIORITY\s+|DELAYED\s+)*INTO)\b~i', $sql);
    }

    /** Does the migration write rows at all (changes or seeds data)? */
    public static function writesData(string $sql): bool
    {
        return self::changesData($sql) || self::seedsData($sql);
    }

    /** Where a table is now: [connection, database, bytes, rows] or null (it doesn't exist yet: nothing to copy). */
>>>>>>> NEW

=== app/lib/DbUpdates.php ===
<<<<<<< OLD
        $s = self::schema($pdo); $out = [];
        foreach (glob(self::dir() . '/*.sql') ?: [] as $f) {
            $checks = self::checks((string) file_get_contents($f)); $have = 0; $miss = [];
=======
        $s = self::schema($pdo); $out = []; $log = self::log($pdo);
        require_once __DIR__ . '/DbCopies.php';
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
            $out[] = ['file' => basename($f), 'size' => (int) filesize($f), 'state' => $state, 'have' => $have, 'of' => count($checks), 'missing' => $miss, 'logged' => (bool) $logged];
>>>>>>> NEW
<<<<<<< OLD
        $l = self::log($pdo)[basename($name)] ?? null;
        return $l && (int) $l['ok'] && $l['hash'] === sha1($sql);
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
>>>>>>> NEW
<<<<<<< OLD
                if (preg_match('/\b(1050|1060|1061|1091)\b|already exists|Duplicate (column|key) name/i', $x->getMessage())) {
=======
                if (preg_match('/\b(1050|1060|1061|1091)\b|already exists|Duplicate (column|key) name/i', $x->getMessage()) && !DbCopies::writesData($sql)) {
>>>>>>> NEW

=== app/admin/sections.php ===
<<<<<<< OLD
The site runs them within the hour, or when this page opens
=======
A file counts as run only by its own log entry (a schema-only file may also be cleared once everything it makes is there; a file that changes data never is). The site runs them within the hour, or when this page opens
>>>>>>> NEW

QUESTIONS:
- The sections.php OLD text is not in the carried file as a literal string ("Nothing to do by hand: a release's migrations run as the first step…" is the actual intro). I could not copy the exact intro line from the excerpt; please confirm which exact sentence of the line ~998 intro note should carry the addition, or drop that edit and let the apply session add the note.
