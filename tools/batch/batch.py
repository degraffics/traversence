#!/usr/bin/env python3
"""Claude Batch API runner for sessions (Jason, 2026-11-28: "Use the batch api now").

Non-urgent analysis goes here instead of the weekly session allowance: half the API price, paid from the
API credit (agents' budget, Jason #1573/#1574), never from the site's own $40 (AiClient's ai_month_usd).

  python3 tools/batch/batch.py submit jobs.jsonl --max-usd 10     # estimate, refuse over the limit, send
  python3 tools/batch/batch.py status <batch_id>
  python3 tools/batch/batch.py fetch <batch_id> --jobs jobs.jsonl --out research/ai-results/<name>/   # answers + real cost

jobs.jsonl: one JSON per line: {"id": "...", "ticket": 123, "model": "claude-haiku-5-5", "max_tokens": 2000,
"system": "...", "prompt": "...", "files": ["repo/path", ...]}. Files are read from the repo and attached.
Every job names its Work-queue ticket ("ticket": its id; tools/page-audit/ticket.py):
a job without one is refused before anything is sent (Jason, 2026-11-28: "never bypass" the Work queue).
A job that states its expected answer size ("expect_tokens", or "expect_words" at ~1.5 tokens a word) over its
max_tokens is refused before anything is sent (#264: #151's first pass hit max_tokens on 11 of 12 answers and was paid
for twice); one within 80% of it is warned about. A job that states neither is sent as before.
Rules: public data and repo files only, never members' or owners' private data (decisions/0164); the key comes
only from BATCH_API_KEY (Jason adds it in the environment's settings; never in the repo or chat).

Every submit and fetch is written to its ticket's History on the Work queue by itself (queue.py's batch path, one
commit per step; who: QUEUE_AS, else "Batch (<batch id>)"). If that write fails, the batch and the answers are kept,
a warning gives the exact queue.py command to run by hand, and the exit code is non-zero. --no-record: tests only.
"""
import json, os, sys, time, tempfile, urllib.request, urllib.error, pathlib, argparse

sys.path.insert(0, os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', 'page-audit'))
import ticket as ticket_rule  # noqa: E402

API = "https://api.anthropic.com/v1/messages/batches"   # explicit: the session's own ANTHROPIC_BASE_URL is not ours
# $ per million tokens (input, output), Batch API = half the list price (decisions/0180's envelope note)
LIST = {"claude-opus-5-5": (4.00, 20.00), "claude-sonnet-5-5": (2.00, 10.00), "claude-haiku-5-5": (0.10, 0.50)}
PRICE = {m: (i / 2, o / 2) for m, (i, o) in LIST.items()}
SNIPPET = 600
DEFER = None   # --defer-records: moves go to this file; the caller commits them (batch.yml, #286)


def key():
    # TRV_ANTHROPIC_API_KEY first: the session runtime keeps ANTHROPIC_API_KEY for itself and strips it (2026-11-28)
    k = (os.environ.get("BATCH_API_KEY") or os.environ.get("TRV_ANTHROPIC_API_KEY") or os.environ.get("ANTHROPIC_API_KEY") or "").strip()
    if not k:
        sys.exit("BATCH_API_KEY isn't set: Jason adds it in the cloud environment's settings, then a new or resumed session sees it.")
    return k


def headers():
    # #2035 (pm-run 50053521885): a key not scoped to a workspace is refused (400) without the workspace's id; BATCH_WORKSPACE_ID names it
    h = {"x-api-key": key(), "anthropic-version": "2023-06-01", "content-type": "application/json"}
    ws = (os.environ.get("BATCH_WORKSPACE_ID") or "").strip()
    if ws:
        h["anthropic-workspace-id"] = ws
    return h


def call(method, url, body=None):
    req = urllib.request.Request(url, method=method, data=json.dumps(body).encode() if body is not None else None,
                                 headers=headers())
    try:
        with urllib.request.urlopen(req, timeout=120) as r:
            return r.read().decode()
    except urllib.error.HTTPError as e:
        sys.exit(f"{e.code}: {e.read().decode()[:500]}")


def expected_tokens(j):
    """The job's stated expected answer size in tokens, or None when it states none."""
    try:
        if j.get("expect_tokens") is not None:
            return int(j["expect_tokens"])
        if j.get("expect_words") is not None:
            return int(float(j["expect_words"]) * 1.5)
    except (TypeError, ValueError):
        sys.exit(f"Refused (nothing was sent): job {j.get('id', '?')} has a non-numeric expect_tokens/expect_words")
    return None


def build(path):
    """-> (requests, estimate usd, jobs) where jobs = [{id, ticket, model, est}] in file order."""
    reqs, est, jobs = [], 0.0, []
    for n, line in enumerate(pathlib.Path(path).read_text().splitlines(), 1):
        if not line.strip():
            continue
        j = json.loads(line)
        why = ticket_rule.check(j.get("ticket"), ids_only=True)   # no job without its Work-queue ticket; checked before anything is sent
        if why:
            sys.exit(f"Refused (nothing was sent): line {n} ({j.get('id', '?')}) has {why}")
        model = j.get("model", "claude-haiku-5-5")
        if model not in PRICE:
            sys.exit(f"line {n}: unknown model {model}")
        text = j["prompt"]
        for f in j.get("files", []):
            text += f"\n\n<file path=\"{f}\">\n{pathlib.Path(f).read_text(errors='replace')}\n</file>"
        mt = int(j.get("max_tokens", 2000))
        exp = expected_tokens(j)
        if exp is not None and exp > mt:
            sys.exit(f"Refused (nothing was sent): line {n} ({j.get('id', '?')}) expects about {exp} output tokens but max_tokens is {mt}: "
                     f"it would be cut off and paid for. Raise max_tokens or ask for a shorter answer.")
        if exp is not None and exp > 0.8 * mt:
            print(f"WARNING: line {n} ({j.get('id', '?')}) expects about {exp} output tokens, close to max_tokens {mt}.", file=sys.stderr)
        params = {"model": model, "max_tokens": mt, "messages": [{"role": "user", "content": text}]}
        if j.get("system"):
            params["system"] = j["system"]
        # thinking capped so the output limit goes to the answer (wave 1, 2026-12-02: 4 blank, 10 cut off, all output spent
        # thinking). Opus 5.5 can't turn thinking off: effort is its only control (default medium); Sonnet 5.5 turns it off
        # with thinking {type: "between_tools"} at effort high or below. A job may set "effort" or "thinking" itself.
        effort = j.get("effort", "low")
        params["output_config"] = {"effort": effort}
        if "thinking" in j:
            params["thinking"] = j["thinking"]
        elif model == "claude-sonnet-5-5" and effort in ("low", "medium", "high"):
            params["thinking"] = {"type": "between_tools"}
        reqs.append({"custom_id": j["id"], "params": params})
        tin = len(text + j.get("system", "")) / 3.5   # rough tokens, on the high side
        e = tin / 1e6 * PRICE[model][0] + params["max_tokens"] / 1e6 * PRICE[model][1]
        est += e
        jobs.append({"id": j["id"], "ticket": ticket_rule.resolve(j.get("ticket"), ids_only=True)[0], "model": model, "est": e})
    return reqs, est, jobs


# ---- Work-queue records ------------------------------------------------------------------------------------------

def _queue():
    import queue as q   # tools/page-audit/queue.py (path set above); the stdlib 'queue' is shadowed on purpose
    return q


def _who(batch_id):
    return (os.environ.get("QUEUE_AS") or "").strip() or f"Batch ({batch_id})"


def _hand_cmd(moves_file):
    # move 1210: by hand through run_record.py batch, which writes each record as a support move (support move 494) and sends
    # a spend (the money line) and any move that is not a record on to queue.py batch
    return f"python3 tools/page-audit/run_record.py batch {moves_file}"


def write_records(moves, batch_id, moves_file, what):
    """All moves in ONE commit through queue.py. Returns True on success; on failure prints the warning and returns False.
    The moves are saved to moves_file first, so the hand-run command is exact."""
    if not moves:
        return True
    if DEFER:
        p = pathlib.Path(DEFER)
        prev = json.loads(p.read_text()) if p.exists() and p.read_text().strip() else []
        p.write_text(json.dumps(prev + [dict(m, session=_who(batch_id)) for m in moves], indent=1, ensure_ascii=False) + "\n")
        return True
    pathlib.Path(moves_file).parent.mkdir(parents=True, exist_ok=True)
    pathlib.Path(moves_file).write_text(json.dumps(moves, indent=1, ensure_ascii=False) + "\n")
    try:
        q = _queue()
        me = _who(batch_id)
        stamped = [dict(m, session=me) for m in moves]
        q.commit(lambda d: [q.add(d, dict(m)) for m in stamped][-1], f"Queue: {me}, {what} ({len(stamped)} moves)", False)
        return True
    except BaseException as e:   # incl. SystemExit from checkout: never lose the batch or the answers
        print(f"WARNING: the Work-queue record for {what} was NOT written ({type(e).__name__}: {e}).\n"
              f"  The batch and its answers are saved. Write the record by hand with:\n  {_hand_cmd(moves_file)}", file=sys.stderr)
        return False


def submit_moves(batch_id, jobs, max_usd):
    by = {}
    for j in jobs:
        by.setdefault(j["ticket"], []).append(j)
    moves = []
    for t, js in sorted(by.items()):
        models = sorted({j["model"] for j in js})
        body = (f"Batch {batch_id} submitted. Model(s): {', '.join(models)}. Jobs: {', '.join(str(j['id']) for j in js)}. "
                f"Estimated cost: ${sum(j['est'] for j in js):.2f} (--max-usd {max_usd:.2f}).")
        moves.append({"id": t, "record": {"kind": "start", "body": body[:8000]}})
    return moves


def fetch_moves(batch_id, ended, per_ticket, out):
    moves = []
    for t, d in sorted(per_ticket.items()):
        lines = [f"Batch {batch_id} ended {ended}. Cost for this ticket's jobs: ${d['cost']:.4f}. BLANK: {len(d['blank'])}"
                 + (f" ({', '.join(d['blank'])})" if d['blank'] else "") + ".",
                 "Output: " + (", ".join(sorted(d['paths'])) or "none") + "."]
        for jid, txt in d['texts']:
            lines.append(f"[{jid}] {txt[:SNIPPET]}")
        # every call counted on its ticket (decisions/0182 Settled 2): the site's ledger counts it, or refuses it past $50 a month
        moves.append({"id": t, "record": {"kind": "result", "body": "\n".join(lines)[:8000]},
                      "spend": {"channel": "batch", "usd": round(d["cost"], 4), "note": f"batch {batch_id}"}})
    return moves


def main(a):
    ap = argparse.ArgumentParser(usage=__doc__)
    ap.add_argument("cmd")
    ap.add_argument("arg", nargs="?")
    ap.add_argument("--max-usd", type=float, default=5.0)
    ap.add_argument("--out")
    ap.add_argument("--jobs")
    ap.add_argument("--no-record", action="store_true", help="tests only")
    ap.add_argument("--defer-records", help="write the ticket's moves to this file; the caller commits them")
    ns = ap.parse_args(a)
    global DEFER
    DEFER = ns.defer_records
    if not ns.arg:
        sys.exit(__doc__)
    failed = False
    if ns.cmd == "submit":
        lim = ns.max_usd
        reqs, est, jobs = build(ns.arg)
        print(f"{len(reqs)} requests, at most about ${est:.2f} (limit ${lim:.2f})")
        if est > lim:
            sys.exit("Refused: the estimate is over the limit. Split the jobs or raise --max-usd with a reason.")
        r = json.loads(call("POST", API, {"requests": reqs}))
        print(f"batch {r['id']}: {r['processing_status']}")
        # the job-to-ticket map beside the jobs file, so fetch can say which ticket each answer belongs to
        mp = pathlib.Path(ns.arg).with_suffix(".map.json")
        try:
            mp.write_text(json.dumps({"batch": r["id"], "jobs": jobs}, indent=1))
        except OSError as e:
            print(f"WARNING: couldn't save the job map {mp}: {e}", file=sys.stderr)
        if not ns.no_record:
            # the moves file goes in a temp dir: removed on success, kept (path printed by the warning) on failure
            tdir = tempfile.mkdtemp(prefix="batch-")
            mf = os.path.join(tdir, f"queue-moves-submit-{r['id']}.json")
            failed = not write_records(submit_moves(r["id"], jobs, lim), r["id"], mf, "submit")
            if not failed:
                if os.path.exists(mf):
                    os.remove(mf)
                os.rmdir(tdir)
    elif ns.cmd == "status":
        r = json.loads(call("GET", f"{API}/{ns.arg}"))
        print(r["processing_status"], json.dumps(r["request_counts"]))
    elif ns.cmd == "fetch":
        bid = ns.arg
        r = json.loads(call("GET", f"{API}/{bid}"))
        if r["processing_status"] != "ended":
            sys.exit(f"not ended yet: {r['processing_status']}")
        out = pathlib.Path(ns.out or f"research/ai-results/{bid}")
        out.mkdir(parents=True, exist_ok=True)
        tmap = {}
        if ns.jobs:
            mp = pathlib.Path(ns.jobs).with_suffix(".map.json")
            try:
                tmap = {j["id"]: j["ticket"] for j in json.loads(mp.read_text())["jobs"]}
            except (OSError, ValueError, KeyError):
                try:   # no map: the ticket is in the jobs file itself
                    for line in pathlib.Path(ns.jobs).read_text().splitlines():
                        if line.strip():
                            j = json.loads(line)
                            tmap[j["id"]] = ticket_rule.resolve(j.get("ticket"), ids_only=True)[0]
                except (OSError, ValueError, KeyError):
                    pass
        cost, raw = 0.0, call("GET", r["results_url"])
        answers, blank = [], []
        per = {}
        ended = r.get("ended_at") or time.strftime("%Y-%m-%dT%H:%MZ", time.gmtime())
        for line in raw.splitlines():
            j = json.loads(line)
            res = j["result"]
            cid = j["custom_id"]
            d = per.setdefault(tmap.get(cid), {"cost": 0.0, "blank": [], "paths": set(), "texts": []})
            if res["type"] != "succeeded":
                p = out / f"{cid}.error.json"
                p.write_text(json.dumps(res, indent=1))
                d["paths"].add(str(p))
                continue
            m = res["message"]
            pi, po = PRICE.get(m["model"], PRICE["claude-opus-5-5"])
            c = m["usage"]["input_tokens"] / 1e6 * pi + m["usage"]["output_tokens"] / 1e6 * po
            cost += c
            d["cost"] += c
            text = "".join(b.get("text", "") for b in m["content"])
            meta = {"stop_reason": m.get("stop_reason"), "usage": m.get("usage"), "blocks": [b.get("type") for b in m["content"]]}
            answers.append({"id": cid, "chars": len(text), **meta})
            if text.strip():
                p = out / f"{cid}.md"
                p.write_text(text)
                d["paths"].add(str(p))
                d["texts"].append((cid, text))
            else:   # never a 0-byte answer saved as if fetched (jobs 18/18b/18c, 2026-11-28: all output spent thinking)
                blank.append(cid)
                d["blank"].append(cid)
                p = out / f"{cid}.BLANK.json"
                p.write_text(json.dumps(meta, indent=1))
                d["paths"].add(str(p))
        (out / "cost.json").write_text(json.dumps({"batch": bid, "usd": round(cost, 4), "at": time.strftime("%Y-%m-%dT%H:%MZ", time.gmtime()), "answers": answers, "blank": blank}, indent=1))
        print(f"saved to {out}, cost ${cost:.4f}" + (f"; BLANK (no text, see *.BLANK.json): {', '.join(blank)}" if blank else ""))
        if not ns.no_record:
            if None in per:   # answers we can't place on a ticket: say so, record the rest
                print(f"WARNING: no ticket known for job(s) {', '.join(sorted(set(x[0] for x in per[None]['texts']) | set(per[None]['blank'])))}; "
                      f"pass --jobs <jobs.jsonl> so every answer reaches its ticket.", file=sys.stderr)
                failed = True
                per.pop(None)
            if not write_records(fetch_moves(bid, ended, per, out), bid, str(out / f"queue-moves-fetch-{bid}.json"), "fetch"):
                failed = True
    else:
        sys.exit(__doc__)
    if failed:
        sys.exit(1)   # only after everything else is saved


if __name__ == "__main__":
    main(sys.argv[1:])
