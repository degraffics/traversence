<?php
// api/lib/ListingLocation.php — where a listing is, and who can move it (decisions/0058 §15).
//   visitor: drags the pin to where it is; that's a suggestion (Suggestions, kind fix, field point) a person reviews.
//   owner (listing_access owner or manager, or an org role on the listing) and staff (is_admin or admin_access): drag
//   the pin and it's set at once, or change the street address and the pin follows it (Census, else the ZIP's middle).
// A point a person set stays put: crawls and the Census only replace a point that's empty or a ZIP's middle.
// Confidential listings are never pinned (decisions/0044): no one moves them, the page says so.

declare(strict_types=1);

require_once __DIR__ . '/Geocoder.php';
require_once __DIR__ . '/ListingSafety.php';

final class ListingLocation
{
    /** 'staff' | 'owner' | 'visitor' (signed out too) */
    public static function role(PDO $pdo, ?int $uid, int $id): string
    {
        if (!$uid) return 'visitor';
        try {
            $st = $pdo->prepare('SELECT is_admin FROM users WHERE id = ?'); $st->execute([$uid]);
            if ((int) $st->fetchColumn() === 1) return 'staff';
            $st = $pdo->prepare('SELECT 1 FROM ' . Database::t('admin_access') . ' WHERE user_id = ? LIMIT 1'); $st->execute([$uid]);
            if ($st->fetchColumn()) return 'staff';
        } catch (Throwable) {}
        try {
            $st = $pdo->prepare('SELECT 1 FROM listing_access WHERE entity_id = ? AND user_id = ? LIMIT 1'); $st->execute([$id, $uid]);
            if ($st->fetchColumn()) return 'owner';
        } catch (Throwable) {}
        try {   // the verified owner who claimed it
            $st = $pdo->prepare("SELECT 1 FROM entities WHERE id = ? AND owner_user_id = ? AND status = 'verified'"); $st->execute([$id, $uid]);
            if ($st->fetchColumn()) return 'owner';
        } catch (Throwable) {}
        try {
            $st = $pdo->prepare("SELECT 1 FROM " . Database::t('role_grants') . " WHERE user_id = ? AND side = 'org' AND scope_type = 'entity' AND scope_id = ? AND role IN ('owner', 'manager') AND revoked_at IS NULL LIMIT 1");
            $st->execute([$uid, (string) $id]);
            if ($st->fetchColumn()) return 'owner';
        } catch (Throwable) {}
        return 'visitor';
    }

    /** The listing as the editor shows it, or null. */
    public static function get(PDO $pdo, int $id): ?array
    {
        $st = $pdo->prepare("SELECT e.id, e.name, e.category_id, e.latitude, e.longitude, e.primary_zip FROM entities e
                              WHERE e.id = ? AND e.entity_type = 'merchant' AND e.is_suppressed = 0");
        $st->execute([$id]);
        $e = $st->fetch(PDO::FETCH_ASSOC);
        if (!$e) return null;
        $m = [];
        $ms = $pdo->prepare("SELECT meta_key, meta_value FROM entity_metadata WHERE entity_id = ? AND meta_key IN ('address', 'city', 'state', 'geocode')");
        $ms->execute([$id]);
        foreach ($ms->fetchAll(PDO::FETCH_ASSOC) as $r) $m[$r['meta_key']] = json_decode((string) $r['meta_value'], true) ?? $r['meta_value'];
        $private = ListingSafety::isConfidential($e['category_id'] !== null ? (int) $e['category_id'] : null, (string) $e['name']);
        return ['id' => (int) $e['id'], 'name' => (string) $e['name'], 'private' => $private,
                'lat' => $private || $e['latitude'] === null ? null : (float) $e['latitude'], 'lon' => $private || $e['longitude'] === null ? null : (float) $e['longitude'],
                'approx' => !$private && Geocoder::isApprox($pdo, $id),
                'address' => $private ? '' : (string) (is_string($m['address'] ?? null) ? $m['address'] : ''), 'city' => (string) (is_string($m['city'] ?? null) ? $m['city'] : ''),
                'state' => (string) (is_string($m['state'] ?? null) ? $m['state'] : ''), 'zip' => substr(preg_replace('/\D/', '', (string) $e['primary_zip']), 0, 5),
                'set_by' => (string) (is_array($m['geocode'] ?? null) ? ($m['geocode']['s'] ?? '') : '')];
    }

    /** Move the pin: set at once for owner and staff, a suggestion for a visitor. Returns ['set' => bool, 'lat', 'lon']. */
    public static function movePin(PDO $pdo, int $id, float $lat, float $lon, string $role, ?int $uid, string $device, string $note = ''): array
    {
        $l = self::get($pdo, $id);
        if (!$l) throw new InvalidArgumentException('That listing isn\'t there any more.');
        if ($l['private']) throw new InvalidArgumentException('This listing\'s location is kept private, so it has no pin.');
        if ($lat < 17 || $lat > 72 || $lon < -180 || $lon > -60) throw new InvalidArgumentException('That point isn\'t in the U.S.');
        if ($role === 'visitor') {
            require_once __DIR__ . '/Suggestions.php';
            Suggestions::create($pdo, ['kind' => 'fix', 'topic' => 'business', 'entity_id' => $id, 'fields' => ['point' => $lat . ',' . $lon],
                                       'note' => $note !== '' ? $note : 'The pin is in the wrong place. This is where it is.', 'context' => 'Map pin'], $uid, $device);
            return ['set' => false, 'lat' => $lat, 'lon' => $lon];
        }
        if (!Geocoder::setPoint($pdo, $id, $lat, $lon, $role)) throw new InvalidArgumentException('The pin could not be saved.');
        self::reindex($pdo, $id);
        return ['set' => true, 'lat' => round($lat, 7), 'lon' => round($lon, 7)];
    }

    /**
     * Owner and staff: change the street address. The pin follows it: the Census places the new address, else it sits
     * at the new ZIP's middle (and shows as approximate) until someone drags it. Returns the listing as get() does.
     */
    public static function setAddress(PDO $pdo, int $id, string $street, string $city, string $state, string $zip, string $role, int $uid): array
    {
        if ($role === 'visitor') throw new InvalidArgumentException('Only the business or Traversence staff can change the address. Drag the pin to suggest where it is.');
        $l = self::get($pdo, $id);
        if (!$l) throw new InvalidArgumentException('That listing isn\'t there any more.');
        $street = mb_substr(trim(strip_tags($street)), 0, 160); $city = mb_substr(trim(strip_tags($city)), 0, 80);
        $state = strtoupper(substr(preg_replace('/[^A-Za-z]/', '', $state), 0, 2)); $zip = substr(preg_replace('/\D/', '', $zip), 0, 5);
        if ($street === '' || $city === '' || strlen($state) !== 2 || strlen($zip) !== 5) throw new InvalidArgumentException('Give the street address, town, state and 5-digit ZIP.');
        foreach (['address' => $street, 'city' => $city, 'state' => $state] as $k => $v) self::putLocked($pdo, $id, $k, $v, $role === 'owner' ? 'owner' : 'admin');
        $pdo->prepare('UPDATE entities SET primary_zip = ?, latitude = NULL, longitude = NULL, updated_at = NOW() WHERE id = ?')->execute([$zip, $id]);
        $pdo->prepare("DELETE FROM entity_metadata WHERE entity_id = ? AND meta_key = 'geocode'")->execute([$id]);   // a new address: look it up afresh
        $pt = null;
        try { $pt = Geocoder::locateOne($pdo, $id); } catch (Throwable $e) { error_log('setAddress geocode: ' . $e->getMessage()); }
        if (!$pt) {   // not placed: the new ZIP's middle, shown as approximate
            $z = $pdo->prepare('SELECT latitude, longitude FROM zip_coordinates WHERE zip = ? LIMIT 1'); $z->execute([$zip]);
            if ($c = $z->fetch(PDO::FETCH_ASSOC)) {
                $pdo->prepare('UPDATE entities SET latitude = ?, longitude = ? WHERE id = ?')->execute([$c['latitude'], $c['longitude'], $id]);
                require_once __DIR__ . '/Nations.php';
                Nations::guardNow($pdo, $id, 'zip-middle');   // #489 r2 (R33): a ZIP's middle on a nation's land shows only at a public place near, or none
            }
        }
        require_once __DIR__ . '/Identity.php';
        Identity::syncFromListing($pdo, $id, $role === 'owner' ? 'owner' : 'admin', $uid);   // the new address goes into its identity (decisions/0133)
        self::reindex($pdo, $id);
        return self::get($pdo, $id) ?? $l;
    }

    /** A value a person set: locked, so a crawl never overwrites it. */
    private static function putLocked(PDO $pdo, int $id, string $key, string $value, string $source): void
    {
        $v = json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $up = $pdo->prepare("UPDATE entity_metadata SET meta_value = ?, source_type = ?, is_locked = 1, updated_at = NOW() WHERE entity_id = ? AND meta_key = ?");
        $up->execute([$v, $source, $id, $key]);
        if ($up->rowCount() === 0) {
            $pdo->prepare("INSERT INTO entity_metadata (entity_id, meta_key, meta_value, source_type, is_locked, created_at, updated_at) VALUES (?, ?, ?, ?, 1, NOW(), NOW())")
                ->execute([$id, $key, $v, $source]);
        }
    }

    private static function reindex(PDO $pdo, int $id): void
    {
        try { require_once __DIR__ . '/SearchIndex.php'; if (SearchIndex::ready($pdo)) SearchIndex::indexListings($pdo, [$id]); } catch (Throwable $e) { error_log('pin reindex: ' . $e->getMessage()); }
    }
}
