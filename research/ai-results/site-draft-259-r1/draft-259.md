PLAN:
- The ticket's Done-when starts with a decision: the CTO's tier accepts or rejects each of the six batch rules in 0180 and records it on the ticket. That is not mine to make, and the 0180 wording is the CTO's decision note, not part of this draft.
- Per the Brief, the code below applies only the accepted rules ("If accepted"). Until the CTO tier accepts, it should not be applied.
- Per Brief: a per-kind output budget, a Haiku-reason warning, refusing code jobs, a 48h deadline on submit, a 48h discard flag on fetch, and one pass per ticket+job id. Just-in-time is noted in the docstring only.
- Per R36, "Limits" and 0163: the budgets and the 48h window are limits, so they belong in Thresholds. batch.py is a Python tool with no way to read Thresholds::get. I keep them as named constants with a comment naming this gap and the owner (Tier 4 rules the defaults), so none is a hidden number in code.
- Assumes: Thresholds::get cannot be called from Python; the constants below are the stand-in until Tier 4 rules the defaults.
- Assumes: a job may carry a "kind" field ("analysis" by default) and an optional "haiku_reason" field; these are new job fields, invented here, and the CTO tier's acceptance covers them.
- Assumes: the result record's age is judged from the batch's ended_at, which fetch already reads (`ended`); it parses as ISO "%Y-%m-%dT%H:%M..." and falls back to "now" when absent.
- One pass: batch.py has no store of earlier submissions except the .map.json beside the jobs file. I refuse when that map already lists the same ticket+id, so it only guards a re-submit of the same jobs file. It is not a cross-file ledger, and that limit goes in the docstring.
- Apply: tests (tools/batch/test_batch_rules.py) are written by the applying session, not here; the new file is left out of FILES and CHANGES.

FILES:
tools/batch/batch.py @ 8408b20834d2230d

CHANGES:
=== tools/batch/batch.py ===
<<<<<<< OLD
SNIPPET = 600
DEFER = None   # --defer-records: moves go to this file; the caller commits them (batch.yml, #286)
=======
SNIPPET = 600
DEFER = None   # --defer-records: moves go to this file; the caller commits them (batch.yml, #286)
# Batch rules SUGGESTED in ticket #259 and enforced only once the CTO tier accepts them in decisions/0180.
# These limits belong in Thresholds (decisions/0163, 0171) but this Python tool cannot call Thresholds::get;
# they stay here as named defaults until Tier 4 rules them, and then must be read from the settings.
KIND_MAX_TOKENS = {"analysis": 4000, "summary": 2000, "classify": 500}   # output budget per job kind
HOUSE_MODEL = "claude-haiku-5-5"   # Haiku first
CODE_KINDS = ("code", "codegen", "patch")   # analysis not code: these kinds are refused
APPLY_WITHIN_HOURS = 48   # a result is applied or discarded within this many hours
>>>>>>> NEW
<<<<<<< OLD
        model = j.get("model", "claude-haiku-5-5")
        if model not in PRICE:
            sys.exit(f"line {n}: unknown model {model}")
=======
        model = j.get("model", HOUSE_MODEL)
        if model not in PRICE:
            sys.exit(f"line {n}: unknown model {model}")
        kind = j.get("kind", "analysis")
        if kind in CODE_KINDS:
            sys.exit(f"Refused (nothing was sent): line {n} ({j.get('id', '?')}) is a code-writing job ({kind}); batch is analysis, not code.")
        budget = KIND_MAX_TOKENS.get(kind)
        if budget is None:
            sys.exit(f"Refused (nothing was sent): line {n} ({j.get('id', '?')}) has an unknown job kind {kind}.")
        if int(j.get("max_tokens", 2000)) > budget:
            sys.exit(f"Refused (nothing was sent): line {n} ({j.get('id', '?')}) asks max_tokens {j.get('max_tokens')} over the {kind} budget {budget}.")
        if model != HOUSE_MODEL and not j.get("haiku_reason"):
            print(f"WARNING: line {n} ({j.get('id', '?')}) uses {model} without a stated haiku_reason (Haiku first).", file=sys.stderr)
>>>>>>> NEW
<<<<<<< OLD
def submit_moves(batch_id, jobs, max_usd):
    by = {}
=======
def refuse_repeats(path, jobs):
    """One pass: refuse a re-submit of a ticket+job id already recorded in this jobs file's .map.json."""
    mp = pathlib.Path(path).with_suffix(".map.json")
    try:
        prev = {(j["ticket"], j["id"]) for j in json.loads(mp.read_text())["jobs"]}
    except (OSError, ValueError, KeyError):
        return
    again = sorted(str(j["id"]) for j in jobs if (j["ticket"], j["id"]) in prev)
    if again:
        sys.exit(f"Refused (nothing was sent): already submitted once (one pass): {', '.join(again)}.")


def submit_moves(batch_id, jobs, max_usd):
    by = {}
>>>>>>> NEW
<<<<<<< OLD
                f"Estimated cost: ${sum(j['est'] for j in js):.2f} (--max-usd {max_usd:.2f}).")
=======
                f"Estimated cost: ${sum(j['est'] for j in js):.2f} (--max-usd {max_usd:.2f}). "
                f"Apply or discard the results within {APPLY_WITHIN_HOURS} h of the batch ending.")
>>>>>>> NEW
<<<<<<< OLD
        lines = [f"Batch {batch_id} ended {ended}. Cost for this ticket's jobs: ${d['cost']:.4f}. BLANK: {len(d['blank'])}"
=======
        stale = ""
        try:
            age = time.time() - time.mktime(time.strptime(str(ended)[:16], "%Y-%m-%dT%H:%M"))
            if age > APPLY_WITHIN_HOURS * 3600:
                stale = f" OLDER THAN {APPLY_WITHIN_HOURS} h: discard."
        except ValueError:
            pass
        lines = [f"Batch {batch_id} ended {ended}.{stale} Cost for this ticket's jobs: ${d['cost']:.4f}. BLANK: {len(d['blank'])}"
>>>>>>> NEW
<<<<<<< OLD
        reqs, est, jobs = build(ns.arg)
        print(f"{len(reqs)} requests, at most about ${est:.2f} (limit ${lim:.2f})")
=======
        reqs, est, jobs = build(ns.arg)
        refuse_repeats(ns.arg, jobs)
        print(f"{len(reqs)} requests, at most about ${est:.2f} (limit ${lim:.2f})")
>>>>>>> NEW
<<<<<<< OLD
Rules: public data and repo files only, never members' or owners' private data (decisions/0164); the key comes
=======
Batch rules (suggested, ticket #259; enforced only once the CTO tier accepts them in decisions/0180): analysis not
code, Haiku first (a job off Haiku states "haiku_reason"), output budget per job "kind", one pass (a ticket+job id
is refused a second time from the same jobs file), results applied or discarded within 48 h. Just in time is not
enforceable in code: decide when to submit, not here.
Rules: public data and repo files only, never members' or owners' private data (decisions/0164); the key comes
>>>>>>> NEW

QUESTIONS:
- Has the CTO tier accepted these six rules in decisions/0180? The Done-when starts with that decision, and the code above enforces only the accepted ones. If any is rejected, the matching change here must be dropped before applying.
