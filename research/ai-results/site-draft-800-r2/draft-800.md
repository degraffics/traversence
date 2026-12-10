PLAN:
- Add `private static function notes(string $body): array` beside `body()`: finds each `> **Note (YYYY-MM-DD…` block, returns `[['date' => 'YYYY-MM-DD', 'line' => <note text, whitespace folded, up to 400 chars>], ...]`, newest first by date.
- run(): the nearest decisions already read via `body()` also get `notes` (all, from the whole body, not the 1500 cut) and `note` (the newest). The 1500-char `body` is kept as is.
- run(): the 'already set:' lines (named path and the single-strong path) get `; latest note <date>: <line>` appended for each decision source that has a note, so the answer cites the dated note.
- run(): a ticket whose words say standby/retired/active/roster picks the note that mentions one of those words (the newest such) instead of the plain newest.
- askAi(): the prompt lists each source's notes and says a later note overrides the body and must be cited; a 'set' line from the AI also gets the note citation.
- Assumes: DocsRepo::raw(string $path, bool $fresh = false): ?string returns the file's whole text (given as a reference); the notes are read from that whole text, so they are not cut at 1500.
- Assumes: a note starts with the line `> **Note (YYYY-MM-DD` and continues over following lines starting with `>`; a note block ends at the first line not starting with `>`.
- The 400-char note cut and the 3 notes sent to the AI are fixed display limits of this function (not a count or budget the site spends); the 700-char cut of `out()` still applies to the whole line.
- No migration, no table, no new file. Tests (tools/adr-check-tests/) and faq.md are for the applying session.

FILES:
app/lib/AdrCheck.php @ 3d8e9ca7fd74fb8f

CHANGES:
=== app/lib/AdrCheck.php ===
<<<<<<< OLD
        $read = 0;
        foreach ($cand as $k => $c) {   // the nearest decisions' own words (kept 10 minutes by DocsRepo; nothing read twice)
            if ($read >= self::READ && !in_array($c['num'], $named, true)) continue;
            $body = self::body($c['src']); $read++;
            if ($body === '') continue;
            $cand[$k]['body'] = mb_substr($body, 0, 1500);
=======
        $read = 0;
        $topic = (bool) preg_match('/\b(standby|stand-by|retired|active|roster)\b/i', $text);   // a role or rule status asked about: its dated note is the answer
        foreach ($cand as $k => $c) {   // the nearest decisions' own words (kept 10 minutes by DocsRepo; nothing read twice)
            if ($read >= self::READ && !in_array($c['num'], $named, true)) continue;
            $body = self::body($c['src']); $read++;
            if ($body === '') continue;
            $cand[$k]['body'] = mb_substr($body, 0, 1500);
            $notes = self::notes($body);   // the whole body, not the 1500 cut: a later dated note overrides the body
            $cand[$k]['notes'] = $notes;
            $pickN = $notes[0] ?? null;
            if ($topic) foreach ($notes as $nt) if (preg_match('/\b(standby|stand-by|retired|active|roster)\b/i', $nt['line'])) { $pickN = $nt; break; }
            $cand[$k]['note'] = $pickN ? ['date' => $pickN['date'], 'line' => $pickN['line']] : null;
>>>>>>> NEW
=== app/lib/AdrCheck.php ===
<<<<<<< OLD
        $say = fn ($c) => ($c['kind'] === 'decision' ? $c['num'] . ' (' . $c['title'] . '), ' . $c['src'] : '"' . $c['title'] . '", ' . $c['src']);
=======
        $say = fn ($c) => ($c['kind'] === 'decision' ? $c['num'] . ' (' . $c['title'] . '), ' . $c['src'] : '"' . $c['title'] . '", ' . $c['src']);
        $cite = fn ($c) => !empty($c['note']) ? '; latest note ' . $c['note']['date'] . ': ' . $c['note']['line'] : '';   // every answer cites the dated note it rests on
>>>>>>> NEW
=== app/lib/AdrCheck.php ===
<<<<<<< OLD
            $src = array_map(fn ($n) => $n . ' (' . $all[$n]['title'] . '), ' . ($all[$n]['file'] ?? ''), $named);
=======
            $src = array_map(fn ($n) => $n . ' (' . $all[$n]['title'] . '), ' . ($all[$n]['file'] ?? '') . (isset($cand['d' . $n]) ? $cite($cand['d' . $n]) : ''), $named);
>>>>>>> NEW
=== app/lib/AdrCheck.php ===
<<<<<<< OLD
        if (!$bad && count($strong) === 1) return self::out('set', 'already set: ' . $say($strong[0]) . ($rules
=======
        if (!$bad && count($strong) === 1) return self::out('set', 'already set: ' . $say($strong[0]) . $cite($strong[0]) . ($rules
>>>>>>> NEW
=== app/lib/AdrCheck.php ===
<<<<<<< OLD
            $srcs = ''; foreach ($pick as $i => $c) $srcs .= "\n[" . ($i + 1) . '] ' . $c['src'] . ' · ' . $c['title'] . "\n" . $c['body'] . "\n";
=======
            $srcs = ''; foreach ($pick as $i => $c) {
                $srcs .= "\n[" . ($i + 1) . '] ' . $c['src'] . ' · ' . $c['title'] . "\n" . $c['body'] . "\n";
                foreach (array_slice((array) ($c['notes'] ?? []), 0, 3) as $nt) $srcs .= 'Dated note ' . $nt['date'] . ': ' . $nt['line'] . "\n";
            }
>>>>>>> NEW
=== app/lib/AdrCheck.php ===
<<<<<<< OLD
                . "'open' when none decides it (say in a few words what is open); 'unsure' when you can't tell. Never invent a source.";
=======
                . "'open' when none decides it (say in a few words what is open); 'unsure' when you can't tell. Never invent a source. "
                . "A later dated note overrides the body it follows: read the notes to the end before stating a role, rule or status, and cite the note's date.";
>>>>>>> NEW
=== app/lib/AdrCheck.php ===
<<<<<<< OLD
. $c['src'] . ($w !== '' ? ' (' . mb_strimwidth($w, 0, 200, '…') . ')' : ''), 'src' => [$c['src']]]; }
=======
. $c['src'] . (!empty($c['note']) ? '; latest note ' . $c['note']['date'] . ': ' . $c['note']['line'] : '') . ($w !== '' ? ' (' . mb_strimwidth($w, 0, 200, '…') . ')' : ''), 'src' => [$c['src']]]; }
>>>>>>> NEW
=== app/lib/AdrCheck.php ===
<<<<<<< OLD
    /** The FAQ's questions and answers, with faq.php's anchors (read once per request). */
=======
    /** The dated notes of a decision ('> **Note (YYYY-MM-DD…' blocks), newest first: [['date' => ..., 'line' => ...]]. */
    private static function notes(string $body): array
    {
        $out = []; $cur = null;
        foreach (preg_split('/\R/', $body) ?: [] as $line) {
            if (preg_match('/^>\s*\*\*Note\s*\((\d{4}-\d{2}-\d{2})/i', $line, $m)) {
                if ($cur) $out[] = $cur;
                $cur = ['date' => $m[1], 'line' => trim(ltrim($line, "> \t"))];
            } elseif ($cur && str_starts_with(ltrim($line), '>')) {
                $cur['line'] .= ' ' . trim(ltrim(ltrim($line), "> \t"));
            } elseif ($cur) { $out[] = $cur; $cur = null; }
        }
        if ($cur) $out[] = $cur;
        foreach ($out as $i => $n) $out[$i]['line'] = mb_substr(trim((string) preg_replace('/\s+/', ' ', str_replace('**', '', $n['line']))), 0, 400);
        usort($out, fn ($a, $b) => strcmp($b['date'], $a['date']));   // newest first (a stable sort is not needed: same-day notes read alike)
        return $out;
    }

    /** The FAQ's questions and answers, with faq.php's anchors (read once per request). */
>>>>>>> NEW
