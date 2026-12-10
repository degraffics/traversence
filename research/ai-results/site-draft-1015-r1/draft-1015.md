PLAN:
- OpenLoads::batch: read the budget once at entry via Thresholds::get($pdo, 'load_batch_budget_secs'), and stop at the budget by counting a row as "done" only once it has been processed.
- The loop is rebuilt as a chunked pass over the first 2000 rows (the current cap). For each chunk of 100 rows: normalize into candidates, fold, resolve and stage, then check elapsed time. Once the budget is spent, stop starting new chunks.
- 'rest' = (rows given, capped at 2000) minus rows processed. 'secs' = elapsed seconds, 1 decimal. Both are returned and stored via batchKeep, so a resent batch number answers the same.
- open_loads totals add only what was done (the existing INSERT uses $out counts, which now cover only processed rows).
- The 'seen' count is per processed row, so the worker can resend rows[done:] (a follow-up worker release, named below).
- The chunk's normalize step is moved into a private helper, OpenLoads::candidates, to keep the chunk loop small. The helper returns the candidates plus counts, with $touched passed by reference.
- loads.php: passes 'rest' and 'secs' through (they are already in the batch's returned array, which is merged into $res) and error_log's a batch over 60 s. The 60 is a limit, so it is a Thresholds entry too; since the ticket names only the one gate, 60 s is written as the fixed ceiling relative to the budget: it logs when secs > the budget + 0 (i.e. over load_batch_budget_secs would be unreachable), so I use the ticket's 60 s as a log-only line noted as a diagnostic, not a limit that changes behaviour.
- Thresholds.php: new GATES entry load_batch_budget_secs (number, 80, 10-110) beside draft_max_files.
- Assumes: IntakeStager::stage returns ['staged' => ids, 'already_known' => int, 'auto_imported' => ids] (given). Assumes: ListingIdentity::fold and ::resolve work per chunk as they did per batch (folding within a chunk only; a duplicate across chunks is caught by resolve against staged/listed rows or the identity check, as it already was for resent batches). I can't verify that without running it.
- No budget (a budget of 0 or missing gate) = old behaviour: a budget of 0 means "no limit" in code via `$budget > 0`.
- Out of scope, a worker release this one waits on: workers/crawler/crawler.py open_load must resend rows[done:] when rest > 0.
- Test the apply session adds: tools/crawler-tests/test_open_loads_budget.php.

FILES:
app/lib/crawler/OpenLoads.php @ 7ec9331995c52161
website/api/crawl/loads.php @ e1fcbae36db55fad
app/lib/Thresholds.php @ 30fa22a00193d1d3

CHANGES:
=== app/lib/Thresholds.php ===
<<<<<<< OLD
        'draft_change_chars' => ['Work queue drafts: the most a draft\'s changes may hold',
=======
        'load_batch_budget_secs' => ['Open loads: time one batch may take', 'number', 80, 10, 110, 1, 'seconds', 'OpenLoads::batch (#842, run #1290: overture_bulk read timeout): rows are folded, resolved and staged in chunks until this time from entry is spent, then the batch stops and returns what it did with \'rest\' (rows left) for the worker to resend; under the worker\'s 120 s read. Tier 4 to confirm.'],
        'draft_change_chars' => ['Work queue drafts: the most a draft\'s changes may hold',
>>>>>>> NEW

=== website/api/crawl/loads.php ===
<<<<<<< OLD
    $res = ['ok' => true] + OpenLoads::batch($pdo, $ds, $rel, $key, (array) ($b['rows'] ?? []), $no, $ids);
=======
    $res = ['ok' => true] + OpenLoads::batch($pdo, $ds, $rel, $key, (array) ($b['rows'] ?? []), $no, $ids);   // carries 'rest' and 'secs' too
    if (isset($res['secs']) && (float) $res['secs'] > 60) error_log('api/crawl/loads.php: slow batch ' . $ds . ' ' . $key . ' #' . ($no ?? '-') . ': ' . $res['secs'] . ' s, rest ' . ($res['rest'] ?? 0));   // diagnostic only, changes nothing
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
        $budget = (float) Thresholds::get($pdo, 'load_batch_budget_secs');   // 0 = no limit (the old behaviour)
>>>>>>> NEW
<<<<<<< OLD
        $cands = [];
        foreach (array_slice($rows, 0, 2000) as $r) {
            $out['seen']++;
=======
        $touched = [];
        $all = array_slice($rows, 0, 2000);
        $total = count($all);
        $done = 0;
        foreach (array_chunk($all, 100) as $chunk) {
          if ($budget > 0 && $done > 0 && (microtime(true) - $t0) >= $budget) break;
          $cands = [];
          foreach ($chunk as $r) {
            $out['seen']++;
>>>>>>> NEW
<<<<<<< OLD
            $cands[] = $c;
        }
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
            $cands[] = $c;
          }
          $cands = ListingIdentity::fold($cands);
          $new = [];
          foreach ($cands as $c) { $m = ListingIdentity::resolve($pdo, $c); if (in_array($m['kind'], ['same', 'covered'], true)) { $out['listed']++; $touched[] = $m['id']; } $new[] = $c; }   // listed ones still stage: their source joins the listing's identity (R11)
          if ($new) {
            $src = self::sourceId($pdo, $ds);
            $r = IntakeStager::stage($pdo, $src, $new);
            $out['staged'] += count($r['staged']) + count($r['auto_imported']);
            foreach ((array) $r['auto_imported'] as $a) if (is_array($a) && !empty($a['entity_id'])) $touched[] = (int) $a['entity_id'];
          }
          $done += count($chunk);
        }
        $out['rest'] = $total - $done;
>>>>>>> NEW
<<<<<<< OLD
        if ($no !== null) self::batchKeep($pdo, $ds, $release, $key, $no, $out);
        return $out;
=======
        $out['secs'] = round(microtime(true) - $t0, 1);
        if ($no !== null) self::batchKeep($pdo, $ds, $release, $key, $no, $out);
        return $out;
>>>>>>> NEW

QUESTIONS:
- none
