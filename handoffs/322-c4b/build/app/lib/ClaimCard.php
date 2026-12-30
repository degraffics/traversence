<?php
// app/lib/ClaimCard.php: the business card photo on the claim page (#322 C4; Jason's spec "Snap a Photo of Your Business
// Card", handoffs/claim-onboarding-spec.md; his ruling of 2026-12-30 ~18:55 UTC, move 837: on both paths, Add and claiming
// a listing, because it is data capture and a validity check).
//
// The photo comes through the one uploader (decisions/0127: js/tv-upload.js → /api/upload.php → target claim_card). It is
// kept as a 1600 px JPEG with no camera metadata (CardScan::jpeg), outside the web root in the claims folder
// (Store::claimsRoot, decisions/0070), and never shown publicly. Until the email code is entered nothing is saved to a
// listing: the photo waits in cards/pending/ for this browser's session only, and expires 75 minutes after it was taken if
// the claim isn't finished (Jason's direction, relayed 2026-12-30 ~20:22 UTC: tied to the visitor's claim session, not to
// another upload or a daily clean): past it the code refuses it (pending), and the hourly job claim_cards_tick deletes it;
// Remove photo, the claim being made, and the claim being decided delete it at once. Photos are limited per network (10 an hour,
// 30 a day) and the waiting ones have a ceiling (the CTO's move 910). Once the code makes the claim, the photo moves beside the claim's
// documents and only its protected path goes into MySQL (listing_claims.details.card). Like a claim's document, it is
// deleted the moment the claim is decided (Jason, 2026-10-09, Claims::purgeDocuments).
//
// Reading the card into fields is the AI feature 'claim_card' (System Configuration → AI use): built as one switch (the
// session manager's direction, 2026-12-30 ~19:55 UTC, move 886's answer), wired to CardScan's Claude Haiku route (private
// input, never Gemini: decisions/0164 §0.8), with its runs a day and every call counted in the AI cap (AiClient::allow,
// AiClient::record). On by Jason's ruling (Tier 5, 2026-12-30, support #322 move 1012: "turn on card reading"; C4b). Held by
// the cap, the API balance's floor or the day's runs, or switched off, the photo is still kept and the page asks for the
// details to be typed in (R26: never a dead end); only a read that really failed (the call itself) opens a ticket.
declare(strict_types=1);

require_once __DIR__ . '/Store.php';
require_once __DIR__ . '/Claims.php';

final class ClaimCard
{
    public const FEATURE = 'claim_card';
    public const KEY = 'tv_claim_card';
    /** A waiting photo's life: the claim page keeps what was typed for an hour (claim.php's tv_claim_gate), and the email code
     *  lasts 15 minutes more (ClaimGuest::TTL); past it the photo is expired (refused, then deleted). 75 minutes. */
    public const TTL = 3600 + 900;
    public const MAX_BYTES = 10 * 1024 * 1024;
    /** Photos from one network (AuthThrottle::ip), the CTO's move 910: 10 an hour, 30 a day. The uploader asks the target's
     *  check twice (start and finish), so each photo counts twice: the stored limits are double. */
    public const PER_HOUR = 10;
    public const PER_DAY = 30;
    /** The most photos waiting at once (cards/pending): past it new photos are refused, and one ticket opens (CTO, move 910). */
    public const PENDING_MAX = 500;
    public const PENDING_MAX_BYTES = 250 * 1024 * 1024;
    /** What a visitor is told when a limit is reached (R26: the way forward). */
    public const BUSY = 'We can\'t take more card photos from here just now. Type your details in instead: the photo is optional, and our team can check your claim without it.';
    /** What a card is read into (the spec's fields), and the claim page's words for each. */
    public const FIELDS = ['name' => 'Business name', 'person' => 'Name on the card', 'phone' => 'Phone', 'email' => 'Email', 'street' => 'Street', 'town' => 'Town', 'state' => 'State', 'website' => 'Website'];
    /** The check's results, as staff see them on the claim's record. */
    public const RESULTS = ['match' => 'Matches the listing', 'differs' => 'Differs from the listing: a quick check', 'photo' => 'Photo only: compare it with the listing'];

    /** Whether cards are read now: the feature switched on, and a Claude key (the route) there. */
    public static function reading(PDO $pdo): bool
    {
        try {
            require_once __DIR__ . '/AiClient.php';
            return AiClient::feature($pdo, self::FEATURE)['enabled'] && AiClient::providerFor(self::FEATURE) !== '';
        } catch (Throwable) { return false; }
    }

    private static function root(): string { return Store::claimsRoot(); }

    /** A folder under the claims root, private to the site's own account (as Claims::lockedDir). */
    private static function dir(string $sub): string
    {
        $root = self::root();
        $old = umask(0077);
        try {
            if (!is_dir($root) && !@mkdir($root, 0700, true) && !is_dir($root)) throw new RuntimeException('The card couldn\'t be stored (storage folder).');
            if (!is_file("$root/.htaccess")) @file_put_contents("$root/.htaccess", "# Claim documents: never served (decisions/0070).\nRequire all denied\nOptions -Indexes\n");
            $dir = "$root/$sub";
            if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) throw new RuntimeException('The card couldn\'t be stored (storage folder).');
            return $dir;
        } finally { umask($old); }
    }

    /** A stored path as kept: cards/pending/<24 hex>.jpg or cards/YYYY/MM/<24 hex>.jpg. Anything else is refused. */
    public static function okPath(string $rel): bool { return (bool) preg_match('#^cards/(pending|\d{4}/\d{2})/[a-f0-9]{24}\.jpg$#', $rel); }

    /** The upload's check: this page's own form token (signed in or not), and a browser that keeps its session. */
    public static function canSend(int $entity, string $mode, ?PDO $pdo = null): void
    {
        if (!hash_equals((string) ($_SESSION['csrf_token'] ?? ''), (string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''))) throw new InvalidArgumentException('This page had expired. Reload it and try again: what you typed is kept.');
        if (session_status() !== PHP_SESSION_ACTIVE) throw new InvalidArgumentException('Your browser didn\'t keep our cookie, so the photo can\'t be kept. Allow cookies for this site, or type your details in instead.');
        if (!in_array($mode, ['add', 'claim'], true)) throw new InvalidArgumentException('A card photo goes with adding or claiming a business.');
        if ($mode === 'claim' && $entity < 1) throw new InvalidArgumentException('Pick the listing first.');
        if ($pdo) { self::throttle($pdo); self::room($pdo); }
    }

    /** Per network: 10 photos an hour, 30 a day (each counted at the upload's start and finish). Over: the BUSY words. */
    public static function throttle(PDO $pdo): void
    {
        require_once __DIR__ . '/AuthThrottle.php';
        $ip = AuthThrottle::ip();
        try {
            AuthThrottle::allow($pdo, 'claim_card_hour', $ip, 2 * self::PER_HOUR, 3600);
            AuthThrottle::allow($pdo, 'claim_card_day', $ip, 2 * self::PER_DAY, 86400);
        } catch (AuthThrottled $x) { throw new InvalidArgumentException(self::BUSY); }
    }

    /** Room for another waiting photo: under PENDING_MAX files and PENDING_MAX_BYTES. Full: refused, and one ticket (deduped by its id). */
    public static function room(PDO $pdo): void
    {
        self::sweep();
        $files = glob(self::root() . '/cards/pending/*.jpg') ?: [];
        $bytes = 0; foreach ($files as $f) $bytes += (int) @filesize($f);
        if (count($files) < self::PENDING_MAX && $bytes < self::PENDING_MAX_BYTES) return;
        try { require_once __DIR__ . '/SupportIntake.php'; SupportIntake::receive('system', ['id' => 'claim-card-pending-full', 'what' => 'Card photos waiting on the claim page reached their ceiling (' . count($files) . ' files, ' . (int) round($bytes / 1048576) . ' MB): new photos are refused',
            'detail' => 'Visitors are told to type their details in instead (ClaimCard::room). Resolves when the waiting photos fall under ' . self::PENDING_MAX . ' files and ' . (self::PENDING_MAX_BYTES / 1048576) . ' MB: claim_cards_tick deletes expired ones hourly; check for a flood from one source. Owner the CTO, within a day.', 'component' => 'claim'], $pdo); } catch (Throwable) {}   // the ticket couldn't open: the refusal below still stands
        throw new InvalidArgumentException(self::BUSY);
    }

    /**
     * The photo as it arrived: kept for this session (replacing an earlier one), read when reading is on, and, on a
     * claim, checked against the listing. Returns what the page shows: ['state' => read|off|failed, 'fields', 'why',
     * 'check' => ['result', 'same', 'differs']].
     */
    public static function photo(PDO $pdo, string $file, string $mime, int $entity, string $mode): array
    {
        self::sweep();
        require_once __DIR__ . '/CardScan.php';
        $bytes = CardScan::jpeg($file, $mime);
        $rel = 'cards/pending/' . bin2hex(random_bytes(12)) . '.jpg';
        $abs = self::dir('cards/pending') . '/' . basename($rel);
        if (@file_put_contents($abs, $bytes) === false) throw new RuntimeException('The card couldn\'t be stored (storage folder).');
        @chmod($abs, 0600);
        self::forget();   // Take it again: the earlier photo goes
        $r = self::read($pdo, $bytes);
        $check = $mode === 'claim' && $entity > 0 ? self::check($r['fields'], Claims::listing($pdo, $entity) ?? [], []) : null;
        $_SESSION[self::KEY] = ['path' => $rel, 'at' => time(), 'expires' => time() + self::TTL, 'entity' => $mode === 'claim' ? $entity : 0, 'mode' => $mode, 'state' => $r['state'], 'fields' => $r['fields']];
        return $r + ['check' => $check];
    }

    /**
     * Reads the card when the feature may run (AiClient::allow: switched on, the cap, the API balance's floor, runs a day), and
     * counts the call. ['state' => 'read'|'off'|'failed', 'fields' => [...], 'why' => words for the page, 'held' => true when
     * reading waits on a limit (nothing failed: no ticket)]. A call that fails opens one ticket (claim-card-read, deduped:
     * FAILURE-IS-A-TICKET); a card that shows no details is the visitor's photo, not a failure. Never throws.
     */
    public static function read(PDO $pdo, string $jpeg): array
    {
        $none = array_fill_keys(array_keys(self::FIELDS), '');
        if (!self::reading($pdo)) return ['state' => 'off', 'fields' => $none, 'why' => ''];
        require_once __DIR__ . '/AiClient.php';
        [$ok, $why] = AiClient::allow($pdo, self::FEATURE);
        if (!$ok) return ['state' => 'failed', 'fields' => $none, 'why' => 'We can\'t read cards just now.', 'held' => true];   // the cap, the floor or the day's runs: the reason stays with our team (AI use), no ticket
        $props = []; foreach (array_keys(self::FIELDS) as $k) $props[$k] = ['type' => 'string'];
        $schema = ['type' => 'object', 'properties' => $props, 'required' => array_keys(self::FIELDS), 'additionalProperties' => false];
        $ask = 'This photo is a business card. Read it into the fields. name: the business\'s name as printed. person: the person\'s name. '
            . 'phone: the main business number, as digits with dashes, like 928-555-0142. email, website: as printed. street, town, state (two-letter): the business\'s address. '
            . 'Leave a field empty when the card doesn\'t show it; never guess. If it isn\'t a business card, leave every field empty.';
        $model = (string) (AiClient::feature($pdo, self::FEATURE)['model'] ?? '') ?: 'claude-haiku-5-5';
        try {
            $r = AiClient::claudeRead([['image/jpeg', $jpeg]], $ask, $schema, $model);
        } catch (Throwable $x) {
            AiClient::record($pdo, self::FEATURE, 0, 'failed', ['model' => $model, 'error' => $x->getMessage()]);
            try { require_once __DIR__ . '/SupportIntake.php'; SupportIntake::receive('system', ['id' => 'claim-card-read', 'what' => 'A business card couldn\'t be read on the claim page: ' . mb_substr($x->getMessage(), 0, 200),
                'detail' => 'The visitor was told to type their details in; the photo is still kept for the claim (ClaimCard::read, AI use → claim_card, model ' . $model . '). Check the Claude key and the call on AI use; it resolves when cards read again. Owner the CTO, within a day.', 'component' => 'claim'], $pdo); } catch (Throwable) {}   // the ticket couldn't open: the visitor's fallback stands
            return ['state' => 'failed', 'fields' => $none, 'why' => 'We couldn\'t read that card.'];
        }
        AiClient::record($pdo, self::FEATURE, 0, 'done', $r);   // counted in the month's AI cap and the feature's runs a day
        $f = array_map(fn ($v) => mb_substr(trim((string) $v), 0, 200), array_intersect_key((array) ($r['data'] ?? []), self::FIELDS)) + $none;
        $f['state'] = strtoupper(substr(preg_replace('/[^A-Za-z]/', '', $f['state']) ?? '', 0, 2));
        if ($f['email'] !== '' && !filter_var($f['email'], FILTER_VALIDATE_EMAIL)) $f['email'] = '';
        $any = array_filter($f, fn ($v) => $v !== '');
        return $any ? ['state' => 'read', 'fields' => $f, 'why' => ''] : ['state' => 'failed', 'fields' => $none, 'why' => 'We couldn\'t find a business\'s details on that photo.'];
    }

    /**
     * The card against the listing and what was entered: a match is a verification signal beside the email code, a
     * difference is noted for our team's quick check, never a block (move 837). Pure.
     * $fields: what the card says ('' where unread); $listing: Claims::listing's name, phone, address, city; $entered: phone, email.
     */
    public static function check(array $fields, array $listing, array $entered): array
    {
        require_once __DIR__ . '/ClaimFind.php';
        $read = array_filter(array_intersect_key($fields, self::FIELDS), fn ($v) => trim((string) $v) !== '');
        if (!$read || !$listing) return ['result' => 'photo', 'same' => [], 'differs' => []];
        $same = []; $differs = [];
        $cmp = function (string $label, string $card, string $ours, callable $norm, ?callable $eq = null) use (&$same, &$differs): void {
            if (trim($card) === '' || trim($ours) === '') return;
            $a = $norm($card); $b = $norm($ours);
            if ($a === '' || $b === '') return;
            if ($eq ? $eq($a, $b) : $a === $b) $same[] = $label; else $differs[] = $label;
        };
        $cmp('name', (string) ($fields['name'] ?? ''), (string) ($listing['name'] ?? ''), [ClaimFind::class, 'normalize'], fn ($a, $b) => ClaimFind::match($a, $b) !== '');
        $phones = array_filter([Claims::phone10((string) ($listing['phone'] ?? '')), Claims::phone10((string) ($entered['phone'] ?? ''))]);
        if (($p = Claims::phone10((string) ($fields['phone'] ?? ''))) !== '' && $phones) { if (in_array($p, $phones, true)) $same[] = 'phone'; else $differs[] = 'phone'; }
        $cmp('street', (string) ($fields['street'] ?? ''), (string) ($listing['address'] ?? ''), [self::class, 'street']);
        $cmp('town', (string) ($fields['town'] ?? ''), (string) ($listing['city'] ?? ''), [ClaimFind::class, 'townKey']);
        $cmp('email', (string) ($fields['email'] ?? ''), (string) ($entered['email'] ?? ''), fn ($s) => mb_strtolower(trim($s)));
        $result = in_array('name', $same, true) && array_intersect(['phone', 'street'], $same) && !array_intersect(['name', 'phone'], $differs) ? 'match' : ($differs ? 'differs' : 'photo');
        return ['result' => $result, 'same' => array_values(array_unique($same)), 'differs' => array_values(array_unique($differs))];
    }

    /** A street as compared: "123 N. Main St." and "123 North Main Street" are one. Pure. */
    public static function street(string $s): string
    {
        $s = mb_strtolower(trim($s));
        $s = preg_replace('/[^\p{L}\p{N} ]+/u', ' ', $s) ?? '';
        $w = ['street' => 'st', 'avenue' => 'ave', 'av' => 'ave', 'road' => 'rd', 'drive' => 'dr', 'boulevard' => 'blvd', 'lane' => 'ln', 'highway' => 'hwy', 'court' => 'ct', 'place' => 'pl', 'suite' => 'ste',
            'north' => 'n', 'south' => 's', 'east' => 'e', 'west' => 'w'];
        $out = [];
        foreach (preg_split('/\s+/', trim($s)) ?: [] as $t) if ($t !== '') $out[] = $w[$t] ?? $t;
        return implode(' ', $out);
    }

    /** The photo waiting in this session (or null). */
    public static function pending(): ?array
    {
        $p = $_SESSION[self::KEY] ?? null;
        if (!is_array($p) || !self::okPath((string) ($p['path'] ?? ''))) return null;
        $exp = (int) ($p['expires'] ?? ((int) ($p['at'] ?? 0) + self::TTL));
        if (time() >= $exp) { self::forget(); return null; }   // expired: gone to the code at once, and its file with it
        return is_file(self::root() . '/' . $p['path']) ? $p : null;
    }

    /** Remove photo: the waiting one is deleted, nothing kept. */
    public static function forget(): void
    {
        $p = $_SESSION[self::KEY] ?? null;
        if (is_array($p) && self::okPath((string) ($p['path'] ?? ''))) @unlink(self::root() . '/' . $p['path']);
        unset($_SESSION[self::KEY]);
    }

    /** Waiting photos past their expiry (TTL from when they were stored: a claim never finished) are deleted. Returns how many. */
    public static function sweep(): int
    {
        $n = 0;
        foreach (glob(self::root() . '/cards/pending/*.jpg') ?: [] as $f) if (@filemtime($f) <= time() - self::TTL && @unlink($f)) $n++;
        return $n;
    }

    /**
     * The code made the claim (claimed, added or held): the waiting photo joins it. Only its protected path, the read
     * fields and the check go into listing_claims.details.card. $mode: 'add' (the listing just made) or 'claim' (it must
     * be the listing the photo was sent for). Never throws: a failure opens a ticket (FAILURE-IS-A-TICKET), the claim stands.
     */
    public static function attach(PDO $pdo, ?array $claim, string $mode, array $entered = []): bool
    {
        $p = self::pending();
        if (!$p || !$claim || empty($claim['id'])) return false;
        $e = (int) ($claim['entity_id'] ?? 0);
        if ($p['mode'] !== $mode || ($mode === 'claim' && (int) $p['entity'] !== $e)) { self::forget(); return false; }   // a claim was made, not the one it was for: deleted at once
        try {
            $rel = 'cards/' . date('Y/m') . '/' . basename((string) $p['path']);
            $to = self::dir('cards/' . date('Y/m')) . '/' . basename($rel);
            if (!@rename(self::root() . '/' . $p['path'], $to)) throw new RuntimeException('The card photo couldn\'t be moved to its claim.');
            @chmod($to, 0600);
            Store::keep($to);   // to S3, private (decisions/0123)
            $c = Claims::get($pdo, (int) $claim['id']) ?? $claim;
            $d = Claims::detailsOf($c);
            if (!empty($d['card']['path']) && self::okPath((string) $d['card']['path']) && $d['card']['path'] !== $rel) Store::remove(self::root() . '/' . $d['card']['path']);
            $u = !empty($c['user_id']) ? $pdo->query('SELECT email FROM users WHERE id = ' . (int) $c['user_id'])->fetchColumn() : '';
            $check = self::check((array) $p['fields'], Claims::listing($pdo, $e) ?? [], $entered + ['email' => (string) $u]);
            $d['card'] = ['path' => $rel, 'at' => gmdate('c', (int) $p['at']), 'read' => (string) $p['state'], 'fields' => array_filter((array) $p['fields'], fn ($v) => $v !== ''), 'check' => $check];
            $pdo->prepare('UPDATE listing_claims SET details = ? WHERE id = ?')->execute([json_encode($d, JSON_UNESCAPED_UNICODE), (int) $c['id']]);
            unset($_SESSION[self::KEY]);
            return true;
        } catch (Throwable $x) {
            error_log('ClaimCard::attach: ' . $x->getMessage());
            try { self::forget(); } catch (Throwable) {}   // the claim is made: nothing waits on
            try { require_once __DIR__ . '/SupportIntake.php'; SupportIntake::receive('system', ['id' => 'claim-card-attach', 'what' => 'A business card photo couldn\'t join its claim: ' . mb_substr($x->getMessage(), 0, 200),
                'detail' => 'The claim itself went ahead; the photo was deleted with it (nothing waits). Resolves when ClaimCard::attach stores photos again (the claims folder, CLAIM_STORAGE); owner the Builder on #322, within a day.', 'component' => 'claim'], $pdo); } catch (Throwable) {}
            return false;
        }
    }

    /** The card on a claim, as staff see it: [line, has photo]. */
    public static function summary(array $claim): array
    {
        $c = Claims::detailsOf($claim)['card'] ?? null;
        if (!is_array($c)) return ['', false];
        if (!empty($c['deleted'])) return ['Deleted when the claim was decided', false];
        $k = (array) ($c['check'] ?? []);
        $line = self::RESULTS[$k['result'] ?? 'photo'] ?? self::RESULTS['photo'];
        if (!empty($k['same'])) $line .= ' · same ' . implode(', ', $k['same']);
        if (!empty($k['differs'])) $line .= ' · differs: ' . implode(', ', $k['differs']);
        $f = (array) ($c['fields'] ?? []);
        if ($f) $line .= "\nRead: " . implode(' · ', array_map(fn ($k, $v) => (self::FIELDS[$k] ?? $k) . ' ' . $v, array_keys($f), $f));
        elseif (($c['read'] ?? '') === 'off') $line .= "\n(Reading cards is switched off: AI use, claim_card.)";
        return [$line, self::okPath((string) ($c['path'] ?? ''))];
    }

    /** Streams a claim's card photo to staff (the caller checks who may), then stops. */
    public static function stream(PDO $pdo, int $claimId): void
    {
        $c = Claims::get($pdo, $claimId);
        $rel = (string) (Claims::detailsOf($c ?: [])['card']['path'] ?? '');
        if (!self::okPath($rel)) { http_response_code(404); exit('Not found.'); }
        $path = self::root() . '/' . $rel;
        Store::redirect($path, 'card-' . $claimId . '.jpg', 'image/jpeg', true);   // in S3: a short private link
        if (!is_file($path)) { http_response_code(404); exit('Not found.'); }
        header('Content-Type: image/jpeg');
        header('Content-Disposition: inline; filename="card-' . $claimId . '.jpg"');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store');
        readfile($path);
        exit;
    }

    /** Like a claim's document, the photo is deleted once its claim is decided (Claims::purgeDocuments). Returns how many. */
    public static function purge(PDO $pdo): int
    {
        $n = 0;
        $st = $pdo->query("SELECT id, details FROM listing_claims WHERE details LIKE '%\"card\":%' AND status NOT IN ('managed','on_hold')");
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $d = Claims::detailsOf($r);
            $rel = (string) ($d['card']['path'] ?? '');
            if ($rel === '' || !empty($d['card']['deleted'])) continue;
            if (self::okPath($rel)) Store::remove(self::root() . '/' . $rel);
            $d['card'] = ['path' => '', 'deleted' => gmdate('c'), 'check' => $d['card']['check'] ?? null];
            $pdo->prepare('UPDATE listing_claims SET details = ? WHERE id = ?')->execute([json_encode($d, JSON_UNESCAPED_UNICODE), (int) $r['id']]);
            $n++;
        }
        return $n;
    }
}
