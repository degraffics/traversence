"""batch.py build: a job expecting more output than its max_tokens is refused; near it, warned (#264).
Run: python3 tools/batch/test_batch_maxtokens.py"""
import json, os, sys, tempfile, pathlib, io, contextlib
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import batch as B
B.ticket_rule.check = lambda *a, **k: None
B.ticket_rule.resolve = lambda t, **k: (t,)
def run(job):
    p = pathlib.Path(tempfile.mkdtemp()) / "j.jsonl"
    p.write_text(json.dumps(dict({"id": "a", "ticket": 1, "prompt": "hi"}, **job)) + "\n")
    err = io.StringIO()
    try:
        with contextlib.redirect_stderr(err):
            B.build(str(p))
        return "ok", err.getvalue()
    except SystemExit as e:
        return "refused", str(e)
ok = [run({"max_tokens": 1000, "expect_tokens": 3000})[0] == "refused",
      run({"max_tokens": 1000, "expect_words": 1000})[0] == "refused",
      run({"max_tokens": 1000, "expect_tokens": 500})[0] == "ok",
      "WARNING" in run({"max_tokens": 1000, "expect_tokens": 900})[1],
      run({"max_tokens": 1000})[0] == "ok",
      run({"max_tokens": 1000, "expect_tokens": "x"})[0] == "refused"]
print(f"{sum(ok)} of {len(ok)} checks pass"); sys.exit(0 if all(ok) else 1)
