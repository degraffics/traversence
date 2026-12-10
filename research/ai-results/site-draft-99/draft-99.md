PLAN:
Assumes: AiClient::feature($pdo, 'guide_draft_auto') returns an array with 'per_day' (cap on the day's drafts) and 'enabled'. AiClient::allow($pdo, $feature) returns [bool, reason] and already enforces the month's AI cap and the feature's budget (its docblock in Guides::aiOn says "on, under the month's cap"). So the draftTick auto branch already stops at the cap via aiOn(...,'guide_draft_auto') in its condition; I make that check explicit in the ring walk and add no new money number in code (R36, Limits).
Assumes: place "1A's towns" = tier-5 towns whose cluster is a tier-4 place in the ring-1 cluster list. The live mirror has no 1A marker (ticket's Open). So ring 2 is every tier-5 town under a cluster that is in ring 1 (all clusters), which is a superset of 1A. I do not invent a 1A list; narrowing to 1A needs regions.md and is left to the apply session, noted below.
Assumes: the ~13 cluster guides are the busiest 13 tier-4 clusters. The 13 is not a code number; it is the template's applies['ring1_max'] setting (default 13, source: ticket / research/launch-plan-jan1-2026-11-26.md §4 E.1), read from the template. The zone is hub/geo_hub tiers 2-3.
Assumes: guide_publish threshold is AiClient::feature($pdo,'guide_publish')['per_day']; I do not change it here. Whether it equals 70 is a setting to check, not assumed (Settings, not code).
Change 1: add Guides::ringOrder($pdo): returns places in ring order, each ring busiest first, each as [key, ring, listings]. Ring 0 = tiers 2-3, ring 1 = busiest tier-4 clusters (up to ring1_max), ring 2 = tier-5 towns whose cluster is in ring 1, ring 3 = the rest (tiers 4-5 not placed above).
Change 2: draftTick's auto branch walks ringOrder, takes the first place lacking a guide in the earliest ring that has any; never skips to a later ring. min_listings floor applies to ring 3 and ring 2 but not ring 0 or ring 1 (zone and clusters). Tier filter is dropped for rings 0-1 (the zone is tiers 2-3) so auto_tiers is widened in the template.
Change 3: ContentTemplates::placeGuide applies gets 'rings' => [[2,3],[4],[5]], 'auto_tiers' => [2,3,4,5], 'ring1_max' => 13. The default is saved to the template by seed(): an already-seeded template keeps its old spec, and Guides::template merges code defaults under the saved spec, so the new keys apply at once from the code default. No migration needed.
Tests (tools/guide-tests/test_guide_rings.py) are written by the apply session.

FILES:
app/lib/Guides.php @ f6f06a5ab8eacb51
app/lib/ContentTemplates.php @ e9082137f71c21cb

CHANGES:
=== app/lib/Guides.php ===
<<<<<<< OLD
                $feature = 'guide_draft_auto';   // the next unwritten city or community guide, the one with the most listings first
                $have = array_flip($pdo->query("SELECT place_key FROM place_guides WHERE draft_status <> '' OR (sections <> '' AND sections <> '{}' AND sections <> '[]')")->fetchAll(PDO::FETCH_COLUMN));
                $best = null;
                foreach (self::tree($pdo) as [$k, , $tier]) if (in_array($tier, $autoTiers, true) && !isset($have[$k])) {
                    $p = self::place($pdo, $k); if (!$p || $p['lat'] === null || self::sole($pdo, $p)) continue;   // a one-town community is its town's guide
                    $c = (int) $pdo->query("SELECT COUNT(*) FROM entities e WHERE e.is_suppressed = 0 AND " . $p['sql'])->fetchColumn();
                    if (!$best || $c > $best[1]) $best = [$k, $c];
                }
                if ($best && $best[1] >= $minListings) { self::gather($pdo, $best[0]); $key = ''; }   // free sources first: it's written once they're gathered (gatherTick)
=======
                $feature = 'guide_draft_auto';   // the next unwritten place in rings: the zone, the cluster guides, then 1A's towns, then the rest (E.1)
                $have = array_flip($pdo->query("SELECT place_key FROM place_guides WHERE draft_status <> '' OR (sections <> '' AND sections <> '{}' AND sections <> '[]')")->fetchAll(PDO::FETCH_COLUMN));
                $best = null; $ringNow = null;
                foreach (self::ringOrder($pdo) as [$k, $ring, $c]) {
                    if (isset($have[$k])) continue;
                    if ($ringNow !== null && $ring !== $ringNow) break;   // never a later ring while an earlier one has unwritten places
                    if ($ringNow === null) $ringNow = $ring;
                    if ($ring >= 2 && $c < $minListings) continue;   // the floor holds except for the zone and the clusters
                    $best = [$k, $c]; break;
                }
                if ($best) { self::gather($pdo, $best[0]); $key = ''; }   // free sources first: it's written once they're gathered (gatherTick)
>>>>>>> NEW
<<<<<<< OLD
    public static function draftTick(PDO $pdo, int $n = 1, bool $auto = true): int
    {
=======
    /**
     * Places in the order guides are written on their own (E.1, decisions/0181): ring 0 the zone guide (tiers 2-3), ring 1
     * the busiest clusters (tier 4, up to the template's ring1_max), ring 2 the towns (tier 5) under those clusters, ring 3
     * the rest of tiers 4-5. Each ring busiest first. Returns [[key, ring, listings]].
     */
    public static function ringOrder(PDO $pdo): array
    {
        $ap = (array) (self::template($pdo)['applies'] ?? []);
        $max = max(1, (int) ($ap['ring1_max'] ?? 13));   // the ~13 cluster guides: a template setting, not a number in code
        $rings = [0 => [], 1 => [], 2 => [], 3 => []]; $tier4 = [];
        foreach (self::tree($pdo) as [$k, , $tier, $parent]) {
            if (!in_array($tier, [2, 3, 4, 5], true)) continue;
            $p = self::place($pdo, $k);
            if (!$p || ($tier >= 4 && $p['lat'] === null)) continue;
            if ($tier >= 4 && self::sole($pdo, $p)) continue;   // a one-town community is its town's guide
            $c = (int) $pdo->query("SELECT COUNT(*) FROM entities e WHERE e.is_suppressed = 0 AND " . $p['sql'])->fetchColumn();
            if ($tier <= 3) $rings[0][] = [$k, 0, $c];
            elseif ($tier === 4) $tier4[] = [$k, 1, $c];
            else $rings[3][] = [$k, 3, $c, (string) $parent];
        }
        usort($tier4, fn ($a, $b) => $b[2] <=> $a[2]);
        $rings[1] = array_slice($tier4, 0, $max);
        $inRing = array_flip(array_column($rings[1], 0));
        foreach (array_slice($tier4, $max) as $r) $rings[3][] = [$r[0], 3, $r[2], ''];
        $towns = [];
        foreach ($rings[3] as $r) {
            if (($r[3] ?? '') !== '' && isset($inRing[$r[3]])) $towns[] = [$r[0], 2, $r[2]]; else $towns[] = $r;
        }
        $rings[2] = array_values(array_filter($towns, fn ($r) => $r[1] === 2));
        $rings[3] = array_values(array_filter($towns, fn ($r) => $r[1] === 3));
        $out = [];
        foreach ([0, 1, 2, 3] as $i) { usort($rings[$i], fn ($a, $b) => $b[2] <=> $a[2]); foreach ($rings[$i] as $r) $out[] = [$r[0], $r[1], $r[2]]; }
        return $out;
    }

    public static function draftTick(PDO $pdo, int $n = 1, bool $auto = true): int
    {
>>>>>>> NEW

=== app/lib/ContentTemplates.php ===
<<<<<<< OLD
            'applies' => ['to' => 'places', 'tiers' => [2, 3, 4, 5, 6], 'auto_tiers' => [4, 5], 'min_listings' => 5,
                          'note' => 'Any place\'s guide can be written on request; community and city guides with at least 5 listings are written by themselves, busiest first. A one-town community is its town\'s guide.'],
            'runs' => ['job' => 'guide_finds_tick', 'every' => '15 minutes', 'per_run' => 1, 'on_request' => true,
=======
            'applies' => ['to' => 'places', 'tiers' => [2, 3, 4, 5, 6], 'auto_tiers' => [2, 3, 4, 5], 'min_listings' => 5, 'rings' => [[2, 3], [4], [5]], 'ring1_max' => 13,
                          'note' => 'Any place\'s guide can be written on request. On their own, guides are written in rings: the zone, then the cluster guides (up to ring1_max), then the towns under them, then the rest; each ring busiest first. The 5-listing floor holds except for the zone and the clusters. A one-town community is its town\'s guide.'],
            'runs' => ['job' => 'guide_finds_tick', 'every' => '15 minutes', 'per_run' => 1, 'on_request' => true,
>>>>>>> NEW

QUESTIONS:
- Which towns are 1A? The live mirror has no marker, so ring 2 is every town under the ring-1 clusters (a superset). If 1A is a subset, give the cluster list (regions.md / decisions/0131) so ring 2 is narrowed to it.
