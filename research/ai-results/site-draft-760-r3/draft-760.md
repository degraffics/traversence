PLAN:
- The only site change is one header on the 503 not_configured answer, so the crawler's load_batch can wait by it. The body stays unchanged.
- Response::error() takes no headers and only calls json(), so the header is set with header() just before the call. Response::error() then writes the same body and status.
- The wait is 30 seconds. It is a fixed fact the ticket names for the worker's first retry (3 tries: 30, 90, 180 s), and it is not a Traversence limit. The worker's own schedule stays in workers/crawler/crawler.py, which this draft does not touch.
- The worker change (load_batch retries on " said 50[234]: " and the 4th failure raises, WORKER_V 2.17.1) is outside this file's scope, as are the workers/crawler/tests/test_load_batches.py cases. The apply session edits both with this ticket. This site change can ship first, and the worker's fixed waits work without it.
- Assumes: Response::error (app/lib/Response.php) sends its JSON and exits, and calls header() nowhere itself, so a header set before the call is kept (as given in the reference).
- Assumes: OpenLoads::ready (app/lib/crawler/OpenLoads.php) returns false only when the open_loads table is missing, so 503 here is the real not-ready state (as given in the reference).

FILES:
website/api/crawl/loads.php @ e1fcbae36db55fad

CHANGES:
=== website/api/crawl/loads.php ===
<<<<<<< OLD
if (!OpenLoads::ready($pdo)) Response::error('The open loads\' database update hasn\'t run yet.', 503, 'not_configured');
=======
if (!OpenLoads::ready($pdo)) {
    header('Retry-After: 30');   // seconds: the worker's first wait before it resends the same batch (decisions/0164, a resent batch changes nothing)
    Response::error('The open loads\' database update hasn\'t run yet.', 503, 'not_configured');
}
>>>>>>> NEW
