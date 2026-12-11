PLAN:
- Replace the "auto pick" block in Guides::draftTick with ring order: ring 1 = geo_hub zone (Ancient Borderlands, tier 3), ring 2 = clusters (tier 4), ring 3 = towns (tier 5). A ring opens only when every place in the previous ring has a guide or is skipped. Within a ring, busiest first. The zone skips the min_listings test.
- Guide gate unchanged: the block is still entered only when AiClient::allow for 'guide_draft_auto' passes (spend stays under the $40 cap); gathering and writing are unchanged.
- ContentTemplates::placeGuide: auto_tiers default [3,4,5] and the note names the ring order.
- draftTick also forces tier 3 into $autoTiers while the zone is unwritten (the saved template overrides the code default).
- A place is "have" when draft_status is set or sections are written. It is "skipped" when it has no coordinates, is a sole-town, or is under min_listings. The zone is exempt from the min_listings test.
- Assumes: the Ancient Borderlands geo_hub is the only tier-3 place in scope, so ring 1 is every tier-3 place; the name isn't matched, because no name is given in the ticket.
- Assumes: Guides::tree returns [key, name, tier, parent], as shown.
- Assumes: a ring's emptiness counts as open, so a ring with no places at all is passed over.
- Not changed: the admin ring-progress line and the 200-mi launch-area limit (follow-up per ticket). The test file tools/guide-tests/test_guide_rings.py is written by the applying session.

FILES:
app/lib/Guides.php @ f6f06a5ab8eacb51
app/lib/ContentTemplates.php @ e9082137f71c21cb

CHANGES:
=== app/lib/Guides.php ===
<<<<<<< OLD
        $autoTiers = array_map('intval', (array) ($ap['auto_tiers'] ?? [4, 5])); $minListings = max(1, (int) ($ap['min_listings'] ?? 5));
=======
        $autoTiers = array_map('intval', (array) ($ap['auto_tiers'] ?? [3, 4, 5])); $minListings = max(1, (int) ($ap['min_listings'] ?? 5));
        if (!in_array(3, $autoTiers, true)) $autoTiers[] = 3;   // the saved template overrides the code default: the zone's ring is always on (decisions/0181 E1)
>>>>>>> NEW
=== app/lib/Guides.php ===
<<<<<<< OLD
                $best = null;
                foreach (self::tree($pdo) as [$k, , $tier]) if (in_array($tier, $autoTiers, true) && !isset($have[$k])) {
                    $p = self::place($pdo, $k); if (!$p || $p['lat'] === null || self::sole($pdo, $p)) continue;   // a one-town community is its town's guide
                    $c = (int) $pdo->query("SELECT COUNT(*) FROM entities e WHERE e.is_suppressed = 0 AND " . $p['sql'])->fetchColumn();
                    if (!$best || $c > $best[1]) $best = [$k, $c];
                }
                if ($best && $best[1] >= $minListings) { self::gather($pdo, $best[0]); $key = ''; }   // free sources first: it's written once they're gathered (gatherTick)
=======
                $best = null;
                $tree = self::tree($pdo);
                foreach ([3, 4, 5] as $ring) {   // guides go in rings: the zone (3), the micro-clusters (4), then 1A's towns (5); a ring opens when the one before is written or skipped
                    if (!in_array($ring, $autoTiers, true)) continue;
                    $open = false;
                    foreach ($tree as [$k, , $tier]) if ($tier === $ring) {
                        $p = self::place($pdo, $k); if (!$p || $p['lat'] === null || self::sole($pdo, $p)) continue;   // skipped: no coordinates, or a one-town community (its town's guide)
                        $c = (int) $pdo->query("SELECT COUNT(*) FROM entities e WHERE e.is_suppressed = 0 AND " . $p['sql'])->fetchColumn();
                        if ($ring !== 3 && $c < $minListings) continue;   // skipped: under min_listings (the zone is exempt)
                        if (isset($have[$k])) continue;   // already has a guide
                        $open = true;
                        if (!$best || $c > $best[1]) $best = [$k, $c];
                    }
                    if ($open) break;   // this ring still has unwritten places: the next ring waits
                }
                if ($best) { self::gather($pdo, $best[0]); $key = ''; }   // free sources first: it's written once they're gathered (gatherTick)
>>>>>>> NEW
=== app/lib/ContentTemplates.php ===
<<<<<<< OLD
            'applies' => ['to' => 'places', 'tiers' => [2, 3, 4, 5, 6], 'auto_tiers' => [4, 5], 'min_listings' => 5,
                          'note' => 'Any place\'s guide can be written on request; community and city guides with at least 5 listings are written by themselves, busiest first. A one-town community is its town\'s guide.'],
=======
            'applies' => ['to' => 'places', 'tiers' => [2, 3, 4, 5, 6], 'auto_tiers' => [3, 4, 5], 'min_listings' => 5,
                          'note' => 'Any place\'s guide can be written on request. By themselves guides go in rings, busiest first inside a ring: the zone (area, tier 3), then the micro-cluster guides (tier 4), then 1A\'s towns (tier 5); a ring opens only when every place in the one before has a guide or is skipped (no coordinates, a one-town community, under 5 listings; the zone skips the listings test). A one-town community is its town\'s guide.'],
>>>>>>> NEW
