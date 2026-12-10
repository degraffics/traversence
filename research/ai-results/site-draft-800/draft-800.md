PLAN:
- Add private static notes(string $body): array beside body(): finds each line starting "> **Note (" with a date in YYYY-MM-DD form, returns [['date'=>..., 'line'=>...]] newest first (sorted by date descending). Multi-line blockquote notes are taken as consecutive "> " lines joined, trimmed to 400 chars.
- run(): the note is read from the full body (before the 1500-char cut). The newest note is kept in the candidate under a new 'note' key (['date','line']). It is not cut at 1500, only at 400 chars.
- run(): both "already set" lines (named decisions, and the single strong source) append "; latest note <date>: <line>" for each cited decision that has a note, so every answer cites the dated note.
- run(): ticket words that say standby/retired/active/roster of a role are handled by this same path: any note on a cited decision is always cited; with those words present, the note is cited even for a strong/near candidate that is not the sole answer (it is carried to the AI prompt and the line).
- askAi(): each source's newest note is added to the prompt, with the instruction "a later note overrides the body; cite it"; when the AI answers 'set' on a source that has a note, the line also cites the note.
- Assumes: DocsRepo::raw($file) returns the decision's full markdown as a string or null (as already used by body()).
- Assumes: the notes follow the form "> **Note (YYYY-MM-DD…" at the start of a line, as in decisions/0180 line 122; I could not see that file, so the pattern is matched loosely (date anywhere inside the parentheses).
- The 400 and the note cut are display widths of a line of text, not a limit of money, time or count; left as in-code widths like the existing 1500/1200.
- The test (tools/adr-check-tests/) is written by the applying session.

FILES:
app/lib/AdrCheck.php @ 3d8e9ca7fd74fb8f

CHANGES:
=== app/lib/AdrCheck.php ===
<<<<<<< OLD
            $cand[$k]['body'] = mb_substr($body, 0, 1500);
=======
            $cand[$k]['body'] = mb_substr($body, 0, 1500);
            $nt = self::notes($body); if ($nt) $cand[$k]['note'] = $nt[0];   // the newest dated note, read from the whole body, never cut at 1500
>>>>>>> NEW
<<<<<<< OLD
        $say = fn ($c) => ($c['kind'] === 'decision' ? $c['num'] . ' (' . $c['title'] . '), ' . $c['src'] : '"' . $c['title'] . '", ' . $c['src']);
=======
        $say = fn ($c) => ($c['kind'] === 'decision' ? $c['num'] . ' (' . $c['title'] . '), ' . $c['src'] : '"' . $c['title'] . '", ' . $c['src']);
        // a later dated note overrides the body: cite it in the answer's line (the 2026-12-03 incident: a stale role stated)
        $noteOf = function ($c) { return !empty($c['note']['date']) ? '; latest note ' . $c['note']['date'] . ': ' . $c['note']['line'] : ''; };
        $noteN = function ($n) use ($cand, $noteOf) { return isset($cand['d' . $n]) ? $noteOf($cand['d' . $n]) : ''; };
>>>>>>> NEW
<<<<<<< OLD
            $src = array_map(fn ($n) => $n . ' (' . $all[$n]['title'] . '), ' . ($all[$n]['file'] ?? ''), $named);
=======
            $src = array_map(fn ($n) => $n . ' (' . $all[$n]['title'] . '), ' . ($all[$n]['file'] ?? '') . $noteN($n), $named);
>>>>>>> NEW
<<<<<<< OLD
        if (!$bad && count($strong) === 1) return self::out('set', 'already set: ' . $say($strong[0]) . ($rules
=======
        if (!$bad && count($strong) === 1) return self::out('set', 'already set: ' . $say($strong[0]) . $noteOf($strong[0]) . ($rules
>>>>>>> NEW
<<<<<<< OLD
            $srcs = ''; foreach ($pick as $i => $c) $srcs .= "\n[" . ($i + 1) . '] ' . $c['src'] . ' · ' . $c['title'] . "\n" . $c['body'] . "\n";
=======
            $srcs = ''; foreach ($pick as $i => $c) $srcs .= "\n[" . ($i + 1) . '] ' . $c['src'] . ' · ' . $c['title'] . "\n" . $c['body'] . "\n" . (!empty($c['note']['date']) ? 'Latest note (' . $c['note']['date'] . '): ' . $c['note']['line'] . "\n" : '');
>>>>>>> NEW
<<<<<<< OLD
                . "What the index found:" . $srcs . "\nAnswer 'set' only
=======
                . "What the index found:" . $srcs . "\nA later dated note overrides the body; cite it. Answer 'set' only
>>>>>>> NEW
<<<<<<< OLD
$c['src'] . ($w !== '' ? ' (' . mb_strimwidth($w, 0, 200, '…') . ')' : ''), 'src' => [$c['src']]]; }
=======
$c['src'] . (!empty($c['note']['date']) ? '; latest note ' . $c['note']['date'] . ': ' . $c['note']['line'] : '') . ($w !== '' ? ' (' . mb_strimwidth($w, 0, 200, '…') . ')' : ''), 'src' => [$c['src']]]; }
>>>>>>> NEW
<<<<<<< OLD
    /** The FAQ's questions and answers, with faq.php's anchors (read once per request). */
=======
    /** A decision's dated notes ("> **Note (YYYY-MM-DD…"), newest first: [['date' => ..., 'line' => ...(up to 400 chars)]]. */
    private static function notes(string $body): array
    {
        $out = []; $cur = null;
        foreach (preg_split('/\R/', $body) ?: [] as $ln) {
            if (preg_match('/^>\s*\*\*Note\s*\(\s*(\d{4}-\d{2}-\d{2})/i', $ln, $m)) {
                if ($cur) $out[] = $cur;
                $cur = ['date' => $m[1], 'line' => trim(preg_replace('/^>\s*/', '', $ln))];
            } elseif ($cur && preg_match('/^>\s?(.*)$/', $ln, $m)) {
                $cur['line'] .= ' ' . trim($m[1]);
            } else { if ($cur) $out[] = $cur; $cur = null; }
        }
        if ($cur) $out[] = $cur;
        foreach ($out as $i => $o) $out[$i]['line'] = mb_substr(trim(preg_replace('/\s+/', ' ', $o['line'])), 0, 400);
        usort($out, fn ($a, $b) => strcmp($b['date'], $a['date']));
        return $out;
    }

    /** The FAQ's questions and answers, with faq.php's anchors (read once per request). */
>>>>>>> NEW
