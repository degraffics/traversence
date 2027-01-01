<?php

declare(strict_types=1);

/**
 * api/lib/Nations.php — tribal nations and their visitor rules (decisions/0058 §26).
 *
 * On a nation's land Traversence shows only the places the nation lists for visitors, each with the nation's rules.
 *  - nations: one row per nation; match_names are the Census (AIANNH) area names that are its land ("Acoma|Acoma Pueblo").
 *    Its rules show on pages only once a person has checked them against the nation's own site (verified_at).
 *  - nation_shapes: the boundaries, simplified, sent by the worker with the monthly landmarks load.
 *  - nation_decision_log: every opening and closing of a place on a nation's land; written once, never edited.
 * Pins: a journey's or a photo's pin on a nation's land is kept only at a public place (a landmark the nation opened, a
 * public listing, a public outdoor place), moved onto it; anywhere else it is dropped (decisions/0058 §26).
 */
final class Nations
{
    /** How close a pin must be to one of the nation's public places to be kept (snapped to the place). */
    public const PIN_MILES = 0.5;
    /** The rules, in the order a page shows them: [column, label]. */
    public const RULES = ['permits' => 'Permits and licenses', 'fees' => 'Fees', 'guides' => 'Guides', 'photography' => 'Photography',
                          'drones' => 'Drones', 'alcohol' => 'Alcohol', 'time_zone' => 'Time', 'other_rules' => 'Also'];

    private static ?array $all = null;

    public static function ready(PDO $pdo): bool
    {
        static $ok = null;
        if ($ok !== null) return $ok;
        try { $pdo->query('SELECT 1 FROM nations LIMIT 1'); $pdo->query('SELECT 1 FROM nation_shapes LIMIT 1'); $pdo->query('SELECT 1 FROM nation_decision_log LIMIT 1'); return $ok = true; }
        catch (PDOException) { return $ok = false; }
    }

    public static function all(PDO $pdo): array
    {
        if (self::$all !== null) return self::$all;
        if (!self::ready($pdo)) return self::$all = [];
        return self::$all = $pdo->query('SELECT * FROM nations ORDER BY name')->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function get(PDO $pdo, int $id): ?array
    {
        foreach (self::all($pdo) as $n) if ((int) $n['id'] === $id) return $n;
        return null;
    }

    /** The nation whose land a Census area name ("Zuni", "Navajo Nation") is, or null. */
    public static function byShape(PDO $pdo, string $shape): ?array
    {
        $shape = mb_strtolower(trim($shape));
        if ($shape === '') return null;
        foreach (self::all($pdo) as $n) {
            if (mb_strtolower($n['name']) === $shape) return $n;
            foreach (explode('|', (string) $n['match_names']) as $m) if (mb_strtolower(trim($m)) === $shape) return $n;
        }
        return null;
    }

    /** The nation's own name for a Census area name ("Zuni" -> "Pueblo of Zuni"); the area name when no row matches. */
    public static function label(PDO $pdo, string $shape): string
    {
        $n = self::byShape($pdo, $shape);
        return $n ? (string) $n['name'] : $shape;
    }

    /** The rules a page shows: [[label, text], …], only once checked against the nation's own site. */
    public static function rules(?array $n): array
    {
        if (!$n || empty($n['verified_at'])) return [];
        $out = [];
        foreach (self::RULES as $col => $label) if (trim((string) ($n[$col] ?? '')) !== '') $out[] = [$label, trim((string) $n[$col])];
        return $out;
    }

    /** The nation's own visitor page, else its website, else ''. */
    public static function visitorLink(?array $n): string
    {
        if (!$n) return '';
        foreach (['visitor_url', 'website'] as $c) if (preg_match('#^https?://#i', (string) $n[$c])) return (string) $n[$c];
        return '';
    }

    // ---- boundaries ----------------------------------------------------------------------------------------

    /** The Census area name of the nation's land this point is on, or null (or null when no boundaries are loaded). */
    public static function at(PDO $pdo, float $lat, float $lon): ?string
    {
        if (!self::ready($pdo)) return null;
        $st = $pdo->prepare('SELECT name, rings FROM nation_shapes WHERE min_lat <= ? AND max_lat >= ? AND min_lon <= ? AND max_lon >= ?');
        $st->execute([$lat, $lat, $lon, $lon]);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $s) {
            $rings = json_decode((string) $s['rings'], true);
            if (is_array($rings) && self::inside($lon, $lat, $rings)) return (string) $s['name'];
        }
        return null;
    }

    /** Even-odd point in polygon over all rings (a hole counts as outside). Each ring is [[lon, lat], …]. */
    private static function inside(float $x, float $y, array $rings): bool
    {
        $hit = false;
        foreach ($rings as $ring) {
            $n = count($ring);
            for ($i = 0, $j = $n - 1; $i < $n; $j = $i++) {
                [$xi, $yi] = $ring[$i]; [$xj, $yj] = $ring[$j];
                if ((($yi > $y) !== ($yj > $y)) && $x < ($xj - $xi) * ($y - $yi) / (($yj - $yi) ?: 1e-12) + $xi) $hit = !$hit;
            }
        }
        return $hit;
    }

    /**
     * A pin, following the nations' rules: off a nation's land it stays; on it, it's kept only at one of the nation's
     * public places (moved onto it), else dropped. Returns [lat|null, lon|null, note|null].
     */
    public static function pin(PDO $pdo, ?float $lat, ?float $lon, ?int $exceptListing = null): array
    {
        if ($lat === null || $lon === null) return [$lat, $lon, null];
        $shape = self::at($pdo, $lat, $lon);
        if ($shape === null) return [$lat, $lon, null];
        $place = self::publicPlaceNear($pdo, $shape, $lat, $lon, $exceptListing);
        $label = self::label($pdo, $shape);
        if ($place) return [(float) $place['lat'], (float) $place['lon'], 'On ' . $label . ' land, a pin shows only at a place the nation opens to visitors, so it now points to ' . $place['name'] . '.'];
        return [null, null, 'On ' . $label . ' land, a pin shows only at a place the nation opens to visitors, so this one isn\'t shown. Name the place in your words instead.'];
    }

    /**
     * The nearest public place within PIN_MILES: a landmark the nation opened, a public listing (never one with a
     * confidential address), or a public outdoor place. Only what search already shows the public counts.
     * #489 (sm-ingest-nations-guard): a listing's own point is never its public place ($exceptListing: its id), so a
     * listing indexed with its raw point can't snap onto itself.
     */
    private static function publicPlaceNear(PDO $pdo, string $shape, float $lat, float $lon, ?int $exceptListing = null): ?array
    {
        $pad = self::PIN_MILES / 60;
        $box = [$lat - $pad, $lat + $pad, $lon - $pad * 1.3, $lon + $pad * 1.3];
        $rows = [];
        try {
            $st = $pdo->prepare("SELECT label AS name, lat, lon FROM search_index WHERE kind IN ('listing', 'outdoors') AND private_location = 0 AND lat BETWEEN ? AND ? AND lon BETWEEN ? AND ?"
                . ($exceptListing ? " AND NOT (kind = 'listing' AND item_id = ?)" : ''));
            $st->execute($exceptListing ? array_merge($box, [(string) $exceptListing]) : $box);
            $rows = $st->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException) {
            if (!class_exists('Landmarks')) require_once __DIR__ . '/Landmarks.php';
            if (Landmarks::ready($pdo)) {
                $st = $pdo->prepare("SELECT name, lat, lon FROM landmarks WHERE " . Landmarks::visibleSql() . " AND lat BETWEEN ? AND ? AND lon BETWEEN ? AND ?");
                $st->execute($box);
                $rows = $st->fetchAll(PDO::FETCH_ASSOC);
            }
        }
        $best = null; $bd = INF;
        foreach ($rows as $p) {
            if ($p['lat'] === null || $p['lon'] === null) continue;
            $x = deg2rad((float) $p['lon'] - $lon) * cos(deg2rad(((float) $p['lat'] + $lat) / 2)); $y = deg2rad((float) $p['lat'] - $lat);
            $d = 3959 * sqrt($x * $x + $y * $y);
            if ($d <= self::PIN_MILES && $d < $bd) { $best = $p; $bd = $d; }
        }
        return $best;
    }

    // ---- listings' points on a nation's land (#489, sm-ingest-nations-guard; R33, decisions/0066) ------------------

    /** Where a listing's point on a nation's land is held: the point a machine wrote, kept for the nation's tools and our team. */
    public const HOLD_TABLE = 'nation_held_points';
    /** A point a person set (decisions/0058 §15's geocode sources): a person's call stays, never moved by code. */
    public const PERSON_SOURCES = ['staff', 'owner', 'visitor'];
    /** The walk that held the raw points already stored on a nation's land (#489 r2, SearchIndex::refresh): its source and state key. */
    public const WALK = 'walk1';
    /** The most failures the walk keeps to try again; past it, it stops where it is (a systematic error) rather than pass listings by. */
    public const WALK_MAX_FAILED = 50;

    /**
     * Whether a listing's stored point follows the pin rule. Only a verified owner's listing is the owner's (#489 r2, Guard
     * move 2699 (c): a bare claim sets 'claimed-unverified' at once, Claims.php, and isn't an owner); a point a person set
     * (staff, owner, visitor) stays (R33: a person's call stays). Every other point is a machine's and follows the rule.
     */
    public static function machinePoint(string $status, string $geocodeSource): bool
    {
        return $status !== 'verified' && !in_array($geocodeSource, self::PERSON_SOURCES, true);
    }

    /** The geocode source of a listing's stored point ('' when none is recorded). */
    public static function geocodeSource(PDO $pdo, int $id): string
    {
        $g = $pdo->prepare("SELECT meta_value FROM entity_metadata WHERE entity_id = ? AND meta_key = 'geocode' LIMIT 1");
        $g->execute([$id]);
        return (string) ((json_decode((string) $g->fetchColumn(), true) ?: [])['s'] ?? '');
    }

    /**
     * The hold table, made when missing (safe twice; app/migrations/2027-01-01_nation_held_points.sql makes it too). One row
     * per raw point a listing had on the land (UNIQUE entity_id + lat + lon): a held point is never overwritten or deleted,
     * and a re-crawl's different point is a row of its own (#489 r2, Guard move 2699 (2)).
     */
    public static function holdReady(PDO $pdo): void
    {
        static $made = false;
        if ($made) return;
        $pdo->exec('CREATE TABLE IF NOT EXISTS nation_held_points (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, entity_id INT UNSIGNED NOT NULL,
            lat DECIMAL(10,7) NOT NULL, lon DECIMAL(10,7) NOT NULL, nation VARCHAR(160) NOT NULL, shown_lat DECIMAL(10,7) NULL, shown_lon DECIMAL(10,7) NULL,
            source VARCHAR(40) NOT NULL, held_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, undone_at DATETIME NULL, undone_by VARCHAR(80) NULL,
            UNIQUE KEY entity_point (entity_id, lat, lon), KEY by_source (source))');
        $made = true;
    }

    /**
     * Every machine write of a listing's point goes through here, in the write's own transaction: the crawler's ingest and
     * intake (api/ingest.php, IntakeStager), the Geocoder's writers (the Census batch, locateOne, setPoint for a site's
     * map) and the walk over points already stored. A machine's point on a nation's land is held (a row in HOLD_TABLE,
     * written before the listing changes; never overwritten or deleted) and the listing keeps only pin()'s point: one of
     * the nation's public places within PIN_MILES, or none. Off the land, with no boundaries loaded, with no point, a
     * verified owner's listing or a person's point: unchanged. Safe twice: a point already where pin() puts it stays. A
     * failed hold throws (the write rolls back: nothing shown, nothing lost). $pointSource: the geocode source of the point
     * just written, when the caller knows it (the Geocoder marks it after the write); else the one recorded.
     * Returns null when unchanged, else ['nation' => label, 'lat' => shown lat|null, 'lon' => shown lon|null].
     */
    public static function guardEntity(PDO $pdo, int $id, string $source, ?string $pointSource = null): ?array
    {
        if ($id <= 0 || !self::ready($pdo)) return null;
        $st = $pdo->prepare('SELECT status, latitude, longitude FROM entities WHERE id = ?');
        $st->execute([$id]);
        $e = $st->fetch(PDO::FETCH_ASSOC);
        if (!$e || $e['latitude'] === null || $e['longitude'] === null) return null;
        if (!self::machinePoint((string) $e['status'], $pointSource ?? self::geocodeSource($pdo, $id))) return null;
        $lat = round((float) $e['latitude'], 7); $lon = round((float) $e['longitude'], 7);
        $shape = self::at($pdo, $lat, $lon);
        if ($shape === null) return null;
        [$la, $lo] = self::pin($pdo, $lat, $lon, $id);
        $same = fn ($a, $b): bool => $a !== null && $b !== null && abs((float) $a - (float) $b) < 0.0000002;
        if ($la !== null && $same($la, $lat) && $same($lo, $lon)) return null;   // already at the public place pin() shows: safe twice
        self::holdReady($pdo);
        if (self::undone($pdo, $id, $lat, $lon)) return null;   // a person undid this point's hold (undoHold): their call stays, never held again by code
        $now = date('Y-m-d H:i:s');
        // the raw point first (the backup): a row of its own; the same point again only refreshes what's shown
        $pdo->prepare('INSERT INTO ' . self::HOLD_TABLE . ' (entity_id, lat, lon, nation, shown_lat, shown_lon, source, held_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
                       ON DUPLICATE KEY UPDATE shown_lat = VALUES(shown_lat), shown_lon = VALUES(shown_lon), updated_at = VALUES(updated_at)')
            ->execute([$id, $lat, $lon, mb_substr($shape, 0, 160), $la, $lo, mb_substr($source, 0, 40), $now, $now]);
        $pdo->prepare('UPDATE entities SET latitude = ?, longitude = ?, updated_at = NOW() WHERE id = ?')->execute([$la, $lo, $id]);
        return ['nation' => self::label($pdo, $shape), 'lat' => $la, 'lon' => $lo];
    }

    /** Whether a person undid the hold of this raw point (undoHold): then it is theirs, shown as stored and never held again by code. */
    public static function undone(PDO $pdo, int $id, float $lat, float $lon): bool
    {
        try {
            $st = $pdo->prepare('SELECT 1 FROM ' . self::HOLD_TABLE . ' WHERE entity_id = ? AND ABS(lat - ?) < 0.0000002 AND ABS(lon - ?) < 0.0000002 AND undone_at IS NOT NULL LIMIT 1');
            $st->execute([$id, round($lat, 7), round($lon, 7)]);
        } catch (PDOException $x) {
            if ((string) $x->getCode() === '42S02') return false;   // the table isn't made yet: nothing undone
            throw $x;
        }
        return (bool) $st->fetchColumn();
    }

    /** guardEntity in a transaction of its own when the caller has none (the Geocoder, the walk): the hold and the listing's point together. */
    public static function guardNow(PDO $pdo, int $id, string $source, ?string $pointSource = null): ?array
    {
        if ($pdo->inTransaction()) return self::guardEntity($pdo, $id, $source, $pointSource);
        $pdo->beginTransaction();
        try { $r = self::guardEntity($pdo, $id, $source, $pointSource); $pdo->commit(); return $r; }
        catch (Throwable $x) { $pdo->rollBack(); throw $x; }
    }

    /**
     * Undo one hold (R23; Guard move 2699 (b): the hold table is the Undo): the listing's point goes back to the raw point
     * held, as if the guard never ran, and the row is marked undone (kept, never deleted). Only while the listing still
     * shows the point the guard gave it: a point changed since (a person's, a newer crawl's) is never overwritten. $by:
     * who undid it. Returns the line to show; throws InvalidArgumentException when it can't.
     */
    public static function undoHold(PDO $pdo, int $holdId, string $by): string
    {
        self::holdReady($pdo);
        $own = !$pdo->inTransaction();
        if ($own) $pdo->beginTransaction();
        try {
            $h = $pdo->prepare('SELECT h.*, e.latitude AS now_lat, e.longitude AS now_lon FROM ' . self::HOLD_TABLE . ' h LEFT JOIN entities e ON e.id = h.entity_id WHERE h.id = ? FOR UPDATE');
            $h->execute([$holdId]);
            $r = $h->fetch(PDO::FETCH_ASSOC);
            if (!$r) throw new InvalidArgumentException('That held point isn\'t there.');
            if ($r['undone_at'] !== null) throw new InvalidArgumentException('That hold is undone already.');
            $eq = fn ($a, $b): bool => ($a === null && $b === null) || ($a !== null && $b !== null && abs((float) $a - (float) $b) < 0.0000002);
            if (!$eq($r['now_lat'], $r['shown_lat']) || !$eq($r['now_lon'], $r['shown_lon'])) throw new InvalidArgumentException('The listing\'s point changed after it was held, so Undo would overwrite a newer point. Set the pin with Edit listing instead.');
            $pdo->prepare('UPDATE entities SET latitude = ?, longitude = ?, updated_at = NOW() WHERE id = ?')->execute([$r['lat'], $r['lon'], (int) $r['entity_id']]);
            $pdo->prepare('UPDATE ' . self::HOLD_TABLE . ' SET undone_at = ?, undone_by = ? WHERE id = ?')->execute([date('Y-m-d H:i:s'), mb_substr($by, 0, 80), $holdId]);
            if ($own) $pdo->commit();
        } catch (Throwable $x) { if ($own) $pdo->rollBack(); throw $x; }
        return 'The listing\'s point is back where it was before the hold, on every page and in search, and code won\'t hold it again. The held row is kept, marked undone.';
    }

    /** Undo every hold one source made that isn't undone yet (the walk: Nations::WALK). Returns [undone, left as they are]. */
    public static function undoSource(PDO $pdo, string $source, string $by): array
    {
        self::holdReady($pdo);
        $st = $pdo->prepare('SELECT id FROM ' . self::HOLD_TABLE . ' WHERE source = ? AND undone_at IS NULL ORDER BY id DESC');
        $st->execute([$source]);
        $u = 0; $left = 0;
        foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $hid) {
            try { self::undoHold($pdo, (int) $hid, $by); $u++; } catch (InvalidArgumentException) { $left++; }
        }
        return [$u, $left];
    }

    /**
     * The walk over points already stored (#489 r2, Guard move 2699 (b); R&QA 2752): first the listings an earlier run
     * couldn't guard ($retry), then up to $limit listings after $after with a point inside a nation's box and no verified
     * owner, each through guardNow (held first, then moved or emptied; one transaction each). Pages that read entities'
     * points (the listing page's map, VCard, directions, trips…) then read the guarded point. A listing that fails is left
     * as it was (rolled back) and kept in 'failed_ids' for the next run, so the walk is done only once every one is guarded;
     * past WALK_MAX_FAILED kept (a systematic error) it stops, so the cursor never passes a listing neither held nor kept. One ticket per run with failures
     * ('nations-walk', the count and the first ids), never one per listing.
     * Returns ['scanned', 'last', 'moved', 'hidden', 'failed', 'failed_ids', 'ids' => changed ids].
     */
    public static function walk(PDO $pdo, int $after, int $limit = 500, array $retry = []): array
    {
        $out = ['scanned' => 0, 'last' => $after, 'moved' => 0, 'hidden' => 0, 'failed' => 0, 'failed_ids' => [], 'ids' => []];
        if (!self::ready($pdo)) return $out;
        $retry = array_values(array_unique(array_filter(array_map('intval', $retry), fn ($i) => $i > 0)));
        $st = $pdo->prepare("SELECT e.id FROM entities e WHERE e.id > ? AND e.latitude IS NOT NULL AND e.longitude IS NOT NULL AND e.status <> 'verified'
                               AND EXISTS (SELECT 1 FROM nation_shapes s WHERE e.latitude BETWEEN s.min_lat AND s.max_lat AND e.longitude BETWEEN s.min_lon AND s.max_lon)
                             ORDER BY e.id LIMIT " . max(1, min(5000, $limit)));
        $st->execute([$after]);
        $page = array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
        $err = '';
        foreach ($retry as $id) {   // an earlier run's failures first: kept until each is held
            try { $r = self::guardNow($pdo, $id, self::WALK); }
            catch (Throwable $x) { $out['failed']++; $out['failed_ids'][] = $id; if ($err === '') $err = $x->getMessage(); continue; }
            if ($r !== null) { $out[$r['lat'] === null ? 'hidden' : 'moved']++; $out['ids'][] = $id; }
        }
        foreach ($page as $id) {
            if (count($out['failed_ids']) >= self::WALK_MAX_FAILED) break;   // a systematic error: stop here, the cursor never passes a listing not held or kept
            $out['scanned']++; $out['last'] = $id;
            try { $r = self::guardNow($pdo, $id, self::WALK); }
            catch (Throwable $x) { $out['failed']++; $out['failed_ids'][] = $id; if ($err === '') $err = $x->getMessage(); continue; }   // rolled back: kept for the next run
            if ($r !== null) { $out[$r['lat'] === null ? 'hidden' : 'moved']++; $out['ids'][] = $id; }
        }
        $out['failed_ids'] = array_values(array_unique($out['failed_ids']));
        if ($out['failed']) {
            error_log('Nations::walk: ' . $out['failed'] . ' failed, first #' . implode(', #', array_slice($out['failed_ids'], 0, 5)) . ': ' . $err);
            try { require_once __DIR__ . '/SupportIntake.php'; SupportIntake::receive('system', ['id' => 'nations-walk', 'what' => 'The nations\' land walk could not hold ' . $out['failed'] . ' listing(s)\' points this run', 'component' => 'data/nations',
                'detail' => 'First: #' . implode(', #', array_slice($out['failed_ids'], 0, 5)) . '. ' . mb_substr($err, 0, 200) . '. Next: the CTO fixes the cause (Nations::walk, guardEntity); the walk tries them again on every search refresh and isn\'t done until each is held; search shows none of them at a raw point meanwhile (SearchIndex::nationsPoint).'], $pdo); } catch (Throwable $y) {}   /* FAILURE-IS-A-TICKET: one ticket for the walk */
        }
        return $out;
    }

    /** Whether any of these listings has a point held on a nation's land (none when the hold table isn't made yet). */
    public static function heldAny(PDO $pdo, array $ids): bool
    {
        $ids = array_values(array_filter(array_map('intval', $ids), fn ($i) => $i > 0));
        if (!$ids) return false;
        try {
            $st = $pdo->prepare('SELECT 1 FROM ' . self::HOLD_TABLE . ' WHERE entity_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ') LIMIT 1');
            $st->execute($ids);
        } catch (PDOException $x) {
            if ((string) $x->getCode() === '42S02') return false;   // the table isn't made yet: nothing is held
            throw $x;
        }
        return (bool) $st->fetchColumn();
    }

    /** One area's boundary from the worker: {name, bbox: [minlon, minlat, maxlon, maxlat], rings: [[[lon, lat], …], …]}. */
    public static function saveShape(PDO $pdo, string $file, array $s): bool
    {
        $name = mb_substr(trim(strip_tags((string) ($s['name'] ?? ''))), 0, 160);
        $b = array_map('floatval', (array) ($s['bbox'] ?? []));
        $rings = [];
        foreach ((array) ($s['rings'] ?? []) as $ring) {
            $r = [];
            foreach ((array) $ring as $pt) if (is_array($pt) && count($pt) >= 2 && is_numeric($pt[0]) && is_numeric($pt[1])) $r[] = [round((float) $pt[0], 5), round((float) $pt[1], 5)];
            if (count($r) >= 4) $rings[] = $r;
        }
        if ($name === '' || count($b) !== 4 || !$rings) return false;
        $pdo->prepare('INSERT INTO nation_shapes (name, min_lat, max_lat, min_lon, max_lon, rings, file, loaded_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$name, $b[1], $b[3], $b[0], $b[2], json_encode($rings), mb_substr($file, 0, 40), date('Y-m-d H:i:s')]);
        return true;
    }

    /** After a load: last month's boundaries go, this month's stay. */
    public static function finishShapes(PDO $pdo, string $file): void
    {
        $pdo->prepare('DELETE FROM nation_shapes WHERE file <> ?')->execute([$file]);
    }

    // ---- the log and the admin --------------------------------------------------------------------------

    public static function log(PDO $pdo, string $nation, string $kind, string $ref, string $name, string $from, string $to, ?int $uid, string $contact = '', string $evidence = '', string $note = ''): void
    {
        if (!self::ready($pdo)) return;
        $pdo->prepare('INSERT INTO nation_decision_log (nation, place_kind, place_ref, place_name, from_status, to_status, by_user, nation_contact, evidence_url, note, at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([mb_substr($nation, 0, 160), $kind, mb_substr($ref, 0, 40), mb_substr($name, 0, 200), $from, $to, $uid, mb_substr($contact, 0, 200), mb_substr($evidence, 0, 500), mb_substr($note, 0, 300), date('Y-m-d H:i:s')]);
    }

    public static function history(PDO $pdo, string $kind, string $ref): array
    {
        if (!self::ready($pdo)) return [];
        $st = $pdo->prepare('SELECT * FROM nation_decision_log WHERE place_kind = ? AND place_ref = ? ORDER BY at DESC, id DESC LIMIT 20');
        $st->execute([$kind, $ref]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Saves a nation's details and rules. "Checked against the nation's own site" stamps verified_at; any change without it clears it. */
    public static function save(PDO $pdo, int $uid, int $id, array $in): void
    {
        $n = self::get($pdo, $id);
        if (!$n) throw new InvalidArgumentException('That nation isn\'t in the list.');
        $t = fn (string $k, int $max) => mb_substr(trim(strip_tags((string) ($in[$k] ?? ''))), 0, $max);
        $url = function (string $k) use ($in): string { $u = trim((string) ($in[$k] ?? '')); if ($u !== '' && !preg_match('#^https?://[^\s]+$#i', $u)) throw new InvalidArgumentException('A link must start with https://.'); return mb_substr($u, 0, 300); };
        $name = $t('name', 120);
        if (mb_strlen($name) < 3) throw new InvalidArgumentException('Give the nation\'s name as it uses it.');
        $verified = !empty($in['verified']);
        if ($verified && self::visitorLink(['visitor_url' => $url('visitor_url'), 'website' => $url('website')]) === '') throw new InvalidArgumentException('Checking the rules needs the nation\'s own website or visitor page.');
        $cols = ['name' => $name, 'match_names' => $t('match_names', 400), 'website' => $url('website'), 'visitor_url' => $url('visitor_url'), 'office' => $t('office', 160),
                 'office_phone' => $t('office_phone', 60), 'office_email' => $t('office_email', 160), 'listed_only' => 1, 'time_zone' => $t('time_zone', 160)];
        foreach (['permits', 'fees', 'guides', 'photography', 'drones', 'alcohol', 'other_rules'] as $c) $cols[$c] = $t($c, 1000);
        $sql = 'UPDATE nations SET ' . implode(' = ?, ', array_keys($cols)) . ' = ?, verified_at = ?, verified_by = ?, updated_at = ? WHERE id = ?';
        $pdo->prepare($sql)->execute(array_merge(array_values($cols), [$verified ? date('Y-m-d H:i:s') : null, $verified ? $uid : null, date('Y-m-d H:i:s'), $id]));
        self::$all = null;
    }
}
