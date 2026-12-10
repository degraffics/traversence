PLAN:
- RULES: add the two rules (0180 §4 numeric limits, R7 plan-vs-code and cross-component replies). `system()` carries nothing about RULES itself: the rules reach the drafter through `prompt()`, which prints every RULES entry. No change in `system()`.
- `check()`: after the scope loop and before the fingerprint reads, scan each change's NEW block for a newly added numeric limit absent from its OLD block, returning 'questions' with the ticket's wording.
- Two patterns, run on NEW only: `const NAME = <number>` (any name), and a name matching BUDGET|LIMIT|MAX|SECS|TIMEOUT|CAP assigned a numeric literal (`$name =`, `name =>`, `name:`, `NAME =`). A name counts as new only when `NAME = <number>` (with that exact text) does not already occur in OLD, so an unchanged existing constant passes and a Thresholds read (`Thresholds::get(...)`) does not match.
- Placed before the fingerprint reads so no mirror read is needed. Pure, no new setting, no Tier 4 ruling.
- Assumes: the scan runs on the draft's changes only. Only the first offending name is returned, with its file. Assumes the `[A-Z_]` suffix names of existing limits (e.g. `MAX_FILES`) are matched case-insensitively; `draft_max_files` style array keys are not assignments to a number and do not match.
- Tests under tools/ are written by the apply session (BUDGET_SECS = 80 → questions; Thresholds read → pass; unchanged existing constant → pass).

FILES:
app/lib/DraftCheck.php @ a27b8c46f403d82a

CHANGES:
=== app/lib/DraftCheck.php ===
<<<<<<< OLD
        ['0182 §2.1', 'The draft is applied as written: touch only the files it lists, and only through its OLD/NEW blocks.', 'decisions/0182 §2.1'],
    ];
=======
        ['0182 §2.1', 'The draft is applied as written: touch only the files it lists, and only through its OLD/NEW blocks.', 'decisions/0182 §2.1'],
        ['0180 §4', 'A new numeric limit is a Thresholds setting (suggested default and reason, listed in LIMITS), never a constant in code', 'decisions/0180 §4'],
        ['R7', 'The code does what the plan says; when the change alters a reply another component reads (the worker, a page), the draft names that side and ships it first or in the same release', 'CLAUDE.md R7'],
    ];
>>>>>>> NEW
<<<<<<< OLD
        $cur = [];
        foreach ($d['files'] as $p => $fp) {
            [$code, $text] = $read($p);
=======
        foreach ($d['changes'] as [$p, $old, $new]) {   // a new numeric limit in code is a Thresholds setting (decisions/0180 §4)
            $found = [];
            if (preg_match_all('/\bconst\s+([A-Za-z_]\w*)\s*=\s*-?\d/', $new, $cm)) $found = array_merge($found, $cm[1]);
            if (preg_match_all('/\$?([A-Za-z_]\w*(?:BUDGET|LIMIT|MAX|SECS|TIMEOUT|CAP)\w*|(?:BUDGET|LIMIT|MAX|SECS|TIMEOUT|CAP)\w*)\s*(?:=>|=|:)\s*-?\d/i', $new, $am)) $found = array_merge($found, $am[1]);
            foreach (array_unique($found) as $name) {
                if (!preg_match('/\b' . preg_quote($name, '/') . '\s*(?:=>|=|:)\s*-?\d/', $old))
                    return ['questions', $p . ' adds the limit ' . $name . ' in code: make it a Thresholds setting (decisions/0180 §4)'];
            }
        }
        $cur = [];
        foreach ($d['files'] as $p => $fp) {
            [$code, $text] = $read($p);
>>>>>>> NEW
