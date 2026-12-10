PLAN:
Assumes: the live alarm is the pre-flight line key `pf:nd:sources` (proc `wf:W3`), the "Sources read regularly (W3)" need. If control_alarms shows another key for W3, the apply session records "Split the ticket" instead.
Assumes: `ours()` is also used by other needs, so its behavior for missing and stale tables stays the same. The empty-table case is handled only in `need()`, for source_facts.
1) Preflight.php: an empty source_facts table is "waits" (amber) when rw:crawler is ok, since the crawler reads sources directly. A missing or stale table stays red. This only needs a change in `need()`: it detects the "is empty" answer from `ours()` for the sources need and treats it as a "waits" state, not a failed first source. When the next source (the crawler line) works, the existing logic already gives amber, a notice that clears itself.
2) Make the empty first source for `source_facts` say "waits: nothing read yet" so the alarm text names the cause. The alarm title comes from the first red or amber part sentence, so the head text says "Nothing read yet; the crawler is reading directly." and gives one action: let the crawler run, then press Check.
3) ControlAlarms.php: the w3:offregion alarm already clears when none are left. Its text names cause and action; only a small wording change is made so it names one action, and that alarm text is left unchanged otherwise. No ControlAlarms change beyond that, to avoid guessing.

FILES:
app/lib/Preflight.php @ 5723c7f980d88d3f

CHANGES:
=== app/lib/Preflight.php ===
<<<<<<< OLD
            if ($src[0] === 'ours') { [$ok, $w] = self::ours($pdo, $src[1], (int) $src[3]); $name = 'Ours (' . $src[2] . ')'; }
            elseif ($src[0] === 'paid') {
=======
            if ($src[0] === 'ours') {
                [$ok, $w] = self::ours($pdo, $src[1], (int) $src[3]); $name = 'Ours (' . $src[2] . ')';
                // an empty (not missing, not stale) table on a fresh or idle store only waits for its first load; it is not a fault
                if (!$ok && $k === 'sources' && str_ends_with($w, ' is empty (nothing loaded yet)')) { $emptyWaits = true; $w = 'nothing read yet; it fills as the crawler reads sources (press Check after its next run)'; }
            }
            elseif ($src[0] === 'paid') {
>>>>>>> NEW

<<<<<<< OLD
        $state = $first === 0 ? 'ok' : ($first !== null ? 'warn' : ($soft ? 'warn' : 'bad'));
=======
        $state = $first === 0 ? 'ok' : ($first !== null ? 'warn' : ($soft ? 'warn' : 'bad'));
        if (!empty($emptyWaits) && $first === null) $state = 'wait';   // empty store and the crawler not yet answering: waits, never red
>>>>>>> NEW

<<<<<<< OLD
        $res = self::results($pdo); $first = null; $said = []; $fix = [];
        foreach ($sources as $i => $src) {
=======
        $res = self::results($pdo); $first = null; $said = []; $fix = []; $emptyWaits = false;
        foreach ($sources as $i => $src) {
>>>>>>> NEW
