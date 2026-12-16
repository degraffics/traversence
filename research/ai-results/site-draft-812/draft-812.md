PLAN:
- The timeout comes from the open-now block, which reads every listing's 'hours' row and builds a huge `x.id IN (...)` list. I change it to read hours only for the candidate ids, in batches, and cache the parsed open ids per (mode, day, minute) in a short-lived file.
- The `has` filter becomes one join on (entity_id, meta_key) per key, added to the inner query and shared by the count, the page and the facets. The `x.id IN (...)` list is gone, so the candidate ids come from a bounded pre-query.
- The facets block already runs only when wantFacets, so that stays. The category counts and town counts are separate groupings and I keep them separate. Merging them is not safe: the town counts deliberately ignore the town filter and the category counts ignore the category filter.
- The loose COUNT is already skipped when there are no typed words, so that guard stays.
- Candidate ids for open filtering: run the inner query with all other filters applied (location box, state, has, text, category) but without the open filter, take the ids, read hours for those ids in chunks of 1000, keep the open ones, then apply `x.id IN (okIds)` as before. At 10,000 rows this reads at most the candidates, not the whole directory, and the cache means a repeat of the same (mode, day, minute) skips parsing.
- Assumes: Hours::parse(mixed): array|null, Hours::openAt(?array, int, int): ?bool and Hours::openOn(?array, int): ?bool exist as the current code uses them. I keep their calls unchanged.
- Assumes: sys_get_temp_dir() is writable on the host; if the cache file cannot be written, the code silently falls back to computing without cache.
- The FAQ entry: I was not given the files in app/ui/faq/, only the empty faq.md stub, so I cannot edit the Get Local filter entry in place. The session applying this finds that file (grep for "Open now") and adds that the filter stays quick at full directory size, keeping its "### Question" line so faq.php# anchors still work (R16). faq.md is not changed here.
- Not done here, as the ticket says: the entity_metadata(entity_id,meta_key) index migration and the Table view's client-side filtering.

FILES:
website/api/search_listings.php @ 64bd7f4be87f10a7

CHANGES:
=== website/api/search_listings.php ===
<<<<<<< OLD
    foreach ($has as $h) {
        $where .= " AND EXISTS (SELECT 1 FROM entity_metadata hx WHERE hx.entity_id = x.id AND hx.meta_key = '$h' AND COALESCE(JSON_UNQUOTE(hx.meta_value), '') NOT IN ('', 'null', '[]'))";
    }
=======
    // has=phone/website: one join on (entity_id, meta_key) per key, shared by the count, the page and the facets
    $hasJoin = '';
    foreach ($has as $h) {
        $hasJoin .= " JOIN entity_metadata hx_$h ON hx_$h.entity_id = x.id AND hx_$h.meta_key = '$h' AND COALESCE(JSON_UNQUOTE(hx_$h.meta_value), '') NOT IN ('', 'null', '[]')";   // $h is only 'phone' or 'website' (array_intersect above)
    }
>>>>>>> NEW
<<<<<<< OLD
        // Read every listing's hours once and keep the ones open then; unreadable hours never count as open.
        $okIds = [];
        foreach ($pdo->query("SELECT entity_id, meta_value FROM entity_metadata WHERE meta_key = 'hours'")->fetchAll(PDO::FETCH_ASSOC) as $hr) {
            $week = Hours::parse(json_decode((string)$hr['meta_value'], true) ?? (string)$hr['meta_value']);
            $isOpen = $open === 'now'
                ? Hours::openAt($week, max(0, min(6, $openAt[0] ?? (int)date('w'))), max(0, min(1439, $openAt[1] ?? ((int)date('G') * 60 + (int)date('i')))))
                : Hours::openOn($week, $dayIdx[$open]);
            if ($isOpen === true) $okIds[] = (int)$hr['entity_id'];
        }
        $where .= $okIds ? ' AND x.id IN (' . implode(',', $okIds) . ')' : ' AND 1 = 0';   // integers only
=======
        // Read hours only for the candidates (everything else already applied), not every listing's; unreadable hours never count as open.
        $openDow = max(0, min(6, $openAt[0] ?? (int)date('w')));
        $openMin = max(0, min(1439, $openAt[1] ?? ((int)date('G') * 60 + (int)date('i'))));
        $candSql = "SELECT x.id FROM ($inner) x $hasJoin $where";
        $stmtC = $pdo->prepare($candSql);
        $stmtC->execute($params);
        $candIds = array_map('intval', $stmtC->fetchAll(PDO::FETCH_COLUMN));
        // short-lived cache of each listing's open answer, keyed by mode, day and minute (an answer is true for that minute only)
        $cacheKey = $open === 'now' ? "now-$openDow-$openMin" : "day-" . $dayIdx[$open];
        $cacheFile = sys_get_temp_dir() . '/trav_open_' . preg_replace('/[^a-z0-9-]/', '', $cacheKey) . '.json';
        $known = [];
        if (is_file($cacheFile) && (time() - (int)@filemtime($cacheFile)) < 90) {
            $raw = json_decode((string)@file_get_contents($cacheFile), true);
            if (is_array($raw)) $known = $raw;   // id => 1 (open) or 0 (not open)
        }
        $need = [];
        foreach ($candIds as $cid) { if (!array_key_exists($cid, $known)) $need[] = $cid; }
        foreach (array_chunk($need, 1000) as $chunk) {
            $got = [];
            foreach ($pdo->query("SELECT entity_id, meta_value FROM entity_metadata WHERE meta_key = 'hours' AND entity_id IN (" . implode(',', $chunk) . ')')->fetchAll(PDO::FETCH_ASSOC) as $hr) {   // integers only
                $week = Hours::parse(json_decode((string)$hr['meta_value'], true) ?? (string)$hr['meta_value']);
                $isOpen = $open === 'now' ? Hours::openAt($week, $openDow, $openMin) : Hours::openOn($week, $dayIdx[$open]);
                $got[(int)$hr['entity_id']] = ($isOpen === true) ? 1 : 0;
            }
            foreach ($chunk as $cid) { $known[$cid] = $got[$cid] ?? 0; }   // no readable hours row: never open
        }
        if ($need) @file_put_contents($cacheFile, json_encode($known), LOCK_EX);
        $okIds = [];
        foreach ($candIds as $cid) { if (($known[$cid] ?? 0) === 1) $okIds[] = $cid; }
        $where .= $okIds ? ' AND x.id IN (' . implode(',', $okIds) . ')' : ' AND 1 = 0';   // integers only
>>>>>>> NEW
<<<<<<< OLD
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM ($inner) x $where");
    $stmt->execute($params);
    $total = (int)$stmt->fetchColumn();
=======
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM ($inner) x $hasJoin $where");
    $stmt->execute($params);
    $total = (int)$stmt->fetchColumn();
>>>>>>> NEW
<<<<<<< OLD
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM ($inner) x $where");
        $stmt->execute($params);
        $looseTotal = (int)$stmt->fetchColumn();
=======
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM ($inner) x $hasJoin $where");
        $stmt->execute($params);
        $looseTotal = (int)$stmt->fetchColumn();
>>>>>>> NEW
<<<<<<< OLD
                                 FROM ($pinInner) x $where AND x.lat IS NOT NULL AND x.lon IS NOT NULL
=======
                                 FROM ($pinInner) x $hasJoin $where AND x.lat IS NOT NULL AND x.lon IS NOT NULL
>>>>>>> NEW
<<<<<<< OLD
    $stmt = $pdo->prepare("SELECT x.id FROM ($inner) x $where ORDER BY $order LIMIT $perPage OFFSET $offset");
=======
    $stmt = $pdo->prepare("SELECT x.id FROM ($inner) x $hasJoin $where ORDER BY $order LIMIT $perPage OFFSET $offset");
>>>>>>> NEW
<<<<<<< OLD
            $stmt = $pdo->prepare("SELECT x.category_id AS cid, COUNT(*) AS n FROM ($inner) x $fw GROUP BY x.category_id");
=======
            $stmt = $pdo->prepare("SELECT x.category_id AS cid, COUNT(*) AS n FROM ($inner) x $hasJoin $fw GROUP BY x.category_id");
>>>>>>> NEW
<<<<<<< OLD
            $stmt = $pdo->prepare("SELECT x.city AS city, COUNT(*) AS n FROM ($inner) x $tw AND x.city IS NOT NULL AND x.city <> '' GROUP BY x.city ORDER BY n DESC LIMIT 40");
=======
            $stmt = $pdo->prepare("SELECT x.city AS city, COUNT(*) AS n FROM ($inner) x $hasJoin $tw AND x.city IS NOT NULL AND x.city <> '' GROUP BY x.city ORDER BY n DESC LIMIT 40");
>>>>>>> NEW

QUESTIONS:
- None blocking. The applying session must (a) add the FAQ wording in the existing Get Local filter entry file under app/ui/faq/ (faq.md here is only the stub), keeping its "### Question" line, and (b) write tools/page-audit/getlocal-10k-test.py. It must also check that the 90-second cache window is acceptable, since open=now answers can lag up to the cache age. That window is a fixed number in code, so it should become a Thresholds key under R-limits when the session applies this.
