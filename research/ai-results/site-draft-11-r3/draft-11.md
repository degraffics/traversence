PLAN:
- OpenLoads::batch: initialise `$touched` before the loop (it was used in the loop before being set). Every row that fold() merges away is counted in skipped (seen − folded count, added just after fold).
- Listed rows (same/covered) still stage (R11) but now count only in `listed`. The `staged` figure becomes (staged + auto_imported) − listed, floored at 0.
- Rows that never reached a candidate are already in skipped. Candidates sent to stage() but not taken by it (the difference, including its already_known list) are added to skipped by subtraction. Reply keys and the open_loads insert are unchanged.
- geofabrikBatch: `kept` is capped at `seen`, where `seen` is the count of rows actually handled (the slice, at most 2000).
- ControlLedger::counts: new branch beside the W0 one for an answer with `seen` and `staged`. stored=listed, updated=closed, review=staged, refused=skipped, receipt=true. For a geofabrik answer ({seen, kept}), stored=kept and refused=seen−kept.
- loads.php needs no change.
- The apply session should add tools/control-board-tests/loads-receipt.php modelled on w0-receipt.php. That file is outside this draft's file list.

One caveat: the "seen" in the batch reply counts only the first 2000 rows, so rows beyond that are neither received nor counted. The ledger's "received" (via listed()) counts the whole request list, so a batch over 2000 rows would still mismatch. Fixing that would mean touching the request cap, which the ticket does not ask for, so I left it.

FILES:
app/lib/ControlLedger.php @ 245e87801f15ecd0
app/lib/crawler/OpenLoads.php @ 7ec9331995c52161

CHANGES:
=== app/lib/ControlLedger.php ===
<<<<<<< OLD
        foreach (self::COUNTS as $col => $keys) foreach ($keys as $k) {
=======
        // a load's receipt (/api/crawl/loads: {seen, staged, listed, closed, skipped}): listed are stored, closed updated, staged to
        // Review, skipped refused; seen = their sum. A Geofabrik batch {seen, kept}: kept stored, the rest refused
        if (isset($answer['seen'], $answer['staged'])) {
            $out['stored'] = max(0, (int) ($answer['listed'] ?? 0));
            $out['updated'] = max(0, (int) ($answer['closed'] ?? 0));
            $out['review'] = max(0, (int) $answer['staged']);
            $out['refused'] = max(0, (int) ($answer['skipped'] ?? 0));
            if ($out['refused'] > 0) $reasons['skipped'] = $out['refused'];
            return $out + ['reasons' => $reasons, 'receipt' => true];
        }
        if (isset($answer['seen'], $answer['kept'])) {
            $out['stored'] = max(0, (int) $answer['kept']);
            $out['refused'] = max(0, (int) $answer['seen'] - (int) $answer['kept']);
            if ($out['refused'] > 0) $reasons['not kept'] = $out['refused'];
            return $out + ['reasons' => $reasons, 'receipt' => true];
        }
        foreach (self::COUNTS as $col => $keys) foreach ($keys as $k) {
>>>>>>> NEW

=== app/lib/crawler/OpenLoads.php ===
<<<<<<< OLD
        $cands = [];
        foreach (array_slice($rows, 0, 2000) as $r) {
=======
        $cands = [];
        $touched = [];
        foreach (array_slice($rows, 0, 2000) as $r) {
>>>>>>> NEW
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
        $before = count($cands);
        $cands = ListingIdentity::fold($cands);
        $out['skipped'] += max(0, $before - count($cands));   // rows fold() merged into another
        $new = [];
        foreach ($cands as $c) { $m = ListingIdentity::resolve($pdo, $c); if (in_array($m['kind'], ['same', 'covered'], true)) { $out['listed']++; $touched[] = $m['id']; } $new[] = $c; }   // listed ones still stage: their source joins the listing's identity (R11)
        if ($new) {
            $src = self::sourceId($pdo, $ds);
            $r = IntakeStager::stage($pdo, $src, $new);
            $took = count($r['staged']) + count($r['auto_imported']);
            // listed rows are counted in listed only; what stage() didn't take (incl. its already_known) is skipped
            $out['staged'] = max(0, $took - $out['listed']);
            $out['skipped'] += max(0, count($new) - $took);
>>>>>>> NEW
<<<<<<< OLD
        $kept = OpenPlaces::keepExtract($pdo, array_slice($els, 0, 2000));
        $pdo->prepare("UPDATE open_loads SET seen = seen + ?, listed = listed + ? WHERE dataset = 'geofabrik' AND place_key = ? AND release_id = ?")->execute([count($els), $kept, $state, $release]);
        return ['seen' => count($els), 'kept' => $kept];
=======
        $slice = array_slice($els, 0, 2000);
        $seen = count($slice);
        $kept = min($seen, (int) OpenPlaces::keepExtract($pdo, $slice));
        $pdo->prepare("UPDATE open_loads SET seen = seen + ?, listed = listed + ? WHERE dataset = 'geofabrik' AND place_key = ? AND release_id = ?")->execute([$seen, $kept, $state, $release]);
        return ['seen' => $seen, 'kept' => $kept];
>>>>>>> NEW

QUESTIONS:
- None blocking. The over-2000-rows mismatch described above is left as is.
