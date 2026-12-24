<?php
// app/lib/DesignGate.php — design before build, with the specialists (the Work-queue ticket of queue move 25, part a; Jason,
// 2026-12-03, through the CEO: "Design before build. this should include the agent specialists that ensure the site design is
// being built right, not just UI/UX"; his direction is the ruling, CLAUDE.md R20). A Work ticket that changes a page can't
// leave Planning for Building until:
//   1. its specialists are named: the Project Manager's rule names them from the V12 roster (decisions/0180 §5, Jason adopted
//      V12 2026-12-02) by what the ticket touches, and the PM may add or take one off with its reason ("name", "unname");
//   2. the UI/UX designer (role 27, ux-prototyper) has recorded its mockup at 1280 and 390, in the brand's CSS and the site's
//      components, from the ticket's Done when (queue move 30: the designer crafts the mockups, never the Builder);
//   3. every named specialist has passed that mockup (a newer mockup asks each again): the Simplicity Guardian (15) for one
//      screen and one clear next action, the Editor (26) for content, legibility and readability on every page whose words
//      people read (queue move 27), the advocates of the account types the pages serve, the Privacy & 0066 Guards (25) where
//      it touches privacy or nations' land;
//   4. the Project Manager has approved it after all of them: the site's own approval the moment the last role passes
//      (the CEO, 2026-12-03, a fix under #189), recorded as "Approved by the PM (system): every role passed", and only once the
//      ADR check has no open question and its tests have passed (#200 move 171: autoApprove(), on every event that can
//      complete it: a review, an unname, an ADR answer, a tests result); (queue move 29: the specialists' and the PM's, never Jason's;
//      a high-risk area escalates by tier, which QueueDispatch::scope already holds as Tier 4).
// Set by decisions/0180's note "Jason, 2026-12-03 … design before build, signed off by the specialists" (PR #1864). It builds
// on what's set, never beside it (R3; the ADR manager's check and the CEO, 2026-12-03): R7's design review before
// release (the UI/UX manager, at 1280 and 390) moves earlier, to the mockup before Building; decisions/0180 §8's fidelity to
// the approved mockup and its simplicity veto (the Cognitive Load & Simplicity Guardian 15 and the Editorial Director 12, both
// named on every page change) apply here at the mockup and again at release, where the before-and-after check reads the
// design rules in code (tools/page-audit/design-rules.mjs); 0180's note of 2026-12-02 (Planning cites what's set before
// Building) is where this runs. Instant: each record is judged as it lands, an approval dispatches at once (no cadence).
// GaugeTasks::gate asks missing() for a Work ticket at Planning, so a person's move and QueueDispatch's Pre-Build Scope Gate
// both see the same hold, in words a person acts on. The PM can say a ticket changes no page ("notpage", with its reason) or
// that one does ("page"); otherwise the ticket's words decide (EditorialDirector::SCREEN and the paths it names). The PM's
// "notpage" is also said by code (#1136; pipeline map 2026-12-11 S6, order 8; decisions/0180's note of 2026-12-03: "decided
// from its words and paths at Planning, with the PM able to override"): when the ticket's mockup step ends on the question that
// no page changes and its words name no page path (paths()), noPageByRule() records it as the Project Manager's with the
// designer's reason (TaskCall::answerOpen); the way back is the "page" record (queue.py design <id> page). Records
// come from a session's "design" move (queue.py design, applied by GaugeTasks::fromGit) or the page; each is kept, with who
// and when, in control_design_reviews and the ticket's History. Nothing here spends money or calls an AI ($0, R36).
// #2376 (queue move 20814; Jason, 2026-12-24: "Yes we must follow our process always"; R3, R3a, decisions/0184 §3's Planning
// and Design rows): Planning's ADR check comes before Design. Until the ticket carries the ADR manager's check (adrCheck(): the
// site's ADR check record or the ADR manager's own, with no ADR question left open), missing() names "the ADR manager's check
// (Planning)", the ADR manager is the one asked (due()) and a mockup is refused with that reason; a mockup recorded before the
// check doesn't count. In the review the ADR manager is named on every page change and answers, for each behaviour the mockup
// shows, the decision that sets it; one no decision sets is "Suggest a change to <decision>", which makes the review "changes"
// (adrReview()) and goes to its tier before the designer redraws. [#2372's cart reached Design with no ADR check and its
// mockups invented a two-wallet checkout that nine specialists and the CFO passed, each on its own lens: move 20810.]
declare(strict_types=1);

require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/ControlLog.php';

final class DesignGate
{
    /** What a record is: kind => its words in the History. */
    public const KINDS = ['mockup' => 'recorded the mockup', 'review' => 'reviewed the mockup', 'approve' => 'approved the design', 'name' => 'named a specialist',
        'unname' => 'took a specialist off', 'notpage' => 'said it changes no page', 'page' => 'said it changes a page'];
    /** The roles in the design review (decisions/0180 §5's numbers): slug => [name, what it checks]. */
    public const ROLES = [
        'ux-prototyper' => ['UI/UX designer (27)', 'crafts the mockups at 1280 and 390 from Done when'],
        'cognitive-load' => ['Simplicity Guardian (15)', 'one screen, one clear next action, nothing that crowds it'],
        'content-editor' => ['Editor (26)', 'content, legibility and readability: plain words, reading level, headings, labels, contrast and type size'],
        'ui-ux-reviewer' => ['UI/UX reviewer (the UI/UX manager, R7)', 'the design review: the site\'s components, the brand\'s CSS, 1280 and 390, every state drawn (R7, V12)'],
        'release-qa-lead' => ['Release & QA Engineering Lead', 'failure, empty and recovery states drawn, so the release can be checked against the mockup (R7, V12)'],
        'privacy-guards' => ['Privacy & 0066 Guards (25)', 'what the page could expose: private data, held names (0066)'],
        'editorial-director' => ['Editorial Director (12)', 'the simplicity veto and the brand\'s voice'],
        'advocate-guest' => ['Guest advocate (A1)', 'the page as a visitor signed out sees it'],
        'advocate-member' => ['Member advocate', 'the page as a member sees it'],
        'advocate-new-member' => ['New member advocate', 'the page as a new member sees it'],
        'advocate-business-owner' => ['Business owner advocate', 'the page as a business owner sees it'],
        'advocate-staff-views' => ['Staff Views advocate (A12)', 'the admin page as staff see it'],
        'adr-manager' => ['ADR manager', 'the decision behind each behaviour the mockup shows, one line each ("<behaviour>: <source>"); one nothing sets is "Suggest a change to <decision>: …"'],
        'project-manager' => ['Project Manager (8)', 'approves once every specialist has passed'],
    ];
    public const ADR = 'adr-manager';
    /** What the ADR manager's mockup check checks, as the page says it (the note's format is in its brief, ROLES, and FAQ 0760). */
    public const ADR_SHORT = 'Names the decision behind each thing the mockup does; asks for changes where none does';
    /** #2376: mockups recorded before this release keep counting once the ticket's ADR check lands (no work is lost; the ADR manager
     * reviews them); one recorded after it and before the check doesn't (record() refuses it; only a row written past the class). */
    public static string $since = '2026-12-25 00:00:00';   // after this release is live: record() refuses an early mockup from then on
    private static array $adrMemo = [];
    /** A behaviour the mockup draws against what is set ("Two wallets: breaks 0166 §6a"): the review asks for changes. */
    public const BREAKS = '/\b(?:breaks|contradicts|conflicts with|goes against)\b/i';
    private static array $autoRan = [];
    /** The site runs its own ADR check on a page ticket that has none (autoCheck); a test turns it off to read the hold itself. */
    public static bool $autoCheck = true;
    /** What R20 counts as already set: a decision (0154), a CLAUDE.md rule (R23), an FAQ answer (faq.md#…), the Terms or Privacy
     * page, the outside-services registry (OutsideServices.php) or a queue ruling ("move 20811"). */
    public const SET_BY = '/\b(?:0\d{3}|R\d{1,2}[a-z]?)\b|\bfaq(?:\.md|\.php)?#[\w-]+|\b(?:terms|privacy)(?:\.php| page)\b|\bOutsideServices(?:\.php)?\b|\bmove\s+\d{3,6}\b/i';
    /** What the gate names until Planning's ADR check is on the ticket (#2376). */
    public const ADR_CHECK = 'the ADR manager\'s check (Planning)';
    public const DESIGNER = 'ux-prototyper';
    public const PM = 'project-manager';
    /** Words that say a ticket reaches private data or nations' land: the Privacy & 0066 Guards review it. */
    public const PRIVACY_WORDS = '/\b(privacy|private|personal data|email address|phone number|held names?|0066|tribal|nations?|sacred|landmarks?)\b/i';
    /** A path a ticket names: /admin/…, /user/…, a .php page. */
    public const PATHS = '#(?<![\w.])/(?:[a-z0-9_-]+/)*[a-z0-9_-]+(?:\.php|/)?#i';
    private static bool $ready = false;
    private static array $memo = [];

    public static function ensure(PDO $pdo): void
    {
        if (self::$ready) return;
        $pdo->exec("CREATE TABLE IF NOT EXISTS control_design_reviews (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, task_id INT UNSIGNED NOT NULL, at DATETIME NOT NULL,
            tz VARCHAR(64) NOT NULL DEFAULT '', kind VARCHAR(10) NOT NULL, role VARCHAR(40) NOT NULL DEFAULT '', verdict VARCHAR(10) NOT NULL DEFAULT '', note TEXT NULL,
            ref VARCHAR(1000) NOT NULL DEFAULT '', who VARCHAR(120) NOT NULL DEFAULT '', KEY task_at (task_id, id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        self::$ready = true;
    }

    /** A ticket's design records, oldest first. */
    public static function records(PDO $pdo, int $id): array
    {
        if (isset(self::$memo[$id])) return self::$memo[$id];
        try { self::ensure($pdo); $st = $pdo->prepare('SELECT * FROM control_design_reviews WHERE task_id = ? ORDER BY id'); $st->execute([$id]); return self::$memo[$id] = $st->fetchAll(PDO::FETCH_ASSOC); }
        catch (Throwable $x) { error_log('design gate: ' . $x->getMessage()); return []; }
    }

    /** The ticket's words (what, why, goal, scope, Done when). */
    public static function words(array $r): string
    {
        // its scope's own words only: the intake's standing "Needs:" and "Checks:" lines (TicketIntake) name pages for every ticket
        $scope = (string) preg_replace('/(^|\n)(Needs|Checks):.*$/s', '', (string) ($r['in_scope'] ?? ''));
        return implode("\n", [(string) ($r['what'] ?? ''), (string) ($r['why'] ?? ''), (string) ($r['goal'] ?? ''), $scope, (string) ($r['done_when'] ?? ''), (string) ($r['build_brief'] ?? '')]);
    }

    /** The paths a ticket names (/admin/…, /user/…, /faq.php), file paths turned into pages (website/x.php → /x.php). */
    public static function paths(string $words): array
    {
        $words = (string) preg_replace(['#https?://[^/\s]+#i', '#\b(?:website|sync-storage)/#'], ['', '/'], $words);
        preg_match_all(self::PATHS, $words, $m);
        return array_values(array_unique(array_filter($m[0], fn ($p) => !preg_match('#^/(api|app|lib|migrations|scripts|tools|workers|decisions|handoffs|design)(/|$)#', $p) && strlen($p) > 1)));
    }

    /** Does the ticket change a page? The PM's last say ("page" / "notpage"), else its words: a screen word or a page path. */
    public static function changesPage(array $r, array $recs): bool
    {
        for ($i = count($recs) - 1; $i >= 0; $i--) if (in_array($recs[$i]['kind'], ['page', 'notpage'], true)) return $recs[$i]['kind'] === 'page';
        $w = self::words($r);
        require_once __DIR__ . '/EditorialDirector.php';
        return (bool) preg_match(EditorialDirector::SCREEN, $w) || self::paths($w) !== [];
    }

    /** The specialists the PM's rule names for a page-changing ticket, before its own adds and take-offs: slug => why. */
    public static function proposed(array $r): array
    {
        $w = self::words($r); $out = ['ui-ux-reviewer' => 'every page change: R7\'s design review, moved to the mockup', 'cognitive-load' => 'every page change: the simplicity veto (0180 §8)', 'editorial-director' => 'every page change: the simplicity veto (0180 §8)', 'content-editor' => 'every page whose words people read', self::ADR => 'every page change: each behaviour the mockup shows has a decision that sets it (R3; #2376)'];
        $kinds = [];
        foreach (self::paths($w) as $p) $kinds[str_starts_with($p, '/admin') ? 'admin' : (preg_match('#^/(user/|business/|dashboard\.php)#', $p) ? 'member' : 'public')] = true;
        if (preg_match('/\b(admin|staff|control board|work queue|pulse)\b/i', $w)) $kinds['admin'] = true;
        if (preg_match('/\b(members?|sign(?:ed)? in|account|dashboard)\b/i', $w)) $kinds['member'] = true;
        if (preg_match('/\b(business(?:es)?|storefront|listing owner|owners?)\b/i', $w)) $kinds['business'] = true;
        if (preg_match('/\b(visitors?|public|guests?|signed out|home page)\b/i', $w) || !$kinds) $kinds['public'] = true;
        if (isset($kinds['public'])) $out['advocate-guest'] = 'its pages are public';
        if (isset($kinds['member'])) $out['advocate-member'] = 'members use its pages';
        if (isset($kinds['business'])) $out['advocate-business-owner'] = 'businesses use its pages';
        if (isset($kinds['admin'])) $out['advocate-staff-views'] = 'staff use its pages';
        if (preg_match(self::PRIVACY_WORDS, $w)) $out['privacy-guards'] = 'it touches private data or nations\' land';
        return $out;
    }

    /**
     * The design review's state: ['page' => bool, 'named' => slug => why, 'mockup' => record|null, 'reviews' => slug => record
     * (the latest since the mockup), 'approved' => record|null, 'missing' => [words]].
     */
    public static function state(PDO $pdo, array $r): array
    {
        $recs = self::records($pdo, (int) $r['id']);
        $out = ['page' => self::changesPage($r, $recs), 'named' => [], 'mockup' => null, 'reviews' => [], 'approved' => null, 'missing' => [], 'adr' => ['done' => false, 'at' => null, 'waiting' => ''], 'early' => null];
        if (!$out['page']) return $out;
        $out['adr'] = $adr = self::adrCheck($pdo, (int) $r['id']);
        $named = self::proposed($r);
        foreach ($recs as $x) {
            // #2376: a mockup made before Planning's ADR check doesn't count (nor the reviews of it): it was drawn without the decisions
            if ($x['kind'] === 'mockup' && (string) $x['at'] >= self::$since && ($adr['at'] === null || (string) $x['at'] < (string) $adr['at'])) { $out['early'] = $x; $out['mockup'] = null; $out['reviews'] = []; $out['approved'] = null; continue; }
            if ($x['kind'] === 'name' && isset(self::ROLES[$x['role']]) && $x['role'] !== self::PM && $x['role'] !== self::DESIGNER) $named[$x['role']] = 'named by the Project Manager' . (trim((string) $x['note']) !== '' ? ': ' . $x['note'] : '');
            if ($x['kind'] === 'unname') unset($named[$x['role']]);
            if ($x['kind'] === 'mockup') { $out['mockup'] = $x; $out['reviews'] = []; $out['approved'] = null; }   // a new mockup asks every specialist again
            if ($x['kind'] === 'review' && $out['mockup']) $out['reviews'][$x['role']] = $x;
            if ($x['kind'] === 'approve') $out['approved'] = $x;
        }
        $out['named'] = $named;
        $m = [];
        // no mockup is asked for before the check (a mockup call would only be refused: TaskCall::gateKindOf reads these words)
        if (!$adr['done']) $m[] = self::ADR_CHECK;
        elseif (!$out['mockup']) $m[] = 'a mockup at 1280 and 390 from the ' . self::ROLES[self::DESIGNER][0] . ($out['early'] ? ', made after the ADR manager\'s check; the last one came before it' : ' (design before build)');
        else {
            foreach ($named as $slug => $why) {
                $v = $out['reviews'][$slug] ?? null;
                if (!$v) $m[] = 'a design review from the ' . self::ROLES[$slug][0];
                elseif ($v['verdict'] !== 'pass' && $slug === self::ADR) $m[] = 'a new mockup with the changes the ' . self::ROLES[$slug][0] . ' asked for, once each is ruled: ' . mb_strimwidth(self::adrOpen(trim((string) $v['note'])), 0, 160, '…');
                elseif ($v['verdict'] !== 'pass') $m[] = 'a new mockup with the changes the ' . self::ROLES[$slug][0] . ' asked for: ' . mb_strimwidth(trim((string) $v['note']), 0, 120, '…');
            }
        }
        // the approval counts only after the mockup and every review it follows
        $last = 0; foreach (array_merge([$out['mockup']], array_values($out['reviews'])) as $x) if ($x) $last = max($last, (int) $x['id']);
        if ($out['approved'] && ((int) $out['approved']['id'] < $last || !$out['mockup'])) $out['approved'] = null;
        if (!$out['approved']) $m[] = 'design approval from the ' . self::ROLES[self::PM][0];
        // what to do next comes first: asked-for changes before the reviews still to come (lines()'s next line reads $m[0]; #2376)
        usort($m, fn ($a, $b) => (int) !str_starts_with($a, 'a new mockup with the changes') <=> (int) !str_starts_with($b, 'a new mockup with the changes'));
        $out['missing'] = $m;
        return $out;
    }

    /**
     * Who is asked now (R38, Jason 2026-12-03: "instant inside"; an agent's judgement is asked at once, never on a cycle):
     * [{role, name, ask}] for a page-changing ticket at Planning: the designer while there's no mockup; each named specialist
     * that hasn't reviewed the newest one; the PM once they've all passed. GaugeTasks::report carries it to
     * build-requests.json ("design_due"), where the session manager starts or asks those roles' sessions.
     */
    public static function due(PDO $pdo, array $r): array
    {
        if ((string) ($r['ticket'] ?? 'work') !== 'work' || (string) ($r['stage'] ?? '') !== 'planning') return [];
        try { $s = self::state($pdo, $r); } catch (Throwable $x) { return []; }
        if (!$s['page'] || !$s['missing']) return [];
        $one = fn ($slug, $ask) => ['role' => $slug, 'name' => self::ROLES[$slug][0], 'ask' => $ask];
        if (!$s['adr']['done']) return [$one(self::ADR, $s['adr']['waiting'] !== ''
            ? 'Answer the ADR question on the ticket before Design (Planning, R3a): queue.py record ' . (int) $r['id'] . ' answer --as "ADR manager (<session>)" --note "already set: <source>" or "open: <what>"'
            : 'Check the ticket against the decisions before Design (Planning, R3a): queue.py record ' . (int) $r['id'] . ' decision --role "ADR manager" --note "ADR check: already set: <source>" or "open: <what>"')];
        if (!$s['mockup']) return [$one(self::DESIGNER, 'Craft the mockup at 1280 and 390 from Done when; record it: queue.py design ' . (int) $r['id'] . ' mockup --link "…-1280.png …-390.png"')];
        $out = [];
        foreach ($s['named'] as $slug => $why) { $v = $s['reviews'][$slug] ?? null;
            if (!$v) $out[] = $one($slug, 'Review the mockup (' . $s['mockup']['ref'] . ') for ' . self::ROLES[$slug][1] . '; record it: queue.py design ' . (int) $r['id'] . ' review --role ' . $slug . ' --verdict pass|changes');
            elseif ($v['verdict'] !== 'pass' && $slug === self::ADR) {
                if (preg_match('/\bsuggest a change to\b/i', (string) $v['note'])) $out[] = $one(self::PM, 'The ADR manager found behaviours no decision sets: put each "Suggest a change to <decision>" to its tier (R20) and record the ruling (queue.py record ' . (int) $r['id'] . ' decision --note "Ruling on the Suggest a change to <decision>: …"); the designer redraws to it: ' . (string) $v['note']);
                $out[] = $one(self::DESIGNER, 'A new mockup with the ADR manager\'s changes (to the ruling, where a "Suggest a change" was put to its tier; ask on the ticket if none is recorded yet): ' . (string) $v['note'] . '; record it: queue.py design ' . (int) $r['id'] . ' mockup --link "…-1280.png …-390.png"'); }
            elseif ($v['verdict'] !== 'pass') $out[] = $one(self::DESIGNER, 'A new mockup with the ' . self::ROLES[$slug][0] . '\'s changes: ' . (string) $v['note']); }
        if (!$out) $out[] = $one(self::PM, 'Every specialist passed: approve it (queue.py design ' . (int) $r['id'] . ' approve)');
        return array_values(array_unique($out, SORT_REGULAR));
    }

    /** Ask at once (R38): the site has GitHub write build-requests.json now, so the session manager sees who's due within minutes. */
    public static function askNow(string $why): void
    {
        try { require_once __DIR__ . '/AuditClock.php'; $w = AuditClock::dispatch('gauge-requests', 'design'); if ($w !== '') error_log('design ask (' . $why . '): ' . $w); } catch (Throwable $x) { error_log('design ask: ' . $x->getMessage()); }
    }

    /**
     * Ask the roles due now once per change of who's due (R38: on the event, never a cycle). GaugeTasks::gate calls it when a
     * page-changing ticket's design review holds it: the first time, and after each step that changes who's due, the site has
     * GitHub write build-requests.json at once; the same due list again asks nobody. Kept as an "asked" row (not a step).
     */
    public static function askOnce(PDO $pdo, array $r): void
    {
        self::autoCheck($pdo, $r);
        $due = self::due($pdo, $r); if (!$due) return;
        $sig = substr(sha1(json_encode(array_column($due, 'role')) . '|' . (string) (self::state($pdo, $r)['mockup']['id'] ?? 0)), 0, 16);
        $last = ''; foreach (self::records($pdo, (int) $r['id']) as $x) if ($x['kind'] === 'asked') $last = (string) $x['ref'];
        if ($last === $sig) return;
        try { $pdo->prepare("INSERT INTO control_design_reviews (task_id, at, kind, role, ref, note, who) VALUES (?, UTC_TIMESTAMP(), 'asked', '', ?, ?, 'the system')")
                ->execute([(int) $r['id'], $sig, mb_substr(implode(', ', array_column($due, 'name')), 0, 4000)]); unset(self::$memo[(int) $r['id']]); } catch (Throwable $x) { error_log('design ask: ' . $x->getMessage()); return; }
        self::askNow('task #' . (int) $r['id'] . ': ' . implode(', ', array_column($due, 'name')));
    }

    /** What GaugeTasks::gate adds for a Work ticket at Planning: [] when its design review is done or it changes no page. */
    public static function missing(PDO $pdo, array $r): array
    {
        if ((string) ($r['ticket'] ?? 'work') !== 'work' || (string) ($r['stage'] ?? '') !== 'planning' || empty($r['id'])) return [];
        try { return self::state($pdo, $r)['missing']; } catch (Throwable $x) { error_log('design gate #' . (int) $r['id'] . ': ' . $x->getMessage()); return ['its design review (it couldn\'t be read: ' . mb_strimwidth($x->getMessage(), 0, 80, '…') . ')']; }
    }

    /**
     * Record one step of the design review. $role is the role the record is for: a mockup is the designer's, an approval,
     * a naming or a page/notpage say the PM's; a review any named specialist's. Returns the line for the History.
     */
    public static function record(PDO $pdo, int $id, string $kind, string $role, string $who, string $verdict = '', string $note = '', string $ref = '', string $tz = ''): string
    {
        self::ensure($pdo);
        if (!isset(self::KINDS[$kind])) throw new RuntimeException('A design record is one of: ' . implode(', ', array_keys(self::KINDS)) . '.');
        require_once __DIR__ . '/GaugeTasks.php';
        $r = GaugeTasks::task($pdo, $id);
        if (!$r || $r['cleared_at'] !== null || $r['undone_at'] !== null) throw new RuntimeException('No open ticket #' . $id . '.');
        $note = trim($note); $ref = trim($ref); $verdict = strtolower(trim($verdict));
        if ($kind === 'mockup') {
            $role = self::DESIGNER;
            if ($ref === '' || !preg_match('/1280/', $ref) || !preg_match('/390/', $ref)) throw new RuntimeException('A mockup names its files or links at 1280 and at 390 (in "ref").');
            $ac = self::adrCheck($pdo, $id);   // #2376: Planning's ADR check before Design (R3a)
            if (!$ac['done']) throw new RuntimeException('Not yet: it needs ' . self::ADR_CHECK . ' first (R3a: Planning cites what is set before Design; ' . ($ac['waiting'] !== '' ? 'the ADR manager\'s question on the ticket is open' : 'no ADR check is recorded on it') . ').');
        } elseif (in_array($kind, ['approve', 'name', 'unname', 'notpage', 'page'], true)) {
            if (in_array($kind, ['name', 'unname'], true)) { if (!isset(self::ROLES[$role]) || in_array($role, [self::PM, self::DESIGNER], true)) throw new RuntimeException('Name a specialist by its role: ' . implode(', ', array_diff(array_keys(self::ROLES), [self::PM, self::DESIGNER])) . '.'); }
            else $role = self::PM;
            if (in_array($kind, ['unname', 'notpage'], true) && $note === '') throw new RuntimeException('Say why: it\'s kept in its History.');
            if ($kind === 'unname' && $role === self::ADR) throw new RuntimeException('The ADR manager reviews every page change (#2376, R3): it can\'t be taken off. A ticket that changes no page is "notpage".');
            if ($kind === 'approve') { $s = self::state($pdo, $r); $open = array_filter($s['missing'], fn ($x) => !str_starts_with($x, 'design approval'));
                if (!$s['page']) throw new RuntimeException('It changes no page: there\'s no design to approve.');
                if ($open) throw new RuntimeException('Not yet: it still needs ' . implode(', ', $open) . '.'); }
        } else {   // a review
            if (!isset(self::ROLES[$role]) || in_array($role, [self::PM, self::DESIGNER], true)) throw new RuntimeException('A review is by a named specialist\'s role.');
            if (!in_array($verdict, ['pass', 'changes'], true)) throw new RuntimeException('A review passes the mockup or asks for changes ("pass" or "changes").');
            if ($verdict === 'changes' && $note === '') throw new RuntimeException('Say which changes: the designer works from them.');
            $s = self::state($pdo, $r);
            if (!$s['mockup']) throw new RuntimeException('There\'s no mockup to review yet: the UI/UX designer records it first.');
            if (!isset($s['named'][$role])) throw new RuntimeException('The ' . self::ROLES[$role][0] . ' isn\'t named on this ticket: the Project Manager names it first.');
            if ($role === self::ADR) { [$verdict, $why] = self::adrReview($verdict, $note); if ($why !== '') throw new RuntimeException($why); }
        }
        $pdo->prepare('INSERT INTO control_design_reviews (task_id, at, tz, kind, role, verdict, note, ref, who) VALUES (?, UTC_TIMESTAMP(), ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$id, mb_substr($tz, 0, 64), $kind, $role, $kind === 'review' ? $verdict : '', mb_substr($note, 0, 4000), mb_substr($ref, 0, 1000), mb_substr($who, 0, 120)]);
        unset(self::$memo[$id]);
        $line = self::ROLES[$role][0] . ' ' . self::KINDS[$kind] . ($kind === 'review' ? ': ' . ($verdict === 'pass' ? 'passed' : 'changes asked') : '') . ($note !== '' ? ' (' . mb_strimwidth($note, 0, 200, '…') . ')' : '');
        ControlLog::add($pdo, 'control', '', 'Task #' . $id . ' design: ' . $line, $who, '', $tz);
        // the PM's approval is the site's own once every named role has passed (the CEO, 2026-12-03, a fix under #189; R38: on
        // the event), the ADR check is answered and the tests passed (#200 move 171): recorded as the PM's, then dispatched at once
        if (in_array($kind, ['review', 'unname'], true) && self::autoApprove($pdo, $id, $tz, false)) { $kind = 'approve'; $line .= '; Approved by the PM (system): every role passed'; }
        if (!in_array($kind, ['approve', 'notpage'], true)) { $r2 = GaugeTasks::task($pdo, $id); if ($r2) self::askOnce($pdo, $r2); }   // the next role is asked at once (R38)
        $then = '';   // approved, or no page after all: its Pre-Build Scope Gate runs again now, not at the drain's next hour
        if (in_array($kind, ['approve', 'notpage'], true)) { try { require_once __DIR__ . '/QueueDispatch.php'; if (class_exists('QueueDispatch')) { $d = QueueDispatch::dispatch($pdo, $id, $who, $tz); $then = (string) ($d['message'] ?? ''); } } catch (Throwable $x) { error_log('design gate dispatch #' . $id . ': ' . $x->getMessage()); } }
        return 'Saved: ' . $line . '.' . ($then !== '' ? ' ' . $then : '');
    }

    /**
     * The PM's approval by the site (#189's auto-approval; #200 move 171, the CEO 2026-12-03: "the PM's design approval runs
     * without waiting on a session"): a page-changing ticket whose mockup every named role has passed, whose ADR check has no
     * open question for the ADR manager (AdrCheck::waiting) and whose tests passed (testsPassed) is approved as the PM's,
     * once. $dispatch: its scope gate runs again at once (R38); record() dispatches by itself. True when it approved now.
     */
    public static function autoApprove(PDO $pdo, int $id, string $tz = '', bool $dispatch = true): bool
    {
        self::ensure($pdo); require_once __DIR__ . '/GaugeTasks.php';
        $r = GaugeTasks::task($pdo, $id);
        if (!$r || $r['cleared_at'] !== null || $r['undone_at'] !== null || (string) ($r['ticket'] ?? 'work') !== 'work' || (string) ($r['stage'] ?? '') !== 'planning') return false;
        $s = self::state($pdo, $r);
        if (!$s['page'] || !$s['mockup'] || $s['missing'] !== ['design approval from the ' . self::ROLES[self::PM][0]]) return false;
        if (is_file(__DIR__ . '/AdrCheck.php')) { require_once __DIR__ . '/AdrCheck.php'; if (AdrCheck::waiting($pdo, $id) !== '') return false; }
        if (!self::testsPassed($pdo, $r)) return false;
        $pdo->prepare("INSERT INTO control_design_reviews (task_id, at, tz, kind, role, verdict, note, ref, who) VALUES (?, UTC_TIMESTAMP(), ?, 'approve', ?, '', ?, '', 'system · Project Manager')")
            ->execute([$id, mb_substr($tz, 0, 64), self::PM, 'Approved by the PM (system): every role passed']);
        unset(self::$memo[$id]);
        ControlLog::add($pdo, 'control', '', 'Task #' . $id . ' design: Approved by the PM (system): every role passed', 'system · Project Manager', '', $tz);
        if ($dispatch) { try { require_once __DIR__ . '/QueueDispatch.php'; if (class_exists('QueueDispatch')) QueueDispatch::dispatch($pdo, $id, 'system · Project Manager', $tz); } catch (Throwable $x) { error_log('design gate dispatch #' . $id . ': ' . $x->getMessage()); } }
        return true;
    }

    /**
     * Its tests have passed (#200 move 171; plan-200-r2.md O-b): a ticket whose Done when names tests needs a session's newest
     * "Tests:" result record to say it passed (and no "fail" in it); one that names none needs nothing more.
     */
    public static function testsPassed(PDO $pdo, array $r): bool
    {
        if (!preg_match('/\btests?\b/i', (string) ($r['done_when'] ?? ''))) return true;
        try { $st = $pdo->prepare("SELECT body FROM control_ticket_sessions WHERE task_id = ? AND kind = 'result' AND body LIKE 'Tests:%' ORDER BY id DESC LIMIT 1"); $st->execute([(int) $r['id']]);
            $b = (string) ($st->fetchColumn() ?: ''); } catch (Throwable $x) { return false; }
        return $b !== '' && preg_match('/\bpass(ed|es)?\b/i', $b) && !preg_match('/\bfail(ed|s|ing|ures?)?\b/i', $b);
    }

    /**
     * Pure but for the records: '' when the Project Manager's rule may say by code that ticket $r changes no page (#1136; pipeline
     * map 2026-12-11, order 8), else why not: an open Work ticket at Planning whose words name no page path (paths()), with no
     * mockup recorded and no "page" or "notpage" say on it yet (a person's or the PM's last say is never written over by code).
     */
    public static function noPageWhy(PDO $pdo, array $r): string
    {
        if (empty($r['id']) || ($r['cleared_at'] ?? null) !== null || ($r['undone_at'] ?? null) !== null) return 'it is not an open ticket';
        if ((string) ($r['ticket'] ?? 'work') !== 'work' || (string) ($r['stage'] ?? '') !== 'planning') return 'the design gate is a Work ticket\'s at Planning';
        $recs = self::records($pdo, (int) $r['id']);
        for ($i = count($recs) - 1; $i >= 0; $i--) {   // the last say, as changesPage() reads it
            if ($recs[$i]['kind'] === 'page') return 'it is recorded as changing a page (a "page" record): its tier\'s role decides, not code';
            if ($recs[$i]['kind'] === 'notpage') return 'it is recorded as changing no page already';
        }
        foreach ($recs as $x) if ($x['kind'] === 'mockup') return 'a mockup is recorded on it: its tier\'s role decides, not code';
        $p = self::paths(self::words($r));
        if ($p) return 'its words name a page path (' . implode(', ', array_slice($p, 0, 3)) . '): its tier\'s role decides, not code';
        return '';
    }

    /**
     * The Project Manager's "notpage" by code (#1136; pipeline map 2026-12-11 S6, order 8; decisions/0180's note of 2026-12-03): the
     * ticket's mockup step ended on the question that no page changes ($question, the designer's words, kept as the reason) and
     * noPageWhy() allows it. Recorded as any notpage (record(): its History line, and its Pre-Build Scope Gate runs again at
     * once); Undo is the "page" record. '' when recorded, else why not.
     */
    public static function noPageByRule(PDO $pdo, int $id, string $question, string $who = 'system · Project Manager'): string
    {
        require_once __DIR__ . '/GaugeTasks.php';
        $r = GaugeTasks::task($pdo, $id); if (!$r) return 'No ticket #' . $id . '.';
        unset(self::$memo[$id]);
        if (($w = self::noPageWhy($pdo, $r)) !== '') return $w;
        try {
            self::record($pdo, $id, 'notpage', self::PM, $who, '', 'By rule (decisions/0180\'s note of 2026-12-03; pipeline map 2026-12-11, order 8): its mockup step found no page to draw and its words name no page path. The designer\'s words: "'
                . mb_strimwidth(trim((string) preg_replace('/\s+/u', ' ', $question)), 0, 600, '…') . '" Undo: queue.py design ' . $id . ' page.');
            return '';
        } catch (Throwable $x) { return 'not recorded: ' . $x->getMessage(); }
    }

    /**
     * #2376: Planning's ADR check on ticket $id: ['done' => bool, 'at' => when it was complete (UTC) or null, 'waiting' => the ADR
     * manager's open question or '']. A check is the site's own record (AdrCheck::BY, TicketIntake's plan) or the ADR manager's (a
     * record whose role is the ADR manager's: a decision, answer or result), 'at' the first of them (the site's "for the ADR manager:
     * …" hand-off isn't one; its question answered is). It is done while no ADR question is open: a later question holds it
     * again and keeps 'at', so a mockup made after the check still counts once it is answered.
     */
    public static function adrCheck(PDO $pdo, int $id): array
    {
        if (isset(self::$adrMemo[$id])) return self::$adrMemo[$id];
        $out = ['done' => false, 'at' => null, 'waiting' => '', 'any' => false];
        try {
            $st = $pdo->prepare("SELECT id, kind, at, answered_at, session, role, body FROM control_ticket_sessions WHERE task_id = ? AND kind IN ('decision', 'answer', 'result', 'question') ORDER BY id");
            $st->execute([$id]); $rows = $st->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $x) { return $out; }
        $at = null; $open = null;   // the oldest ADR question no ADR record has answered since (any 'answer' marks every question answered, so answered_at isn't read)
        foreach ($rows as $x) {
            $sys = (string) $x['session'] === 'system · ADR check';
            if (!$sys && !preg_match('/^\s*adr[- ]manager\b/i', (string) $x['role'] !== '' ? (string) $x['role'] : (string) $x['session'])) continue;   // the role column is the writer's own: a session's role is in its name ("ADR manager (session_…)")
            $out['any'] = true;
            if ($x['kind'] === 'question') { if ($open === null) $open = $x; continue; }
            // the site's check that hands it to the ADR manager ("for the ADR manager: …", AdrCheck::record) isn't a check yet
            if ($sys && preg_match('/:\s*for the ADR manager:/i', (string) $x['body'])) continue;
            if ($at === null) $at = (string) $x['at'];
            $open = null;   // an ADR record after the question answers it
        }
        if ($open) $out['waiting'] = trim((string) $open['body']) ?: 'open';
        $out['at'] = $at; $out['done'] = $at !== null && $out['waiting'] === '';
        return self::$adrMemo[$id] = $out;
    }

    /** Forget what was read for ticket $id (QueueDispatch::record calls it on every record: the next read is fresh). */
    public static function forget(int $id): void
    {
        unset(self::$memo[$id], self::$adrMemo[$id]);
    }

    /**
     * #2376 (R0: the platform's code does the routine check): a page-changing ticket at Planning with no ADR record at all gets the
     * site's own ADR check now (AdrCheck::run, the code index first, its AI only within its cap; Tier 4–5 goes to the ADR manager),
     * recorded on it (AdrCheck::record): "already set" or "open" completes it, an "ask" hands it to the ADR manager. Once per request.
     */
    public static function autoCheck(PDO $pdo, array $r): void
    {
        $id = (int) ($r['id'] ?? 0);
        if (!self::$autoCheck || !$id || isset(self::$autoRan[$id]) || (string) ($r['ticket'] ?? 'work') !== 'work' || (string) ($r['stage'] ?? '') !== 'planning') return;
        self::$autoRan[$id] = true;
        if (self::adrCheck($pdo, $id)['any'] || !self::changesPage($r, self::records($pdo, $id)) || !is_file(__DIR__ . '/AdrCheck.php')) return;
        try {
            require_once __DIR__ . '/AdrCheck.php';
            $c = AdrCheck::run($pdo, ['what' => (string) ($r['what'] ?? ''), 'why' => (string) ($r['why'] ?? ''), 'id' => $id], self::words($r), [], (int) ($r['tier'] ?? 0), '', []);
            AdrCheck::record($pdo, $id, $c); self::forget($id);
        } catch (Throwable $x) { error_log('design gate adr check #' . $id . ': ' . $x->getMessage());
            try { require_once __DIR__ . '/SupportIntake.php'; SupportIntake::receive('system', ['id' => 'design-adr-check-' . $id, 'what' => 'The site\'s ADR check could not run on ticket #' . $id, 'component' => 'config/control', 'detail' => mb_substr($x->getMessage(), 0, 300) . '. Next: the ADR manager records the check on the ticket (queue.py record ' . $id . ' decision --role "ADR manager" --note "ADR check: already set: <source>" or "open: <what>"); the IT manager looks at AdrCheck::run.'], $pdo); } catch (Throwable $y) {} }
    }

    /** #2376 (R38): a ticket record just landed (QueueDispatch::record); once it completes Planning's ADR check, the next role is asked now. */
    public static function onAdr(PDO $pdo, int $id): void
    {
        self::forget($id);
        if (!self::adrCheck($pdo, $id)['done']) return;
        require_once __DIR__ . '/GaugeTasks.php'; $r = GaugeTasks::task($pdo, $id);
        if ($r && ($r['cleared_at'] ?? null) === null && ($r['undone_at'] ?? null) === null) self::askOnce($pdo, $r);
    }

    /**
     * #2376: the ADR manager's review, pure: [verdict, why it's refused or '']. Its note names each behaviour the mockup shows and
     * what sets it, one per line or "; " ("Cart grouped by account: 0154 §6"; R20's sources count: a rule R23, faq.md#…, the Terms or
     * Privacy page, OutsideServices.php, a queue ruling "move 20811"), or
     * "Suggest a change to <decision>: …" for one no decision sets, or "breaks <decision>" for one drawn against it. Either makes
     * the review "changes"; a "changes" with every behaviour set is refused (that's a pass), as is a behaviour that names neither.
     */
    public static function adrReview(string $verdict, string $note): array
    {
        $parts = [];
        foreach (preg_split('/\R+|;\s+/u', trim($note)) ?: [] as $p) { $p = trim($p, " \t-•*"); if ($p === '') continue;
            if ($parts && !str_contains($p, ':')) $parts[count($parts) - 1] .= '; ' . $p; else $parts[] = $p; }
        if (!$parts) return [$verdict, 'The ADR manager names each behaviour the mockup shows and the decision that sets it ("<behaviour>: 0154 §6"), or "Suggest a change to <decision>: …" for one no decision sets (R3).'];
        $unset = [];
        foreach ($parts as $p) {
            $sugg = (bool) preg_match('/\bsuggest a change to\b/i', $p); $cites = (bool) preg_match(self::SET_BY, $p);
            if ($sugg && !preg_match('/\bsuggest a change to\s+(?:decisions\/|ADR\s*)?(?:0\d{3}|R\d{1,2}[a-z]?)\b/i', $p)) return [$verdict, 'Name the decision to change: "Suggest a change to <decision>: …" (e.g. "Suggest a change to 0154: …"): "' . mb_strimwidth($p, 0, 120, '…') . '".'];
            if ($sugg) $unset[] = $p;
            elseif ($cites && preg_match(self::BREAKS, $p)) $unset[] = $p;   // drawn against what a decision sets: the designer redraws to it
            elseif (!$cites) return [$verdict, 'Each behaviour names what sets it ("<behaviour>: 0154 §6", a rule R23, faq.md#…, the Terms or Privacy page, OutsideServices.php or a queue ruling "move 20811") or "Suggest a change to <decision>: …" (R3): "' . mb_strimwidth($p, 0, 120, '…') . '" names neither.'];
        }
        if ($unset) return ['changes', ''];
        if ($verdict === 'changes') return [$verdict, 'Every behaviour names the decision that sets it: that is a pass. A behaviour no decision sets is "Suggest a change to <decision>: …"; one drawn against a decision is "<behaviour>: breaks <decision>".'];
        return ['pass', ''];
    }

    /** #2376: the ADR manager's open items, in its note's own words ("Suggest a change to …", "breaks …"), the set ones left out. */
    public static function adrOpen(string $note): string
    {
        $open = array_filter(array_map('trim', preg_split('/\R+|;\s+/u', $note) ?: []), fn ($p) => $p !== '' && (preg_match('/\bsuggest a change to\b/i', $p) || preg_match(self::BREAKS, $p)));
        return $open ? implode('; ', $open) : $note;
    }

    /** A session's "design" move (queue.py design; GaugeTasks::fromGit): {"kind", "role", "verdict", "note", "ref"}. */
    public static function fromMove(PDO $pdo, int $id, array $d, string $who): string
    {
        return self::record($pdo, $id, (string) ($d['kind'] ?? ''), (string) ($d['role'] ?? ''), $who, (string) ($d['verdict'] ?? ''), (string) ($d['note'] ?? ''), (string) ($d['ref'] ?? ''));
    }

    /** For the ticket's page: [line, tone] per step, in order, and the one line that says what's next. */
    public static function lines(PDO $pdo, array $r): array
    {
        $s = self::state($pdo, $r); $L = [];
        if (!$s['page']) return ['steps' => [], 'next' => 'Changes no page: no design review.', 'state' => $s];
        // each step: [the role and where it stands, its tone, the mockup's files, what it checks · why it's named]
        $L[] = [self::ROLES[self::ADR][0] . ' · Planning check: ' . ($s['adr']['done'] ? 'recorded' : ($s['adr']['waiting'] !== '' ? 'waits for the ADR manager to answer (its Open question, under Sessions on it below)' : 'to come')), $s['adr']['done'] ? 'ok' : 'wait', '', 'Cites what is set before Design (R3a); no mockup until it is recorded'];
        $L[] = [self::ROLES[self::DESIGNER][0] . ': ' . ($s['mockup'] ? 'mockup recorded' : 'mockup to come'), $s['mockup'] ? 'ok' : 'wait', (string) ($s['mockup']['ref'] ?? ''), 'At 1280 and 390, in the brand\'s CSS and the site\'s components, from Done when'];
        foreach ($s['named'] as $slug => $why) { $v = $s['reviews'][$slug] ?? null;
            $L[] = [self::ROLES[$slug][0] . ($slug === self::ADR ? ' · mockup review (Design)' : '') . ': ' . (!$v ? 'review to come' : ($v['verdict'] === 'pass' ? 'passed' : 'asked for changes: ' . ($slug === self::ADR ? self::adrOpen((string) $v['note']) : (string) $v['note']))), !$v ? 'wait' : ($v['verdict'] === 'pass' ? 'ok' : 'held'), '', ($slug === self::ADR ? self::ADR_SHORT : 'Checks ' . self::ROLES[$slug][1]) . ' · named: ' . $why];
        }
        // what the site's approval still waits for once every role has passed (#200 move 171): the ADR check, then the tests
        $wait = '';
        if (!$s['approved'] && $s['mockup'] && $s['missing'] === ['design approval from the ' . self::ROLES[self::PM][0]]) {
            try { if (is_file(__DIR__ . '/AdrCheck.php')) { require_once __DIR__ . '/AdrCheck.php'; if (AdrCheck::waiting($pdo, (int) $r['id']) !== '') $wait = 'waits for the ADR manager\'s answer'; } } catch (Throwable $x) {}
            if ($wait === '' && !self::testsPassed($pdo, $r)) $wait = 'waits for its tests to pass (a "Tests: … passed" result)'; }
        $L[] = [self::ROLES[self::PM][0] . ': ' . ($s['approved'] ? 'approved' : ($wait !== '' ? 'approval ' . $wait : 'approval to come')), $s['approved'] ? 'ok' : 'wait', '', 'Approved by the site once every specialist has passed, the ADR check is answered and its tests pass; a high-risk area goes to its Tier 4 executive first'];
        return ['steps' => $L, 'next' => $s['missing'] ? 'Before Building: ' . $s['missing'][0] . '.' : 'Design approved: it may enter Building.', 'state' => $s];
    }
}
