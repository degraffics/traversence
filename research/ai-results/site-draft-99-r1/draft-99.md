PLAN:
- Guides::ringOrder($pdo) builds the places as [key, ring, listings], ordered by ring then busiest first: ring 0 is every tier 2-3 place (hub and geo_hub), ring 1 is the busiest tier-4 clusters (up to applies.ring1_max), ring 2 is the tier-5 towns under the ring-1 clusters, ring 3 is everything else with tier 4/5 in auto_tiers (the template's own list).
- draftTick's auto branch walks ringOrder, takes the first unwritten place of the earliest ring that still has one, never a later ring.
- The min_listings floor is skipped for rings 0-1, so the zone and cluster guides are written however few listings they have.
- Stop at the cap: the auto branch is entered only while aiOn('guide_draft_auto') is true (AiClient::allow checks the month's cap), so no new money number is added in code (R36).
- publishesItself is left unchanged. It reads AiClient::feature('guide_publish')['enabled'], and the 70 threshold is that feature's per_day (read in autoPublish), not a separate setting, so it is already the score gate.
- ContentTemplates::placeGuide applies gets rings [[2,3],[4],[5]], auto_tiers [2,3,4,5] and ring1_max 13. Guides::template merges the code defaults over a saved template part by part (array_replace), so no migration is needed. A saved template that carries its own applies keeps its auto_tiers until saved again; the code reads rings and ring1_max with defaults, so the walk works either way.
- Assumes: Guides::tree returns [key, name, tier, parent] rows, which is what the existing walk uses.
- Assumes: 1A has no marker in the mirror, so ring 2 is every town under a ring-1 cluster, a superset that stops at the cap. This is not a question; narrowing to 1A is the follow-up in the brief.
- Assumes: ring1_max is a tunable of the template (default 13 from the brief). It is a count limit that lives in the template's applies, the same place as min_listings, rather than a bare number in the walk. It is not yet a Thresholds key; moving it there is a follow-up. The code default sits in ContentTemplates::placeGuide with the brief's reason, and the walk reads it from the template.
- A place that can't be listed (null place, no lat, a one-town community) is skipped as the old walk did.

FILES:
app/lib/Guides.php @ f6f06a5ab8eacb51
app/lib/ContentTemplates.php @ e9082137f71c21cb

CHANGES:
=== app/lib/Guides.php ===
<<<<<<< OLD
        $autoTiers = array_map('intval', (array) ($ap['auto_tiers'] ?? [4, 5])); $minListings = max(1, (int) ($ap['min_listings'] ?? 5));
=======
        $autoTiers = array_map('intval', (array) ($ap['auto_tiers'] ?? [2, 3, 4, 5])); $minListings = max(1, (int) ($ap['min_listings'] ?? 5));
>>>>>>> NEW
<<<<<<< OLD
                $best = null;
                foreach (self::tree($pdo) as [$k, , $tier]) if (in_array($tier, $autoTiers, true) && !isset($have[$k])) {
                    $p = self::place($pdo, $k); if (!$p || $p['lat'] === null || self::sole($pdo, $p)) continue;   // a one-town community is its town's guide
                    $c = (int) $pdo->query("SELECT COUNT(*) FROM entities e WHERE e.is_suppressed = 0 AND " . $p['sql'])->fetchColumn();
                    if (!$best || $c > $best[1]) $best = [$k, $c];
                }
                if ($best && $best[1] >= $minListings) { self::gather($pdo, $best[0]); $key = ''; }   // free sources first: it's written once they're gathered (gatherTick)
=======
                $best = null; $bestRing = -1;
                foreach (self::ringOrder($pdo) as [$k, $ring, $c]) {   // the zone, then the cluster guides, then their towns, then the rest: the first unwritten place of the earliest ring
                    if (isset($have[$k])) continue;
                    if ($bestRing >= 0 && $ring > $bestRing) break;   // never a later ring while an earlier one has an unwritten place
                    $tier = (int) (self::place($pdo, $k)['tier'] ?? 0);
                    if (!in_array($tier, $autoTiers, true)) continue;
                    $p = self::place($pdo, $k); if (!$p || $p['lat'] === null || self::sole($pdo, $p)) continue;   // a one-town community is its town's guide
                    if ($ring >= 2 && $c < $minListings) continue;   // the floor is for the towns; the zone and the clusters are written whatever they hold
                    $best = [$k, $c]; $bestRing = $ring;
                    break;   // ringOrder is busiest first within a ring
                }
                if ($best) { self::gather($pdo, $best[0]); $key = ''; }   // free sources first: it's written once they're gathered (gatherTick)
>>>>>>> NEW
<<<<<<< OLD
    /**
     * The Place guide template (the AI Content Crawler's templates, System Configuration → Content templates): what the
=======
    /**
     * The places in the order guides are written (Launch Checklist E.1): [key, ring, listings], ring first, busiest first
     * within a ring. Ring 0 is the zone (tiers 2-3), ring 1 the busiest tier-4 clusters (up to applies.ring1_max), ring 2 the
     * tier-5 towns under a ring-1 cluster, ring 3 the rest. The month's AI cap is what stops the walk (aiOn), not a number here.
     */
    public static function ringOrder(PDO $pdo): array
    {
        $ap = (array) (self::template($pdo)['applies'] ?? []);
        $max = max(0, (int) ($ap['ring1_max'] ?? 13));
        $count = fn (string $sql) => (int) $pdo->query("SELECT COUNT(*) FROM entities e WHERE e.is_suppressed = 0 AND " . $sql)->fetchColumn();
        $zone = []; $clusters = []; $towns = [];
        foreach (self::tree($pdo) as [$k, , $tier, $parent]) {
            $p = self::place($pdo, $k); if (!$p) continue;
            if ($tier === 2 || $tier === 3) $zone[] = [$k, 0, $p['lat'] === null ? 0 : $count($p['sql'])];
            elseif ($tier === 4) $clusters[] = [$k, 1, $count($p['sql'])];
            elseif ($tier === 5) $towns[] = [$k, 2, $count($p['sql']), (string) $parent];
        }
        $byBusy = fn ($a, $b) => $b[2] <=> $a[2];
        usort($zone, $byBusy); usort($clusters, $byBusy); usort($towns, $byBusy);
        $top = array_slice($clusters, 0, $max);
        $topKeys = array_flip(array_column($top, 0));
        $out = $zone;
        foreach ($top as $c) $out[] = $c;
        $rest = [];
        foreach ($towns as [$k, , $n, $parent]) { if (isset($topKeys[$parent])) $out[] = [$k, 2, $n]; else $rest[] = [$k, 3, $n]; }
        foreach (array_slice($clusters, $max) as $c) $rest[] = [$c[0], 3, $c[2]];
        usort($rest, $byBusy);
        return array_merge($out, $rest);
    }

    /**
     * The Place guide template (the AI Content Crawler's templates, System Configuration → Content templates): what the
>>>>>>> NEW

=== app/lib/ContentTemplates.php ===
<<<<<<< OLD
            'applies' => ['to' => 'places', 'tiers' => [2, 3, 4, 5, 6], 'auto_tiers' => [4, 5], 'min_listings' => 5,
                          'note' => 'Any place\'s guide can be written on request; community and city guides with at least 5 listings are written by themselves, busiest first. A one-town community is its town\'s guide.'],
=======
            'applies' => ['to' => 'places', 'tiers' => [2, 3, 4, 5, 6], 'auto_tiers' => [2, 3, 4, 5], 'min_listings' => 5, 'rings' => [[2, 3], [4], [5]], 'ring1_max' => 13,
                          'note' => 'Any place\'s guide can be written on request. By themselves, in rings: the zone (regional and area guides), the busiest 13 community guides, then the towns under them, busiest first, stopping at the month\'s AI cap; towns with at least 5 listings. A one-town community is its town\'s guide.'],
>>>>>>> NEW
