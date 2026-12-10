PLAN:
- The ticket's site-file part is one change: the 503 answer at line 17 of loads.php (OpenLoads::ready false, 'not_configured') gets a Retry-After header before it is sent. The body and the status stay as they are.
- Response::error takes ($message, $statusCode, $code, $extra) and never returns, so the header has to be sent first. A plain header() call before it sets it, and Response::json is not told about it.
- The retry value is a protocol detail, not a tunable limit. A Retry-After header is a delay in seconds (RFC 9110 §10.2.3, https://www.rfc-editor.org/rfc/rfc9110#section-10.2.3). The value 30 matches the first wait of the worker's back-off (30, 90, 180 s) in this ticket's brief, so the worker waits no less than the site asks. The line carries that citation in a comment, per the Limits rule.
- Assumes: Response::error (app/lib/Response.php) is as shown in the reference, with no header of its own. Assumes: Response::json sends its own headers and does not clear one set earlier with header(); I was not given its body.
- Assumes: nothing else in loads.php needs to change. The 502, 504 and 409 cases are the worker's concern, and this file does not produce them.
- Outside this ticket's site file, the apply session changes workers/crawler/crawler.py::load_batch (bump WORKER_V to 2.17.1), as the Brief describes: wait 30, 90 and 180 s on a 502/503/504 RuntimeError and resend the same payload and batch number. The tests (workers/crawler/tests/test_load_batches.py) are written there as well. This release waits on that worker change for the ticket's Done when.

FILES:
website/api/crawl/loads.php @ e1fcbae36db55fad

CHANGES:
=== website/api/crawl/loads.php ===
<<<<<<< OLD
if (!OpenLoads::ready($pdo)) Response::error('The open loads\' database update hasn\'t run yet.', 503, 'not_configured');
=======
if (!OpenLoads::ready($pdo)) {
    header('Retry-After: 30');   // seconds, RFC 9110 §10.2.3; the worker's first wait on a 503 (decisions/0164: back-off, a resent batch changes nothing)
    Response::error('The open loads\' database update hasn\'t run yet.', 503, 'not_configured');
}
>>>>>>> NEW
