PLAN:
Assumes: tools/page-audit/checkout.py (SHARED, clashes(), overlap(), withdrawn_release()) and the Checkouts rows (kind, functions, release) behave as the brief states; I was not given that file and copy its rules from the brief only.
Assumes: Checkouts::now claim rows may carry `kind` ('change' when absent), `functions` (comma string or array; empty means whole file) and `release`.
Assumes: GaugeTasks::task row for the ticket carries `replaces` in its release, but I was not given it: I read the replaced releases from the `$replaces` argument (zips), which start() fills from the ticket's reworkOf zip. If the ticket names no replaces, the argument is empty and the skip does nothing.
Changes:
- held(): add optional `$fns` (path => [functions]) and `$replaces` (zip => true) arguments. A claim is skipped when: its kind is not 'change'; its path is app/ui/faq.md (shared, add-only); its release is in `$replaces`; or it names functions that do not overlap the scope's functions for that path. A claim with no named functions, or a scope path with no functions, is a whole-file overlap and holds (as overlap() does).
- start('apply'): pass the scope's path::functions (self::scopeFns) and the replaced zip of a rework to held(); re-read claims() just before send() and hold again, so a claim taken during the apply setup returns the wait, not a blocked send.
- claims(): unchanged contract.
- Test tools/pm-task/held-claims-test.php is written by the applying session (not drafted here).
FILES:
app/lib/TaskCall.php @ 6f829c74dfd98a2b
CHANGES:
=== app/lib/TaskCall.php ===
<<<<<<< OLD
    public static function held(int $id, array $paths, ?array $claims, array $gone = []): string
    {
        if (!$paths || !$claims) return '';
        foreach ($claims as $c) {
            if (!in_array((string) ($c['path'] ?? ''), $paths, true) || str_starts_with((string) ($c['why'] ?? ''), '#' . $id . ' ')) continue;
=======
    public static function held(int $id, array $paths, ?array $claims, array $gone = [], array $fns = [], array $replaces = []): string
    {
        if (!$paths || !$claims) return '';
        foreach ($claims as $c) {
            if (!in_array((string) ($c['path'] ?? ''), $paths, true) || str_starts_with((string) ($c['why'] ?? ''), '#' . $id . ' ')) continue;
            // checkout.py clashes(): only a 'change' claim holds; app/ui/faq.md is shared add-only; a replaced release's claim is the resend's own
            if ((string) ($c['kind'] ?? 'change') !== 'change' || (string) ($c['path'] ?? '') === 'app/ui/faq.md') continue;
            if (($rz = trim((string) ($c['release'] ?? ''))) !== '' && isset($replaces[$rz])) continue;
            // checkout.py overlap(): named functions on both sides must share one; a whole-file claim or an empty side overlaps
            $cf = $c['functions'] ?? []; if (is_string($cf)) $cf = array_filter(array_map('trim', explode(',', $cf)), 'strlen');
            $mf = $fns[(string) $c['path']] ?? [];
            if ($cf && $mf && !array_intersect($cf, $mf)) continue;
>>>>>>> NEW
<<<<<<< OLD
        if ($kind === 'apply' && ($cl = self::claims()) && ($held = self::held($id, self::scopeOf(self::planText($pdo, $t)), $cl, self::claimsGone($pdo, $cl))) !== '') return $held;
=======
        $ptxt = self::planText($pdo, $t); $pfns = self::scopeFns($ptxt); $prep = [];
        if (!empty($rework) && ($rw0 = self::reworkOf($pdo, $id)) && ($rw0['zip'] ?? '') !== '') $prep[(string) $rw0['zip']] = true;
        if ($kind === 'apply' && ($cl = self::claims()) && ($held = self::held($id, self::scopeOf($ptxt), $cl, self::claimsGone($pdo, $cl), $pfns, $prep)) !== '') return $held;
>>>>>>> NEW
<<<<<<< OLD
        $w = self::send($id, $kind, $call, $as, $brief, $mx, $crit);
        if ($w !== '') {
=======
        // re-read the claims just before the send step: a claim taken during the setup is seen once more, and the call is held, not sent blocked
        if ($kind === 'apply' && ($cl2 = self::claims()) && ($held2 = self::held($id, self::scopeOf($text), $cl2, self::claimsGone($pdo, $cl2), self::scopeFns($text), $prep)) !== '') {
            $pdo->prepare("UPDATE control_gauge_tasks SET session = '', session_at = NULL WHERE id = ? AND session = ?")->execute([$id, $as]);
            return $held2;
        }
        $w = self::send($id, $kind, $call, $as, $brief, $mx, $crit);
        if ($w !== '') {
>>>>>>> NEW
