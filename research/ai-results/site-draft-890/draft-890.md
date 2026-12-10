PLAN:
- DraftCheck.php: add rule R14 to RULES (prompt() already prints RULES).
- Add pure static tableClassed(string $register, array $newTexts, string $table): bool. The table counts as classed if its name appears quoted in the register text, matches a StagingTables::FOLLOWS_LIKE pattern, or a change to staging-tables.php (passed in via $newTexts) names it quoted.
- check(): after the scope loop and the OLD-block match loop, before the risk step, scan each change's NEW text for CREATE TABLE [IF NOT EXISTS] <name>. If any name is unclassed, return questions. The register is read via $read('app/lib/staging-tables.php'); 200 only, other codes give stale. A draft that creates no table never reads the register.
- Placement: the scan sits after the OLD-match loop, because $cur is only available there and the match loop must pass first.
Assumes: StagingTables::FOLLOWS_LIKE is an array of patterns that are either SQL LIKE patterns (e.g. '%_cache') or regexes. tableClassed accepts both: a pattern starting with '#' or '/' is used as a regex; otherwise it is turned into a LIKE match (% = any run, _ = one character).
Assumes: the new-text part of changes to staging-tables.php is what names an added table. Table names may be wrapped in backticks. A "quoted" name means it appears in quotes ('name' or "name") in the register text.
Assumes: if the staging-tables.php register file is missing (404), it is treated as an empty register. Only a non-200/404 answer is stale.
Assumes: the StagingTables class is loadable via require_once of staging-tables.php in app/lib/. If not loadable, it falls back to an empty pattern list.

FILES:
app/lib/DraftCheck.php @ a27b8c46f403d82a

CHANGES:
=== app/lib/DraftCheck.php ===
<<<<<<< OLD
        ['0182 §2.1', 'The draft is applied as written: touch only the files it lists, and only through its OLD/NEW blocks.', 'decisions/0182 §2.1'],
    ];
=======
        ['0182 §2.1', 'The draft is applied as written: touch only the files it lists, and only through its OLD/NEW blocks.', 'decisions/0182 §2.1'],
        ['R14 / 0165 §3', 'A new table (CREATE TABLE in a migration or ensure()) is classed in app/lib/staging-tables.php in the same draft', 'decisions/0165 §3'],
    ];
>>>>>>> NEW
<<<<<<< OLD
        $paths = array_keys($d['files']);
        if (($b = $risk($paths)) !== '') return ['high-risk',
=======
        $paths = array_keys($d['files']);
        $made = [];   // tables the draft creates (R14 / 0165 §3): each must be classed in app/lib/staging-tables.php
        foreach ($d['changes'] as [, , $n]) if (preg_match_all('/CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?`?([A-Za-z_][A-Za-z0-9_]*)`?/i', $n, $tm)) foreach ($tm[1] as $nm) $made[$nm] = true;
        if ($made) {
            [$rc, $reg] = $read('app/lib/staging-tables.php');
            if ($rc !== 200 && $rc !== 404) return ['stale', 'The live mirror did not answer for app/lib/staging-tables.php (HTTP ' . $rc . '): checked again with the next look.'];
            $newTexts = []; foreach ($d['changes'] as [$p, , $n]) if ($p === 'app/lib/staging-tables.php') $newTexts[] = $n;
            foreach (array_keys($made) as $nm) if (!self::tableClassed((string) $reg, $newTexts, $nm)) return ['questions', 'It makes table ' . $nm . ' without classing it in app/lib/staging-tables.php (decisions/0165 §3).'];
        }
        if (($b = $risk($paths)) !== '') return ['high-risk',
>>>>>>> NEW
<<<<<<< OLD
    // ------------------------------------------------------------------ the site's side (records)
=======
    /**
     * Pure: whether a table is classed for staging (R14 / 0165 §3): named quoted in the register text, matching a
     * StagingTables::FOLLOWS_LIKE pattern, or named quoted in the new text of a change to staging-tables.php.
     */
    public static function tableClassed(string $register, array $newTexts, string $table): bool
    {
        $q = preg_quote($table, '/');
        foreach (array_merge([$register], array_map('strval', $newTexts)) as $text) if (preg_match('/[\'"`]' . $q . '[\'"`]/', $text)) return true;
        $pats = [];
        try {
            if (!class_exists('StagingTables', false) && is_file(__DIR__ . '/staging-tables.php')) require_once __DIR__ . '/staging-tables.php';
            if (class_exists('StagingTables', false) && defined('StagingTables::FOLLOWS_LIKE')) $pats = (array) constant('StagingTables::FOLLOWS_LIKE');
        } catch (Throwable $x) {}
        foreach ($pats as $p) {
            $p = (string) $p; if ($p === '') continue;
            if ($p[0] === '#' || $p[0] === '/') { if (@preg_match($p, $table) === 1) return true; continue; }
            $re = '/^' . str_replace(['%', '_'], ['.*', '.'], preg_quote($p, '/')) . '$/i';
            $re = str_replace(['\\%', '\\_'], ['.*', '.'], $re);
            if (preg_match($re, $table)) return true;
        }
        return false;
    }

    // ------------------------------------------------------------------ the site's side (records)
>>>>>>> NEW

QUESTIONS:
- None blocking. Note: the LIKE-to-regex conversion in tableClassed runs preg_quote first, which does not escape % or _, so the str_replace on the quoted pattern is what makes them wildcards; the second str_replace is a harmless no-op.
