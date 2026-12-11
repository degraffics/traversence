PLAN:
Assumes: the stored results ($res) already hold 'rw:crawler', 'svc:commoncrawl' and their 's' and 'said' values, as need() reads them today; their causes are not known from here, so the new words read them live instead of guessing.
Assumes: OutsideServices::COMPANIES and the existing fixTool anchors (#pf-rw-crawler, #pf-svc-commoncrawl) are unchanged.
In need(), for the 'sources' need only, when the state is 'bad', the generic head "No source works, so waits." is replaced by a head built from stored results: the state of each failing line (rw:crawler, svc:commoncrawl), and the stored 'said' of each line that is not new, quoted in brief. No "run the crawler once" wording is used anywhere, since crawl_runs has rows and rw:crawler passes on any row.
The head names the first failing line and gives one action: "Re-run the <line> test on Pre-flight". A line that is "new" is called "not tested yet". The ours() source_facts words are not touched, so every other need keeps its wording.
The failing lines' fix links go first in $fix for this need only. $fix already holds them in source order (rw:crawler before svc:commoncrawl); I reorder it so the lines that are failing come first and drop nothing. Other needs and the ok/warn states are unchanged.
Not changed: ours(), the shared "loaded" wording, ControlAlarms.
The apply session adds the test under tools/ (need('sources') with stored results faked as new, wait, bad and ok combinations, asserting the head, the fix order, and that ok/warn are unchanged).

FILES:
app/lib/Preflight.php @ 5723c7f980d88d3f

CHANGES:
=== app/lib/Preflight.php ===
<<<<<<< OLD
        if (count($sources) === 1) $head .= ' No backup yet'
=======
        if ($k === 'sources' && $state === 'bad') {
            $why = []; $first = null;
            foreach (['rw:crawler' => 'the crawler line', 'svc:commoncrawl' => 'the Common Crawl line'] as $lid => $lname) {
                $ls = (string) ($res[$lid]['s'] ?? 'new');
                if ($ls === 'ok') continue;
                $first = $first ?? $lname;
                $lw = $ls === 'new' ? 'not tested yet' : ($ls === 'wait' ? 'waiting' : ($ls === 'na' ? 'not set up' : 'not ready'));
                $sd = trim((string) ($res[$lid]['said'] ?? ''));
                $why[] = $lname . ' is ' . $lw . ($sd !== '' && $ls !== 'new' ? ' ("' . mb_substr($sd, 0, 140) . '")' : '');
            }
            $head = 'No source works, so ' . $fallback . '. ' . ($why ? implode('; ', $why) . '. ' : '') . ($first !== null ? 'Re-run ' . $first . ' on Pre-flight.' : '');
            usort($fix, fn ($a, $b) => (int) (!str_contains((string) ($a[2] ?? ''), 'pf-rw-crawler') && !str_contains((string) ($a[2] ?? ''), 'pf-svc-commoncrawl')) <=> (int) (!str_contains((string) ($b[2] ?? ''), 'pf-rw-crawler') && !str_contains((string) ($b[2] ?? ''), 'pf-svc-commoncrawl')));
        }
        if (count($sources) === 1) $head .= ' No backup yet'
>>>>>>> NEW

QUESTIONS:
- none
