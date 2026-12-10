PLAN:
- Site change only: the not-ready 503 in website/api/crawl/loads.php (OpenLoads::ready false, code 'not_configured') gets a Retry-After header; the body stays unchanged.
- The header is sent with header() just before Response::error(), which sends the answer. Response::error is not shown, so the code relies on it not resetting headers.
- Assumes: Response::error(string, int, string) emits the JSON body and exits, and does not clear headers already set. A header() call before it therefore survives.
- Limits rule: the pause is a limit, so it should be a Thresholds setting. The scope names only loads.php and Thresholds::GATES is not carried here, so I cannot add a key. I use a fixed protocol-level value of 30 seconds (the first worker wait, per the ticket's 30/90/180 schedule), with a comment. Moving it to a Thresholds key is a follow-up for the apply session if Tier 4 requires it.
- Worker change (outside this scope, a release this ticket waits on, applied by the apply session): workers/crawler/crawler.py::load_batch retries ' said 50[234]: ' at 30/90/180 s with the same payload and batch number, and WORKER_V becomes 2.17.1. Tests go in workers/crawler/tests/test_load_batches.py. Neither is changed here.

FILES:
website/api/crawl/loads.php @ e1fcbae36db55fad

CHANGES:
=== website/api/crawl/loads.php ===
<<<<<<< OLD
if (!OpenLoads::ready($pdo)) Response::error('The open loads\' database update hasn\'t run yet.', 503, 'not_configured');
=======
if (!OpenLoads::ready($pdo)) {
    header('Retry-After: 30');   // RFC 9110 §10.2.3: seconds to wait before resending; 30 is the worker's first wait (decisions/0164)
    Response::error('The open loads\' database update hasn\'t run yet.', 503, 'not_configured');
}
>>>>>>> NEW
