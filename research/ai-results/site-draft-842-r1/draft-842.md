PLAN:
Cause and constraint: the last draft returned a budget-cut batch as success with 'rest', counted the cut rows as seen, and let a resend replay the same answer, so cut rows were never staged unless the worker resends 'rest'. Both review points are fixed here.
- Budget: read from Thresholds as `load_batch_budget_secs`, suggested default 80 s (under the worker's 120 s read, which leaves time for the reply). Thresholds::get falls back to 80 if the setting is missing. It is a setting in the Thresholds table, ruled by Tier 4 (Jason, 2026-12-10).
- OpenLoads::batch: the budget starts at entry and is checked before each row in the row loop (cheap, no database work) and before each ListingIdentity::resolve in the resolve loop. The staging step (IntakeStager::stage) runs unbounded but only on the rows already resolved, so those are not cut.
- Silent loss: a cut batch returns only the rows it took in 'seen', 'rest' (rows left from the first unread row) and 'secs'. 'seen' no longer counts the unread rows, and open_loads is not credited for them. This reverses the last draft, which counted them as seen.
- The cut is made over the whole batch (parse and resolve together): if the parse loop is cut at row k, only rows 0..k-1 are folded, resolved and staged, and 'rest' = total - k. If the resolve loop is cut, the unresolved candidates are not staged either; 'seen' is then corrected to the number of source rows those resolved candidates came from. To keep this exact, each candidate carries its source row index in a side array, and a cut at candidate j gives rest = total - (index of the first unresolved candidate's row). Folded duplicates of a resolved row stay with it, since fold merges within the resolved set only.
- Resend: batchKeep stores the result with 'rest' as before. A resent batch number answers the same, including 'rest'. The worker must send the 'rest' rows as a NEW batch number. That is the worker change, named below.
- Worker side (not a site file, must ship first or in the same release): workers/crawler/crawler.py load_batch must, when a reply has rest>0, send the last 'rest' rows of that batch as the next batch number (rows[len(rows)-rest:]), looping until rest=0, and must treat a reply with rest>0 as incomplete, never as the town finished. Until that ships, the site would report 'rest' and the rows would stay unstaged. To make loss visible rather than silent, loads.php logs every non-zero 'rest' with error_log. Done when the worker change is released together with this one.
- loads.php: passes 'rest' and 'secs' through (they are already in the array that batch returns, so `$res` carries them), and logs a batch over 60 s, or with rest>0, with error_log (dataset, key, batch, rows, secs, rest).
Assumes: Thresholds::get($pdo, name) returns the stored value or null/'' when unset (as used for load_towns_per_run and geofabrik_days). The hard-coded fallback 80 is used only when the setting is missing, and the setting itself is added through Thresholds by the apply session (default 80, reason: under the worker's 120 s read; a longer cut risks the read timeout, a shorter one makes more resends).
Assumes: the Thresholds table accepts a new name by its setting registry; adding the registry entry is outside the files given, so the apply session adds it with the default and reason above.
Assumes: tools/crawler-tests/test_open_loads_budget.php is written by the apply session, as the ticket says.
Assumes: batch's by-reference `$recheck` and the func_num_args() test are unchanged.

FILES:
app/lib/crawler/OpenLoads.php @ 7ec9331995c52161
website/api/crawl/loads.php @ e1fcbae36db55fad

CHANGES:
=== app/lib/crawler/OpenLoads.php ===
<<<<<<< OLD
        $out = ['seen' => 0, 'staged' => 0, 'listed' => 0, 'closed' => 0, 'skipped' => 0];
        if (!isset(self::DATASETS[$ds])) throw new InvalidArgumentException('Unknown dataset.');
=======
        $out = ['seen' => 0, 'staged' => 0, 'listed' => 0, 'closed' => 0, 'skipped' => 0];
        $t0 = microtime(true);
        if (!isset(self::DATASETS[$ds])) throw new InvalidArgumentException('Unknown dataset.');
        // the time budget (Thresholds load_batch_budget_secs, suggested 80 s: under the worker's 120 s read, so the reply still reaches it)
        require_once __DIR__ . '/../Thresholds.php';
        $budget = 80;
        try { $bv = Thresholds::get($pdo, 'load_batch_budget_secs'); if (is_numeric($bv) && (int) $bv > 0) $budget = (int) $bv; } catch (Throwable $x) {}
        $spent = static function () use ($t0, $budget): bool { return (microtime(true) - $t0) >= $budget; };
>>>>>>> NEW
<<<<<<< OLD
        $cands = [];
        foreach (array_slice($rows, 0, 2000) as $r) {
            $out['seen']++;
=======
        $cands = [];
        $candRow = [];   // each candidate's row index in the batch, so a cut leaves exactly the unread rows in 'rest'
        $take = array_slice($rows, 0, 2000);
        $total = count($take);
        $cut = null;   // the index of the first row not taken, when the budget ends the batch
        foreach ($take as $i => $r) {
            if ($spent()) { $cut = $i; break; }
            $out['seen']++;
>>>>>>> NEW
<<<<<<< OLD
            $cands[] = $c;
        }
        $cands = ListingIdentity::fold($cands);
        $new = [];
        foreach ($cands as $c) { $m = ListingIdentity::resolve($pdo, $c); if (in_array($m['kind'], ['same', 'covered'], true)) { $out['listed']++; $touched[] = $m['id']; } $new[] = $c; }   // listed ones still stage: their source joins the listing's identity (R11)
        $touched = $touched ?? [];
=======
            $cands[] = $c;
            $candRow[] = $i;
        }
        $cands = ListingIdentity::fold($cands);
        $new = [];
        $touched = [];
        $resolvedTo = null;   // the first candidate not resolved, when the budget ends the batch inside the resolving
        if ($cut === null) {
            foreach ($cands as $ci => $c) {
                if ($spent()) { $resolvedTo = $ci; break; }
                $m = ListingIdentity::resolve($pdo, $c); if (in_array($m['kind'], ['same', 'covered'], true)) { $out['listed']++; $touched[] = $m['id']; } $new[] = $c;   // listed ones still stage: their source joins the listing's identity (R11)
            }
        } else {
            foreach ($cands as $c) { $m = ListingIdentity::resolve($pdo, $c); if (in_array($m['kind'], ['same', 'covered'], true)) { $out['listed']++; $touched[] = $m['id']; } $new[] = $c; }
        }
        if ($resolvedTo !== null) {
            // cut inside the resolving: the unresolved candidates are not staged, so their rows go back in 'rest'; ListingIdentity::fold may have
            // merged candidates, so the cut is taken at the first unresolved candidate's own row (never later than the rows it merged)
            $cut = $candRow[min($resolvedTo, count($candRow) - 1)] ?? $out['seen'];
            $out['seen'] = $cut;
            $out['skipped'] = min($out['skipped'], $cut);
        }
>>>>>>> NEW
<<<<<<< OLD
        $pdo->prepare('INSERT INTO open_loads (dataset, place_key, release_id, started_at, seen, staged, listed, closed) VALUES (?, ?, ?, UTC_TIMESTAMP(), ?, ?, ?, ?)
=======
        $out['rest'] = $cut === null ? 0 : max(0, $total - $cut);   // rows left, from the first unread one; the worker sends them again as the next batch
        $out['secs'] = round(microtime(true) - $t0, 1);
        $pdo->prepare('INSERT INTO open_loads (dataset, place_key, release_id, started_at, seen, staged, listed, closed) VALUES (?, ?, ?, UTC_TIMESTAMP(), ?, ?, ?, ?)
>>>>>>> NEW

=== website/api/crawl/loads.php ===
<<<<<<< OLD
    $res = ['ok' => true] + OpenLoads::batch($pdo, $ds, $rel, $key, (array) ($b['rows'] ?? []), $no, $ids);
=======
    $res = ['ok' => true] + OpenLoads::batch($pdo, $ds, $rel, $key, (array) ($b['rows'] ?? []), $no, $ids);   // carries 'rest' and 'secs' through
    if ((float) ($res['secs'] ?? 0) > 60 || (int) ($res['rest'] ?? 0) > 0) {   // a slow or cut batch, named in the run's why
        error_log('api/crawl/loads.php slow batch: dataset=' . $ds . ' key=' . $key . ' batch=' . ($no ?? '-') . ' rows=' . count((array) ($b['rows'] ?? [])) . ' secs=' . ($res['secs'] ?? '?') . ' rest=' . (int) ($res['rest'] ?? 0));
    }
>>>>>>> NEW

QUESTIONS:
