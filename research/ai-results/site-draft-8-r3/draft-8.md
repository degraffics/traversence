PLAN:
- New app/lib/FixFollow.php: finding()/bucket() moved verbatim from control-console.php; onLive(PDO, array $release) as the ticket describes, once per release, never throws, one notice or ''.
- Re-check rule (matches GaugeTasks::forGauge): a row clears only when its item is in the freshly read list and its bucket differs. Same bucket means triedFix. An item missing from the list, or a list that didn't load (ControlGauges::detail null or empty), leaves the row open and counts as "couldn't be checked"; the notice says how many.
- Releases::goLive: its own try/catch after the ReleaseWatch one, with self::note when the line is non-empty.
- GaugeTasks: add clearFix and triedFix beside forGauge (ControlLog lines), with an optional release-name argument kept for the log text. forGauge is unchanged.
- control-console.php: tv_cbg_finding/tv_cbg_bucket become thin wrappers over FixFollow.
- faq.md: its entries are now one file per entry under app/ui/faq/. I can't see that folder, so I make no faq change here; the session adds the entry as a new file.
- Assumes: ControlGauges::detail($pdo,'development',$id) returns ?array whose 'list' holds item arrays with 'name' (as tv_cbg_dev reads them).
- Assumes: Staging::here() is static (as Releases uses it).
- Assumes: row 'rel' equals the release's zip_name, per the brief.
- Tests under tools/ are written by the applying session.

FILES:
app/lib/FixFollow.php @ new
app/lib/GaugeTasks.php @ 15d58734ec5fae38
app/lib/Releases.php @ 5806f077f365404c
app/admin/control-console.php @ 33389f1d7706a4c7

CHANGES:
=== app/lib/FixFollow.php ===
<<<<<<< OLD
=======
<?php
// app/lib/FixFollow.php — a requested fix follows through: its check runs when its release goes live (ticket #8; kit-buttons part d).
declare(strict_types=1);

require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/GaugeTasks.php';

final class FixFollow
{
    /** An open finding's id on an item, if Site health has it: its review line, else a failing check's own finding. */
    public static function finding(array $it, array $find): ?string
    {
        if (preg_match('/open finding: (f-[0-9a-f]+)/', (string) ($it['review'] ?? ''), $m) && isset($find[$m[1]])) return $m[1];
        foreach ((array) ($it['checks'] ?? []) as $c) if (is_array($c) && ($c[1] ?? '') === 'fail' && isset($c[2], $find[(string) $c[2]])) return (string) $c[2];
        return null;
    }

    /** Where an item stands now: fail (an issue), build (decided or held), check (no check yet), ok (done). */
    public static function bucket(array $it, array $find): string
    {
        foreach ((array) ($it['checks'] ?? []) as $c) if (is_array($c) && ($c[1] ?? '') === 'fail') return 'fail';
        if (self::finding($it, $find) !== null || str_starts_with((string) ($it['review'] ?? ''), 'open finding')) return 'fail';
        if (in_array((string) ($it['status'] ?? ''), ['decided', 'held', 'proposed'], true)) return 'build';
        if (!empty($it['no_check'])) return 'check';
        return 'ok';
    }

    /** One line for the release's record, or ''. Never throws. */
    public static function onLive(PDO $pdo, array $release): string
    {
        try {
            require_once __DIR__ . '/Staging.php';
            if (Staging::here() || (string) ($release['state'] ?? '') !== 'live') return '';
            $id = (int) ($release['id'] ?? 0); $zip = (string) ($release['zip_name'] ?? '');
            if ($id < 1 || $zip === '') return '';
            $k = 'ff:' . $id;
            $st = $pdo->prepare('SELECT v FROM site_release_settings WHERE k = ?'); $st->execute([$k]);
            if ($st->fetchColumn() !== false) return '';
            $pdo->prepare('REPLACE INTO site_release_settings (k, v) VALUES (?, ?)')->execute([$k, '1']);
            GaugeTasks::ensure($pdo);
            $q = $pdo->prepare("SELECT * FROM control_gauge_tasks WHERE kind = 'fix' AND rel = ? AND cleared_at IS NULL AND undone_at IS NULL ORDER BY id");
            $q->execute([$zip]);
            $find = [];
            try { require_once __DIR__ . '/SiteHealth.php'; foreach (SiteHealth::open($pdo) as $f) $find[(string) $f['id']] = $f; } catch (Throwable $x) {}
            $lists = []; $cleared = 0; $tried = 0; $skip = 0;
            foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r) {
                if (!preg_match('/^dev:([A-Za-z0-9_-]{1,60})$/', (string) $r['gauge'], $m)) continue;   // rt: and area: rows stay open (follow-up)
                $gid = $m[1];
                if (!array_key_exists($gid, $lists)) {
                    $d = ControlGauges::detail($pdo, 'development', $gid);
                    $lists[$gid] = is_array($d) && !empty($d['list']) && is_array($d['list']) ? $d['list'] : null;
                }
                $now = null;
                if ($lists[$gid] !== null) foreach ($lists[$gid] as $it) if (is_array($it) && (string) ($it['name'] ?? '') === (string) $r['item']) { $now = self::bucket($it, $find); break; }
                if ($now === null) { $skip++; continue; }   // not in the list, or the list didn't load: stays open, not tried
                if ($now !== (string) $r['bucket']) { GaugeTasks::clearFix($pdo, (int) $r['id'], $zip); $cleared++; }
                else { GaugeTasks::triedFix($pdo, (int) $r['id'], $zip); $tried++; }
            }
            if (!$cleared && !$tried && !$skip) return '';
            $line = 'Requested fixes checked at Live: ' . $cleared . ' cleared, ' . $tried . ' still failing (tried)';
            return $line . ($skip ? ', ' . $skip . ' couldn\'t be checked yet' : '') . '.';
        } catch (Throwable $e) { error_log('fix follow-through: ' . $e->getMessage()); return ''; }
    }
}
>>>>>>> NEW

=== app/lib/GaugeTasks.php ===
<<<<<<< OLD
    /** Approvals in force: gauge => kind => [id, at, who, value, tz]. Never throws (a board that can't read them shows the file's). */
=======
    /** A requested fix whose check passed when its release went live: cleared, logged. */
    public static function clearFix(PDO $pdo, int $id, string $rel = ''): void
    {
        $st = $pdo->prepare('UPDATE control_gauge_tasks SET cleared_at = UTC_TIMESTAMP() WHERE id = ? AND kind = \'fix\' AND cleared_at IS NULL AND undone_at IS NULL');
        $st->execute([$id]);
        if ($st->rowCount() === 1) ControlLog::add($pdo, 'clear', '', 'Cleared: fix #' . $id . ' (its check passed when ' . ($rel !== '' ? $rel : 'its release') . ' went live)', 'the system');
    }

    /** A requested fix whose check still failed when its release went live: stays open, said in the logbook. */
    public static function triedFix(PDO $pdo, int $id, string $rel = ''): void
    {
        ControlLog::add($pdo, 'control', '', 'Fix #' . $id . ' tried: ' . ($rel !== '' ? $rel : 'its release') . ' went live and its check still fails (it may not have synced yet); it stays open', 'the system');
    }

    /** Approvals in force: gauge => kind => [id, at, who, value, tz]. Never throws (a board that can't read them shows the file's). */
>>>>>>> NEW

=== app/lib/Releases.php ===
<<<<<<< OLD
        catch (Throwable $e) { error_log('release #' . $r['id'] . ' sync on live: ' . $e->getMessage()); }
        return count($done);
=======
        catch (Throwable $e) { error_log('release #' . $r['id'] . ' sync on live: ' . $e->getMessage()); }
        try { require_once __DIR__ . '/FixFollow.php'; $ff = FixFollow::onLive($pdo, $r); if ($ff !== '') self::note($r, $ff, $uid); }
        catch (Throwable $e) { error_log('release #' . $r['id'] . ' fix follow-through: ' . $e->getMessage()); }
        return count($done);
>>>>>>> NEW

=== app/admin/control-console.php ===
<<<<<<< OLD
function tv_cbg_finding(array $it, array $find): ?string
{
    if (preg_match('/open finding: (f-[0-9a-f]+)/', (string) ($it['review'] ?? ''), $m) && isset($find[$m[1]])) return $m[1];
    foreach ((array) ($it['checks'] ?? []) as $c) if (is_array($c) && ($c[1] ?? '') === 'fail' && isset($c[2], $find[(string) $c[2]])) return (string) $c[2];
    return null;
}
=======
function tv_cbg_finding(array $it, array $find): ?string
{
    require_once __DIR__ . '/../lib/FixFollow.php';
    return FixFollow::finding($it, $find);
}
>>>>>>> NEW
<<<<<<< OLD
function tv_cbg_bucket(array $it, array $find): string
{
    foreach ((array) ($it['checks'] ?? []) as $c) if (is_array($c) && ($c[1] ?? '') === 'fail') return 'fail';
    if (tv_cbg_finding($it, $find) !== null || str_starts_with((string) ($it['review'] ?? ''), 'open finding')) return 'fail';
    if (in_array((string) ($it['status'] ?? ''), ['decided', 'held', 'proposed'], true)) return 'build';
    if (!empty($it['no_check'])) return 'check';
    return 'ok';
}
=======
function tv_cbg_bucket(array $it, array $find): string
{
    require_once __DIR__ . '/../lib/FixFollow.php';
    return FixFollow::bucket($it, $find);
}
>>>>>>> NEW

QUESTIONS:
