PLAN:
- Remove the PageCache require and the PageCache::remember wrapper; call ContentTags::card($pdo, $ref) directly on every request, so each request re-checks visibility.
- Replace the 'Cache-Control: public, max-age=600' header with 'Cache-Control: private, no-store', and send it before any output (including the 404) so no shared cache keeps a card or a 404.
- Update the header comment ("Cached an hour" becomes "Never cached").
- Keep the 404 for a null result.
- Assumes: ContentTags::card returns null for a hidden or held thing. Its landmark branch checks Landmarks::visible, which allows only 'shown' or 'approved'. Its entity branch checks is_suppressed = 0, and its rec branch checks hidden = 0. The remaining hub/geo_hub/cluster/town/sub branch (Guides::place) was not given, so whether it checks hidden state is unknown. This is the follow-up audit named in the ticket brief.
- Assumes: Response::error and Response::json exist as already used in this file. They are unchanged.
- Not in scope: the stale 'tagcard:*' page_cache rows expire by themselves within an hour. The client memo in js/tv-tagcard.js is left as is.
- Tests (a tools/ test asserting no PageCache/max-age and no-store, plus a held landmark returning 404 twice) are written by the applying session.

FILES:
website/api/tag-card.php @ 5ac3f80cc04ba1ae

CHANGES:
=== website/api/tag-card.php ===
<<<<<<< OLD
// unknown thing. Cached an hour.
=======
// unknown thing. Never cached: each request re-checks visibility, and no shared cache keeps a card.
>>>>>>> NEW
<<<<<<< OLD
require_once __DIR__ . '/../../app/lib/PageCache.php';

=======

>>>>>>> NEW
<<<<<<< OLD
if (!preg_match('/^(entity:\d+|landmark:\d+|rec:[A-Za-z0-9_-]{1,40}|(hub|geo_hub|cluster|town|sub):\d+)$/', $ref)) Response::error('Unknown.', 404, 'not_found');
=======
header('Cache-Control: private, no-store');
if (!preg_match('/^(entity:\d+|landmark:\d+|rec:[A-Za-z0-9_-]{1,40}|(hub|geo_hub|cluster|town|sub):\d+)$/', $ref)) Response::error('Unknown.', 404, 'not_found');
>>>>>>> NEW
<<<<<<< OLD
    $c = PageCache::remember($pdo, 'tagcard:' . $ref, 3600, fn () => ContentTags::card($pdo, $ref) ?? ['none' => 1]);
    if (!is_array($c) || !empty($c['none'])) Response::error('Unknown.', 404, 'not_found');
    header('Cache-Control: public, max-age=600');
    Response::json(['ok' => true, 'card' => $c]);
=======
    $c = ContentTags::card($pdo, $ref);
    if (!is_array($c)) Response::error('Unknown.', 404, 'not_found');
    Response::json(['ok' => true, 'card' => $c]);
>>>>>>> NEW
