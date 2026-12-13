PLAN:
Assumes: Releases::checks() returns ['ok','where','at','items','first_fail'] and every consumer reads items as [name, ok true|false|null, detail]. I add an 'audit' key and keep the shape.
Assumes: BeforeAfter::auditTickets keeps its existing signature (PDO, int $id, array $audit) and its callers pass auditOf-shaped lists.
Assumes: GaugeTasks::auditOpen(pdo, key, title, body, int, who) returns a ticket id and opens at most one ticket per key (the existing audit tickets rely on that), so the same finding twice makes one ticket.
Assumes: Releases::noteFromCheck(pdo, id, msg) is public and writes a line in the release's record (it is used that way in BeforeAfter).
1. Releases::pages() is split. ownPages($r) returns the release's own pages (its website/*.php that aren't endpoints, plus the pages its release.json "changes" name). pages() returns ownPages + ['/', '/faq.php'] as before, so the card, bar and email are unchanged.
2. Releases::errorLogs() now returns [log file => blocking?]. Only folders of the release's own website/ files block. The website/ root, admin and api logs are still read, but report only.
3. Releases::checks() asks every page and reads every log, as before. Failures on non-scope pages and non-scope logs become ok=null items with detail 'audit: …' and go into a new 'audit' list in the return. first_fail is built only from scope items (ok === false), and 'ok' follows it. Staging and live alike.
4. Releases::publish(): scope failures pause as now. After the live checks, audit findings go to BeforeAfter::auditTickets (key ba-audit:, each ticket naming the release), and BeforeAfter writes the release's note.
5. BeforeAfter::auditTickets accepts findings from checks (page, what, rule, cause, owner). The key is derived from page+what with the release id left out, so a repeat makes one ticket. The ticket text names the release. The 'cause' text says "outside release #N's scope".
6. verdict() is unchanged. The checks' audit list reuses auditOf's shape.
Tests (tools/release-tests/scope-only.php) are written by the applying session.

FILES:
app/lib/Releases.php @ e7579ede7b09813c
app/lib/BeforeAfter.php @ dff221e82b449e06

CHANGES:
=== app/lib/Releases.php ===
<<<<<<< OLD
    private static function pagesOf(array $r): array { return self::pages($r); }
=======
    private static function pagesOf(array $r): array { return self::pages($r); }

    /** The pages this release's own code touches (its scope): its own website pages and the pages its changes name. */
    public static function ownPages(array $r): array
    {
        $own = [];
        foreach (array_keys((array) ($r['files'] ?? [])) as $p) {
            if (!preg_match('#^website/(.+\.php)$#', $p, $m)) continue;
            if (preg_match('#(^|/)(api|includes|_[a-z]+)/#', $m[1]) || preg_match('#(^|/)api\.php$#', $m[1])) continue;
            $own[] = '/' . preg_replace('#(^|/)index\.php$#', '$1', $m[1]);
        }
        try { foreach (self::changes($r) as [, $where]) if (($p = self::pathOf((string) $where)) !== '') $own[] = $p; } catch (Throwable $x) {}
        return array_values(array_unique($own));
    }
>>>>>>> NEW
<<<<<<< OLD
        $own = [];
        foreach (array_keys((array) ($r['files'] ?? [])) as $p) {
            if (!preg_match('#^website/(.+\.php)$#', $p, $m)) continue;
            if (preg_match('#(^|/)(api|includes|_[a-z]+)/#', $m[1]) || preg_match('#(^|/)api\.php$#', $m[1])) continue;   // endpoints aren't pages: admin/api.php answers JSON (#410's review email opened staging on it, 2026-12-04; tools/page-audit/reach.py's NOT_PAGE says the same)
            $own[] = '/' . preg_replace('#(^|/)index\.php$#', '$1', $m[1]);
        }
        try { foreach (self::changes($r) as [, $where]) if (($p = self::pathOf((string) $where)) !== '') $own[] = $p; } catch (Throwable $x) {}
        return array_slice(array_values(array_unique(array_merge($own, ['/', '/faq.php']))), 0, 25);
=======
        $own = self::ownPages($r);   // endpoints aren't pages: admin/api.php answers JSON (#410's review email opened staging on it, 2026-12-04; tools/page-audit/reach.py's NOT_PAGE says the same)
        return array_slice(array_values(array_unique(array_merge($own, ['/', '/faq.php']))), 0, 25);
>>>>>>> NEW
<<<<<<< OLD
        $dirs = ['website', 'website/admin', 'website/api'];
        foreach (array_keys($r['files']) as $p) if (str_starts_with($p, 'website/')) $dirs[] = dirname($p);
        $out = [];
        foreach (array_unique($dirs) as $d) { $f = $root . '/' . $d . '/error_log'; $out[] = $f; }
        return $out;
=======
        $mine = [];
        foreach (array_keys($r['files']) as $p) if (str_starts_with($p, 'website/') && dirname($p) !== 'website') $mine[dirname($p)] = true;   // the website/ root log is site-wide, so it never blocks
        $dirs = ['website', 'website/admin', 'website/api'];
        foreach (array_keys($mine) as $d) $dirs[] = $d;
        $out = [];
        foreach (array_unique($dirs) as $d) $out[$root . '/' . $d . '/error_log'] = isset($mine[$d]);   // [file => blocks?]
        return $out;
>>>>>>> NEW
<<<<<<< OLD
        $logs = $root ? self::errorLogs($root, $r) : [];
        $sizes = []; foreach ($logs as $f) $sizes[$f] = (int) @filesize($f);
        $fails = []; $silent = 0;
        foreach ($urls as $u) {
            [$code, $body] = self::fetch($base . $u, $auth);
            if ($code === 0) { $silent++; continue; }
            if ($code >= 500 || preg_match('/<b>(Fatal|Parse) error<\/b>|PHP (Fatal|Parse) error|Fatal error: Uncaught/i', $body)) $fails[] = $u . ' (' . $code . ')';
        }
        if ($silent === count($urls)) $items[] = ['Pages answer', null, 'The server couldn\'t reach ' . parse_url($base, PHP_URL_HOST) . ' to ask (not counted as a failure; the error logs below still are)'];
        else $items[] = ['Pages answer', !$fails && !$silent, $fails || $silent ? 'Server errors: ' . implode(', ', array_slice(array_merge($fails, $silent ? [$silent . ' gave no answer'] : []), 0, 5)) : count($urls) . ' pages answered on ' . parse_url($base, PHP_URL_HOST)];
        clearstatcache();
        $fatal = []; $warn = 0;
        foreach ($sizes as $f => $was) {
=======
        $logs = $root ? self::errorLogs($root, $r) : [];
        $sizes = []; foreach ($logs as $f => $blocks) $sizes[$f] = (int) @filesize($f);
        $scopePages = self::ownPages($r);
        $fails = []; $auditPages = []; $silent = 0; $audit = [];
        foreach ($urls as $u) {
            [$code, $body] = self::fetch($base . $u, $auth);
            if ($code === 0) { $silent++; continue; }
            if ($code >= 500 || preg_match('/<b>(Fatal|Parse) error<\/b>|PHP (Fatal|Parse) error|Fatal error: Uncaught/i', $body)) {
                if (in_array($u, $scopePages, true)) $fails[] = $u . ' (' . $code . ')';
                else { $auditPages[] = $u . ' (' . $code . ')'; $audit[] = ['page' => $u, 'what' => 'Server error ' . $code . ' on a page outside this release\'s scope', 'rule' => 'page', 'cause' => 'outside release #' . (int) $r['id'] . '\'s scope', 'owner' => 'it-manager']; }
            }
        }
        if ($silent === count($urls)) $items[] = ['Pages answer', null, 'The server couldn\'t reach ' . parse_url($base, PHP_URL_HOST) . ' to ask (not counted as a failure; the error logs below still are)'];
        else {
            $items[] = ['Pages answer', !$fails && !$silent, $fails || $silent ? 'Server errors: ' . implode(', ', array_slice(array_merge($fails, $silent ? [$silent . ' gave no answer'] : []), 0, 5)) : count($urls) . ' pages answered on ' . parse_url($base, PHP_URL_HOST)];
            if ($auditPages) $items[] = ['Pages outside the release\'s scope answer', null, 'audit: ' . implode(', ', array_slice($auditPages, 0, 5)) . ' (passed to the audit, never a block)'];
        }
        clearstatcache();
        $fatal = []; $fatalAudit = []; $warn = 0;
        foreach ($sizes as $f => $was) {
>>>>>>> NEW
<<<<<<< OLD
                if (preg_match('/PHP (Fatal|Parse) error/i', $l)) $fatal[] = trim(mb_substr(preg_replace('/^\[[^\]]+\]\s*/', '', $l), 0, 220));
=======
                if (preg_match('/PHP (Fatal|Parse) error/i', $l)) { $line = trim(mb_substr(preg_replace('/^\[[^\]]+\]\s*/', '', $l), 0, 220)); if (!empty($logs[$f])) $fatal[] = $line; else $fatalAudit[] = $line; }
>>>>>>> NEW
<<<<<<< OLD
        $items[] = ['No new fatal errors in the logs', !$fatal, $fatal ? implode(' · ', array_slice(array_unique($fatal), 0, 3)) : ($warn ? $warn . ' warning' . ($warn === 1 ? '' : 's') . ' (not blocking)' : count($sizes) . ' logs read')];
        $first = '';
        foreach ($items as $i) if ($i[1] === false) { $first = $i[0] . ': ' . $i[2]; break; }
        return ['ok' => $first === '', 'where' => $where, 'at' => gmdate('c'), 'items' => $items, 'first_fail' => $first];
=======
        $items[] = ['No new fatal errors in the logs', !$fatal, $fatal ? implode(' · ', array_slice(array_unique($fatal), 0, 3)) : ($warn ? $warn . ' warning' . ($warn === 1 ? '' : 's') . ' (not blocking)' : count($sizes) . ' logs read')];
        if ($fatalAudit) {
            $items[] = ['Fatal errors in logs outside the release\'s scope', null, 'audit: ' . implode(' · ', array_slice(array_unique($fatalAudit), 0, 3)) . ' (passed to the audit, never a block)'];
            foreach (array_slice(array_unique($fatalAudit), 0, 3) as $line) $audit[] = ['page' => '/', 'what' => 'Fatal error in a site-wide log: ' . $line, 'rule' => 'log', 'cause' => 'outside release #' . (int) $r['id'] . '\'s scope', 'owner' => 'it-manager'];
        }
        $first = '';
        foreach ($items as $i) if ($i[1] === false) { $first = $i[0] . ': ' . $i[2]; break; }
        return ['ok' => $first === '', 'where' => $where, 'at' => gmdate('c'), 'items' => $items, 'first_fail' => $first, 'audit' => $audit];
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
        if (!empty($c['audit'])) {   // findings outside the release's scope: tickets naming it, never a block
            try { require_once __DIR__ . '/BeforeAfter.php'; BeforeAfter::auditTickets($pdo, (int) $r['id'], (array) $c['audit']); }
            catch (Throwable $e) { error_log('release #' . $r['id'] . ' audit tickets: ' . $e->getMessage()); }
        }
        return $c['ok'] ? 'Published: '
>>>>>>> NEW

=== app/lib/BeforeAfter.php ===
<<<<<<< OLD
        $ids = [];
        foreach ($audit as $k => $x) {
            try {
=======
        $ids = [];
        $norm = [];   // findings from Releases::checks() come as a plain list; keyed here by page and finding, never by release, so a repeat is one ticket
        foreach ($audit as $x) {
            if (!is_array($x)) continue;
            $page = (string) ($x['page'] ?? ''); $what = mb_substr(trim(preg_replace('/\s+/', ' ', (string) ($x['what'] ?? ''))), 0, 240);
            if ($what === '' || !preg_match('#^/[A-Za-z0-9/._?=&%-]{0,200}$#', $page)) continue;
            $norm[substr(sha1($page . '|' . preg_replace('/\b\d+\b/', '#', $what)), 0, 16)] = ['page' => $page, 'what' => $what, 'rule' => (string) ($x['rule'] ?? ''), 'cause' => mb_substr(trim((string) ($x['cause'] ?? '')), 0, 300),
                'owner' => in_array($x['owner'] ?? '', ['it-manager', 'editorial-director'], true) ? (string) $x['owner'] : 'it-manager'];
        }
        $audit = $norm; if (!$audit) return '';
        foreach ($audit as $k => $x) {
            try {
>>>>>>> NEW
