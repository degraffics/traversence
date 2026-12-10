PLAN:
- Add pure `DraftCheck::unseenCalls(array $d, array $ctx, callable $read)`. It scans the NEW blocks for `Class::method(` and `new Class(`. A class is seen when `app/lib/<Class>.php` is among the draft's carried files (read through `$ctx['files']`) or can be read from the mirror via `$read`, and its text defines `function <name>(`. PHP built-ins, `self`/`static`/`parent`, and classes the draft adds itself (a "new" file in FILES) are skipped. For `new Class(` only the class file's existence is needed (a constructor may be inherited).
- `check()`: right after the scope test, return `['questions', 'It calls <Class::method> it was not shown: carry the file.']` if the PLAN or a QUESTION contains a "could not see / assumed / guessed" phrase, or `unseenCalls()` is non-empty. This sits after the scope test and before the live-file reads.
- `collect()`: after the fingerprint ctx is built, for each carried file find `Class::` references, read `app/lib/<Class>.php` from the mirror, and carry the ones not already carried under `$out['context']` (path => ['text', 'bytes', 'context' => true]). They stay out of `files` and the ctx files, are bounded by `room()`, and the largest are dropped first until the draft fits. `fits()` already counts them because `prompt()` includes them.
- `prompt()`: a "Called, not changeable" heading lists the read-only files. The rules get one new line: never call a function not shown; ask a question instead.
- Assumes: the read-only files also go to `unseenCalls` through `ctx['seen']` (paths of carried context files). The check runs later from a recorded ctx, so `collect` stores only each context file's path in `ctx['seen']` (path => list of defined function names). That way the check needs no extra mirror read when the file was carried.
- Assumes: a trailing "Assumes:" line in a PLAN does not trip the phrase test unless it uses one of the listed words. Note that "assume" will match "Assumes:", so the phrase test matches only the listed words with "could not / couldn't / can't see", "guess", "not visible", "unseen", and `assume(d)?` only when followed by a file or API word. I implemented that as `assum\w*\s+(?:that\s+)?(?:the\s+)?(?:file|api|class|method|function|signature)`.
- Test cases (added by the apply session): Foo::missing() → questions; a method present in a carried/mirror file → pass; PLAN "I couldn't see X" → questions; collect carries the called file.

FILES:
app/lib/DraftCheck.php @ a27b8c46f403d82a

CHANGES:
=== app/lib/DraftCheck.php ===
<<<<<<< OLD
        $out['ctx'] = ['v' => 1, 'hash' => self::ticketHash($t), 'files' => array_map(fn ($f) => $f['fp'], $out['files'])];
        return $out;
    }
=======
        // Files the carried files call (Class::), read-only context: never in FILES or ctx files; largest dropped first when it does not fit
        $out['context'] = [];
        foreach ($out['files'] as $p => $f) {
            if ($f['text'] === null) continue;
            if (!preg_match_all('/\b([A-Z][A-Za-z0-9_]*)::/', (string) $whole[$p], $cm)) continue;
            foreach (array_unique($cm[1]) as $cls) {
                $cp = 'app/lib/' . $cls . '.php';
                if (isset($out['files'][$cp]) || isset($out['context'][$cp])) continue;
                [$code, $text] = $read($cp);
                if ($code === 200 && is_string($text)) $out['context'][$cp] = ['text' => $text, 'bytes' => strlen($text), 'context' => true];
            }
        }
        while ($out['context'] && !self::fits($t, $out)) {
            $big = ''; foreach ($out['context'] as $p => $f) if ($big === '' || $f['bytes'] > $out['context'][$big]['bytes']) $big = $p;
            unset($out['context'][$big]);
        }
        $seen = [];
        foreach ($out['context'] as $p => $f) { preg_match_all('/function\s+&?(\w+)\s*\(/', $f['text'], $fm); $seen[$p] = array_values(array_unique($fm[1])); }
        $out['ctx'] = ['v' => 1, 'hash' => self::ticketHash($t), 'files' => array_map(fn ($f) => $f['fp'], $out['files']), 'seen' => $seen];
        return $out;
    }

    /**
     * Pure but for $read: the Class::method( and new Class( calls in the NEW blocks of the draft's CHANGES that it was not shown.
     * A class is seen when app/lib/<Class>.php is carried (ctx files, ctx seen) or readable on the mirror, and defines the method.
     * Classes the draft adds (new in FILES), PHP built-ins and self/static/parent are skipped. Returns ['Class::method', 'new Class', …].
     */
    public static function unseenCalls(array $d, array $ctx, callable $read): array
    {
        $added = [];
        foreach ($d['files'] ?? [] as $p => $fp) if ($fp === 'new' && preg_match('#(?:^|/)([A-Za-z0-9_]+)\.php$#', (string) $p, $m)) $added[$m[1]] = true;
        $calls = [];
        foreach ($d['changes'] ?? [] as [$p, , $new]) {
            $new = (string) $new;
            if (preg_match_all('/\b([A-Z][A-Za-z0-9_]*)::\s*(\w+)\s*\(/', $new, $mm, PREG_SET_ORDER)) foreach ($mm as $x) $calls[$x[1] . '::' . $x[2]] = [$x[1], $x[2]];
            if (preg_match_all('/\bnew\s+([A-Z][A-Za-z0-9_]*)\s*\(/', $new, $mm, PREG_SET_ORDER)) foreach ($mm as $x) $calls['new ' . $x[1]] = [$x[1], ''];
        }
        $out = [];
        foreach ($calls as $key => [$cls, $fn]) {
            if (isset($added[$cls]) || in_array(strtolower($cls), ['self', 'static', 'parent'], true) || class_exists($cls, false) || interface_exists($cls, false)) continue;
            $cp = 'app/lib/' . $cls . '.php';
            $names = null; $exists = false;
            if (isset($ctx['seen'][$cp])) { $exists = true; $names = $ctx['seen'][$cp]; }
            elseif (isset($ctx['files'][$cp])) {
                [$code, $text] = $read($cp);
                if ($code === 200 && is_string($text)) { $exists = true; preg_match_all('/function\s+&?(\w+)\s*\(/', $text, $fm); $names = $fm[1]; }
            } else {
                [$code, $text] = $read($cp);
                if ($code === 200 && is_string($text)) { $exists = true; preg_match_all('/function\s+&?(\w+)\s*\(/', $text, $fm); $names = $fm[1]; }
            }
            if (!$exists || ($fn !== '' && !in_array($fn, (array) $names, true))) $out[] = $key;
        }
        return $out;
    }
>>>>>>> NEW
<<<<<<< OLD
        foreach ($d['files'] as $p => $fp) {
            $in = false; foreach ($scope as $s) if ($p === $s || (str_ends_with($s, '/') && str_starts_with($p, $s))) { $in = true; break; }
            if (!$in) return ['questions', $p . ' is not a file the ticket\'s plan names.'];
        }
=======
        foreach ($d['files'] as $p => $fp) {
            $in = false; foreach ($scope as $s) if ($p === $s || (str_ends_with($s, '/') && str_starts_with($p, $s))) { $in = true; break; }
            if (!$in) return ['questions', $p . ' is not a file the ticket\'s plan names.'];
        }
        // A draft that says it could not see, assumed or guessed a file or API, or calls what it was not shown, is sent back (#889)
        $said = $d['plan'] . "\n" . implode("\n", $d['questions']);
        if (preg_match('/\b(?:could\s*not|couldn\'t|can\'t|cannot|did\s*not|didn\'t)\s+(?:see|view|read)\b|\bnot\s+visible\b|\bunseen\b|\bguess\w*|\bassum\w*\s+(?:that\s+)?(?:the\s+)?(?:file|api|class|method|function|signature)/i', $said))
            return ['questions', 'It calls an API or file it was not shown (its plan says it could not see, assumed or guessed one): carry the file.'];
        if ($u = self::unseenCalls($d, $ctx, $read)) return ['questions', 'It calls ' . implode(', ', array_slice($u, 0, 5)) . ' it was not shown: carry the file.'];
>>>>>>> NEW
<<<<<<< OLD
        foreach ($c['rules'] as [$id, $words, $src]) $L[] = '- ' . $id . ': ' . $words . ' (' . $src . ')';
=======
        foreach ($c['rules'] as [$id, $words, $src]) $L[] = '- ' . $id . ': ' . $words . ' (' . $src . ')';
        $L[] = '- Never call a function, method or class not shown below; ask a question instead (a guessed API is sent back).';
>>>>>>> NEW
<<<<<<< OLD
            $L[] = "\n<file path=\"$p\" fingerprint=\"" . $f['fp'] . "\">" . ($f['text'] === null ? "\n(a new file: it does not exist yet)\n" : "\n" . $f['text'] . "\n") . '</file>';
        }
        return implode("\n", $L);
=======
            $L[] = "\n<file path=\"$p\" fingerprint=\"" . $f['fp'] . "\">" . ($f['text'] === null ? "\n(a new file: it does not exist yet)\n" : "\n" . $f['text'] . "\n") . '</file>';
        }
        if (!empty($c['context'])) {
            $L[] = "\nCalled, not changeable (read-only files the files above call; never list them in FILES or CHANGES):";
            foreach ($c['context'] as $p => $f) $L[] = "\n<file path=\"$p\" readonly=\"1\">\n" . $f['text'] . "\n</file>";
        }
        return implode("\n", $L);
>>>>>>> NEW

QUESTIONS:
none
