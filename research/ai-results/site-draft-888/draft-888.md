PLAN:
Assumes: Corrections::TYPES already lists draft-data-shape (the brief says it names this logic); nothing here reads or changes it.
Assumes: the carried files' class calls look like `Class::method(` with Class starting uppercase; app/lib/Class.php is read through the mirror via the same $read seam collect uses.
Assumes: draft_excerpt_lines caps the lines kept per class declaration/docblock scan, so a huge class file cannot flood ctx.
1. Add const SHAPE_RULE (the rule's words) and a seventh RULES entry R7 shape, so every draft carries the rule and its source.
2. collect: new helper calledSignatures(text, read) finds each Class::method( in the carried files, reads app/lib/Class.php, and keeps the method's declaration line and its @return docblock line. An unreadable class is listed as unread, never guessed. The result goes in ctx['sigs'] (a key the staleness compare ignores).
3. prompt: new SIGNATURES CALLED section before the files, from ctx['sigs']. formatWords tells the drafter to use signatures as typed and to put any unseen signature under PLAN as Assumes.
4. check: new helper shapeMisuse(changes, sigs) flags NEW text that casts (string), trims or concatenates a call whose signature returns an array, or tests empty() on a call returning ?type. check returns ['questions', 'file: Class::method returns array/null, read as a string/empty'] so the draft goes back with the reason. It runs after the OLD-block match and before the risk routing. $ctx['sigs'] is read inside check, so the signature stays unchanged.
Not covered: implode-as-scalar is only matched where the call is cast, trimmed or concatenated. The test and the done-when naming on #888 are the apply session's.

FILES:
app/lib/DraftCheck.php @ a27b8c46f403d82a

CHANGES:
=== app/lib/DraftCheck.php ===
<<<<<<< OLD
    /** [id, words, source]: the rules a draft carries (the draft is read by a session that applies it as written). */
    public const RULES = [
=======
    /** The shape rule (Corrections draft-data-shape): a value is used as its signature types it. */
    public const SHAPE_RULE = 'A value is used as its signature types it: a function returning an array or ?type is never read as a string, and null is never read as empty (check null, and use count/foreach for lists)';
    /** [id, words, source]: the rules a draft carries (the draft is read by a session that applies it as written). */
    public const RULES = [
>>>>>>> NEW
<<<<<<< OLD
        ['0182 §2.1', 'The draft is applied as written: touch only the files it lists, and only through its OLD/NEW blocks.', 'decisions/0182 §2.1'],
    ];
=======
        ['0182 §2.1', 'The draft is applied as written: touch only the files it lists, and only through its OLD/NEW blocks.', 'decisions/0182 §2.1'],
        ['R7 shape', self::SHAPE_RULE, 'decisions/0182 §2.1, Corrections draft-data-shape'],
    ];
>>>>>>> NEW
<<<<<<< OLD
        $out['ctx'] = ['v' => 1, 'hash' => self::ticketHash($t), 'files' => array_map(fn ($f) => $f['fp'], $out['files'])];
        return $out;
    }
=======
        $out['ctx'] = ['v' => 1, 'hash' => self::ticketHash($t), 'files' => array_map(fn ($f) => $f['fp'], $out['files'])];
        $out['sigs'] = self::calledSignatures(implode("\n", array_map(fn ($f) => (string) $f['text'], $out['files'])), $read);
        $out['ctx']['sigs'] = $out['sigs'];
        return $out;
    }

    /**
     * Each Class::method( called in $text: its declaration line and its @return docblock line, read from app/lib/Class.php through $read.
     * ['Class::method' => ['decl' => '', 'return' => '', 'unread' => bool]]. A class that can't be read is listed as unread, not guessed.
     */
    public static function calledSignatures(string $text, callable $read): array
    {
        $sigs = []; $cap = max(1, self::lim('draft_excerpt_lines'));
        if (!preg_match_all('/\b([A-Z][A-Za-z0-9_]*)::([a-z_][A-Za-z0-9_]*)\s*\(/', $text, $mm, PREG_SET_ORDER)) return $sigs;
        $files = [];
        foreach ($mm as [, $cls, $fn]) {
            $key = $cls . '::' . $fn; if (isset($sigs[$key]) || count($sigs) >= $cap) continue;
            if (!array_key_exists($cls, $files)) { [$code, $src] = $read('app/lib/' . $cls . '.php'); $files[$cls] = $code === 200 && is_string($src) ? preg_split('/\R/', $src) : null; }
            if ($files[$cls] === null) { $sigs[$key] = ['decl' => '', 'return' => '', 'unread' => true]; continue; }
            $lines = $files[$cls]; $decl = null;
            foreach ($lines as $i => $l) if (preg_match('/\bfunction\s+&?' . preg_quote($fn, '/') . '\s*\(/', $l)) { $decl = $i; break; }
            if ($decl === null) { $sigs[$key] = ['decl' => '', 'return' => '', 'unread' => true]; continue; }
            $ret = '';
            for ($j = $decl - 1; $j >= 0 && $j >= $decl - $cap; $j--) {
                if (preg_match('/@return\s+(.+?)\s*(\*\/)?\s*$/', $lines[$j], $rm)) { $ret = trim($rm[1]); break; }
                if (!preg_match('#^\s*(/\*\*?|\*|\*/|//|\#\[)#', $lines[$j])) break;
            }
            $sigs[$key] = ['decl' => trim($lines[$decl]), 'return' => $ret, 'unread' => false];
        }
        return $sigs;
    }

    /** The return type a signature gives: its declaration's type, else its @return line ('' when none). */
    private static function sigReturn(array $s): string
    {
        if (preg_match('/\)\s*:\s*([?\w|\\\\]+)/', (string) ($s['decl'] ?? ''), $m)) return strtolower($m[1]);
        return strtolower(trim((string) ($s['return'] ?? '')));
    }

    /**
     * Flags NEW text that reads a call's value against its signature: (string), trim() or "." on an array return; empty() on a ?type return.
     * [file, 'Class::method returns …'] of the first misuse, else null.
     */
    public static function shapeMisuse(array $changes, array $sigs): ?array
    {
        foreach ($changes as [$p, , $new]) {
            foreach ($sigs as $key => $s) {
                if (!empty($s['unread'])) continue;
                $r = self::sigReturn($s);
                $isArr = $r !== '' && (str_contains($r, 'array') || preg_match('/\[\]$/', $r) || str_starts_with($r, 'list'));
                $isNull = $r !== '' && (str_starts_with($r, '?') || str_contains($r, 'null'));
                $call = preg_quote($key, '/') . '\s*\([^()]*\)';
                if ($isArr && preg_match('/\(\s*string\s*\)\s*' . $call . '|\btrim\s*\(\s*' . $call . '|' . $call . '\s*\.\s*[\'"$]|[\'"]\s*\.\s*' . $call . '/', $new)) return [$p, $key . ' returns array, read as a string'];
                if ($isNull && preg_match('/\bempty\s*\(\s*' . $call . '/', $new)) return [$p, $key . ' returns null, read as empty'];
            }
        }
        return null;
    }
>>>>>>> NEW
<<<<<<< OLD
            . "whether an OLD block matches is checked by the site (it must occur exactly once in the live file), so don't ask about it.\n"
=======
            . "whether an OLD block matches is checked by the site (it must occur exactly once in the live file), so don't ask about it.\n"
            . "A SIGNATURES CALLED section lists the called methods' declarations: use each value as its signature types it (an array is never read as a string, null never as empty); a call whose signature is not listed goes in PLAN as \"Assumes: …\".\n"
>>>>>>> NEW
<<<<<<< OLD
        foreach ($c['rules'] as [$id, $words, $src]) $L[] = '- ' . $id . ': ' . $words . ' (' . $src . ')';
=======
        foreach ($c['rules'] as [$id, $words, $src]) $L[] = '- ' . $id . ': ' . $words . ' (' . $src . ')';
        if (!empty($c['sigs'])) {
            $L[] = "\nSIGNATURES CALLED (class::method, params, return type; use each as typed):";
            foreach ($c['sigs'] as $k => $s) $L[] = '- ' . $k . ': ' . (!empty($s['unread']) ? 'unread (not seen: put it under PLAN as Assumes)' : $s['decl'] . ($s['return'] !== '' ? '  @return ' . $s['return'] : ''));
        }
>>>>>>> NEW
<<<<<<< OLD
        $paths = array_keys($d['files']);
        if (($b = $risk($paths)) !== '')
=======
        if (($m = self::shapeMisuse($d['changes'], (array) ($ctx['sigs'] ?? []))) !== null) return ['questions', $m[0] . ': ' . $m[1]];
        $paths = array_keys($d['files']);
        if (($b = $risk($paths)) !== '')
>>>>>>> NEW
