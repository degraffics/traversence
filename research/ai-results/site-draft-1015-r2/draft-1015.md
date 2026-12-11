PLAN:
- OpenLoads::batch gets a time budget measured from entry: the key is load_batch_budget_secs, read with Thresholds::get($pdo, 'load_batch_budget_secs'), default 80, range 10-110 (under the worker's 120 s read).
- The batch cuts the first 2000 rows into chunks of 100 and, for each chunk, runs fold, resolve and stage, stopping when the budget is spent (checked before each chunk).
- Chunk size is a fixed internal split, not a limit on rows, so it stays in code with a comment. The 2000-row slice is the existing code's cap and stays as is.
- Reply keys: the usual counts plus 'rest' (rows left unprocessed) and 'secs' (seconds spent, 1 decimal). 'seen' counts only the rows done. 'rest' is count(rows sliced to 2000) minus the rows done.
- open_loads totals add only the rows done. batchKeep stores the result with 'rest' and 'secs', so a resent batch number answers the same.
- No budget = old behaviour: if Thresholds::get returns 0 or less, nothing is cut (the setting's min is 10, so this only occurs if the setting is unreadable).
- loads.php passes 'rest' and 'secs' through (the batch result is already merged into $res, so no change is needed there beyond the log), and calls error_log for a batch over 60 s.
- Thresholds.php gets a new GATES entry, load_batch_budget_secs, beside draft_max_files.
- Assumes: ListingIdentity::fold(array $finds): array takes candidate arrays and returns them folded (given as a reference). It is called per chunk, so duplicates split across chunks are not folded together; the later one resolves to 'same' once the earlier is staged or imported, or stages as its own row.
- Assumes: IntakeStager::stage returns ['staged' => int[], 'already_known' => int, 'auto_imported' => int[]] (given as a reference).
- Assumes: Thresholds::get($pdo, key) returns an int for a number gate with an int default (shown in the file).
- A worker change is out of scope and has its own ticket: workers/crawler/crawler.py open_load must resend rows[done:] when rest>0. Until then, rows left over are not loaded by the worker, but the read timeout no longer happens.
- The seen counter is incremented per row in the chunk loop; the chunk loop wraps the candidate-building loop, so $out['seen'] is counted only for rows reached.
- $touched is declared up front, replacing the `$touched ?? []` trick.

FILES:
app/lib/crawler/OpenLoads.php @ 7ec9331995c52161
website/api/crawl/loads.php @ e1fcbae36db55fad
app/lib/Thresholds.php @ 30fa22a00193d1d3

CHANGES:
=== app/lib/crawler/OpenLoads.php ===
<<<<<<< OLD
        $out = ['seen' => 0, 'staged' => 0, 'listed' => 0, 'closed' => 0, 'skipped' => 0];
        if (!isset(self::DATASETS[$ds])) throw new InvalidArgumentException('Unknown dataset.');
=======
        $t0 = microtime(true);
        $out = ['seen' => 0, 'staged' => 0, 'listed' => 0, 'closed' => 0, 'skipped' => 0];
        if (!isset(self::DATASETS[$ds])) throw new InvalidArgumentException('Unknown dataset.');
        require_once __DIR__ . '/../Thresholds.php';
        $budget = (int) Thresholds::get($pdo, 'load_batch_budget_secs');   // 0 or less: no budget (the old behaviour)
>>>>>>> NEW
<<<<<<< OLD
        $cands = [];
        foreach (array_slice($rows, 0, 2000) as $r) {
            $out['seen']++;
=======
        $rows = array_slice($rows, 0, 2000);
        $total = count($rows);
        $touched = [];
        $pos = 0;
        $chunkSize = 100;   // an internal split so the budget is checked often; it limits nothing
        while ($pos < $total) {
        if ($budget > 0 && $pos > 0 && (microtime(true) - $t0) >= $budget) break;
        $cands = [];
        foreach (array_slice($rows, $pos, $chunkSize) as $r) {
            $out['seen']++;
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
            foreach ((array) $r['auto_imported'] as $a) if (is_array($a) && !empty($a['entity_id'])) $touched[] = (int) $a['entity_id'];
        }
=======
        $cands = ListingIdentity::fold($cands);
        $new = [];
        foreach ($cands as $c) { $m = ListingIdentity::resolve($pdo, $c); if (in_array($m['kind'], ['same', 'covered'], true)) { $out['listed']++; $touched[] = $m['id']; } $new[] = $c; }   // listed ones still stage: their source joins the listing's identity (R11)
        if ($new) {
            $src = self::sourceId($pdo, $ds);
            $r = IntakeStager::stage($pdo, $src, $new);
            $out['staged'] += count($r['staged']) + count($r['auto_imported']);
            foreach ((array) $r['auto_imported'] as $a) if (is_array($a) && !empty($a['entity_id'])) $touched[] = (int) $a['entity_id'];
        }
        $pos += $chunkSize;
        }
        $done = min($pos, $total);
        $out['rest'] = $total - $done;
        $out['secs'] = round(microtime(true) - $t0, 1);
>>>>>>> NEW

=== website/api/crawl/loads.php ===
<<<<<<< OLD
    $res = ['ok' => true] + OpenLoads::batch($pdo, $ds, $rel, $key, (array) ($b['rows'] ?? []), $no, $ids);
=======
    $res = ['ok' => true] + OpenLoads::batch($pdo, $ds, $rel, $key, (array) ($b['rows'] ?? []), $no, $ids);   // carries 'rest' and 'secs' through to the worker
    if (($res['secs'] ?? 0) > 60) error_log('api/crawl/loads.php: a batch took ' . $res['secs'] . ' s (' . $ds . ' ' . $key . ', rest ' . ($res['rest'] ?? 0) . ')');
>>>>>>> NEW

=== app/lib/Thresholds.php ===
<<<<<<< OLD
        'draft_max_files' => ['Work queue drafts: files one draft may touch',
=======
        'load_batch_budget_secs' => ['Open loads: a batch\'s time budget', 'number', 80, 10, 110, 5, 'seconds', 'OpenLoads::batch (#842, run #1290: an overture_bulk read timeout): rows are folded, resolved and staged in chunks until this much time has passed since entry, then the batch stops and answers with rest (rows left) and secs. Under the worker\'s 120 s read. Tier 4 to confirm.'],
        'draft_max_files' => ['Work queue drafts: files one draft may touch',
>>>>>>> NEW
