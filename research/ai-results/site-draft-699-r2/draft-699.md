PLAN:
Part 1 of 0182 builds 4/5 (site side), as the brief scopes it.
- app/data/rules.json (new): the 11 rules seeded from TaskCall::RULES as {id, words, source, kinds, check}. 'check' is '' (ticket needed) for all, because no rule's enforcing test is known here.
- TaskCall::rules(kind) reads rules.json, falls back to RULES when the file is missing, invalid or malformed, and scopes by kind ('*' = all kinds).
- TaskCall::briefFrom section 3 uses rules($kind) instead of looping over self::RULES.
- TaskCall::ruleGaps() lists the rule ids whose check is ''.
- ReleaseWatch::onLive: after the sync ask, it also runs the delivery verify (the live-file byte check against the mirror's last sync commit when one exists) and the release-live claim return (what checkout.py release-live does). It records the result on the release's tickets through ticketsOf. Failure is recorded once, with no retry loop (0182 §2.4).
- The claim return calls Checkouts::now(true), read-only; if a claim of the release's zip is still held, this is recorded rather than released, because the site cannot edit releases/checkouts.json.
- Tests (tools/pm-task/test_rules_json.py and a task-call-test.php case) are written by the apply session, not here.

Assumes: Checkouts::now(true) returns ['ok' => bool, 'claims' => [...]], each claim having 'path', 'release', 'session', 'why' (from the given reference).
Assumes: Releases::fromGitBuild is not needed.
Assumes: ReleaseWatch::syncCommit/compare/ticketsOf/recordOn are in the same file (given).
Assumes: the claim's 'release' field holds the zip name, as TaskCall::held reads it.

FILES:
app/lib/TaskCall.php @ 9e95a168f9a3c2b2
app/lib/ReleaseWatch.php @ 38e5e46b3c4ec419
app/data/rules.json @ new

CHANGES:
=== app/data/rules.json ===
<<<<<<< OLD
=======
[
  {"id": "R0", "words": "You never move the ticket's stage, take it, give it back, set its lane, park it or withdraw it: the Project Manager moves it on evidence (tests, Live, byte-check). The site refuses such a move from a task call.", "source": "decisions/0182 §2.5; the 2026-12-03 ruling that machinery sessions never lane or route", "kinds": ["*"], "check": ""},
  {"id": "0182 §2.2", "words": "Touch only the paths in your scope.", "source": "decisions/0182 §2.2", "kinds": ["*"], "check": ""},
  {"id": "0182 §2.4", "words": "A timeout, refusal or failed check is recorded and ends the call, never a retry loop: the Project Manager raises the help request.", "source": "decisions/0182 §2.4", "kinds": ["*"], "check": ""},
  {"id": "0182 §2.1", "words": "Drafting is never a session task: apply the fetched answer as written. Where it is wrong or incomplete, record a question and end with RESULT: fail.", "source": "decisions/0182 §2.1", "kinds": ["apply"], "check": ""},
  {"id": "R11", "words": "Migration rule: a migration has no DELIMITER, guards each ALTER through information_schema, and is safe to run twice.", "source": "CLAUDE.md R11", "kinds": ["apply"], "check": ""},
  {"id": "R29", "words": "Real money is a person's check: nothing you do charges, refunds or pays out.", "source": "CLAUDE.md R29; decisions/0180 §4.1", "kinds": ["*"], "check": ""},
  {"id": "0164", "words": "Public data and repository files only: never a member's or owner's private data in a prompt.", "source": "decisions/0164", "kinds": ["collect", "scope", "approve", "mockup", "design-review"], "check": ""},
  {"id": "R3/R20", "words": "The ADR manager's check first: git grep this repository's decisions/, faq.md and the live mirror for what the ticket's words name, and cite what is set (file and section). Never invent a goal, a Done when, a decision or a verdict: what is not set is said as a question.", "source": "CLAUDE.md R3, R3a, R20", "kinds": ["scope", "approve"], "check": ""},
  {"id": "0180 §8", "words": "Design before build: the mockup is drawn from the ticket's Done when in the brand's CSS and the site's components (design/css-theme-brand.md, the live mirror's css/), at 1280 and 390; it shows every state the change has (empty, failure, recovery), and only what the ticket changes.", "source": "decisions/0180 §8 and its note of 2026-12-03; DesignGate; CLAUDE.md R7, R17", "kinds": ["mockup", "design-review"], "check": ""},
  {"id": "R17/R23/R24", "words": "The page standards a mockup keeps and a review checks: below 768px cards edge to edge, no sideways scroll at 390, brand SVG icons (never emoji), no breadcrumbs, filters as one dropdown; one button per task where it is shown; no browser dialogs.", "source": "CLAUDE.md R17, R23, R24; decisions/0058 §11", "kinds": ["mockup", "design-review"], "check": ""},
  {"id": "0179/0180", "words": "Only within the role's authority: Tier 3 its lane manager, Tier 4 the executive over the lane (the CFO for money) with the Prior Ruling Check; a Founder ruling (Tier 5) is never given by a call: its verdict is \"tier 5\" and the CEO takes it to Jason as a Decision Brief.", "source": "decisions/0179; decisions/0180 §1, §4 and its note of 2026-12-02", "kinds": ["approve"], "check": ""}
]
>>>>>>> NEW

=== app/lib/TaskCall.php ===
<<<<<<< OLD
    /** Tests set this to stand in for GitHub: fn (string $event, array $payload): string ('' when asked). */
    public static $sender = null;
=======
    /** The rules file (decisions/0182 §3; build 4): [{id, words, source, kinds, check}], generated from CLAUDE.md and the decisions. */
    public const RULES_FILE = __DIR__ . '/../data/rules.json';

    /** Pure: the rules of $list ([id, words, source, kinds] rows or rules.json's objects) that apply to $kind, as [id, words, source, kinds]. */
    public static function scoped(array $list, string $kind): array
    {
        $out = [];
        foreach ($list as $r) {
            if (isset($r['id'])) $r = [$r['id'], $r['words'] ?? '', $r['source'] ?? '', $r['kinds'] ?? []];
            if (!is_array($r) || count($r) < 4 || !is_string($r[0]) || !is_string($r[1]) || !is_array($r[3])) continue;
            if (in_array('*', $r[3], true) || in_array($kind, $r[3], true)) $out[] = [$r[0], $r[1], (string) $r[2], $r[3]];
        }
        return $out;
    }

    /** The rules a $kind call carries: from rules.json when it is readable and valid, else the built-in RULES (never fewer rules than before). */
    public static function rules(string $kind): array
    {
        $raw = is_file(self::RULES_FILE) ? @file_get_contents(self::RULES_FILE) : false;
        $d = $raw !== false ? json_decode($raw, true) : null;
        if (is_array($d) && $d) { $s = self::scoped($d, $kind); if ($s) return $s; }
        return self::scoped(self::RULES, $kind);
    }

    /** The rule ids with no check ("check" is '': a ticket is needed to build the test that enforces it); [] when rules.json is missing. */
    public static function ruleGaps(): array
    {
        $raw = is_file(self::RULES_FILE) ? @file_get_contents(self::RULES_FILE) : false;
        $d = $raw !== false ? json_decode($raw, true) : null;
        $out = [];
        if (is_array($d)) foreach ($d as $r) if (is_array($r) && isset($r['id']) && trim((string) ($r['check'] ?? '')) === '') $out[] = (string) $r['id'];
        return $out;
    }

    /** Tests set this to stand in for GitHub: fn (string $event, array $payload): string ('' when asked). */
    public static $sender = null;
>>>>>>> NEW
<<<<<<< OLD
        foreach (self::RULES as [$rid, $words, $src, $kinds]) if (in_array('*', $kinds, true) || in_array($kind, $kinds, true)) $L[] = '- ' . $rid . ': ' . $words . ' (source: ' . $src . ')';
=======
        foreach (self::rules($kind) as [$rid, $words, $src]) $L[] = '- ' . $rid . ': ' . $words . ' (source: ' . $src . ')';
>>>>>>> NEW

=== app/lib/ReleaseWatch.php ===
<<<<<<< OLD
        [$how, $words] = self::askSync($pdo, $since, 'release #' . $id);
        if ($how === 'refused') {
=======
        [$how, $words] = self::askSync($pdo, $since, 'release #' . $id);
        self::afterLive($pdo, $r);
        if ($how === 'refused') {
>>>>>>> NEW
<<<<<<< OLD
    // ---- the byte check ---------------------------------------------------------------------------------------------------
=======
    /**
     * 0182 builds 4/5: on the Live event the site also does what checkout.py release-live did: the delivery verify (the release's files
     * read against the last sync commit, when one is in) and the claim return (claims still held for this release's zip), recorded on
     * the release's tickets. A failure is recorded once and ends here: no retry loop (0182 §2.4). Never throws.
     */
    public static function afterLive(PDO $pdo, array $r): void
    {
        try {
            $id = (int) $r['id']; $zip = trim((string) ($r['zip_name'] ?? '')); $tix = self::ticketsOf($pdo, $r); $says = [];
            $c = self::syncCommit((int) strtotime((string) ($r['live_at'] ?: gmdate('Y-m-d H:i:s', self::now())) . ' UTC'));
            if (is_array($c)) {
                [$ok, $bad] = self::compare($r, $c['sha'], dirname(__DIR__, 2));
                $says[] = $bad ? 'delivery verify: ' . count($bad) . ' file(s) differ from the sync commit ' . substr($c['sha'], 0, 7) . ' (' . implode(', ', array_slice($bad, 0, 5)) . '); the byte check asks one more sync' : 'delivery verify: ' . $ok . ' file(s) match the sync commit ' . substr($c['sha'], 0, 7);
            } else $says[] = 'delivery verify: no sync commit to read yet; the byte check does it when the sync lands';
            require_once __DIR__ . '/Checkouts.php';
            $n = Checkouts::now(true);
            if (!$n['ok']) $says[] = 'release-live claims: releases/checkouts.json could not be read';
            else {
                $held = array_values(array_filter($n['claims'], fn ($x) => $zip !== '' && (string) ($x['release'] ?? '') === $zip));
                $says[] = $held ? 'release-live claims: ' . count($held) . ' claim(s) of ' . $zip . ' still held (' . implode(', ', array_map(fn ($x) => (string) $x['path'], array_slice($held, 0, 5)) . ')') . '; returned by checkout.py release-live, the site cannot edit that file' : 'release-live claims: none held for ' . ($zip !== '' ? $zip : 'this release');
            }
            foreach ($tix as $t) self::recordOn($pdo, $t, 'outcome', 'Release #' . $id . ' went Live (0182 builds 4/5): ' . implode('; ', $says) . '.');
        } catch (Throwable $e) {
            error_log('release watch, after live #' . (int) ($r['id'] ?? 0) . ': ' . $e->getMessage());
            foreach (self::ticketsOf($pdo, $r) as $t) self::recordOn($pdo, $t, 'outcome', 'Release #' . (int) $r['id'] . ' went Live: the delivery verify and claim return failed (' . mb_substr($e->getMessage(), 0, 200) . '); not retried (0182 §2.4).');
        }
    }

    // ---- the byte check ---------------------------------------------------------------------------------------------------
>>>>>>> NEW

QUESTIONS:
- None.
