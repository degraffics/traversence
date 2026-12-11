PLAN:
- Add const SHAPE_RULE and an R7 shape rule entry to RULES, so every draft carries it.
- collect: new helper calledSignatures($text, $read) finds each Class::method( call in the carried files' text, reads the class file through the mirror, and stores that method's declaration line and its @return docblock line in ctx['sigs'] (capped by draft_excerpt_lines). A class that can't be read is listed as unread.
- prompt: adds a SIGNATURES CALLED section before the files.
- formatWords: tells the drafter to use signatures as typed and to put an unseen signature under PLAN as Assumes.
- check: new helper shapeMisuse($changes, $sigs) flags NEW text that casts, trims or concatenates a call whose signature returns an array, or tests empty() on a call returning ?type. It returns ['questions', reason] so the draft goes back with the reason.
- Signatures are stored in ctx['sigs'] only after the fits() loop, so the prompt size is bounded by draft_excerpt_lines. Because fits() is evaluated earlier, the sigs are also set in $out['sigs'] before the loop to count toward size.
- Assumes: Thresholds::GATES['draft_excerpt_lines'] exists with default 40 (given in the reference); reuse of that cap is deliberate and adds no new number in code.
- Assumes: DraftCheck::excerpt($text, [$member], true, 0)['text'] returns the member's docblock and body, whose first lines hold the declaration and @return.
- Tests are written by the apply session.

FILES:
app/lib/DraftCheck.php @ b5b96ddcf3ff6ec9

CHANGES:
=== app/lib/DraftCheck.php ===
<<<<<<< OLD
    public const REGISTER = 'app/lib/staging-tables.php';
=======
    public const REGISTER = 'app/lib/staging-tables.php';
    public const SHAPE_RULE = 'A value is used as its signature types it: a function returning an array or ?type is never read as a string, and null is never read as empty (check null, and use count/foreach for lists)';
>>>>>>> NEW
<<<<<<< OLD
        ['Assumes', 'Never guess code you were not given
=======
        ['R7 shape', self::SHAPE_RULE, 'decisions/0182 §2.1, Corrections draft-data-shape'],
        ['Assumes', 'Never guess code you were not given
>>>>>>> NEW
<<<<<<< OLD
        // Whole while the draft fits its model's context window; past it, the largest file whose functions the plan names is carried as them, then the next
=======
        $out['sigs'] = self::calledSignatures($out, $read);
        // Whole while the draft fits its model's context window; past it, the largest file whose functions the plan names is carried as them, then the next
>>>>>>> NEW
<<<<<<< OLD
            'refs' => array_values(array_merge([], ...array_values(array_map(fn ($r) => $r['names'], $out['refs']))))];
        return $out;
    }
=======
            'refs' => array_values(array_merge([], ...array_values(array_map(fn ($r) => $r['names'], $out['refs'])))),
            'sigs' => array_keys($out['sigs']['found'] ?? [])];
        return $out;
    }

    /**
     * Each Class::method( call in the carried files, with that method's declaration line and @return docblock line from the live mirror:
     * ['found' => ['Class::method' => 'decl | @return …'], 'unread' => [Class, …]]. Capped by draft_excerpt_lines; a class that can't be read is listed, not guessed.
     */
    public static function calledSignatures(array $out, callable $read): array
    {
        $calls = [];
        foreach ($out['files'] as $f) {
            if (!is_string($f['text'] ?? null)) continue;
            if (preg_match_all('/(?<![\\\\\w$])([A-Z][A-Za-z0-9_]*)::([a-z_]\w*)\s*\(/', $f['text'], $m, PREG_SET_ORDER)) foreach ($m as [, $c, $mem]) {
                if (in_array(strtolower($c), ['self', 'static', 'parent'], true)) continue;
                $calls[$c][$mem] = true;
            }
        }
        $res = ['found' => [], 'unread' => []];
        $cap = max(1, self::lim('draft_excerpt_lines'));
        foreach ($calls as $class => $mems) {
            $text = null;
            foreach (self::REF_DIRS as $dir) { [$code, $t] = $read($dir . $class . '.php'); if ($code === 200 && is_string($t)) { $text = $t; break; } }
            if ($text === null) { if (!class_exists($class, false)) $res['unread'][] = $class; continue; }
            foreach (array_keys($mems) as $mem) {
                if (count($res['found']) >= $cap) break 2;
                $ex = self::excerpt($text, [$mem], true, 0);
                if (!$ex['found']) continue;
                $decl = ''; $ret = '';
                foreach (preg_split('/\n/', $ex['text']) as $l) {
                    if ($ret === '' && preg_match('/@return\s+.*$/', $l, $rm)) $ret = trim($rm[0]);
                    if ($decl === '' && preg_match('/\bfunction\s+&?' . preg_quote($mem, '/') . '\s*\(.*$/', $l, $dm)) { $decl = trim($dm[0]); break; }
                }
                if ($decl !== '') $res['found'][$class . '::' . $mem] = $decl . ($ret !== '' ? ' | ' . $ret : '');
            }
        }
        return $res;
    }

    /**
     * Pure: NEW text that reads a call as a string or as empty against its signature: [file, Class::method, how] or null.
     * $sigs: calledSignatures()['found'].
     */
    public static function shapeMisuse(array $changes, array $sigs): ?array
    {
        foreach ($changes as [$p, , $new]) {
            foreach ($sigs as $name => $sig) {
                [$class, $mem] = explode('::', $name, 2);
                $call = preg_quote($class, '/') . '::' . preg_quote($mem, '/') . '\s*\([^()]*\)';
                $arr = (bool) preg_match('/(?:\)\s*:\s*|@return\s+)\??(?:array|iterable)\b|\w+\[\]/', $sig);
                $nul = (bool) preg_match('/(?:\)\s*:\s*\?|@return\s+[^\n]*\bnull\b|@return\s+\?)/', $sig);
                if ($arr && preg_match('/\(string\)\s*' . $call . '|\btrim\(\s*' . $call . '|' . $call . '\s*\.\s*[\'"$]|[\'"]\s*\.\s*' . $call . '|\bstrlen\(\s*' . $call . '/', $new)) return [$p, $name, 'returns array, read as a string'];
                if ($nul && preg_match('/\bempty\(\s*' . $call . '\s*\)/', $new)) return [$p, $name, 'returns null or a value, read as empty'];
            }
        }
        return null;
    }
>>>>>>> NEW
<<<<<<< OLD
            . "whether an OLD block matches is checked by the site (it must occur exactly once in the live file), so don't ask about it.\n"
=======
            . "whether an OLD block matches is checked by the site (it must occur exactly once in the live file), so don't ask about it. "
            . "Use each function listed under SIGNATURES CALLED as typed (an array or ?type return is never read as a string, null is never read as empty); a signature you were not shown goes in PLAN as \"Assumes: Class::member\".\n"
>>>>>>> NEW
<<<<<<< OLD
        foreach ($c['files'] as $p => $f) {
            if (isset($f['excerpt'])) { $L[] = "\n<file path
=======
        if (!empty($c['sigs']['found'])) {
            $L[] = "\nSIGNATURES CALLED (class::method, params, return type, from the live mirror; use them as typed):";
            foreach ($c['sigs']['found'] as $n => $s) $L[] = '- ' . $n . ': ' . $s;
        }
        if (!empty($c['sigs']['unread'])) $L[] = 'Signatures not read (class not found on the mirror): ' . implode(', ', $c['sigs']['unread']) . ' (name any you use under PLAN as Assumes).';
        foreach ($c['files'] as $p => $f) {
            if (isset($f['excerpt'])) { $L[] = "\n<file path
>>>>>>> NEW
<<<<<<< OLD
        // #628: code the draft assumed without its input carrying it (an "Assumes:" line, or "I can't see …"), defined in the live app/lib:
=======
        $sigs = [];
        foreach ((array) ($ctx['sigs'] ?? []) as $n) { [$sc, $sm] = explode('::', (string) $n, 2) + [1 => '']; foreach (self::REF_DIRS as $dir) { [$sk, $st] = $read($dir . $sc . '.php'); if ($sk === 200 && is_string($st)) { $ex = self::excerpt($st, [$sm], true, 0); $dl = ''; $rt = ''; foreach (explode("\n", $ex['text']) as $l) { if ($rt === '' && preg_match('/@return\s+.*$/', $l, $rm)) $rt = trim($rm[0]); if ($dl === '' && preg_match('/\bfunction\s+&?' . preg_quote($sm, '/') . '\s*\(.*$/', $l, $dm)) { $dl = trim($dm[0]); break; } } if ($dl !== '') $sigs[(string) $n] = $dl . ($rt !== '' ? ' | ' . $rt : ''); break; } } }
        if ($sigs && ($sm2 = self::shapeMisuse($d['changes'], $sigs)) !== null) return ['questions', $sm2[0] . ': ' . $sm2[1] . ' ' . $sm2[2] . ' (' . self::SHAPE_RULE . '). The draft goes back to use it as typed.'];
        // #628: code the draft assumed without its input carrying it (an "Assumes:" line, or "I can't see …"), defined in the live app/lib:
>>>>>>> NEW
