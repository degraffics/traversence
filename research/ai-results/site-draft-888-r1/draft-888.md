PLAN:
- Add a SHAPE_RULE constant and a new RULES entry 'R7 shape' (the brief's step 1).
- collect: new helper calledSignatures(text, read) reads each Class::method( call in the carried files, fetches app/lib/Class.php through $read, and stores the declaration line and its @return docblock line in ctx['sigs'] and as $out['sigs'] for the prompt. The cap is draft_excerpt_lines (a Thresholds setting). A class that can't be read is listed as unread, never guessed.
- prompt: a SIGNATURES CALLED section before the files. formatWords tells the drafter to use signatures as typed and put any unseen one under PLAN as "Assumes:".
- check: new helper shapeMisuse(changes, sigs). It flags new text that casts, trims or concatenates a call whose signature returns array, or that tests empty() on a call returning ?type. check returns 'questions' with the reason, before the numbers check. It uses ctx['sigs'], so a draft with no sigs passes unchanged.
- Assumes: DraftCheck::collect is called with the ticket's carried files in $out['files']; shapeMisuse only reads $ctx['sigs'] and the changes, so no outside signature is relied on.
- Assumes: Thresholds::GATES['draft_excerpt_lines'] exists (already used by lim()).
- Tests (tools/draft-tests/) are written by the apply session, not here.

FILES:
app/lib/DraftCheck.php @ b5b96ddcf3ff6ec9

CHANGES:
=== app/lib/DraftCheck.php ===
<<<<<<< OLD
    public const REGISTER = 'app/lib/staging-tables.php';
=======
    public const REGISTER = 'app/lib/staging-tables.php';
    /** A value is used as its signature types it (Corrections draft-data-shape, #888; decisions/0182 §2.1). */
    public const SHAPE_RULE = 'A value is used as its signature types it: a function returning an array or ?type is never read as a string, and null is never read as empty (check null, and use count/foreach for lists)';
>>>>>>> NEW
<<<<<<< OLD
        ['Assumes', 'Never guess code you were not given
=======
        ['R7 shape', self::SHAPE_RULE, 'decisions/0182 §2.1, Corrections draft-data-shape'],
        ['Assumes', 'Never guess code you were not given
>>>>>>> NEW
<<<<<<< OLD
        $out = ['why' => '', 'retry' => false, 'files' => [], 'refs' => [], 'rules' => self::RULES, 'ctx' => []];
=======
        $out = ['why' => '', 'retry' => false, 'files' => [], 'refs' => [], 'sigs' => [], 'rules' => self::RULES, 'ctx' => []];
>>>>>>> NEW
<<<<<<< OLD
        $out['ctx'] = ['v' => 2, 'hash' => self::ticketHash($t), 'files' => array_map(fn ($f) => $f['fp'], $out['files']),
=======
        $out['sigs'] = self::calledSignatures(implode("\n", array_map(fn ($f) => (string) $f['text'], $out['files'])), $read);
        $out['ctx'] = ['v' => 2, 'hash' => self::ticketHash($t), 'sigs' => $out['sigs'], 'files' => array_map(fn ($f) => $f['fp'], $out['files']),
>>>>>>> NEW
<<<<<<< OLD
    /**
     * Pure: the Class::member names in some words: [Class => [member, …]], each once, in order. self/static/parent, ::class and PHP's own
=======
    /**
     * The signature of each Class::method( the carried text calls: ['Class::method' => 'declaration line | @return line'], or 'unread' for a
     * class app/lib/Class.php can't be read. Capped by draft_excerpt_lines (#888). $read(path): [code, text].
     */
    public static function calledSignatures(string $text, callable $read): array
    {
        preg_match_all('/(?<![\\\w$])([A-Z][A-Za-z0-9_]*)::([A-Za-z_]\w*)\s*\(/', $text, $m, PREG_SET_ORDER);
        $out = []; $files = [];
        foreach ($m as [, $c, $fn]) {
            if (count($out) >= self::lim('draft_excerpt_lines')) break;
            if (in_array(strtolower($c), ['self', 'static', 'parent'], true) || isset($out[$c . '::' . $fn])) continue;
            if (!array_key_exists($c, $files)) { try { [$code, $src] = $read('app/lib/' . $c . '.php'); } catch (Throwable $x) { $code = 0; $src = null; } $files[$c] = $code === 200 && is_string($src) ? $src : null; }
            if ($files[$c] === null) { $out[$c . '::' . $fn] = 'unread'; continue; }
            if (!preg_match('/^[ \t]*(?:(?:public|protected|private|static|final|abstract)\s+)*function\s+&?' . preg_quote($fn, '/') . '\s*\(.*$/m', $files[$c], $d, PREG_OFFSET_CAPTURE)) continue;
            $pre = substr($files[$c], max(0, $d[0][1] - 600), min(600, $d[0][1]));
            $ret = preg_match_all('/@return\s+[^\n]*/', $pre, $rm) ? trim((string) end($rm[0])) : '';
            $out[$c . '::' . $fn] = trim($d[0][0]) . ($ret !== '' ? ' | ' . $ret : '');
        }
        return $out;
    }

    /**
     * Pure: the shape misuses in a draft's NEW text: [reason, …]. A call whose signature returns array read as a string (cast, trim,
     * concatenation), or tested with empty() when it returns ?type (#888; Corrections draft-data-shape).
     */
    public static function shapeMisuse(array $changes, array $sigs): array
    {
        $bad = [];
        foreach ($sigs as $name => $sig) {
            if (!is_string($sig) || $sig === 'unread') continue;
            $isArr = (bool) preg_match('/\)\s*:\s*\??array\b|@return\s+(?:\S+\|)?(?:array|[\w\\\\]+\[\])/', $sig);
            $isNull = (bool) preg_match('/\)\s*:\s*\?\w|@return\s+(?:\S+\|)?null\b|@return\s+\?\w/', $sig);
            $q = preg_quote($name, '/'); $call = $q . '\s*\([^()]*(?:\([^()]*\)[^()]*)*\)';
            foreach ($changes as [$p, , $new]) {
                if ($isArr && preg_match('/\(\s*string\s*\)\s*' . $call . '|\btrim\(\s*' . $call . '|' . $call . '\s*\.\s*[\'"$]|[\'"]\s*\.\s*' . $call . '/', $new)) $bad[] = $p . ': ' . $name . ' returns array, read as a string';
                if ($isNull && preg_match('/\bempty\(\s*' . $call . '/', $new)) $bad[] = $p . ': ' . $name . ' returns null or a value, read as empty';
            }
        }
        return array_values(array_unique($bad));
    }

    /**
     * Pure: the Class::member names in some words: [Class => [member, …]], each once, in order. self/static/parent, ::class and PHP's own
>>>>>>> NEW
<<<<<<< OLD
            . "whether an OLD block matches is checked by the site (it must occur exactly once in the live file), so don't ask about it.\n"
=======
            . "whether an OLD block matches is checked by the site (it must occur exactly once in the live file), so don't ask about it. Use each function in SIGNATURES CALLED as its signature types it (a list is never a string, null is never empty); a signature you were not shown goes in PLAN as \"Assumes: Class::member\".\n"
>>>>>>> NEW
<<<<<<< OLD
        foreach ($c['files'] as $p => $f) {
            if (isset($f['excerpt'])) { $L[] =
=======
        if (!empty($c['sigs'])) {
            $L[] = "\nSIGNATURES CALLED (class::method, params, return type, from the live mirror: use each as typed):";
            foreach ($c['sigs'] as $n => $s) $L[] = '- ' . $n . ': ' . ($s === 'unread' ? 'not read (do not guess: put it under PLAN as Assumes)' : $s);
        }
        foreach ($c['files'] as $p => $f) {
            if (isset($f['excerpt'])) { $L[] =
>>>>>>> NEW
<<<<<<< OLD
        // #628: code the draft assumed without its input carrying it (an "Assumes:" line, or "I can't see …"), defined in the live app/lib:
=======
        // #888: a value used against its signature's type goes back with the reason
        if ($bad = self::shapeMisuse($d['changes'], (array) ($ctx['sigs'] ?? []))) return ['questions', 'It misreads a value\'s shape (' . self::SHAPE_RULE . '): ' . implode('; ', $bad) . '.'];
        // #628: code the draft assumed without its input carrying it (an "Assumes:" line, or "I can't see …"), defined in the live app/lib:
>>>>>>> NEW
