#!/usr/bin/env python3
"""The deciding PM's triage, Part 1 of the one-week trial (#2035; Jason's rulings of 2026-12-16, queue move 13497).

One PM run (.github/workflows/pm-run.yml) reads the open Work queue once (live-read's queue-review export), splits it into batches of
like tickets (by lane, then area), and the Project Manager gives each ticket ONE verdict: Do (grouped and prioritised, its scope and
Done when checked, the team it needs), Merge into #N, Close (with its reason), Done (a cited live release) or Tier 5 (the question for a
Decision Brief). The executive over each lane spot-checks a sample of the closing verdicts (Merge, Close, Done) in its own call: a
judging role, independent of the PM (ruling 1). What the executive disagrees with stays open as Do. The verdicts then go to the site as
ONE reviewed apply (QueueReview::apply: a copy of the tables first, merged, retired as History, kept, each verdict recorded on its
ticket), with ONE Undo: queue.py undo-review 2035 <key>.

    triage.py batches <queue.json> --out DIR [--size 30] [--max 0] [--done DIR]   # prints matrix=[…] and n=<batches>
    triage.py brief <batch.json> <verdicts.json>                                  # the PM's brief for one batch
    triage.py check <batch.json> <verdicts.json>                                  # exit 1 with the problems
    triage.py sample <batches DIR> <verdicts DIR> --out sample.json [--per-lane 4]
    triage.py review-brief <sample.json> <review.json>                            # the executives' brief
    triage.py check-review <sample.json> <review.json>
    triage.py plan <batches DIR> <verdicts DIR> --review review.json --key K --move N --out apply.json --summary summary.json
    triage.py cost <execution_file>…                                              # the calls' cost in dollars

Pure files in, files out: no network, no queue move. The workflow does the moves (queue.py).
"""
import argparse, glob, json, os, random, re, sys

TICKET = 2035
NOTE = 'PM triage (#2035): '
VERDICTS = ('do', 'merge', 'close', 'done', 'tier5')
CLOSING = ('merge', 'close', 'done')
TEAM = ('builder', 'design', 'tier4', 'verifier')
# The executive over each lane (decisions/0180's roster, rows 8-14: L3 -> COO, CFO, CTO and CIO, CMO); the IT Manager's lane is the
# Release & QA lead's now (TeamRoster::RETIRED_LANES)
EXEC = {'project-manager': 'COO', 'customer-service-manager': 'COO', 'accounting-manager': 'CFO', 'it-manager': 'CTO',
        'release-qa-lead': 'CTO', 'editorial-director': 'CMO', 'marketing-director': 'CMO', 'sales-director': 'CMO'}
KEEP_FIELDS = ('id', 'title', 'what', 'why', 'section', 'stage', 'stage_key', 'status', 'sub', 'next', 'lane', 'area', 'role', 'owner',
               'session', 'release', 'priority', 'level', 'tier', 'due', 'checklist', 'goal', 'done_when', 'in_scope', 'out_scope',
               'hold', 'blocks', 'parent', 'source', 'created_by', 'created_at', 'asked_by', 'history', 'history_total')


def lane_of(t):
    return (t.get('lane') or '').strip() or 'project-manager'


def exec_of(lane):
    return EXEC.get(lane, 'COO')


def trimmed(t):
    out = {k: t.get(k) for k in KEEP_FIELDS if t.get(k) not in (None, '', [])}
    for k in ('what', 'why', 'done_when', 'in_scope', 'out_scope'):
        if isinstance(out.get(k), str) and len(out[k]) > 2500:
            out[k] = out[k][:2500] + ' …'
    if isinstance(out.get('history'), list):
        out['history'] = [h[:3] for h in out['history'][-10:]]
    return out


def triaged_ids(done_dir):
    """Tickets a run already gave a verdict (the committed verdicts under research/ai-results/2035-triage/run-*/)."""
    ids = set()
    for p in glob.glob(os.path.join(done_dir or '', 'run-*', 'verdicts.json')):
        try:
            for v in json.load(open(p)).get('tickets', []):
                ids.add(int(v['id']))
        except Exception:
            pass
    return ids


def make_batches(q, size, most, skip):
    open_ = [t for t in q.get('tickets', []) if int(t.get('id') or 0) > 0 and int(t['id']) not in skip and int(t['id']) != TICKET]
    # like tickets together: by lane, then area, then title; the oldest first inside
    open_.sort(key=lambda t: (lane_of(t), (t.get('area') or ''), (t.get('title') or '').lower(), int(t['id'])))
    lanes = {}
    for t in open_:
        lanes.setdefault(lane_of(t), []).append(trimmed(t))
    chunks = []
    for lane in sorted(lanes):
        xs = lanes[lane]
        chunks += [xs[k:k + size] for k in range(0, len(xs), size)]
    # small lanes' tickets share a batch (one PM call is the cost unit), never past the size
    out = []
    for c in chunks:
        if out and len(c) < size // 2 and len(out[-1]) + len(c) <= size and len(out[-1]) < size // 2 + len(c):
            out[-1] = out[-1] + c
        else:
            out.append(c)
    return out[:most] if most else out


def brief(batch_path, verdicts_path):
    b = json.load(open(batch_path))
    ids = [t['id'] for t in b['tickets']]
    return f"""You are Traversence's Project Manager (role 8), the deciding PM of ticket #{TICKET} (Jason's rulings of 2026-12-16, queue move 13497).
This run is Part 1 of the one-week trial: triage. You give each open ticket in {batch_path} exactly ONE verdict and write them to {verdicts_path}.
You change nothing else: no queue move, no file outside {verdicts_path}, no commit. The workflow applies your verdicts as one reviewed apply with one Undo.

The tickets ({len(ids)}, lane {b.get('lane', '')}): {', '.join('#' + str(i) for i in ids)}. Each carries its words, stage, lane, History (newest 10) and fields.
The whole open queue's titles are in {b.get('index', 'batches/index.json')} (id, title, lane, stage), for finding what a ticket duplicates.

How you decide (cite what is set, invent nothing; CLAUDE.md R3, R20):
- First the ADR manager's check: `git grep -n` this repository's decisions/, faq.md and handoffs/ for what the ticket names; the live code is
  in traverse-3way-sync/ (sync-app = app/, sync-storage = website/). A verdict's "why" cites its source (file and section, a release, a ticket).
- do: real, still wanted, not done on live. Check its scope (what it changes; "ok" or "missing: …") and its Done when ("ok" or "missing: …":
  a Done when must be checkable on live). Name its group (a short label shared by like tickets in this batch), a priority (P1 live harm or
  money, P2 a Launch Checklist item or revenue goal, P3 the rest; R5), and the team it needs: always "builder" and "verifier"; "design" only
  if a visitor sees the change; "tier4" only if it touches money, privacy or access (then "tier4_exec": CFO for money, else the executive over
  its lane: COO, CTO or CMO).
- merge: the same work as another open ticket ("into": that ticket's number, which must be open and not itself merged or closed). Prefer the
  ticket that is further along as the one kept.
- close: not needed any more: a duplicate of closed work, superseded by a later decision or ruling (cite it), a guard-rail or Unstick ticket
  whose cause is gone or recorded on its own ticket (Jason, 2026-12-16: a guard's trip is a state on its ticket, never a new ticket), or
  asking for something a decision rules out. Say why in one line with the source.
- done: already true on live: cite the release ("release #N") that made it so, in "evidence".
- tier5: only a Founder ruling (decisions/0180 §1: a new policy, money beyond the set limits, the brand, a high-risk territory's rule):
  "question" is the decision Jason must make, one line. Nothing below Tier 5 goes to him.
A ticket a person or a release in flight has (owner a person, a session working it, stage implementation or confirmation) is "do" unless
it is plainly a duplicate. When unsure between do and close, choose do.

Write {verdicts_path} as JSON, exactly:
{{"batch": "{os.path.basename(batch_path)}", "tickets": [
  {{"id": 123, "verdict": "do", "why": "…", "group": "…", "priority": "P2", "scope": "ok", "done_when": "missing: …", "team": ["builder", "verifier"]}},
  {{"id": 124, "verdict": "merge", "into": 123, "why": "…"}},
  {{"id": 125, "verdict": "close", "why": "…"}},
  {{"id": 126, "verdict": "done", "evidence": "release #601", "why": "…"}},
  {{"id": 127, "verdict": "tier5", "question": "…", "why": "…"}}
]}}
Every ticket listed above exactly once; "why" at most 300 characters. Then check it: `python3 tools/pm-run/triage.py check {batch_path} {verdicts_path}`
and fix what it reports. End your answer with one line: RESULT: done · <n> do, <n> merge, <n> close, <n> done, <n> tier5.
"""


def problems(batch, v, open_ids=None):
    bad = []
    want = [int(t['id']) for t in batch['tickets']]
    got = {}
    for x in (v.get('tickets') if isinstance(v, dict) else None) or []:
        try:
            i = int(x.get('id'))
        except Exception:
            bad.append('a verdict without its ticket'); continue
        if i in got:
            bad.append('#%d has two verdicts' % i)
        got[i] = x
        verdict = x.get('verdict')
        if verdict not in VERDICTS:
            bad.append('#%d: verdict must be one of %s' % (i, ', '.join(VERDICTS))); continue
        if not str(x.get('why') or '').strip():
            bad.append('#%d: no why' % i)
        if verdict == 'merge':
            into = int(x.get('into') or 0)
            if into <= 0 or into == i:
                bad.append('#%d: merge names the ticket it goes into ("into")' % i)
            elif open_ids is not None and into not in open_ids:
                bad.append('#%d: merge into #%d, which is not an open ticket' % (i, into))
        if verdict == 'done' and not re.search(r'release #\d+', str(x.get('evidence') or ''), re.I):
            bad.append('#%d: done cites its release ("release #N") in evidence' % i)
        if verdict == 'tier5' and not str(x.get('question') or '').strip():
            bad.append('#%d: tier5 says the question' % i)
        if verdict == 'do':
            team = x.get('team') or []
            if not isinstance(team, list) or 'builder' not in team or 'verifier' not in team or any(m not in TEAM for m in team):
                bad.append('#%d: do names its team: builder and verifier, plus design and tier4 only where they apply' % i)
    for i in want:
        if i not in got:
            bad.append('#%d has no verdict' % i)
    for i in got:
        if i not in want:
            bad.append('#%d is not in this batch' % i)
    # a merge chain: into a ticket this batch closes or merges
    for i, x in got.items():
        if x.get('verdict') == 'merge':
            t = got.get(int(x.get('into') or 0))
            if t and t.get('verdict') in CLOSING:
                bad.append('#%d: merges into #%s, which this batch also closes or merges' % (i, x.get('into')))
    return bad


def load_dir(d, pat):
    out = {}
    for p in sorted(glob.glob(os.path.join(d, pat))):
        out[os.path.basename(p)] = json.load(open(p))
    return out


def all_verdicts(bdir, vdir):
    """{id: (verdict, ticket)} over the batches whose verdicts passed their check; a batch without them is left for the next run."""
    res = {}
    for name, b in load_dir(bdir, 'b*.json').items():
        vp = os.path.join(vdir, name)
        if not os.path.exists(vp):
            continue
        v = json.load(open(vp))
        if problems(b, v):
            continue
        tix = {int(t['id']): t for t in b['tickets']}
        for x in v['tickets']:
            res[int(x['id'])] = (x, tix[int(x['id'])])
    return res


def sample(bdir, vdir, per_lane, seed=TICKET):
    rnd = random.Random(seed)
    by = {}
    for i, (x, t) in all_verdicts(bdir, vdir).items():
        if x['verdict'] in CLOSING:
            by.setdefault(lane_of(t), []).append({'id': i, 'lane': lane_of(t), 'executive': exec_of(lane_of(t)), 'verdict': x['verdict'],
                                                  'into': x.get('into'), 'evidence': x.get('evidence'), 'why': x.get('why'),
                                                  'title': t.get('title'), 'what': (t.get('what') or '')[:1500], 'stage': t.get('stage') or t.get('stage_key')})
    out = []
    for lane in sorted(by):
        xs = sorted(by[lane], key=lambda s: s['id'])
        out += rnd.sample(xs, min(per_lane, len(xs)))
    return {'items': out}


def review_brief(sample_path, review_path):
    s = json.load(open(sample_path))
    lines = '\n'.join('- #%d (%s, its lane %s): the PM says %s%s: %s' % (x['id'], x['executive'], x['lane'], x['verdict'],
                      (' into #%s' % x['into']) if x.get('into') else '', x.get('why') or '') for x in s['items'])
    return f"""You are the executive suite's spot-check of the deciding PM's triage (ticket #{TICKET}; Jason's rulings of 2026-12-16, move 13497:
"Close with reason and Undo spot-checked by each lane's executive"). You are a judging role, independent of the PM: for each item below, act as
the executive named (COO, CFO, CTO or CMO, decisions/0180's roster) and judge whether the PM's closing verdict is right. The tickets' words are
in {sample_path}; the decisions are in decisions/ and the live code in traverse-3way-sync/ (`git grep -n` to check what a verdict cites).

{lines}

Agree when the verdict is right and its reason holds; disagree when the ticket is still wanted, the merge target is different work, or the cited
release doesn't make it true on live. A disagreement keeps the ticket open (Do). Change nothing else. Write {review_path} as JSON, exactly:
{{"reviews": [{{"id": 123, "executive": "COO", "agree": true, "why": "…"}}]}}
one entry per item, "why" at most 300 characters. Then run `python3 tools/pm-run/triage.py check-review {sample_path} {review_path}` and fix what it
reports. End your answer with one line: RESULT: done · <n> agreed, <n> disagreed.
"""


def review_problems(s, r):
    bad = []
    want = {int(x['id']) for x in s.get('items', [])}
    got = {}
    for x in (r.get('reviews') if isinstance(r, dict) else None) or []:
        try:
            got[int(x['id'])] = x
        except Exception:
            bad.append('a review without its ticket'); continue
        if not isinstance(x.get('agree'), bool):
            bad.append('#%s: agree is true or false' % x.get('id'))
        if not str(x.get('why') or '').strip():
            bad.append('#%s: no why' % x.get('id'))
    for i in want - set(got):
        bad.append('#%d has no review' % i)
    for i in set(got) - want:
        bad.append('#%d was not in the sample' % i)
    return bad


def short(s, n=300):
    s = re.sub(r'\s+', ' ', str(s or '')).strip()
    return s if len(s) <= n else s[:n - 1] + '…'


def plan(bdir, vdir, review, key, move, open_ids=None):
    vs = all_verdicts(bdir, vdir)
    rv = {int(x['id']): x for x in (review or {}).get('reviews', [])}
    undo = ' · Undo: queue.py undo-review %d %s' % (TICKET, key)
    groups, retire, done, keep, notes = {}, [], [], [], []
    final = {}
    for i, (x, t) in sorted(vs.items()):
        v = x['verdict']
        r = rv.get(i)
        if v in CLOSING and r is not None and r.get('agree') is False:
            final[i] = 'do'
            notes.append({'id': i, 'note': NOTE + 'Do: kept open. The PM proposed %s%s (%s); the %s disagreed on the spot-check: %s%s' % (
                v, (' into #%s' % x.get('into')) if v == 'merge' else '', short(x.get('why'), 200), r.get('executive') or exec_of(lane_of(t)), short(r.get('why'), 200), undo)})
            continue
        final[i] = v
    # a merge whose target isn't kept open by this plan (closed here, or not an open ticket) stays open as Do
    for i, (x, t) in sorted(vs.items()):
        if final.get(i) != 'merge':
            continue
        into = int(x['into'])
        if final.get(into) in CLOSING or (into not in vs and open_ids is not None and into not in open_ids):
            final[i] = 'do'
            notes.append({'id': i, 'note': NOTE + 'Do: kept open. The PM proposed a merge into #%d, which this run closes or is not open: %s%s' % (into, short(x.get('why'), 200), undo)})
    noted = {n['id'] for n in notes}
    for i, (x, t) in sorted(vs.items()):
        v = final[i]
        r = rv.get(i)
        chk = (' · spot-checked by the %s: agreed (%s)' % (r.get('executive'), short(r.get('why'), 120))) if r and r.get('agree') else ''
        if v == 'merge':
            groups.setdefault(int(x['into']), []).append(i)
            if i not in noted:
                notes.append({'id': i, 'note': NOTE + 'Merge into #%s: %s%s%s' % (x['into'], short(x.get('why')), chk, undo)})
        elif v == 'close':
            retire.append({'id': i, 'why': NOTE + 'Close: ' + short(x.get('why'), 200)})
            notes.append({'id': i, 'note': NOTE + 'Close: %s%s%s' % (short(x.get('why')), chk, undo)})
        elif v == 'done':
            done.append({'id': i, 'evidence': short(x.get('evidence'), 120)})
            notes.append({'id': i, 'note': NOTE + 'Done: %s: %s%s%s' % (short(x.get('evidence'), 120), short(x.get('why')), chk, undo)})
        elif v == 'tier5':
            keep.append(i)
            notes.append({'id': i, 'note': NOTE + 'Tier 5: %s (%s). The CEO takes it to Jason as a Decision Brief.%s' % (short(x.get('question'), 300), short(x.get('why'), 200), undo)})
        elif i not in noted:   # do
            keep.append(i)
            team = ['the builder', 'the verifier'] + (['the Design reviewer'] if 'design' in (x.get('team') or []) else []) + (
                ['the %s (Tier 4)' % (x.get('tier4_exec') or exec_of(lane_of(t)))] if 'tier4' in (x.get('team') or []) else [])
            notes.append({'id': i, 'note': NOTE + 'Do: %s · group: %s · %s · scope: %s · Done when: %s · team: %s%s' % (
                short(x.get('why')), short(x.get('group') or 'none', 80), x.get('priority') or 'P3', short(x.get('scope') or 'not said', 200),
                short(x.get('done_when') or 'not said', 200), ', '.join(team), undo)})
        else:
            keep.append(i)
    anchors = set(groups)
    keep = [i for i in keep if i not in anchors]
    p = {'key': key, 'ticket': TICKET, 'review_move': int(move),
         'groups': [{'anchor': a, 'replaces': sorted(groups[a])} for a in sorted(groups)],
         'done': done, 'retire': retire, 'keep': sorted(keep), 'notes': sorted(notes, key=lambda n: n['id'])}
    counts = {k: sum(1 for v in final.values() if v == k) for k in VERDICTS}
    sampled = [i for i in rv if i in vs]
    summary = {'key': key, 'tickets': len(vs), 'counts': counts,
               'spot_check': {'sampled': len(sampled), 'agreed': sum(1 for i in sampled if rv[i].get('agree') is True)},
               'tier5': [{'id': i, 'question': vs[i][0].get('question')} for i in sorted(vs) if final[i] == 'tier5'],
               'by_lane': {}}
    for i, (x, t) in vs.items():
        summary['by_lane'].setdefault(lane_of(t), {k: 0 for k in VERDICTS})[final[i]] += 1
    return p, summary


def plan_problems(p):
    """The site's own check (QueueReview::planProblems), here first so a refused plan never reaches main."""
    bad, seen = [], {}
    def see(i, where):
        i = int(i)
        if i in seen:
            bad.append('#%d named twice (%s, %s)' % (i, seen[i], where))
        seen[i] = where
    if not re.fullmatch(r'[a-z0-9-]{3,40}', p.get('key', '')):
        bad.append('no key')
    for g in p['groups']:
        see(g['anchor'], 'anchor')
        for o in g['replaces']:
            if o != g['anchor']:
                see(o, 'group')
    for d in p['done']:
        see(d['id'], 'done')
    for d in p['retire']:
        see(d['id'], 'retire')
    for k in p['keep']:
        see(k, 'keep')
    ids = [n['id'] for n in p['notes']]
    if len(ids) != len(set(ids)):
        bad.append('a ticket noted twice')
    return bad


def cost(paths):
    tot = 0.0
    for p in paths:
        try:
            d = json.load(open(p))
            msgs = d if isinstance(d, list) else [d]
            res = next((m for m in reversed(msgs) if isinstance(m, dict) and m.get('type') == 'result'), {})
            c = res.get('total_cost_usd')
            if isinstance(c, (int, float)):
                tot += c
        except Exception:
            pass
    return round(tot, 2)


def main(argv=None):
    ap = argparse.ArgumentParser()
    ap.add_argument('cmd', choices=['batches', 'brief', 'check', 'sample', 'review-brief', 'check-review', 'plan', 'cost'])
    ap.add_argument('args', nargs='*')
    ap.add_argument('--out'); ap.add_argument('--size', type=int, default=30); ap.add_argument('--max', type=int, default=0)
    ap.add_argument('--done'); ap.add_argument('--per-lane', type=int, default=4); ap.add_argument('--review')
    ap.add_argument('--key'); ap.add_argument('--move', type=int, default=0); ap.add_argument('--summary'); ap.add_argument('--index')
    a = ap.parse_args(argv)
    if a.cmd == 'batches':
        q = json.load(open(a.args[0]))
        os.makedirs(a.out, exist_ok=True)
        bs = make_batches(q, max(4, a.size), a.max, triaged_ids(a.done))
        index = [{'id': t['id'], 'title': t.get('title'), 'lane': lane_of(t), 'stage': t.get('stage') or t.get('stage_key')} for t in q.get('tickets', [])]
        json.dump(index, open(os.path.join(a.out, 'index.json'), 'w'), ensure_ascii=False)
        for n, b in enumerate(bs):
            json.dump({'lane': ', '.join(sorted({lane_of(t) for t in b})), 'index': os.path.join(a.out, 'index.json'), 'tickets': b}, open(os.path.join(a.out, 'b%03d.json' % n), 'w'), ensure_ascii=False, indent=1)
        print('matrix=' + json.dumps(['%03d' % n for n in range(len(bs))]))
        print('n=%d' % len(bs))
        print('tickets=%d' % sum(len(b) for b in bs))
        return 0
    if a.cmd == 'brief':
        print(brief(a.args[0], a.args[1])); return 0
    if a.cmd == 'check':
        b = json.load(open(a.args[0]))
        try:
            v = json.load(open(a.args[1]))
        except Exception as e:
            print('The verdicts file does not read as JSON: %s' % e); return 1
        idx = b.get('index')
        open_ids = {int(t['id']) for t in json.load(open(idx))} if idx and os.path.exists(idx) else None
        bad = problems(b, v, open_ids)
        print('\n'.join(bad) if bad else 'ok: %d verdicts' % len(v['tickets']))
        return 1 if bad else 0
    if a.cmd == 'sample':
        s = sample(a.args[0], a.args[1], a.per_lane)
        json.dump(s, open(a.out, 'w'), ensure_ascii=False, indent=1)
        print('n=%d' % len(s['items'])); return 0
    if a.cmd == 'review-brief':
        print(review_brief(a.args[0], a.args[1])); return 0
    if a.cmd == 'check-review':
        s = json.load(open(a.args[0]))
        try:
            r = json.load(open(a.args[1]))
        except Exception as e:
            print('The review file does not read as JSON: %s' % e); return 1
        bad = review_problems(s, r)
        print('\n'.join(bad) if bad else 'ok: %d reviews' % len(r['reviews']))
        return 1 if bad else 0
    if a.cmd == 'plan':
        review = json.load(open(a.review)) if a.review and os.path.exists(a.review) else {}
        idx = a.index or os.path.join(a.args[0], 'index.json')
        open_ids = {int(t['id']) for t in json.load(open(idx))} if os.path.exists(idx) else None
        p, s = plan(a.args[0], a.args[1], review, a.key, a.move, open_ids)
        bad = plan_problems(p)
        if bad:
            print('The plan is refused: ' + '; '.join(bad[:5])); return 1
        os.makedirs(os.path.dirname(a.out) or '.', exist_ok=True)
        json.dump(p, open(a.out, 'w'), ensure_ascii=False, indent=1)
        if a.summary:
            json.dump(s, open(a.summary, 'w'), ensure_ascii=False, indent=1)
        c = s['counts']
        print('line=%d tickets: %d do, %d merge, %d close, %d done, %d tier5; the executives agreed with %d of %d spot-checked' % (
            s['tickets'], c['do'], c['merge'], c['close'], c['done'], c['tier5'], s['spot_check']['agreed'], s['spot_check']['sampled']))
        print('n=%d' % s['tickets'])
        return 0
    if a.cmd == 'cost':
        print('usd=%.2f' % cost(a.args)); return 0


if __name__ == '__main__':
    sys.exit(main())
