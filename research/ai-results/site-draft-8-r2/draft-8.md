PLAN:
Assumes: the ticket's "tv_cbg_*" names are the real ones (tv_cbg_bucket, tv_cbg_finding; tv_cbg_dev stays as is). Assumes ControlGauges::detail('development', id) returns ['list' => items], each with 'name', as tv_cbg_dev reads it. Assumes the open fix rows' `rel` equals the release's zip_name, and that rows from forGauge are made with bucket fail/build/check (so "moved off its bucket" is the same test forGauge uses).
- FixFollow.php (new): bucket()/finding() moved verbatim; onLive() is guarded once per release by key 'ff:<id>' (own get/put), skips staging and non-live, never throws; loads open dev: fix rows for the release, computes each item's bucket now (SiteHealth::open findings), passes → GaugeTasks::clearFix, still same bucket → triedFix; rt:/area: skipped. Returns one notice line or ''.
- Releases::goLive: own try/catch after the ReleaseWatch one, notes the line.
- GaugeTasks: clearFix and triedFix beside forGauge, with ControlLog lines; forGauge unchanged as fallback.
- control-console.php: tv_cbg_bucket and tv_cbg_finding become wrappers; tv_cbg_dev untouched.
- Caveat: gauges-items.json may be pre-sync at the Live event, so a "still failing" result is only "tried".
- Tests and faq.md are for the apply session.

FILES:
app/lib/FixFollow.php @ new
app/lib/Releases.php @ 6ec4da66068da58e
app/lib/GaugeTasks.php @ 8389b72a85f8104e
app/admin/control-console.php @ 58cd5f8f3ee6191b

CHANGES:
=== app/lib/FixFollow.php ===
<<<<<<< OLD
=======
<?php
// app/lib/FixFollow.php — a Request-a-fix row's follow-through: when the release that carries it goes live, its check is
// read again, once per release; passed clears the row, still failing marks it tried (ticket #8). One notice line, never throws.
declare(strict_types=1);

require_once __DIR__ . '/Database.php';

final class FixFollow
{
    /** An open finding's id on an item, if Site health has it (moved from the board). */
    public static function finding(array $it, array $find): ?string
    {
        if (preg_match('/open finding: (f-[0-9a-f]+)/', (string) ($it['review'] ?? ''), $m) && isset($find[$m[1]])) return $m[1];
        foreach ((array) ($it['checks'] ?? []) as $c) if (is_array($c) && ($c[1] ?? '') === 'fail' && isset($c[2], $find[(string) $c[2]])) return (string) $c[2];
        return null;
    }

    /** Where an item stands now: fail, build, check or ok (moved from the board). */
    public static function bucket(array $it, array $find): string
    {
        foreach ((array) ($it['checks'] ?? []) as $c) if (is_array($c) && ($c[1] ?? '') === 'fail') return 'fail';
        if (self::finding($it, $find) !== null || str_starts_with((string) ($it['review'] ?? ''), 'open finding')) return 'fail';
        if (in_array((string) ($it['status'] ?? ''), ['decided', 'held', 'proposed'], true)) return 'build';
        if (!empty($it['no_check'])) return 'check';
        return 'ok';
    }

    private static function get(PDO $pdo, string $k): ?string
    {
        $st = $pdo->prepare('SELECT v FROM site_release_settings WHERE k = ?'); $st->execute([$k]);
        $v = $st->fetchColumn();
        return $v === false ? null : (string) $v;
    }

    private static function put(PDO $pdo, string $k, string $v): void
    {
        $pdo->prepare('REPLACE INTO site_release_settings (k, v) VALUES (?, ?)')->execute([$k, $v]);
    }

    /** The Live event: re-check the open fix rows of this release's gauges. Returns one notice line or ''. */
    public static function onLive(PDO $pdo, array $release): string
    {
        try {
            require_once __DIR__ . '/Staging.php';
            if (Staging::here() || ($release['state'] ?? '') !== 'live') return '';
            $id = (int) ($release['id'] ?? 0); $rel = (string) ($release['zip_name'] ?? '');
            if ($id < 1 || $rel === '') return '';
            if (self::get($pdo, 'ff:' . $id) !== null) return '';   // once per release
            self::put($pdo, 'ff:' . $id, gmdate('c'));
            require_once __DIR__ . '/GaugeTasks.php'; require_once __DIR__ . '/SiteHealth.php';
            if (!class_exists('ControlGauges')) require_once __DIR__ . '/ControlGauges.php';
            GaugeTasks::ensure($pdo);
            $st = $pdo->prepare("SELECT * FROM control_gauge_tasks WHERE kind = 'fix' AND bucket <> 'task' AND undone_at IS NULL AND cleared_at IS NULL AND rel = ? AND gauge LIKE 'dev:%'");
            $st->execute([$rel]);
            $rows = $st->fetchAll(PDO::FETCH_ASSOC);
            if (!$rows) return '';
            $find = []; foreach (SiteHealth::open($pdo) as $f) $find[(string) $f['id']] = $f;
            $ok = 0; $bad = 0; $lists = [];
            foreach ($rows as $r) {
                $g = (string) $r['gauge'];
                if (!isset($lists[$g])) { $d = ControlGauges::detail($pdo, 'development', substr($g, 4)); $m = []; foreach ((array) ($d['list'] ?? []) as $it) if (is_array($it)) $m[(string) ($it['name'] ?? '')] = self::bucket($it, $find); $lists[$g] = $m; }
                $now = $lists[$g][(string) $r['item']] ?? null;   // gone from the list = passed
                if ($now === null || $now !== (string) $r['bucket']) { GaugeTasks::clearFix($pdo, (int) $r['id'], $rel); $ok++; }
                else { GaugeTasks::triedFix($pdo, (int) $r['id'], $rel); $bad++; }
            }
            return 'Fix follow-through: ' . $ok . ' cleared, ' . $bad . ' still failing';
        } catch (Throwable $e) { error_log('FixFollow: ' . $e->getMessage()); return ''; }
    }
}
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

=== app/lib/GaugeTasks.php ===
<<<<<<< OLD
    /** Approvals in force: gauge => kind => [id, at, who, value, tz]. Never throws (a board that can't read them shows the file's). */
=======
    /** A fix row whose check passed when its release went live: cleared, with how. */
    public static function clearFix(PDO $pdo, int $id, string $rel): void
    {
        self::ensure($pdo);
        $r = self::task($pdo, $id); if (!$r || $r['cleared_at'] !== null || $r['undone_at'] !== null) return;
        $how = mb_substr('Cleared: its check passed in ' . $rel, 0, 255);
        $pdo->prepare('UPDATE control_gauge_tasks SET cleared_at = UTC_TIMESTAMP(), done_how = ? WHERE id = ? AND cleared_at IS NULL')->execute([$how, $id]);
        ControlLog::add($pdo, 'clear', '', 'Cleared: ' . $r['item'] . ' (its check passed in ' . $rel . ')', 'the system');
    }

    /** A fix row whose check still fails after its release went live: stays open, says so. */
    public static function triedFix(PDO $pdo, int $id, string $rel): void
    {
        self::ensure($pdo);
        $r = self::task($pdo, $id); if (!$r || $r['cleared_at'] !== null || $r['undone_at'] !== null) return;
        $pdo->prepare('UPDATE control_gauge_tasks SET done_how = ? WHERE id = ? AND cleared_at IS NULL')->execute([mb_substr('Fix tried in ' . $rel . ', still failing', 0, 255), $id]);
        ControlLog::add($pdo, 'control', '', 'Fix tried in ' . $rel . ', still failing: ' . $r['item'], 'the system');
    }

    /** Approvals in force: gauge => kind => [id, at, who, value, tz]. Never throws (a board that can't read them shows the file's). */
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

=== app/admin/control-console.php ===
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
none
