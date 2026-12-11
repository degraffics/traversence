PLAN:
- Drop the PageCache require and the PageCache::remember wrapper in website/api/tag-card.php; call ContentTags::card($pdo, $ref) directly on every request, so the visibility check (Landmarks::visible, is_suppressed, hidden) runs each time.
- Send 'Cache-Control: private, no-store' instead of 'public, max-age=600', so no shared cache (CDN or proxy) and no browser keeps a card.
- The header is set before any output on the success path. Response::json and Response::error only set the status code and echo JSON, so they do not touch the header. The 404 path now also sends no-store, so a hidden thing's 404 is not cached either.
- Update the header comment ("Cached an hour" no longer true); keep the 404 for a null card.
- Assumes: ContentTags::card returns ?array (null when hidden/held/gone), as in the reference. Response::error and Response::json are `never`-returning (they exit), as in the reference.
- Assumes: Guides::place returns ?array and is only reached by ContentTags::card for the hub/geo_hub/cluster/town/sub branch; this fix does not change it. Its hidden-state handling is the follow-up audit named in the ticket and is out of scope.
- Stale 'tagcard:*' page_cache rows are no longer read, and they expire by themselves.
- Tests (tools/) and faq.md are for the apply session.
FILES:
website/api/tag-card.php @ 5ac3f80cc04ba1ae
CHANGES:
=== website/api/tag-card.php ===
<<<<<<< OLD
// unknown thing. Cached an hour.
=======
// unknown thing. Never cached: each request re-checks visibility, and no shared cache stores a card.
>>>>>>> NEW
<<<<<<< OLD
require_once __DIR__ . '/../../app/lib/PageCache.php';

=======

>>>>>>> NEW
<<<<<<< OLD
    $c = PageCache::remember($pdo, 'tagcard:' . $ref, 3600, fn () => ContentTags::card($pdo, $ref) ?? ['none' => 1]);
    if (!is_array($c) || !empty($c['none'])) Response::error('Unknown.', 404, 'not_found');
    header('Cache-Control: public, max-age=600');
=======
    header('Cache-Control: private, no-store');
    $c = ContentTags::card($pdo, $ref);
    if (!is_array($c)) Response::error('Unknown.', 404, 'not_found');
>>>>>>> NEW
