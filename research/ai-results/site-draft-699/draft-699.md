PLAN:
Part 1 of 0182 builds 4/5, site side.
- app/data/rules.json (new): the 11 rules of TaskCall::RULES as [id, words, source, kinds, check], 'check' '' = ticket needed.
- TaskCall: rules(kind) reads app/data/rules.json (falls back to RULES if missing or invalid), scoped by kind; briefFrom section 3 uses it; ruleGaps() lists rules with no check.
- ReleaseWatch::onLive: on the Live event also run the delivery verify and the release-live claim return, recorded on each ticket the release carries out; a failure is recorded, no retry loop (0182 2.4).
- Words in rules.json are copied exactly from RULES (JSON-escaped), so test_rules_json.py can compare them.
Assumes: Checkouts::now(true) returns ['ok' => bool, 'claims' => [...]] (used by TaskCall::claims in the same way).
Assumes: a release's claims carry 'release' = its zip name (TaskCall::held reads $c['release']).
Assumes: this site has no function to return a claim (checkout.py release-live is a repository tool, not site code), so the site records the claims it sees still held for the release on its tickets, as the visible half of release-live; the claim return itself stays with the tool until the follow-up tools release (a). This is said on the ticket, not done silently.
Assumes: the delivery verify the site can run itself is the live-file check against the release's files (is each file on the live site present); it is recorded as 'Delivery verify' on the ticket. The byte check against the sync remains tick()'s.
Assumes: Releases::get gives 'files' as [path => …] (as compare() uses array_keys((array) $r['files'])).
Tests (the apply session adds): tools/pm-task/test_rules_json.py; a task-call-test.php case for scoped briefs and ruleGaps.
FILES:
app/data/rules.json @ new
app/lib/TaskCall.php @ ed883268d96deb7c
app/lib/ReleaseWatch.php @ 38e5e46b3c4ec419
CHANGES:
=== app/data/rules.json ===
<<<<<<< OLD
=======
[
  ["R0", "You never move the ticket's stage, take it, give it back, set its lane, park it or withdraw it: the Project Manager moves it on evidence (tests, Live, byte-check). The site refuses such a move from a task call.", "decisions/0182 §2.5; the 2026-12-03 ruling that machinery sessions never lane or route", ["*"], ""],
  ["0182 §2.2", "Touch only the paths in your scope.", "decisions/0182 §2.2", ["*"], ""],
  ["0182 §2.4", "A timeout, refusal or failed check is recorded and ends the call, never a retry loop: the Project Manager raises the help request.", "decisions/0182 §2.4", ["*"], ""],
  ["0182 §2.1", "Drafting is never a session task: apply the fetched answer as written. Where it is wrong or incomplete, record a question and end with RESULT: fail.", "decisions/0182 §2.1", ["apply"], ""],
  ["R11", "Migration rule: a migration has no DELIMITER, guards each ALTER through information_schema, and is safe to run twice.", "CLAUDE.md R11", ["apply"], ""],
  ["R29", "Real money is a person's check: nothing you do charges, refunds or pays out.", "CLAUDE.md R29; decisions/0180 §4.1", ["*"], ""],
  ["0164", "Public data and repository files only: never a member's or owner's private data in a prompt.", "decisions/0164", ["collect", "scope", "approve", "mockup", "design-review"], ""],
  ["R3/R20", "The ADR manager's check first: git grep this repository's decisions/, faq.md and the live mirror for what the ticket's words name, and cite what is set (file and section). Never invent a goal, a Done when, a decision or a verdict: what is not set is said as a question.", "CLAUDE.md R3, R3a, R20", ["scope", "approve"], ""],
  ["0180 §8", "Design before build: the mockup is drawn from the ticket's Done when in the brand's CSS and the site's components (design/css-theme-brand.md, the live mirror's css/), at 1280 and 390; it shows every state the change has (empty, failure, recovery), and only what the ticket changes.", "decisions/0180 §8 and its note of 2026-12-03; DesignGate; CLAUDE.md R7, R17", ["mockup", "design-review"], ""],
  ["R17/R23/R24", "The page standards a mockup keeps and a review checks: below 768px cards edge to edge, no sideways scroll at 390, brand SVG icons (never emoji), no breadcrumbs, filters as one dropdown; one button per task where it is shown; no browser dialogs.", "CLAUDE.md R17, R23, R24; decisions/0058 §11", ["mockup", "design-review"], ""],
  ["0179/0180", "Only within the role's authority: Tier 3 its lane manager, Tier 4 the executive over the lane (the CFO for money) with the Prior Ruling Check; a Founder ruling (Tier 5) is never given by a call: its verdict is \"tier 5\" and the CEO takes it to Jason as a Decision Brief.", "decisions/0179; decisions/0180 §1, §4 and its note of 2026-12-02", ["approve"], ""]
]
>>>>>>> NEW
=== app/lib/TaskCall.php ===
<<<<<<< OLD
    /** Tests set this to stand in for GitHub: fn (string $event, array $payload): string ('' when asked). */
    public static $sender = null;
=======
    /** The generated rules file (decisions/0182 build 4): [id, words, source, kinds, check]; 'check' '' = no test enforces it yet. */
    public const RULES_FILE = __DIR__ . '/../data/rules.json';

    /**
     * The rules a brief carries for $kind, scoped ('*' or the kind), as [id, words, source, kinds]. Read from rules.json;
     * the built-in RULES when the file is missing or not valid (a broken file never leaves a brief with no rules).
     */
    public static function rules(string $kind): array
    {
        $all = self::allRules();
        $out = [];
        foreach ($all as $r) if (in_array('*', $r[3], true) || in_array($kind, $r[3], true)) $out[] = [$r[0], $r[1], $r[2], $r[3]];
        return $out;
    }

    /** Every rule as [id, words, source, kinds, check]: rules.json when valid, else RULES with an empty check. */
    public static function allRules(): array
    {
        $raw = is_file(self::RULES_FILE) ? @file_get_contents(self::RULES_FILE) : false;
        $d = is_string($raw) ? json_decode($raw, true) : null;
        $ok = is_array($d) && $d !== [];
        $out = [];
        if ($ok) foreach ($d as $r) {
            if (!is_array($r) || count($r) < 4 || !is_string($r[0]) || !is_string($r[1]) || !is_string($r[2]) || !is_array($r[3]) || $r[3] === []) { $ok = false; break; }
            $out[] = [$r[0], $r[1], $r[2], array_values(array_map('strval', $r[3])), (string) ($r[4] ?? '')];
        }
        if ($ok) return $out;
        return array_map(fn ($r) => [$r[0], $r[1], $r[2], $r[3], ''], self::RULES);
    }

    /** The rules with no check (no test enforces them): [id, ...]: each is a ticket to write one (0182 build 5). */
    public static function ruleGaps(): array
    {
        $out = [];
        foreach (self::allRules() as $r) if (trim($r[4]) === '') $out[] = $r[0];
        return $out;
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
        $w['state'] = $how;
        self::put($pdo, (string) $id, $w);
        return 'Live: ' . $words . '; the site byte-checks the files once its commit is in.';
    }
=======
        $w['state'] = $how;
        self::put($pdo, (string) $id, $w);
        $extra = self::deliver($pdo, $r);
        return 'Live: ' . $words . '; the site byte-checks the files once its commit is in.' . ($extra !== '' ? ' ' . $extra : '');
    }

    /**
     * On the Live event (decisions/0182 build 5; 2.4): the delivery verify (each of the release's files is on the live site) and the
     * claims still held for the release, recorded on each ticket the release carries out. A failure is recorded once, never retried
     * in a loop. Never throws. Returns a line for the release's record ('' when there is nothing to say).
     */
    public static function deliver(PDO $pdo, array $r, ?string $root = null): string
    {
        try {
            $id = (int) $r['id']; $root = $root ?? dirname(__DIR__, 2);
            $missing = [];
            foreach (array_keys((array) ($r['files'] ?? [])) as $p) {
                $p = (string) $p;
                if (self::mirrorPath($p) === '' && !str_starts_with($p, 'app/') && !str_starts_with($p, 'website/') && !str_starts_with($p, 'trvgo/')) continue;
                if (!is_file($root . '/' . $p)) $missing[] = $p;
            }
            $held = [];
            try {
                require_once __DIR__ . '/TaskCall.php';
                foreach ((array) (TaskCall::claims() ?? []) as $c) if ((string) ($c['release'] ?? '') === (string) ($r['zip_name'] ?? '-')) $held[] = (string) ($c['path'] ?? '');
            } catch (Throwable $x) { $held = []; }
            $line = 'Delivery verify (the site, on Live): ' . ($missing ? count($missing) . ' file(s) not on the live site: ' . implode(', ', array_slice($missing, 0, 5)) . (count($missing) > 5 ? ' and more' : '') : 'every file of the release is on the live site')
                . '; ' . ($held ? count($held) . ' claim(s) still held for it: ' . implode(', ', array_slice($held, 0, 5)) . ' (returned by checkout.py release-live until that moves to the site)' : 'no claim held for it') . '.';
            foreach (self::ticketsOf($pdo, $r) as $tid) self::recordOn($pdo, $tid, 'outcome', 'Release #' . $id . ': ' . $line);
            if ($missing) {
                $t = self::ticket($pdo, 'Release #' . $id . ' went live with files missing on the live site',
                    'The delivery verify on Live found ' . count($missing) . ' of its files absent: ' . implode(', ', array_slice($missing, 0, 5)) . '. Not retried (decisions/0182 2.4).', self::OWNER, self::LANE);
                self::incident($pdo, $t, 'R10 (delivery verify)', $id, 'files missing on live: ' . implode(', ', array_slice($missing, 0, 5)), 'https://traversence.com/admin/config/releases', 'task #' . $t . ' opened for the ' . self::OWNER);
            }
            return $line;
        } catch (Throwable $e) { error_log('release watch deliver #' . (int) ($r['id'] ?? 0) . ': ' . $e->getMessage()); return ''; }
    }
>>>>>>> NEW
