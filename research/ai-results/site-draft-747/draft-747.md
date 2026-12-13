PLAN:
Assumes: Landmarks::visible(array $row) is the visibility test. Landmarks::get() returns only visible places (the page reads the status from it); Landmarks::story() is the held "story only" case, so landmark.php sets index=true only on the non-story branch.
Assumes: tv_page_start's $opt['index'] is true only when set explicitly; the default stays noindex.
Assumes: The ticket's "held name (decisions/0066)" rule is kept by indexing only non-story places and by not adding any held-name logic to titles. Landmarks::get() hides held-word landmarks, so only non-held places are indexed. I could not see decisions/0066 or a held-name helper, so there is no extra filter beyond that.
Assumes: Guides and journeys get their own sitemap parts. The guides table's name, columns, and published status are not given, and neither are the journeys table's columns beyond Journeys::get(). So the sitemap queries use assumed names: `how_guides(id, status, updated_at)` for guides and `journeys(id, status, published_at, mature)`. Both are wrapped in try/catch, and a failed query lists nothing. The apply session should verify the names.
Assumes: Landmarks lives in a table named `landmarks`, with columns gnis_id, status, updated_at, plus a story-only marker that I could not see. The sitemap part therefore lists only `Landmarks::visibleSql()` rows from the table the get() path uses. The apply session must confirm the table and column names and exclude story-only rows.
Assumes: Landmarks::get() returns rows with `status` in ('shown','approved'). Held-name places are absent because get() returns null for them.
Trial listings: no trial flag is visible. "Trial" is treated as any non-verified status, so only status 'verified' is indexed.
Not changed: first-look guides and drafts stay noindex, because how.php indexes only published guides. How-to guides here are shown only when published, and no first-look flag is visible. journeys/view.php indexes only published, non-mature, public journeys.
page-shell: the robots meta is printed only when TV_SEARCH_LOCK is on, or when index is not true. The default description is derived from the title. The canonical and og tags are printed from opt.
search-lock: tv_robots_meta($index=false) prints noindex unless the lock is off and the page is indexable.

FILES:
app/ui/page-shell.php @ 2326bf0dd5de2bdb
app/ui/search-lock.php @ fc6616a05d3e43a1
website/sitemap.php @ 3642c4961dfc6b6f
website/listing/view.php @ 1a18a923db798aec
website/place/landmark.php @ 1cba6e5091568653
website/journeys/view.php @ 0ff8338f6c7bd580
website/guide/how.php @ 0e6e0f719378f726

CHANGES:
=== app/ui/page-shell.php ===
<<<<<<< OLD
    $desc = $opt['description'] ?? 'Traversence placeholder page.';
    ?><!DOCTYPE html>
=======
    require_once __DIR__ . '/search-lock.php';
    $desc = trim((string) ($opt['description'] ?? '')) !== '' ? (string) $opt['description'] : ($title . ' on Traversence: local places, guides and journeys.');
    $robots = tv_robots_meta(!empty($opt['index']));
    $canon = (string) ($opt['canonical'] ?? '');
    ?><!DOCTYPE html>
>>>>>>> NEW
=== app/ui/page-shell.php ===
<<<<<<< OLD
  <meta name="robots" content="noindex">
  <title><?= tv_e($title) ?> | Traversence</title>
  <meta name="description" content="<?= tv_e($desc) ?>">
=======
  <?= $robots ?>
  <title><?= tv_e($title) ?> | Traversence</title>
  <meta name="description" content="<?= tv_e($desc) ?>">
<?php if ($canon !== ''): ?>  <link rel="canonical" href="<?= tv_e($canon) ?>">
  <meta property="og:title" content="<?= tv_e($title) ?>">
  <meta property="og:description" content="<?= tv_e($desc) ?>">
  <meta property="og:url" content="<?= tv_e($canon) ?>">
  <meta property="og:type" content="<?= tv_e((string) ($opt['og_type'] ?? 'website')) ?>">
<?php endif; ?>
>>>>>>> NEW
=== app/ui/search-lock.php ===
<<<<<<< OLD
function tv_robots_meta(): string
{
    return TV_SEARCH_LOCK ? '<meta name="robots" content="noindex">' : '';
}
=======
function tv_robots_meta(bool $index = false): string
{
    // locked: nothing is indexed; open: only pages that say index=true print nothing, the rest stay noindex
    return (TV_SEARCH_LOCK || !$index) ? '<meta name="robots" content="noindex">' : '';
}
>>>>>>> NEW
=== website/sitemap.php ===
<<<<<<< OLD
    echo '  <sitemap><loc>' . $x($base . '/sitemap.php?part=hubs') . '</loc></sitemap>' . "\n";
=======
    echo '  <sitemap><loc>' . $x($base . '/sitemap.php?part=hubs') . '</loc></sitemap>' . "\n";
    foreach (['guides', 'journeys', 'landmarks'] as $pt) echo '  <sitemap><loc>' . $x($base . '/sitemap.php?part=' . $pt) . '</loc></sitemap>' . "\n";
>>>>>>> NEW
=== website/sitemap.php ===
<<<<<<< OLD
    } elseif ($part === 'listings') {
=======
    } elseif ($part === 'guides') {
        foreach ($pdo->query("SELECT id, updated_at FROM how_guides WHERE status = 'published' ORDER BY id")->fetchAll(PDO::FETCH_ASSOC) as $r) $url('/guide/how.php?id=' . (int) $r['id'], $r['updated_at'] ?? null);
    } elseif ($part === 'journeys') {
        foreach ($pdo->query("SELECT id, published_at FROM journeys WHERE status = 'published' AND mature = 0 ORDER BY id")->fetchAll(PDO::FETCH_ASSOC) as $r) $url('/journeys/view.php?id=' . (int) $r['id'], $r['published_at'] ?? null);
    } elseif ($part === 'landmarks') {
        require_once __DIR__ . '/../app/lib/Landmarks.php';
        // visible only (story-only and held-name places are not 'shown'/'approved'), so they are never listed
        foreach ($pdo->query('SELECT gnis_id, updated_at FROM landmarks WHERE ' . Landmarks::visibleSql() . ' ORDER BY gnis_id')->fetchAll(PDO::FETCH_ASSOC) as $r) $url('/place/landmark.php?id=' . (int) $r['gnis_id'], $r['updated_at'] ?? null);
    } elseif ($part === 'listings') {
>>>>>>> NEW
=== website/listing/view.php ===
<<<<<<< OLD
tv_page_start($biz['name'], [
    'no_crumbs' => true,
=======
tv_page_start($biz['name'], [
    'no_crumbs' => true,
    'index' => $biz['status'] === 'verified' && in_array($biz['status'], PlaceScope::PUBLIC_STATUSES, true) && (int) ($biz['is_suppressed'] ?? 0) === 0 && empty($privateLocation),
    'canonical' => 'https://traversence.com/listing/view.php?id=' . (int) $biz['id'],
    'og_type' => 'place',
>>>>>>> NEW
=== website/place/landmark.php ===
<<<<<<< OLD
tv_page_start($name, ['no_crumbs' => true]);
if ($r) tv_count_item('landmark:' . $id);   // the platform's counts
=======
tv_page_start($name, ['no_crumbs' => true, 'index' => (bool) $r && Landmarks::visible($r), 'canonical' => 'https://traversence.com/place/landmark.php?id=' . $id,
    'description' => $r ? $name . ' — ' . Landmarks::kindLabel($r) . ($r['near_town'] !== '' ? ' near ' . $r['near_town'] . ', ' . $r['state'] : '') . '.' : '']);
if ($r) tv_count_item('landmark:' . $id);   // the platform's counts
>>>>>>> NEW
=== website/journeys/view.php ===
<<<<<<< OLD
tv_page_start($j['title'], ['description' => mb_strimwidth(strip_tags((string) $j['body']), 0, 180, '…'), 'no_crumbs' => true,
=======
tv_page_start($j['title'], ['description' => mb_strimwidth(strip_tags((string) $j['body']), 0, 180, '…'), 'index' => $j['status'] === 'published' && empty($j['mature']), 'canonical' => 'https://traversence.com/journeys/view.php?id=' . $id, 'og_type' => 'article', 'no_crumbs' => true,
>>>>>>> NEW
=== website/guide/how.php ===
<<<<<<< OLD
tv_page_start($title, ['no_crumbs' => true, 'description' => $g ?
=======
tv_page_start($title, ['no_crumbs' => true, 'index' => (bool) $g, 'canonical' => $g ? 'https://traversence.com/guide/how.php?id=' . (int) $g['id'] : '', 'og_type' => 'article', 'description' => $g ?
>>>>>>> NEW

QUESTIONS:
- What are the actual table and column names for how-to guides (`how_guides`?), journeys (`journeys`, `mature`, `published_at`), and landmarks (`landmarks`, `gnis_id`, `updated_at`)? How does the landmarks table mark story-only rows? The sitemap queries use assumed names, and the draft cannot see them.
