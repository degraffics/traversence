PLAN:
The check() method already rejects a newly added numeric constant (`const NAME = 80`) through numbersIn(), so rule 0180 §4 is already enforced in code. What's missing is the second half of the brief: (1) the two new rule lines in RULES, which the draft prompt then carries (system() and prompt() read RULES), and (2) a literal assigned to a limit-like name (BUDGET|LIMIT|MAX|SECS|TIMEOUT|CAP), which numbersIn() does not match.
- RULES gets '0180 §4' (a new numeric limit is a Thresholds setting) and 'R7 plan' (the code does what the plan says; a changed reply another component reads names that side and ships it first or together).
- numbersIn() also matches a limit-named variable or array entry assigned a number (`$budget_secs = 80`, `'max_files' => 12`). The existing guards in check() still apply: the live file already having the name, a cited source on the line, and Thresholds.php being exempt.
- No new setting is added, so no Tier 4 ruling is needed.
- The #864 plan-vs-code contradiction can't be tested mechanically; the R7 rule line is its only guard until the CEO's review reports a pattern.
- The apply session adds the tools/ test: a NEW block adding `const BUDGET_SECS = 80` gives 'questions'; reading from Thresholds gives 'pass'; an unchanged existing constant gives 'pass'.
Assumes: Thresholds::GATES is unchanged.
Assumes: TaskCall::scopeOf is unchanged.

FILES:
app/lib/DraftCheck.php @ b5b96ddcf3ff6ec9

CHANGES:
=== app/lib/DraftCheck.php ===
<<<<<<< OLD
        ['R14 staging', 'A table a migration or ensure() makes is classed
=======
        ['0180 §4', 'A new numeric limit is a Thresholds setting (suggested default and reason, listed in LIMITS), never a constant in code.', 'decisions/0180 §4'],
        ['R7 plan', 'The code does what the plan says; when the change alters a reply another component reads (the worker, a page), the draft names that side and ships it first or in the same release.', 'CLAUDE.md R7; #864'],
        ['R14 staging', 'A table a migration or ensure() makes is classed
>>>>>>> NEW
=== app/lib/DraftCheck.php ===
<<<<<<< OLD
        preg_match_all('/^.*?\b(?:const\s+([A-Z][A-Z0-9_]*)\s*=\s*(-?\d[\d_.]*)\s*[;,]|define\(\s*[\'"]([A-Z][A-Z0-9_]*)[\'"]\s*,\s*(-?\d[\d_.]*)\s*\)).*$/m', $code, $m, PREG_SET_ORDER);
        return array_map(fn ($x) => [($x[1] ?? '') !== '' ? $x[1] : $x[3], ($x[2] ?? '') !== '' ? $x[2] : $x[4], $x[0]], $m);
=======
        preg_match_all('/^.*?\b(?:const\s+([A-Z][A-Z0-9_]*)\s*=\s*(-?\d[\d_.]*)\s*[;,]|define\(\s*[\'"]([A-Z][A-Z0-9_]*)[\'"]\s*,\s*(-?\d[\d_.]*)\s*\)).*$/m', $code, $m, PREG_SET_ORDER);
        $out = array_map(fn ($x) => [($x[1] ?? '') !== '' ? $x[1] : $x[3], ($x[2] ?? '') !== '' ? $x[2] : $x[4], $x[0]], $m);
        // a literal assigned to a limit-like name ($budget_secs = 80; 'max_files' => 12): a limit in code too (#887)
        preg_match_all('/^.*?[$\'"]?\b([A-Za-z_]*(?:BUDGET|LIMIT|MAX|SECS|TIMEOUT|CAP)[A-Za-z0-9_]*)[\'"]?\s*(?:=>|=)\s*(-?\d[\d_.]*)\s*[;,)]?.*$/mi', $code, $m2, PREG_SET_ORDER);
        foreach ($m2 as $x) if (!preg_match('/\bconst\s/', $x[0]) && !preg_match('/^\s*(\/\/|\*|#)/', $x[0])) $out[] = [$x[1], $x[2], $x[0]];
        return $out;
>>>>>>> NEW
