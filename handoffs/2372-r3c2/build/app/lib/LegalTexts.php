<?php
// app/lib/LegalTexts.php — every legal text is a template (decisions/0142 §1): Platform Terms, Privacy Policy, Seller
// Agreement, the store policies' master clauses and the checkout line. They live with the content templates
// (ContentTemplates, the `legal` family: spec family = legal), edited in System Configuration → Content templates, where
// every save keeps a version. Publishing one gives it a version label (v2026.1), an effective date and, when the change
// matters, "needs acceptance"; a published version is the text people see from its date. Until one is published, the
// site keeps today's page (terms.php, privacy.php) and the built-in wording.
//
// Published for launch (Jason's ruling A on #1164, move 13858; his values on #113, move 13920; decisions/0142's note of
// 2026-12-16): the texts publish without waiting for an attorney, whose review is advised. LAUNCH, once, the way ADDED
// and REWORDED are applied: each text gets Jason's values (FILLS), then v2026.1 is published, in effect that day.
// Usage analytics' wording shows only while a service is set up (.env ANALYTICS_SRC, decisions/0077): written
// {analytics}…{/analytics} (or {analytics}…{else}…{/analytics}), and a section left empty isn't shown.
//
// Placeholders fill from identity, never by hand: Traversence's own from System Configuration → Settings (the LEGAL_*
// settings, with the interim details of decisions/0142 until they're set), a business's from its listing (and later its
// Business Identification, 0141 §3). Written {legal_name}, {address}, {email}, {state}, {county}, {platform}; a store's
// {business}, {days}, {rules}.
//
// A section's text is a small Markdown: paragraphs, "- " and "1. " lists, ### a sub-heading, **bold**, *italic*, `code`,
// [links](/page), | tables |, and {choices_card} (the Privacy Policy's live choices box).
declare(strict_types=1);

require_once __DIR__ . '/ContentTemplates.php';

final class LegalTexts
{
    /** doc => [name, its public page or '', who accepts it and when] */
    public const DOCS = [
        'terms' => ['Platform Terms', '/terms.php', 'Everyone: on signing up, and again when a published version needs it.'],
        'privacy' => ['Privacy Policy', '/privacy.php', 'Shown with the Terms.'],
        'seller' => ['Seller Agreement', '', 'A business, before its shop goes live, and again on a version that needs it.'],
        'store_policies' => ['Store policies master', '', 'Buyers, at checkout: each business\'s choices pick its clauses; the locked ones are in every store\'s policies.'],
        'checkout' => ['Checkout disclosures', '', 'Buyers: the line above Place order.'],
    ];

    /** Sections added to a first draft later: doc => [section key => the key it goes after]. */
    private const ADDED = ['seller' => ['warranties' => 'selling', 'indemnity' => 'customers', 'records' => 'pausing']];
    /** Sections reworded later: doc => [key => its first draft's text]; replaced only if still exactly that. */
    private const REWORDED = ['seller' => ['pausing' => 'If a shop breaks this agreement or the law, or repeats a problem after we\'ve told you, we may pause it. Pausing closes the shop only: your listing and map pin stay. We tell you why and how to reopen it.']];

    /** The launch publish (#113): its version label, the texts published as "needs acceptance" (the Seller Agreement:
     *  businesses accepted only its draft), and the phone for reporting an item, set once if Settings has none (on record
     *  in decisions/0019, 0090, 0101; Jason's value, #113 move 13920). */
    public const LAUNCH = ['label' => 'v2026.1', 'needs' => ['seller'], 'phone' => '(602) 708-3795'];

    /** Versions the code publishes once a change they describe is switched on, so the published words stay true (R0; #2372 R3c-2,
     *  the ADR manager's check 23365): label => doc, needs acceptance, the switch [file in app/lib, static method] that must say yes
     *  first, the sections reworded (key => sha1 of the published words they replace: replaced only if still exactly those) and the
     *  sections added (key => the key it goes after), each from legal-seed.php. Published only when the draft holds nobody's
     *  unpublished edits; otherwise held, once, as a ticket for the Content templates editor (0142 §1), who publishes it by hand.
     *  v2026.2, the Terms of purchase for the cart's one held order (#2372; the hold 20854, 20865, 20898, CTO 22321; release words
     *  CFO 22335; domains 20743, 20755, 22350, 0169 §1a; packs 0108's plans note, CFO 22353 (d), 0154 'Built: one cart'; renewals
     *  20895, 20768; a business's order 0154's note, 0166 §6a, 0055, CFO 22353 (a) (e), privacy 22359): needs acceptance, since
     *  payment moves from a charge at Pay to a hold (0142), published the day CartHold is switched on. */
    public const UPDATES = [
        'v2026.2' => ['doc' => 'terms', 'needs' => true, 'when' => ['CartHold.php', 'CartHold', 'on'],
            'reword' => ['buying' => 'b0929f5cf20463c1d593e97f40d714e015177ca8', 'plans' => '9a5aba02df6e2304819df0498723133db1a5a8f2'],
            'add' => ['cart' => 'buying']],
    ];

    /** Jason's values (#113, move 13920) for what the drafts left [in brackets]: doc => [[the draft's words, the value]].
     *  Applied to a text someone edited by exact words; the first drafts (legal-seed.php) already carry them. */
    public const FILLS = [
        'terms' => [
            ['at least [30] days before', 'at least 30 days before'],
            ['for [90] days after', 'for 90 days after'],
            ['[Sales tax on plans: confirm with counsel]', 'Sales tax is added to plans where the law requires it.'],
            [' [confirm with counsel]', ''],
        ],
        'privacy' => [
            ['**Usage analytics and videos from YouTube are off until you say yes.**', '**{analytics}Usage analytics and videos{else}Videos{/analytics} from YouTube are off until you say yes.**'],
            [' [how long server logs are kept].', ' Those records are kept for 30 days.'],
            ["\n- **Usage analytics, only if you allow it:** see below.", "{analytics}\n- **Usage analytics, only if you allow it:** see below.{/analytics}"],
            ['from counts and, if you allow it, from analytics.', 'from counts{analytics} and, if you allow it, from analytics{/analytics}.'],
            ["| [analytics service] | With Usage analytics on | Their cookies, to tell a returning visit from a new one. [name the cookies and how long] |\n", "{analytics}| {analytics_name} | With Usage analytics on | Their cookies, to tell a returning visit from a new one. |\n{/analytics}"],
            ['Amazon S3 (photos and files load from there)', 'Cloudflare R2 (photos and files load from there)'],
            ['If you allow it, [analytics service] measures', '{analytics}If you allow it, {analytics_name} measures'],
            [" [the service's own privacy policy link, and whether it shortens internet addresses]", '{/analytics}'],
            ['hosting ([hosting company]), file storage (Amazon Web Services: photos, documents and files you add are kept in Amazon S3, in the United States), email delivery ([email provider]), text-message codes ([SMS provider]), and, if you allow it, analytics ([analytics service]).',
             'hosting (Bluehost; background work runs on Railway), file storage (Cloudflare R2: photos, documents and files you add are kept there), email delivery (Bluehost for the site\'s own email; Amazon Web Services SES for personal and bulk email), text-message codes (Twilio){analytics}, and, if you allow it, analytics ({analytics_name}){/analytics}.'],
            ['- [server logs, backups]', '- Server records and backups: 30 days.'],
            ['within [30] days', 'within 30 days'],
            ['nothing to opt out of, and turning off Usage analytics stops analytics too.', 'nothing to opt out of{analytics}, and turning off Usage analytics stops analytics too{/analytics}.'],
            ['on your consent for analytics and videos', 'on your consent for {analytics}analytics and {/analytics}videos'],
            [' [EU/UK representative, if needed]', ''],
            ['(analytics, videos, or a tool you turned on)', '({analytics}analytics, {/analytics}videos, or a tool you turned on)'],
        ],
    ];

    /** Traversence's identity: setting => [placeholder, its default until set (decisions/0142 §1, interim)] */
    public const IDENTITY = [
        'LEGAL_NAME' => ['legal_name', 'Traversence.com'],
        'LEGAL_ADDRESS' => ['address', 'PO Box 3570, Saint Johns, AZ 85936'],
        'LEGAL_EMAIL' => ['email', 'support@traversence.com'],
        'LEGAL_STATE' => ['state', 'Arizona'],
        'LEGAL_COUNTY' => ['county', 'Apache County'],
    ];

    public static function slug(string $doc): string { return 'legal_' . $doc; }

    public static function isLegal(?array $t): bool { return $t !== null && ($t['spec']['family'] ?? '') === 'legal'; }

    /** Sets up any legal template not there yet, from the first drafts. Returns how many it made. */
    public static function seed(PDO $pdo): int
    {
        if (!ContentTemplates::ready($pdo)) return 0;
        $n = 0; $seed = null;
        // sections added to a first draft after it was set up (Jason, 2026-11-03: the Seller Agreement's shield clauses):
        // put into the template once, as a version of their own; one someone removed later isn't put back
        foreach (self::ADDED as $doc => $adds) {
            $t = ContentTemplates::get($pdo, self::slug($doc));
            if (!self::isLegal($t)) continue;
            $spec = $t['spec']; $done = (array) ($spec['added'] ?? []); $have = array_column((array) $spec['sections'], 'key'); $changed = [];
            $seed ??= require __DIR__ . '/legal-seed.php';
            $from = array_column((array) ($seed[$doc] ?? []), null, 'key');
            foreach ($adds as $key => $after) {
                if (in_array($key, $done, true)) continue;
                $done[] = $key;
                if (in_array($key, $have, true) || !isset($from[$key])) continue;
                $at = array_search($after, array_column($spec['sections'], 'key'), true);
                array_splice($spec['sections'], $at === false ? count($spec['sections']) : $at + 1, 0, [$from[$key]]);
                $changed[] = $from[$key]['title'];
            }
            foreach (self::REWORDED[$doc] ?? [] as $key => $oldBody) {   // a section's new wording, only where nobody has changed it
                if (in_array('reword:' . $key, $done, true)) continue;
                $done[] = 'reword:' . $key;
                foreach ($spec['sections'] as $i => $sec) if ($sec['key'] === $key && trim((string) $sec['body']) === $oldBody && isset($from[$key])) { $spec['sections'][$i] = $from[$key]; $changed[] = $from[$key]['title'] . ' (reworded)'; }
            }
            if ($done !== (array) ($spec['added'] ?? [])) { $spec['added'] = $done; ContentTemplates::save($pdo, (int) $t['id'], ['spec' => $spec], 0, $changed ? 'Added (decisions/0142): ' . implode(', ', $changed) . '. A draft until published.' : 'Noted the added sections.'); }
        }
        foreach (self::DOCS as $doc => [$name]) {
            if (ContentTemplates::get($pdo, self::slug($doc))) continue;
            $seed ??= require __DIR__ . '/legal-seed.php';
            ContentTemplates::create($pdo, self::slug($doc), $name, 'sections', ['family' => 'legal', 'doc' => $doc, 'sections' => self::clean((array) ($seed[$doc] ?? [])), 'published' => []], 0,
                'First draft (decisions/0142).', 'draft');
            $n++;
        }
        self::launch($pdo);
        return $n;
    }

    /** The launch publish (#113), once per text: Jason's values filled, then LAUNCH's label published, in effect today.
     *  A text nobody has edited takes the first draft as it is now (legal-seed.php, kept current); one a person edited
     *  keeps their words, with FILLS applied by exact words. A text still holding a [bracketed] gap isn't published (its
     *  gap is logged). One request at a time (a lock); a text already published under the label is only marked done.
     *  Returns the docs it published. */
    public static function launch(PDO $pdo): array
    {
        $label = self::LAUNCH['label']; $mark = 'launch:' . $label; $out = [];
        $todo = false;
        foreach (array_keys(self::DOCS) as $doc) { $t = ContentTemplates::get($pdo, self::slug($doc)); if (self::isLegal($t) && !in_array($mark, (array) ($t['spec']['added'] ?? []), true)) $todo = true; }
        if (!$todo) return [];
        $got = (int) $pdo->query("SELECT GET_LOCK('tv_legal_launch', 0)")->fetchColumn();
        if ($got !== 1) return [];
        try {
            $seed = require __DIR__ . '/legal-seed.php';
            foreach (array_keys(self::DOCS) as $doc) {
                $t = ContentTemplates::get($pdo, self::slug($doc));   // read again inside the lock
                if (!self::isLegal($t)) continue;
                $spec = $t['spec']; $done = (array) ($spec['added'] ?? []);
                if (in_array($mark, $done, true)) continue;
                $spec['added'] = array_merge($done, [$mark]);
                if (in_array($label, array_column((array) ($spec['published'] ?? []), 'label'), true)) { ContentTemplates::save($pdo, (int) $t['id'], ['spec' => $spec], 0, 'Noted: ' . $label . ' was published already.'); continue; }
                $st = $pdo->prepare('SELECT 1 FROM content_template_versions WHERE template_id = ? AND saved_by > 0 LIMIT 1'); $st->execute([(int) $t['id']]);
                $secs = self::fills($doc, $st->fetchColumn() ? (array) $spec['sections'] : self::clean((array) ($seed[$doc] ?? [])));
                if ($gaps = self::gaps($secs)) { error_log('legal launch: ' . $doc . ' not published, still open: ' . implode(', ', $gaps)); continue; }
                $spec['sections'] = $secs;
                ContentTemplates::save($pdo, (int) $t['id'], ['spec' => $spec], 0, 'Filled for publishing (Jason\'s values, #113; decisions/0142\'s note of 2026-12-16).');
                self::publish($pdo, (int) $t['id'], $label, date('Y-m-d'), in_array($doc, self::LAUNCH['needs'], true), 0);
                $out[] = $doc;
            }
            if ($out && trim((string) getenv('LEGAL_PHONE')) === '') {
                try { require_once __DIR__ . '/EnvSettings.php'; EnvSettings::set('LEGAL_PHONE', self::LAUNCH['phone']); } catch (Throwable $x) { error_log('legal launch: LEGAL_PHONE not set: ' . $x->getMessage()); }
            }
        } finally { $pdo->query("SELECT RELEASE_LOCK('tv_legal_launch')"); }
        return $out;
    }

    /** Whether one of UPDATES for this template is still to do (cheap: no switch is loaded once each is marked). */
    private static function updateDue(array $t): bool
    {
        $done = (array) ($t['spec']['added'] ?? []);
        foreach (self::UPDATES as $label => $u) if ($u['doc'] === ($t['spec']['doc'] ?? '') && !in_array('update:' . $label, $done, true)) return true;
        return false;
    }

    /** UPDATES for a doc whose switch is on: the reworded and added sections from legal-seed.php, then the version published
     *  (today, needs acceptance as listed), once, under a lock. Returns the labels it published. Held (marked, one ticket, nothing
     *  published) when a reworded section isn't the published words any more, or the draft differs from the published version
     *  elsewhere: a person's unpublished edits are never published for them. */
    public static function update(PDO $pdo, string $doc): array
    {
        $out = [];
        foreach (self::UPDATES as $label => $u) {
            if ($u['doc'] !== $doc) continue;
            [$file, $class, $method] = $u['when'];
            if (!class_exists($class) && is_file(__DIR__ . '/' . $file)) require_once __DIR__ . '/' . $file;
            if (!class_exists($class) || !$class::$method()) continue;
            $got = (int) $pdo->query("SELECT GET_LOCK('tv_legal_update', 0)")->fetchColumn();
            if ($got !== 1) continue;
            try {
                $t = ContentTemplates::get($pdo, self::slug($doc));   // read again inside the lock
                if (!self::isLegal($t)) continue;
                $spec = $t['spec']; $mark = 'update:' . $label;
                if (in_array($mark, (array) ($spec['added'] ?? []), true)) continue;
                $spec['added'] = array_merge((array) ($spec['added'] ?? []), [$mark]);
                if (in_array($label, array_column((array) ($spec['published'] ?? []), 'label'), true)) { ContentTemplates::save($pdo, (int) $t['id'], ['spec' => $spec], 0, 'Noted: ' . $label . ' was published already.'); continue; }
                $why = self::updateHeld($pdo, $doc, $t, $u);
                if ($why !== '') {   // the ticket first: if it can't be opened, nothing is marked and the next look tries again
                    require_once __DIR__ . '/SupportIntake.php';
                    SupportIntake::receive('system', ['id' => mb_substr('legal-update-' . $doc . '-' . $label, 0, 60), 'what' => mb_substr(self::DOCS[$doc][0] . ' ' . $label . ' is ready but held: publish it in Content templates', 0, 190),
                        'detail' => mb_substr($why . ' The new sections are in app/lib/legal-seed.php; publish with "needs acceptance" ' . ($u['needs'] ? 'on' : 'off') . ' (decisions/0142 §1).', 0, 600), 'component' => 'legal'], $pdo);
                    ContentTemplates::save($pdo, (int) $t['id'], ['spec' => $spec], 0, $label . ' held: ' . $why);
                    continue;
                }
                $seed = array_column(self::clean((array) ((require __DIR__ . '/legal-seed.php')[$doc] ?? [])), null, 'key');
                $was = json_encode(self::clean((array) $spec['sections']));
                foreach ($spec['sections'] as $i => $sec) if (isset($u['reword'][$sec['key']])) $spec['sections'][$i] = $seed[$sec['key']];
                foreach ($u['add'] as $key => $after) {
                    if (in_array($key, array_column($spec['sections'], 'key'), true)) continue;   // there already, in these words (updateHeld)
                    $at = array_search($after, array_column($spec['sections'], 'key'), true);
                    array_splice($spec['sections'], $at === false ? count($spec['sections']) : $at + 1, 0, [$seed[$key]]);
                }
                if (json_encode(self::clean((array) $spec['sections'])) === $was) { ContentTemplates::save($pdo, (int) $t['id'], ['spec' => $spec], 0, 'Noted: ' . $label . '\'s words are published already.'); continue; }   // a site first set up with them
                ContentTemplates::save($pdo, (int) $t['id'], ['spec' => $spec], 0, 'Updated for ' . $label . ': ' . implode(', ', array_map(fn ($k) => $seed[$k]['title'], array_merge(array_keys($u['reword']), array_keys($u['add'])))) . '.');
                self::publish($pdo, (int) $t['id'], $label, date('Y-m-d'), (bool) $u['needs'], 0);
                $out[] = $label;
            } finally { $pdo->query("SELECT RELEASE_LOCK('tv_legal_update')"); }
        }
        return $out;
    }

    /** Why an update can't publish by itself ('' when it can): a reworded section changed since, a section missing from the first
     *  drafts, or a draft that differs from the published version. */
    private static function updateHeld(PDO $pdo, string $doc, array $t, array $u): string
    {
        $seed = array_column(self::clean((array) ((require __DIR__ . '/legal-seed.php')[$doc] ?? [])), null, 'key');
        foreach (array_merge(array_keys($u['reword']), array_keys($u['add'])) as $k) if (!isset($seed[$k])) return 'the first drafts have no "' . $k . '" section.';
        $live = null;   // the last version published (publish() itself saves once more, so the draft's number is always higher)
        foreach ((array) ($t['spec']['published'] ?? []) as $p) if (!$live || (int) ($p['version'] ?? 0) > (int) $live['version']) $live = $p;
        if (!$live) return 'nothing is published yet.';
        $st = $pdo->prepare('SELECT spec FROM content_template_versions WHERE template_id = ? AND version = ?'); $st->execute([(int) $t['id'], (int) $live['version']]);
        $pub = (array) ((json_decode((string) $st->fetchColumn(), true) ?: [])['sections'] ?? []);
        if (json_encode(self::clean($pub)) !== json_encode(self::clean((array) $t['spec']['sections']))) return 'the draft has changes nobody has published yet.';
        $have = array_column((array) $t['spec']['sections'], null, 'key');
        foreach ($u['reword'] as $k => $sha) {
            $b = isset($have[$k]) ? trim((string) $have[$k]['body']) : null;
            if ($b === null || (sha1($b) !== $sha && $b !== $seed[$k]['body'])) return 'the "' . $k . '" section was changed since it was published, so its new words need a person.';
        }
        foreach ($u['add'] as $k => $after) if (isset($have[$k]) && trim((string) $have[$k]['body']) !== $seed[$k]['body']) return 'a different "' . $k . '" section is there already.';
        return '';
    }

    /** FILLS applied to sections, by exact words (a value already there is left as it is). */
    public static function fills(string $doc, array $secs): array
    {
        foreach ($secs as $i => $s) {
            $b = (string) ($s['body'] ?? '');
            foreach (self::FILLS[$doc] ?? [] as [$from, $to]) if ($to === '' || !str_contains($b, $to)) $b = str_replace($from, $to, $b);
            $secs[$i]['body'] = $b;
        }
        return $secs;
    }

    /** The [bracketed] gaps left in sections (a [link](…) isn't one). */
    public static function gaps(array $secs): array
    {
        preg_match_all('/\[(?!\{)[^\]\n]{2,}\](?!\()/', self::text($secs, []), $m);
        return array_values(array_unique($m[0]));
    }

    /** seed() at most once a request, where a legal text is shown before anyone has opened Content templates. */
    private static function seedOnce(PDO $pdo): void
    {
        static $done = false;
        if ($done) return;
        $done = true;
        try { self::seed($pdo); } catch (Throwable $x) { error_log('legal seed: ' . $x->getMessage()); }
    }

    /** The legal templates, in DOCS order: [doc => row]. */
    public static function all(PDO $pdo): array
    {
        $out = [];
        foreach (array_keys(self::DOCS) as $doc) if ($t = ContentTemplates::get($pdo, self::slug($doc))) $out[$doc] = $t;
        return $out;
    }

    /** Traversence's own placeholders. */
    public static function identity(): array
    {
        $v = ['platform' => 'Traversence'];
        foreach (self::IDENTITY as $k => [$ph, $dflt]) { $s = trim((string) getenv($k)); $v[$ph] = $s !== '' ? $s : $dflt; }
        $v['analytics_name'] = trim((string) getenv('ANALYTICS_NAME')) ?: 'our analytics service';
        return $v;
    }

    /** Sections as kept: [key, title, body, locked]. */
    public static function clean(array $secs): array
    {
        $out = []; $seen = [];
        foreach ($secs as $s) {
            $title = mb_substr(trim((string) ($s['title'] ?? '')), 0, 160);
            $body = mb_substr(str_replace("\r", '', trim((string) ($s['body'] ?? ''))), 0, 20000);
            if ($title === '' && $body === '') continue;
            $key = trim((string) preg_replace('/[^a-z0-9_]+/', '-', strtolower((string) ($s['key'] ?? '') !== '' ? (string) $s['key'] : $title)), '-') ?: 's';
            $k = $key; $i = 2; while (isset($seen[$k])) $k = $key . '-' . $i++;
            $seen[$k] = true;
            $out[] = ['key' => $k, 'title' => $title, 'body' => $body] + (!empty($s['locked']) ? ['locked' => true] : []);
        }
        return $out;
    }

    // ---- publishing -----------------------------------------------------------------------------------------------------

    /**
     * Publishes the template as it's saved now: its version gets a label, an effective date and whether people must
     * accept it again. Kept as a new version of its own (the record of publishing), so the text published never moves.
     */
    public static function publish(PDO $pdo, int $id, string $label, string $effective, bool $needs, int $uid): string
    {
        $t = ContentTemplates::get($pdo, $id);
        if (!self::isLegal($t)) throw new InvalidArgumentException('That isn\'t a legal text.');
        $label = trim($label);
        if (!preg_match('/^v\d{4}\.\d{1,3}$/', $label)) throw new InvalidArgumentException('Write the version like v2026.1.');
        foreach ((array) ($t['spec']['published'] ?? []) as $p) if (($p['label'] ?? '') === $label) throw new InvalidArgumentException($label . ' is published already: use the next number.');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $effective) || strtotime($effective) === false) throw new InvalidArgumentException('Choose the date it takes effect.');
        if ($effective < date('Y-m-d')) throw new InvalidArgumentException('It can take effect today or later, not before.');
        if (!$t['spec']['sections']) throw new InvalidArgumentException('There\'s nothing in it to publish.');
        $spec = $t['spec'];
        $spec['published'][] = ['version' => (int) $t['version'], 'label' => $label, 'effective' => $effective, 'needs' => $needs, 'at' => date('Y-m-d H:i:s'), 'by' => $uid];
        ContentTemplates::save($pdo, $id, ['spec' => $spec, 'status' => 'active'], $uid, 'Published ' . $label . ', in effect ' . $effective . ($needs ? ', needs acceptance' : '') . '.');
        return $label;
    }

    /** The published version in effect today for a doc: [label, effective, needs, version, sections] or null (none yet). */
    public static function live(PDO $pdo, string $doc): ?array
    {
        $t = ContentTemplates::get($pdo, self::slug($doc));
        if (!self::isLegal($t) || !in_array('launch:' . self::LAUNCH['label'], (array) ($t['spec']['added'] ?? []), true)) { self::seedOnce($pdo); $t = ContentTemplates::get($pdo, self::slug($doc)); }   // the launch publish (#113), once
        if (!self::isLegal($t)) return null;
        if (self::updateDue($t)) {
            try { if (self::update($pdo, $doc)) $t = ContentTemplates::get($pdo, self::slug($doc)); }
            catch (Throwable $x) {   // the page keeps the version in effect; a ticket says why, and the next look tries again
                error_log('legal update: ' . $x->getMessage());
                try {
                    require_once __DIR__ . '/SupportIntake.php';
                    SupportIntake::receive('system', ['id' => mb_substr('legal-update-failed-' . $doc, 0, 60), 'what' => mb_substr(self::DOCS[$doc][0] . ': a new version could not publish: ' . $x->getMessage(), 0, 190),
                        'detail' => 'LegalTexts::update failed; the page shows the version in effect and tries again on the next look. The CTO\'s area: fix the cause; the editor can publish it by hand in Content templates (decisions/0142 §1).', 'component' => 'legal'], $pdo);
                } catch (Throwable $y) { /* no ticket door either: the next look tries again, and the page is unaffected */ }
            }
        }
        $now = null; $today = date('Y-m-d');
        foreach ((array) ($t['spec']['published'] ?? []) as $p) if (($p['effective'] ?? '9') <= $today && (!$now || $p['effective'] >= $now['effective'])) $now = $p;
        if (!$now) return null;
        $st = $pdo->prepare('SELECT spec FROM content_template_versions WHERE template_id = ? AND version = ?'); $st->execute([(int) $t['id'], (int) $now['version']]);
        $spec = json_decode((string) $st->fetchColumn(), true) ?: [];
        return $now + ['sections' => (array) ($spec['sections'] ?? []), 'template_id' => (int) $t['id']];
    }

    /** One clause's wording by key: the published version's, else the first draft's (store policies, the checkout line). */
    public static function clause(PDO $pdo, string $doc, string $key): array
    {
        $all = self::clauses($pdo, $doc);
        return ($all['by'][$key] ?? ['key' => $key, 'title' => '', 'body' => '']) + ['version' => $all['label']];
    }

    /** All of a doc's clauses: ['label' => its version, 'by' => key => section]. */
    public static function clauses(PDO $pdo, string $doc): array
    {
        static $cache = [];
        if (!isset($cache[$doc])) {
            $l = null; try { $l = self::live($pdo, $doc); } catch (Throwable $x) { error_log('legal clause: ' . $x->getMessage()); }
            $secs = $l ? $l['sections'] : (array) ((require __DIR__ . '/legal-seed.php')[$doc] ?? []);
            $cache[$doc] = ['label' => $l['label'] ?? 'draft', 'by' => array_column(self::clean($secs), null, 'key')];
        }
        return $cache[$doc];
    }

    /** What someone accepting a doc is shown now: [version label, the exact text]. Unpublished: today's page, as 'site'
     *  (or, for a text with no page, its saved draft, as 'draft'). */
    public static function current(PDO $pdo, string $doc): array
    {
        $l = null; try { $l = self::live($pdo, $doc); } catch (Throwable $x) { error_log('legal current: ' . $x->getMessage()); }
        if ($l) return [$l['label'], self::text($l['sections'], self::identity())];
        $page = self::DOCS[$doc][1] ?? '';
        if ($page === '') {   // no page of its own (the Seller Agreement): the template's text as saved, else the first draft, as 'draft'
            self::seedOnce($pdo);
            $t = null; try { $t = ContentTemplates::get($pdo, self::slug($doc)); } catch (Throwable) {}
            $secs = self::isLegal($t) ? (array) $t['spec']['sections'] : (array) ((require __DIR__ . '/legal-seed.php')[$doc] ?? []);
            return ['draft', self::text($secs, self::identity())];
        }
        $file = $page !== '' ? dirname(__DIR__, 2) . '/website' . $page : '';
        return ['site', $file !== '' && is_file($file) ? (string) file_get_contents($file) : $doc];
    }

    // ---- filling and showing -------------------------------------------------------------------------------------------

    public static function fill(string $s, array $vars): string
    {
        $on = trim((string) getenv('ANALYTICS_SRC')) !== '';   // Usage analytics' wording only while a service is set up (decisions/0077)
        $s = (string) preg_replace_callback('/\{analytics\}(.*?)(?:\{else\}(.*?))?\{\/analytics\}/s', fn ($m) => $on ? $m[1] : ($m[2] ?? ''), $s);
        $map = [];
        foreach ($vars as $k => $v) $map['{' . $k . '}'] = (string) $v;
        return strtr($s, $map);
    }

    /** Plain text of sections, filled: what a fingerprint is taken of. */
    public static function text(array $secs, array $vars): string
    {
        $out = '';
        foreach ($secs as $s) { $b = self::fill((string) ($s['body'] ?? ''), $vars); if (trim($b) === '') continue; $out .= self::fill((string) ($s['title'] ?? ''), $vars) . "\n" . $b . "\n\n"; }
        return trim($out);
    }

    /** Sections as the page shows them: a heading each (its key the anchor) and its text. $opt: choices (the live box's HTML). */
    public static function html(array $secs, array $vars, array $opt = []): string
    {
        $h = '';
        foreach ($secs as $s) {
            if (trim(self::fill((string) ($s['body'] ?? ''), $vars)) === '') continue;   // a section with nothing to show (analytics, while none is set up)
            $h .= '<h2 class="lg-h" id="' . htmlspecialchars((string) $s['key'], ENT_QUOTES) . '">' . htmlspecialchars(self::fill((string) $s['title'], $vars), ENT_QUOTES) . '</h2>'
                . self::md(self::fill((string) $s['body'], $vars), $opt);
        }
        return $h;
    }

    /** The small Markdown, escaped first. */
    public static function md(string $s, array $opt = []): string
    {
        $e = fn (string $x) => htmlspecialchars($x, ENT_QUOTES);
        $inline = function (string $x) use ($e): string {
            $x = $e($x);
            $x = (string) preg_replace_callback('/\[([^\]]+)\]\(([^)\s]+)\)/', function ($m) {
                $u = html_entity_decode($m[2], ENT_QUOTES);
                $ok = preg_match('#^(/(?!/)|https://|mailto:)#', $u) === 1;
                return $ok ? '<a class="underline" href="' . htmlspecialchars($u, ENT_QUOTES) . '"' . (str_starts_with($u, 'https://') ? ' target="_blank" rel="noopener"' : '') . '>' . $m[1] . '</a>' : $m[1];
            }, $x);
            $x = (string) preg_replace('/\*\*(.+?)\*\*/', '<b>$1</b>', $x);
            $x = (string) preg_replace('/(?<![\w*])\*(?!\s)(.+?)(?<!\s)\*(?![\w*])/', '<i>$1</i>', $x);
            return (string) preg_replace('/`([^`]+)`/', '<code>$1</code>', $x);
        };
        $h = '';
        foreach (preg_split('/\n\s*\n/', trim($s)) ?: [] as $b) {
            $b = trim($b);
            if ($b === '') continue;
            if ($b === '{choices_card}') { $h .= $opt['choices'] ?? ''; continue; }
            $lines = explode("\n", $b);
            if (str_starts_with($b, '### ')) { $h .= '<h3 class="lg-h3">' . $inline(substr($lines[0], 4)) . '</h3>'; $lines = array_slice($lines, 1); if (!$lines) continue; $b = implode("\n", $lines); }
            if (preg_match('/^\|.*\|$/', $lines[0])) {
                $rows = array_values(array_filter($lines, fn ($l) => !preg_match('/^\|[\s|:-]+\|$/', trim($l))));
                $h .= '<div class="lg-tw"><table class="lg-t">';
                foreach ($rows as $i => $r) {
                    $cells = array_map('trim', explode('|', trim(trim($r), '|')));
                    $tag = $i === 0 ? 'th' : 'td';
                    $h .= ($i === 0 ? '<thead>' : ($i === 1 ? '<tbody>' : '')) . '<tr>' . implode('', array_map(fn ($c) => "<$tag>" . $inline($c) . "</$tag>", $cells)) . '</tr>' . ($i === 0 ? '</thead>' : '');
                }
                $h .= (count($rows) > 1 ? '</tbody>' : '') . '</table></div>';
            } elseif (preg_match('/^(- |1\. )/', $lines[0])) {
                $ol = str_starts_with($lines[0], '1. ');
                $h .= $ol ? '<ol>' : '<ul>';
                foreach ($lines as $l) if (preg_match('/^(?:- |\d+\. )(.*)$/', $l, $m)) $h .= '<li>' . $inline($m[1]) . '</li>'; elseif (trim($l) !== '') $h .= '<li>' . $inline(trim($l)) . '</li>';
                $h .= $ol ? '</ol>' : '</ul>';
            } else $h .= '<p>' . $inline(implode(' ', array_map('trim', $lines))) . '</p>';
        }
        return $h;
    }

    /** A doc as shown to someone accepting it now (the Seller Agreement in E-commerce setup): its sections, filled. */
    public static function shown(PDO $pdo, string $doc): string
    {
        $l = null; try { $l = self::live($pdo, $doc); } catch (Throwable) {}
        if ($l) return self::html($l['sections'], self::identity());
        self::seedOnce($pdo);
        $t = null; try { $t = ContentTemplates::get($pdo, self::slug($doc)); } catch (Throwable) {}
        return self::html(self::isLegal($t) ? (array) $t['spec']['sections'] : (array) ((require __DIR__ . '/legal-seed.php')[$doc] ?? []), self::identity());
    }

    /** The public page for a published Terms or Privacy Policy: its version and date, then the sections. */
    public static function page(array $live, string $title, array $opt = []): string
    {
        return '<h1 class="font-serif font-bold text-3xl">' . htmlspecialchars($title, ENT_QUOTES) . '</h1>'
            . '<p class="text-sm text-[#8A7355]">Version ' . htmlspecialchars((string) $live['label'], ENT_QUOTES) . ' · in effect ' . date('F j, Y', strtotime((string) $live['effective'])) . '</p>'
            . self::html($live['sections'], self::identity(), $opt);
    }

    public static function css(): string
    {
        return '<style>.lg-h{font-family:var(--tv-font-head,ui-serif,Georgia,serif);font-weight:700;font-size:1.125rem;color:#3E2B1F;margin:1.5rem 0 .25rem}.lg-h3{font-weight:600;margin:.8rem 0 .2rem}'
            . '.lg-tw{overflow-x:auto;margin:.4rem 0 .8rem}.lg-t{width:100%;border-collapse:collapse;font-size:.88rem}.lg-t th,.lg-t td{border-bottom:1px solid #EADFC4;padding:.35rem .45rem;text-align:left;vertical-align:top}'
            . '.pv ol{margin:.3rem 0 .6rem 1.2rem;list-style:decimal}</style>';
    }
}
