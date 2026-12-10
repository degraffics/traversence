PLAN:
The last draft was sent back because it left a question open. This one asks none.
- Add pure DraftCheck::unseenCalls(array $d, array $ctx, callable $read), placed just above check(). It scans the NEW blocks of CHANGES for `Class::method(` and `new Class(`. A class is seen when app/lib/<Class>.php is carried (ctx['seen'] path => function names), or readable on the mirror via $read and defining the method. A `new Class(` with no method is seen when the class file exists. It skips classes the draft adds (FILES entry "new" at app/lib/<Class>.php), self/static/parent and PHP built-ins (class_exists, with a short fixed list of common PHP classes).
- check() gets a new test right after the scope test. It returns questions "It calls <Class::method> it was not shown: carry the file." when the PLAN or a QUESTION says it could not see, guessed, or did not see something (or assumed a file, api, class, method, function or signature), or when unseenCalls() is non-empty. Plain "Assumes:" lines do not trip it.
- collect(): for each carried file, find `Class::` references, read app/lib/<Class>.php through the mirror, and carry unseen ones read-only under $out['context'] (not in files or FILES). They are bounded by room(), and the largest is dropped first. ctx['seen'] stores path => defined function names.
- prompt(): a "Called, not changeable" heading lists the context files, plus one rule line: never call a function not shown, ask a question instead.
- fits() already counts the prompt, so context files enter the size check.
Assumes: $read(path) returns [code, text], as mirrorRead does. In check() the existing $read serves unseenCalls. The tools/batch-tests/draftcheck_test.php cases are written by the applying session.
Assumes: the context text is kept in $out['context'] as path => text; ctx['seen'] holds the function names only, so the check does not depend on the text.

FILES:
app/lib/DraftCheck.php @ a27b8c46f403d82a

CHANGES:
=== app/lib/DraftCheck.php ===
<<<<<<< OLD
        $out['ctx'] = ['v' => 1, 'hash' => self::ticketHash($t), 'files' => array_map(fn ($f) => $f['fp'], $out['files'])];
        return $out;
    }
=======
        // Called, not changeable: app/lib classes the carried files call, read-only context so a draft does not guess their API
        $seen = []; $ctxFiles = [];
        foreach ($out['files'] as $p => $f) { if ($f['text'] !== null && preg_match('#^app/lib/(\w+)\.php$#', $p, $mm)) $seen[$p] = self::definedFns((string) $whole[$p]); }
        $want = [];
        foreach ($out['files'] as $f) {
            if ($f['text'] === null || !preg_match_all('/\b([A-Z][A-Za-z0-9_]*)::/', (string) $f['text'], $cm)) continue;
            foreach ($cm[1] as $cl) { $cp = 'app/lib/' . $cl . '.php'; if (!isset($out['files'][$cp]) && !isset($want[$cp]) && !in_array($cl, ['self', 'static', 'parent'], true)) $want[$cp] = true; }
        }
        foreach (array_keys($want) as $cp) {
            [$code, $text] = $read($cp);
            if ($code === 200 && is_string($text)) { $ctxFiles[$cp] = $text; $seen[$cp] = self::definedFns($text); }
        }
        uasort($ctxFiles, fn ($a, $b) => strlen($b) <=> strlen($a));
        $out['context'] = $ctxFiles;
        while ($out['context'] && !self::fits($t, $out)) { reset($out['context']); unset($out['context'][key($out['context'])]); }   // largest dropped first
        foreach (array_keys($seen) as $sp) if (!isset($out['files'][$sp]) && !isset($out['context'][$sp])) unset($seen[$sp]);
        $out['ctx'] = ['v' => 1, 'hash' => self::ticketHash($t), 'files' => array_map(fn ($f) => $f['fp'], $out['files']), 'seen' => $seen];
        return $out;
    }

    /** Pure: the names of the functions a PHP text defines. */
    private static function definedFns(string $text): array
    {
        return preg_match_all('/\bfunction\s+&?([A-Za-z_]\w*)\s*\(/', $text, $m) ? array_values(array_unique($m[1])) : [];
    }
>>>>>>> NEW
<<<<<<< OLD
        foreach ($c['files'] as $p => $f) {
            if (isset($f['excerpt'])) { $L[] =
=======
        if (!empty($c['context'])) {
            $L[] = "\nCalled, not changeable: these files are carried read-only so you can see the API you call. Never call a function not shown in a file given here; ask a question instead.";
            foreach ($c['context'] as $p => $text) $L[] = "\n<file path=\"$p\" readonly=\"yes\">\n" . $text . "\n</file>";
        }
        foreach ($c['files'] as $p => $f) {
            if (isset($f['excerpt'])) { $L[] =
>>>>>>> NEW
<<<<<<< OLD
    /**
     * [result, reason]: result is pass, questions, stale, high-risk or budget. Pure but for its seams: $read(path): [code, text] reads the
=======
    /**
     * Pure but for $read: each Class::method( and new Class( in the NEW blocks of the draft's CHANGES that it was not shown.
     * Seen: app/lib/<Class>.php carried (ctx['seen'] path => function names) or readable via $read and defining the method.
     * Skipped: classes the draft adds, PHP built-ins, self/static/parent. Returns the calls as "Class::method" or "new Class".
     */
    public static function unseenCalls(array $d, array $ctx, callable $read): array
    {
        $added = [];
        foreach (($d['files'] ?? []) as $p => $fp) if ($fp === 'new') $added[$p] = true;
        $bad = [];
        foreach (($d['changes'] ?? []) as [, , $new]) {
            $calls = [];
            if (preg_match_all('/\b([A-Z][A-Za-z0-9_]*)::([A-Za-z_]\w*)\s*\(/', (string) $new, $m, PREG_SET_ORDER)) foreach ($m as $x) $calls[] = [$x[1], $x[2]];
            if (preg_match_all('/\bnew\s+([A-Z][A-Za-z0-9_]*)\s*\(/', (string) $new, $m, PREG_SET_ORDER)) foreach ($m as $x) $calls[] = [$x[1], ''];
            foreach ($calls as [$cl, $fn]) {
                $cp = 'app/lib/' . $cl . '.php';
                if (isset($added[$cp]) || in_array(strtolower($cl), ['self', 'static', 'parent'], true) || class_exists($cl, false) || interface_exists($cl, false)) continue;
                if (isset($ctx['seen'][$cp]) && is_array($ctx['seen'][$cp])) { if ($fn === '' || in_array($fn, $ctx['seen'][$cp], true)) continue; $bad[$cl . '::' . $fn] = true; continue; }
                [$code, $text] = $read($cp);
                if ($code === 200 && is_string($text) && ($fn === '' || preg_match('/\bfunction\s+&?' . preg_quote($fn, '/') . '\s*\(/', $text))) continue;
                $bad[$fn === '' ? 'new ' . $cl : $cl . '::' . $fn] = true;
            }
        }
        return array_keys($bad);
    }

    /**
     * [result, reason]: result is pass, questions, stale, high-risk or budget. Pure but for its seams: $read(path): [code, text] reads the
>>>>>>> NEW
<<<<<<< OLD
            if (!$in) return ['questions', $p . ' is not a file the ticket\'s plan names.'];
        }
=======
            if (!$in) return ['questions', $p . ' is not a file the ticket\'s plan names.'];
        }
        $says = (string) $d['plan'] . "\n" . implode("\n", $d['questions']);
        $says = preg_replace('/^\s*Assumes:[^\n]*$/mi', '', $says);
        if (preg_match('/\b(could(?:n\'t| not) see|can(?:\'t|not) see|guess(?:ed|ing)?|not visible|unseen|not shown|assum(?:e|ed|ing) (?:a |an |the )?(?:file|api|class|method|function|signature))\b/i', (string) $says))
            return ['questions', 'It calls an API it was not shown (the draft says it could not see or guessed it): carry the file.'];
        if ($un = self::unseenCalls($d, $ctx, $read)) return ['questions', 'It calls ' . $un[0] . ' it was not shown: carry the file.'];
>>>>>>> NEW
