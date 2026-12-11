PLAN:
- DocsRepo::saveDelivery (new, beside saveRecord): accepts only `deliveries/<stem>.json` (flat, no `..`), reuses putFile.
- ReleaseWatch::check: after the 'checked' state is saved (the no-mismatch branch; the compare already returned unread-and-no-bad as '' and staging never reaches here), call new private markDelivery.
- ReleaseWatch::markDelivery (new, beside check): read the record fresh via DocsRepo::now; a missing or unparsable record is a no-op; if status is already 'live' do nothing; otherwise mark live only the files this check actually compared and found matching. Best effort: errors are error_log'd, never block the check.
- Only files the check byte-compared and matched may be marked live. A skipped file (over MAX_FILES), an unmirrored file or any file the check did not compare keeps its flag. If any recorded file stays not-live the record is left unchanged, since a partial status would need to be invented; deliveries.py verify remains the backstop.
- Mirrored files in the record match against the release's files (`$r['files']` keys); a record file whose sha256 differs from the live file's bytes is not marked.
- Assumes: Releases::get returns `$r['files']` as a map path => meta (check already iterates `array_keys($r['files'])`) and `$r['zip_name']` is a string, as used in check.
- Assumes: DocsRepo::now returns the file text from main or null when absent (as written in the given code).
- Assumes: the record's files[path].sha256 is the hex sha256 of the file's bytes (per the brief: deliveries.py lines 39, 98-106), compared with `hash_file('sha256', $root/$path)`.
- Assumes: paths in the record's `files` map are the same repo-relative paths as `$r['files']` keys, so `$root . '/' . $path` is the live file.
- Tests and faq.md are written by the applying session.

FILES:
app/lib/DocsRepo.php @ 8b1b914119f0e89a
app/lib/ReleaseWatch.php @ 38e5e46b3c4ec419

CHANGES:
=== app/lib/DocsRepo.php ===
<<<<<<< OLD
    /** A batch's answer files (BatchRun, #286): research/ai-results/<name>/<file> on main, written the way a release record is. */
=======
    /** A release's delivery record (#708): deliveries/<zip stem>.json, flat, written the way a release record is. */
    public static function saveDelivery(string $path, string $text, string $message): array
    {
        if (!self::canSave()) return ['ok' => false, 'error' => 'No GITHUB_DOCS_TOKEN: the delivery record stays unchanged.'];
        if (!preg_match('#^deliveries/[A-Za-z0-9._\-]+\.json$#', $path) || str_contains($path, '..')) return ['ok' => false, 'error' => 'Not a delivery record path.'];
        return self::putFile($path, $text, $message);
    }

    /** A batch's answer files (BatchRun, #286): research/ai-results/<name>/<file> on main, written the way a release record is. */
>>>>>>> NEW

=== app/lib/ReleaseWatch.php ===
<<<<<<< OLD
            Releases::noteFromCheck($pdo, $id, $line);
            if (!empty($w['ticket'])) self::recordOn($pdo, (int) $w['ticket'], 'outcome', 'Release #' . $id . ' synced and byte-checked by the site (' . $c['url'] . '): this task can close.');
=======
            Releases::noteFromCheck($pdo, $id, $line);
            self::markDelivery($r, $id, $c['sha'], $root ?? dirname(__DIR__, 2));
            if (!empty($w['ticket'])) self::recordOn($pdo, (int) $w['ticket'], 'outcome', 'Release #' . $id . ' synced and byte-checked by the site (' . $c['url'] . '): this task can close.');
>>>>>>> NEW
=== app/lib/ReleaseWatch.php ===
<<<<<<< OLD
    /** One release's byte check (tick): the line for the run, '' when it's still waiting. */
=======
    /**
     * #708: once the release's files are byte-checked, its delivery record (deliveries/<zip stem>.json) reads live, so
     * deliveries.py verify need not wait for a site audit. Best effort: never blocks the check; a missing record, an
     * already-live one, or one listing a file this check did not match stays unchanged.
     */
    private static function markDelivery(array $r, int $id, string $sha, string $root): void
    {
        try {
            require_once __DIR__ . '/DocsRepo.php';
            $stem = preg_replace('/\.zip$/', '', trim((string) ($r['zip_name'] ?? '')));
            if ($stem === '' || !preg_match('/^[A-Za-z0-9._\-]+$/', $stem) || str_contains($stem, '..')) return;
            $path = 'deliveries/' . $stem . '.json';
            $txt = DocsRepo::now($path);
            if ($txt === null) return;
            $d = json_decode($txt, true);
            if (!is_array($d) || !is_array($d['files'] ?? null) || !$d['files']) return;
            if (($d['status'] ?? '') === 'live') return;
            $files = (array) $r['files'];
            foreach ($d['files'] as $p => $meta) {
                $p = (string) $p;
                // only a file this check compared (mirrored, in the release) and whose bytes are the recorded ones may be live
                if (!array_key_exists($p, $files) || self::mirrorPath($p) === '') return;
                $f = $root . '/' . $p;
                if (!is_file($f) || !is_array($meta) || hash_file('sha256', $f) !== strtolower((string) ($meta['sha256'] ?? ''))) return;
            }
            foreach ($d['files'] as $p => $meta) $d['files'][$p]['live'] = true;
            $d['status'] = 'live';
            $d['live_in'] = 'Release #' . $id . ' (byte-checked by the site, sync ' . substr($sha, 0, 7) . ')';
            $res = DocsRepo::saveDelivery($path, json_encode($d, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n", 'Delivery: ' . $stem . ' live (release #' . $id . ', byte-checked by the site)');
            if (empty($res['ok'])) error_log('release watch delivery #' . $id . ': ' . (string) ($res['error'] ?? 'not saved'));
        } catch (Throwable $e) { error_log('release watch delivery #' . $id . ': ' . $e->getMessage()); }
    }

    /** One release's byte check (tick): the line for the run, '' when it's still waiting. */
>>>>>>> NEW
