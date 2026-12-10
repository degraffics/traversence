PLAN:
- Thresholds.php: add GATES entry `load_batch_budget_secs` (number, 80, 10-110, step 5, 'seconds') right after `draft_max_files`, with its reason (under the worker's 120 s read; IR-0001).
- OpenLoads::batch: read the budget with Thresholds::get at entry and take a start time. Take a budget at all only when the batch is called with a `$no` or `$recheck` (the loads.php path), so a bare call keeps the old behaviour ("no budget = old behaviour").
- The chunk loop: process the rows in chunks of 100 until the budget is spent. Each chunk is parsed, folded, resolved and staged on its own. Only the chunks fully done count toward 'seen', 'staged', 'listed', 'closed' and 'skipped'. 'rest' is the number of rows left, and 'secs' is the elapsed time.
- Folding per chunk, not over the whole batch, is a small loss: duplicates that straddle a chunk boundary are not merged by the fold. They still pass through the identity check and the stager. When no budget applies, the whole batch is one chunk, so the old behaviour is unchanged.
- The open_loads totals add only what was done. batchKeep stores the result, including 'rest' and 'secs', so a resent batch number answers the same.
- loads.php: 'rest' and 'secs' pass through in the reply automatically, because they are in the result array. Add an error_log for a batch over 60 s.
- Assumes: Thresholds::get($pdo, 'load_batch_budget_secs') returns an int (a number gate with an int default).
- Assumes: IntakeStager::stage returns arrays 'staged' and 'auto_imported' (as already used in this file).
- Assumes: the worker resends rows[done:] when rest>0 (the follow-up worker ticket, out of scope here).
- Tests (tools/crawler-tests/test_open_loads_budget.php) are written by the apply session.

FILES:
app/lib/Thresholds.php @ 30fa22a00193d1d3
app/lib/crawler/OpenLoads.php @ 7ec9331995c52161
website/api/crawl/loads.php @ e1fcbae36db55fad

CHANGES:
=== app/lib/Thresholds.php ===
<<<<<<< OLD
        'draft_change_chars' => ['Work queue drafts: the most a draft\'s changes may hold',
=======
        'load_batch_budget_secs' => ['Open loads: a batch\'s time budget', 'number', 80, 10, 110, 5, 'seconds', 'OpenLoads::batch (#842, IR-0001): a batch folds, resolves and stages rows in chunks until this many seconds have passed since it began, then stops and returns what it did plus the rows left (rest); under the worker\'s 120 s read. Tier 4 to confirm.'],
        'draft_change_chars' => ['Work queue drafts: the most a draft\'s changes may hold',
>>>>>>> NEW

=== app/lib/crawler/OpenLoads.php ===
<<<<<<< OLD
        $out = ['seen' => 0, 'staged' => 0, 'listed' => 0, 'closed' => 0, 'skipped' => 0];
        if (!isset(self::DATASETS[$ds])) throw new InvalidArgumentException('Unknown dataset.');
=======
        $t0 = microtime(true);
        $out = ['seen' => 0, 'staged' => 0, 'listed' => 0, 'closed' => 0, 'skipped' => 0];
        if (!isset(self::DATASETS[$ds])) throw new InvalidArgumentException('Unknown dataset.');
        require_once __DIR__ . '/../Thresholds.php';
        $budget = ($no !== null || func_num_args() >= 7) ? max(1, (int) Thresholds::get($pdo, 'load_batch_budget_secs')) : 0;   // 0: no budget, the old behaviour
        $all = array_slice($rows, 0, 2000);
        $chunkSize = $budget > 0 ? 100 : max(1, count($all));
        $pos = 0; $touched = [];
>>>>>>> NEW
=== app/lib/crawler/OpenLoads.php ===
<<<<<<< OLD
        $cands = [];
        foreach (array_slice($rows, 0, 2000) as $r) {
            $out['seen']++;
=======
        while ($pos < count($all) && ($budget === 0 || $pos === 0 || microtime(true) - $t0 < $budget)) {
        $chunk = array_slice($all, $pos, $chunkSize); $pos += count($chunk);
        $cands = [];
        foreach ($chunk as $r) {
            $out['seen']++;
>>>>>>> NEW
=== app/lib/crawler/OpenLoads.php ===
<<<<<<< OLD
        foreach ($cands as $c) { $m = ListingIdentity::resolve($pdo, $c); if (in_array($m['kind'], ['same', 'covered'], true)) { $out['listed']++; $touched[] = $m['id']; } $new[] = $c; }   // listed ones still stage: their source joins the listing's identity (R11)
        $touched = $touched ?? [];
        if ($new) {
=======
        foreach ($cands as $c) { $m = ListingIdentity::resolve($pdo, $c); if (in_array($m['kind'], ['same', 'covered'], true)) { $out['listed']++; $touched[] = $m['id']; } $new[] = $c; }   // listed ones still stage: their source joins the listing's identity (R11)
        if ($new) {
>>>>>>> NEW
=== app/lib/crawler/OpenLoads.php ===
<<<<<<< OLD
            foreach ((array) $r['auto_imported'] as $a) if (is_array($a) && !empty($a['entity_id'])) $touched[] = (int) $a['entity_id'];
        }
=======
            foreach ((array) $r['auto_imported'] as $a) if (is_array($a) && !empty($a['entity_id'])) $touched[] = (int) $a['entity_id'];
        }
        }
        if ($budget > 0) { $out['rest'] = count($all) - $pos; $out['secs'] = round(microtime(true) - $t0, 1); }
>>>>>>> NEW

=== website/api/crawl/loads.php ===
<<<<<<< OLD
    // the reply first, then the recheck on what it touched
=======
    if (($res['secs'] ?? 0) > 60) error_log('api/crawl/loads.php: batch ' . ($no ?? '-') . ' of ' . $ds . ' ' . $key . ' took ' . $res['secs'] . ' s, ' . ($res['rest'] ?? 0) . ' rows left');
    // the reply first, then the recheck on what it touched
>>>>>>> NEW

QUESTIONS:
