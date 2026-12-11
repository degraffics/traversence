PLAN:
- DraftCheck::RULES gains two lines: ['0180 §4', 'A new numeric limit is a Thresholds setting …'] and ['R7 (side effects)', 'The code does what the plan says; when the change alters a reply another component reads (the worker, a page), the draft names that side and ships it first or in the same release'].
- DraftCheck::system() already ends with formatWords(), and prompt() prints every RULES entry, so the new rules reach the drafter through RULES; nothing is added to system().
- The numeric-limit check already exists in check() (numbersIn, NUMBER; it sends back `const NAME = <number>` / `define()` additions not already in the live file and without a cited source). It misses a limit written as a plain assignment (`$budgetSecs = 80;`, `'max_x' => 80`). I add numbersIn() coverage for a literal assigned to a name matching /(BUDGET|LIMIT|MAX|SECS|TIMEOUT|CAP)/ (constant or variable), absent from the same file's live text, with the same skip for a line that cites its source. The existing result handling (`questions`, or `stale` when Thresholds.php is in scope) is unchanged.
- The ticket asked for the reason text to mention decisions/0180 §4. The existing reason string already names decisions/0163 and 0171; I extend it with 0180 §4.
- Assumes: Thresholds::GATES (given as a reference) is a key => [..., default at index 2 ...] map and is not touched here. TaskCall::scopeOf (given) returns the paths the plan names and is not touched here.
- Tests under tools/ and faq.md are written by the apply session: DraftCheck::check with a NEW block adding `const BUDGET_SECS = 80` gives 'questions'; reading the value from Thresholds gives 'pass'; an unchanged existing constant gives 'pass'.
- Not mechanically testable (plan-vs-code contradiction, #864): the R7 rule line is its only guard.

FILES:
app/lib/DraftCheck.php @ b5b96ddcf3ff6ec9

CHANGES:
=== app/lib/DraftCheck.php ===
<<<<<<< OLD
        ['Assumes', 'Never guess code you were not given
=======
        ['0180 §4', 'A new numeric limit is a Thresholds setting (suggested default and reason, listed in LIMITS), never a constant in code', 'decisions/0180 §4; ticket #887'],
        ['R7 (side effects)', 'The code does what the plan says; when the change alters a reply another component reads (the worker, a page), the draft names that side and ships it first or in the same release', 'CLAUDE.md R7; ticket #887 (#842, #864)'],
        ['Assumes', 'Never guess code you were not given
>>>>>>> NEW
<<<<<<< OLD
        preg_match_all('/^.*?\b(?:const\s+([A-Z][A-Z0-9_]*)\s*=\s*(-?\d[\d_.]*)\s*[;,]|define\(\s*[\'"]([A-Z][A-Z0-9_]*)[\'"]\s*,\s*(-?\d[\d_.]*)\s*\)).*$/m', $code, $m, PREG_SET_ORDER);
        return array_map(fn ($x) => [($x[1] ?? '') !== '' ? $x[1] : $x[3], ($x[2] ?? '') !== '' ? $x[2] : $x[4], $x[0]], $m);
=======
        preg_match_all('/^.*?\b(?:const\s+([A-Z][A-Z0-9_]*)\s*=\s*(-?\d[\d_.]*)\s*[;,]|define\(\s*[\'"]([A-Z][A-Z0-9_]*)[\'"]\s*,\s*(-?\d[\d_.]*)\s*\)).*$/m', $code, $m, PREG_SET_ORDER);
        $out = array_map(fn ($x) => [($x[1] ?? '') !== '' ? $x[1] : $x[3], ($x[2] ?? '') !== '' ? $x[2] : $x[4], $x[0]], $m);
        // #887: a literal assigned to a limit-like name (a variable or a plain constant-style name), not only const/define
        preg_match_all('/^.*?\$?\b([A-Za-z_]*(?:BUDGET|LIMIT|MAX|SECS|TIMEOUT|CAP)[A-Za-z0-9_]*)\s*=\s*(-?\d[\d_.]*)\s*;.*$/im', $code, $m2, PREG_SET_ORDER);
        foreach ($m2 as $x) {
            if (preg_match('/\bconst\s+' . preg_quote($x[1], '/') . '\b/', $x[0])) continue;   // already taken by the const pattern
            $out[] = [$x[1], $x[2], $x[0]];
        }
        return $out;
>>>>>>> NEW
<<<<<<< OLD
A limit is a Thresholds setting (decisions/0163, 0171; Jason, 2026-12-10): a key
=======
A limit is a Thresholds setting (decisions/0163, 0171, 0180 §4; Jason, 2026-12-10): a key
>>>>>>> NEW
