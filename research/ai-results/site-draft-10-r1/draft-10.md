PLAN:
- Change `load_batch` in `workers/crawler/crawler.py` so a 503 from `/api/crawl/loads.php` is retried after a pause, up to a small fixed number of times, never raised as a whole-task failure from one 503.
- The resend is the same payload with the same batch number, so it is harmless (loads-reply answers a taken batch with what it did).
- The existing timeout/connection retry stays; it now shares the same loop.
- Pause lengths are a tuple of waits, as `GEOFABRIK_WAITS` already is in this file. A 503 means the site's host is busy, and a short wait is the standard recovery.
- A 503 that persists after the last wait is raised as before, so a truly down site still fails the task visibly.
- Test file: `tools/` tests are written by the session that applies this draft, so none is given here. The scope names `workers/crawler/tests/test_load_retry.py`, but I have not seen the repository's test conventions for that folder and can't write a correct one blind. The applying session writes it (e.g. a fake `site_call` that answers 503 once, then succeeds).
- Assumes: `site_call` raises `RuntimeError("site <path> said 503: …")` for an HTTP error, as the existing code builds it, and does not return for a 503.
- Assumes: the 503 text is matched on `" said 503: "`, the same way `geofabrik_send` matches 502/503/504.
- Assumes: `time.sleep` is module-level `time.sleep`, so a test can patch it.
- The limit is a tuple constant beside `LOAD_BATCH`, matching how `GEOFABRIK_WAITS` is held in this file; no Thresholds key is added, as this is worker code, not site PHP.

FILES:
workers/crawler/crawler.py @ 84b9d96ee1adc5f4

CHANGES:
=== workers/crawler/crawler.py ===
<<<<<<< OLD
LOAD_RETRY_READ = 240


def load_batch(payload):
    """One batch of a town's records: its number makes a resend safe (the site answers a taken batch with what it did)."""
    try:
        return site_call("/api/crawl/loads.php", payload, timeout=LOAD_READ)
    except (TimeoutError, urllib.error.URLError, ConnectionError) as e:
        if isinstance(e, urllib.error.HTTPError):
            raise
        log(f"open load: batch {payload.get('batch')} of {payload.get('key')} got no answer ({type(e).__name__}); sent once more")
        return site_call("/api/crawl/loads.php", payload, timeout=LOAD_RETRY_READ)
=======
LOAD_RETRY_READ = 240
LOAD_503_WAITS = (30, 90, 180)   # seconds paused before each resend of a batch the server answered 503 (W1 run #2148)


def load_batch(payload):
    """One batch of a town's records: its number makes a resend safe (the site answers a taken batch with what it did).
    A 503 (the host is busy) is retried after a pause, never failing the whole task; a timeout is sent once more."""
    timed_out = False
    for i, wait in enumerate((0,) + LOAD_503_WAITS):
        if wait:
            log(f"open load: batch {payload.get('batch')} of {payload.get('key')} was answered 503; sending it again in {wait} s ({i} of {len(LOAD_503_WAITS)})")
            time.sleep(wait)
        try:
            return site_call("/api/crawl/loads.php", payload, timeout=LOAD_RETRY_READ if timed_out else LOAD_READ)
        except RuntimeError as e:
            if " said 503: " not in str(e) or i == len(LOAD_503_WAITS):
                raise
        except (TimeoutError, urllib.error.URLError, ConnectionError) as e:
            if isinstance(e, urllib.error.HTTPError) or timed_out:
                raise
            timed_out = True
            log(f"open load: batch {payload.get('batch')} of {payload.get('key')} got no answer ({type(e).__name__}); sent once more")
    raise RuntimeError("unreachable")
>>>>>>> NEW

QUESTIONS:
- none blocking
