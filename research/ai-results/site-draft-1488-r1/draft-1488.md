PLAN:
- Thresholds.php: add GATES keys `batch_look_timeout` (30 s, 5-45) and `batch_tick_budget` (35 s, 10-44), each with its reason; both wait on Tier 4 to confirm.
- BatchRun::raw takes a per-call `$timeout` (default 120, kept for submit). BatchRun::http takes and passes `$timeout`. Look and answers calls pass Thresholds::get(batch_look_timeout) (read by a small helper `lookTimeout`, with a fallback to 30 if Thresholds can't be read).
- A look timeout comes back as code 0 and "Couldn't reach Claude (...)", which tick() already sends to `trouble()` (backoff), so nothing else is needed there.
- tick(): `hrtime(true)` start; before each row, if the budget is used, stop and leave the rest due (not claimed, so they are taken next minute). LIMIT 10 stays. The budget is read once per tick.
- finish() calls http for answers: it uses the same look timeout, so a fetch also ends inside the kill.
- The 120 s submit timeout is the old value kept in code; it is a pre-existing curl timeout on a non-job path (submit is not run inside batch_tick). Assumes: the submit default is left as it was.
- Assumes: Thresholds::get(PDO, string) returns int for integer defaults (the defaults are integers, so int).
- Assumes: Dispatcher.php needs no change (class stays fast), per the brief.
- Tests under tools/ are written by the applying session.

FILES:
app/lib/Thresholds.php @ 6e447ec6e3a6e52f
app/lib/BatchRun.php @ 073fe34061aa171e

CHANGES:
=== app/lib/Thresholds.php ===
<<<<<<< OLD
        'draft_wait_min' => ['Work queue drafts: a ticket the mirror didn\'t answer for waits', 'number', 30, 1, 1440, 5, 'minutes',
=======
        // batch_tick is class fast (a 45 s kill, 2 strikes then set aside): a look must end inside it (#1488). Suggested defaults, each waits on its Tier 4 verdict.
        'batch_look_timeout' => ['Batches: a look or answers fetch call may take at most', 'number', 30, 5, 45, 1, 'seconds', 'BatchRun::raw (#1488): the batch_tick job is killed at 45 seconds, so a look at a batch or a fetch of its answers must end inside it; a timeout is a reach failure and backs off (BatchRun::trouble). A submit is not part of the tick and keeps its own 120 seconds. Tier 4 to confirm.'],
        'batch_tick_budget' => ['Batches: one tick stops taking batches after', 'number', 35, 10, 44, 1, 'seconds', 'BatchRun::tick (#1488): once this long has passed in one tick no new batch row is taken; the rows left stay due and are taken the next minute (the claim guards overlaps). Kept under the 45 second kill. Tier 4 to confirm.'],
        'draft_wait_min' => ['Work queue drafts: a ticket the mirror didn\'t answer for waits', 'number', 30, 1, 1440, 5, 'minutes',
>>>>>>> NEW

=== app/lib/BatchRun.php ===
<<<<<<< OLD
    private static function http(string $method, string $url, ?array $json = null, string $what = 'look'): array
    {
        [$code, $body] = self::raw($method, $url, $json);
=======
    private static function http(string $method, string $url, ?array $json = null, string $what = 'look', int $timeout = 120): array
    {
        [$code, $body] = self::raw($method, $url, $json, $timeout);
>>>>>>> NEW
<<<<<<< OLD
    private static function raw(string $method, string $url, ?array $json = null): array
    {
=======
    /** The seconds a look or an answers fetch may take (Thresholds batch_look_timeout, #1488): inside the job's 45 second kill. */
    private static function lookTimeout(PDO $pdo): int
    {
        try { require_once __DIR__ . '/Thresholds.php'; return max(5, (int) Thresholds::get($pdo, 'batch_look_timeout')); }
        catch (Throwable $x) { return 30; }   // the suggested default of batch_look_timeout
    }

    private static function raw(string $method, string $url, ?array $json = null, int $timeout = 120): array
    {
>>>>>>> NEW
<<<<<<< OLD
CURLOPT_TIMEOUT => 120, CURLOPT_CONNECTTIMEOUT => 10,
=======
CURLOPT_TIMEOUT => $timeout, CURLOPT_CONNECTTIMEOUT => min(10, $timeout),
>>>>>>> NEW
<<<<<<< OLD
    public static function tick(PDO $pdo): array
    {
        $out = [];
=======
    public static function tick(PDO $pdo): array
    {
        $out = [];
        $t0 = hrtime(true);   // monotonic start: one tick stops taking rows past its budget (#1488)
        try { require_once __DIR__ . '/Thresholds.php'; $budget = max(10, (int) Thresholds::get($pdo, 'batch_tick_budget')); }
        catch (Throwable $x) { $budget = 35; }   // the suggested default of batch_tick_budget
        $look = self::lookTimeout($pdo);
>>>>>>> NEW
<<<<<<< OLD
        foreach ($rows as $r) {
            $id = (int) $r['id']; $ticket = (int) $r['ticket']; $bid = (string) $r['batch_id'];
=======
        foreach ($rows as $r) {
            if ((hrtime(true) - $t0) / 1e9 >= $budget) { $out[] = 'The tick\'s time is used: the rest are taken next minute.'; break; }   // not claimed: they stay due
            $id = (int) $r['id']; $ticket = (int) $r['ticket']; $bid = (string) $r['batch_id'];
>>>>>>> NEW
<<<<<<< OLD
            [$code, $body] = self::http('GET', self::API . '/' . rawurlencode($bid));
=======
            [$code, $body] = self::http('GET', self::API . '/' . rawurlencode($bid), null, 'look', $look);
>>>>>>> NEW
<<<<<<< OLD
            $out[] = self::finish($pdo, $r, (string) ($j['results_url'] ?? ''));
=======
            $out[] = self::finish($pdo, $r, (string) ($j['results_url'] ?? ''), $look);
>>>>>>> NEW
<<<<<<< OLD
    private static function finish(PDO $pdo, array $r, string $url): string
=======
    private static function finish(PDO $pdo, array $r, string $url, int $timeout = 30): string
>>>>>>> NEW
<<<<<<< OLD
        [$code, $body] = self::http('GET', $url, null, 'answers');
=======
        [$code, $body] = self::http('GET', $url, null, 'answers', $timeout);
>>>>>>> NEW
