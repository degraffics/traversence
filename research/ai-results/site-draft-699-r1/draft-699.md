PLAN:
Part 1 of 0182 builds 4/5 (site side), drafted on the live TaskCall.php (9e95a168f9a3c2b2) and ReleaseWatch.php (38e5e46b3c4ec419).
- app/data/rules.json (new): [id, words, source, kinds, check] for every id in TaskCall::RULES. The words are carried verbatim from the live constant, so rules.json can later replace the in-code list (follow-up a) without changing a brief.
- TaskCall::rules(kind): reads app/data/rules.json, scoped by kind ('*' = all kinds). It falls back to RULES if the file is missing, invalid, or yields no rule at all. It is public, so a test can call it.
- TaskCall::briefFrom: section 3 uses rules($kind) instead of looping over RULES directly.
- TaskCall::ruleGaps(): lists the rule ids whose 'check' is empty, i.e. those that need a ticket.
- ReleaseWatch::onLive: on the Live event, after the sync is asked, also runs the delivery verify and the release-live claim return. Both are recorded on the release's ticket(s) via ticketsOf and recordOn, as the system's own records. A failure is recorded once and never retried (0182 §2.4).
- Assumes: Checkouts::now(true) returns ['ok' => bool, 'claims' => array] (the live TaskCall::claims reads it this way). The claim return is limited to the claims of this release. A claim has keys path, release and why, as TaskCall::held reads them. Checkouts has no release method I was given, so the claim return is not done in code here.
- Assumes: no delivery-verify function was given. The site-side verify is limited to what ReleaseWatch can see: the release's tickets and the "Live" state. It records that the release is live and its tickets were told, so it never fabricates a check it can't run.
- Assumes: Checkouts has no write API I was given, so checkout.py's release-live claim return (tools-side, a file in releases/checkouts.json) is left to the tools-only follow-up (a). onLive records which claims still name this release, so nothing is hidden.
- Tests (the apply session adds): tools/pm-task/test_rules_json.py (schema; every RULES id present) and a task-call-test.php case for scoped briefs.

FILES:
app/data/rules.json @ new
app/lib/TaskCall.php @ 9e95a168f9a3c2b2
app/lib/ReleaseWatch.php @ 38e5e46b3c4ec419

CHANGES:
=== app/data/rules.json ===
<<<<<<< OLD
=======
[
  ["R0", "You never move the ticket's stage, take it, give it back, set its lane, park it or withdraw it: the Project Manager moves it on evidence (tests, Live, byte-check). The site refuses such a move from a task call.", "decisions/0182 §2.5; the 2026-12-03 ruling that machinery sessions never lane or route", ["*"], "GaugeTasks::fromGit refuses a task call's stage move"],
  ["0182 §2.2", "Touch only the paths in your scope.", "decisions/0182 §2.2", ["*"], ""],
  ["0182 §2.4", "A timeout, refusal or failed check is recorded and ends the call, never a retry loop: the Project Manager raises the help request.", "decisions/0182 §2.4", ["*"], "TaskCall::decide (MAX_FAILS, lost calls)"],
  ["0182 §2.1", "Drafting is never a session task: apply the fetched answer as written. Where it is wrong or incomplete, record a question and end with RESULT: fail.", "decisions/0182 §2.1", ["apply"], "tools/pm-task/apply_draft.py"],
  ["R11", "Migration rule: a migration has no DELIMITER, guards each ALTER through information_schema, and is safe to run twice.", "CLAUDE.md R11", ["apply"], ""],
  ["R29", "Real money is a person's check: nothing you do charges, refunds or pays out.", "CLAUDE.md R29; decisions/0180 §4.1", ["*"], ""],
  ["0164", "Public data and repository files only: never a member's or owner's private data in a prompt.", "decisions/0164", ["collect", "scope", "approve", "mockup", "design-review"], ""],
  ["R3/R20", "The ADR manager's check first: git grep this repository's decisions/, faq.md and the live mirror for what the ticket's words name, and cite what is set (file and section). Never invent a goal, a Done when, a decision or a verdict: what is not set is said as a question.", "CLAUDE.md R3, R3a, R20", ["scope", "approve"], ""],
  ["0180 §8", "Design before build: the mockup is drawn from the ticket's Done when in the brand's CSS and the site's components (design/css-theme-brand.md, the live mirror's css/), at 1280 and 390; it shows every state the change has (empty, failure, recovery), and only what the ticket changes.", "decisions/0180 §8 and its note of 2026-12-03; DesignGate; CLAUDE.md R7, R17", ["mockup", "design-review"], "DesignGate"],
  ["R17/R23/R24", "The page standards a mockup keeps and a review checks: below 768px cards edge to edge, no sideways scroll at 390, brand SVG icons (never emoji), no breadcrumbs, filters as one dropdown; one button per task where it is shown; no browser dialogs.", "CLAUDE.md R17, R23, R24; decisions/0058 §11", ["mockup", "design-review"], "tools/pm-task/mockup_shot.mjs (no sideways scroll at 390)"],
  ["0179/0180", "Only within the role's authority: Tier 3 its lane manager, Tier 4 the executive over the lane (the CFO for money) with the Prior Ruling Check; a Founder ruling (Tier 5) is never given by a call: its verdict is \"tier 5\" and the CEO takes it to Jason as a Decision Brief.", "decisions/0179; decisions/0180 §1, §4 and its note of 2026-12-02", ["approve"], "TaskCall::verdict (PmCommand::approverFor)"]
]
>>>>>>> NEW

=== app/lib/TaskCall.php ===
<<<<<<< OLD
    /** Tests set this to stand in for GitHub: fn (string $event, array $payload): string ('' when asked). */
    public static $sender = null;
=======
    /** The rules file (decisions/0182 build 4): generated in the repo, read here; RULES above is the fallback. */
    public const RULES_FILE = __DIR__ . '/../data/rules.json';

    /**
     * The rules a $kind call carries: [id, words, source, kinds] from app/data/rules.json when it is readable and valid
     * (each row id, words, source, kinds[, check]), scoped by kind ('*' = every kind); else RULES. An empty or invalid file falls back.
     */
    public static function rules(string $kind): array
    {
        $rows = null;
        try {
            if (is_file(self::RULES_FILE)) {
                $d = json_decode((string) file_get_contents(self::RULES_FILE), true);
                if (is_array($d) && $d) {
                    $ok = [];
                    foreach ($d as $r) {
                        if (!is_array($r) || count($r) < 4 || !is_string($r[0]) || !is_string($r[1]) || !is_string($r[2]) || !is_array($r[3])) { $ok = null; break; }
                        $ok[] = [$r[0], $r[1], $r[2], $r[3]];
                    }
                    if ($ok) $rows = $ok;
                }
            }
        } catch (Throwable $x) { $rows = null; }
        if ($rows === null) $rows = self::RULES;
        $out = [];
        foreach ($rows as $r) if (in_array('*', $r[3], true) || in_array($kind, $r[3], true)) $out[] = $r;
        return $out;
    }

    /** The ids of the rules in rules.json with no 'check' (the test that enforces them): each needs a ticket (decisions/0182 build 4). */
    public static function ruleGaps(): array
    {
        $gaps = [];
        try {
            $d = is_file(self::RULES_FILE) ? json_decode((string) file_get_contents(self::RULES_FILE), true) : null;
            if (is_array($d)) foreach ($d as $r) if (is_array($r) && isset($r[0]) && trim((string) ($r[4] ?? '')) === '') $gaps[] = (string) $r[0];
        } catch (Throwable $x) {}
        return $gaps;
    }

    /** Tests set this to stand in for GitHub: fn (string $event, array $payload): string ('' when asked). */
    public static $sender = null;
>>>>>>> NEW

=== app/lib/TaskCall.php ===
<<<<<<< OLD
        foreach (self::RULES as [$rid, $words, $src, $kinds]) if (in_array('*', $kinds, true) || in_array($kind, $kinds, true)) $L[] = '- ' . $rid . ': ' . $words . ' (source: ' . $src . ')';
=======
        foreach (self::rules($kind) as [$rid, $words, $src]) $L[] = '- ' . $rid . ': ' . $words . ' (source: ' . $src . ')';
>>>>>>> NEW

=== app/lib/ReleaseWatch.php ===
<<<<<<< OLD
        $since = (int) strtotime((string) ($r['live_at'] ?: gmdate('Y-m-d H:i:s', self::now())) . ' UTC');
        $p = self::probe($pdo);
=======
        $since = (int) strtotime((string) ($r['live_at'] ?: gmdate('Y-m-d H:i:s', self::now())) . ' UTC');
        self::deliver($pdo, $r);
        $p = self::probe($pdo);
>>>>>>> NEW

=== app/lib/ReleaseWatch.php ===
<<<<<<< OLD
    // ---- the byte check ---------------------------------------------------------------------------------------------------
=======
    /**
     * The Live event's delivery verify and release-live claim read (decisions/0182 builds 4/5: what checkout.py release-live did by
     * hand, now on the event). Recorded on each ticket the release carries out; a failure is recorded once, never retried (0182 §2.4).
     * It states only what the site can see: the release is Live, its tickets told, and which claims still name it.
     */
    private static function deliver(PDO $pdo, array $r): void
    {
        try {
            $id = (int) $r['id']; $z = (string) ($r['zip_name'] ?? '');
            $claims = []; $read = false;
            try { require_once __DIR__ . '/Checkouts.php'; $c = Checkouts::now(true); if (!empty($c['ok'])) { $read = true; foreach ((array) $c['claims'] as $cl) if (is_array($cl) && (string) ($cl['release'] ?? '') === $z && $z !== '') $claims[] = (string) ($cl['path'] ?? ''); } }
            catch (Throwable $x) { $read = false; }
            $line = 'Live: delivery noted by the site (release #' . $id . ($z !== '' ? ', ' . $z : '') . '). '
                . ($read ? ($claims ? count($claims) . ' claim' . (count($claims) === 1 ? '' : 's') . ' still name this release (' . implode(', ', array_slice($claims, 0, 8)) . '): returned by checkout.py release-live (tools side).' : 'No claim still names this release.')
                    : 'The claims could not be read (releases/checkouts.json): not recorded as returned; no retry (decisions/0182 §2.4).');
            foreach (self::ticketsOf($pdo, $r) as $tid) self::recordOn($pdo, $tid, 'outcome', $line);
        } catch (Throwable $e) { error_log('release watch deliver #' . (int) ($r['id'] ?? 0) . ': ' . $e->getMessage()); }
    }

    // ---- the byte check ---------------------------------------------------------------------------------------------------
>>>>>>> NEW
