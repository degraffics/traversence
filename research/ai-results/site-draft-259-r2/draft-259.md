PLAN:
- The ticket's Brief already answers the earlier question: the CTO's acceptance is recorded on the ticket, citing the 0180 line changed or none, and this apply carries only accepted rules, each as a named constant. So nothing blocks the code, and no question is asked.
- Assumes: the CTO's acceptance of each rule is recorded on the ticket by the person applying this. Each rule in the code is one named constant that the CTO's tier can remove or relax. 0180's wording stays the CTO's decision note and is not edited here.
- tools/batch/batch.py::build adds the sized output budgets, the code-writing refusal, the Haiku warning and the one-pass guard:
  - Output budgets: a job whose max_tokens exceeds BUDGET[kind] is refused. A job without "kind" uses the "analysis" budget.
  - Code-writing kinds: a job whose kind is in CODE_KINDS is refused (analysis, not code).
  - Haiku first: a job whose model is not claude-haiku-5-5 and has no haiku_reason prints a warning to stderr. It is not a refusal.
  - One pass: a ticket+job id already in the .map.json beside the jobs file is refused. This is a same-file guard only, said in the docstring.
- tools/batch/batch.py::submit_moves states the 48h apply-or-discard deadline in the start record.
- tools/batch/batch.py::fetch_moves flags results that ended over 48h ago as discard in the result record. An unparseable ended time is not flagged.
- Just in time is not enforceable in code: it is noted in the docstring.
- Limits stay named constants (BUDGET, CODE_KINDS, DEADLINE_H) until Thresholds can be read from Python. The comment on each constant says so.
- The `ended` value is the API's ended_at, an ISO time, or the "%Y-%m-%dT%H:%MZ" fallback already in main. Both parse through a small helper, and a failed parse means no flag.
- Tests under tools/ are written by the applying session, not here.
FILES:
tools/batch/batch.py @ 8408b20834d2230d
CHANGES:
=== tools/batch/batch.py ===
<<<<<<< OLD
a warning gives the exact queue.py command to run by hand, and the exit code is non-zero. --no-record: tests only.
"""
=======
a warning gives the exact queue.py command to run by hand, and the exit code is non-zero. --no-record: tests only.

Batch rules (the six batch specifics proposed in decisions/0181, taken as the CTO's tier accepts them; each is a named constant below):
  just in time: not enforceable in code (it is about when a job is worth sending); the person submitting judges it.
  analysis not code: a job whose "kind" is in CODE_KINDS is refused.
  Haiku first: a job on any other model without a "haiku_reason" gets a warning, not a refusal.
  one pass: a ticket+job id already in the .map.json beside the jobs file is refused (a same-file guard only: it
    does not see maps in other files or batches sent from elsewhere).
  sized output budgets: a job whose max_tokens is over BUDGET for its "kind" (default "analysis") is refused.
  applied or discarded within DEADLINE_H hours: the start record states it, and fetch flags older results as discard.
"""
>>>>>>> NEW
<<<<<<< OLD
SNIPPET = 600
DEFER = None
=======
SNIPPET = 600
# Batch rules: named constants until Thresholds can be read from Python (decisions/0163, 0171); the CTO's tier owns the values.
BUDGET = {"analysis": 4000, "summary": 2000, "classify": 500}   # max_tokens allowed per job kind (sized output budgets)
CODE_KINDS = ("code", "patch", "refactor")                       # kinds that write code: refused (analysis not code)
HAIKU = "claude-haiku-5-5"                                       # the model tried first
DEADLINE_H = 48                                                  # hours to apply or discard a batch result
DEFER = None
>>>>>>> NEW
<<<<<<< OLD
    reqs, est, jobs = [], 0.0, []
    for n, line in enumerate(pathlib.Path(path).read_text().splitlines(), 1):
=======
    reqs, est, jobs = [], 0.0, []
    seen = set()   # one pass: (ticket, job id) already sent from this same jobs file
    try:
        for pj in json.loads(pathlib.Path(path).with_suffix(".map.json").read_text())["jobs"]:
            seen.add((pj["ticket"], pj["id"]))
    except (OSError, ValueError, KeyError, TypeError):
        pass
    for n, line in enumerate(pathlib.Path(path).read_text().splitlines(), 1):
>>>>>>> NEW
<<<<<<< OLD
        if model not in PRICE:
            sys.exit(f"line {n}: unknown model {model}")
=======
        if model not in PRICE:
            sys.exit(f"line {n}: unknown model {model}")
        kind = j.get("kind", "analysis")
        if kind in CODE_KINDS:
            sys.exit(f"Refused (nothing was sent): line {n} ({j.get('id', '?')}) is a code-writing job (kind {kind}); batch is for analysis, not code.")
        cap = BUDGET.get(kind, BUDGET["analysis"])
        if int(j.get("max_tokens", 2000)) > cap:
            sys.exit(f"Refused (nothing was sent): line {n} ({j.get('id', '?')}) asks max_tokens {j.get('max_tokens')} over the {cap} budget for kind {kind}.")
        if model != HAIKU and not j.get("haiku_reason"):
            print(f"WARNING: line {n} ({j.get('id', '?')}) uses {model} with no haiku_reason; Haiku goes first.", file=sys.stderr)
        key_ = (ticket_rule.resolve(j.get("ticket"), ids_only=True)[0], j.get("id"))
        if key_ in seen:
            sys.exit(f"Refused (nothing was sent): line {n} ({j.get('id', '?')}) was already sent for ticket {key_[0]} (one pass).")
        seen.add(key_)
>>>>>>> NEW
<<<<<<< OLD
                f"Estimated cost: ${sum(j['est'] for j in js):.2f} (--max-usd {max_usd:.2f}).")
=======
                f"Estimated cost: ${sum(j['est'] for j in js):.2f} (--max-usd {max_usd:.2f}). "
                f"Apply or discard the answers within {DEADLINE_H} hours of the batch ending.")
>>>>>>> NEW
<<<<<<< OLD
def fetch_moves(batch_id, ended, per_ticket, out):
    moves = []
    for t, d in sorted(per_ticket.items()):
        lines = [f"Batch {batch_id} ended {ended}. Cost for this ticket's jobs: ${d['cost']:.4f}. BLANK: {len(d['blank'])}"
                 + (f" ({', '.join(d['blank'])})" if d['blank'] else "") + ".",
                 "Output: " + (", ".join(sorted(d['paths'])) or "none") + "."]
=======
def _stale(ended):
    """True when the ended time is more than DEADLINE_H hours ago; False when it can't be read."""
    import calendar
    s = str(ended).replace("Z", "").split(".")[0]
    for fmt in ("%Y-%m-%dT%H:%M:%S", "%Y-%m-%dT%H:%M"):
        try:
            return time.time() - calendar.timegm(time.strptime(s, fmt)) > DEADLINE_H * 3600
        except ValueError:
            continue
    return False


def fetch_moves(batch_id, ended, per_ticket, out):
    moves = []
    old = _stale(ended)
    for t, d in sorted(per_ticket.items()):
        lines = [f"Batch {batch_id} ended {ended}. Cost for this ticket's jobs: ${d['cost']:.4f}. BLANK: {len(d['blank'])}"
                 + (f" ({', '.join(d['blank'])})" if d['blank'] else "") + ".",
                 "Output: " + (", ".join(sorted(d['paths'])) or "none") + "."]
        if old:
            lines.append(f"DISCARD: ended over {DEADLINE_H} hours ago; not applied in time, so discard these answers.")
>>>>>>> NEW
