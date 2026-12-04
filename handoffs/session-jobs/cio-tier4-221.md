# Tier 4 (CIO) review: #221 (S01, map pins expose confidential listings), 2026-12-04

Territory 5 (privacy). Branch claude/wave3-apply (64638f72), draft source `research/ai-results/ready/fix-security-search_listings-php/f01`, read against the live mirror (sync 2026-12-03 20:21; `search_listings.php` diffs only at the map block). Rules: 0044 (confidential listings), R3, R33 (0066 does not apply: listings, not landmarks).

**Verdict: changes: F1 below.** The #221 change itself is right; the finding's goal (no exact location of a confidential listing from the map) is not yet met.

- Pass: `api/search_listings.php` map view. Same `ListingSafety::isConfidential(category_id, raw name)` as the cards; rows dropped before pins and `managedSet`; `truncated` uses the fetched count; nothing else removed; fails closed. The static test matches the draft.
- **F1 (must fix): `api/search.php` is a second map feed with the same leak.** It builds pins (lat, lon, name) from `SearchIndex::rows(... 'geo' => true)` (`search.php:56-58`). `SearchIndex` computes `private_location` per row (`SearchIndex.php:385,401`) but `rows()` never filters on it (`:838` only requires lat/lon). The confidential listing's exact point still goes to any signed-out caller of `/api/search.php`. Fix: in `search.php`'s pin build, skip rows with `private_location` (or add `si.private_location = 0` under `geo`), plus a test; ship with #221.
- F2 (suggested, Tier 3 call, as the draft already asks): list view `distance` (0.1 mi) and the radius-filtered `total` still allow triangulation of confidential listings; null or coarsen under a "Suggest a change to 0044".
- F3: the test is static only; add the draft's live signed-out check (CONF_ID) at the Confirm step for both endpoints.
