<?php
// Support #326 r2b (Jason, moves 810/811): a merge is never held for what both towns have; it folds it. Same-named guide towns become the kept
// town's one, with every guide and reference moved (a guide that can't share the kept one's key keeps its words under its old key); the same
// situation gap keeps the open or newest; the same crawl job keeps the active one; same-named sub-groups keep the kept town's. Two guides that
// look alike open one support task (Tier 3) after the run. Each fold has its ledger row and Undo. Required by place-cleanup.php ($t, $app).
declare(strict_types=1);

if (!class_exists('SupportIntake')) {
    final class SupportIntake
    {
        public static array $calls = [];
        public static bool $fail = false;
        public static function receive(string $source, array $payload, ?PDO $pdo = null): array
        {
            if (self::$fail) throw new RuntimeException('the door is shut (test)');
            self::$calls[] = [$source, $payload];
            return ['id' => count(self::$calls), 'ticket_no' => 'S-' . count(self::$calls), 'created' => true];
        }
    }
}
(function () { $r = new ReflectionProperty(PlaceCleanup::class, 'ready'); $r->setAccessible(true); $r->setValue(null, false); })();   // a new database: its ledger tables

$db = new PDO('sqlite::memory:');
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
foreach ([
    'CREATE TABLE hubs (id INTEGER PRIMARY KEY, slug TEXT, name TEXT, hub_number INT)',
    'CREATE TABLE hub_counties (id INTEGER PRIMARY KEY AUTOINCREMENT, hub_number INT, state TEXT, county TEXT, geo_hub_id INT)',
    'CREATE TABLE geo_hubs (id INTEGER PRIMARY KEY, hub_id INT, slug TEXT, name TEXT, status TEXT, sort_order INT)',
    'CREATE TABLE micro_clusters (id INTEGER PRIMARY KEY AUTOINCREMENT, geo_hub_id INT, slug TEXT, name TEXT, primary_zip TEXT, associated_zips TEXT, center_lat REAL, center_lon REAL, source TEXT, confidence_score REAL, created_at TEXT, updated_at TEXT)',
    'CREATE TABLE zip_coordinates (id INTEGER PRIMARY KEY AUTOINCREMENT, zip TEXT, city TEXT, state TEXT, county TEXT, latitude REAL, longitude REAL, population INT)',
    'CREATE TABLE entities (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, primary_zip TEXT, micro_cluster_id INT NULL)',
    'CREATE TABLE users (id INTEGER PRIMARY KEY AUTOINCREMENT, home_cluster_id INT NULL, area_zip TEXT)',
    'CREATE TABLE cluster_overrides (id INTEGER PRIMARY KEY AUTOINCREMENT, entity_id INT, forced_cluster_id INT)',
    'CREATE TABLE user_places (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INT, level TEXT, scope_slug TEXT)',
    // the live tables' unique keys (their migrations): a fold is what lets the merge's repoint pass them
    'CREATE TABLE cluster_subgroups (id INTEGER PRIMARY KEY AUTOINCREMENT, cluster_id INT, name TEXT COLLATE NOCASE, aliases TEXT NULL, status TEXT, mentions INT, examples TEXT NULL, reviewed_at TEXT NULL, UNIQUE (cluster_id, name))',
    'CREATE TABLE anchors (id INTEGER PRIMARY KEY AUTOINCREMENT, cluster_id INT NULL, slug TEXT UNIQUE, name TEXT, zips TEXT, state TEXT)',
    "CREATE TABLE situation_gaps (id INTEGER PRIMARY KEY AUTOINCREMENT, need_key TEXT, cluster_id INT NULL, status TEXT, note TEXT NOT NULL DEFAULT '', searches INT, found INT, tier1_job_id INT NULL, updated_at TEXT, UNIQUE (need_key, cluster_id))",
    'CREATE TABLE crawl_jobs (id INTEGER PRIMARY KEY AUTOINCREMENT, cluster_id INT NULL, group_label TEXT, priority INT, status TEXT, updated_at TEXT, UNIQUE (cluster_id, group_label))',
    'CREATE TABLE town_crawl_jobs (id INTEGER PRIMARY KEY AUTOINCREMENT, anchor_id INT, place_key TEXT, group_label TEXT, priority INT, status TEXT, updated_at TEXT, UNIQUE (place_key, group_label))',
    'CREATE TABLE place_guides (id INTEGER PRIMARY KEY AUTOINCREMENT, place_key TEXT UNIQUE, sections TEXT, field_notes TEXT)',
    'CREATE TABLE resource_guides (id INTEGER PRIMARY KEY AUTOINCREMENT, area_key TEXT UNIQUE, title TEXT)',
    'CREATE TABLE place_stories (id INTEGER PRIMARY KEY AUTOINCREMENT, place_key TEXT UNIQUE, title TEXT, body TEXT)',
    'CREATE TABLE guide_requests (id INTEGER PRIMARY KEY AUTOINCREMENT, place_key TEXT, label TEXT)',
    'CREATE TABLE content_tags (id INTEGER PRIMARY KEY AUTOINCREMENT, src TEXT, place_key TEXT, ref TEXT, name TEXT)',
    'CREATE TABLE journeys (id INTEGER PRIMARY KEY AUTOINCREMENT, title TEXT, place_key TEXT, scope_keys TEXT)',
    'CREATE TABLE search_opens (q TEXT, place_key TEXT, day TEXT, n INT, PRIMARY KEY (q, place_key, day))',   // no id: matched by every column
] as $sql) $db->exec($sql);
$db->exec("INSERT INTO hubs VALUES (9, 'ancient-america', 'Ancient America', 9)");
$db->exec("INSERT INTO hub_counties (hub_number, state, county, geo_hub_id) VALUES (9, 'NM', 'Bernalillo', 4), (9, 'AZ', 'Navajo', 1)");
$db->exec("INSERT INTO geo_hubs VALUES (1, 9, 'ancient-borderlands', 'The Ancient Borderlands & Painted Desert', 'active', 1), (4, 9, 'albuquerque-metro', 'Albuquerque Metropolitan Core', 'planned', 4)");
$db->exec("INSERT INTO zip_coordinates (zip, city, state, county, latitude, longitude, population) VALUES ('87120', 'Albuquerque', 'NM', 'Bernalillo', 35.14, -106.7, 60000), ('87102', 'Albuquerque', 'NM', 'Bernalillo', 35.08, -106.65, 60000)");
$db->exec("INSERT INTO micro_clusters (id, geo_hub_id, slug, name, primary_zip, associated_zips, source, confidence_score) VALUES
    (2, 1, 'cluster-auto-albuquerque', 'Albuquerque (auto-seeded, needs review)', '87120', '[\"87120\"]', 'automated_seed', 1),
    (4, 4, 'cluster-auto-albuquerque', 'Albuquerque (auto-seeded, needs review)', '87102', '[\"87102\"]', 'automated_seed', 1)");
$db->exec("INSERT INTO entities (name, primary_zip, micro_cluster_id) VALUES ('a', '87120', 2), ('b', '87102', 4)");
// guide towns: #10 (the mis-filed town's "Old Town") and #11 (the kept town's) are one; #12 has no twin and moves with the merge
$db->exec("INSERT INTO anchors (id, cluster_id, slug, name, zips, state) VALUES (10, 2, 'old-town-abq', 'Old Town', '87120', 'NM'), (11, 4, 'old-town', 'old town', '87102', 'NM'), (12, 2, 'barelas', 'Barelas', '87120', 'NM')");
$db->exec("INSERT INTO place_guides (id, place_key, sections, field_notes) VALUES (1, 'town:11', '{\"intro\":\"Kept town words\"}', ''), (2, 'town:10', '{\"intro\":\"A person wrote this\"}', 'their notes'), (3, 'town:12', '{}', '')");
$db->exec("INSERT INTO place_stories (id, place_key, title, body) VALUES (1, 'town:10', 'Route 66', 'Its story')");
$db->exec("INSERT INTO resource_guides (id, area_key, title) VALUES (1, 'town:old-town-abq', 'Old Town lines'), (2, 'town:old-town', 'Old Town Lines'), (3, 'sub:1', 'Nob Hill lines')");
$db->exec("INSERT INTO guide_requests (id, place_key, label) VALUES (1, 'town:10', 'Old Town'), (2, 'town:110', 'not this one')");
$db->exec("INSERT INTO content_tags (id, src, place_key, ref, name) VALUES (1, 'guide:town:10', 'town:10', 'town:10', 'Old Town'), (2, 'guide:town:11', 'town:11', 'entity:3', 'x')");
$db->exec("INSERT INTO journeys (id, title, place_key, scope_keys) VALUES (1, 'A walk', 'cluster:2', '|cluster:2|town:10|'), (2, 'Two towns', 'town:11', '|town:10|town:11|')");
$db->exec("INSERT INTO search_opens VALUES ('pizza', 'town:10', '2026-12-01', 3), ('tacos', 'town:10', '2026-12-01', 1), ('tacos', 'town:11', '2026-12-01', 2)");
$db->exec("INSERT INTO town_crawl_jobs (id, anchor_id, place_key, group_label, priority, status, updated_at) VALUES
    (1, 10, 'town:10', 'town:eat', 1000, 'queued', '2026-12-01'), (2, 11, 'town:11', 'town:eat', 1005, 'done', '2026-12-02'), (3, 10, 'town:10', 'town:stay', 1000, 'queued', '2026-12-01')");
// situation gaps: urgent-care open here, filled there (the open one stays); crawl jobs: a queued one beats a done one, the newer of two failed ones stays
$db->exec("INSERT INTO crawl_jobs (id, cluster_id, group_label, priority, status, updated_at) VALUES (1, 2, 'sit:pharm', 10, 'queued', '2026-12-01'), (2, 4, 'sit:pharm', 50, 'done', '2026-12-05'),
    (3, 2, 'food', 5, 'failed', '2026-11-01'), (4, 4, 'food', 7, 'failed', '2026-12-01')");
$db->exec("INSERT INTO situation_gaps (id, need_key, cluster_id, status, note, searches, found, tier1_job_id, updated_at) VALUES
    (1, 'urgent-care', 2, 'open', 'asked 4 times', 4, 0, NULL, '2026-12-01'), (2, 'urgent-care', 4, 'filled', 'Answered within 25 miles now.', 2, 1, NULL, '2026-12-03'),
    (3, 'pharmacy', 4, 'tier1', '', 3, 0, 2, '2026-12-05')");
$db->exec("INSERT INTO cluster_subgroups (id, cluster_id, name, aliases, status, mentions, examples, reviewed_at) VALUES
    (1, 2, 'Nob Hill', '[\"Nob Hill District\"]', 'suggested', 3, '[{\"entity_id\":1,\"text\":\"in Nob Hill\"}]', NULL), (2, 4, 'nob hill', NULL, 'accepted', 5, NULL, '2026-12-01')");

$q = fn (string $sql) => $db->query($sql)->fetchColumn();
$rows = fn (string $sql) => $db->query($sql)->fetchAll(PDO::FETCH_NUM);
$tables = ['micro_clusters', 'entities', 'anchors', 'place_guides', 'place_stories', 'resource_guides', 'guide_requests', 'content_tags', 'journeys', 'town_crawl_jobs', 'situation_gaps', 'crawl_jobs', 'cluster_subgroups'];
$snapF = function () use ($db, $tables) {
    $o = [];
    foreach ($tables as $tb) $o[$tb] = array_map(fn ($r) => array_diff_key($r, ['updated_at' => 1]), $db->query("SELECT * FROM $tb ORDER BY id")->fetchAll(PDO::FETCH_ASSOC));
    $o['search_opens'] = $db->query('SELECT * FROM search_opens ORDER BY q, place_key')->fetchAll(PDO::FETCH_ASSOC);
    return $o;
};
$beforeF = $snapF();
$keep = ['micro_clusters' => 1];   // micro_clusters' updated_at moves with any change; the rest keep theirs

// ---- the preview: one merge, five folds, nothing held
$pf = PlaceCleanup::plan($db);
$mf = $pf['moves'][0] ?? [];
$t('r2b preview: #2 merges into #4 and nothing is held, though both have Old Town, urgent-care, sit:pharm, food and Nob Hill', count($pf['moves']) === 1 && ($mf['kind'] ?? '') === 'merge' && ($mf['into'] ?? 0) === 4 && $pf['held'] === [], $pf);
$t('…it names each fold (guide town, situation gap, crawl jobs, sub-group): 5', $pf['counts']['folds'] === 5 && str_contains($mf['why'], 'guide town "Old Town"') && str_contains($mf['why'], 'situation gap "urgent-care"')
    && str_contains($mf['why'], 'crawl job "sit:pharm"') && str_contains($mf['why'], 'sub-group "Nob Hill"'), $mf['why'] ?? '');
$t('…and the preview writes nothing', $snapF() === $beforeF);

// ---- apply
$rf = PlaceCleanup::apply($db, $pf['hash'], 1, 'Test Admin');
$t('apply: the merge completes, with 5 folds', $rf['counts']['merge'] === 1 && $rf['counts']['folds'] === 5, $rf['counts']);
$t('guide town: #10 is removed; #11 survives (the kept town\'s), with both towns\' ZIPs; Barelas (#12, no twin) moves with the merge', $q('SELECT COUNT(*) FROM anchors WHERE id = 10') == 0
    && $q('SELECT zips FROM anchors WHERE id = 11') === '87102,87120' && (int) $q('SELECT cluster_id FROM anchors WHERE id = 12') === 4 && (int) $q('SELECT cluster_id FROM anchors WHERE id = 11') === 4, $rows('SELECT * FROM anchors'));
$t('…its story, guide request, content tags and journeys now name town:11 (one town, many guides); a key that only looks alike (town:110) is left', $q('SELECT place_key FROM place_stories WHERE id = 1') === 'town:11'
    && $q('SELECT place_key FROM guide_requests WHERE id = 1') === 'town:11' && $q('SELECT place_key FROM guide_requests WHERE id = 2') === 'town:110'
    && $rows('SELECT src, place_key, ref FROM content_tags WHERE id = 1') === [['guide:town:11', 'town:11', 'town:11']], $rows('SELECT * FROM content_tags'));
$t('…a scope list names it once: |cluster:2|town:11| and |town:11|', $q('SELECT scope_keys FROM journeys WHERE id = 1') === '|cluster:2|town:11|' && $q('SELECT scope_keys FROM journeys WHERE id = 2') === '|town:11|', $rows('SELECT * FROM journeys'));
$t('…a table with no id is matched by its row: pizza moves; tacos, which the kept town already counts that day, stays', $rows("SELECT q, place_key, n FROM search_opens ORDER BY q, place_key") === [['pizza', 'town:11', 3], ['tacos', 'town:10', 1], ['tacos', 'town:11', 2]], $rows('SELECT * FROM search_opens'));
$t('…its town crawl jobs: town:eat keeps the queued one at the higher priority, on #11; town:stay moves; the done one is removed', $rows('SELECT id, anchor_id, place_key, priority, status FROM town_crawl_jobs ORDER BY id')
    === [[1, 11, 'town:11', 1005, 'queued'], [3, 11, 'town:11', 1000, 'queued']], $rows('SELECT * FROM town_crawl_jobs'));
$t('a person\'s words are never merged or edited (0164): the folded town\'s guide keeps its words under its old key (the kept town has its own); the kept guide is as it was',
    $rows('SELECT place_key, sections, field_notes FROM place_guides ORDER BY id') === [['town:11', '{"intro":"Kept town words"}', ''], ['town:10', '{"intro":"A person wrote this"}', 'their notes'], ['town:12', '{}', '']]
    && $q('SELECT area_key FROM resource_guides WHERE id = 1') === 'town:old-town-abq' && $q('SELECT title FROM resource_guides WHERE id = 1') === 'Old Town lines', $rows('SELECT * FROM place_guides'));
$t('situation gap: the open one stays (on the kept town), with both notes and both towns\' searches; the filled one is removed', $rows('SELECT id, cluster_id, status, note, searches, found FROM situation_gaps WHERE need_key = \'urgent-care\'')
    === [[1, 4, 'open', 'asked 4 times · Answered within 25 miles now.', 6, 1]], $rows('SELECT * FROM situation_gaps'));
$t('crawl job: the queued sit:pharm stays at the higher priority, and the gap that named the done one names it; of two failed food jobs the newer stays',
    $rows('SELECT id, cluster_id, group_label, priority, status FROM crawl_jobs ORDER BY id') === [[1, 4, 'sit:pharm', 50, 'queued'], [4, 4, 'food', 7, 'failed']] && (int) $q('SELECT tier1_job_id FROM situation_gaps WHERE id = 3') === 1, $rows('SELECT * FROM crawl_jobs'));
$t('sub-group: the kept town\'s (accepted, a person\'s review) stays, with the other\'s spellings and example, and the higher count; what named sub:1 names sub:2',
    $rows('SELECT id, cluster_id, status, mentions FROM cluster_subgroups') === [[2, 4, 'accepted', 5]] && json_decode((string) $q('SELECT aliases FROM cluster_subgroups WHERE id = 2'), true) === ['Nob Hill District', 'Nob Hill']
    && json_decode((string) $q('SELECT examples FROM cluster_subgroups WHERE id = 2'), true) === [['entity_id' => 1, 'text' => 'in Nob Hill']] && $q('SELECT area_key FROM resource_guides WHERE id = 3') === 'sub:2', $rows('SELECT * FROM cluster_subgroups'));
$t('nothing points at the removed town or the removed guide town but the guides kept under their old keys', (int) $q('SELECT COUNT(*) FROM anchors WHERE cluster_id = 2') + (int) $q('SELECT COUNT(*) FROM situation_gaps WHERE cluster_id = 2')
    + (int) $q('SELECT COUNT(*) FROM crawl_jobs WHERE cluster_id = 2') + (int) $q('SELECT COUNT(*) FROM cluster_subgroups WHERE cluster_id = 2') + (int) $q("SELECT COUNT(*) FROM town_crawl_jobs WHERE anchor_id = 10 OR place_key = 'town:10'")
    + (int) $q("SELECT COUNT(*) FROM content_tags WHERE place_key = 'town:10' OR ref = 'town:10' OR src LIKE '%town:10'") + (int) $q("SELECT COUNT(*) FROM journeys WHERE scope_keys LIKE '%|town:10|%'") === 0);
$t('a ledger row for every fold (5) and the merge, each fold with the row it removed', (int) $q("SELECT COUNT(*) FROM place_cleanup_moves WHERE kind = 'fold'") === 5 && (int) $q("SELECT COUNT(*) FROM place_cleanup_moves WHERE kind = 'merge'") === 1
    && json_decode((string) $q("SELECT before_json FROM place_cleanup_moves WHERE kind = 'fold' AND cluster_name LIKE 'guide town%'"), true)['removed']['name'] === 'Old Town', $rows('SELECT kind, cluster_name, to_label, why FROM place_cleanup_moves'));
$t('…each in words', str_contains((string) $q("SELECT why FROM place_cleanup_moves WHERE cluster_name LIKE 'guide town%'"), 'kept under the old key') && str_contains(PlaceCleanup::words($rf['counts']), '5 folded into the kept town'), PlaceCleanup::words($rf['counts']));

// ---- the content review task: one per pair of guides that look alike, after the run, Tier 3, both linked
$calls = SupportIntake::$calls;
$ids = array_map(fn ($c) => $c[1]['id'], $calls);
$t('two support tasks opened by the site: the two city guides (one per place) and the two Old Town resource guides', count($calls) === 2 && in_array('guide-dup-place_guides-1-2', $ids, true) && in_array('guide-dup-resource_guides-2-1', $ids, true), $ids);
$t('…through the system door, Tier 3, in the guides\' section (the Editorial Director\'s content review), both guides named, saying nothing waits on it',
    $calls[0][0] === 'system' && $calls[0][1]['tier'] === 3 && $calls[0][1]['component'] === 'explore/place_guides' && str_contains($calls[0][1]['detail'], 'town:11') && str_contains($calls[0][1]['detail'], 'town:10')
    && str_contains($calls[0][1]['detail'], 'nothing waits on this') && str_contains($calls[0][1]['detail'], 'never merges or edits'), $calls[0] ?? null);
$t('…and the run records them', count(json_decode((string) $q('SELECT counts FROM place_cleanup_runs WHERE id = ' . (int) $rf['run']), true)['review'] ?? []) === 2 && str_contains(PlaceCleanup::words($rf['counts']), '2 pairs of guides'), $rf['counts']);

// ---- Undo: every fold and the merge, back as they were
$nf = PlaceCleanup::undo($db, $rf['run'], 'Test Admin');
$afterF = $snapF();
$t('Undo: every town, guide town, guide, key, crawl job, gap and sub-group back as it was, with its own id', array_diff_key($afterF, $keep) === array_diff_key($beforeF, $keep)
    && array_map(fn ($r) => array_diff_key($r, ['updated_at' => 1]), $afterF['micro_clusters']) === array_map(fn ($r) => array_diff_key($r, ['updated_at' => 1]), $beforeF['micro_clusters']), [$nf, array_udiff_assoc($afterF, $beforeF, fn ($a, $b) => $a === $b ? 0 : 1)]);
$t('…it says what it did: 6 of 6 put back', str_contains($nf, '6 of 6 put back'), $nf);

// ---- Undo leaves what a person changed since, and names it; a task that can't open never stops the run
SupportIntake::$fail = true;
$pg = PlaceCleanup::plan($db);
$rg = PlaceCleanup::apply($db, $pg['hash'], 1, 'Test Admin');
$t('a content review task that can\'t open is named in the run; the run stands', $rg['counts']['folds'] === 5 && count(array_filter($rg['counts']['review'] ?? [], fn ($x) => isset($x['error']))) === 2
    && (int) $q('SELECT COUNT(*) FROM anchors WHERE id = 10') === 0, $rg['counts']);
SupportIntake::$fail = false;
$db->exec("UPDATE guide_requests SET place_key = 'town:12' WHERE id = 1");   // a person points the request elsewhere after the run
$db->exec("UPDATE situation_gaps SET note = 'a person''s note' WHERE id = 1");   // the surviving gap changed since
$ng = PlaceCleanup::undo($db, $rg['run'], 'Test Admin');
$t('Undo restores only what is still where the run left it: the request moved since stays, and is named', $q('SELECT place_key FROM guide_requests WHERE id = 1') === 'town:12' && str_contains($ng, 'guide_requests #1 (changed since'), $ng);
$t('…the gap changed since keeps its new note, and is named; the gap it folded is back', $q('SELECT note FROM situation_gaps WHERE id = 1') === 'a person\'s note' && str_contains($ng, 'situation gap #1 (changed since') && (int) $q('SELECT COUNT(*) FROM situation_gaps WHERE id = 2') === 1, $ng);
$t('…and everything else is back (guide town #10, its jobs and its keys)', (int) $q('SELECT COUNT(*) FROM anchors WHERE id = 10') === 1 && $q('SELECT place_key FROM place_stories WHERE id = 1') === 'town:10'
    && $rows('SELECT id, anchor_id, priority, status FROM town_crawl_jobs ORDER BY id') === [[1, 10, 1000, 'queued'], [2, 11, 1005, 'done'], [3, 10, 1000, 'queued']] && $q('SELECT scope_keys FROM journeys WHERE id = 2') === '|town:10|town:11|', $ng);
unset($db);
