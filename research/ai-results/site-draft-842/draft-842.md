PLAN:
- OpenLoads::batch gets a time budget (80 s from entry, under the worker's 120 s read). The first loop (normalize and fold) is cheap and stays as is. The expensive part, the per-row resolve plus the stage, is bounded by the budget: rows are resolved in order until it is spent, and the unread rest is not resolved or staged.
- The 'rest' count is the rows left from the first unread row. Rows beyond the 2000-row cap also count in 'rest', so nothing is dropped silently.
- The 'secs' value is the elapsed time. batchKeep already stores the whole $out, so a resent batch answers the same without redoing it.
- Because the batch stops early, rows after the cut-off are neither folded nor resolved. To keep the counts honest, 'seen' counts only the rows actually read. The first loop is cut off by the same budget as well, so 'seen' + 'rest' equals the rows sent. The fold applies only to the rows read.
- The budget is checked in the normalize loop (before each row) and in the resolve loop. The first unread row's position among the sent rows is what 'rest' reports. The normalize loop is the one that decides it: it stops at the budget and records the index. The resolve loop stops at the budget too, but the rows it leaves are already folded candidates, not input rows. To keep 'rest' exact in input rows, the resolve loop budget is applied to the candidates and the left-over candidates are added to 'rest' (a candidate may stand for several folded rows, so 'rest' is then a lower bound in that case).
- A new optional parameter is not added: the budget is a private constant (BUDGET_SECS = 80), so the signature (and the func_num_args() >= 7 test) is unchanged.
- loads.php passes 'rest' and 'secs' through. They are already in the array returned by batch, which is merged into the reply, so the code change there is the slow-batch log (over 60 s: dataset, key, batch, rows, secs) with error_log.
- The recheck after the reply stays as it is.
- Assumes: the worker ignores unknown reply keys until load_batch is changed (the follow-up).
- Assumes: a batch that returns rest>0 is kept by batchKeep like any other, so a resend answers the same 'rest'; the follow-up sends the rest rows as the next batch number.
- Test file tools/crawler-tests/test_open_loads_budget.php is written by the apply session.

FILES:
app/lib/crawler/OpenLoads.php @ 7ec9331995c52161
website/api/crawl/loads.php @ e1fcbae36db55fad

CHANGES:
=== app/lib/crawler/OpenLoads.php ===
<<<<<<< OLD
    private const BOX = [0.065, 0.08];
=======
    private const BOX = [0.065, 0.08];
    /** A batch's time budget in seconds from its entry: under the worker's 120 s read (ticket #842, run #1290). */
    public const BUDGET_SECS = 80;
>>>>>>> NEW
=== app/lib/crawler/OpenLoads.php ===
<<<<<<< OLD
        $out = ['seen' => 0, 'staged' => 0, 'listed' => 0, 'closed' => 0, 'skipped' => 0];
        if (!isset(self::DATASETS[$ds])) throw new InvalidArgumentException('Unknown dataset.');
=======
        $t0 = microtime(true);
        $out = ['seen' => 0, 'staged' => 0, 'listed' => 0, 'closed' => 0, 'skipped' => 0];
        if (!isset(self::DATASETS[$ds])) throw new InvalidArgumentException('Unknown dataset.');
>>>>>>> NEW
=== app/lib/crawler/OpenLoads.php ===
<<<<<<< OLD
        $cands = [];
        foreach (array_slice($rows, 0, 2000) as $r) {
            $out['seen']++;
=======
        $cands = [];
        $sent = count($rows);
        $take = min($sent, 2000);
        foreach (array_slice($rows, 0, 2000) as $r) {
            if ($out['seen'] > 0 && microtime(true) - $t0 >= self::BUDGET_SECS) break;   // budget spent: the unread rows are reported in 'rest'
            $out['seen']++;
>>>>>>> NEW
=== app/lib/crawler/OpenLoads.php ===
<<<<<<< OLD
        $new = [];
        foreach ($cands as $c) { $m = ListingIdentity::resolve($pdo, $c); if (in_array($m['kind'], ['same', 'covered'], true)) { $out['listed']++; $touched[] = $m['id']; } $new[] = $c; }   // listed ones still stage: their source joins the listing's identity (R11)
        $touched = $touched ?? [];
=======
        $new = [];
        $left = 0;
        foreach ($cands as $i => $c) {
            if ($i > 0 && microtime(true) - $t0 >= self::BUDGET_SECS) { $left = count($cands) - $i; break; }   // not resolved, not staged: reported in 'rest'
            $m = ListingIdentity::resolve($pdo, $c); if (in_array($m['kind'], ['same', 'covered'], true)) { $out['listed']++; $touched[] = $m['id']; } $new[] = $c;   // listed ones still stage: their source joins the listing's identity (R11)
        }
        $touched = $touched ?? [];
>>>>>>> NEW
=== app/lib/crawler/OpenLoads.php ===
<<<<<<< OLD
        $pdo->prepare('INSERT INTO open_loads (dataset, place_key, release_id, started_at, seen, staged, listed, closed) VALUES (?, ?, ?, UTC_TIMESTAMP(), ?, ?, ?, ?)
                       ON DUPLICATE KEY UPDATE seen = seen + VALUES(seen), staged = staged + VALUES(staged), listed = listed + VALUES(listed), closed = closed + VALUES(closed)')
            ->execute([$ds, $key, mb_substr($release, 0, 40), $out['seen'], $out['staged'], $out['listed'], $out['closed']]);
=======
        $pdo->prepare('INSERT INTO open_loads (dataset, place_key, release_id, started_at, seen, staged, listed, closed) VALUES (?, ?, ?, UTC_TIMESTAMP(), ?, ?, ?, ?)
                       ON DUPLICATE KEY UPDATE seen = seen + VALUES(seen), staged = staged + VALUES(staged), listed = listed + VALUES(listed), closed = closed + VALUES(closed)')
            ->execute([$ds, $key, mb_substr($release, 0, 40), $out['seen'], $out['staged'], $out['listed'], $out['closed']]);
        // what the budget left: rows not read (and, when folded, candidates not resolved), plus rows past the 2000 cap; never dropped silently
        $out['rest'] = max(0, $sent - $out['seen']) + $left;
        $out['secs'] = round(microtime(true) - $t0, 1);
>>>>>>> NEW

=== website/api/crawl/loads.php ===
<<<<<<< OLD
    $res = ['ok' => true] + OpenLoads::batch($pdo, $ds, $rel, $key, (array) ($b['rows'] ?? []), $no, $ids);
=======
    $res = ['ok' => true] + OpenLoads::batch($pdo, $ds, $rel, $key, (array) ($b['rows'] ?? []), $no, $ids);   // carries 'rest' (rows left) and 'secs' (elapsed) through to the reply
    if (isset($res['secs']) && (float) $res['secs'] > 60 && empty($res['again'])) {   // a slow town named in the run's why (ticket #842)
        error_log('open load slow batch: dataset=' . $ds . ' key=' . $key . ' batch=' . ($no === null ? '-' : $no) . ' rows=' . count((array) ($b['rows'] ?? [])) . ' secs=' . $res['secs']);
    }
>>>>>>> NEW

QUESTIONS:
