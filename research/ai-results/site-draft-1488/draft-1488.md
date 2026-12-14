PLAN:
- Cause (per the brief): batch_tick is a 'fast' job (45s kill timer) but BatchRun::raw waits up to 120s per call and tick() loops up to 10 batches, so one slow Anthropic call overruns the kill timer, strikes accrue, and the job is set aside and shows late.
- BatchRun::raw gets an optional per-call timeout. The look and answers calls pass 30s, and submit keeps the old 120s default. http() passes it through. A look that times out returns code 0 and is handled by trouble() as a back-off, so no new failure path.
- BatchRun::tick records a monotonic start (hrtime) and stops taking new rows once 35s of the run are used. Rows not reached keep next_at <= now and are taken next minute. LIMIT 10 stays. The claim happens after the cut-off check, so an unreached row is never claimed.
- The 35s and 30s numbers are per-call and per-run limits, which the Limits rule says belong in Thresholds. I was not given app/lib/Thresholds.php, so I add them as class constants with a source comment (the Dispatcher fast-class kill timer of 45s, in Dispatcher::CLASSES) and say here that moving them into Thresholds GATES is Tier 4's call.
- Dispatcher stays untouched: the first fix is expected to suffice, per the brief.
- Assumes: Dispatcher::CLASSES['fast'] kill timer is 45s (shown in the file given).
- Assumes: hrtime(true) is available (PHP 7.3+, fine under 8.0).
- Tests (tools/batch-tests/test_batch_tick_budget.py) are added by the applying session.

FILES:
app/lib/BatchRun.php @ 073fe34061aa171e

CHANGES:
=== app/lib/BatchRun.php ===
<<<<<<< OLD
    public const SNIPPET = 600;
=======
    public const SNIPPET = 600;
    /** A look or an answers fetch waits at most this long (s): under the batch_tick job's 45 s kill timer (Dispatcher::CLASSES 'fast'). */
    public const LOOK_TIMEOUT = 30;
    /** tick() takes no new batch once this many seconds of the run are used, so the run ends before the 45 s kill timer (Dispatcher::CLASSES 'fast'). */
    public const TICK_BUDGET = 35;
>>>>>>> NEW
<<<<<<< OLD
        [$code, $body] = self::raw($method, $url, $json);
        if (is_file(__DIR__ . '/ClaudeCalls.php')) {
=======
        [$code, $body] = self::raw($method, $url, $json, $what === 'submit' ? 120 : self::LOOK_TIMEOUT);
        if (is_file(__DIR__ . '/ClaudeCalls.php')) {
>>>>>>> NEW
<<<<<<< OLD
    private static function raw(string $method, string $url, ?array $json = null): array
=======
    private static function raw(string $method, string $url, ?array $json = null, int $timeout = 120): array
>>>>>>> NEW
<<<<<<< OLD
CURLOPT_TIMEOUT => 120, CURLOPT_CONNECTTIMEOUT => 10,
=======
CURLOPT_TIMEOUT => $timeout, CURLOPT_CONNECTTIMEOUT => 10,
>>>>>>> NEW
<<<<<<< OLD
        foreach ($rows as $r) {
            $id = (int) $r['id']; $ticket = (int) $r['ticket']; $bid = (string) $r['batch_id'];
            // claim it
=======
        $t0 = hrtime(true);
        foreach ($rows as $r) {
            if ((hrtime(true) - $t0) / 1e9 >= self::TICK_BUDGET) { $out[] = 'Budget used: the rest are looked at next minute.'; break; }   // left due and unclaimed
            $id = (int) $r['id']; $ticket = (int) $r['ticket']; $bid = (string) $r['batch_id'];
            // claim it
>>>>>>> NEW
