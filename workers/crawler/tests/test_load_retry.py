"""A load batch the site answers 502/503/504 waits and is sent again with the same number (W1 run #2148).
Run: python3 tests/test_load_retry.py"""
import os, sys
os.environ.setdefault("TRAVERSENCE_URL", "http://127.0.0.1:1")
os.environ.setdefault("CRAWLER_API_TOKEN", "t")
sys.path.insert(0, os.path.join(os.path.dirname(__file__), ".."))
import crawler  # noqa: E402

fails = 0
def check(name, ok, got=None):
    global fails
    print(("  ok  " if ok else "FAIL  ") + name + ("" if ok or got is None else f" — {got!r}"))
    fails += 0 if ok else 1

calls, sleeps = [], []
crawler.log = lambda *a, **k: None
crawler.time.sleep = sleeps.append
def fake(answers):
    def site_call(path, payload=None, timeout=60):
        calls.append(dict(payload)); a = answers.pop(0)
        if isinstance(a, BaseException): raise a
        return a
    return site_call

p = {"dataset": "foursquare", "release": "r", "key": "k", "batch": 7, "rows": [{}]}
crawler.site_call = fake([RuntimeError("site /api/crawl/loads.php said 503: b'x'"), {"ok": True}])
res = crawler.load_batch(p)
check("one 503: paused, sent again, answer returned", res == {"ok": True} and len(calls) == 2 and sleeps == [30], (calls, sleeps))
check("…same batch number and rows", calls[0] == calls[1] == p)

calls.clear(); sleeps.clear()
crawler.site_call = fake([RuntimeError("site x said 503: b''")] * 4)
try: crawler.load_batch(p); raised = None
except RuntimeError as e: raised = e
check("503 every time: three pauses, then the error", raised is not None and len(calls) == 4 and sleeps == [30, 90, 180], (len(calls), sleeps))

calls.clear(); sleeps.clear()
crawler.site_call = fake([RuntimeError("site x said 406: b''")])
try: crawler.load_batch(p); raised = None
except RuntimeError as e: raised = e
check("a 406 isn't retried", raised is not None and len(calls) == 1 and not sleeps)

calls.clear(); sleeps.clear()
import inspect
check("the done marker goes through load_batch too", 'load_batch({"dataset": dataset, "release": release, "key": t["key"], "done": True})' in inspect.getsource(crawler.open_load))

# the live evidence (verify of #10): the site records worker_v (12 characters, crawl_runs) and shows it on its crawler
# check ("Its last run (worker …)"), so a run reporting 2.17.1 is a deploy that holds this retry; the start names the commit
check("worker version marks the retry build and fits crawl_runs.worker_v", crawler.WORKER_V == "2.17.1" and len(crawler.WORKER_V) <= 12, crawler.WORKER_V)
src = inspect.getsource(crawler.run_service)
check("each run's start sends its version and Railway's commit", '"worker_v": WORKER_V' in src and '"commit": WORKER_COMMIT' in src)
check("the commit comes from Railway's RAILWAY_GIT_COMMIT_SHA", 'RAILWAY_GIT_COMMIT_SHA' in inspect.getsource(crawler))

print(f"\n{'all passed' if not fails else str(fails) + ' failed'}")
sys.exit(1 if fails else 0)
