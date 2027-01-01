<?php
// app/lib/ListingIdentity.php — One identity check, on every path (decisions/0164 §3.1, §3.2's note of 2026-11-15, §6.1;
// 0163 §12's numbers; the cause: handoffs/duplicates.md). Jason, 2026-11-15: "a process failure … at the fundamental level
// in which the data was captured and evaluated"; "the knowledge engine is the master of this process".
//
//   resolve($pdo, $cand, $opt)   the match rules in one place, read FRESH from the identity keys (never a match stored
//                                earlier), hidden twins included, every candidate scored (no cap). Called inside the
//                                lock by everything that creates or un-hides a listing.
//   locked($pdo, $zip, $fn)      the identity lock: two workers can't both make one business (5 s, then once more)
//   fold($finds)                 a batch's finds grouped by identity key into one find with all their sources
//   merge($pdo, $keep, $drop…)   the drop folds into the keep: every table holding its id moves (found from the
//                                staging register's refOf over information_schema), gaps only (R4), logged for an exact Undo
//   undo($pdo, $mergeId…)        a merge undone exactly; the pair is recorded "not the same", never merged again
//   different($pdo, $a, $b…)     a person's "a different business", on the pair for good (R11), read by every path
//   recheckTick($pdo, $ids)      W2's task `recheck`: exact twins merge by themselves; variations to "Vet this place"
//                                (W2's `identity` task); what evidence can't settle, or anything claimed or a person's,
//                                to the identity queue (a step kind of "The engine needs a person", EngineCase)
//
// On by code (#339 r3, move 1216's plan; Jason 2026-11-15 "a recheck not a pass to human for review"): its task is added
// on, a database update switches on the one added off, and its job is in Scheduler::AUTO. It still runs only while the
// master switch and W2 are on (0163 §9), and a person's own off switch stands. The backlog runs once, run after run in one
// job (recheckBacklog), each at most run_merges merges and a town's share a day, the rest carried to the next day's run.
// The check on the write paths runs whenever its keys are there (its database update), since it only stops a twin being made.
declare(strict_types=1);

require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/Identity.php';

/** PHP 8.0 has no array_is_list (8.1): a list is keyed 0..n-1. */
function array_is_list_(array $a): bool { return $a === [] || array_keys($a) === range(0, count($a) - 1); }

final class ListingIdentity
{
    /** 0163 §12's settings (tuned by a director through WorkflowSettings W2 'identity'; these are the starting values). */
    public const SETTINGS = [
        'twin_name' => 0.95,      // `same` at ≥ this, with the same phone, name and ZIP or the same address: merges by itself
        'main_line' => 4,         // a phone shared by more listings than this is a main line: never proof alone
        'branch_m' => 150,        // "another location" needs points at least this far apart (or a different phone)
        'lock_wait' => 5,         // seconds the identity lock waits, then the write retries once
        'slice' => 2000,          // the recheck's daily slice, oldest checked first
        'run_merges' => 200,      // pairs merged in one run, at most
        'town_pct' => 5,          // at most this share of a town's listings merges in one day; the rest carries on the next day (#339 r3)
    ];

    public const TASK = 'recheck';
    public const WF = 'W2';
    /** Legal endings folded for matching (kept on the listing as written). */
    private const LEGAL = ['inc', 'incorporated', 'llc', 'l l c', 'pllc', 'pc', 'plc', 'lp', 'llp', 'ltd', 'limited', 'corp', 'corporation', 'co', 'company', 'dba', 'the'];

    private static ?bool $ready = null;
    /** Listings an edit or a batch wrote this request (id => what wrote it), rechecked once when it ends (R38, #339 r3 part 2b). */
    private static array $pending = [];
    private static bool $hooked = false;
    /** True while a recheck runs: its own merges' writes don't ask for another. */
    private static bool $busy = false;
    /** The most listings one event rechecks at once; the rest go first in the next run's line. */
    public const EVENT_MAX = 300;
    /** The most seconds one event's recheck runs (CTO move 1460): what's past it goes first in the next run's line. */
    public const EVENT_SECONDS = 4.0;

    public static function ready(PDO $pdo): bool
    {
        if (self::$ready !== null) return self::$ready;
        try { $pdo->query('SELECT ident_phone, ident_name, ident_addr, ident_geo FROM entities LIMIT 0'); $pdo->query('SELECT 1 FROM identity_pairs LIMIT 0'); $pdo->query('SELECT 1 FROM identity_merges LIMIT 0'); return self::$ready = true; }
        catch (Throwable) { return self::$ready = false; }
    }

    public static function setting(?PDO $pdo, string $k): float
    {
        $v = self::SETTINGS[$k];
        if ($pdo) try { require_once __DIR__ . '/WorkflowSettings.php'; $s = WorkflowSettings::current($pdo, self::WF); if (isset($s['identity'][$k]) && is_numeric($s['identity'][$k])) $v = $s['identity'][$k] + 0; } catch (Throwable) {}
        return (float) $v;
    }

    // ---- the keys (§3.1: extensions removed, legal endings and plurals folded, street types both ways, a PO Box never a street)

    public static function phoneKey(string $p): string { return Identity::digits($p); }

    public static function nameKey(string $n): string
    {
        $k = ' ' . Identity::nameKey($n) . ' ';
        foreach (self::LEGAL as $w) $k = str_replace(' ' . $w . ' ', ' ', $k);
        $out = [];
        foreach (preg_split('/\s+/', trim($k)) as $w) {
            if ($w === '') continue;
            if (strlen($w) > 3 && str_ends_with($w, 's') && !preg_match('/(ss|us|is)$/', $w)) $w = substr($w, 0, -1);   // "Flights" is "Flight"
            $out[] = $w;
        }
        return mb_substr(implode(' ', $out), 0, 160);
    }

    public static function addrKey(string $a): string
    {
        if (self::poBox($a)) return '';
        // #339 r2: the variants Identity::addr leaves apart, folded here only (Identity::norm('address') feeds identity facts):
        // a suite run into its letter ("# Suiteb", "Suiteb"), the short forms Wht, Mtn, Mntn, and one road under its names
        // ("Arizona 61", "AZ-61", "State Route 61", "US Hwy 61", "Highway 61" are "hwy 61"; ZIPs have 5 digits, never folded)
        $a = (string) preg_replace('/\s+(suite|ste|unit|apt|spc)(?:[a-z]|\d+)\s*$/i', '', $a);   // only at the end: "Unity Ln", "Steel St" stay
        $k = ' ' . Identity::addr($a) . ' ';
        $k = (string) preg_replace(['/\bwht\b/', '/\b(mtn|mntn|mtns)\b/'], ['white', 'mountain'], $k);
        $k = (string) preg_replace('/\b(?:(?:us|u s|state|sr|az|ariz|arizona|hwy|rt)\s*-?\s*)+(\d{1,3}[a-z]?)\b/', 'hwy $1', $k);
        $k = (string) preg_replace(['/\bnortheast\b/', '/\bnorthwest\b/', '/\bsoutheast\b/', '/\bsouthwest\b/'], ['ne', 'nw', 'se', 'sw'], $k);
        // directionals are kept: "100 E Main" and "100 W Main" are two places (a chain's two stores); addrLoose() lets one be missing
        return mb_substr(trim((string) preg_replace('/\s+/', ' ', $k)), 0, 160);
    }

    /**
     * Two address keys for one place with a directional missing on one side (#339 r2): "225 White Mountain Rd" is
     * "225 N White Mountain Rd", but "100 E Main St" is never "100 W Main St". Read only on the phone-backed squashed-name path.
     */
    public static function addrLoose(string $a, string $b): bool
    {
        $x = self::addrKey($a); $y = self::addrKey($b);
        if ($x === '' || $y === '') return false;
        if ($x === $y) return true;
        $split = function (string $k): array { $d = []; $w = []; foreach (explode(' ', $k) as $t) { if (in_array($t, ['n', 's', 'e', 'w', 'ne', 'nw', 'se', 'sw'], true)) $d[] = $t; else $w[] = $t; } return [implode(' ', $w), $d]; };
        [$bx, $dx] = $split($x); [$by, $dy] = $split($y);
        return $bx !== '' && $bx === $by && (!$dx || !$dy);
    }

    /**
     * A name squashed for comparing (#339 r2): letters and digits only, apostrophe-s and legal words and "and"/"&" out,
     * so a word joined or split ("Mc Donald's", "McDonald's"; "Rain Gutter", "Raingutter") reads the same. Returns the
     * words; the squashed name is them joined.
     */
    public static function squashWords(string $n): array
    {
        $n = mb_strtolower(html_entity_decode($n, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $n = (string) preg_replace(["/[\x{2018}\x{2019}'`]/u", '/&/', '/[^a-z0-9]+/'], ['', ' and ', ' '], $n);   // "Cpa's" is "cpas"
        $k = ' ' . trim($n) . ' ';
        foreach (array_merge(self::LEGAL, ['and']) as $w) $k = str_replace(' ' . $w . ' ', ' ', $k);
        return array_values(array_filter(explode(' ', trim($k)), fn ($w) => $w !== ''));
    }

    public static function squash(string $n): string { return implode('', self::squashWords($n)); }

    /**
     * Two names that are one name written another way: squashed equal, or one inside the other ("Accent Care" in
     * "Accentcare Personal Care"; "Apache Justice of the Peace" in "Apache County Justice of the Peace", word by word in
     * order). The shorter needs 5 letters or two words, so a stray short word is never enough.
     */
    public static function sameSquash(string $a, string $b): bool { return self::squashHow($a, $b) !== ''; }

    /** How two names are one (sameSquash): 'equal' (squashed alike), 'inside' (one inside the other), or '' (not one name). */
    public static function squashHow(string $a, string $b): string
    {
        $x = self::squashWords($a); $y = self::squashWords($b);
        $sx = implode('', $x); $sy = implode('', $y);
        if ($sx === '' || $sy === '') return '';
        if ($sx === $sy) return strlen($sx) >= 4 ? 'equal' : '';
        if (strlen($sx) > strlen($sy)) { [$x, $y, $sx, $sy] = [$y, $x, $sy, $sx]; }   // $x the shorter
        if (strlen($sx) >= 5 && str_contains($sy, $sx)) return 'inside';
        if (count($x) < 2) return '';
        $i = 0; foreach ($y as $w) if ($i < count($x) && $w === $x[$i]) $i++;   // its words in order in the longer
        return $i === count($x) ? 'inside' : '';
    }

    /**
     * A nation's government or one of its own parts by its name ("Navajo Nation", "Hopi Tribe Health Department",
     * "Kykotsmovi Chapter House"): one inside the other is never one place there (decisions/0066, Guard move 1270).
     */
    public static function nationName(string $n): bool
    {
        return (bool) preg_match('/\b(nation|nations|tribe|tribes|tribal|pueblo|rancheria|chapter house|band of)\b/i', $n);
    }

    /**
     * Whether either listing, or the find's point, is a public place or on a nation's land (its category's kind
     * Claims::KIND_GROUPS 'public', or any of their points inside Nations::at): a name inside another there is a department
     * of an agency or a nation, never exact (Guard moves 1270, 1273). Both listings' stored points are read, so a find or
     * a listing with no point of its own is still caught by its twin's. A read that can't answer (an error, or the
     * nations' boundaries not loaded: the tables missing, or nation_shapes with no rows) counts as yes, and is a ticket.
     * With no point at all (neither listing nor the find), containment can't be cleared, so it counts as yes too: no
     * address check can tell a place is off a nation's land without a point (a ZIP's centre isn't its area), so the pair
     * waits in the identity queue (Guard move 1278). Containment is exact only with a point read off a nation's land.
     * A stored point that is only its ZIP's middle (zipCentre: what CrawlerIngest stores for a find with no point) still
     * holds when it is on a nation's land, but never clears: with no point of its own left the pair is held
     * (sm-zip-centre-point, move 1303; Guard move 2390). A zip_coordinates read that fails counts as yes, with the ticket.
     */
    public static function publicPlace(PDO $pdo, array $ids, array $c = []): bool
    {
        $why = '';
        try {
            require_once __DIR__ . '/Claims.php';
            $pts = [];
            $lat = $c['geo']['latitude'] ?? null; $lng = $c['geo']['longitude'] ?? null;
            if (is_numeric($lat) && is_numeric($lng) && (float) $lat != 0.0) $pts[] = [(float) $lat, (float) $lng, (string) ($c['where']['zip'] ?? '')];
            $st = $pdo->prepare('SELECT COALESCE(g.name, k.name) AS grp, e.primary_zip, e.latitude, e.longitude FROM entities e LEFT JOIN categories k ON k.id = e.category_id LEFT JOIN categories g ON g.id = k.parent_id WHERE e.id = ?');
            foreach (array_unique(array_map('intval', $ids)) as $id) {
                if ($id <= 0) continue;
                $st->execute([$id]); $r = $st->fetch(PDO::FETCH_ASSOC) ?: [];
                if ((Claims::KIND_GROUPS[(string) ($r['grp'] ?? '')] ?? 'business') === 'public') return true;   // 'nation' is a public place on a nation's land
                if (isset($r['latitude'], $r['longitude']) && (float) $r['latitude'] != 0.0) $pts[] = [(float) $r['latitude'], (float) $r['longitude'], (string) ($r['primary_zip'] ?? '')];
            }
            if (!$pts) return true;   // no point anywhere: not a failure, the pair is held (Guard move 1278)
            require_once __DIR__ . '/Nations.php';
            if (!self::shapesLoaded($pdo)) $why = 'the nations\' boundaries (nations, nation_shapes) are not loaded (missing or no rows)';
            else {
                // every point is read against the nations' shapes first, a ZIP's middle included: one on a nation's land holds
                foreach ($pts as [$a, $b]) if (Nations::at($pdo, $a, $b) !== null) return true;
                // #489 (Guard move 2612): a listing whose point on a nation's land was held (Nations::guardEntity) is on the land,
                // wherever the point it shows now is
                if (Nations::heldAny($pdo, $ids)) return true;
                // sm-zip-centre-point (move 1303; Guard move 2390): only a point of its own clears. A point that is only its ZIP
                // area's middle (Geocoder::APPROX) is no point here. #489 (Guard move 2612): and it never lets the pair clear on
                // its twin's point: a ZIP's middle can stand where a point on a nation's land was (a re-crawl's write), so one
                // party at its ZIP's middle holds the pair (Guard 1278). A zip_coordinates read that fails holds (the catch below).
                foreach ($pts as $p) if (self::zipCentre($pdo, (string) $p[2], $p[0], $p[1])) return true;
            }
        } catch (Throwable $x) { $why = $x->getMessage(); }
        if ($why === '') return false;
        // unknown: never exact by containment (the pair waits in the identity queue), and the failure is a ticket
        error_log('identity publicPlace: ' . $why);
        try { require_once __DIR__ . '/SupportIntake.php'; SupportIntake::receive('system', ['id' => 'identity-public-place', 'what' => 'The identity check could not tell whether a listing is a public place or on a nation\'s land', 'component' => 'data/identity',
            'detail' => mb_substr($why, 0, 240) . '. Next: the CTO reads the error (categories, Nations::at); until it is fixed, a name inside another is never merged by itself (it waits in the identity queue).'], $pdo); } catch (Throwable $y) {}   // FAILURE-IS-A-TICKET: one id, one ticket
        return true;
    }

    /**
     * Whether the nations' boundaries are loaded: Nations::ready (the tables answer) and nation_shapes has a row. An
     * empty table answers Nations::at with null everywhere, which would read as "off every nation's land" (Guard move
     * 1278), so no rows count as not loaded. Asked each time (no cache: a load can finish mid-process).
     */
    private static function shapesLoaded(PDO $pdo): bool
    {
        if (!Nations::ready($pdo)) return false;
        return (bool) $pdo->query('SELECT 1 FROM nation_shapes LIMIT 1')->fetchColumn();
    }

    /**
     * sm-zip-centre-point (support move 1303): whether a point is only its ZIP area's middle, Geocoder::APPROX's rule
     * (within 0.0002 degrees of a zip_coordinates row for the ZIP; the table can hold a ZIP more than once, so any row).
     * CrawlerIngest::upsertEntity stores that middle when a find has no point of its own (fallbackCoordinates), for the
     * map and the Geocoder's work list; it says nothing about where the business is, so the identity checks read it as no
     * point: it never clears containment (publicPlace) and never makes two listings near (relate). Throws when the table
     * can't be read (publicPlace then holds; load() keeps the points, as before, with a ticket). Kept per ZIP for the call.
     */
    public static function zipCentre(PDO $pdo, string $zip, ?float $lat, ?float $lng): bool
    {
        static $rows = [];
        $zip = substr(trim($zip), 0, 5);
        if ($zip === '' || $lat === null || $lng === null) return false;
        if (!array_key_exists($zip, $rows)) {
            if (count($rows) > 2000) $rows = [];
            $st = $pdo->prepare('SELECT latitude, longitude FROM zip_coordinates WHERE zip = ?'); $st->execute([$zip]);
            $rows[$zip] = array_values(array_filter(array_map(fn ($r) => $r['latitude'] !== null && $r['longitude'] !== null ? [(float) $r['latitude'], (float) $r['longitude']] : null, $st->fetchAll(PDO::FETCH_ASSOC))));
        }
        foreach ($rows[$zip] as [$a, $b]) if (abs($lat - $a) < 0.0002 && abs($lng - $b) < 0.0002) return true;
        return false;
    }

    /**
     * The exact-twin rule (§12, merges by itself): the tuned name score with the same phone and name key or the same
     * address key in the same ZIP; or (#339 r2) the same name written another way at the same phone, not a main line,
     * with the same address key (a directional missing on one side: addrLoose) or points within branch_m. A name inside
     * the other is never exact at a public place, on a nation's land, or with no point to clear it ($public; Guard moves
     * 1270, 1278): it goes to the identity queue (beforeShow's EngineCase) instead.
     */
    public static function exact(array $r, ?PDO $pdo = null, bool $public = false): bool
    {
        if ($r['kind'] !== 'same' || !empty($r['held'])) return false;
        if ($r['name'] >= self::setting($pdo, 'twin_name') && $r['zip'] && (($r['phone'] && $r['name_key']) || $r['addr_key'])) return true;
        if (empty($r['squash'])) return false;
        return ($r['squash_how'] ?? '') === 'equal' || !$public;
    }

    public static function poBox(string $a): bool { return (bool) preg_match('/^\s*(p\.?\s*o\.?\s*)?(box|drawer)\s*#?\s*\d+/i', $a); }

    /** A geohash of 7 characters (about 150 m) for a point, '' without one. */
    public static function geohash(?float $lat, ?float $lng, int $len = 7): string
    {
        if ($lat === null || $lng === null || ($lat == 0.0 && $lng == 0.0)) return '';
        $b32 = '0123456789bcdefghjkmnpqrstuvwxyz'; $la = [-90.0, 90.0]; $lo = [-180.0, 180.0]; $h = ''; $bit = 0; $ch = 0; $even = true;
        while (strlen($h) < $len) {
            if ($even) { $m = ($lo[0] + $lo[1]) / 2; if ($lng >= $m) { $ch |= 16 >> $bit; $lo[0] = $m; } else $lo[1] = $m; }
            else { $m = ($la[0] + $la[1]) / 2; if ($lat >= $m) { $ch |= 16 >> $bit; $la[0] = $m; } else $la[1] = $m; }
            $even = !$even;
            if ($bit < 4) $bit++; else { $h .= $b32[$ch]; $bit = 0; $ch = 0; }
        }
        return $h;
    }

    /** Metres between two points. */
    public static function metres(float $a, float $b, float $c, float $d): float
    {
        $r = 6371000; $p1 = deg2rad($a); $p2 = deg2rad($c); $dp = deg2rad($c - $a); $dl = deg2rad($d - $b);
        $x = sin($dp / 2) ** 2 + cos($p1) * cos($p2) * sin($dl / 2) ** 2;
        return 2 * $r * atan2(sqrt($x), sqrt(1 - $x));
    }

    /** A listing's keys written (on create, edit, and by the recheck for rows without them). */
    public static function writeKeys(PDO $pdo, int $id): void
    {
        if (!self::ready($pdo) || $id <= 0) return;
        try {
            $l = self::load($pdo, [$id])[$id] ?? null;
            if (!$l) return;
            $ph = self::phoneKey($l['phone']); $nm = self::nameKey($l['name']);
            $a = [$ph ?: null, $nm ?: null, self::addrKey($l['address']) ?: null, self::geohash($l['lat'], $l['lng']) ?: null];
            // the database guard's value (unique once the twins are cleared): only a live listing with a phone and a name holds one
            $live = !$l['hidden'] && $ph !== '' && $nm !== '' ? mb_substr($l['zip'] . ':' . $ph . ':' . mb_substr($nm, 0, 80), 0, 100) : null;
            try { $pdo->prepare('UPDATE entities SET ident_phone = ?, ident_name = ?, ident_addr = ?, ident_geo = ?, ident_live = ?, ident_at = UTC_TIMESTAMP() WHERE id = ?')->execute(array_merge($a, [$live, $id])); }
            catch (PDOException $x) {
                if ((string) $x->getCode() !== '23000') throw $x;
                // the guard caught a twin the check let through (two workers past the lock's wait): written without it, and to the engine
                $pdo->prepare('UPDATE entities SET ident_phone = ?, ident_name = ?, ident_addr = ?, ident_geo = ?, ident_live = NULL, ident_at = UTC_TIMESTAMP() WHERE id = ?')->execute(array_merge($a, [$id]));
                $o = $pdo->prepare('SELECT id FROM entities WHERE ident_live = ? AND id <> ?'); $o->execute([$live, $id]); $other = (int) $o->fetchColumn();
                if ($other) { require_once __DIR__ . '/EngineCase.php'; EngineCase::raise($pdo, 'identity', 'pair:' . min($id, $other) . ':' . max($id, $other), 'The database guard found "' . $l['name'] . '" listed twice (#' . $other . ' and #' . $id . ')', ['a' => $other, 'b' => $id]); }
            }
        } catch (Throwable $x) { error_log('identity keys #' . $id . ': ' . $x->getMessage()); }
    }

    /** Keys for a ZIP's listings that have none yet (so a check never misses a row older than the keys). */
    public static function ensureKeys(PDO $pdo, string $zip): void
    {
        if (!self::ready($pdo) || $zip === '') return;
        $st = $pdo->prepare("SELECT id FROM entities WHERE entity_type = 'merchant' AND primary_zip = ? AND ident_at IS NULL LIMIT 3000");
        $st->execute([$zip]);
        foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $id) self::writeKeys($pdo, (int) $id);
    }

    // ---- candidates ------------------------------------------------------------------------------------------------

    /**
     * A candidate from any shape: ['name', 'address', 'zip', 'phone', 'website', 'lat', 'lng'] or a crawler find
     * (['name', 'where' => [...], 'actions' => [...], 'geo' => [...]]).
     */
    public static function cand(array $c): array
    {
        if (isset($c['where']) || isset($c['actions'])) return $c;
        return ['name' => (string) ($c['name'] ?? ''), 'where' => ['address' => (string) ($c['address'] ?? ''), 'zip' => substr(trim((string) ($c['zip'] ?? '')), 0, 5), 'city' => (string) ($c['city'] ?? $c['town'] ?? '')],
                'actions' => ['phone' => (string) ($c['phone'] ?? ''), 'website' => (string) ($c['website'] ?? '')],
                'geo' => ['latitude' => $c['lat'] ?? $c['latitude'] ?? null, 'longitude' => $c['lng'] ?? $c['longitude'] ?? null]];
    }

    /** Listings by id with what the check reads: name, phone, address, ZIP, website, other names, point, claimed, a person's. */
    public static function load(PDO $pdo, array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if (!$ids) return [];
        $out = [];
        foreach (array_chunk($ids, 500) as $chunk) {
            $in = implode(',', $chunk);
            foreach ($pdo->query("SELECT id, name, primary_zip, latitude, longitude, status, is_suppressed, created_at, created_by_type, updated_by_type FROM entities WHERE id IN ($in)")->fetchAll(PDO::FETCH_ASSOC) as $e)
                $out[(int) $e['id']] = ['id' => (int) $e['id'], 'name' => (string) $e['name'], 'zip' => substr(trim((string) $e['primary_zip']), 0, 5), 'lat' => $e['latitude'] !== null ? (float) $e['latitude'] : null,
                    'lng' => $e['longitude'] !== null ? (float) $e['longitude'] : null, 'claimed' => !in_array((string) $e['status'], ['unclaimed', ''], true), 'hidden' => (int) $e['is_suppressed'] === 1,
                    'created' => (string) $e['created_at'], 'by' => (string) $e['created_by_type'], 'phone' => '', 'address' => '', 'website' => '', 'aka' => [], 'person' => in_array((string) $e['created_by_type'], ['owner', 'admin', 'user', 'staff'], true) || in_array((string) ($e['updated_by_type'] ?? ''), ['owner', 'admin', 'user', 'staff'], true), 'same_as' => 0];
            foreach ($pdo->query("SELECT entity_id, meta_key, meta_value, source_type, is_locked FROM entity_metadata WHERE entity_id IN ($in) AND meta_key IN ('phone','address','website','aka','same_as')")->fetchAll(PDO::FETCH_ASSOC) as $m) {
                $id = (int) $m['entity_id']; if (!isset($out[$id])) continue;
                $v = json_decode((string) $m['meta_value'], true); if ($v === null) $v = (string) $m['meta_value'];
                if ($m['meta_key'] === 'aka') { $out[$id]['aka'] = array_values(array_filter((array) $v, 'is_string')); continue; }
                if ($m['meta_key'] === 'same_as') { $out[$id]['same_as'] = (int) (is_array($v) ? ($v['id'] ?? 0) : 0); continue; }
                $out[$id][$m['meta_key']] = is_array($v) ? (string) ($v['value'] ?? $v['line'] ?? '') : (string) $v;
                if ((int) $m['is_locked'] === 1 || in_array((string) $m['source_type'], ['admin', 'owner', 'user'], true)) $out[$id]['person'] = true;
            }
            // sm-zip-centre-point (move 1303): a point that is only its ZIP's middle is no point to the identity check
            // ('approx' says it was one), so relate() never reads two ZIP centres as near and the recheck's candidate carries none
            try {
                foreach ($chunk as $id) if (isset($out[$id]) && self::zipCentre($pdo, $out[$id]['zip'], $out[$id]['lat'], $out[$id]['lng'])) { $out[$id]['lat'] = null; $out[$id]['lng'] = null; $out[$id]['approx'] = true; }
            } catch (Throwable $x) {
                error_log('identity zip centre: ' . $x->getMessage());
                try { require_once __DIR__ . '/SupportIntake.php'; SupportIntake::receive('system', ['id' => 'identity-zip-centre', 'what' => 'The identity check could not tell whether a listing\'s point is only its ZIP\'s middle', 'component' => 'data/identity',
                    'detail' => mb_substr($x->getMessage(), 0, 240) . '. Next: the CTO reads zip_coordinates; until then the points are read as stored, and no merge by code clears a pair on one (publicPlace holds when it cannot read them).'], $pdo); } catch (Throwable $y) {}   // FAILURE-IS-A-TICKET: one id, one ticket
            }
        }
        return $out;
    }

    /** Candidate ids for a find, read fresh: its ZIP, its phone anywhere, its point's neighbourhood (geohash 6). */
    public static function candidateIds(PDO $pdo, array $c, array $exclude = [], bool $readOnly = false): array
    {
        $zip = substr(trim((string) ($c['where']['zip'] ?? '')), 0, 5);
        $phone = self::phoneKey((string) ($c['actions']['phone'] ?? ''));
        $gh = self::geohash(isset($c['geo']['latitude']) && $c['geo']['latitude'] !== '' ? (float) $c['geo']['latitude'] : null, isset($c['geo']['longitude']) && $c['geo']['longitude'] !== '' ? (float) $c['geo']['longitude'] : null, 6);
        $ids = [];
        $q = function (string $sql, array $a) use ($pdo, &$ids) { $st = $pdo->prepare($sql); $st->execute($a); foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $i) $ids[(int) $i] = true; };
        // $readOnly writes nothing (no keys for a ZIP's unkeyed listings, so no guard step either): the ledger's preview (CTO 1524 (2))
        if ($zip !== '') { if (!$readOnly) self::ensureKeys($pdo, $zip); $q("SELECT id FROM entities WHERE entity_type = 'merchant' AND primary_zip = ?", [$zip]); }
        if (self::ready($pdo)) {
            if ($phone !== '') $q("SELECT id FROM entities WHERE entity_type = 'merchant' AND ident_phone = ?", [$phone]);
            if ($gh !== '') $q("SELECT id FROM entities WHERE entity_type = 'merchant' AND ident_geo LIKE ?", [$gh . '%']);
        } elseif ($phone !== '') {   // before the keys' database update: the phone's digits in the stored value
            $st = $pdo->prepare("SELECT entity_id, meta_value FROM entity_metadata WHERE meta_key = 'phone' AND meta_value LIKE ?");
            $st->execute(['%' . substr($phone, -4) . '%']);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) if (self::phoneKey((string) (json_decode((string) $r['meta_value'], true) ?? $r['meta_value'])) === $phone) $ids[(int) $r['entity_id']] = true;
        }
        foreach ($exclude as $x) unset($ids[(int) $x]);
        return array_keys($ids);
    }

    /** How many listings share a phone (a main line when more than the setting). */
    public static function phoneShare(PDO $pdo, string $phone): int
    {
        if ($phone === '' || !self::ready($pdo)) return 0;
        $st = $pdo->prepare("SELECT COUNT(*) FROM entities WHERE entity_type = 'merchant' AND is_suppressed = 0 AND ident_phone = ?"); $st->execute([$phone]);
        return (int) $st->fetchColumn();
    }

    /**
     * One candidate against one listing: AutoImport::relationTo with the tuned rules (its geo and main-line inputs).
     * 'held' (Guard 1287, Release & QA 1291): one name inside the other, not cleared ($cleared true only from resolve(),
     * after publicPlace read no public place, no nation's land and a point): live's kind kept, never promoted, never exact.
     */
    public static function relate(array $c, array $l, bool $mainLine = false, ?bool $cleared = null): array
    {
        require_once __DIR__ . '/crawler/AutoImport.php';
        $name = $l['name']; $best = AutoImport::sameName((string) ($c['name'] ?? ''), $name);
        foreach ($l['aka'] as $a) if (($x = AutoImport::sameName((string) ($c['name'] ?? ''), $a)) > $best) { $best = $x; $name = $a; }
        $geo = ['lat' => $l['lat'], 'lng' => $l['lng'], 'main_line' => $mainLine];
        $r = AutoImport::relationTo($c, $name, $l['phone'], $l['address'], $l['zip'], $l['website'], $geo);
        $r['name_key'] = self::nameKey((string) ($c['name'] ?? '')) !== '' && self::nameKey((string) ($c['name'] ?? '')) === self::nameKey($name);
        $r['addr_key'] = ($k = self::addrKey((string) ($c['where']['address'] ?? ''))) !== '' && $k === self::addrKey($l['address']);
        $r['zip'] = substr(trim((string) ($c['where']['zip'] ?? '')), 0, 5) === $l['zip'];
        // #339 r2: the same name written another way, at the same phone (not a main line), at the same address key or
        // within branch_m: the same business, exact; another street number with another phone or far apart stays a branch
        $sq = false; $how = ''; $inside = false; $nation = false;
        foreach (array_merge([$l['name']], $l['aka']) as $n) {
            $h = self::squashHow((string) ($c['name'] ?? ''), (string) $n);
            if ($h === 'inside') $inside = true;
            // a nation's government and its own parts are never one by containment (decisions/0066, Guard move 1270)
            if ($h === 'inside' && (self::nationName((string) ($c['name'] ?? '')) || self::nationName((string) $n))) { $h = ''; $nation = true; }
            if ($h !== '' && ($how === '' || $h === 'equal')) { $sq = true; $how = $h; }
            if ($how === 'equal') break;
        }
        $lat = $c['geo']['latitude'] ?? null; $lng = $c['geo']['longitude'] ?? null;
        $near = isset($l['lat'], $l['lng']) && is_numeric($lat) && is_numeric($lng) && (float) $lat != 0.0
            && self::metres((float) $lat, (float) $lng, (float) $l['lat'], (float) $l['lng']) <= self::setting(null, 'branch_m');
        $phone = ($p = self::phoneKey((string) ($c['actions']['phone'] ?? ''))) !== '' && $p === self::phoneKey($l['phone']);
        $r['squash'] = $sq && $phone && !$mainLine && ($r['addr_key'] || self::addrLoose((string) ($c['where']['address'] ?? ''), $l['address']) || $near);
        $r['squash_how'] = $r['squash'] ? $how : '';
        // Guard move 1287, Release & QA move 1291: one name inside the other, not cleared (resolve() reads publicPlace false
        // and passes $cleared; never for a nation's own parts), is held: r2's squashed rule promotes it only to 'maybe', and
        // a kind live already gives stays live's (AutoImport::relationTo: 'same' or 'covered' still attach an import to the listing, so no duplicate
        // is made), but a held pair is never exact (never merged by itself; beforeShow and the recheck queue it).
        // One name key (Guardian Flights / Guardian Flight LLC) is one name, not containment.
        $r['held'] = $inside && $how !== 'equal' && !$r['name_key'] && ($cleared !== true || $nation) && ($r['squash'] || in_array($r['kind'], ['same', 'covered'], true));   // only a pair something would match
        if ($r['held']) {   // what only r2's squashed rule would match is 'maybe' (found, to the identity queue), not 'same'
            if ($r['squash'] && !in_array($r['kind'], ['same', 'covered'], true)) $r['kind'] = 'maybe';
            $r['squash'] = false; $r['squash_how'] = '';
        }
        if ($r['squash']) { $r['kind'] = 'same'; $r['phone'] = true; }
        return $r;
    }

    /** The pairs a person (or an Undo) called different: [otherId => true] for one listing. */
    public static function differentFrom(PDO $pdo, int $id): array
    {
        if (!self::ready($pdo) || $id <= 0) return [];
        $st = $pdo->prepare("SELECT a_id, b_id FROM identity_pairs WHERE verdict = 'different' AND (a_id = ? OR b_id = ?)"); $st->execute([$id, $id]);
        $out = []; foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $p) $out[(int) $p['a_id'] === $id ? (int) $p['b_id'] : (int) $p['a_id']] = true;
        return $out;
    }

    /**
     * The check. Returns ['kind' => 'new'|'same'|'covered'|'maybe', 'id' => the listing it is (0 for new), 'exact' => an
     * exact twin (§12: merges by itself), 'why', 'hits' => every candidate that isn't another business, best first].
     * $opt: 'exclude' => ids (the listing itself), 'different' => ids a person called different now, 'self' => the
     * listing's own id (its recorded "different" pairs are read).
     */
    public static function resolve(PDO $pdo, array $cand, array $opt = []): array
    {
        $c = self::cand($cand);
        $self = (int) ($opt['self'] ?? 0);
        $skip = array_flip(array_map('intval', (array) ($opt['different'] ?? [])));
        if ($self) $skip += self::differentFrom($pdo, $self);
        $ids = self::candidateIds($pdo, $c, array_merge((array) ($opt['exclude'] ?? []), $self ? [$self] : []), !empty($opt['read_only']));   // 'read_only' => true: writes nothing (the ledger's preview)
        $phone = self::phoneKey((string) ($c['actions']['phone'] ?? ''));
        $main = $phone !== '' && self::phoneShare($pdo, $phone) > self::setting($pdo, 'main_line');
        $hits = [];
        foreach (self::load($pdo, $ids) as $id => $l) {
            if (isset($skip[$id])) continue;
            if ($l['hidden'] && $l['same_as']) continue;   // already merged into another: its keep answers for it
            $r = self::relate($c, $l, $main);
            if ($r['held'] && !self::publicPlace($pdo, [$id, $self], $c)) $r = self::relate($c, $l, $main, true);   // containment cleared: neither a public place nor on a nation's land, with a point read (Guard 1287)
            if (!in_array($r['kind'], ['same', 'covered', 'maybe'], true)) continue;
            $exact = self::exact($r, $pdo, $r['held']);
            $hits[] = ['id' => $id, 'kind' => $r['kind'], 'exact' => $exact, 'held' => $r['held'], 'score' => $r['name'], 'claimed' => $l['claimed'], 'person' => $l['person'], 'hidden' => $l['hidden'], 'created' => $l['created'],
                       'why' => implode(', ', array_filter([$r['phone'] ? 'same phone' : '', $r['addr'] ? 'same street address' : '', !empty($r['site']) ? 'same website' : '', $r['zip'] ? 'same ZIP' : '', !empty($r['squash']) ? 'the same name written another way' : (int) round($r['name'] * 100) . '% of the name', $r['held'] ? 'one name inside the other, held for our team (a public place, a nation\'s land, or no point to clear it)' : ''])), 'name' => $l['name']];
        }
        $rank = ['same' => 0, 'covered' => 1, 'maybe' => 2];
        usort($hits, fn ($a, $b) => [$rank[$a['kind']], !$a['exact'], $a['hidden'], !$a['claimed'], $a['created'], $a['id']] <=> [$rank[$b['kind']], !$b['exact'], $b['hidden'], !$b['claimed'], $b['created'], $b['id']]);
        if (!$hits) return ['kind' => 'new', 'id' => 0, 'exact' => false, 'why' => 'Nothing listed matches it.', 'hits' => []];
        $h = $hits[0];
        return ['kind' => $h['kind'], 'id' => $h['id'], 'exact' => $h['exact'], 'why' => ($h['kind'] === 'same' ? 'The same business as' : ($h['kind'] === 'covered' ? 'Covered by' : 'May be')) . ' "' . $h['name'] . '" (#' . $h['id'] . '): ' . $h['why'], 'hits' => $hits];
    }

    // ---- the lock ----------------------------------------------------------------------------------------------------

    /** Runs $fn holding the identity lock for a ZIP (or a phone): two workers can't both make it. */
    public static function locked(PDO $pdo, string $zip, callable $fn)
    {
        $name = 'tv_ident:' . (preg_replace('/[^0-9a-z]/i', '', $zip) ?: 'none');
        $got = false;
        for ($try = 0; $try < 2 && !$got; $try++) {
            try { $st = $pdo->prepare('SELECT GET_LOCK(?, ?)'); $st->execute([$name, (int) self::setting(null, 'lock_wait')]); $got = (int) $st->fetchColumn() === 1; } catch (Throwable) { break; }
        }
        if (!$got) error_log('identity lock ' . $name . ': not taken, writing anyway after its retry');
        try { return $fn(); }
        finally { if ($got) try { $pdo->prepare('SELECT RELEASE_LOCK(?)')->execute([$name]); } catch (Throwable) {} }
    }

    // ---- within a batch (§3.1) ---------------------------------------------------------------------------------------

    /**
     * A load's finds grouped by identity key into one find with all their sources (one operator's two NPI records at one
     * base arrive as one find with two sources). Groups the rules call another location or a provider stay apart.
     * Each find: the crawler's shape; 'sources' (list) is merged, empty fields filled from the others.
     */
    public static function fold(array $finds): array
    {
        $out = [];
        foreach ($finds as $f) {
            $c = self::cand($f);
            $joined = false;
            foreach ($out as $i => $o) {
                $l = ['name' => (string) ($o['name'] ?? ''), 'phone' => (string) ($o['actions']['phone'] ?? ''), 'address' => (string) ($o['where']['address'] ?? ''), 'zip' => substr(trim((string) ($o['where']['zip'] ?? '')), 0, 5),
                      'website' => (string) ($o['actions']['website'] ?? ''), 'aka' => [], 'lat' => isset($o['geo']['latitude']) && $o['geo']['latitude'] !== '' ? (float) $o['geo']['latitude'] : null, 'lng' => isset($o['geo']['longitude']) && $o['geo']['longitude'] !== '' ? (float) $o['geo']['longitude'] : null];
                $r = self::relate($c, $l);
                if ($r['kind'] !== 'same') continue;
                $a = (array) ($o['sources'] ?? (isset($o['source']) ? [$o['source']] : [])); $b = (array) ($c['sources'] ?? (isset($c['source']) ? [$c['source']] : []));
                if ($a && !array_is_list_($a)) { foreach ($b as $f => $urls) $a[$f] = array_values(array_unique(array_merge((array) ($a[$f] ?? []), (array) $urls))); $out[$i]['sources'] = $a; }   // fact => [urls]
                else $out[$i]['sources'] = array_values(array_merge($a, $b));
                if (isset($c['source'])) $out[$i]['also'][] = $c['source'];   // each folded record's own source (an NPI each), kept
                $out[$i]['corroboration'] = array_values(array_merge((array) ($o['corroboration'] ?? []), (array) ($c['corroboration'] ?? [])));
                foreach (['where' => ['address', 'city', 'state', 'zip'], 'actions' => ['phone', 'website', 'email'], 'geo' => ['latitude', 'longitude']] as $g => $ks)
                    foreach ($ks as $k) if ((string) ($out[$i][$g][$k] ?? '') === '' && (string) ($c[$g][$k] ?? '') !== '') $out[$i][$g][$k] = $c[$g][$k];
                $out[$i]['folded'] = (int) ($out[$i]['folded'] ?? 1) + 1;
                $joined = true; break;
            }
            if (!$joined) $out[] = $c;
        }
        return $out;
    }

    // ---- pairs --------------------------------------------------------------------------------------------------------

    public static function pair(PDO $pdo, int $a, int $b, string $verdict, string $why, int $uid = 0, string $by = 'system'): void
    {
        if (!self::ready($pdo) || $a <= 0 || $b <= 0 || $a === $b) return;
        [$x, $y] = $a < $b ? [$a, $b] : [$b, $a];
        $pdo->prepare('INSERT INTO identity_pairs (a_id, b_id, verdict, why, by_user, by_kind, at) VALUES (?, ?, ?, ?, ?, ?, UTC_TIMESTAMP())
                       ON DUPLICATE KEY UPDATE verdict = IF(verdict = \'different\' AND VALUES(by_kind) <> \'person\', verdict, VALUES(verdict)), why = VALUES(why), by_user = VALUES(by_user), by_kind = VALUES(by_kind), at = VALUES(at)')
            ->execute([$x, $y, $verdict, mb_substr($why, 0, 500), $uid ?: null, $by]);
    }

    /** A person's "a different business": on the pair for good (R11). */
    public static function different(PDO $pdo, int $a, int $b, int $uid, string $why = 'A person said they are different businesses'): void
    {
        self::pair($pdo, $a, $b, 'different', $why, $uid, 'person');
    }

    public static function verdict(PDO $pdo, int $a, int $b): ?string
    {
        if (!self::ready($pdo)) return null;
        [$x, $y] = $a < $b ? [$a, $b] : [$b, $a];
        $st = $pdo->prepare('SELECT verdict FROM identity_pairs WHERE a_id = ? AND b_id = ?'); $st->execute([$x, $y]);
        $v = $st->fetchColumn();
        return $v === false ? null : (string) $v;
    }

    // ---- merging (§6.1: which stays, what folds in, the old id, logged with Undo) -----------------------------------

    /** Which of two stays: the most evidence (independent sources, then confidence), then the oldest, then the most views. */
    public static function keeper(PDO $pdo, int $a, int $b): array
    {
        $ev = function (int $id) use ($pdo): array {
            $src = 0; $conf = 0; $views = 0;
            try { $st = $pdo->prepare('SELECT COUNT(DISTINCT s.url) FROM ' . Database::t('identity_facts') . ' f JOIN ' . Database::t('identity_fact_sources') . " s ON s.fact_id = f.id WHERE f.record_kind = 'listing' AND f.record_id = ?"); $st->execute([$id]); $src = (int) $st->fetchColumn(); } catch (Throwable) {}
            try { $st = $pdo->prepare('SELECT score FROM listing_confidence WHERE entity_id = ?'); $st->execute([$id]); $conf = (int) $st->fetchColumn(); } catch (Throwable) {}
            try { $st = $pdo->prepare("SELECT COALESCE(SUM(n), 0) FROM platform_counts WHERE metric = 'view' AND k = ?"); $st->execute(['listing:' . $id]); $views = (int) $st->fetchColumn(); } catch (Throwable) {}
            return [$src, $conf, -$id, $views];
        };
        return $ev($a) >= $ev($b) ? [$a, $b] : [$b, $a];
    }

    /** Every column (both databases) that holds a listing's id: [[schema, table, column, pk columns]]. */
    public static function refColumns(PDO $pdo): array
    {
        static $cols = null;
        if ($cols !== null) return $cols;
        require_once __DIR__ . '/staging-tables.php';
        $schemas = [(string) $pdo->query('SELECT DATABASE()')->fetchColumn()];
        try { [$adb] = Database::realmConfig('admin'); if ($adb && !in_array($adb, $schemas, true) && Database::mainCanSee($adb)) $schemas[] = $adb; } catch (Throwable) {}
        $cols = [];
        foreach ($schemas as $sc) {
            $st = $pdo->prepare("SELECT TABLE_NAME, COLUMN_NAME, DATA_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ?"); $st->execute([$sc]);
            $pks = [];
            $pk = $pdo->prepare("SELECT TABLE_NAME, COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = ? AND CONSTRAINT_NAME = 'PRIMARY' ORDER BY ORDINAL_POSITION"); $pk->execute([$sc]);
            foreach ($pk->fetchAll(PDO::FETCH_ASSOC) as $r) $pks[$r['TABLE_NAME']][] = $r['COLUMN_NAME'];
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $t = (string) $r['TABLE_NAME']; $col = (string) $r['COLUMN_NAME'];
                if (in_array($t, ['entities', 'entity_metadata', 'identity_pairs', 'identity_merges', 'listing_claims'], true) || str_starts_with($t, 'stg_')) continue;
                if (StagingTables::refOf($t, $col, (string) $r['DATA_TYPE']) !== 'entities') continue;
                $cols[] = [$sc, $t, $col, $pks[$t] ?? []];
            }
        }
        return $cols;
    }

    /**
     * The drop folds into the keep. Both must be unclaimed with nothing a person entered, unless $person (a person's Merge
     * from the queue, who chose which stays). Returns the ledger id. Never deletes: the drop is hidden with `same_as`.
     */
    public static function merge(PDO $pdo, int $keep, int $drop, string $why, int $uid = 0, string $by = 'system', bool $person = false, int $run = 0): int
    {
        if (!self::ready($pdo)) throw new RuntimeException('The identity check\'s database update hasn\'t run yet.');
        if ($keep === $drop || $keep <= 0 || $drop <= 0) throw new InvalidArgumentException('Choose two listings.');
        $L = self::load($pdo, [$keep, $drop]);
        if (!isset($L[$keep], $L[$drop])) throw new InvalidArgumentException('One of the two listings is gone.');
        if ($L[$drop]['claimed']) throw new InvalidArgumentException($L[$drop]['name'] . ' is managed by its owner, so it can\'t be the one hidden. Keep it instead.');
        if (!$person && ($L[$keep]['claimed'] || $L[$keep]['person'] || $L[$drop]['person'])) throw new InvalidArgumentException('A claimed listing or a person\'s entry: the identity queue decides, never the engine by itself.');
        if (self::verdict($pdo, $keep, $drop) === 'different') throw new InvalidArgumentException('A person said these are different businesses.');
        $moved = ['meta' => [], 'rows' => [], 'counts' => [], 'text' => [], 'was_hidden' => $L[$drop]['hidden']];
        $pdo->beginTransaction();
        try {
            // facts: gaps only (R4): a key the keep lacks is copied (the drop keeps its own row for an exact Undo)
            $have = array_flip($pdo->query('SELECT meta_key FROM entity_metadata WHERE entity_id = ' . $keep)->fetchAll(PDO::FETCH_COLUMN));
            $ins = $pdo->prepare('INSERT INTO entity_metadata (entity_id, meta_key, meta_value, source_type, is_locked, created_at, updated_at) SELECT ?, meta_key, meta_value, source_type, 0, NOW(), NOW() FROM entity_metadata WHERE entity_id = ? AND meta_key = ?');
            foreach ($pdo->query('SELECT meta_key FROM entity_metadata WHERE entity_id = ' . $drop)->fetchAll(PDO::FETCH_COLUMN) as $k) {
                if (isset($have[$k]) || in_array($k, ['same_as', 'aka', 'geocode', 'claim', 'closed'], true)) continue;
                if (in_array($k, ['description', 'hours'], true) && !$person) {   // the pause (2026-11-28): held for Review, not copied
                    require_once __DIR__ . '/crawler/AutoImport.php';
                    if (AutoImport::pausedWhy() !== null) {
                        $v = $pdo->prepare('SELECT meta_value FROM entity_metadata WHERE entity_id = ? AND meta_key = ?'); $v->execute([$drop, $k]);
                        $raw = (string) $v->fetchColumn(); $d = json_decode($raw, true) ?? $raw;   // a value that isn't JSON is held as it is
                        AutoImport::holdForReview($pdo, $keep, [$k => $d], 'crawler-identity-merge-paused', 'Its twin #' . $drop . ' (merged into it) has');
                        continue;
                    }
                }
                $ins->execute([$keep, $drop, $k]); $moved['meta'][] = $k;
            }
            // the drop's name kept as another name (0084)
            require_once __DIR__ . '/Aliases.php';
            try { Aliases::add($pdo, $keep, [$L[$drop]['name']], 'ai_crawler'); $moved['aka'] = $L[$drop]['name']; } catch (Throwable) {}
            // every row that points at the drop: moved where the keep has none (a unique key keeps the keep's)
            foreach (self::refColumns($pdo) as [$sc, $t, $col, $pk]) {
                $T = '`' . $sc . '`.`' . $t . '`';
                if ($pk === ['id'] || (count($pk) === 1 && $pk[0] !== $col)) {
                    $k0 = $pk[0];
                    $ids = $pdo->query("SELECT `$k0` FROM $T WHERE `$col` = $drop")->fetchAll(PDO::FETCH_COLUMN);
                    if (!$ids) continue;
                    $ok = [];
                    $up = $pdo->prepare("UPDATE IGNORE $T SET `$col` = ? WHERE `$k0` = ? AND `$col` = ?");
                    foreach ($ids as $i) { $up->execute([$keep, $i, $drop]); if ($up->rowCount()) $ok[] = $i; }
                    if ($ok) $moved['rows'][] = [$sc, $t, $col, $k0, $ok];
                } elseif ($pk && in_array($col, $pk, true)) {
                    $other = array_values(array_diff($pk, [$col]));
                    if (!$other) continue;   // the id is the whole key (one row per listing): the keep's stays
                    $sel = implode(', ', array_map(fn ($x) => "`$x`", $other));
                    $rows = $pdo->query("SELECT $sel FROM $T WHERE `$col` = $drop")->fetchAll(PDO::FETCH_ASSOC);
                    $ok = [];
                    $where = implode(' AND ', array_map(fn ($x) => "`$x` = ?", $other));
                    $up = $pdo->prepare("UPDATE IGNORE $T SET `$col` = ? WHERE `$col` = ? AND $where");
                    foreach ($rows as $r) { $up->execute(array_merge([$keep, $drop], array_values($r))); if ($up->rowCount()) $ok[] = $r; }
                    if ($ok) $moved['rows'][] = [$sc, $t, $col, $other, $ok];
                }
            }
            // views and counts add up (platform_counts' k = listing:<id>)
            try {
                $rows = $pdo->query("SELECT day, metric, n, visits FROM platform_counts WHERE k = 'listing:$drop'")->fetchAll(PDO::FETCH_ASSOC);
                $add = $pdo->prepare("INSERT INTO platform_counts (day, metric, k, n, visits) VALUES (?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE n = n + VALUES(n), visits = visits + VALUES(visits)");
                foreach ($rows as $r) $add->execute([$r['day'], $r['metric'], 'listing:' . $keep, (int) $r['n'], (int) $r['visits']]);
                if ($rows) $moved['counts'] = $rows;
            } catch (Throwable) {}
            // guide and content links (content_tags.ref = entity:<id>)
            try {
                $ids = $pdo->query("SELECT id FROM content_tags WHERE ref = 'entity:$drop'")->fetchAll(PDO::FETCH_COLUMN);
                if ($ids) { $pdo->exec("UPDATE content_tags SET ref = 'entity:$keep' WHERE id IN (" . implode(',', array_map('intval', $ids)) . ')'); $moved['text'][] = ['content_tags', 'ref', 'entity:', $ids]; }
            } catch (Throwable) {}
            $pdo->prepare("UPDATE entities SET is_suppressed = 1, updated_at = NOW() WHERE id = ?")->execute([$drop]);
            $pdo->prepare("INSERT INTO entity_metadata (entity_id, meta_key, meta_value, source_type, is_locked, created_at, updated_at) VALUES (?, 'same_as', ?, 'admin', 1, NOW(), NOW())
                           ON DUPLICATE KEY UPDATE meta_value = VALUES(meta_value), updated_at = NOW()")
                ->execute([$drop, json_encode(['id' => $keep, 'at' => date('Y-m-d'), 'by' => $uid, 'how' => 'identity: ' . mb_substr($why, 0, 120)], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)]);
            $pdo->prepare('INSERT INTO identity_merges (keep_id, drop_id, why, by_user, by_kind, run_id, moved, at) VALUES (?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP())')
                ->execute([$keep, $drop, mb_substr($why, 0, 500), $uid ?: null, $by, $run ?: null, json_encode($moved, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)]);
            $mid = (int) $pdo->lastInsertId();
            $pdo->commit();
        } catch (Throwable $x) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $x; }
        self::pair($pdo, $keep, $drop, 'same', $why, $uid, $person ? 'person' : 'system');
        if (!$person) self::closeStep($pdo, $keep, $drop);   // sm-merge-closes-step (move 1357): no step left asking about a pair already merged
        Identity::mergeInto($pdo, $drop, $keep);   // the drop's evidence joins the keep's identity (R11)
        self::reindex($pdo, $keep, $drop);
        return $mid;
    }

    /**
     * A merge by code answers the identity step open for the same pair, if there is one (the database guard's, a hold's, a
     * claimed listing's), so the queue never asks about a pair already merged (sm-merge-closes-step, move 1357). A person's
     * Merge from the queue closes its own step (EngineCase::pulseDo). Undo is in Data cleanup's identity ledger.
     */
    private static function closeStep(PDO $pdo, int $a, int $b): void
    {
        try {
            require_once __DIR__ . '/EngineCase.php';
            if (!EngineCase::ready($pdo)) return;
            $s = EngineCase::find($pdo, 'identity', 'pair:' . min($a, $b) . ':' . max($a, $b));
            if ($s && $s['status'] === 'open') EngineCase::done($pdo, (int) $s['id'], 'Merged by the identity check: the same business listed twice. Undo is in Data cleanup\'s identity ledger.');
        } catch (Throwable $x) {
            error_log('identity close step: ' . $x->getMessage());
            try { require_once __DIR__ . '/SupportIntake.php'; SupportIntake::receive('system', ['id' => 'identity-close-step', 'what' => 'A merge by the identity check could not answer the pair\'s open step', 'component' => 'data/identity',
                'detail' => mb_substr($x->getMessage(), 0, 240) . '. Next: the CTO checks engine_steps; the merge stands (with its Undo), and the step stays open until a person answers it.'], $pdo); } catch (Throwable $y) {}   // FAILURE-IS-A-TICKET: one id, one ticket
        }
    }

    /**
     * A merge undone exactly; the pair is recorded "not the same", never merged again (§6.1). With $then 'queue' (the
     * #927 check, audit927), the pair goes to the identity queue instead: nobody has said they are two businesses, so
     * our team decides, and the listing the merge hid stays hidden until they answer.
     */
    public static function undo(PDO $pdo, int $mergeId, int $uid, string $by = 'person', string $then = 'different'): array
    {
        $st = $pdo->prepare('SELECT * FROM identity_merges WHERE id = ?'); $st->execute([$mergeId]);
        $m = $st->fetch(PDO::FETCH_ASSOC);
        if (!$m) throw new InvalidArgumentException('That merge isn\'t in the ledger.');
        if ($m['undone_at'] !== null) throw new InvalidArgumentException('That merge was already undone.');
        $keep = (int) $m['keep_id']; $drop = (int) $m['drop_id']; $mv = json_decode((string) $m['moved'], true) ?: [];
        $pdo->beginTransaction();
        try {
            $del = $pdo->prepare('DELETE FROM entity_metadata WHERE entity_id = ? AND meta_key = ? AND is_locked = 0');
            foreach ((array) ($mv['meta'] ?? []) as $k) $del->execute([$keep, $k]);
            foreach ((array) ($mv['rows'] ?? []) as [$sc, $t, $col, $k0, $ok]) {
                $T = '`' . $sc . '`.`' . $t . '`';
                if (is_string($k0)) { $up = $pdo->prepare("UPDATE IGNORE $T SET `$col` = ? WHERE `$k0` = ? AND `$col` = ?"); foreach ($ok as $i) $up->execute([$drop, $i, $keep]); }
                else { $where = implode(' AND ', array_map(fn ($x) => "`$x` = ?", $k0)); $up = $pdo->prepare("UPDATE IGNORE $T SET `$col` = ? WHERE `$col` = ? AND $where"); foreach ($ok as $r) $up->execute(array_merge([$drop, $keep], array_values($r))); }
            }
            if (!empty($mv['counts'])) { $sub = $pdo->prepare('UPDATE platform_counts SET n = GREATEST(0, n - ?), visits = GREATEST(0, visits - ?) WHERE day = ? AND metric = ? AND k = ?'); foreach ($mv['counts'] as $r) $sub->execute([(int) $r['n'], (int) $r['visits'], $r['day'], $r['metric'], 'listing:' . $keep]); }
            foreach ((array) ($mv['text'] ?? []) as [$t, $col, $pre, $ids]) if ($ids) $pdo->exec("UPDATE `$t` SET `$col` = '" . $pre . $drop . "' WHERE id IN (" . implode(',', array_map('intval', $ids)) . ')');
            if (!empty($mv['aka'])) try { $a = $pdo->prepare("SELECT meta_value FROM entity_metadata WHERE entity_id = ? AND meta_key = 'aka'"); $a->execute([$keep]); $list = json_decode((string) $a->fetchColumn(), true);
                if (is_array($list)) { $list = array_values(array_filter($list, fn ($x) => $x !== $mv['aka'])); $pdo->prepare("UPDATE entity_metadata SET meta_value = ? WHERE entity_id = ? AND meta_key = 'aka'")->execute([json_encode($list, JSON_UNESCAPED_UNICODE), $keep]); } } catch (Throwable) {}
            $pdo->prepare("DELETE FROM entity_metadata WHERE entity_id = ? AND meta_key = 'same_as'")->execute([$drop]);
            $pdo->prepare('UPDATE entities SET is_suppressed = ?, updated_at = NOW() WHERE id = ?')->execute([!empty($mv['was_hidden']) ? 1 : 0, $drop]);
            $pdo->prepare('UPDATE identity_merges SET undone_at = UTC_TIMESTAMP(), undone_by = ? WHERE id = ?')->execute([$uid ?: null, $mergeId]);
            $pdo->commit();
        } catch (Throwable $x) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $x; }
        if ($then === 'queue') self::pair($pdo, $keep, $drop, 'queue', 'Undone by the identity check: a nation\'s land, a public place or no map point, so our team decides');
        else self::pair($pdo, $keep, $drop, 'different', 'Undone: not the same business', $uid, 'person');
        try { Identity::recompute($pdo, 'listing', $keep); } catch (Throwable) {}
        $shown = !empty($mv['was_hidden']) && $then !== 'queue' ? self::showHeldDrop($pdo, $keep, $drop, $uid) : false;
        self::reindex($pdo, $keep, $drop);
        return ['keep' => $keep, 'drop' => $drop, 'shown' => $shown];
    }

    /**
     * Undo of a merge whose drop was the listing the crawler hid for this pair (#339 r3, sm-undo-hidden): Undo says "two
     * businesses", Keep apart's answer, so it is shown as Keep apart shows it, and any other twin it has becomes a step
     * (beforeShow with a person, which never merges). A listing hidden for another reason, or one whose step for another
     * twin is still open (someone is asked already), stays as it was. Returns whether it was shown.
     */
    private static function showHeldDrop(PDO $pdo, int $keep, int $drop, int $uid): bool
    {
        try {
            require_once __DIR__ . '/EngineCase.php';
            if (!EngineCase::ready($pdo)) return false;
            $st = $pdo->prepare("SELECT ref, status, data FROM engine_steps WHERE kind = 'identity' AND (ref LIKE ? OR ref LIKE ?)");
            $st->execute(['pair:' . $drop . ':%', 'pair:%:' . $drop]);
            $mine = false;
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                if ((int) ((json_decode((string) $r['data'], true) ?: [])['hidden'] ?? 0) !== $drop) continue;
                if ($r['status'] === 'open') return false;   // still asked on another pair: that answer decides
                if ($r['ref'] === 'pair:' . min($keep, $drop) . ':' . max($keep, $drop)) $mine = true;
            }
            if (!$mine) return false;
            $up = $pdo->prepare("UPDATE entities SET is_suppressed = 0, updated_by_type = 'admin', updated_at = NOW() WHERE id = ? AND is_suppressed = 1");
            $up->execute([$drop]);
            if (!$up->rowCount()) return false;
            self::writeKeys($pdo, $drop);
            self::beforeShow($pdo, $drop, true, $uid);
            return true;
        } catch (Throwable $x) {
            error_log('identity undo hidden: ' . $x->getMessage());
            try { require_once __DIR__ . '/SupportIntake.php'; SupportIntake::receive('system', ['id' => 'identity-undo-hidden', 'what' => 'Undoing a merge could not show the listing the crawler had hidden', 'component' => 'data/identity',
                'detail' => mb_substr('Undo of the merge of #' . $drop . ' into #' . $keep . ': ' . $x->getMessage() . '. Next: the CTO checks engine_steps; the listing stays hidden until then, and Keep apart on its step shows it.', 0, 400)], $pdo); } catch (Throwable $y) {}   // one id, one ticket
            return false;
        }
    }

    private static function reindex(PDO $pdo, int ...$ids): void
    {
        if (is_file(__DIR__ . '/SearchIndex.php')) { require_once __DIR__ . '/SearchIndex.php'; try { if (SearchIndex::ready($pdo)) SearchIndex::indexListings($pdo, $ids); } catch (Throwable) {} }
    }

    // ---- un-hiding (§3.1: every Show, Undo, Put back and "Help us find" answer) ---------------------------------------

    /**
     * Before a hidden listing is shown again: the live twin it would duplicate, or null. A machine's un-hide (a "Help us
     * find" answer, a settle) merges into an exact unclaimed twin instead (returns ['merged' => keepId]); a person's
     * un-hide goes ahead and the pair becomes a step of the identity queue (returns ['queued' => otherId]).
     * A held pair (one name inside the other, not cleared) is never exact, so it is never merged here: it is queued. Nor
     * is an exact pair on a nation's land, at a public place or with no point (publicPlace, Guard move 1345).
     */
    public static function beforeShow(PDO $pdo, int $id, bool $person, int $uid = 0): ?array
    {
        if (!self::ready($pdo)) return null;
        $l = self::load($pdo, [$id])[$id] ?? null;
        if (!$l) return null;
        $c = self::cand(['name' => $l['name'], 'address' => $l['address'], 'zip' => $l['zip'], 'phone' => $l['phone'], 'website' => $l['website'], 'lat' => $l['lat'], 'lng' => $l['lng']]);
        $r = self::resolve($pdo, $c, ['self' => $id]);
        $twin = null; foreach ($r['hits'] as $h) if (!$h['hidden'] && (in_array($h['kind'], ['same', 'covered'], true) || !empty($h['held']))) { $twin = $h; break; }   // a held containment pair (Guard 1287) goes to the identity queue too
        if (!$twin) return null;
        // Guard move 1345: equal names are never held by relate(), so a machine's merge also reads publicPlace (a nation's
        // land, a public place, no point anywhere, or a read that can't answer): any of those, and the pair is a step instead
        if (!$person && $twin['exact'] && empty($twin['held']) && !$l['claimed'] && !$l['person'] && !$twin['claimed'] && !$twin['person'] && !self::publicPlace($pdo, [$id, $twin['id']], $c)) {
            try { self::merge($pdo, $twin['id'], $id, 'Shown again as a twin of #' . $twin['id'] . ' (' . $twin['why'] . ')', $uid); return ['merged' => $twin['id']]; } catch (Throwable $x) { error_log('identity beforeShow: ' . $x->getMessage()); }
        }
        require_once __DIR__ . '/EngineCase.php';
        EngineCase::raise($pdo, 'identity', 'pair:' . min($id, $twin['id']) . ':' . max($id, $twin['id']), 'Shown again beside "' . $twin['name'] . '" (#' . $twin['id'] . '): ' . $twin['why'], ['a' => $id, 'b' => $twin['id']]);
        return $person ? ['queued' => $twin['id']] : ['hold' => $twin['id']];
    }

    // ---- the recheck (W2 task `recheck`, §6.1) ------------------------------------------------------------------------

    /** The recheck's task row on the switches (W2), added off; a site task (the plan never hands it to the worker). */
    public static function ensureTask(PDO $pdo, string $task = self::TASK, string $wf = self::WF, string $mode = 'site', string $label = 'Identity recheck',
                                      string $what = 'Live listings checked against each other: exact twins merged, variations vetted, the rest to the identity queue (decisions/0164 §6.1).', int $perRun = 0, int $every = 1440): void
    {
        try {
            $ex = $pdo->prepare('SELECT COUNT(*) FROM crawl_capture_tasks WHERE task = ?'); $ex->execute([$task]);
            if ((int) $ex->fetchColumn()) return;
            $cols = [];
            foreach ($pdo->query('SHOW COLUMNS FROM crawl_capture_tasks')->fetchAll(PDO::FETCH_ASSOC) as $c) $cols[$c['Field']] = $c;
            $on = $task === self::TASK;   // the recheck itself is added on (#339 r3): the master and W2 still decide when it runs
            $want = ['task' => $task, 'wf' => $wf, 'mode' => $mode, 'enabled' => $on ? 1 : 0, 'every_minutes' => $every, 'per_run' => $perRun ?: (int) self::SETTINGS['slice'], 'max_seconds' => $mode === 'site' ? 0 : 600, 'max_fetches' => 0, 'sort' => 90,
                     'label' => $label, 'name' => $label, 'what' => $what];
            if (!$on) $want += ['off_why' => 'Added switched off (Release B): a person switches it on', 'off_at' => gmdate('Y-m-d H:i:s')];
            $row = [];
            foreach ($cols as $f => $c) {
                if (array_key_exists($f, $want)) { $row[$f] = $want[$f]; continue; }
                if ($c['Null'] === 'NO' && $c['Default'] === null && !str_contains((string) $c['Extra'], 'auto_increment')) $row[$f] = preg_match('/int|dec|float|double/i', (string) $c['Type']) ? 0 : (preg_match('/date|time/i', (string) $c['Type']) ? gmdate('Y-m-d H:i:s') : '');
            }
            $f = array_keys($row);
            $pdo->prepare('INSERT IGNORE INTO crawl_capture_tasks (`' . implode('`, `', $f) . '`) VALUES (' . implode(', ', array_fill(0, count($f), '?')) . ')')->execute(array_values($row));
        } catch (Throwable $x) { error_log('identity task ' . $task . ': ' . $x->getMessage()); }
    }

    /** Whether the recheck may run now: the master, W2 and its task on (0163 §9). Null when it may, else why not. */
    public static function off(PDO $pdo): ?string
    {
        require_once __DIR__ . '/Automation.php';
        if (($w = Automation::masterOff($pdo)) !== null) return $w;
        if (($w = Automation::wfOff($pdo, self::WF)) !== null) return $w;
        try { $st = $pdo->prepare('SELECT enabled FROM crawl_capture_tasks WHERE task = ?'); $st->execute([self::TASK]); $on = $st->fetchColumn(); if ($on === false || !(int) $on) return 'The identity recheck (W2) is switched off.'; } catch (Throwable $x) { return 'The task list isn\'t there yet.'; }
        try { require_once __DIR__ . '/Automation.php'; if (($w = Automation::sysAny($pdo, ['master:all', 'wf:' . self::WF, 'task:' . self::TASK])) !== null) return $w; }
        catch (Throwable) { return 'The task list isn\'t there yet.'; }
        return null;
    }

    /**
     * One pass. $ids: the listings a load touched (checked at once); else the daily slice, oldest checked first.
     * Returns ['checked', 'merged', 'vetted', 'queued', 'held' (pairs carried: the town's share for the day merged),
     * 'carried' (the listings those pairs carried), 'why',
     * 'more' (stopped at run_merges, or never-checked listings left past the slice: recheckBacklog runs the next at once)].
     * $towns: merges per ZIP across one job's runs, so the town share (town_pct) holds for the whole job, not each run.
     */
    public static function recheckTick(PDO $pdo, ?array $ids = null, bool $force = false, ?array &$towns = null, string $event = '', float $until = 0.0, ?array &$left = null): array
    {
        $was = self::$busy; self::$busy = true;
        try { return self::recheckRun($pdo, $ids, $force, $towns, $event, $until, $left); } finally { self::$busy = $was; }
    }

    /**
     * An edit or a batch wrote a listing's name, phone, address or ZIP, or a pass sent its pair (R38, #339 r3 part 2b): its
     * recheck runs once, when the request ends (one for every listing the request wrote), not at the next day's run.
     * Never throws; a recheck's own writes don't ask for another.
     */
    public static function touched(PDO $pdo, int $id, string $by = 'edit'): void
    {
        if ($id <= 0 || self::$busy) return;
        self::$pending[$id] = self::$pending[$id] ?? $by;
        if (!self::$hooked) {
            self::$hooked = true;
            register_shutdown_function(function () use ($pdo): void {
                // CTO move 1460 (a): the person's answer is sent first, so the recheck never holds their request (Weather::renewLater)
                if (PHP_SAPI !== 'cli' && self::$pending) { if (function_exists('fastcgi_finish_request')) fastcgi_finish_request(); elseif (function_exists('litespeed_finish_request')) litespeed_finish_request(); }
                self::flush($pdo);
            });
        }
    }

    /** The recheck of what this request wrote (touched()), now: a batch's end calls it; the request's end calls it anyway. */
    public static function flush(PDO $pdo, bool $force = false): ?array
    {
        if (!self::$pending) return null;
        $p = self::$pending; self::$pending = [];
        $by = array_count_values(array_values($p)); arsort($by);
        return self::recheckNow($pdo, array_keys($p), (string) array_key_first($by), $force);
    }

    /**
     * The recheck at once on these listings (an edit, a batch, a pair sent by the live-pairs pass or Data cleanup). Its
     * line is the event ledger ('identity:last_event'), never the daily job's. Listings it can't check now (the recheck
     * off, a failure, past EVENT_MAX or past $seconds, EVENT_SECONDS by default) go first in the next run's line
     * (ident_checked_at cleared), so none is dropped. An event never runs the daily job's offers and unique key, and never
     * raises the time limit (CTO move 1460). $force: run while the switches are off (a person's Run now), as recheckTick's.
     */
    public static function recheckNow(PDO $pdo, array $ids, string $by = 'edit', bool $force = false, ?float $seconds = null): array
    {
        $until = microtime(true) + max(0.0, $seconds ?? self::EVENT_SECONDS);
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        $out = ['checked' => 0, 'merged' => 0, 'vetted' => 0, 'queued' => 0, 'held' => 0, 'carried' => 0, 'why' => '', 'more' => false];
        if (!$ids || !self::ready($pdo)) return $out;
        $late = array_slice($ids, self::EVENT_MAX); $ids = array_slice($ids, 0, self::EVENT_MAX);
        // the town share holds for the day across events: today's merges by code, by town, count against it
        $towns = [];
        try { foreach ($pdo->query("SELECT LEFT(TRIM(COALESCE(k.primary_zip, '')), 5) AS z, COUNT(*) AS n FROM identity_merges m JOIN entities k ON k.id = m.keep_id WHERE m.at >= UTC_DATE() AND m.by_kind = 'recheck' AND m.undone_at IS NULL GROUP BY z")->fetchAll(PDO::FETCH_ASSOC) as $t) $towns[(string) $t['z'] !== '' ? (string) $t['z'] : '-'] = (int) $t['n']; } catch (Throwable) {}
        $left = [];
        try { $out = self::recheckTick($pdo, $ids, $force, $towns, $by !== '' ? $by : 'edit', $until, $left); $late = array_merge($left, $late); }
        catch (Throwable $x) { $out['why'] = 'Could not run: ' . mb_substr($x->getMessage(), 0, 160); error_log('identity recheck on ' . $by . ': ' . $x->getMessage()); try { require_once __DIR__ . '/SupportIntake.php'; SupportIntake::receive('system', ['id' => 'identity-recheck-event', 'what' => 'The identity recheck could not run on listings just changed or sent', 'component' => 'data/identity', 'detail' => mb_substr($x->getMessage(), 0, 240) . '. Next: the CTO reads the error (ListingIdentity::recheckNow); the listings go first in the next run\'s line.'], $pdo); } catch (Throwable $y) {} }   // FAILURE-IS-A-TICKET: one id, one ticket
        if (!$out['checked'] && $out['why'] !== '') $late = array_merge($ids, $late);   // not run (switched off, a failure): next in line
        if ($late) try { $pdo->exec('UPDATE entities SET ident_checked_at = NULL WHERE id IN (' . implode(',', array_map('intval', $late)) . ')'); } catch (Throwable) {}
        return $out;
    }

    private static function recheckRun(PDO $pdo, ?array $ids, bool $force, ?array &$towns, string $event, float $until = 0.0, ?array &$left = null): array
    {
        $left = [];
        $out = ['checked' => 0, 'merged' => 0, 'vetted' => 0, 'queued' => 0, 'held' => 0, 'carried' => 0, 'why' => '', 'more' => false];
        $slice = false; $sent = [];
        if (!self::ready($pdo)) { $out['why'] = 'Its database update hasn\'t run yet.'; return $out; }
        self::ensureTask($pdo);
        if (!$force && ($w = self::off($pdo)) !== null) { $out['why'] = $w; return $out; }
        if ($event === '') @set_time_limit(600);   // the daily job's; an event keeps the request's own limit (CTO move 1460)
        if ($ids === null) {
            // first: pairs sent to it (the live-pairs pass, Data cleanup's duplicate rule) and Review's open "same business"
            // offers from the crawler (Pulse case #23's 60), so each is rechecked before anything else (0163 §8 stage 8)
            $first = [];
            foreach ($pdo->query("SELECT a_id, b_id FROM identity_pairs WHERE verdict = 'recheck' ORDER BY at LIMIT 500")->fetchAll(PDO::FETCH_ASSOC) as $p) { $first[] = (int) $p['a_id']; $first[] = (int) $p['b_id']; $sent[] = [(int) $p['a_id'], (int) $p['b_id']]; }
            try { foreach ($pdo->query("SELECT entity_id, same_as_id FROM suggestions WHERE kind = 'same' AND status = 'new' AND device_hash IN ('crawler-cleanup', 'crawler-dupes') ORDER BY id LIMIT 500")->fetchAll(PDO::FETCH_ASSOC) as $p) { $first[] = (int) $p['entity_id']; $first[] = (int) $p['same_as_id']; } } catch (Throwable) {}
            $n = max(1, min(20000, (int) self::setting($pdo, 'slice')));
            $rows = $pdo->query("SELECT id, ident_checked_at IS NULL AS fresh FROM entities WHERE entity_type = 'merchant' AND is_suppressed = 0 ORDER BY ident_checked_at IS NOT NULL, ident_checked_at, id LIMIT " . $n)->fetchAll(PDO::FETCH_ASSOC);
            $slice = count($rows) >= $n && (int) end($rows)['fresh'];   // the backlog goes on past this slice: never-checked listings are left
            $ids = array_merge($first, array_column($rows, 'id'));
            $ids = array_values(array_unique(array_map('intval', $ids)));
        } else {   // an event's listings: pairs sent to the recheck among them are cleared once read, as in the daily run
            $in = array_values(array_unique(array_filter(array_map('intval', $ids))));
            if ($in) try { $ph = implode(',', $in); foreach ($pdo->query("SELECT a_id, b_id FROM identity_pairs WHERE verdict = 'recheck' AND a_id IN ($ph) AND b_id IN ($ph)")->fetchAll(PDO::FETCH_ASSOC) as $p) $sent[] = [(int) $p['a_id'], (int) $p['b_id']]; } catch (Throwable) {}
        }
        $cap = (int) self::setting($pdo, 'run_merges'); $byTown = $towns ?? []; $runId = (int) (microtime(true) * 10) % 2000000000;
        $L = self::load($pdo, $ids);
        require_once __DIR__ . '/EngineCase.php';
        $read = []; $kept = [];   // listings whose twins were all read this run; listings carried to the next run
        foreach ($L as $id => $l) {
            if ($until > 0 && $out['checked'] > 0 && microtime(true) > $until) {   // an event's seconds are spent: the rest go first in the next run's line
                $left = array_values(array_diff(array_map('intval', array_keys($L)), array_map('intval', array_keys($read))));
                $out['more'] = true; if ($out['why'] === '') $out['why'] = 'Stopped at ' . count($left) . ' listings past ' . ($event === '' ? 'this job\'s time' : 'this change\'s time') . '; they go first in the next run.';
                break;
            }
            if ($l['hidden']) { $read[$id] = true; continue; }
            $out['checked']++; $carried = false;
            self::writeKeys($pdo, $id);
            $c = self::cand(['name' => $l['name'], 'address' => $l['address'], 'zip' => $l['zip'], 'phone' => $l['phone'], 'website' => $l['website'], 'lat' => $l['lat'], 'lng' => $l['lng']]);
            $r = self::resolve($pdo, $c, ['self' => $id]);
            foreach ($r['hits'] as $h) {
                if ($h['hidden'] || $h['id'] === $id) continue;
                $v = self::verdict($pdo, $id, $h['id']);
                if ($v === 'different' || $v === 'same' || $v === 'queue') continue;
                if ($v === 'recheck') $v = null;
                $both = !$l['claimed'] && !$h['claimed'] && !$l['person'] && !$h['person'];
                $key = 'pair:' . min($id, $h['id']) . ':' . max($id, $h['id']);
                if ($h['exact'] && $both && self::publicPlace($pdo, [$id, $h['id']], $c)) {
                    // Guard move 1345: exact twins on a nation's land, at a public place or with no map point (or a read that
                    // can't tell) are never merged by code, whatever their names: both stay shown and our team decides
                    EngineCase::raise($pdo, 'identity', $key, 'Our team decides: "' . $l['name'] . '" and "' . $h['name'] . '" look like one place listed twice (' . $h['why'] . '), but it is on a nation\'s land, a public place or has no map point, so it is never merged by itself.', ['a' => $id, 'b' => $h['id']]);
                    self::pair($pdo, $id, $h['id'], 'queue', $h['why']); $out['queued']++; continue;
                }
                if ($h['exact'] && $both) {
                    if ($out['merged'] >= $cap) { $out['why'] = 'Stopped at ' . $cap . ' merges this run; the next run carries on.'; $out['more'] = true; break 2; }
                    $town = $l['zip'] ?: '-';
                    if (($byTown[$town] ?? 0) >= max(2, self::townShare($pdo, $town))) {   // a cap like the sync's mass-delete guard (#339 r3): the rest waits for the next day's run, no one is asked
                        $out['held']++; if (!$carried) $out['carried']++; $carried = true; continue;
                    }
                    $byTown[$town] = ($byTown[$town] ?? 0) + 1;
                    [$keep, $drop] = self::keeper($pdo, $id, $h['id']);
                    try { self::merge($pdo, $keep, $drop, 'Exact twins (' . $h['why'] . ')', 0, 'recheck', false, $runId); $out['merged']++; } catch (Throwable $x) { error_log('recheck merge: ' . $x->getMessage()); }
                    if ($drop === $id) { $read[$id] = true; continue 2; }
                    continue;
                }
                if (!$both) {   // claimed or a person's: the identity queue, with the reason
                    EngineCase::raise($pdo, 'identity', $key, ($l['claimed'] || $h['claimed'] ? 'A claimed listing' : 'A person\'s entry') . ' may be listed twice: "' . $l['name'] . '" and "' . $h['name'] . '": ' . $h['why'], ['a' => $id, 'b' => $h['id']]);
                    self::pair($pdo, $id, $h['id'], 'queue', $h['why']); $out['queued']++; continue;
                }
                if ($v === 'vet' && self::vetDone($pdo, $id, $h['id'])) {   // vetted, still unsettled: the queue
                    EngineCase::raise($pdo, 'identity', $key, 'Vetted, still unsettled: "' . $l['name'] . '" and "' . $h['name'] . '": ' . $h['why'], ['a' => $id, 'b' => $h['id']]);
                    self::pair($pdo, $id, $h['id'], 'queue', $h['why']); $out['queued']++; continue;
                }
                if ($v === null) { self::vet($pdo, [$id, $h['id']], self::inDoubt($l, self::load($pdo, [$h['id']])[$h['id']] ?? $l)); self::pair($pdo, $id, $h['id'], 'vet', $h['why']); $out['vetted']++; }
            }
            if (!$carried) try { $pdo->prepare('UPDATE entities SET ident_checked_at = UTC_TIMESTAMP() WHERE id = ?')->execute([$id]); } catch (Throwable) {}   // a carried twin stays first in line
            $read[$id] = true; if ($carried) $kept[$id] = true;
        }
        $towns = $byTown;
        // Release & QA move 1349: a pair sent to the recheck that this run read and didn't find again (or found and left as it
        // was) has its 'recheck' cleared, so it isn't read again every run; one a run stopped before, or carried, keeps it
        foreach ($sent as [$a, $b]) {
            if ((!isset($read[$a]) && isset($L[$a])) || (!isset($read[$b]) && isset($L[$b])) || isset($kept[$a]) || isset($kept[$b])) continue;
            try { $pdo->prepare("DELETE FROM identity_pairs WHERE a_id = ? AND b_id = ? AND verdict = 'recheck'")->execute([$a, $b]); }
            catch (Throwable $x) {
                error_log('recheck clear: ' . $x->getMessage());
                try { require_once __DIR__ . '/SupportIntake.php'; SupportIntake::receive('system', ['id' => 'identity-recheck-clear', 'what' => 'The identity recheck could not clear a pair it had read', 'component' => 'data/identity',
                    'detail' => mb_substr($x->getMessage(), 0, 240) . '. Next: the CTO checks identity_pairs; until it is fixed the pair is read again each run (nothing is merged or hidden by it).'], $pdo); } catch (Throwable $y) {}   // FAILURE-IS-A-TICKET: one id, one ticket
                break;
            }
        }
        if ($slice) $out['more'] = true;
        if ($out['held'] && $out['why'] === '') $out['why'] = 'A town\'s share for the day is merged; its other twins carry on in the next day\'s run.';
        if ($event === '') {   // the daily job's: an event (a person's request) never reads every offer or the whole table (CTO move 1460)
            self::settleOffers($pdo);
            if (!$out['merged'] && !$out['held']) self::uniqueKey($pdo);
        }
        // the run ledger: the daily job's line (recheckBacklog writes its totals over it), or an event's own line
        try { require_once __DIR__ . '/SearchIndex.php'; SearchIndex::setState($pdo, $event === '' ? 'identity:last_run' : 'identity:last_event', json_encode($out + ['at' => gmdate('c')] + ($event === '' ? [] : ['by' => $event]))); } catch (Throwable) {}
        return $out;
    }

    /**
     * The backlog once, then each day's slice (#339 r3): one job runs the recheck run after run, each starting as soon as
     * the one before ends (never on a timer), until nothing is left, a run finds nothing new to check, or $seconds pass.
     * The town share holds across the job's runs. Returns the job's totals, with 'runs'.
     */
    public static function recheckBacklog(PDO $pdo, int $seconds = 480, int $maxRuns = 50, bool $force = false): array
    {
        $t0 = microtime(true); $towns = []; $tot = ['checked' => 0, 'merged' => 0, 'vetted' => 0, 'queued' => 0, 'held' => 0, 'carried' => 0, 'why' => '', 'more' => false, 'runs' => 0];
        $audit = self::audit927($pdo);   // once (sm-927-merge-audit): before the runs, so their pairs are read with it done
        do {
            $r = self::recheckTick($pdo, null, $force, $towns, '', $t0 + $seconds);   // the job's seconds hold inside a run too, not only between runs (CTO 1524)
            $tot['runs']++;
            foreach (['checked', 'merged', 'vetted', 'queued'] as $k) $tot[$k] += $r[$k];
            $tot['held'] = $r['held']; $tot['carried'] = $r['carried']; $tot['why'] = $r['why']; $tot['more'] = $r['more'];
            $progress = $r['checked'] > $r['carried'] || $r['merged'] > 0;   // CTO: listings carried, not pairs held (one listing can carry two pairs)
        } while ($r['more'] && $progress && $tot['runs'] < $maxRuns && microtime(true) - $t0 < $seconds);
        if ($tot['more']) $tot['why'] = trim($tot['why'] . ' The backlog carries on at the next run.');
        if ($audit !== null) $tot['audit'] = $audit;
        // the run ledger is the job's own line (CTO 1405 (c)): its totals and the audit, never added to an earlier run's
        try { require_once __DIR__ . '/SearchIndex.php'; SearchIndex::setState($pdo, 'identity:last_run', json_encode(array_diff_key($tot, ['audit' => 1]) + ['at' => gmdate('c')] + ($audit !== null ? ['audit_927' => $audit] : []), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)); } catch (Throwable) {}
        return $tot;
    }

    /** When Release #927 went live (2026-12-31, about 17:21 UTC), with a few minutes' margin. */
    const AUDIT_927_FROM = '2026-12-31 17:00:00';

    /**
     * sm-927-merge-audit (move 1361): Release #927's beforeShow could merge exact twins with equal names on a nation's land,
     * at a public place or with no point (live 17:21 to about 18:45 UTC on 2026-12-31; Guard 1345 fixed it in #930). Once,
     * in the identity job: each of its machine merges since then (the ledger's "Shown again as a twin of", by the system,
     * not undone) is read with publicPlace; a held one is undone with the ledger's Undo, its pair goes to the identity
     * queue (verdict 'queue', a step for our team) and the listing the merge hid stays hidden until they answer. Never
     * deletes. Safe twice: an undone merge is never read again, the step is one per pair, and once every merge read has
     * an answer the state 'identity:audit_927' says done and the check stops. While the nations' boundaries aren't loaded
     * it doesn't read (publicPlace would hold every pair) and runs again with the next job; a failed undo is a ticket and
     * the check runs again. Returns what it did (the run ledger), or null once done.
     */
    public static function audit927(PDO $pdo): ?array
    {
        if (!self::ready($pdo)) return null;
        require_once __DIR__ . '/SearchIndex.php';
        try { $was = json_decode(SearchIndex::state($pdo, 'identity:audit_927'), true); } catch (Throwable) { $was = null; }
        if (is_array($was) && !empty($was['done'])) return null;
        $out = ['done' => false, 'read' => 0, 'undone' => 0, 'failed' => 0, 'why' => '', 'at' => gmdate('c'), 'raise' => array_values(array_filter((array) (is_array($was) ? ($was['raise'] ?? []) : []), 'is_array'))];
        try {
            require_once __DIR__ . '/Nations.php';
            require_once __DIR__ . '/EngineCase.php';
            if (!self::shapesLoaded($pdo)) $out['why'] = 'Waiting: the nations\' boundaries are not loaded, so the check runs again with the next job.';
            else {
                // CTO 1405 (a): a step for our team is raised after its undo, on its own; one that failed is kept here (ids only)
                // and raised again first, so an undone merge never goes without its step
                $prior = $out['raise']; $out['raise'] = [];
                $step = function (int $drop, int $keep, int $hid) use ($pdo, &$out): void {
                    try {
                        $n = $pdo->prepare('SELECT id, name FROM entities WHERE id IN (?, ?)'); $n->execute([$drop, $keep]); $nm = $n->fetchAll(PDO::FETCH_KEY_PAIR);
                        $dn = (string) ($nm[$drop] ?? ''); $kn = (string) ($nm[$keep] ?? '');
                        if (!$dn || !$kn) throw new RuntimeException('a listing of the pair could not be read');
                        $sid = EngineCase::raise($pdo, 'identity', 'pair:' . min($keep, $drop) . ':' . max($keep, $drop), 'Our team decides: "' . $dn . '" and "' . $kn . '" look like one place listed twice, but it is on a nation\'s land, a public place or has no map point. The site had joined them by itself; that is undone' . ($hid ? ', and "' . $dn . '" stays hidden until you answer' : '') . '.',
                            ['a' => $drop, 'b' => $keep] + ($hid ? ['hidden' => $hid] : []), true);
                        if (!$sid) throw new RuntimeException('the step could not be written (EngineCase::raise answered 0)');   // raise never throws: its 0 is the failure
                    } catch (Throwable $x) {
                        $out['failed']++; $out['raise'][] = [$drop, $keep, $hid]; error_log('identity audit 927 step: ' . $x->getMessage());
                        try { require_once __DIR__ . '/SupportIntake.php'; SupportIntake::receive('system', ['id' => 'identity-audit-927', 'what' => 'The identity check undid a merge on a nation\'s land, at a public place or with no map point, but could not raise its step for our team', 'component' => 'data/identity',
                            'detail' => mb_substr($x->getMessage(), 0, 240) . '. Next: the CTO reads the error (EngineCase::raise); the step is raised again with the next identity job.'], $pdo); } catch (Throwable $y) {}   // FAILURE-IS-A-TICKET: one id, one ticket
                    }
                };
                foreach ($prior as $r) if (count($r) === 3) $step((int) $r[0], (int) $r[1], (int) $r[2]);
                $st = $pdo->prepare("SELECT m.id, m.keep_id, m.drop_id, k.name AS keep_name, d.name AS drop_name FROM identity_merges m LEFT JOIN entities k ON k.id = m.keep_id LEFT JOIN entities d ON d.id = m.drop_id
                                     WHERE m.undone_at IS NULL AND m.by_kind = 'system' AND m.why LIKE 'Shown again as a twin of #%' AND m.at >= ? ORDER BY m.id");
                $st->execute([self::AUDIT_927_FROM]);
                foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $m) {
                    $out['read']++;
                    $keep = (int) $m['keep_id']; $drop = (int) $m['drop_id'];
                    if (!self::publicPlace($pdo, [$keep, $drop])) continue;   // a business off every nation's land, with a point: the merge stands
                    try {
                        self::undo($pdo, (int) $m['id'], 0, 'system', 'queue');
                        $out['undone']++;
                    } catch (Throwable $x) {
                        $out['failed']++; error_log('identity audit 927: ' . $x->getMessage());
                        try { require_once __DIR__ . '/SupportIntake.php'; SupportIntake::receive('system', ['id' => 'identity-audit-927', 'what' => 'The identity check could not undo a merge on a nation\'s land, at a public place or with no map point', 'component' => 'data/identity',
                            'detail' => mb_substr($x->getMessage(), 0, 240) . '. Next: the CTO reads the error (ListingIdentity::undo); the check tries again with the next identity job.'], $pdo); } catch (Throwable $y) {}   // FAILURE-IS-A-TICKET: one id, one ticket
                        continue;
                    }
                    $hid = $drop; try { $h = $pdo->prepare('SELECT is_suppressed FROM entities WHERE id = ?'); $h->execute([$drop]); if (!(int) $h->fetchColumn()) $hid = 0; } catch (Throwable) {}   // unreadable: named as hidden (Keep apart shows it)
                    $step($drop, $keep, $hid);
                }
                $out['done'] = $out['failed'] === 0;
                $out['why'] = $out['undone'] ? $out['undone'] . ' joined by mistake were undone and are with our team.' : 'Nothing joined by mistake.';
            }
        } catch (Throwable $x) {
            $out['why'] = 'Could not read: ' . mb_substr($x->getMessage(), 0, 160) . '; it runs again with the next job.'; error_log('identity audit 927: ' . $x->getMessage());
            try { require_once __DIR__ . '/SupportIntake.php'; SupportIntake::receive('system', ['id' => 'identity-audit-927', 'what' => 'The identity check of merges made by mistake could not read the ledger', 'component' => 'data/identity',
                'detail' => mb_substr($x->getMessage(), 0, 240) . '. Next: the CTO reads the error (identity_merges); nothing was undone, and the check runs again with the next identity job.'], $pdo); } catch (Throwable $y) {}   // FAILURE-IS-A-TICKET: one id, one ticket
        }
        $out['undone_all'] = (int) (is_array($was) ? ($was['undone_all'] ?? 0) : 0) + $out['undone'];   // a run again adds to what the earlier runs undid
        try { SearchIndex::setState($pdo, 'identity:audit_927', json_encode($out, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)); } catch (Throwable) {}
        return $out;
    }

    /**
     * Review's crawler "same business" offers, once the recheck has looked at their pair: merged ones are marked used,
     * pairs moved to the identity queue or found different are withdrawn with the reason, so nothing waits twice.
     */
    public static function settleOffers(PDO $pdo): int
    {
        $n = 0;
        try {
            $st = $pdo->query("SELECT id, entity_id, same_as_id FROM suggestions WHERE kind = 'same' AND status = 'new' AND device_hash IN ('crawler-cleanup', 'crawler-dupes') LIMIT 500");
            $up = $pdo->prepare("UPDATE suggestions SET status = ?, handled_at = NOW(), note = CONCAT(COALESCE(note, ''), ?) WHERE id = ? AND status = 'new'");
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                // a merge moves the rows that point at the hidden one, this offer's too: both ids then name the keep
                $v = (int) $r['entity_id'] === (int) $r['same_as_id'] ? 'same' : self::verdict($pdo, (int) $r['entity_id'], (int) $r['same_as_id']);
                $to = ['same' => ['used', ' · The identity recheck merged them.'], 'queue' => ['dismissed', ' · Moved to the identity queue (The engine needs a person).'], 'different' => ['dismissed', ' · Two businesses: recorded on the pair.']][$v] ?? null;
                if ($to) { $up->execute([$to[0], $to[1], (int) $r['id']]); $n++; }
            }
        } catch (Throwable $x) { error_log('identity offers: ' . $x->getMessage()); }
        return $n;
    }

    /** The town guard's number: the share of a ZIP's listings one run may merge. */
    private static function townShare(PDO $pdo, string $zip): int
    {
        static $n = [];
        if (!isset($n[$zip])) { $st = $pdo->prepare("SELECT COUNT(*) FROM entities WHERE entity_type = 'merchant' AND is_suppressed = 0 AND primary_zip = ?"); $st->execute([$zip]); $n[$zip] = (int) floor((int) $st->fetchColumn() * self::setting($pdo, 'town_pct') / 100); }
        return $n[$zip];
    }

    /** The details two listings disagree on (what "Vet this place" checks). */
    public static function inDoubt(array $a, array $b): array
    {
        $d = [];
        if (self::nameKey($a['name']) !== self::nameKey($b['name'])) $d[] = 'name';
        if (self::addrKey($a['address']) !== self::addrKey($b['address'])) $d[] = 'address';
        if (self::phoneKey($a['phone']) !== self::phoneKey($b['phone'])) $d[] = 'phone';
        if (Identity::host($a['website'] ?: 'x.invalid') !== Identity::host($b['website'] ?: 'x.invalid')) $d[] = 'website';
        return $d ?: ['name', 'address', 'phone'];
    }

    /**
     * "Vet this place": W2's `identity` task, the one entry point (§6.1). Queues each listing with the details in doubt
     * (IdentityJobs' look, first in its queue); what it can't settle waits on the retry ladder; the recheck reads its
     * answer on its next pass.
     */
    public static function vet(PDO $pdo, array $ids, array $details): void
    {
        require_once __DIR__ . '/IdentityJobs.php';
        if (!IdentityJobs::ready($pdo)) return;
        foreach ($ids as $id) {
            try {
                IdentityJobs::look($pdo, (int) $id);
                $pdo->prepare('UPDATE ' . Database::t('identity_jobs') . " SET need = ?, note = ? WHERE record_kind = 'listing' AND record_id = ?")
                    ->execute([mb_substr(implode(',', array_unique(array_merge(['phone', 'website'], $details))), 0, 100), mb_substr('Vet this place: ' . implode(', ', $details) . ' in doubt (identity recheck)', 0, 255), (int) $id]);
            } catch (Throwable $x) { error_log('identity vet #' . $id . ': ' . $x->getMessage()); }
        }
    }

    /** Whether both listings' looks have finished since the pair was sent to be vetted. */
    private static function vetDone(PDO $pdo, int $a, int $b): bool
    {
        try {
            [$x, $y] = $a < $b ? [$a, $b] : [$b, $a];
            $p = $pdo->prepare('SELECT at FROM identity_pairs WHERE a_id = ? AND b_id = ?'); $p->execute([$x, $y]); $at = (string) $p->fetchColumn();
            $st = $pdo->prepare('SELECT COUNT(*) FROM ' . Database::t('identity_jobs') . " WHERE record_kind = 'listing' AND record_id IN (?, ?) AND status IN ('done', 'failed') AND updated_at >= ?");
            $st->execute([$a, $b, $at]);
            return (int) $st->fetchColumn() >= 2;
        } catch (Throwable) { return false; }
    }

    /** The unique key on ZIP + phone + name, added once no exact twins are left (0164 §3.1's database guard). */
    public static function uniqueKey(PDO $pdo): bool
    {
        try {
            $has = (int) $pdo->query("SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'entities' AND INDEX_NAME = 'uq_ident'")->fetchColumn();
            if ($has) return true;
            $left = (int) $pdo->query("SELECT COUNT(*) FROM (SELECT primary_zip, ident_phone, ident_name FROM entities WHERE is_suppressed = 0 AND ident_phone IS NOT NULL AND ident_name IS NOT NULL GROUP BY 1, 2, 3 HAVING COUNT(*) > 1) t")->fetchColumn();
            $unkeyed = (int) $pdo->query("SELECT COUNT(*) FROM entities WHERE entity_type = 'merchant' AND ident_at IS NULL")->fetchColumn();
            if ($left || $unkeyed) return false;
            // hidden rows carry no value in it (NULL), so a hidden twin never blocks; writeKeys() keeps it as listings change
            $pdo->exec("UPDATE entities SET ident_live = IF(is_suppressed = 0 AND ident_phone IS NOT NULL AND ident_name IS NOT NULL, LEFT(CONCAT(COALESCE(primary_zip, ''), ':', ident_phone, ':', LEFT(ident_name, 80)), 100), NULL)");
            $pdo->exec('ALTER TABLE entities ADD UNIQUE KEY uq_ident (ident_live)');
            return true;
        } catch (Throwable $x) { error_log('identity unique key: ' . $x->getMessage()); return false; }
    }

    /** The recheck's line on the board and in Data cleanup: its last run. */
    public static function lastRun(PDO $pdo): ?array
    {
        try { require_once __DIR__ . '/SearchIndex.php'; $v = json_decode(SearchIndex::state($pdo, 'identity:last_run'), true); return is_array($v) ? $v : null; } catch (Throwable) { return null; }
    }

    /** The merges in the ledger, newest first (Data cleanup's identity panel, with Undo). */
    public static function merges(PDO $pdo, int $n = 50): array
    {
        if (!self::ready($pdo)) return [];
        return $pdo->query('SELECT m.id, m.keep_id, m.drop_id, m.why, m.by_kind, m.at, m.undone_at, k.name AS keep_name, d.name AS drop_name FROM identity_merges m LEFT JOIN entities k ON k.id = m.keep_id LEFT JOIN entities d ON d.id = m.drop_id ORDER BY m.id DESC LIMIT ' . max(1, min(500, $n)))->fetchAll(PDO::FETCH_ASSOC);
    }
}
