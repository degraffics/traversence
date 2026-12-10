PLAN:
- Add `DocsRepo::saveDelivery`, beside `saveRecord`. It accepts only `deliveries/<stem>.json`, flat, with no `..`, and reuses `putFile`.
- Add private `ReleaseWatch::markDelivery`, beside `check`. In the no-mismatch branch of `check`, after the 'checked' state is saved, call it in a try/catch so it can never block the check.
- `markDelivery` strips a trailing `.zip` from `zip_name` and builds `deliveries/<stem>.json`.
- It reads the record fresh with `DocsRepo::now`. A missing record (null), a record that is not valid JSON, or one already `status: live` is a no-op.
- For each `files[path]` entry, it sets `live=true` only when that entry's `sha256` equals the sha256 of the live file at `$root/<path>`. In the no-mismatch branch, every mirrored file the release lists has already matched the sync commit byte for byte, so a live-file sha256 match means that file was byte-checked.
- A file in the record that the check did not compare, or that is not a file on the live site, or whose sha256 differs, stays `live:false`. Then `status` is not set to live and the record stays pending or partial: status 'live' is set only when every file entry is true.
- When all entries are live, it sets `status='live'` and `live_in='Release #<id> (byte-checked by the site, sync <sha7>)'`. If any are not, it sets `status='partial'`, since at least one is live (the 'partial' value is in the shape the ticket gave). It saves via `saveDelivery`. Failures are `error_log`'d and noted on the release record, and never block.
- Skipped, unread, staging and mismatch cases never reach `markDelivery`, because it is only called from the all-compared branch with `$skipped === 0`.
- Assumes: `$r['files']` is a map path => info, as `compare` already iterates it, and `$r['zip_name']` is a string, as `ticketsOf` already uses it. The release's `files` keys are live-site-relative paths, as `compare` joins them to `$root`.
- Assumes: `DocsRepo::now` returns the file text, or null when absent.
- Tests under `tools/` and faq.md are written by the applying session.

FILES:
app/lib/DocsRepo.php @ 8b1b914119f0e89a
app/lib/ReleaseWatch.php @ d875a43992f618c8

CHANGES:
=== app/lib/DocsRepo.php ===
<<<<<<< OLD
    /** A batch's answer files (BatchRun, #286): research/ai-results/<name>/<file> on main, written the way a release record is. */
=======
    /** A zip's delivery record (deliveries/<zip stem>.json, flat): marked live by the site once its sync is byte-checked. */
    public static function saveDelivery(string $path, string $text, string $message): array
    {
        if (!self::canSave()) return ['ok' => false, 'error' => 'No GITHUB_DOCS_TOKEN: the delivery record stays as it is.'];
        if (!preg_match('#^deliveries/[A-Za-z0-9._\-]+\.json$#', $path) || str_contains($path, '..')) return ['ok' => false, 'error' => 'Not a delivery record path.'];
        return self::putFile($path, $text, $message);
    }

    /** A batch's answer files (BatchRun, #286): research/ai-results/<name>/<file> on main, written the way a release record is. */
>>>>>>> NEW

=== app/lib/ReleaseWatch.php ===
<<<<<<< OLD
            Releases::noteFromCheck($pdo, $id, $line);
            if (!empty($w['ticket'])) self::recordOn(
=======
            Releases::noteFromCheck($pdo, $id, $line);
            if (!$skipped && !$unread) {
                try { $d = self::markDelivery($r, $c['sha'], $root ?? dirname(__DIR__, 2)); if ($d !== '') Releases::noteFromCheck($pdo, $id, $d); }
                catch (Throwable $e) { error_log('release watch delivery #' . $id . ': ' . $e->getMessage()); }
            }
            if (!empty($w['ticket'])) self::recordOn(
>>>>>>> NEW

=== app/lib/ReleaseWatch.php ===
<<<<<<< OLD
    /** One release's byte check (tick): the line for the run, '' when it's still waiting. */
=======
    /**
     * Marks the release's delivery record (deliveries/<zip stem>.json) live once its files are byte-checked, so deliveries.py
     * verify (twice a day) is no longer the only thing that does. Only files whose sha256 matches the live file are marked;
     * status is 'live' only when all are. Returns a line for the release's record, '' when there is nothing to change.
     */
    private static function markDelivery(array $r, string $sha, string $root): string
    {
        require_once __DIR__ . '/DocsRepo.php';
        $stem = (string) preg_replace('/\.zip$/i', '', trim((string) ($r['zip_name'] ?? '')));
        if ($stem === '' || !preg_match('/^[A-Za-z0-9._\-]+$/', $stem) || str_contains($stem, '..')) return '';
        $path = 'deliveries/' . $stem . '.json';
        $txt = DocsRepo::now($path);
        if ($txt === null) return '';   // no record: nothing to mark
        $d = json_decode($txt, true);
        if (!is_array($d) || ($d['status'] ?? '') === 'live' || !is_array($d['files'] ?? null)) return '';
        $all = true; $any = false; $changed = false;
        foreach ($d['files'] as $p => $f) {
            if (!is_array($f)) { $all = false; continue; }
            $live = $root . '/' . $p;
            $ok = is_file($live) && isset($f['sha256']) && hash('sha256', (string) file_get_contents($live)) === (string) $f['sha256'];
            if ($ok && empty($f['live'])) { $d['files'][$p]['live'] = true; $changed = true; }
            if ($ok || !empty($f['live'])) $any = true; else $all = false;
        }
        $status = $all ? 'live' : ($any ? 'partial' : (string) ($d['status'] ?? 'pending'));
        if (!$changed && $status === (string) ($d['status'] ?? '')) return '';
        $d['status'] = $status;
        if ($all) $d['live_in'] = 'Release #' . (int) $r['id'] . ' (byte-checked by the site, sync ' . substr($sha, 0, 7) . ')';
        $res = DocsRepo::saveDelivery($path, json_encode($d, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n", 'Delivery ' . $stem . ' ' . $status . ': byte-checked by the site (release #' . (int) $r['id'] . ')');
        if (empty($res['ok'])) { error_log('release watch delivery ' . $path . ': ' . (string) ($res['error'] ?? '')); return 'Delivery record ' . $path . ' not updated: ' . (string) ($res['error'] ?? '') ; }
        return 'Delivery record ' . $path . ' marked ' . $status . '.';
    }

    /** One release's byte check (tick): the line for the run, '' when it's still waiting. */
>>>>>>> NEW
