PLAN:
- tv_robots_meta gains an optional `$index` flag (default false). It prints nothing only when the flag is true and TV_SEARCH_LOCK is off; otherwise noindex.
- tv_page_start reads `$opt['index']` (default noindex). An indexable page gets a derived description (no "placeholder page"), one canonical, and og:title, og:description, og:url, og:type. The page's own `head` option still comes after.
- Listing: index only when status is verified, not suppressed, not a staff or team peek of a hidden page, and not confidential. Canonical is /listing/view.php?id=.
- Landmark: index only on the Landmarks::get() branch, never on story() or the not-found page. The held-name rule is not re-implemented, because get() already hides held words.
- Journey: index only when published and not mature.
- How guide: index only when how_guides status is published, which is already enforced by the existing 404.
- Sitemap: add parts `guides` (how_guides published), `journeys` (published, not mature) and `landmarks` (via Landmarks::visibleSql), each in try/catch, and list them in the index.
- Gate 6 needs the TV_SEARCH_LOCK lift (decisions/0181 §4). That is Jason's separate release; until then every page stays noindex and the sitemap stays empty.
- Assumes: the base URL for canonical and og:url comes from `getenv('APP_URL')` with fallback `https://traversence.com`, matching sitemap.php.
- Assumes: Landmarks::visibleSql() takes an optional table alias and is used here unaliased.
- Assumes: the live `how_guides` and `journeys` tables have the columns named in the brief.
- Assumes: each page already verifies post and result pages as noindex by default, since they do not pass `index`.
- Follow-up: tests under tools/ and the live check of gate 6 run after release, by the applying session.

FILES:
app/ui/search-lock.php @ fc6616a05d3e43a1
app/ui/page-shell.php @ 2326bf0dd5de2bdb
website/sitemap.php @ 3642c4961dfc6b6f
website/listing/view.php @ 1a18a923db798aec
website/place/landmark.php @ 1cba6e5091568653
website/journeys/view.php @ 0ff8338f6c7bd580
website/guide/how.php @ 0e6e0f719378f726

CHANGES:
=== app/ui/search-lock.php ===
<<<<<<< OLD
function tv_robots_meta(): string
{
    return TV_SEARCH_LOCK ? '<meta name="robots" content="noindex">' : '';
}
=======
function tv_robots_meta(bool $index = false): string
{
    return (TV_SEARCH_LOCK || !$index) ? '<meta name="robots" content="noindex">' : '';
}
>>>>>>> NEW

=== app/ui/page-shell.php ===
<<<<<<< OLD
require_once __DIR__ . '/theme-tokens.php';   // the design tokens, one copy for every page (design/css-theme-brand.md)
=======
require_once __DIR__ . '/theme-tokens.php';   // the design tokens, one copy for every page (design/css-theme-brand.md)
require_once __DIR__ . '/search-lock.php';    // tv_robots_meta: noindex unless a page says index
>>>>>>> NEW
<<<<<<< OLD
    $desc = $opt['description'] ?? 'Traversence placeholder page.';
    ?><!DOCTYPE html>
=======
    $desc = trim((string) ($opt['description'] ?? '')) ?: ($title . ' on Traversence.');
    $tvIndex = !empty($opt['index']);
    $tvBase = rtrim((string) (getenv('APP_URL') ?: 'https://traversence.com'), '/');
    $tvCanon = $tvBase . (string) ($opt['canonical'] ?? parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH));
    ?><!DOCTYPE html>
>>>>>>> NEW
<<<<<<< OLD
  <meta name="robots" content="noindex">
  <title><?= tv_e($title) ?> | Traversence</title>
  <meta name="description" content="<?= tv_e($desc) ?>">
=======
  <?= tv_robots_meta($tvIndex) ?>

  <title><?= tv_e($title) ?> | Traversence</title>
  <meta name="description" content="<?= tv_e($desc) ?>">
<?php if ($tvIndex): ?>
  <link rel="canonical" href="<?= tv_e($tvCanon) ?>">
  <meta property="og:title" content="<?= tv_e($title) ?>">
  <meta property="og:description" content="<?= tv_e($desc) ?>">
  <meta property="og:url" content="<?= tv_e($tvCanon) ?>">
  <meta property="og:type" content="<?= tv_e((string) ($opt['og_type'] ?? 'website')) ?>">
<?php endif; ?>
>>>>>>> NEW

=== website/sitemap.php ===
<<<<<<< OLD
    echo '  <sitemap><loc>' . $x($base . '/sitemap.php?part=hubs') . '</loc></sitemap>' . "\n";
=======
    echo '  <sitemap><loc>' . $x($base . '/sitemap.php?part=hubs') . '</loc></sitemap>' . "\n";
    foreach (['guides', 'journeys', 'landmarks'] as $pp) echo '  <sitemap><loc>' . $x($base . '/sitemap.php?part=' . $pp) . '</loc></sitemap>' . "\n";
>>>>>>> NEW
<<<<<<< OLD
    } elseif ($part === 'listings') {
=======
    } elseif ($part === 'guides') {
        try { foreach ($pdo->query("SELECT id, updated_at FROM how_guides WHERE status = 'published'")->fetchAll(PDO::FETCH_ASSOC) as $r) $url('/guide/how.php?id=' . (int) $r['id'], $r['updated_at']); } catch (Throwable $e) { error_log('sitemap guides: ' . $e->getMessage()); }
    } elseif ($part === 'journeys') {
        try { foreach ($pdo->query("SELECT id, updated_at FROM journeys WHERE status = 'published' AND mature = 0")->fetchAll(PDO::FETCH_ASSOC) as $r) $url('/journeys/view.php?id=' . (int) $r['id'], $r['updated_at']); } catch (Throwable $e) { error_log('sitemap journeys: ' . $e->getMessage()); }
    } elseif ($part === 'landmarks') {
        try {
            require_once __DIR__ . '/../app/lib/Landmarks.php';
            foreach ($pdo->query('SELECT gnis_id, updated_at FROM landmarks WHERE ' . Landmarks::visibleSql())->fetchAll(PDO::FETCH_ASSOC) as $r) $url('/place/landmark.php?id=' . (int) $r['gnis_id'], $r['updated_at']);
        } catch (Throwable $e) { error_log('sitemap landmarks: ' . $e->getMessage()); }
    } elseif ($part === 'listings') {
>>>>>>> NEW

=== website/listing/view.php ===
<<<<<<< OLD
tv_page_start($biz['name'], [
    'no_crumbs' => true,
=======
$tvIdx = $biz['status'] === 'verified' && (int) ($biz['is_suppressed'] ?? 0) === 0 && empty($privateLocation);
tv_page_start($biz['name'], [
    'no_crumbs' => true,
    'index' => $tvIdx,
    'canonical' => '/listing/view.php?id=' . (int) $biz['id'],
    'og_type' => 'place',
>>>>>>> NEW

=== website/place/landmark.php ===
<<<<<<< OLD
tv_page_start($name, ['no_crumbs' => true]);
if ($r) tv_count_item('landmark:' . $id);   // the platform's counts
=======
tv_page_start($name, ['no_crumbs' => true, 'index' => (bool) $r, 'canonical' => '/place/landmark.php?id=' . $id,
    'description' => $r ? trim(mb_strimwidth((string) Landmarks::about($pdo, $r), 0, 180, '…')) : '']);
if ($r) tv_count_item('landmark:' . $id);   // the platform's counts
>>>>>>> NEW

=== website/journeys/view.php ===
<<<<<<< OLD
tv_page_start($j['title'], ['description' => mb_strimwidth(strip_tags((string) $j['body']), 0, 180, '…'), 'no_crumbs' => true,
=======
tv_page_start($j['title'], ['index' => $j['status'] === 'published' && empty($j['mature']), 'canonical' => '/journeys/view.php?id=' . $id, 'og_type' => 'article',
    'description' => mb_strimwidth(strip_tags((string) $j['body']), 0, 180, '…'), 'no_crumbs' => true,
>>>>>>> NEW

=== website/guide/how.php ===
<<<<<<< OLD
tv_page_start($title, ['no_crumbs' => true, 'description' => $g ? 'A how-to guide, with each step\'s official source.' : '']);
=======
tv_page_start($title, ['no_crumbs' => true, 'index' => (bool) $g, 'canonical' => $g ? '/guide/how.php?id=' . (int) $g['id'] : null, 'og_type' => 'article',
    'description' => $g ? 'A how-to guide, with each step\'s official source.' : '']);
>>>>>>> NEW
