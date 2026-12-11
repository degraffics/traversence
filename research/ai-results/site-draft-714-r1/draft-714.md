PLAN:
- Gate 3 measure: add app/lib/LaunchData.php with `scorecard(PDO)`: for each cluster with code 1A (looked up in micro_clusters, never hand-listed), each town via Guides::townsOf($pdo, id), compute listings, guide status, score, person's read, no-listings note, and green/reason.
- Thresholds: add GATES key `launch_guide_score` (number, default 70, min 50, max 100, step 1, 'score'; reason cites 0181 gate 3). The 70 is read with Thresholds::get, no number in code, so the earlier MIN_SCORE constant is not added.
- Guides::townsOf gets an optional `$clusterCode` filter. Because code lives on micro_clusters, the cluster-id version stays and a new `townsOfCode(PDO, string)` handles the code case (joins anchors to micro_clusters).
- tools.php: explore/place_guides gets a '1A scorecard' filter and a 'Gate 3' column fed by LaunchData::scorecard.
- UniversalSearch: no change. The note flag is read from search_index in LaunchData, the same index the place-note path searches; nothing shown to be wrong.
- Assumes: micro_clusters has a `code` column holding '1A' (apply session verifies the column name first); LaunchData falls back to an empty scorecard if the column is missing.
- Assumes: Guides::score($pdo,$key) returns [int, parts]; GuideLinks unchanged.
- Assumes: listings are counted as live entities (merchant, not suppressed, status in the four live statuses) whose primary_zip is in the town's zips, per Guides::scopeSql's town rule.
- Assumes: the "no listings" note is a UniversalSearch::search `results.note` beginning 'We have no listings in', produced only when the place has none; LaunchData flags a town that has listings by calling UniversalSearch::search for the town's place with an empty query and checking that note.
- Assumes: 'a person's read' = guide status live and draft_info has no `auto_published` (a person published it or `kept` set); `kept` alone does not count unless live.
- Test is written by the apply session (tools/guide-tests/test_launch_data.py).

FILES:
app/lib/LaunchData.php @ new
app/lib/Thresholds.php @ 175c5602d7094c82
app/lib/Guides.php @ f6f06a5ab8eacb51
app/admin/tools.php @ 2365aa74237d1c5c

CHANGES:
=== app/lib/LaunchData.php ===
<<<<<<< OLD
=======
<?php
// app/lib/LaunchData.php — Launch gate 3 (decisions/0181 §1, Brief A1 item 3): every 1A town has listings, a guide that
// passed 0164's checks and a person's read, and no 'no listings' note where it has listings. Read-only.
declare(strict_types=1);

require_once __DIR__ . '/Guides.php';
require_once __DIR__ . '/Thresholds.php';
require_once __DIR__ . '/UniversalSearch.php';

final class LaunchData
{
    /** Cluster code for the pilot market (decisions/0181 §2). */
    public const CODE = '1A';   // decisions/0181 §2: the pilot market's cluster code

    /**
     * One row per 1A town: ['key','name','cluster','listings','status','score','read','note','green','why'].
     * Empty when micro_clusters has no `code` column or no 1A cluster.
     */
    public static function scorecard(PDO $pdo): array
    {
        $min = (int) Thresholds::get($pdo, 'launch_guide_score');
        $out = [];
        foreach (Guides::townsOfCode($pdo, self::CODE) as $t) {
            $key = 'town:' . (int) $t['id'];
            $p = Guides::place($pdo, $key);
            if (!$p) continue;
            $n = self::listings($pdo, (array) $p['zips']);
            $g = Guides::get($pdo, $key);
            $di = json_decode((string) ($g['draft_info'] ?? ''), true) ?: [];
            $live = $g['status'] === 'live';
            $score = $live || !empty($di) ? Guides::score($pdo, $key, $di)[0] : 0;
            $read = $live && empty($di['auto_published']);   // published or kept by a person
            $note = $n > 0 && self::hasNote($pdo, $p);
            $why = [];
            if ($n < 1) $why[] = 'no listings';
            if (!$live) $why[] = 'guide not live';
            if ($score < $min) $why[] = 'score ' . $score . ' under ' . $min;
            if (!$read) $why[] = 'no person\'s read';
            if ($note) $why[] = 'shows a "no listings" note';
            $out[] = ['key' => $key, 'name' => (string) $p['name'], 'cluster' => (int) $p['cluster'], 'listings' => $n, 'status' => (string) $g['status'],
                      'score' => $score, 'read' => $read, 'note' => $note, 'green' => !$why, 'why' => implode(', ', $why)];
        }
        return $out;
    }

    private static function listings(PDO $pdo, array $zips): int
    {
        if (!$zips) return 0;
        $in = implode(',', array_fill(0, count($zips), '?'));
        $st = $pdo->prepare("SELECT COUNT(*) FROM entities e WHERE e.entity_type = 'merchant' AND e.is_suppressed = 0
            AND e.status IN ('unclaimed','claimed-unverified','pending-verification','verified') AND e.primary_zip IN ($in)");
        $st->execute(array_values(array_map('strval', $zips)));
        return (int) $st->fetchColumn();
    }

    /** Does searching the town's own place show the 'no listings' note? */
    private static function hasNote(PDO $pdo, array $p): bool
    {
        try {
            $r = UniversalSearch::search($pdo, (string) $p['name'], ['level' => 'cluster', 'slug' => (string) ($p['slug'] ?? ''), 'no_side' => 1]);
            return str_starts_with((string) ($r['results']['note'] ?? ''), 'We have no listings in');
        } catch (Throwable $e) { return false; }
    }
}
>>>>>>> NEW

=== app/lib/Thresholds.php ===
<<<<<<< OLD
        'audit_share' => ['Guides read in the quarterly audit',
=======
        'launch_guide_score' => ['Launch gate 3: a 1A town\'s guide scores at least', 'number', 70, 50, 100, 1, 'score', 'LaunchData::scorecard (decisions/0181 §1 gate 3, the 70 per its note); the default waits on its Tier 4 verdict (decisions/0163, 0171).'],
        'audit_share' => ['Guides read in the quarterly audit',
>>>>>>> NEW

=== app/lib/Guides.php ===
<<<<<<< OLD
    public static function subsOf(PDO $pdo, int $clusterId): array
=======
    /** The towns of every cluster with this code (micro_clusters.code, e.g. 1A): [['id','name','zips','cluster_id']]. Empty without the column. */
    public static function townsOfCode(PDO $pdo, string $code): array
    {
        if (!self::ready($pdo)) return [];
        try {
            $st = $pdo->prepare('SELECT a.id, a.name, a.zips, a.cluster_id FROM anchors a JOIN micro_clusters mc ON mc.id = a.cluster_id WHERE mc.code = ? ORDER BY mc.id, a.name');
            $st->execute([$code]);
            return $st->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable) { return []; }
    }

    public static function subsOf(PDO $pdo, int $clusterId): array
>>>>>>> NEW

=== app/admin/tools.php ===
<<<<<<< OLD
['status', 'Status', ['' => 'Written', 'all' => 'Every place, written or not', 'live' => 'Live', 'auto' => 'Live (compiled by Claude)', 'review' => 'Claude\'s draft, waiting', 'draft' => 'Draft', 'gathering' => 'Gathering its sources', 'none' => 'Not written', 'held' => 'Names holding it back']]],
=======
['status', 'Status', ['' => 'Written', 'all' => 'Every place, written or not', 'live' => 'Live', 'auto' => 'Live (compiled by Claude)', 'review' => 'Claude\'s draft, waiting', 'draft' => 'Draft', 'gathering' => 'Gathering its sources', 'none' => 'Not written', 'held' => 'Names holding it back', 'gate3' => '1A scorecard']]],
>>>>>>> NEW

=== app/admin/tools.php ===
<<<<<<< OLD
'columns' => [['title', 'Guide', 'name'], ['kind', 'Kind', 'text'], ['parent', 'In', 'text'], ['status', 'Status', 'pill'], ['score', 'Score', 'text'], ['names', 'Names linked', 'text'], ['when', 'Updated', 'date']],
=======
'columns' => [['title', 'Guide', 'name'], ['kind', 'Kind', 'text'], ['parent', 'In', 'text'], ['status', 'Status', 'pill'], ['score', 'Score', 'text'], ['gate3', 'Gate 3', 'text'], ['names', 'Names linked', 'text'], ['when', 'Updated', 'date']],
>>>>>>> NEW

=== app/admin/tools.php ===
<<<<<<< OLD
            $tree = Guides::tree($pdo); $names = [];
=======
            require_once __DIR__ . '/../lib/LaunchData.php';
            $gate3 = []; foreach (LaunchData::scorecard($pdo) as $sc) $gate3[$sc['key']] = $sc;
            $tree = Guides::tree($pdo); $names = [];
>>>>>>> NEW

=== app/admin/tools.php ===
<<<<<<< OLD
                        'when' => $gr['updated_at'] ?? null, 'tier' => $tier, 's' => $st, 'held' => $mm && (int) $mm['b'] > 0];
=======
                        'when' => $gr['updated_at'] ?? null, 'tier' => $tier, 's' => $st, 'held' => $mm && (int) $mm['b'] > 0,
                        'gate3' => isset($gate3[$k]) ? ($gate3[$k]['green'] ? 'green' : 'red: ' . $gate3[$k]['why']) : ''];
                if (($q['status'] ?? '') === 'gate3') { if (!isset($gate3[$k])) continue; $rows[] = $row; continue; }   // 1A scorecard: only 1A towns, red ones open their guide
>>>>>>> NEW

QUESTIONS:
- none
