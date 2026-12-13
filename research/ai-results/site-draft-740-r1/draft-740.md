PLAN:
Assumes: GaugeTasks::auditOpen($pdo, $key, $what, $why, $tier, $owner) returns the existing open audit ticket id for a key, so the same finding twice makes one ticket (as given in the reference).
Assumes: BeforeAfter::auditTickets and verdict already accept findings in the shape (page, what, rule, cause, owner) and key them "ba-audit:", so the BeforeAfter.php edit is only a release-aware ticket text (it names the release as "release #N"); verdict is unchanged.
Assumes: Releases::checks callers read only 'ok', 'items' and 'first_fail', so the new 'audit' key is additive.
Assumes: the apply session writes tools/release-tests/scope-only.php, which covers all three cases (a scope pass with an out-of-scope fail goes live, an own-page or own-file failure blocks, and the same finding twice makes one ticket); I write no tests here.

1. Releases::ownPages($r): the release's own pages only (its website/*.php, excluding endpoints, plus the pages its "changes" name). pages($r) is kept as ownPages plus / and /faq.php, so every other caller is unchanged.
2. Releases::checks: pages are split into scope (ownPages) and non-scope (/ and /faq.php, when they are not already own pages).
   - Scope pages are fetched and judged as before.
   - Non-scope pages are fetched for the audit only.
   - Their failures never block. They become a "Pages answer (not in scope)" item with ok=null and detail "audit: …", and each adds a finding to the 'audit' list.
3. errorLogs now returns scope logs (the folders of the release's own files) and extra logs (the website/ root, website/admin and website/api).
   - Fatals in scope logs block as now.
   - Fatals in extra logs become an ok=null "audit" item and findings.
   - The page and log items carry ok=null with 'audit' in their detail.
   - first_fail comes only from scope items (ok===false).
4. Releases::publish: after goLive and checks('live'), scope failures pause as before. Whether or not they failed, any $c['audit'] findings go to BeforeAfter::auditTickets($pdo, $id, $c['audit']), which writes the note naming the release. This is wrapped in try/catch so it can never stop a publish.
5. BeforeAfter::auditTickets: the ticket text now reads "Found by the release check on release #N after it went live" when the findings come from checks. Otherwise it is unchanged.

FILES:
app/lib/Releases.php @ e7579ede7b09813c
app/lib/BeforeAfter.php @ dff221e82b449e06

CHANGES:
=== app/lib/Releases.php ===
<<<<<<< OLD
        $urls = self::pagesOf($r);
        $logs = $root ? self::errorLogs($root, $r) : [];
        $sizes = []; foreach ($logs as $f) $sizes[$f] = (int) @filesize($f);
        $fails = []; $silent = 0;
        foreach ($urls as $u) {
=======
        $own = self::ownPages($r);
        $urls = $own;
        $outside = array_values(array_diff(['/', '/faq.php'], $own));   // asked, but never blocking: the audit's
        $logs = $root ? self::errorLogs($root, $r) : [];
        $extraLogs = $root ? array_values(array_diff(self::errorLogs($root, $r, true), $logs)) : [];
        $sizes = []; foreach ($logs as $f) $sizes[$f] = (int) @filesize($f);
        $xsizes = []; foreach ($extraLogs as $f) $xsizes[$f] = (int) @filesize($f);
        $audit = [];
        $fails = []; $silent = 0;
        foreach ($urls as $u) {
>>>>>>> NEW
<<<<<<< OLD
        $items[] = ['No new fatal errors in the logs', !$fatal, $fatal ? implode(' · ', array_slice(array_unique($fatal), 0, 3)) : ($warn ? $warn . ' warning' . ($warn === 1 ? '' : 's') . ' (not blocking)' : count($sizes) . ' logs read')];
        $first = '';
        foreach ($items as $i) if ($i[1] === false) { $first = $i[0] . ': ' . $i[2]; break; }
        return ['ok' => $first === '', 'where' => $where, 'at' => gmdate('c'), 'items' => $items, 'first_fail' => $first];
=======
        $items[] = ['No new fatal errors in the logs', !$fatal, $fatal ? implode(' · ', array_slice(array_unique($fatal), 0, 3)) : ($warn ? $warn . ' warning' . ($warn === 1 ? '' : 's') . ' (not blocking)' : count($sizes) . ' logs read')];
        // outside the release's scope: read, reported to the audit, never a block (#740)
        $ofail = [];
        foreach ($outside as $u) {
            [$code, $body] = self::fetch($base . $u, $auth);
            if ($code >= 500 || preg_match('/<b>(Fatal|Parse) error<\/b>|PHP (Fatal|Parse) error|Fatal error: Uncaught/i', $body)) {
                $ofail[] = $u . ' (' . $code . ')';
                $audit[] = ['page' => $u, 'what' => 'Server error ' . $code . ' on ' . $u, 'rule' => 'pages', 'cause' => 'not in release #' . $r['id'] . '\'s scope', 'owner' => 'it-manager'];
            }
        }
        if ($outside) $items[] = ['Pages outside the scope', null, $ofail ? 'audit: ' . implode(', ', $ofail) : 'audit: ' . count($outside) . ' answered'];
        clearstatcache();
        $xfatal = [];
        foreach ($xsizes as $f => $was) {
            $now = (int) @filesize($f);
            if ($now <= $was) continue;
            $h = @fopen($f, 'rb'); if (!$h) continue;
            fseek($h, $was); $new = (string) fread($h, min(200000, $now - $was)); fclose($h);
            foreach (explode("\n", $new) as $l) if (preg_match('/PHP (Fatal|Parse) error/i', $l)) $xfatal[] = trim(mb_substr(preg_replace('/^\[[^\]]+\]\s*/', '', $l), 0, 220));
        }
        foreach (array_slice(array_unique($xfatal), 0, 3) as $l) $audit[] = ['page' => '/', 'what' => $l, 'rule' => 'logs', 'cause' => 'a log outside release #' . $r['id'] . '\'s scope', 'owner' => 'it-manager'];
        if ($extraLogs) $items[] = ['Logs outside the scope', null, $xfatal ? 'audit: ' . implode(' · ', array_slice(array_unique($xfatal), 0, 3)) : 'audit: ' . count($extraLogs) . ' logs read'];
        $first = '';
        foreach ($items as $i) if ($i[1] === false) { $first = $i[0] . ': ' . $i[2]; break; }
        return ['ok' => $first === '', 'where' => $where, 'at' => gmdate('c'), 'items' => $items, 'first_fail' => $first, 'audit' => $audit];
>>>>>>> NEW
<<<<<<< OLD
    private static function pagesOf(array $r): array { return self::pages($r); }

    /** pagesOf for the Releases page and the review email: the release's own pages first, then / and /faq.php (at most 25). */
    public static function pages(array $r): array
    {
=======
    private static function pagesOf(array $r): array { return self::pages($r); }

    /** The pages in the release's own scope (blocking), without the always-asked / and /faq.php. */
    public static function ownPages(array $r): array
    {
>>>>>>> NEW
<<<<<<< OLD
        return array_slice(array_values(array_unique(array_merge($own, ['/', '/faq.php']))), 0, 25);
    }
=======
        return array_slice(array_values(array_unique($own)), 0, 25);
    }

    /** For the Releases page and the review email: the release's own pages first, then / and /faq.php (at most 25). */
    public static function pages(array $r): array
    {
        return array_slice(array_values(array_unique(array_merge(self::ownPages($r), ['/', '/faq.php']))), 0, 25);
    }
>>>>>>> NEW
<<<<<<< OLD
    private static function errorLogs(string $root, array $r): array
    {
        $dirs = ['website', 'website/admin', 'website/api'];
        foreach (array_keys($r['files']) as $p) if (str_starts_with($p, 'website/')) $dirs[] = dirname($p);
=======
    private static function errorLogs(string $root, array $r, bool $all = false): array
    {
        $dirs = $all ? ['website', 'website/admin', 'website/api'] : [];
        foreach (array_keys($r['files']) as $p) if (str_starts_with($p, 'website/')) $dirs[] = dirname($p);
>>>>>>> NEW
<<<<<<< OLD
        $c = self::checks($pdo, $r, 'live');
        $r['checks'] = $c; $r['checks_ok'] = $c['ok'];
        if (!$c['ok']) { $r['paused'] = 1; self::note($r, 'A check on live failed: ' . $c['first_fail'] . '. Paused: Turn off or Roll back is your call.', 0); self::alert($pdo, $r, $c['first_fail']); }
        self::save($pdo, $r); self::record($pdo, $r);
        return $c['ok'] ? 'Published: '
=======
        $c = self::checks($pdo, $r, 'live');
        $r['checks'] = $c; $r['checks_ok'] = $c['ok'];
        if (!$c['ok']) { $r['paused'] = 1; self::note($r, 'A check on live failed: ' . $c['first_fail'] . '. Paused: Turn off or Roll back is your call.', 0); self::alert($pdo, $r, $c['first_fail']); }
        self::save($pdo, $r); self::record($pdo, $r);
        if (!empty($c['audit'])) { try { require_once __DIR__ . '/BeforeAfter.php'; BeforeAfter::auditTickets($pdo, (int) $r['id'], (array) $c['audit']); } catch (Throwable $e) { error_log('release #' . $r['id'] . ' audit after live: ' . $e->getMessage()); } }
        return $c['ok'] ? 'Published: '
>>>>>>> NEW

=== app/lib/BeforeAfter.php ===
<<<<<<< OLD
                    'Found by the release check on release #' . $id . ', which didn\'t cause it'
=======
                    'Found by the release check on release #' . $id . ' (the full audit after it went live, or its own look), which didn\'t cause it'
>>>>>>> NEW
