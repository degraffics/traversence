PLAN:
- Preflight::supabase: when Supabase answers, the table is locked, the task is on (or the system is not started), and the backlog is shrinking, the line now returns state 'behind' instead of 'ok'/'bad'. The words are "Behind: N to go, about X days", using the existing $behind, $rate and eta. 'bad' is kept for Supabase down, unlocked, task off after Start, or no shrink for 24 h.
- Preflight::alarm: a 'behind' result is raised as a notice, so there is no trip and no SYSTEM ALARM. Alarm title and words are built from the 'Behind' line.
- Preflight::markOf: add 'behind' => 'Behind' to MARKS; summary counts it under its own key (the existing counters already tolerate new keys).
- ControlAlarms::actionOf: a pf: alarm whose component/reading is the behind line shows 'Behind: N to go' instead of 'Down: the system is still trying'.
- Vectors::tick: stores the stop reason in SearchIndex state 'vectors:stop' (the Gemini::room refusal text, or empty when the batch completed). Vectors::embed records the refusal in a static, read by tick.
- Cause of the ~8 an hour fill (to be named on the ticket): embed() returns null on the first Gemini::room refusal and tick() breaks. Room() lets background calls reach only max(20, bg*dayfraction+20) by now, shared with all other Gemini background work, so the hourly 50-batch is cut short. Gemini::room is unchanged and no pace change is made here. Raising gemini_daily/reserve must stay within the 1,000/day free tier and AI cap, and is a "Suggest a change to decisions/0163 §11".
- Assumes: Preflight::alarm treats any state outside ok/na/bad/warn as no alarm, so 'behind' must be mapped to 'warn' for the alarm path only (done below: it passes $out['s'] = 'warn' only for alarm and keeps 'behind' stored).
- Assumes: Gemini::room's refusal string is the only reason embed returns null before the HTTP call; HTTP failures remain unlabelled.
- Assumes: the tests under tools/ are added by the apply session.

FILES:
app/lib/Preflight.php @ 5723c7f980d88d3f
app/lib/ControlAlarms.php @ c93c924816554fb1
app/lib/Vectors.php @ f0dc73f6e16003e5

CHANGES:
=== app/lib/Preflight.php ===
<<<<<<< OLD
    public const MARKS = ['ok' => 'Ready', 'warn' => 'On a backup', 'bad' => 'Not ready', 'na' => 'Not needed yet', 'wait' => 'Waiting', 'new' => 'Not run yet'];
=======
    public const MARKS = ['ok' => 'Ready', 'warn' => 'On a backup', 'bad' => 'Not ready', 'na' => 'Not needed yet', 'wait' => 'Waiting', 'new' => 'Not run yet', 'behind' => 'Behind'];
>>>>>>> NEW
<<<<<<< OLD
            $key = 'pf:' . $id; $s = (string) $out['s'];
=======
            $key = 'pf:' . $id; $s = (string) $out['s'];
            if ($s === 'behind') $s = 'warn';   // incomplete but working: a notice, never a trip (ticket #220)
>>>>>>> NEW
<<<<<<< OLD
        $ok = $locked && !$stall && !$offAfterStart;
=======
        $ok = $locked && !$stall && !$offAfterStart;
        $isBehind = $ok && !$complete;
>>>>>>> NEW
<<<<<<< OLD
        return [$ok ? 'ok' : 'bad', 'Awake, ' . $r[3] . ' ms. The index holds '
=======
        $stopWhy = ''; try { $stopWhy = (string) SearchIndex::state($pdo, 'vectors:stop'); } catch (Throwable $x) {}
        $lead = $isBehind ? 'Behind: ' . number_format($behind) . ' to go' . ($done > 0 && $rate > 0 ? ', about ' . self::eta($behind / max(1, $rate)) : ', rate not measured yet') . '. ' . ($stopWhy !== '' ? 'Last batch stopped: ' . $stopWhy . ' ' : '') : '';
        return [$isBehind ? 'behind' : ($ok ? 'ok' : 'bad'), $lead . 'Awake, ' . $r[3] . ' ms. The index holds '
>>>>>>> NEW

=== app/lib/ControlAlarms.php ===
<<<<<<< OLD
        if ($state === 'trip' && self::stoppedWords($a) === '') {
=======
        if ($state === 'trip' && str_starts_with((string) ($a['akey'] ?? ''), 'pf:') && str_starts_with((string) ($a['title'] ?? ''), 'Behind:')) {
            return (string) preg_replace('/^Behind:\s*/', 'Behind: ', (string) $a['title']);
        }
        if ($state === 'trip' && self::stoppedWords($a) === '') {
>>>>>>> NEW

=== app/lib/Vectors.php ===
<<<<<<< OLD
    /** One text's embedding from Gemini (public text only, through its gates and its daily allowance), or null. */
=======
    /** Why the last embed() returned null before calling Gemini (a room refusal), for tick's stop reason. */
    public static string $lastRefusal = '';

    /** One text's embedding from Gemini (public text only, through its gates and its daily allowance), or null. */
>>>>>>> NEW
<<<<<<< OLD
        if (Automation::serviceOff($pdo, Gemini::SERVICE) !== null || ServiceHealth::allowed($pdo, Gemini::HOST) !== null || Gemini::room($pdo, $onDemand) !== null) return null;
=======
        self::$lastRefusal = '';
        if (Automation::serviceOff($pdo, Gemini::SERVICE) !== null || ServiceHealth::allowed($pdo, Gemini::HOST) !== null) return null;
        if (($rm = Gemini::room($pdo, $onDemand)) !== null) { self::$lastRefusal = (string) $rm; return null; }
>>>>>>> NEW
<<<<<<< OLD
            if ($v === null) break;   // Gemini's allowance or a hold: this one and the rest wait for the next run
=======
            if ($v === null) { SearchIndex::setState($pdo, 'vectors:stop', self::$lastRefusal !== '' ? gmdate('M j H:i') . ' UTC: ' . self::$lastRefusal : gmdate('M j H:i') . ' UTC: Gemini or a hold did not answer.'); break; }   // this one and the rest wait for the next run
>>>>>>> NEW
<<<<<<< OLD
        SearchIndex::setState($pdo, 'vectors:since', $last);
=======
        SearchIndex::setState($pdo, 'vectors:since', $last);
        if (count($rows) >= $n && $n > 0) SearchIndex::setState($pdo, 'vectors:stop', '');
>>>>>>> NEW
