PLAN:
Assumes: ReleaseKind::territory() is the existing high-risk page/lib mapping (website/ and trvgo/ paths feed 'path:' targets). I reuse its path rules for page detection but add a separate allowlist for the pages a release renders.
Assumes: Releases::pages($r) is the existing "pages a release touches" mapping (public, read-only). A release whose own pages list contains only the always-appended '/' and '/faq.php' touches none of its own.
Assumes: BeforeAfter::on($pdo) is the look switch; when no page is touched we simply don't start a look.
Assumes: Page-file detection by path: any website/ (non-endpoint) or trvgo/ file, or an app/ui, app/admin, app/business file, or an app/lib file a page renders. I cannot see which app/lib files pages render, so I treat every app/lib .php as page-rendering except a small explicit non-rendering set (migrations/rollbacks are outside app/lib already). This errs toward looking, never toward skipping.
Assumes: "Code checks" = the checks already run by Releases::checks on staging (PHP parses, migrations, pages answer, logs). No change there.
Design:
- ReleaseKind::touchesPages(array $paths): bool, new, pure, beside territory.
- BeforeAfter::begin: if the release touches no page, return '' (no before look; the caller then calls straightOn and autoPublish as when the switch is off). Record the decision on the release's card.
- BeforeAfter::step needs no change: with no waiting record, nothing is waited for. I leave it alone, so the after look is never asked when none was asked for.
- Releases::rule2: when the release check item is absent and the release touches no page, treat the release check as satisfied once staging's checks passed, note "Published on its code tests (no page touched)". Tier/territory/data-change/Tier 4 gates above it are unchanged, so money, security, private data, access and 0066 still gate.
- Releases::checks, checkedByAdvocates: no change. A page release's look is limited to the pages it reaches by the run's page list (follow-up .github ticket); not changed here.
Limits: the follow-up beforeafter.mjs page trimming is a separate .github ticket.
FILES:
app/lib/ReleaseKind.php @ b47a4b9954cff0a7
app/lib/BeforeAfter.php @ dff221e82b449e06
app/lib/Releases.php @ e7579ede7b09813c
CHANGES:
=== app/lib/ReleaseKind.php ===
<<<<<<< OLD
    /** The name before decisions/0180 R1 (tier3), kept as an alias of territory() so nothing that still calls it breaks. */
=======
    /**
     * Does a release touch a page? Any website/ or trvgo/ file that isn't an endpoint, any app/ui, app/admin or app/business file,
     * or an app/lib PHP file (any of them may be rendered by a page; erring toward "yes" only means a look is taken).
     * Migrations, rollbacks, tests and release.json-only releases touch none. $paths: the release's file paths.
     */
    public static function touchesPages(array $paths): bool
    {
        foreach ($paths as $p) {
            $p = (string) $p;
            if (str_starts_with($p, 'website/') || str_starts_with($p, 'trvgo/')) {
                if (preg_match('#(^|/)(api|includes)/#', $p)) continue;   // endpoints and partials, as Releases::pages leaves them out
                return true;
            }
            if (preg_match('#^app/(ui|admin|business)/#', $p)) return true;
            if (preg_match('#^app/lib/[A-Za-z0-9_./-]+\.php$#', $p)) return true;
        }
        return false;
    }

    /** The name before decisions/0180 R1 (tier3), kept as an alias of territory() so nothing that still calls it breaks. */
>>>>>>> NEW
=== app/lib/BeforeAfter.php ===
<<<<<<< OLD
        if (!self::on($pdo) || !preg_match('/^[0-9a-f]{40}$/', $blob)) return '';
=======
        if (!self::on($pdo) || !preg_match('/^[0-9a-f]{40}$/', $blob)) return '';
        // a release that touches no page is not looked at (#722): it goes straight to staging and publishes on its code tests
        try {
            require_once __DIR__ . '/Releases.php'; require_once __DIR__ . '/ReleaseKind.php';
            $rel = Releases::get($pdo, $id);
            if ($rel && is_array($rel['files'] ?? null) && $rel['files'] && !ReleaseKind::touchesPages(array_keys($rel['files']))) {
                Releases::noteFromCheck($pdo, $id, 'No page touched: no before or after look is asked for; it goes on staging now and publishes on its code tests.');
                return '';
            }
        } catch (Throwable $e) { error_log('release #' . $id . ', page check: ' . $e->getMessage()); }
>>>>>>> NEW
=== app/lib/Releases.php ===
<<<<<<< OLD
        if ($ba !== true) return 'it\'s ' . ($k['ok'] ? ReleaseKind::KINDS[$kind] . ' (Tier 1)' : 'Tier 2') . ', but the release check hasn\'t passed it (before and after).';
        $r2 = (array) self::get($pdo, (int) $r['id']);
        self::note($r2, $k['ok'] ?
=======
        $noPage = !ReleaseKind::touchesPages(array_keys($files));   // #722: no page touched, no look to wait for
        if ($ba !== true && !($noPage && $ba === null && !empty($r['checks_ok']))) return 'it\'s ' . ($k['ok'] ? ReleaseKind::KINDS[$kind] . ' (Tier 1)' : 'Tier 2') . ', but the release check hasn\'t passed it (before and after).';
        $r2 = (array) self::get($pdo, (int) $r['id']);
        if ($noPage && $ba !== true) { self::note($r2, 'Published on its code tests (no page touched).', 0); self::save($pdo, $r2); return ''; }
        self::note($r2, $k['ok'] ?
>>>>>>> NEW
