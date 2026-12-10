PLAN:
- DocsRepo::saveDelivery (new, beside saveRecord): writes only deliveries/<zip>.json (flat; no subfolder, no '..') through the existing putFile.
- ReleaseWatch::check: in the no-mismatch branch, after the 'checked' state is saved, call a new private markDelivery($r, $c, $skipped, $unread). Best effort: any failure or exception is error_log'd and noted on the release, never blocks the check.
- markDelivery skips when: staging, zip_name is not a plain name, skipped > 0, or unread files exist (a file not compared). It reads deliveries/<zip_name>.json fresh via DocsRepo::now (the live API read, so a record just written is seen). When no record exists it is a no-op. When the status is already 'live' it is untouched. Otherwise it sets each file's live=true, status 'live', live_in 'Release #<id> (byte-checked by the site, sync <sha7>)', and saves via saveDelivery.
- "Once per release" is guarded by the 'checked' state: check() returns early for 'checked' (not in the asked/covered/ticket/mismatch list), so markDelivery runs once per transition to 'checked'. A failure is noted on the release and not retried, which stays safe because deliveries.py verify is still the backstop.
- Assumes: the delivery record JSON has a top-level "status" string and a "files" list/object whose entries are arrays carrying a "live" flag. Where the shape differs the code touches only what exists, and the record is left unchanged if "files" is missing.
- Assumes: Releases::get returns 'zip_name' as the zip file name; the record path is deliveries/<zip_name>.json (as the ticket says), so a trailing ".zip" is stripped to match the <zip> in deliveries/<zip>.json only if the ticket's `<zip>` means the stem. If the files are named with ".zip" in the record name, this check misses and is a no-op (safe).
- Assumes: DocsRepo::now returns null when the record is absent.
- Assumes: the 'files' value in the record can be a list of arrays or a map keyed by path; both are handled.
- Test and faq.md are written by the apply session, not here.

FILES:
app/lib/DocsRepo.php @ 8b1b914119f0e89a
app/lib/ReleaseWatch.php @ 8d8b364fc11a775f

CHANGES:
=== app/lib/DocsRepo.php ===
<<<<<<< OLD
    /** A batch's answer files (BatchRun, #286): research/ai-results/<name>/<file> on main, written the way a release record is. */
=======
    /** A release's delivery record (#708): deliveries/<zip>.json only, flat (no subfolder, no '..'), written the way a release record is. */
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
            if (!empty($w['ticket'])) self::recordOn($pdo, (int) $w['ticket'], 'outcome', 'Release #' . $id . ' synced and byte-checked by the site (' . $c['url'] . '): this task can close.');
=======
            Releases::noteFromCheck($pdo, $id, $line);
            self::markDelivery($pdo, $r, $c, $skipped, $unread);
            if (!empty($w['ticket'])) self::recordOn($pdo, (int) $w['ticket'], 'outcome', 'Release #' . $id . ' synced and byte-checked by the site (' . $c['url'] . '): this task can close.');
>>>>>>> NEW
=== app/lib/ReleaseWatch.php ===
<<<<<<< OLD
    // ---- stuck and withdrawn -------------------------------------------------------------------------------------------
=======
    /**
     * #708: the byte check passed, so the release's delivery record (deliveries/<zip>.json) is marked live now, not at the next
     * site audit. Best effort: never blocks the check; deliveries.py verify stays the backstop.
     */
    private static function markDelivery(PDO $pdo, array $r, array $c, int $skipped, array $unread): void
    {
        $id = (int) $r['id'];
        try {
            if (self::staging() || $skipped > 0 || $unread) return;   // a file not compared: the audit decides
            $zip = (string) ($r['zip_name'] ?? '');
            if ($zip === '' || !preg_match('/^[A-Za-z0-9._\-]+$/', $zip) || str_contains($zip, '..')) return;
            require_once __DIR__ . '/DocsRepo.php';
            $path = 'deliveries/' . $zip . '.json';
            $raw = DocsRepo::now($path);
            if ($raw === null) return;   // the zip was never recorded
            $d = json_decode($raw, true);
            if (!is_array($d) || !isset($d['files']) || !is_array($d['files'])) return;
            if (($d['status'] ?? '') === 'live') return;
            $in = 'Release #' . $id . ' (byte-checked by the site, sync ' . substr((string) $c['sha'], 0, 7) . ')';
            foreach ($d['files'] as $k => $f) {
                if (is_array($f)) { $d['files'][$k]['live'] = true; }
            }
            $d['status'] = 'live';
            $d['live_in'] = $in;
            $res = DocsRepo::saveDelivery($path, json_encode($d, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n", 'Delivery live: ' . $zip . ' (' . $in . ')');
            if (empty($res['ok'])) {
                error_log('release watch delivery #' . $id . ': ' . (string) ($res['error'] ?? 'not saved'));
                Releases::noteFromCheck($pdo, $id, 'Byte-checked, but the site could not mark its delivery record live (' . (string) ($res['error'] ?? 'not saved') . '); the site audit will.');
            }
        } catch (Throwable $e) {
            error_log('release watch delivery #' . $id . ': ' . $e->getMessage());
            try { Releases::noteFromCheck($pdo, $id, 'Byte-checked, but the site could not mark its delivery record live; the site audit will.'); } catch (Throwable $x) {}
        }
    }

    // ---- stuck and withdrawn -------------------------------------------------------------------------------------------
>>>>>>> NEW

QUESTIONS:
- What is the exact JSON shape of deliveries/<zip>.json: the file name for a zip (with or without ".zip"), whether "status" and "live_in" are top-level keys, and whether "files" entries are objects with a "live" boolean? I assumed the above; the code leaves the record unchanged or no-ops if it differs, but a wrong guess means it never goes live early.
