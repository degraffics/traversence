PLAN:
- OpenLoads::batch: initialise $touched first; every row of seen lands in exactly one bucket.
- Rows lost to ListingIdentity::fold (merged duplicates) are added to skipped: count($cands before) minus count($cands after).
- Listed rows (same/covered) are counted only in listed; they still stage for identity (R11) but are not counted in staged.
- staged becomes new-only: (staged + auto_imported) minus the listed rows that were staged, floored at 0. Rows stage() refuses or merges (rows sent minus staged, auto_imported and anything else it reports) go to skipped.
- Reply keys and the open_loads insert are unchanged.
- geofabrikBatch: the reply stays {seen, kept}, with the rest read as refused by the ledger. The check is that kept is never above seen: kept is capped at seen.
- ControlLedger::counts: new loads receipt branch beside the W0 one. When the answer has seen and staged, stored=listed, updated=closed, review=staged, refused=skipped (reason 'skipped'), receipt=true. For geofabrik {seen, kept}: stored=kept, refused=seen-kept (reason 'not kept'), receipt=true.
- The alarm's 'received' comes from the request's record lists. Loads sends rows, geofabrik sends osm; the rows count equals seen (capped at 2000 by batch). The receipt text in alarms() says "fixed in loads-reply", which fits.
- Open assumption: stage() returns lists 'staged' and 'auto_imported' only. Anything else it drops is derived by subtraction, so I do not depend on other keys.
- Test file tools/control-board-tests/loads-receipt.php: I was given no sight of w0-receipt.php and may only change the listed files, so I add no file. See QUESTIONS.

FILES:
app/lib/crawler/OpenLoads.php @ 7ec9331995c52161
app/lib/ControlLedger.php @ 245e87801f15ecd0

CHANGES:
=== app/lib/crawler/OpenLoads.php ===
<<<<<<< OLD
        $cands = [];
        foreach (array_slice($rows, 0, 2000) as $r) {
            $out['seen']++;
=======
        $cands = [];
        $touched = [];
        foreach (array_slice($rows, 0, 2000) as $r) {
            $out['seen']++;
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
            foreach ((array) $r['auto_imported'] as $a) if (is_array($a) && !empty($a['entity_id'])) $touched[] = (int) $a['entity_id'];
        }
=======
        $beforeFold = count($cands);
        $cands = ListingIdentity::fold($cands);
        $out['skipped'] += max(0, $beforeFold - count($cands));   // rows fold() merged into another: accounted for as skipped
        $new = [];
        foreach ($cands as $c) { $m = ListingIdentity::resolve($pdo, $c); if (in_array($m['kind'], ['same', 'covered'], true)) { $out['listed']++; $touched[] = $m['id']; } $new[] = $c; }   // listed ones still stage: their source joins the listing's identity (R11), but count only in listed
        if ($new) {
            $src = self::sourceId($pdo, $ds);
            $r = IntakeStager::stage($pdo, $src, $new);
            $took = count((array) ($r['staged'] ?? [])) + count((array) ($r['auto_imported'] ?? []));
            $out['skipped'] += max(0, count($new) - $took);   // refused or merged by stage()
            $out['staged'] = max(0, $took - $out['listed']);   // new rows only: listed rows are not counted twice
            foreach ((array) ($r['auto_imported'] ?? []) as $a) if (is_array($a) && !empty($a['entity_id'])) $touched[] = (int) $a['entity_id'];
        }
>>>>>>> NEW
=== app/lib/crawler/OpenLoads.php ===
<<<<<<< OLD
        $kept = OpenPlaces::keepExtract($pdo, array_slice($els, 0, 2000));
        $pdo->prepare("UPDATE open_loads SET seen = seen + ?, listed = listed + ? WHERE dataset = 'geofabrik' AND place_key = ? AND release_id = ?")->execute([count($els), $kept, $state, $release]);
        return ['seen' => count($els), 'kept' => $kept];
=======
        $kept = OpenPlaces::keepExtract($pdo, array_slice($els, 0, 2000));
        $seen = count($els);
        $kept = max(0, min((int) $kept, $seen));   // kept never above seen; the rest are named refused by the ledger
        $pdo->prepare("UPDATE open_loads SET seen = seen + ?, listed = listed + ? WHERE dataset = 'geofabrik' AND place_key = ? AND release_id = ?")->execute([$seen, $kept, $state, $release]);
        return ['seen' => $seen, 'kept' => $kept];
>>>>>>> NEW

=== app/lib/ControlLedger.php ===
<<<<<<< OLD
        foreach (self::COUNTS as $col => $keys) foreach ($keys as $k) {
=======
        // the open loads' receipt (/api/crawl/loads answers {seen, staged, listed, closed, skipped}): every row seen lands in one
        // bucket, so listed is stored, closed is updated, staged is review, skipped is refused. The COUNTS map left listed and
        // closed out ("received 100, accounted for 80")
        if (isset($answer['seen'], $answer['staged'])) {
            $out['stored'] = max(0, (int) ($answer['listed'] ?? 0));
            $out['updated'] = max(0, (int) ($answer['closed'] ?? 0));
            $out['review'] = max(0, (int) $answer['staged']);
            $out['refused'] = max(0, (int) ($answer['skipped'] ?? 0));
            if ($out['refused'] > 0) $reasons['skipped'] = $out['refused'];
            return $out + ['reasons' => $reasons, 'receipt' => true];
        }
        // Geofabrik's batch {seen, kept}: kept is stored; the rest of seen is refused, named
        if (isset($answer['seen'], $answer['kept'])) {
            $out['stored'] = max(0, (int) $answer['kept']);
            $out['refused'] = max(0, (int) $answer['seen'] - (int) $answer['kept']);
            if ($out['refused'] > 0) $reasons['not kept'] = $out['refused'];
            return $out + ['reasons' => $reasons, 'receipt' => true];
        }
        foreach (self::COUNTS as $col => $keys) foreach ($keys as $k) {
>>>>>>> NEW

QUESTIONS:
- tools/control-board-tests/loads-receipt.php is a file the ticket asks the apply session to add, but I was shown neither w0-receipt.php nor its harness and may only change the two files named, so I did not write it. Should the apply session write it, and may it model its own harness on w0-receipt.php?
- Does IntakeStager::stage return only 'staged' and 'auto_imported' lists, or also keys such as 'refused' or 'merged'? I derive skipped by subtraction so it is correct either way, but staged = (staged + auto_imported) minus listed assumes every listed row that staged was counted in one of those two lists.
- Doubled counting is possible if stage() returns staged items for listed rows that it merges into existing records instead of staging; if so, staged could understate. The subtraction is floored at 0 so it never goes negative, but I cannot check it without seeing IntakeStager.
