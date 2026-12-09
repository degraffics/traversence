PLAN:
- The cause: ControlLedger::counts() reads top-level keys. For /api/crawl/loads the reply is {seen, staged, listed, closed, skipped}. `staged` maps to review and `skipped` to refused, but `listed` and `closed` map nowhere. So stored+review+refused = 80 of 100 received. A reply with `seen` also carries no request list the ledger can count, so `received` comes from the request rows (listed()).
- The fix is a loads receipt branch in counts(): when an answer has `seen` and `staged`, count stored from `listed` (already in the listings; the source joined them), updated from `closed` (a closure signal was recorded against a listing), review from `staged`, refused from `skipped`. Name the reasons ('skipped', 'closed signal'), and set 'receipt' => true so the count alarm clears with the right wording.
- Check of OpenLoads::batch: each row increments exactly one of skipped/closed/(cands), and each cand ends up in staged or listed, except a cand that is 'same'/'covered' AND is also staged (it is counted in listed and then staged again as a new candidate), plus staged ones that stage() refuses or merges. So after folding the totals can still exceed or fall short of seen. Fold merges rows, and the tail is `new[]` which holds every cand including listed ones. So staged counts listed rows twice, and fold drops rows silently. The ticket's check is therefore real: I fix batch so that each row lands in one bucket. Listed cands are NOT staged (they go to `listed` only); the rows merged away by fold are added to `skipped`; and whatever stage() returns neither staged nor auto-imported (refused or already known) is added to `skipped`.
- Caveat: the comment says listed ones still stage so their source joins the identity (R11). Skipping staging for them would drop that behaviour, so I keep it. I instead stop counting them in `staged` (the staging stays, the counting does not): staged = staged-and-new only. In that way a row is counted once.
- Also fix a bug: `$touched[] =` is used before `$touched = $touched ?? []`. Initialise it first.
- Geofabrik: reply {seen, kept}. Add a branch: kept -> stored, seen-kept -> refused ('not kept'), so it adds up too.
- places/refresh/identity replies: I cannot see refresh.php or identity.php, and places returns {matched, closed} with no count of the results received, so the existing alarm only fires when sorted != received (received comes from request `results`). For places: matched -> updated is not in COUNTS, and unmatched results are stored as checked. I leave these as a question rather than guess.
- loads.php stays unchanged: the reply shape is stable.
- Test file: not given, so I cannot write it in the allowed files (tools/ is not in the listed files); see QUESTIONS.

FILES:
app/lib/ControlLedger.php @ 245e87801f15ecd0
app/lib/crawler/OpenLoads.php @ 7ec9331995c52161

CHANGES:
=== app/lib/ControlLedger.php ===
<<<<<<< OLD
        foreach (self::COUNTS as $col => $keys) foreach ($keys as $k) {
=======
        // a load's reply (/api/crawl/loads: {seen, staged, listed, closed, skipped}; geofabrik: {seen, kept}): every row received is in
        // exactly one outcome. listed = already ours (stored), closed = a closure signal on a listing (updated), staged = Review,
        // skipped = refused. Read as keys of the old map, listed and closed fell out: "received 100, accounted for 80"
        if (isset($answer['seen']) && (array_key_exists('staged', $answer) || array_key_exists('kept', $answer))) {
            $seen = max(0, (int) $answer['seen']);
            if (array_key_exists('kept', $answer)) {
                $out['stored'] = max(0, (int) $answer['kept']);
                $out['refused'] = max(0, $seen - $out['stored']);
                if ($out['refused'] > 0) $reasons['not kept'] = $out['refused'];
            } else {
                $out['stored'] = max(0, (int) ($answer['listed'] ?? 0));
                $out['updated'] = max(0, (int) ($answer['closed'] ?? 0));
                $out['review'] = max(0, (int) ($answer['staged'] ?? 0));
                $out['refused'] = max(0, (int) ($answer['skipped'] ?? 0));
                if ($out['refused'] > 0) $reasons['skipped'] = $out['refused'];
                if ($out['updated'] > 0) $reasons['closure signal on a listing'] = $out['updated'];
            }
            return $out + ['reasons' => $reasons, 'receipt' => true];
        }
        foreach (self::COUNTS as $col => $keys) foreach ($keys as $k) {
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
        $touched = [];
        $before = count($cands);
        $cands = ListingIdentity::fold($cands);
        $out['skipped'] += max(0, $before - count($cands));   // rows folded into another: not dropped silently
        $new = []; $newOnly = 0;
        foreach ($cands as $c) {
            $m = ListingIdentity::resolve($pdo, $c);
            if (in_array($m['kind'], ['same', 'covered'], true)) { $out['listed']++; $touched[] = $m['id']; } else $newOnly++;
            $new[] = $c;   // listed ones still stage: their source joins the listing's identity (R11), but are counted once, as listed
        }
        if ($new) {
            $src = self::sourceId($pdo, $ds);
            $r = IntakeStager::stage($pdo, $src, $new);
            $out['staged'] = min($newOnly, count($r['staged']) + count($r['auto_imported']));
            $out['skipped'] += max(0, $newOnly - $out['staged']);   // new rows the stager neither staged nor imported
>>>>>>> NEW

QUESTIONS:
- tools/control-board-tests/loads-receipt.php is not among the files I was given, and I cannot see w0-receipt.php to model it; the test needs to be drafted with those files.
- website/api/crawl/refresh.php and identity.php were not provided, and places.php answers {matched, closed} with no count of results it set aside; I cannot map their keys without seeing them (places: unmatched results are written as checked but counted nowhere, so a places call with unmatched results may still show a gap).
- Is it right that a 'listed' row (already ours) counts as stored, and a closure signal as updated? I assumed so from the brief.
