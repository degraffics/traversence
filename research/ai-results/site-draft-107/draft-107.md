PLAN:
- Thresholds: add `indexer_busy_from`, `indexer_busy_to` (site-time hours, 0 to 23), `indexer_busy_gap_x` (default 3, 0 = off), and `indexer_busy_batch_pct` (the share of the found/page batch kept in a busy hour) beside `indexer_gap_s`. The batch share is a setting because a limit is never a number in code.
- Frontier::settings: if the multiplier is above 0 and the current site-time hour is in the window [from, to), it returns gap_s x busy_gap_x, found_batch and page_batch cut to the share (at least 1), and busy=true. The window may cross midnight (from > to). from == to is an empty window, so no busy hours. Outside the window the output is unchanged apart from the extra 'busy' => false key.
- Frontier::settings takes an optional `?int $hour = null` so the test can pass an hour. Existing callers pass only $pdo, so they are unaffected. batch_max stays as it is: it is the worker's ceiling, and its found batch already follows found_batch from the settings.
- website/api/crawl/index.php: the check-in already returns `settings` whole, so 'busy' passes through. I add a top-level 'busy' key to the on-response (and the off-response) so the worker can read it without digging.
- Defaults for the busy window are suggestions pending visitor traffic data, per the brief: 9 to 21 (site time), ruled by Tier 4.
- Assumes: Thresholds::get returns an int for a number gate whose default is an int.
- Assumes: "site time" is PHP's default timezone, read with date('G'). I did not see where it is set.
- Not done here: the many-visitors test on staging (a follow-up, tools-only) and the tools/ test, which the applying session writes.

FILES:
app/lib/crawler/Frontier.php @ a485949fce77b74e
app/lib/Thresholds.php @ 175c5602d7094c82
website/api/crawl/index.php @ ef45302647e3e086

CHANGES:
=== app/lib/Thresholds.php ===
<<<<<<< OLD
        'indexer_batch_max' => ['W0 Indexer: a batch never grows past',
=======
        'indexer_busy_from' => ['W0 Indexer: busy hours start at', 'number', 9, 0, 23, 1, 'hour (site time)', 'Frontier::settings (#107, B.6): from this hour W0 is paced slower so visitors come first. A suggested default until set from visitor traffic; Tier 4 to confirm. With the end hour below; a window that crosses midnight is allowed; equal hours mean no busy window.'],
        'indexer_busy_to' => ['W0 Indexer: busy hours end at', 'number', 21, 0, 23, 1, 'hour (site time)', 'Frontier::settings (#107, B.6): busy hours run from the start hour up to, not including, this hour. A suggested default until set from visitor traffic; Tier 4 to confirm.'],
        'indexer_busy_gap_x' => ['W0 Indexer: the gap is multiplied by this in busy hours', 'number', 3, 0, 20, 1, 'times', 'Frontier::settings (#107, B.6): in busy hours the gap between batches is indexer_gap_s times this. 0 turns the busy pacing off. Tier 4 to confirm.'],
        'indexer_busy_batch_pct' => ['W0 Indexer: share of a batch kept in busy hours', 'number', 50, 10, 100, 5, '%', 'Frontier::settings (#107, B.6): in busy hours the found and page batches are cut to this share of their size (at least 1). Tier 4 to confirm.'],
        'indexer_batch_max' => ['W0 Indexer: a batch never grows past',
>>>>>>> NEW

=== app/lib/crawler/Frontier.php ===
<<<<<<< OLD
    public static function settings(PDO $pdo): array
    {
        require_once __DIR__ . '/../Thresholds.php';
        $g = fn (string $k) => Thresholds::get($pdo, $k);
        return ['found_batch' => (int) $g('indexer_found_batch'), 'page_batch' => (int) $g('indexer_page_batch'), 'batch_kb' => (int) $g('indexer_batch_kb'),
                'gap_s' => (int) $g('indexer_gap_s'), 'batch_max' => (int) $g('indexer_batch_max'), 'per_host' => (int) $g('indexer_per_host'),
                'link_net' => (int) $g('indexer_link_net'), 'max_depth' => (int) $g('indexer_max_depth')];
    }
=======
    public static function settings(PDO $pdo, ?int $hour = null): array
    {
        require_once __DIR__ . '/../Thresholds.php';
        $g = fn (string $k) => Thresholds::get($pdo, $k);
        $s = ['found_batch' => (int) $g('indexer_found_batch'), 'page_batch' => (int) $g('indexer_page_batch'), 'batch_kb' => (int) $g('indexer_batch_kb'),
              'gap_s' => (int) $g('indexer_gap_s'), 'batch_max' => (int) $g('indexer_batch_max'), 'per_host' => (int) $g('indexer_per_host'),
              'link_net' => (int) $g('indexer_link_net'), 'max_depth' => (int) $g('indexer_max_depth'), 'busy' => false];
        // busy hours (#107, B.6): visitors come first; a window may cross midnight, equal hours = none, a 0 multiplier = off
        $x = (int) $g('indexer_busy_gap_x'); $from = (int) $g('indexer_busy_from'); $to = (int) $g('indexer_busy_to');
        $h = $hour ?? (int) date('G');
        $in = $from < $to ? ($h >= $from && $h < $to) : ($from > $to && ($h >= $from || $h < $to));
        if ($x > 0 && $in) {
            $pct = max(1, min(100, (int) $g('indexer_busy_batch_pct')));
            $s['gap_s'] = $s['gap_s'] * $x;
            $s['found_batch'] = max(1, (int) floor($s['found_batch'] * $pct / 100));
            $s['page_batch'] = max(1, (int) floor($s['page_batch'] * $pct / 100));
            $s['busy'] = true;
        }
        return $s;
    }
>>>>>>> NEW

=== website/api/crawl/index.php ===
<<<<<<< OLD
    if (($why = Frontier::off($pdo)) !== null) Response::json(['ok' => true, 'on' => false, 'why' => $why, 'settings' => $set, 'sleep' => 60, 'test' => $test]);
=======
    if (($why = Frontier::off($pdo)) !== null) Response::json(['ok' => true, 'on' => false, 'why' => $why, 'settings' => $set, 'busy' => (bool) $set['busy'], 'sleep' => 60, 'test' => $test]);
>>>>>>> NEW

<<<<<<< OLD
    Response::json(['ok' => true, 'on' => true, 'why' => '', 'settings' => $set, 'work' => Frontier::work($pdo, $n),
=======
    Response::json(['ok' => true, 'on' => true, 'why' => '', 'settings' => $set, 'busy' => (bool) $set['busy'], 'work' => Frontier::work($pdo, $n),
>>>>>>> NEW
