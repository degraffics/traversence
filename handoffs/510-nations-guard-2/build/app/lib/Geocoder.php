<?php

declare(strict_types=1);

require_once __DIR__ . '/CrawlerIngest.php';
require_once __DIR__ . '/ListingSafety.php';
require_once __DIR__ . '/PageCache.php';
require_once __DIR__ . '/Nations.php';

/**
 * api/lib/Geocoder.php — street addresses turned into map points (decisions/0053, follow-up).
 *
 * Most listings were imported with the middle of their ZIP area as their point (or none), so a town's listings stack
 * on one spot.
 * This sends street addresses to the U.S. Census geocoder (free, no key; its batch service takes up to 10,000 a file)
 * and fills in the point when it finds the address.
 *
 * Rules:
 *   - Only replaces a point that is empty or is exactly its ZIP's middle (APPROX). A point a person set, or one the
 *     crawler read from the site, is never changed.
 *   - Confidential listings (shelters, recovery and the like: ListingSafety) are never geocoded. They show a phone only.
 *   - Rural Arizona: many places have no street address the Census can place. Those aren't dropped, they're sorted so
 *     each gets placed another way (classify()): mailing-only (PO box, HC or rural route, general delivery), a mile
 *     marker ("Hwy 60 MP 342": the highway and milepost are kept for a milepost lookup), or a road with no number
 *     ("Hwy 191", "County Road 3140"). These get their point from the business's own website map (the crawler), from
 *     staff (Edit listing, "Pick on the map"), or from a visitor's pin ("Tell us": drop a pin, or "I'm here now").
 *   - Each try is recorded in entity_metadata 'geocode' ({s: match|exact|nomatch|tie|mailonly|milepost|nonumber|private,
 *     at}). An address
 *     the Census couldn't place is tried again after 90 days, or sooner if the address changes.
 */
final class Geocoder
{
    public const URL = 'https://geocoding.geo.census.gov/geocoder/locations/addressbatch';
    public const KEY = 'geocode';
    public const BATCH = 500;          // per request: small enough for shared hosting's time limit
    private const RETRY_DAYS = 90;
    /** SQL: the listing (alias e) has no point, or only its ZIP area's middle. */
    public const APPROX = "(e.latitude IS NULL OR e.longitude IS NULL OR EXISTS (SELECT 1 FROM zip_coordinates zc WHERE zc.zip = TRIM(e.primary_zip)
                             AND ABS(e.latitude - zc.latitude) < 0.0002 AND ABS(e.longitude - zc.longitude) < 0.0002))";

    /** What's left to do. */
    public static function counts(PDO $pdo, bool $fresh = false): array
    {
        if (!$fresh) return PageCache::remember($pdo, 'geocode:counts', 600, fn () => self::counts($pdo, true));   // ten counts over every listing: kept 10 minutes
        $q = fn (string $sql) => (int) $pdo->query($sql)->fetchColumn();
        $base = "FROM entities e WHERE e.entity_type = 'merchant' AND e.is_suppressed = 0";
        $addr = "EXISTS (SELECT 1 FROM entity_metadata a WHERE a.entity_id = e.id AND a.meta_key = 'address' AND COALESCE(JSON_UNQUOTE(a.meta_value), '') NOT IN ('', 'null'))";
        $tried = fn (string $s) => "EXISTS (SELECT 1 FROM entity_metadata g WHERE g.entity_id = e.id AND g.meta_key = '" . self::KEY . "' AND JSON_UNQUOTE(JSON_EXTRACT(g.meta_value, '$.s')) IN ($s))";
        return [
            'total' => $q("SELECT COUNT(*) $base"),
            'with_point' => $q("SELECT COUNT(*) $base AND NOT " . self::APPROX),   // a point of its own, not the ZIP's middle
            'found' => $q("SELECT COUNT(*) $base AND " . $tried("'match','exact'")),
            'not_found' => $q("SELECT COUNT(*) $base AND " . self::APPROX . " AND " . $tried("'nomatch','tie'")),
            'mailonly' => $q("SELECT COUNT(*) $base AND " . self::APPROX . " AND " . $tried("'mailonly','skipped'")),
            'milepost' => $q("SELECT COUNT(*) $base AND " . self::APPROX . " AND " . $tried("'milepost'")),
            'nonumber' => $q("SELECT COUNT(*) $base AND " . self::APPROX . " AND " . $tried("'nonumber'")),
            'private' => $q("SELECT COUNT(*) $base AND " . self::APPROX . " AND " . $tried("'private'")),
            'no_address' => $q("SELECT COUNT(*) $base AND " . self::APPROX . " AND NOT $addr"),
            'to_do' => count(self::candidates($pdo, 100000, true)),
        ];
    }

    /**
     * Listings to send: no point, a street address, not tried (or not found 90+ days ago, or the address changed since).
     * @return list<array{id: int, name: string, category_id: ?int, address: string, city: string, state: string, zip: string}>
     */
    public static function candidates(PDO $pdo, int $limit, bool $idsOnly = false, ?int $onlyId = null): array
    {
        $since = date('Y-m-d H:i:s', time() - self::RETRY_DAYS * 86400);
        // a listing kept private under the wider rule before decisions/0076 is tried again: placed now unless still private
        $st = $pdo->prepare("SELECT e.id, e.name, e.category_id, e.primary_zip, a.meta_value AS address, c.meta_value AS city, s.meta_value AS state
                               FROM entities e
                               JOIN entity_metadata a ON a.entity_id = e.id AND a.meta_key = 'address'
                          LEFT JOIN entity_metadata c ON c.entity_id = e.id AND c.meta_key = 'city'
                          LEFT JOIN entity_metadata s ON s.entity_id = e.id AND s.meta_key = 'state'
                          LEFT JOIN entity_metadata g ON g.entity_id = e.id AND g.meta_key = '" . self::KEY . "'
                              WHERE e.entity_type = 'merchant' AND e.is_suppressed = 0 AND " . self::APPROX . ($onlyId !== null ? ' AND e.id = ' . (int) $onlyId : '') . "
                                AND (g.id IS NULL OR g.updated_at < a.updated_at
                                     OR (JSON_UNQUOTE(JSON_EXTRACT(g.meta_value, '$.s')) IN ('nomatch', 'tie') AND g.updated_at < ?)
                                     OR (JSON_UNQUOTE(JSON_EXTRACT(g.meta_value, '$.s')) = 'private' AND g.updated_at < '2026-10-11'))
                              ORDER BY e.id LIMIT " . max(1, min(100000, $limit)));
        $st->execute([$since]);
        $out = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $v = fn ($x) => is_string($d = json_decode((string) $x, true)) ? trim($d) : trim((string) $x);
            $addr = $v($r['address']);
            if ($addr === '' || $addr === 'null') { self::mark($pdo, (int) $r['id'], 'nonumber'); continue; }   // marked, so it isn't first in line forever (review §3)
            $out[] = $idsOnly ? ['id' => (int) $r['id']] : ['id' => (int) $r['id'], 'name' => (string) $r['name'], 'category_id' => $r['category_id'] !== null ? (int) $r['category_id'] : null,
                'address' => $addr, 'city' => $v($r['city']), 'state' => $v($r['state']), 'zip' => substr(preg_replace('/\D/', '', (string) $r['primary_zip']), 0, 5)];
        }
        return $out;
    }

    /**
     * What kind of address it is. ['s' => null, 'street' => '123 Main St'] when the Census can try it; otherwise
     * 's' says why not: mailonly, milepost (with 'hwy' and 'mp'), nonumber.
     */
    public static function classify(string $addr): array
    {
        $addr = trim(preg_replace('/\s+/', ' ', $addr));
        if ($addr === '') return ['s' => 'nonumber', 'street' => ''];
        // a mile marker: "Hwy 60 MP 342", "US-60 Milepost 342.5", "Mile Marker 342 State Route 77"
        if (preg_match('/\b(?:mp|mm|mile\s*(?:post|marker)|milepost)\s*#?\s*(\d{1,3}(?:\.\d)?)\b/i', $addr, $m)) {
            $hwy = preg_match('/\b(?:us|u\.s\.|state\s*route|sr|az|hwy|highway|i|interstate|route|rte)[\s-]*(\d{1,3})\b/i', $addr, $h) ? (int) $h[1] : null;
            return ['s' => 'milepost', 'street' => '', 'hwy' => $hwy, 'mp' => (float) $m[1]];
        }
        // mailing only: a box marks a post office, not the place
        if (preg_match('/\b(p\.?\s*o\.?\s*box|post office box|general delivery|hc\s*\d+|h\.c\.\s*\d+|rr\s*\d+|rural route|star route|box \d+)\b/i', $addr)) {
            return ['s' => 'mailonly', 'street' => ''];
        }
        $street = trim(explode(',', $addr)[0]);
        $street = preg_replace('/\s+(suite|ste|unit|#|apt|bldg|building|space|spc|lot)\.?\s*[\w-]*$/i', '', $street);   // the Census wants the building
        // a house number first ("12345 W Hwy 260", "123 County Road 3144"): the Census can try it
        if (preg_match('/^\d+[a-z]?\s+\S/i', $street)) return ['s' => null, 'street' => mb_substr($street, 0, 100)];
        return ['s' => 'nonumber', 'street' => ''];
    }

    /** The street line, or '' when the Census can't try it. */
    public static function street(string $addr): string
    {
        return (string) self::classify($addr)['street'];
    }

    /** One batch: send, read, save. Returns what happened. */
    public static function run(PDO $pdo, int $limit = self::BATCH): array
    {
        [$done, $send] = self::prepare($pdo, $limit);
        if ($send === null) return $done + ['left' => 0];
        if ($send) { self::apply($pdo, array_keys($send), self::parse(self::post(self::csv(array_values($send)))), $done); $done['sent'] = count($send); }
        return $done + ['left' => count(self::candidates($pdo, 100000, true))];
    }

    /**
     * The batch, ready to send: [what was placed another way, the rows to send (id => [id, street, city, state, zip])].
     * Rows null when nothing is waiting. Marks what the Census can't try (confidential, mailing-only, mileposts, no number).
     */
    public static function prepare(PDO $pdo, int $limit = self::BATCH): array
    {
        $done = ['sent' => 0, 'found' => 0, 'not_found' => 0, 'skipped' => 0, 'private' => 0, 'mailonly' => 0, 'milepost' => 0, 'nonumber' => 0];
        PageCache::forget($pdo, 'geocode:counts');   // a batch changes the counts
        $rows = self::candidates($pdo, max(1, min(self::BATCH, $limit)));
        if (!$rows) return [$done, null];
        $send = [];
        foreach ($rows as $r) {
            if (ListingSafety::isConfidential($r['category_id'], $r['name'])) { self::mark($pdo, $r['id'], 'private'); $done['private']++; continue; }
            $k = self::classify($r['address']);
            if ($k['s'] !== null) {   // placed another way (see the class notes); a mile marker keeps its highway and milepost
                self::mark($pdo, $r['id'], $k['s'], '', $k['s'] === 'milepost' ? ['hwy' => $k['hwy'], 'mp' => $k['mp']] : []);
                $done[$k['s']]++; $done['skipped']++; continue;
            }
            if ($r['zip'] === '' && ($r['city'] === '' || $r['state'] === '')) { self::mark($pdo, $r['id'], 'nonumber'); $done['nonumber']++; $done['skipped']++; continue; }
            $send[$r['id']] = [$r['id'], $k['street'], $r['city'], $r['state'], $r['zip']];
        }
        return [$done, $send];
    }

    /** The Census's answers saved for these listings: a point only where it's still empty or the ZIP's middle. */
    private static function apply(PDO $pdo, array $ids, array $res, array &$done, array $more = []): void
    {
        foreach ($ids as $id) {
            $id = (int) $id; $hit = $res[$id] ?? null;
            if ($hit && $hit['lat'] !== null) {
                $ok = $pdo->prepare('SELECT 1 FROM entities e WHERE e.id = ? AND ' . self::APPROX);   // still empty or the ZIP's middle
                $ok->execute([$id]);
                if ($ok->fetchColumn()) self::write($pdo, $id, (float) $hit['lat'], (float) $hit['lon'], 'census');
                self::mark($pdo, $id, $hit['exact'] ? 'exact' : 'match', $hit['matched'], $more);
                $done['found']++;
            } else {
                self::mark($pdo, $id, $hit && $hit['tie'] ? 'tie' : 'nomatch', '', $more);
                $done['not_found']++;
            }
        }
    }

    /**
     * The crawler's scheduled batch (api/crawl/geocode.php), with the Census geocoder's named backup (decisions/0175's
     * note, Jason 2026-11-20: "Yes, build it"): when the site's call fails on the connection (reset or no answer), the
     * batch goes back to the worker on Railway to send to the Census itself ('backup'), and the worker hands the answers
     * to the site (takeAnswers). Any other refusal waits, as before (RuntimeException).
     */
    public static function runOrHandOff(PDO $pdo, int $limit = self::BATCH): array
    {
        [$done, $send] = self::prepare($pdo, $limit);
        if ($send === null) return $done + ['left' => 0];
        if ($send) {
            $csv = self::csv(array_values($send));
            try { self::apply($pdo, array_keys($send), self::parse(self::post($csv)), $done); $done['sent'] = count($send); }
            catch (GeocoderUnreachable $e) {
                return $done + ['waits' => true, 'why' => 'The site couldn\'t reach the Census geocoder: ' . mb_substr($e->getMessage(), 0, 200), 'left' => count(self::candidates($pdo, 100000, true)),
                    'backup' => ['url' => self::URL, 'benchmark' => 'Public_AR_Current', 'ids' => array_keys($send), 'csv' => base64_encode($csv)]];
            }
        }
        return $done + ['left' => count(self::candidates($pdo, 100000, true))];
    }

    /**
     * The Census's reply to a batch the worker sent on the site's behalf (the backup): placed by the same rules as the
     * site's own call, only for listings still waiting for a point (a point is never lost or invented in between).
     * $ids: the batch it was handed; $raw: the Census's reply as it came. Returns what happened.
     */
    public static function takeAnswers(PDO $pdo, array $ids, string $raw): array
    {
        $done = ['sent' => 0, 'found' => 0, 'not_found' => 0, 'skipped' => 0, 'private' => 0, 'mailonly' => 0, 'milepost' => 0, 'nonumber' => 0];
        PageCache::forget($pdo, 'geocode:counts');
        $waiting = array_flip(array_map(fn ($r) => (int) $r['id'], self::candidates($pdo, 100000, true)));
        $res = self::parse($raw);
        $ids = array_values(array_filter(array_unique(array_map('intval', $ids)), fn ($id) => $id > 0 && isset($waiting[$id]) && isset($res[$id])));   // answered, and still waiting
        self::apply($pdo, $ids, $res, $done, ['via' => 'railway']);
        $done['sent'] = count($ids);
        return $done + ['left' => count(self::candidates($pdo, 100000, true))];
    }

    /**
     * Whether the site's hold on the Census geocoder is for its connection (reset or no answer: a 'timeout' issue), and
     * nothing else holds it: a person's pause or staging's gate is never sent round by the backup.
     */
    public static function connectionHeld(PDO $pdo): bool
    {
        try {
            $host = (string) parse_url(self::URL, PHP_URL_HOST);
            require_once __DIR__ . '/Automation.php'; if (Automation::hostOff($pdo, $host) !== null) return false;
            require_once __DIR__ . '/StagingGate.php'; if (StagingGate::here()) return false;
            require_once __DIR__ . '/ServiceHealth.php'; $r = ServiceHealth::open($pdo, $host, 'site'); return $r && $r['kind'] === 'timeout'; }
        catch (Throwable $x) { return false; }
    }

    /** Whether a listing's point is only approximate (none, or its ZIP area's middle). */
    public static function isApprox(PDO $pdo, int $id): bool
    {
        $st = $pdo->prepare('SELECT 1 FROM entities e WHERE e.id = ? AND ' . self::APPROX);
        $st->execute([$id]);
        return (bool) $st->fetchColumn();
    }

    /**
     * One listing, now (decisions/0058 §14): when someone opens a listing whose pin is only approximate, its street
     * address goes to the Census's single-address service and the point is saved, so the pin moves to the street.
     * Tried once (then again after 90 days, or when the address changes), never for confidential listings or
     * addresses the Census can't place (PO boxes, mileposts, roads with no number). Returns ['lat', 'lon', 'exact'] or null.
     */
    public static function locateOne(PDO $pdo, int $id): ?array
    {
        $r = self::candidates($pdo, 1, false, $id)[0] ?? null;
        if (!$r) return null;   // has a real point, no address, or tried recently
        if (ListingSafety::isConfidential($r['category_id'], $r['name'])) { self::mark($pdo, $id, 'private'); return null; }
        $k = self::classify($r['address']);
        if ($k['s'] !== null) { self::mark($pdo, $id, $k['s'], '', $k['s'] === 'milepost' ? ['hwy' => $k['hwy'], 'mp' => $k['mp']] : []); return null; }
        if (!function_exists('curl_init')) return null;
        $url = 'https://geocoding.geo.census.gov/geocoder/locations/address?' . http_build_query(['street' => $k['street'], 'city' => $r['city'], 'state' => $r['state'],
            'zip' => $r['zip'], 'benchmark' => 'Public_AR_Current', 'format' => 'json']);
        require_once __DIR__ . '/StagingGate.php';
        if (StagingGate::hold($url, 'a listing\'s map point (Census)', 'entity:' . $id) !== null) return null;   // staging: paced inside live's limits (decisions/0165 §1); nothing on live
        require_once __DIR__ . '/ServiceHealth.php'; if (ServiceHealth::held($url) !== null) return null;   // not marked: tried again once it's free
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 8, CURLOPT_CONNECTTIMEOUT => 4]);
        $body = curl_exec($ch); $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
        ServiceHealth::seen($url, $code, $body, '', 'Census geocoder');
        if ($body === false || $code !== 200) return null;   // not marked: tried again next time
        $m = json_decode((string) $body, true)['result']['addressMatches'][0] ?? null;
        if (!$m || !isset($m['coordinates']['x'], $m['coordinates']['y'])) { self::mark($pdo, $id, 'nomatch'); return null; }
        $lat = round((float) $m['coordinates']['y'], 7); $lon = round((float) $m['coordinates']['x'], 7);
        if ($lat < 17 || $lat > 72 || $lon < -180 || $lon > -60) { self::mark($pdo, $id, 'nomatch'); return null; }
        $shown = self::isApprox($pdo, $id) ? self::write($pdo, $id, $lat, $lon, 'census') : null;
        self::mark($pdo, $id, 'match', mb_substr((string) ($m['matchedAddress'] ?? ''), 0, 200));
        // #489 r2 (R33, Guard move 2699 (a)): only the point the listing now shows is returned (api/locate.php sends it to
        // the visitor): never a raw point on a nation's land. Held with no public place near, or not written: null.
        // #510 (move 2766): when held and moved onto a public place, 'nation' says so, so the map's card says the pin is at the
        // nation's public place, never "moved to the street address"; only the shown point and the nation's name go to the visitor.
        if ($shown !== null && isset($shown[2]) && $shown[0] !== null) return ['lat' => $shown[0], 'lon' => $shown[1], 'matched' => '', 'nation' => $shown[2]];
        if ($shown === null || $shown[0] === null) return null;
        return ['lat' => $shown[0], 'lon' => $shown[1], 'matched' => (string) ($m['matchedAddress'] ?? '')];
    }

    private static function mark(PDO $pdo, int $id, string $s, string $matched = '', array $more = []): void
    {
        CrawlerIngest::upsertMetadataKey($pdo, $id, self::KEY, array_filter(['s' => $s, 'at' => date('c'), 'matched' => $matched] + $more, fn ($v) => $v !== '' && $v !== null));
    }

    /**
     * A point from somewhere other than the Census (the business's website map, staff, a visitor's pin), set when the
     * listing has none or only its ZIP's middle. $source: site | staff | owner | visitor. Staff and the listing's owner
     * replace any point (decisions/0058 §15); the others only an empty one or a ZIP's middle. Returns whether it was set.
     */
    public static function setPoint(PDO $pdo, int $id, float $lat, float $lon, string $source): bool
    {
        if ($lat < 17 || $lat > 72 || $lon < -180 || $lon > -60) return false;   // not in the U.S.
        $ok = $pdo->prepare('SELECT 1 FROM entities e WHERE e.id = ? AND ' . self::APPROX);
        $ok->execute([$id]);
        if (!in_array($source, ['staff', 'owner'], true) && !$ok->fetchColumn()) return false;   // only staff and the owner replace a point that's already real
        $shown = self::write($pdo, $id, $lat, $lon, $source);
        self::mark($pdo, $id, $source);
        return $shown[0] !== null;
    }

    /**
     * Every point the Geocoder writes goes through here (#489 r2, R33, decisions/0066; Guard move 2699 (a)): the listing's
     * point and, for a machine's point (the Census, a site's map: anything but staff, owner, visitor), Nations::guardEntity
     * in the same transaction, so a raw point on a nation's land is held and never stored or shown: the listing keeps one
     * of the nation's public places within half a mile, or none. A failed hold rolls the write back. The point recorded in
     * the listing's identity is the one it shows (none when held with no public place). Returns [lat|null, lon|null]: the
     * point the listing shows now.
     */
    private static function write(PDO $pdo, int $id, float $lat, float $lon, string $source): array
    {
        $lat = round($lat, 7); $lon = round($lon, 7);
        $own = !$pdo->inTransaction();
        if ($own) $pdo->beginTransaction();
        try {
            $pdo->prepare('UPDATE entities SET latitude = ?, longitude = ?, updated_at = NOW() WHERE id = ?')->execute([$lat, $lon, $id]);
            $g = in_array($source, Nations::PERSON_SOURCES, true) ? null : Nations::guardEntity($pdo, $id, 'geocoder:' . $source, $source);
            if ($own) $pdo->commit();
        } catch (Throwable $x) { if ($own) $pdo->rollBack(); throw $x; }
        $shown = $g === null ? [$lat, $lon] : [$g['lat'] !== null ? (float) $g['lat'] : null, $g['lon'] !== null ? (float) $g['lon'] : null, (string) $g['nation']];   // #510: [2] the nation when held
        if ($shown[0] !== null) self::record($pdo, $id, (float) $shown[0], (float) $shown[1], $source);
        return $shown;
    }

    /** The point goes into the listing's identity with where it came from (decisions/0133): the Census is public data. */
    private static function record(PDO $pdo, int $id, float $lat, float $lon, string $source): void
    {
        require_once __DIR__ . '/Identity.php';
        $as = ['staff' => 'admin', 'owner' => 'owner', 'visitor' => 'user'][$source] ?? 'ai_crawler';
        $src = ['census' => ['kind' => 'government', 'url' => 'https://geocoding.geo.census.gov/', 'label' => 'U.S. Census geocoder'],
                'site' => ['kind' => 'own_site', 'label' => 'Its own website\'s map']][$source] ?? [];
        Identity::listingWrote($pdo, $id, 'point', ['lat' => round($lat, 6), 'lon' => round($lon, 6)], $as, 0, $src);
    }

    /** The Census batch file: id, street, city, state, zip. */
    public static function csv(array $rows): string
    {
        $f = fopen('php://temp', 'r+');
        foreach ($rows as $r) fputcsv($f, $r, ',', '"', '');
        rewind($f);
        return (string) stream_get_contents($f);
    }

    /**
     * The Census reply: "id","input","Match"|"No_Match"|"Tie","Exact"|"Non_Exact","matched address","lon,lat","tiger id","side"
     * @return array<int, array{lat: ?float, lon: ?float, exact: bool, tie: bool, matched: string}>
     */
    public static function parse(string $raw): array
    {
        $out = [];
        foreach (preg_split('/\r?\n/', trim($raw)) as $line) {
            if ($line === '') continue;
            $c = str_getcsv($line, ',', '"', '');
            $id = (int) ($c[0] ?? 0);
            if (!$id) continue;
            $lat = $lon = null;
            if (($c[2] ?? '') === 'Match' && preg_match('/^\s*(-?\d+(?:\.\d+)?)\s*,\s*(-?\d+(?:\.\d+)?)\s*$/', (string) ($c[5] ?? ''), $m)) {
                [$lon, $lat] = [(float) $m[1], (float) $m[2]];
                if ($lat < 17 || $lat > 72 || $lon < -180 || $lon > -60) $lat = $lon = null;   // not in the U.S.: ignore
            }
            $out[$id] = ['lat' => $lat !== null ? round($lat, 7) : null, 'lon' => $lon !== null ? round($lon, 7) : null, 'exact' => ($c[3] ?? '') === 'Exact',
                         'tie' => ($c[2] ?? '') === 'Tie', 'matched' => mb_substr((string) ($c[4] ?? ''), 0, 200)];
        }
        return $out;
    }

    /** Sends the batch file. Throws RuntimeException with a readable reason. */
    public static function post(string $csv): string
    {
        if (!function_exists('curl_init')) throw new RuntimeException('This server has no curl, so it can\'t reach the Census geocoder.');
        require_once __DIR__ . '/StagingGate.php';
        if (($held = StagingGate::hold(self::URL, 'map points in bulk (Census)', '', true)) !== null) throw new RuntimeException($held);   // staging: bulk pulls held (decisions/0165 §1); nothing on live
        require_once __DIR__ . '/ServiceHealth.php';
        if (($held = ServiceHealth::held(self::URL)) !== null) {   // held for its connection: the backup can send it (runOrHandOff)
            require_once __DIR__ . '/Database.php';
            if (self::connectionHeld(Database::connection())) throw new GeocoderUnreachable($held);
            throw new RuntimeException($held);
        }
        $tmp = tempnam(sys_get_temp_dir(), 'tvgeo');
        file_put_contents($tmp, $csv);
        try {
            $ch = curl_init(self::URL);
            curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 170, CURLOPT_CONNECTTIMEOUT => 20,
                CURLOPT_POSTFIELDS => ['benchmark' => 'Public_AR_Current', 'addressFile' => new CURLFile($tmp, 'text/csv', 'addresses.csv')]]);
            $body = curl_exec($ch);
            $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $err = curl_error($ch);
            curl_close($ch);
            ServiceHealth::seen(self::URL, $code, $body, $err, 'Census geocoder (bulk)');
        } finally {
            @unlink($tmp);
        }
        if ($body === false && $code === 0) throw new GeocoderUnreachable('no answer on the connection' . ($err !== '' ? ' (' . $err . ')' : '') . '.');   // reset or no answer: the backup's case
        if ($body === false || $code !== 200) throw new RuntimeException('The Census geocoder didn\'t answer (HTTP ' . $code . ($err !== '' ? ', ' . $err : '') . '). Try again in a few minutes.');
        if (stripos((string) $body, '<html') !== false) throw new RuntimeException('The Census geocoder sent back a page instead of results. Try again later.');
        return (string) $body;
    }
}

/** The site couldn't reach the Census geocoder on its connection (reset, no answer, or held for that): the backup's case. */
final class GeocoderUnreachable extends RuntimeException {}
