tools/batch/test_batch_blank.py

```python
"""batch.py fetch: an answer with no text is said as BLANK, never saved as a 0-byte answer (jobs 18/18b/18c, 2026-11-28).
Run: python3 tools/batch/test_batch_blank.py"""
import json, os, sys, tempfile, pathlib
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import batch as B
res = [{"custom_id": "full", "result": {"type": "succeeded", "message": {"model": "claude-opus-5-5", "stop_reason": "end_turn", "usage": {"input_tokens": 10, "output_tokens": 5}, "content": [{"type": "text", "text": "an answer"}]}}},
       {"custom_id": "starved", "result": {"type": "succeeded", "message": {"model": "claude-opus-5-5", "stop_reason": "max_tokens", "usage": {"input_tokens": 10, "output_tokens": 16000}, "content": [{"type": "thinking", "thinking": "..."}]}}}]
B.call = lambda m, url, body=None: json.dumps({"processing_status": "ended", "results_url": "u"}) if url != "u" else "\n".join(json.dumps(r) for r in res)
out = pathlib.Path(tempfile.mkdtemp())
B.main(["fetch", "msgbatch_x", "--out", str(out), "--no-record"])
c = json.load(open(out / "cost.json"))
ok = [(out / "full.md").read_text() == "an answer", not (out / "starved.md").exists(), (out / "starved.BLANK.json").exists(),
      c["blank"] == ["starved"], json.load(open(out / "starved.BLANK.json"))["stop_reason"] == "max_tokens",
      any(a["id"] == "full" and a["stop_reason"] == "end_turn" for a in c["answers"])]
print(f"{sum(ok)} of {len(ok)} checks pass"); sys.exit(0 if all(ok) else 1)
```