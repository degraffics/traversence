PLAN:
- `TeamRunner::privacyFor` is the one gate for the privacy step: `applies()` and `run()` both call it, so a check ticket gets neither a proposal nor a surface list.
- At the top of `privacyFor` it returns null when the ticket is itself a check or Unstick ticket, so only the parent is checked. The test is the source starting with PRIVACY_SOURCE or PM_SOURCE, or the words (`what`) starting with 'Privacy and 0066 check for' or 'Unstick task'.
- I use `str_starts_with` on the ticket's `source` and `what`, plus `metaKind()`, which already tests the two source lines. `privacyFor` is the unconditional gate, since only `applies()` filters on `metaKind` today.
- Nothing on any page, API answer or HeldNames changes. The change is read-only and touches no surface.
- Assumes: `$t['what']` and `$t['source']` are strings or absent, read through the null-coalescing operator and a cast, as the rest of the class does.
- The test the apply session adds under tools/ calls `privacyFor` with a check-ticket row (expects null) and a real nations ticket (still returns areas). It is not drafted here.
- Follow-up for the PM, not this release: withdraw the chained tickets #638..#674.

FILES:
app/lib/TeamRunner.php @ 2d4e2b16aa117f73

CHANGES:
=== app/lib/TeamRunner.php ===
<<<<<<< OLD
    public static function privacyFor(PDO $pdo, array $t): ?array
    {
        try {
=======
    public static function privacyFor(PDO $pdo, array $t): ?array
    {
        // a check or Unstick ticket is never itself checked: its parent is the one checked (#686)
        $src = (string) ($t['source'] ?? ''); $what = ltrim((string) ($t['what'] ?? ''));
        if (self::metaKind($t) !== '' || str_starts_with($src, self::PRIVACY_SOURCE) || str_starts_with($src, self::PM_SOURCE)
            || str_starts_with($what, 'Privacy and 0066 check for') || str_starts_with($what, 'Unstick task')) return null;
        try {
>>>>>>> NEW
