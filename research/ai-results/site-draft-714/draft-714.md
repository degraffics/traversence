PLAN:
- Add `LaunchData::scorecard(PDO)`: one row per 1A town (anchors of the cluster whose code is 1A, via `Guides::townsOf`), with listings count, guide status, score, person's read, "no listings" flag and a green/red verdict. Read-only, PHP 8.0.
- `Guides::townsOf` gets an optional `$code` argument (cluster looked up by code, not hand-listed); with `$clusterId = 0` and a code, it returns that cluster's towns.
- tools.php: the `explore/place_guides` list gets a `scorecard` filter option ("1A scorecard") and a Gate 3 column (Green or Red, plus a short reason); a red row's id is the town's guide number, so its existing open link goes to the guide's edit page.
- UniversalSearch: no change (the scorecard reports the note flag; a fix follows only if a town with listings shows it).
- Assumes: micro_clusters has a code column holding "1A" (the ticket says "cluster code"). If it's `short_code`, or the code is on another table, the lookup below must change.
- Assumes: Thresholds GATES has a gate-3 score key; none was given, so the 70 is a named constant citing decisions/0181 §1 gate 3 and is to be moved into Thresholds by the Tier 4 ruling.
- Assumes: UniversalSearch::search returns `results.note` = 'We have no listings in X yet.' for a place outside our areas with nothing near it. The flag is computed by searching the town's name and reading that note.

FILES:
app/lib/LaunchData.php @ new
app/lib/Guides.php @ f6f06a5ab8eacb51
app/admin/tools.php @ 2365aa74237d1c5c

CHANGES:
=== app/lib/LaunchData.php ===
<<<<<<< OLD
=======
<?php
// app/lib/LaunchData.php: the launch checklist's data gate (decisions/0181 §1, gate 3): are Brief A1's towns built,
// each with listings and a guide that passed 0164's checks and a person's read. Read-only: it never writes.
declare(strict_types=1);

require_once __DIR__ . '/Guides.php';
require_once __DIR__ . '/UniversalSearch.php';

final class LaunchData
{
    /** The cluster code of Brief A1's pilot market (decisions/0181 §2). */
    public const CLUSTER = '1A';
    /** The score a guide needs for gate 3 (decisions/0181 §1, the note on gate 3). */
    public const MIN_SCORE = 70;

    /**
     * One row per 1A town: ['key', 'num', 'name', 'listings', 'status', 'score', 'read', 'note', 'green', 'why'].
     * Green: listings > 0, a live guide scoring at least MIN_SCORE, a person's read, no "no listings" note.
     */
    public static function scorecard(PDO $pdo): array
    {
        $rows = [];
        foreach (Guides::townsOf($pdo, 0, self::CLUSTER) as $t) {
            $key = 'town:' . (int) $t['id'];
            $zips = array_values(array_filter(array_map('trim', explode(',', (string) $t['zips']))));
            $listings = self::count($pdo, $zips);
            $g = Guides::get($pdo, $key);
            $di = json_decode((string) ($g['draft_info'] ?? ''), true);
            $di = is_array($di) ? $di : [];
            $hasGuide = $g['status'] === 'live';
            $score = array_key_exists('confidence', $di) ? Guides::score($pdo, $key, $di)[0] : null;
            // a person's read: published or kept by a person, never auto_published
            $read = $hasGuide && empty($di['auto_published']);
            $note = $listings > 0 && self::hasNote($pdo, (string) $t['name']);
            $why = [];
            if ($listings < 1) $why[] = 'no listings';
            if (!$hasGuide) $why[] = 'no live guide';
            if ($score === null || $score < self::MIN_SCORE) $why[] = 'score ' . ($score === null ? 'none' : $score) . ' under ' . self::MIN_SCORE;
            if (!$read) $why[] = 'no person\'s read';
            if ($note) $why[] = '"no listings" note shown';
            $rows[] = ['key' => $key, 'num' => Guides::num($key), 'name' => (string) $t['name'], 'listings' => $listings, 'status' => (string) $g['status'],
                       'score' => $score, 'read' => $read, 'note' => $note, 'green' => !$why, 'why' => implode('; ', $why)];
        }
        return $rows;
    }

    /** Live listings in the town's ZIPs (the same ones the guide's town scope counts). */
    private static function count(PDO $pdo, array $zips): int
    {
        if (!$zips) return 0;
        $st = $pdo->prepare("SELECT COUNT(*) FROM entities e WHERE e.entity_type = 'merchant' AND e.is_suppressed = 0 AND e.status IN ('unclaimed','claimed-unverified','pending-verification','verified') AND e.primary_zip IN (" . implode(',', array_fill(0, count($zips), '?')) . ')');
        $st->execute($zips);
        return (int) $st->fetchColumn();
    }

    /** Does searching the town's name still answer "We have no listings in X yet"? */
    private static function hasNote(PDO $pdo, string $name): bool
    {
        try {
            $r = UniversalSearch::search($pdo, $name, ['no_side' => 1]);
            return str_contains((string) ($r['results']['note'] ?? ''), 'We have no listings in');
        } catch (Throwable $e) { return false; }
    }
}
>>>>>>> NEW

=== app/lib/Guides.php ===
<<<<<<< OLD
    public static function townsOf(PDO $pdo, int $clusterId): array
    {
        if (!self::ready($pdo)) return [];
=======
    public static function townsOf(PDO $pdo, int $clusterId, string $code = ''): array
    {
        if (!self::ready($pdo)) return [];
        if ($code !== '') {   // a cluster by its code (1A), looked up, never hand-listed
            $c = $pdo->prepare('SELECT id FROM micro_clusters WHERE code = ? LIMIT 1'); $c->execute([$code]);
            $clusterId = (int) $c->fetchColumn();
            if (!$clusterId) return [];
        }
>>>>>>> NEW

=== app/admin/tools.php ===
<<<<<<< OLD
        'columns' => [['title', 'Guide', 'name'], ['kind', 'Kind', 'text'], ['parent', 'In', 'text'], ['status', 'Status', 'pill'], ['score', 'Score', 'text'], ['names', 'Names linked', 'text'], ['when', 'Updated', 'date']],
        'filters' => [['tier', 'Kind', ['' => 'Every kind', '2' => 'Regional', '3' => 'Area', '4' => 'Community', '5' => 'City', '6' => 'Neighborhood']], ['status', 'Status', ['' => 'Written', 'all' => 'Every place, written or not', 'live' => 'Live', 'auto' => 'Live (compiled by Claude)', 'review' => 'Claude\'s draft, waiting', 'draft' => 'Draft', 'gathering' => 'Gathering its sources', 'none' => 'Not written', 'held' => 'Names holding it back']]],
        'list' => function (PDO $pdo, array $q) {
            require_once __DIR__ . '/../lib/Guides.php'; require_once __DIR__ . '/../lib/GuideLinks.php';
            if (!Guides::ready($pdo)) return [[], 0, []];
=======
        'columns' => [['title', 'Guide', 'name'], ['kind', 'Kind', 'text'], ['parent', 'In', 'text'], ['status', 'Status', 'pill'], ['score', 'Score', 'text'], ['gate3', 'Gate 3', 'text'], ['names', 'Names linked', 'text'], ['when', 'Updated', 'date']],
        'filters' => [['tier', 'Kind', ['' => 'Every kind', '2' => 'Regional', '3' => 'Area', '4' => 'Community', '5' => 'City', '6' => 'Neighborhood']], ['status', 'Status', ['' => 'Written', 'all' => 'Every place, written or not', 'live' => 'Live', 'auto' => 'Live (compiled by Claude)', 'review' => 'Claude\'s draft, waiting', 'draft' => 'Draft', 'gathering' => 'Gathering its sources', 'none' => 'Not written', 'held' => 'Names holding it back', 'scorecard' => '1A scorecard']]],
        'list' => function (PDO $pdo, array $q) {
            require_once __DIR__ . '/../lib/Guides.php'; require_once __DIR__ . '/../lib/GuideLinks.php'; require_once __DIR__ . '/../lib/LaunchData.php';
            if (!Guides::ready($pdo)) return [[], 0, []];
            $card = [];
            foreach (LaunchData::scorecard($pdo) as $sc) $card[$sc['key']] = $sc;
>>>>>>> NEW
=======
<<<<<<< OLD
                $row = ['id' => Guides::num($k), 'title' => $nm, 'kind' => Guides::TIERS[explode(':', $k)[0]][1], 'parent' => $parent ? ($names[$parent] ?? '') : '',
=======
                $row = ['id' => Guides::num($k), 'title' => $nm, 'kind' => Guides::TIERS[explode(':', $k)[0]][1], 'parent' => $parent ? ($names[$parent] ?? '') : '',
                        'gate3' => isset($card[$k]) ? ($card[$k]['green'] ? 'Green' : 'Red: ' . $card[$k]['why']) : '',
>>>>>>> NEW
=======
<<<<<<< OLD
                $f = (string) ($q['status'] ?? '');
                if ($f === '' ? $st === 'none' : ($f === 'all' ? false : ($f === 'held' ? !$row['held'] : ($f !== $st && !($f === 'live' && $st === 'auto'))))) continue;
=======
                $f = (string) ($q['status'] ?? '');
                if ($f === 'scorecard') { if (!isset($card[$k])) continue; }   // 1A's towns only, each red row opens its guide's edit page
                elseif ($f === '' ? $st === 'none' : ($f === 'all' ? false : ($f === 'held' ? !$row['held'] : ($f !== $st && !($f === 'live' && $st === 'auto'))))) continue;
>>>>>>> NEW
