PLAN:
- In `build`, read optional `expect_tokens` (int) and `allow_cut` (bool). If expect_tokens > max_tokens and not allow_cut: `sys.exit("Refused (nothing was sent): line N (id) expects ~X output tokens but max_tokens is Y")`, raised while the file is being read, so nothing has been sent (same pattern as the ticket refusal). If allow_cut: print a WARNING to stderr and continue.
- With no expect_tokens, a heuristic warns (never refuses) when max_tokens < 1500 and the prompt asks for many parts: more than 8 list items (lines starting with a number or a dash/asterisk), or more than 3 files.
- `build` keeps its 3-tuple return `(reqs, est, jobs)`, so existing tests are unaffected. The warning count is kept in a module counter `WARNINGS`, reset at the start of `build`. `submit` prints it in the summary line.
- The module docstring documents expect_tokens and allow_cut.
- The new test file is written by the session that applies this draft, so it is not drafted here. It should cover the four cases from the ticket.
- Assumes: `ticket_rule.check` and `ticket_rule.resolve` behave as already used in `build`. The tests stub the ticket check as test_batch_ticket.py does.
- Assumes: the thresholds 1500 tokens, 8 items and 3 files are fixed constants in the tool. Rule 0163 puts site limits in Thresholds.php, but this is repo tooling outside the PHP site, and the heuristic only warns. They are named constants with a comment saying they come from the #151 evidence.

FILES:
tools/batch/batch.py @ 8408b20834d2230d

CHANGES:
=== tools/batch/batch.py ===
<<<<<<< OLD
"system": "...", "prompt": "...", "files": ["repo/path", ...]}. Files are read from the repo and attached.
=======
"system": "...", "prompt": "...", "files": ["repo/path", ...], "expect_tokens": 1200, "allow_cut": false}.
Files are read from the repo and attached. Optional "expect_tokens" is the expected answer length (from a prior
pass): over max_tokens the whole file is refused before anything is sent, unless the job sets "allow_cut": true
(then it is only warned). Without expect_tokens a short max_tokens on a many-part prompt only warns (#151: 11 of 12 cut off).
>>>>>>> NEW
<<<<<<< OLD
DEFER = None   # --defer-records: moves go to this file; the caller commits them (batch.yml, #286)
=======
DEFER = None   # --defer-records: moves go to this file; the caller commits them (batch.yml, #286)
# heuristic for long answers on short limits; values from #151's first pass (README, PR #1947), warn only
HEUR_MAX_TOKENS, HEUR_ITEMS, HEUR_FILES = 1500, 8, 3
WARNINGS = 0   # warnings raised by the last build()


def _warn(msg):
    global WARNINGS
    WARNINGS += 1
    print(f"WARNING: {msg}", file=sys.stderr)


def _items(prompt):
    import re
    return len(re.findall(r"^\s*(?:\d+[.)]|[-*])\s+\S", prompt, re.M))
>>>>>>> NEW
<<<<<<< OLD
    reqs, est, jobs = [], 0.0, []
    for n, line in enumerate(pathlib.Path(path).read_text().splitlines(), 1):
=======
    global WARNINGS
    WARNINGS = 0
    reqs, est, jobs = [], 0.0, []
    for n, line in enumerate(pathlib.Path(path).read_text().splitlines(), 1):
>>>>>>> NEW
<<<<<<< OLD
        text = j["prompt"]
        for f in j.get("files", []):
=======
        mt = int(j.get("max_tokens", 2000))
        if j.get("expect_tokens") is not None:
            ex = int(j["expect_tokens"])
            if ex > mt:
                if j.get("allow_cut"):
                    _warn(f"line {n} ({j['id']}) expects ~{ex} output tokens but max_tokens is {mt}; allow_cut is set, the answer may be cut")
                else:
                    sys.exit(f"Refused (nothing was sent): line {n} ({j['id']}) expects ~{ex} output tokens but max_tokens is {mt}")
        elif mt < HEUR_MAX_TOKENS and (_items(j["prompt"]) > HEUR_ITEMS or len(j.get("files", [])) > HEUR_FILES):
            _warn(f"line {n} ({j['id']}) asks for many parts with max_tokens {mt}; the answer may be cut off")
        text = j["prompt"]
        for f in j.get("files", []):
>>>>>>> NEW
<<<<<<< OLD
        print(f"{len(reqs)} requests, at most about ${est:.2f} (limit ${lim:.2f})")
=======
        print(f"{len(reqs)} requests, at most about ${est:.2f} (limit ${lim:.2f}), {WARNINGS} warning(s)")
>>>>>>> NEW
