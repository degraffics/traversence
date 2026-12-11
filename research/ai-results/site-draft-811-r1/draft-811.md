PLAN:
- ControlLedger::counts: add `listed`, `closed` to the 'updated' keys, `unmatched` to 'refused'. `seen` is in no key list, so it is never summed. A key sitting in two columns would double count, so each new key goes in one column only.
- OpenLoads::batch: outcomes become disjoint, one per received row.
  - Rows dropped by ListingIdentity::fold count as skipped (rows before fold minus rows after).
  - A row that resolves to a listing counts as listed only. Listed rows still stage their source, but staged counts the new ones only: the count of staged plus auto_imported rows minus the listed rows, floored at 0.
  - Staging returns only counts, with no per-row mapping, so subtracting the listed count assumes IntakeStager::stage turns each non-duplicate candidate into exactly one staged or auto_imported entry.
  - Rows IntakeStager::stage reports as already_known (same content hash) fall in no bucket. They are added to skipped, so the sum stays equal to seen.
  - Result: seen = staged + listed + closed + skipped.
  - Also fixes `$touched` being used before initialisation, by initialising it before the loop.
- places.php: add `unmatched`, so matched + unmatched = results received. Results with an invalid id, an id not found, a non-match, and results past the 50 cap all count as unmatched. `closed` stays a note. The count is of the rows in the whole array; `$all` is the full results array.
- Refresh::complete and refresh.php: one item per call. Refresh::complete returns `updated` = 1 when anything was filled, staged or auto-imported, else `refused` = 1 with a `reason` key. Existing keys are kept. An early return, the skipped case, is also covered by wrapping the result in one helper. A closed or archived status that changed state counts as updated only when it filled something; otherwise it is refused with reason = the site string.
- IdentityJobs::complete: each return gets `updated`/`refused`, via a small private helper `outcome`. It is updated=1 when stored > 0 or applied is non-empty, else refused=1.
- Assumes: IntakeStager::stage returns ['staged' => ids, 'already_known' => int, 'auto_imported' => ids]. Assumes ListingIdentity::fold returns an array with one entry per folded group.

FILES:
app/lib/ControlLedger.php @ 245e87801f15ecd0
app/lib/crawler/OpenLoads.php @ 7ec9331995c52161
website/api/crawl/places.php @ caedf093fc8d298d
app/lib/crawler/Refresh.php @ 5488eac84c3e1b91
app/lib/IdentityJobs.php @ 03840fcff6e18f0a

CHANGES:
=== app/lib/ControlLedger.php ===
<<<<<<< OLD
        'updated' => ['updated', 'filled', 'applied', 'refreshed', 'changed', 'merged'],
        'refused' => ['refused', 'already_known', 'skipped', 'rejected', 'dropped', 'junk', 'held', 'duplicates'],
=======
        'updated' => ['updated', 'filled', 'applied', 'refreshed', 'changed', 'merged', 'listed', 'closed'],
        'refused' => ['refused', 'already_known', 'skipped', 'rejected', 'dropped', 'junk', 'held', 'duplicates', 'unmatched'],
>>>>>>> NEW

=== app/lib/crawler/OpenLoads.php ===
<<<<<<< OLD
        $cands = ListingIdentity::fold($cands);
        $new = [];
        foreach ($cands as $c) { $m = ListingIdentity::resolve($pdo, $c); if (in_array($m['kind'], ['same', 'covered'], true)) { $out['listed']++; $touched[] = $m['id']; } $new[] = $c; }   // listed ones still stage: their source joins the listing's identity (R11)
        $touched = $touched ?? [];
        if ($new) {
            $src = self::sourceId($pdo, $ds);
            $r = IntakeStager::stage($pdo, $src, $new);
            $out['staged'] = count($r['staged']) + count($r['auto_imported']);
=======
        $beforeFold = count($cands);
        $cands = ListingIdentity::fold($cands);
        $out['skipped'] += max(0, $beforeFold - count($cands));   // rows folded into another: one outcome each
        $new = [];
        $touched = [];
        foreach ($cands as $c) { $m = ListingIdentity::resolve($pdo, $c); if (in_array($m['kind'], ['same', 'covered'], true)) { $out['listed']++; $touched[] = $m['id']; } $new[] = $c; }   // listed ones still stage: their source joins the listing's identity (R11)
        if ($new) {
            $src = self::sourceId($pdo, $ds);
            $r = IntakeStager::stage($pdo, $src, $new);
            $made = count($r['staged']) + count($r['auto_imported']);
            $out['staged'] = max(0, $made - $out['listed']);   // new ones only; listed rows are counted as listed
            // rows the stager already knew (same content) fall in no bucket: skipped, so seen adds up
            $out['skipped'] += max(0, count($new) - $made - (int) ($r['already_known'] ?? 0)) + (int) ($r['already_known'] ?? 0) - max(0, $out['listed'] - $made);
>>>>>>> NEW

=== website/api/crawl/places.php ===
<<<<<<< OLD
$matched = 0; $closed = 0;
=======
$matched = 0; $closed = 0;
$allResults = (array) ($b['results'] ?? []);
>>>>>>> NEW
<<<<<<< OLD
Response::json(['ok' => true, 'matched' => $matched, 'closed' => $closed]);
=======
Response::json(['ok' => true, 'matched' => $matched, 'unmatched' => max(0, count($allResults) - $matched), 'closed' => $closed]);
>>>>>>> NEW

=== app/lib/crawler/Refresh.php ===
<<<<<<< OLD
    public static function complete(PDO $pdo, int $entityId, array $found, array $locations, string $website, array $site = []): array
    {
=======
    public static function complete(PDO $pdo, int $entityId, array $found, array $locations, string $website, array $site = []): array
    {
        $r = self::completeRaw($pdo, $entityId, $found, $locations, $website, $site);
        $did = !empty($r['filled']) || !empty($r['staged']) || !empty($r['auto_imported']);
        return $r + ($did ? ['updated' => 1] : ['refused' => 1, 'reason' => 'nothing found']);   // one item received, one outcome
    }

    private static function completeRaw(PDO $pdo, int $entityId, array $found, array $locations, string $website, array $site = []): array
    {
>>>>>>> NEW

=== app/lib/IdentityJobs.php ===
<<<<<<< OLD
    public static function complete(PDO $pdo, int $jobId, array $found, array $checked, string $error = ''): array
    {
=======
    public static function complete(PDO $pdo, int $jobId, array $found, array $checked, string $error = ''): array
    {
        $r = self::completeRaw($pdo, $jobId, $found, $checked, $error);
        $did = (int) $r['stored'] > 0 || !empty($r['applied']);
        return $r + ($did ? ['updated' => 1] : ['refused' => 1]);   // one job received, one outcome
    }

    private static function completeRaw(PDO $pdo, int $jobId, array $found, array $checked, string $error = ''): array
    {
>>>>>>> NEW

QUESTIONS:
- none
