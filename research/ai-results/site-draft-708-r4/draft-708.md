PLAN:
- DocsRepo::saveDelivery (new, beside saveRecord): requires GITHUB_DOCS_TOKEN, accepts only deliveries/<stem>.json (flat, no '..'), writes through putFile.
- ReleaseWatch::check: in the no-mismatch branch, after the 'checked' state is saved and the line is built, call new private markDelivery. Reaching that branch already means the compare had no bad and no unread files (the `if ($unread && !$bad) return ''` guard); the staging case never gets here, since tick() returns [] on staging.
- ReleaseWatch::markDelivery (new, beside check): strips a trailing '.zip' from $r['zip_name'], reads deliveries/<stem>.json fresh through DocsRepo::now, and returns on a missing record, bad JSON or status 'live'. For each files[path]: only entries whose path is one of the release's files and was byte-compared (mirrored and within MAX_FILES) get live=true. If all entries end live, status becomes 'live' and live_in 'Release #<id> (byte-checked by the site, sync <sha7>)'. If any entry was not compared, its live stays as it was, the status stays 'pending' or 'partial', and the record is still saved when something changed. This keeps the ticket's rule that only compared files are marked live. Save via DocsRepo::saveDelivery. Errors are error_log'd and never block the check.
- Assumes: the record's files map is path -> {sha256, live}. A path the byte check did not compare is left as it is. The sha256 in the record is not re-verified here, because the check compares git blob ids of the live file and mirror. Marking a path live means the live file matched the sync's commit.
- Assumes: Releases::get returns an array with 'files' (path-keyed map, as check()'s compare uses via array_keys) and 'zip_name' (a string, as check() already uses it).
- Assumes: DocsRepo::now returns the file text, or null when it is missing.
- Assumes: a skipped path (more than MAX_FILES) or an unmirrored path is not "compared", so markDelivery recomputes the compared set with mirrorPath and the same MAX_FILES cut rather than touching compare().
- Assumes: deliveries.py verify skips records with status live, as the ticket brief states. The python side is unchanged.
FILES:
app/lib/ReleaseWatch.php @ 38e5e46b3c4ec419
app/lib/DocsRepo.php @ 8b1b914119f0e89a
CHANGES:
=== app/lib/DocsRepo.php ===
<<<<<<< OLD
    /** A batch's answer files (BatchRun, #286): research/ai-results/<name>/<file> on main, written the way a release record is. */
=======
    /** A release's delivery record (Work-queue #708): deliveries/<zip stem>.json, flat, written the way saveRecord writes one. */
    public static function saveDelivery(string $path, string $text, string $message): array
    {
        if (!self::canSave()) return ['ok' => false, 'error' => 'No GITHUB_DOCS_TOKEN: the delivery record stays as it is.'];
        if (!preg_match('#^deliveries/[A-Za-z0-9._\-]+\.json$#', $path) || str_contains($path, '..')) return ['ok' => false, 'error' => 'Not a delivery record.'];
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
            self::markDelivery($pdo, $r, $c['sha']);   // #708: the delivery record reads live now, not at the next site audit
            if (!empty($w['ticket'])) self::recordOn($pdo, (int) $w['ticket'], 'outcome', 'Release #' . $id . ' synced and byte-checked by the site (' . $c['url'] . '): this task can close.');
>>>>>>> NEW
<<<<<<< OLD
    // ---- stuck and withdrawn -------------------------------------------------------------------------------------------

    /** Why a release that hasn't moved is waiting on purpose ('' when nothing explains it: it's stuck). */
=======
    /**
     * #708: marks the release's delivery record (deliveries/<zip stem>.json) live once the byte check passed, so a faq.md release
     * isn't held by others_pending until the next site audit. Only the files the check compared are marked live; best effort.
     */
    private static function markDelivery(PDO $pdo, array $r, string $sha): void
    {
        try {
            $stem = (string) preg_replace('/\.zip$/i', '', trim((string) ($r['zip_name'] ?? '')));
            if ($stem === '' || !preg_match('/^[A-Za-z0-9._\-]+$/', $stem)) return;
            $path = 'deliveries/' . $stem . '.json';
            $raw = DocsRepo::now($path);
            if ($raw === null) return;   // no record: nothing to mark
            $d = json_decode($raw, true);
            if (!is_array($d) || ($d['status'] ?? '') === 'live' || !is_array($d['files'] ?? null)) return;
            $compared = []; $n = 0;
            foreach (array_keys((array) $r['files']) as $p) {
                if (self::mirrorPath((string) $p) === '') continue;
                if (++$n > self::MAX_FILES) break;
                $compared[(string) $p] = true;
            }
            $changed = false; $all = true;
            foreach ($d['files'] as $fp => $f) {
                if (!is_array($f)) { $all = false; continue; }
                if (!empty($f['live'])) continue;
                if (isset($compared[(string) $fp])) { $d['files'][$fp]['live'] = true; $changed = true; }
                else $all = false;
            }
            if ($all) { $d['status'] = 'live'; $d['live_in'] = 'Release #' . (int) $r['id'] . ' (byte-checked by the site, sync ' . substr($sha, 0, 7) . ')'; $changed = true; }
            elseif ($changed && ($d['status'] ?? '') === 'pending') $d['status'] = 'partial';
            if (!$changed) return;
            require_once __DIR__ . '/DocsRepo.php';
            $res = DocsRepo::saveDelivery($path, json_encode($d, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n", 'Delivery: ' . $stem . ' ' . $d['status'] . ' (byte-checked by the site, release #' . (int) $r['id'] . ')');
            if (empty($res['ok'])) error_log('release watch delivery ' . $stem . ': ' . (string) ($res['error'] ?? 'not saved'));
        } catch (Throwable $e) { error_log('release watch delivery #' . (int) ($r['id'] ?? 0) . ': ' . $e->getMessage()); }
    }

    // ---- stuck and withdrawn -------------------------------------------------------------------------------------------

    /** Why a release that hasn't moved is waiting on purpose ('' when nothing explains it: it's stuck). */
>>>>>>> NEW
QUESTIONS:
