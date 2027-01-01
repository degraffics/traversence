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

    /** Decoded rings by MD5 of their stored JSON (#510, CTO 2689 (3)): the walk and search ask at() for thousands of points
     *  in one run, and each used to decode its shape's rings again. A changed shape has another hash, so it's read afresh. */
    private static array $ringCache = [];
    /** At most this many shapes' rings are kept (live has 140 boundaries). */
    public const RING_CACHE_MAX = 400;

    /** The Census area name of the nation's land this point is on, or null (or null when no boundaries are loaded). */
    public static function at(PDO $pdo, float $lat, float $lon): ?string
    {
        if (!self::ready($pdo)) return null;
        $box = [$lat, $lat, $lon, $lon];
        $st = $pdo->prepare('SELECT name, MD5(rings) AS h FROM nation_shapes WHERE min_lat <= ? AND max_lat >= ? AND min_lon <= ? AND max_lon >= ?');
        $st->execute($box);
        $hits = $st->fetchAll(PDO::FETCH_ASSOC);
        if (!$hits) return null;
        foreach ($hits as $s) if (!array_key_exists((string) $s['h'], self::$ringCache)) {   // one read of the rings for the shapes not decoded yet
            $all = $pdo->prepare('SELECT MD5(rings) AS h, rings FROM nation_shapes WHERE min_lat <= ? AND max_lat >= ? AND min_lon <= ? AND max_lon >= ?');
            $all->execute($box);
            foreach ($all->fetchAll(PDO::FETCH_ASSOC) as $r) {
                if (array_key_exists((string) $r['h'], self::$ringCache)) continue;
                if (count(self::$ringCache) >= self::RING_CACHE_MAX) array_shift(self::$ringCache);
                $d = json_decode((string) $r['rings'], true);
                self::$ringCache[(string) $r['h']] = is_array($d) ? $d : [];
            }
            break;
        }
        foreach ($hits as $s) {
            $rings = self::$ringCache[(string) $s['h']] ?? [];
            if ($rings && self::inside($lon, $lat, $rings)) return (string) $s['name'];
        }
        return null;
    }

    /** How many shapes' rings at() holds decoded (the tests' view of the cache). */
    public static function ringsCached(): int { return count(self::$ringCache); }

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
     * Why a person may undo one hold (#489 r2c, Guard move 2769 (1); 0066's authorization line): the point is off the land
     * (the boundary was wrong), or the nation opens the place to visitors. Each with an Editor's confirmation against a
     * public source. Nothing else makes a raw point on the land shown.
     */
    public const UNDO_WHY = ['off-land' => 'off the land (the boundary was wrong)', 'nation-opens' => 'the nation opens it to visitors'];
    /** Who may undo a hold or roll the walk back: the Privacy & 0066 Guard, or an Editor with data.nations (ApprovalMatrix data.nations). */
    public const UNDO_ROLES = ['privacy-guard' => 'the Privacy & 0066 Guard', 'editor' => 'an Editor with data.nations'];
    /** The access row a page or endpoint checks before an Undo (Access::can; its reason greys the button, R14). */
    public const UNDO_ACCESS = 'data.nations';
    /** data.nations's default where Permissions saved none: an Editor (rank 3) in Content, or above (Guard move 2769). */
    public const UNDO_RULE = ['min' => 'manager', 'depts' => ['con']];
    /**
     * #537 (sm-nations-guard-3; the Guard's advisory (c), move 3009): the rollback of the walk is for an incident only, a
     * support ticket of one of these categories (SupportQueue::CATEGORIES: Issue, something wrong in the machine; Alert, a
     * failure the site found in itself, decisions/0184 §1). A Request, a Question or any other kind is refused with why.
     */
    public const ROLLBACK_CATEGORIES = ['Issue', 'Alert'];
    /** undone_by on a row the release's rollback put back (undoSource): never exempt, held again by the next machine write. */
    public const ROLLBACK = 'rollback';
    /** Tests only: true acts as a page or endpoint (Access::can runs), false as the command line; null reads PHP_SAPI. */
    public static ?bool $webTest = null;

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
        // #510 (R&Q 3037 block 1, sm-nations-ddl-tx): never DDL inside a transaction. MariaDB commits the open transaction on
        // any CREATE, so the caller's raw point was committed before its hold and its own commit or rollback then threw. A
        // SELECT reads whether the table is there; only outside a transaction is it made; inside one, a missing table throws
        // and the caller's write rolls back whole (nothing shown, nothing lost). Live has it from the #489 migration.
        try { $pdo->query('SELECT 1 FROM ' . self::HOLD_TABLE . ' LIMIT 0'); $made = true; return; }
        catch (PDOException $x) { if ((string) $x->getCode() !== '42S02') throw $x; }
        if ($pdo->inTransaction()) throw new RuntimeException('The table ' . self::HOLD_TABLE . ' is not made yet (app/migrations/2027-01-01_nation_held_points.sql): the point is not written.');
        $pdo->exec('CREATE TABLE IF NOT EXISTS nation_held_points (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, entity_id INT UNSIGNED NOT NULL,
            lat DECIMAL(10,7) NOT NULL, lon DECIMAL(10,7) NOT NULL, nation VARCHAR(160) NOT NULL, shown_lat DECIMAL(10,7) NULL, shown_lon DECIMAL(10,7) NULL,
            source VARCHAR(40) NOT NULL, held_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, undone_at DATETIME NULL, undone_by VARCHAR(80) NULL,
            undo_ticket VARCHAR(40) NULL, undo_role VARCHAR(40) NULL, undo_why VARCHAR(40) NULL, confirmed_by VARCHAR(80) NULL, undo_source VARCHAR(300) NULL,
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
        if (self::undone($pdo, $id, $lat, $lon)) return null;   // a confirmed undo (undoHold: a ticket, a reason, an Editor's public source): never held again by code
        $now = date('Y-m-d H:i:s');
        // the raw point first (the backup): a row of its own; the same point again refreshes what's shown, and a row the
        // rollback put back (undone_by 'rollback', never confirmed) is held again, its rollback's ticket kept on the row
        $pdo->prepare('INSERT INTO ' . self::HOLD_TABLE . ' (entity_id, lat, lon, nation, shown_lat, shown_lon, source, held_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
                       ON DUPLICATE KEY UPDATE shown_lat = VALUES(shown_lat), shown_lon = VALUES(shown_lon), updated_at = VALUES(updated_at), undone_at = IF(confirmed_by IS NULL, NULL, undone_at)')
            ->execute([$id, $lat, $lon, mb_substr($shape, 0, 160), $la, $lo, mb_substr($source, 0, 40), $now, $now]);
        $pdo->prepare('UPDATE entities SET latitude = ?, longitude = ?, updated_at = NOW() WHERE id = ?')->execute([$la, $lo, $id]);
        return ['nation' => self::label($pdo, $shape), 'lat' => $la, 'lon' => $lo];
    }

    /**
     * Whether this raw point's hold was undone by a confirmed undo (undoHold: a ticket, a reason in UNDO_WHY and an Editor's
     * confirmation against a public source; Guard move 2769 (1)): only then is it shown as stored and never held again by
     * code. A row the release's rollback put back (undone_by 'rollback', undoSource) is not: it stays a machine's point.
     */
    public static function undone(PDO $pdo, int $id, float $lat, float $lon): bool
    {
        try {
            $st = $pdo->prepare('SELECT 1 FROM ' . self::HOLD_TABLE . " WHERE entity_id = ? AND ABS(lat - ?) < 0.0000002 AND ABS(lon - ?) < 0.0000002 AND undone_at IS NOT NULL
                                 AND undo_ticket IS NOT NULL AND undo_ticket <> '' AND confirmed_by IS NOT NULL AND confirmed_by <> '' AND undo_why IN ('off-land', 'nation-opens') AND undone_by <> '" . self::ROLLBACK . "' LIMIT 1");
            $st->execute([$id, round($lat, 7), round($lon, 7)]);
        } catch (PDOException $x) {
            if (in_array((string) $x->getCode(), ['42S02', '42S22'], true)) return false;   // the table (or r2c's columns) isn't made yet: nothing confirmed
            throw $x;
        }
        return (bool) $st->fetchColumn();
    }

    /** guardEntity in a transaction of its own when the caller has none (the Geocoder, the walk): the hold and the listing's point together. */
    public static function guardNow(PDO $pdo, int $id, string $source, ?string $pointSource = null): ?array
    {
        if ($pdo->inTransaction()) return self::guardEntity($pdo, $id, $source, $pointSource);
        if (self::ready($pdo)) self::holdReady($pdo);   // #510: the hold table first: a CREATE inside the transaction would commit it
        $pdo->beginTransaction();
        try { $r = self::guardEntity($pdo, $id, $source, $pointSource); $pdo->commit(); return $r; }
        catch (Throwable $x) { $pdo->rollBack(); throw $x; }
    }

    /** Whether code runs for a page or an endpoint (Access::can applies), not the command line. */
    private static function web(): bool { return self::$webTest ?? (PHP_SAPI !== 'cli'); }

    /** #548: the manifest section /admin/nations.php belongs to (app/admin/manifests.php: Local → Nations, its tool local/nations). */
    public const PAGE_SECTION = ['local', 'nations'];

    /**
     * #548 (sm-nations-page-access; R14, decisions/0109): may the person signed in open /admin/nations.php? [true, ''] or [false,
     * why], the why in plain words. The page's manifest section decides, as the admin's router does (Modules::canSection): with a
     * staff login, its department opens Local, or the section's tool's own rule (local/nations.view: Staff or above in
     * Operations or Content, else what Permissions saved) lets it; Executives and the Founder open everything. With no staff login
     * only the tool's rule is asked (Access::can), so a member with no staff role is refused: canSection's module check alone would
     * read no login as every module. Saving a nation and the Undo keep their own rules (the page's publish; data.nations).
     */
    public static function pageAllowed(): array
    {
        if (!class_exists('Modules')) require_once __DIR__ . '/../admin/AdminModules.php';
        [$mod, $sec] = self::PAGE_SECTION;
        if (Access::staff() !== null) return Modules::canSection($mod, $sec);
        return Modules::canTool($mod . '/' . $sec);
    }

    /**
     * May this role undo a hold or roll the walk back? [true, ''] or [false, why], the why a page shows on the greyed button
     * (R14, R23). Only the Privacy & 0066 Guard or an Editor with data.nations (Guard move 2769; ApprovalMatrix data.nations);
     * where a page or endpoint asks, Access::can('data.nations') decides for the person signed in as well.
     */
    public static function undoAllowed(string $role): array
    {
        if (!isset(self::UNDO_ROLES[$role])) return [false, 'Only the Privacy & 0066 Guard or an Editor with data.nations can undo a hold on a nation\'s land.'];
        if (self::web()) {
            if (!class_exists('Access')) require_once __DIR__ . '/../admin/Access.php';
            [$ok, $why] = Access::can(self::UNDO_ACCESS, self::UNDO_RULE);   // an Editor (rank 3) in Content, or above
            if (!$ok) return [false, 'Undo on a nation\'s land needs data.nations: ' . $why . '.'];
        }
        return [true, ''];
    }

    /**
     * The staff accounts who may confirm an Undo (#537, sm-nations-guard-3; the Guard's advisory (b), move 3009): active staff
     * logins that data.nations allows (Access::canAs with its saved rule, else UNDO_RULE: an Editor in Content, or above; the
     * Founder too), never a test login, an ended one or an Assistant (who acts with the person they assist). Each as
     * ['id' => staff account id, 'label' => 'Name · Editor · Content (TRV-0007)'], by name. Reads only; none when the staff
     * table isn't there.
     */
    public static function confirmers(PDO $pdo): array
    {
        if (!class_exists('Access')) require_once __DIR__ . '/../admin/Access.php';
        require_once __DIR__ . '/StaffLogin.php';
        try {
            $rows = $pdo->query('SELECT * FROM ' . Database::t('staff_accounts') . " WHERE status = 'active'" . StaffLogin::NOT_TEST . ' ORDER BY name, id')->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $x) {
            if (in_array((string) $x->getCode(), ['42S02', '42S22'], true)) return [];
            throw $x;
        }
        $out = [];
        foreach ($rows as $s) {
            if (Workspaces::isTestLogin($s)) continue;
            [$lv, $dep] = Workspaces::levelOf($s);
            if ($lv === 'assistant' || $lv === 'vendor') continue;
            if ($lv !== 'founder' && !Access::canAs(self::UNDO_ACCESS, $lv, $dep, self::UNDO_RULE)[0]) continue;
            $name = trim((string) ($s['name'] ?? '')) ?: 'Staff account #' . (int) $s['id'];
            $out[] = ['id' => (int) $s['id'], 'label' => mb_substr($name . ' · ' . StaffLogin::levelName($s) . ((string) ($s['staff_id'] ?? '') !== '' ? ' (' . $s['staff_id'] . ')' : ''), 0, 80)];
        }
        return $out;
    }

    /** One confirmer by its staff account id ('7' or 'staff:7'), or null when that account can't confirm an Undo. */
    public static function confirmer(PDO $pdo, string $ref): ?array
    {
        if (!preg_match('/^(?:staff:)?([1-9]\d{0,9})$/', trim($ref), $m)) return null;
        foreach (self::confirmers($pdo) as $c) if ($c['id'] === (int) $m[1]) return $c;
        return null;
    }

    /**
     * May the walk be rolled back on this ticket (#537; the Guard's advisory (c), move 3009)? [true, ''] only for a support
     * ticket whose category is an incident's (ROLLBACK_CATEGORIES); else [false, why], the why a person reads, with the way
     * forward (R23, R26). $ticket: '#537' or '537'.
     */
    public static function rollbackTicket(PDO $pdo, string $ticket): array
    {
        $tk = self::ticketNo($ticket);
        if ($tk === '') return [false, 'The rollback needs its ticket (#number).'];
        try {
            $st = $pdo->prepare('SELECT category FROM support_tickets WHERE id = ?');
            $st->execute([(int) $tk]);
            $cat = $st->fetchColumn();
        } catch (PDOException $x) {
            if ((string) $x->getCode() !== '42S02') throw $x;
            $cat = false;
        }
        if ($cat === false) return [false, 'Ticket #' . $tk . ' isn\'t in the support queue. The rollback is for an incident only: open one in the support queue (category Issue) saying what went wrong with the check, then use its number.'];
        if (!in_array((string) $cat, self::ROLLBACK_CATEGORIES, true)) return [false, 'Ticket #' . $tk . ' is a ' . $cat . ', not an incident. The rollback is for an incident only: something went wrong with the check (a ticket of category Issue or Alert). To put back one listing\'s pin, use its Undo instead.'];
        return [true, ''];
    }

    /** The Guard's recorded Go as 'move 1234', '#1234' or '1234' → 'Guard Go move 1234', else ''. */
    private static function goMove(string $g): string { return preg_match('/^(?:move\s*)?#?([1-9]\d{0,8})$/i', trim($g), $m) ? 'Guard Go move ' . $m[1] : ''; }

    /** A ticket as '#489' or '489' → '489', else ''. */
    private static function ticketNo(string $t): string { return preg_match('/^#?([1-9]\d{0,8})$/', trim($t), $m) ? $m[1] : ''; }

    /**
     * Put one held row's raw point back on the listing, only while it still shows the point the guard gave it (a point
     * changed since, a person's or a newer crawl's, is never overwritten), and mark the row with $mark. In its own
     * transaction when the caller has none. Throws InvalidArgumentException when it can't.
     */
    private static function restore(PDO $pdo, int $holdId, array $mark): void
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
            $pdo->prepare('UPDATE ' . self::HOLD_TABLE . ' SET undone_at = ?, undone_by = ?, undo_ticket = ?, undo_role = ?, undo_why = ?, confirmed_by = ?, undo_source = ? WHERE id = ?')
                ->execute([date('Y-m-d H:i:s'), mb_substr((string) $mark['by'], 0, 80), $mark['ticket'], $mark['role'], $mark['why'], $mark['confirmed_by'], $mark['source'] !== null ? mb_substr((string) $mark['source'], 0, 300) : null, $holdId]);
            if ($own) $pdo->commit();
        } catch (Throwable $x) { if ($own) $pdo->rollBack(); throw $x; }
    }

    /**
     * Undo one hold (#489 r2c, Guard move 2769 (1); 0066's authorization line). Only for a reason in UNDO_WHY ('off-land':
     * the boundary was wrong; 'nation-opens': the nation opens it to visitors), on a ticket, with the Editor who confirmed it
     * ($confirmedBy: from a page, a staff account confirmers() lists, as '7' or 'staff:7', recorded as that account, #537) against
     * a public source ($publicSource, an https link). Only the Privacy & 0066 Guard or an Editor with
     * data.nations ($role in UNDO_ROLES; where a page or endpoint calls it, Access::can('data.nations') too). The listing's
     * point goes back to the raw point held, the row kept with who, why, the ticket, the Editor and the source; only such a
     * row is exempt (undone): search shows the point as stored and code never holds it again. $by: who undid it. Returns
     * the line to show; throws InvalidArgumentException (its message the reason) when refused or when it can't.
     */
    public static function undoHold(PDO $pdo, int $holdId, string $by, string $role = '', string $ticket = '', string $why = '', string $confirmedBy = '', string $publicSource = '', string $guardGo = ''): string
    {
        [$ok, $no] = self::undoAllowed($role);
        if (!$ok) throw new InvalidArgumentException($no);
        // #510 (R&Q, move 2833): from the command line nothing checks $role against a person's access, so a caller there
        // needs the Privacy & 0066 Guard's recorded Go on the ticket (its support move), kept on the row, as the rollback does
        $go = self::goMove($guardGo);
        if (!self::web() && $go === '') throw new InvalidArgumentException('An undo on a nation\'s land from the command line needs the Privacy & 0066 Guard\'s recorded Go on the ticket (its support move, as "move 1234").');
        $tk = self::ticketNo($ticket);
        if ($tk === '') throw new InvalidArgumentException('An undo on a nation\'s land needs its ticket (#number).');
        if (!isset(self::UNDO_WHY[$why])) throw new InvalidArgumentException('An undo on a nation\'s land needs its reason: the point is off the land (the boundary was wrong), or the nation opens it to visitors.');
        $confirmedBy = trim($confirmedBy);
        if ($confirmedBy === '') throw new InvalidArgumentException('An undo on a nation\'s land needs the Editor who confirmed it against a public source.');
        // #537 (the Guard's advisory (b), move 3009): from a page the confirmer is a staff account data.nations allows
        // (confirmers()), recorded as that account, never a typed name; from the command line an account too, or a name
        // alongside the Guard's recorded Go (above), which is kept on the row
        $acct = self::confirmer($pdo, $confirmedBy);
        if ($acct !== null) $confirmedBy = $acct['label'];
        elseif (self::web() || preg_match('/^(?:staff:)?\d+$/', $confirmedBy)) throw new InvalidArgumentException('Choose who confirmed it from the list: an Editor in Content, or someone above an Editor, with an active staff login. That account can\'t confirm an undo on a nation\'s land.');
        $publicSource = trim($publicSource);
        if (!preg_match('#^https://[^\s]+$#i', $publicSource)) throw new InvalidArgumentException('An undo on a nation\'s land needs the public source the Editor checked, as an https:// link.');
        if (trim($by) === '' || trim($by) === self::ROLLBACK) throw new InvalidArgumentException('An undo on a nation\'s land needs who is undoing it.');
        self::restore($pdo, $holdId, ['by' => trim($by) . ($go !== '' ? ' (' . $go . ')' : ''), 'ticket' => $tk, 'role' => $role, 'why' => $why, 'confirmed_by' => mb_substr($confirmedBy, 0, 80), 'source' => $publicSource]);
        return 'The listing\'s point is back where it was before the hold, on every page and in search, because it is ' . self::UNDO_WHY[$why]
            . ', as ' . $confirmedBy . ' confirmed against a public source (ticket #' . $tk . '). Code won\'t hold this point again. The held row is kept, marked undone with the reason.';
    }

    /**
     * The release's rollback (#489 r2c, Guard move 2769 (2)): every hold one source made that isn't undone yet (the walk:
     * Nations::WALK) has its stored point put back, each row kept and marked undone_by 'rollback' with the ticket. Never an
     * exemption: search still shows none of these raw points (SearchIndex::nationsPoint applies the pin rule) and the next
     * machine write holds each again. It takes a ticket and a role (UNDO_ROLES) and refuses without them; where a page or
     * endpoint calls it, Access::can('data.nations') decides too; from the command line it needs the Privacy & 0066 Guard's
     * recorded Go on the ticket ($guardGo: its support move, 'move 1234'), kept on each row; from a page or endpoint, the
     * ticket must be an incident (rollbackTicket: category Issue or Alert, #537). $by: who ran it.
     * Returns [put back, left as they are (changed since), the line to show]; throws InvalidArgumentException when refused.
     */
    public static function undoSource(PDO $pdo, string $source, string $by, string $ticket = '', string $role = '', string $guardGo = ''): array
    {
        $tk = self::ticketNo($ticket);
        if ($tk === '') throw new InvalidArgumentException('The rollback needs its ticket (#number).');
        if ($role === '') throw new InvalidArgumentException('The rollback needs the role running it: the Privacy & 0066 Guard or an Editor with data.nations.');
        [$ok, $no] = self::undoAllowed($role);
        if (!$ok) throw new InvalidArgumentException($no);
        $go = self::goMove($guardGo);
        if (!self::web() && $go === '') throw new InvalidArgumentException('The rollback from the command line needs the Privacy & 0066 Guard\'s recorded Go on the ticket (its support move, as "move 1234").');
        // #537 (the Guard's advisory (c), move 3009): from a page or endpoint, on an incident ticket only (rollbackTicket), checked
        // before anything is put back; from the command line the Guard's recorded Go on the ticket is the check
        if (self::web()) { [$inc, $why] = self::rollbackTicket($pdo, $tk); if (!$inc) throw new InvalidArgumentException($why); }
        self::holdReady($pdo);
        $st = $pdo->prepare('SELECT id FROM ' . self::HOLD_TABLE . ' WHERE source = ? AND undone_at IS NULL ORDER BY id DESC');
        $st->execute([$source]);
        $u = 0; $left = 0;
        $mark = ['by' => self::ROLLBACK, 'ticket' => $tk, 'role' => $role, 'why' => null, 'confirmed_by' => null, 'source' => ($go !== '' ? $go . '; ' : '') . 'run by ' . trim($by)];
        foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $hid) {
            try { self::restore($pdo, (int) $hid, $mark); $u++; } catch (InvalidArgumentException) { $left++; }
        }
        $line = 'Rolled back on ticket #' . $tk . ': ' . $u . ' listing' . ($u === 1 ? '\'s' : 's\'') . ' stored point' . ($u === 1 ? ' is' : 's are') . ' back as before the hold'
            . ($left ? ', ' . $left . ' left as they are (changed since)' : '') . '. Search still shows none of them at a raw point, and the next machine write holds each again. The held rows are kept, marked rollback.';
        return [$u, $left, $line];
    }

    /**
     * The held points for the admin's Undo (#510; /admin/nations.php?held=1): the newest first, each with its listing's name
     * and what it shows now, and how many the walk holds that the rollback would put back. Reads only.
     * Returns ['rows' => [...], 'walk_open' => n]; an empty list when the hold table isn't made yet.
     */
    public static function heldList(PDO $pdo, int $limit = 100, string $q = ''): array
    {
        try {
            $w = ''; $a = [];
            if (($q = trim($q)) !== '') { $w = ' WHERE (h.nation LIKE ? OR e.name LIKE ? OR h.entity_id = ?)'; $a = ['%' . $q . '%', '%' . $q . '%', ctype_digit($q) ? (int) $q : 0]; }
            $st = $pdo->prepare('SELECT h.id, h.entity_id, h.nation, h.source, h.held_at, h.shown_lat, h.shown_lon, h.undone_at, h.undone_by, h.undo_ticket, h.undo_why, h.confirmed_by,
                                        e.name, e.latitude AS now_lat, e.longitude AS now_lon FROM ' . self::HOLD_TABLE . ' h LEFT JOIN entities e ON e.id = h.entity_id' . $w . ' ORDER BY h.id DESC LIMIT ' . max(1, min(500, $limit)));
            $st->execute($a);
            $rows = $st->fetchAll(PDO::FETCH_ASSOC);
            $c = $pdo->prepare('SELECT COUNT(*) FROM ' . self::HOLD_TABLE . ' WHERE source = ? AND undone_at IS NULL');
            $c->execute([self::WALK]);
            return ['rows' => $rows, 'walk_open' => (int) $c->fetchColumn()];
        } catch (PDOException $x) {
            if (in_array((string) $x->getCode(), ['42S02', '42S22'], true)) return ['rows' => [], 'walk_open' => 0];
            throw $x;
        }
    }

    /** Whether a held row's listing still shows the point the guard gave it (Undo would not overwrite a newer point). */
    public static function stillShown(array $r): bool
    {
        $eq = fn ($a, $b): bool => ($a === null && $b === null) || ($a !== null && $b !== null && abs((float) $a - (float) $b) < 0.0000002);
        return $eq($r['now_lat'] ?? null, $r['shown_lat'] ?? null) && $eq($r['now_lon'] ?? null, $r['shown_lon'] ?? null);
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
