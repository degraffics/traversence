PLAN:
Port the rest of checkout.py's clashes() into TaskCall::held, and re-read claims just before the send.
- held() gets a fifth parameter, $fns (path => [function names]), default []. Existing callers keep working.
- held() now also skips: a claim whose kind is not 'change'; a path equal to app/ui/faq.md (SHARED, add-only); a claim whose release is in the ticket's replaces ($replaces: zip => true).
- Function overlap, as checkout.py overlap(): a claim with named functions holds only when they overlap the scope's functions for that path. If either side names none (whole-file claim, or a scope with bare paths), the claim holds.
- start('apply'): builds $fns from scopeFns(planText) and the replaces from the rework's zip, then calls held(). Just before the send step it reads claims() once more and runs the same check. If a claim was taken during the apply, the call is held rather than ending blocked. This re-check comes after the call is taken (session set), so on a hold the claim on the ticket is released.
Assumes: Checkouts::now returns claims with keys path, functions (list), kind ('change'|'add'), session, why, release, until (as read in the reference).
Assumes: GaugeTasks::task returns the ticket row (stage, rel, session).
Assumes: SHARED in checkout.py is only app/ui/faq.md (per the brief); HOTSPOTS and withdrawn_release are not needed here, since claimsGone() already covers withdrawn/live releases.
Assumes: reworkOf()['zip'] names the release a rework replaces. A ticket's replaces otherwise comes from nothing else I was given, so it is read from that one source.
Assumes: tests are added by the apply session (tools/pm-task/held-claims-test.php), not here.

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
            // checkout.py's clashes(): an add-only claim, the shared faq.md, a replaced release's claim, and a claim whose named functions
            // don't overlap the scope's functions hold nothing (an empty side is a whole-file claim: it holds, as overlap() does)
            if ((string) ($c['kind'] ?? 'change') !== 'change' || (string) $c['path'] === 'app/ui/faq.md') continue;
            if (($rz = trim((string) ($c['release'] ?? ''))) !== '' && isset($replaces[$rz])) continue;
            $cf = array_values(array_filter((array) ($c['functions'] ?? []), 'strlen')); $sf = (array) ($fns[(string) $c['path']] ?? []);
            if ($cf && $sf && !array_intersect($cf, $sf)) continue;
>>>>>>> NEW
<<<<<<< OLD
        if ($kind === 'apply' && ($cl = self::claims()) && ($held = self::held($id, self::scopeOf(self::planText($pdo, $t)), $cl, self::claimsGone($pdo, $cl))) !== '') return $held;
=======
        $fnsOf = self::scopeFns(self::planText($pdo, $t)); $repl = [];
        if ($kind === 'apply' && ($rwz = self::reworkOf($pdo, $id)) && !empty($rwz['zip'])) $repl[(string) $rwz['zip']] = true;
        if ($kind === 'apply' && ($cl = self::claims()) && ($held = self::held($id, self::scopeOf(self::planText($pdo, $t)), $cl, self::claimsGone($pdo, $cl), $fnsOf, $repl)) !== '') return $held;
>>>>>>> NEW
<<<<<<< OLD
        $brief = self::briefFrom($t, $kind, $s['answer'], self::scopeOf($text), $call, $as, $ask, in_array($kind, self::ASK_KINDS, true) ? self::answersText($pdo, $id) : '');
=======
        // a claim taken while the call was being built is seen once more, just before the send: the call is held, never ended blocked
        if ($kind === 'apply' && ($cl2 = self::claims()) && ($held2 = self::held($id, self::scopeOf($text), $cl2, self::claimsGone($pdo, $cl2), $fnsOf, $repl)) !== '') {
            $pdo->prepare("UPDATE control_gauge_tasks SET session = '', session_at = NULL WHERE id = ? AND session = ?")->execute([$id, $as]);
            return $held2;
        }
        $brief = self::briefFrom($t, $kind, $s['answer'], self::scopeOf($text), $call, $as, $ask, in_array($kind, self::ASK_KINDS, true) ? self::answersText($pdo, $id) : '');
>>>>>>> NEW
