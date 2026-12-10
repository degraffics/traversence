PLAN:
Assumes: the live alarm is pf:nd:sources (the "Sources read regularly (W3)" need line), as the brief's first target says; w3:offregion is a separate alarm and is left alone.
Assumes: the review is right that need() already gives amber when a later source works, and red only when no source works. So the empty-table case must stay red when the crawler line and Common Crawl are also not ok. I do not change the state logic.
Cause found in the code: the red line's words read "1. Ours (what our sources said): source_facts is empty (nothing loaded yet); 2. the crawler reading directly: not tested yet / not ready; 3. Common Crawl: not ready". Nothing says what to do, and the Fix links point only at the sources' own lines. The alarm takes its title from the first sentence of those words. The ticket therefore never names the cause or one action, and the first source reads like a fault when it is only empty.
Why rw:crawler may not be ok: its test returns 'wait' when crawl_runs has no row and 'bad' when the query fails. It returns 'ok' once any run has reached the site, so it needs one crawler run. I cannot see live data. The fix for that is operational (the crawler service must run once). So I only reword the lines to say so.
Change (words only, no state change):
1. In need(): for the 'ours' source with an empty table, the words say "nothing read yet" rather than "is empty (nothing loaded yet)", per the review's "change only the words for the empty-table source".
2. In need(): when state is 'bad' and the need is 'sources', the head names the cause and one action: "Nothing has been read yet. Run the crawler once so its line passes (Railway: the crawler service), or restore Common Crawl."
3. A fix link is added to the crawler's own line so the ticket has one action.
Not changed: ControlAlarms.php. The w3:offregion alarm clears itself when no off-region source remains (clearOthers/clear already there), so no edit is needed.
Tests (tools/) are written by the apply session.
FILES:
app/lib/Preflight.php @ 5723c7f980d88d3f
CHANGES:
=== app/lib/Preflight.php ===
<<<<<<< OLD
        if ($any === false) return self::$cache['ours:' . $table . ':' . $staleDays] = [false, $table . ' is empty (nothing loaded yet)'];
=======
        if ($any === false) return self::$cache['ours:' . $table . ':' . $staleDays] = [false, $table . ' is empty (nothing read yet)'];
>>>>>>> NEW
<<<<<<< OLD
        if (count($sources) === 1) $head .= ' No backup yet'
=======
        if ($k === 'sources' && $state === 'bad') {
            $head .= ' Nothing has been read yet: run the crawler once so its line passes (Railway: the crawler service), or restore Common Crawl.';
            array_unshift($fix, self::fixUrl('Railway: run the crawler service once', 'https://railway.com/dashboard'));
        }
        if (count($sources) === 1) $head .= ' No backup yet'
>>>>>>> NEW
