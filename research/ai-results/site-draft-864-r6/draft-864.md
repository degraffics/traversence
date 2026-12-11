PLAN:
- Change only `Preflight::need()` for `$k === 'sources'` and `$state === 'bad'`. The generic head 'No source works, so waits.' is replaced by one that names the cause from the stored results already loaded in `need()` (`$res`): the state of `rw:crawler` and `svc:commoncrawl` (new/wait/na/bad/ok), and whether `source_facts` is empty, missing or stale.
- The cause is read only from stored values. No new queries and no claim that the crawler never ran. 'new' is worded "not tested yet", never "never ran".
- Fix links: for `sources` in the bad state, the failing lines' own tool links (`#pf-rw-crawler`, `#pf-svc-commoncrawl`) come first in `$fix`. The `rw:crawler` link is always first when it is not ok.
- One action: "Re-run the <line> test on Pre-flight" for the failing line, with no external URL.
- Other needs and the ok/warn states are unchanged. `ours()` and its shared wording are not changed: the review said not to touch them unless the cause needs it, and the cause here is in the line states.
- Assumes: `OutsideServices::COMPANIES['commoncrawl'][0]` is the name string, shown in the reference as 'Common Crawl'.
- Assumes: `self::results()` keys are 'rw:crawler' and 'svc:commoncrawl', each with an 's' value of ok/wait/new/na/bad.

FILES:
app/lib/Preflight.php @ 5723c7f980d88d3f

CHANGES:
=== app/lib/Preflight.php ===
<<<<<<< OLD
        if (count($sources) === 1) $head .= ' No backup yet'
=======
        if ($k === 'sources' && $state === 'bad') {
            $w = ['new' => 'not tested yet', 'wait' => 'waiting', 'na' => 'not needed yet', 'bad' => 'not ready', 'ok' => 'ready'];
            $sc = (string) ($res['rw:crawler']['s'] ?? 'new'); $sm = (string) ($res['svc:commoncrawl']['s'] ?? 'new');
            $oursW = (string) preg_replace('/^1\. [^:]*: /', '', (string) ($said[0] ?? ''));
            $head = 'Nothing it reads from works yet: our stored source facts: ' . $oursW . '; the crawler reading directly: ' . ($w[$sc] ?? $sc) . '; Common Crawl: ' . ($w[$sm] ?? $sm) . '.';
            $act = [];
            if ($sc !== 'ok') { $act[] = 'the crawler reading directly'; array_unshift($fix, self::fixTool('Its line: the crawler reading directly', '#pf-rw-crawler')); }
            if ($sm !== 'ok') { $act[] = 'Common Crawl'; array_unshift($fix, self::fixTool('The ' . (OutsideServices::COMPANIES['commoncrawl'][0] ?? 'Common Crawl') . ' line', '#pf-svc-commoncrawl')); }
            if ($act) $head .= ' Re-run the ' . implode(' and ', $act) . ' test' . (count($act) > 1 ? 's' : '') . ' on Pre-flight.';
            $head .= ' ' . ucfirst($fallback) . ' meanwhile.';
            $fix = array_values(array_unique($fix, SORT_REGULAR));
        }
        elseif (count($sources) === 1) $head .= ' No backup yet'
>>>>>>> NEW
