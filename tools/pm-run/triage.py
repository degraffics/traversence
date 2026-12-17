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
  Release 2 (Part 2, delivery):
    triage.py capacity <health.json>                                              # ok=1|0, why=… (health.php's claude_capacity)
    triage.py do-groups <queue.json> --done DIR --out DIR [--max 1] [--tickets 12,34]   # matrix=[…], n=<groups>: the Do tickets to deliver
    triage.py deliver-brief <group.json> --key <run id>                           # the builder's brief for one group
    triage.py result <execution_file>                                             # status=done|question|refused|failed, line=…
    triage.py ticket-result <status> <line> <id>                                  # #2061 r2c: status=… why=… (and rest=… for a partial) for one ticket
    triage.py queue-ok <queue.json>                                               # #2061 r2a: exit 0 when the direct read (queue-read.php) is a usable export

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
               'hold', 'blocks', 'parent', 'source', 'created_by', 'created_at', 'asked_by', 'history', 'history_total', 'retake', 'retake_by')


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
        elif verdict == 'done' and UNPROVEN.search(str(x.get('evidence') or '') + ' ' + str(x.get('why') or '')):
            bad.append('#%d: done says "%s": an unproven claim is no claim (#2061 r2c)' % (i, UNPROVEN.search(str(x.get('evidence') or '') + ' ' + str(x.get('why') or '')).group(0)))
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


# ---- Release 2 (Part 2): delivery -------------------------------------------------------------------------------------------------
DELIVER = 'PM delivery (#2035): '      # DecidingPm::DELIVER: the run's plan on a ticket (the site lets its event calls start)
WAIT = 'PM run waits for capacity (#2035): '   # DecidingPm::WAIT: a state on #2035, resumed by the site (DecidingPm::resume)
PRIO = {'P1': 1, 'P2': 2, 'P3': 3}
GROUP_MAX = 3   # tickets in one release: one coherent release (playbook §2), small enough for one builder call


def capacity(health):
    """Pure: (ok, why) from health.php's JSON. No claude_capacity (an older site) or an unknown answer is not ok: the run never
    spends past a check it couldn't read (#2032: never bypass it)."""
    c = (health or {}).get('claude_capacity')
    if not isinstance(c, dict):
        return False, 'the site gave no claude_capacity (health.php), so the run cannot check capacity'
    if c.get('ok') is True and not c.get('session'):
        return True, ''
    return False, str(c.get('session') or 'capacity unknown')


PLAN = 'PM plan (#2035): '       # DecidingPm::PLAN: a plan step's record on its ticket (route first; "planned" when the session call ended)
PLAN_MAX = 8   # Do tickets one plan call takes: one group's words and decisions read once
STEPS = {'triage': ('triage',), 'deliver': ('build', 'plan')}   # the run steps a mode starts with (the reviews and verify are the site's)


def route(health, step, urgent=False):
    """Pure (#2035 r3; Jason, move 13860: "a should use, because route"): (route, because) for a run step from health.php's
    claude_capacity.routes, which the site computes (DecidingPm::route: what the step needs, its urgency, what is free now).
    An older site, or no answer, is a wait with that reason: the run never spends past a check it couldn't read (#2032)."""
    c = (health or {}).get('claude_capacity')
    if not isinstance(c, dict):
        return 'wait', 'the site gave no claude_capacity (health.php: %s), so the run cannot check what is free' % ((health or {}).get('_http') or 'no answer')
    r = ((c.get('routes') or {}).get(step) or {}).get('urgent' if urgent else 'routine')
    # #2035 r3f: 'agent' is a run's own call (a GitHub run on the plan); 'session' is an escalation the site turns into one help request
    if not isinstance(r, dict) or r.get('route') not in ('code', 'api', 'batch', 'agent', 'session', 'wait'):
        ok, why = capacity(health)   # a site before release 3: an agent run when one may start, else wait
        return ('agent', 'an agent run may start now (the site names no routes yet)') if ok else ('wait', why)
    return r['route'], str(r.get('because') or '')


def routes(health, mode):
    """The routes of the mode's first steps: ({step: (route, because)}, ok) where ok means at least one step can go now."""
    rs = {st: route(health, st) for st in STEPS.get(mode, ('triage',))}
    return rs, any(r != 'wait' for r, _ in rs.values())


def planned(t):
    """Whether a Do ticket's plan step ended (the session's "PM plan (#2035): planned", or the site's scope call done after a batch route)."""
    hs = [str(h[-1] if isinstance(h, list) else h) for h in (t.get('history') or [])]
    if any(PLAN + 'planned' in h for h in hs):
        return True
    b = max((i for i, h in enumerate(hs) if PLAN + 'route: batch' in h), default=-1)
    return b >= 0 and bool((t.get('done_when') or '').strip()) and any(re.match(r'Task call \S+: done\b', h) for h in hs[b + 1:])


def planning(t):
    """Whether its plan step is under way: routed to the site's scope call (the site starts it, restarts it or says why: DecidingPm::plans)
    and not planned yet. A session-route plan that ended without "planned" is taken again by the next run: never left between steps."""
    return not planned(t) and any(PLAN + 'route: batch' in str(h[-1] if isinstance(h, list) else h) for h in (t.get('history') or []))


def do_verdicts(done_dir):
    """The latest Do verdict per ticket from the committed runs (research/ai-results/2035-triage/run-*/verdicts.json, oldest run first)."""
    out = {}
    for p in sorted(glob.glob(os.path.join(done_dir or '', 'run-*', 'verdicts.json'))):
        try:
            for v in json.load(open(p)).get('tickets', []):
                out[int(v['id'])] = v
        except Exception:
            pass
    return {i: v for i, v in out.items() if v.get('verdict') == 'do'}


DELIVERY_END = re.compile(r'PM delivery run \d+: (done|question|refused|failed|already|partial)\b')   # pm-run.yml's result record on each ticket
# #2061 r2c (the CEO's brief, item 2): verdicts need evidence. "Already done" or "fixed" counts only citing a commit, a file:line on the live
# mirror, a passing test or a live-read row; "likely" or any unproven word is no claim (DecidingPm::claimCounts, the same words on the site).
UNPROVEN = re.compile(r'\b(?:likely|probably|presumably|possibly|should (?:now )?(?:be|work|pass)|seems?|appears?|may (?:be|have|already)|might|I think|believed?|assum(?:e|ed|ing)|not (?:re)?(?:built|run|tested|verified|checked)|only (?:syntax-)?checked|unverified)\b', re.I)
ALREADY = re.compile(r'\balready (?:done|built|true|live|fixed|in place)\b|\bwas already\b', re.I)
# a question that is the machinery's, not a person's: send.py stopped on files another release holds (#199, run 49863476884)
SEND_HELD = re.compile(r'send\.py (?:blocks|blocked|refus)|unlanded zip|\b(?:held|claimed) by (?:another|a pending)|its files (?:are )?held|\bis (?:claimed|held) for #?\d+ by\b|blocked by a claim', re.I)
RETAKE_MAX = 3   # deliveries of one ticket that ended without a release before it stays with the PM's question


def _line(h):
    return str(h[-1] if isinstance(h, list) else h)


WITHDRAWN = re.compile(r'Release withdrawn: its release (\S+) \(release #(\d+)\) was withdrawn: Withdrawn by itself: its checks on staging failed(.*?)(?:\.? Back at Building|$)', re.S)
NOT_LANDED = re.compile(r'\bnot landed on main\b', re.I)
TOOLS_DONE = re.compile(r'\btools-only\b|\bbranch pm-task-', re.I)
LANDED_OR_ZIP = re.compile(r'\blanded on main with no site release \([0-9a-f]{7,40}|\.zip\b', re.I)
HELD_FILE = re.compile(r'\b(?:is|still|remains?) (?:still )?(?:under a (?:whole-file )?change claim|claimed|held)\b', re.I)
SITE_PATH = re.compile(r'\b(?:app|website|trvgo|tools|workers|\.github)/[\w./-]+\.[a-z]{2,4}\b')


def claim_watch(text, mine=(), docs=None, run_state=None):
    """#2061: the first file named in a held-files question that another holder still holds with its work active, said as
    "<path> held by <session> for #N: <why>", else '' (nothing held now, or its holder's work isn't active: taken again)."""
    docs = docs or os.path.normpath(os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', '..'))
    sys.path.insert(0, os.path.join(docs, 'tools', 'page-audit'))
    try:
        import checkout
        d = checkout.norm(json.load(open(os.path.join(docs, 'releases', 'checkouts.json'))))
    except Exception:
        return ''
    for path in dict.fromkeys(SITE_PATH.findall(str(text or ''))):
        for c, _hit in checkout.clashes(d, '-', path, [], docs=docs):
            if c['session'] in mine:
                continue   # this ticket's earlier runs: freed at the re-take
            live, why = checkout.holder(c, docs, run_state)
            if live:
                tk = checkout.claim_ticket(c)
                return '%s held by %s%s: %s' % (path, c['session'], ' for #' + tk if tk else '', why)
    return ''


def delivery(t, held=None):
    """#2035 r3c: (state, why). state '' — never delivered; 'delivered' — under way, shipped, or waiting for its question's answer;
    'again' — its last delivery ended with no release (a question send.py raised on held files, refused, or failed), so the next deliver
    run takes it again (#199: run 49882474355 skipped it as "delivered already" after its delivery ended on send.py's block)."""
    hs = [_line(h) for h in (t.get('history') or [])]
    plans = [i for i, h in enumerate(hs) if DELIVER in h]
    if not plans:
        return '', ''
    if (str(t.get('release') or '')).strip() or re.search(r'implement|confirm', str(t.get('stage_key') or t.get('stage') or ''), re.I):
        return 'delivered', 'its release is named'
    ends = [(i, m.group(1)) for i, h in enumerate(hs) if i > plans[-1] for m in [DELIVERY_END.search(h)] if m]
    # #2061 r2d (rework): a PM release its checks on staging withdrew comes back at once as a re-take with the findings as its brief, and is
    # sent again as a fixed build (#99: g99.zip, release #638, withdrew itself at 02:23 on its contrast finding and sat delivered)
    gone = [m for h in hs[plans[-1]:] for m in [WITHDRAWN.search(h)] if m]
    if gone and len(plans) < RETAKE_MAX:
        m = gone[-1]
        return 'again', ('its release %s (release #%s) was withdrawn by its checks on staging: the rework, sent again as a fixed build '
                         '(a new name, "replaces": ["%s"]); the checks found: %s' % (m.group(1), m.group(2), m.group(1), m.group(3).strip()[:700]))
    if not ends:
        return 'delivered', 'its delivery is under way'
    i, st = ends[-1]
    if st == 'done' and len(plans) < RETAKE_MAX and (NOT_LANDED.search(hs[i]) or (TOOLS_DONE.search(hs[i]) and not LANDED_OR_ZIP.search(hs[i]))):
        # #2061 r2d: a tools-only "done" counts only once on main (land.py; the site records Landed on main): #81's and #89's branches
        # were never found ("Nothing to land") and their work died with the runner, while triage called them delivered
        return 'again', 'its tools-only delivery ended done but never landed on main'
    if st == 'done':
        return 'delivered', 'its delivery ended done'
    if st == 'already':   # #2061 r2c: a counted claim goes to the verifier (DecidingPm::alreadyDone), never re-taken (#82, #89)
        return 'delivered', 'its builder found it already done, with evidence: the verifier proves it on live'
    if len(plans) >= RETAKE_MAX:
        return 'delivered', 'delivered %d times without a release: the PM asks' % len(plans)
    if st == 'question' and not SEND_HELD.search(hs[i]) and not any(re.search(r'\banswer(?:ed)?: ', h) for h in hs[i + 1:]):
        return 'delivered', 'its question waits for its answer'
    if SEND_HELD.search(hs[i]) or (st == 'question' and HELD_FILE.search(hs[i])):
        # #2061 (Jason's move 14443): a file another ticket's holder still works on is a watched condition on that holder's end, never a
        # re-take now (#160 was taken twice on #722's claim of TeamRunner.php); a holder whose work isn't active is released at the claim
        w = (held or claim_watch)(' '.join(hs[plans[-1]:]), retake_by(t))
        if w:
            return 'delivered', 'watched: ' + w
    return 'again', 'its delivery ended %s with no release%s' % (st, ' (send.py stopped on held files)' if SEND_HELD.search(hs[i]) else '')


def evidence(s):
    """#2061 r2c: the evidence a claim cites, '' when none (DecidingPm::evidence)."""
    s = str(s or ''); o = []
    m = re.findall(r'(?<![\w/.-])(?=[0-9a-f]*\d)(?=[0-9a-f]*[a-f])[0-9a-f]{7,40}(?![\w-])', s)
    if m:
        o.append('commit ' + ', '.join(list(dict.fromkeys(m))[:3]))
    m = re.findall(r'[\w./-]+\.(?:php|js|mjs|cjs|py|yml|yaml|json|md|css|sql|sh|html)(?::|#L| line )\d+', s)
    if m:
        o.append('file:line ' + ', '.join(list(dict.fromkeys(m))[:3]))
    m = re.search(r'\b(?:\d+\s*(?:/|of)\s*\d+\s*(?:checks?\s*)?(?:pass(?:es|ed)?|ok)|pass(?:es|ed)\s*\(?\d+\s*(?:/|of)\s*\d+|(?:all|every) \d+ (?:checks? )?pass(?:es|ed)?|tests? pass(?:es|ed))\b', s, re.I)
    if m:
        o.append('a passing test (%s)' % m.group(0))
    m = re.search(r'\b(?:live[- ]read(?: row)?|release #\d+ (?:is )?Live|byte[- ]check(?:ed)?|the live mirror shows)\b', s, re.I)
    if m:
        o.append('a live read (%s)' % m.group(0))
    return '; '.join(o)


def claim_counts(s):
    """#2061 r2c: (counted, why) for a claim of done: only with evidence and no unproven word."""
    m = UNPROVEN.search(str(s or ''))
    if m:
        return False, 'it says "%s": an unproven claim counts as no claim' % m.group(0)
    e = evidence(s)
    return (True, e) if e else (False, 'it cites no commit, file:line on the live mirror, passing test or live-read row')


def ticket_result(st, line, tid):
    """#2061 r2c: one ticket's status from its group's RESULT (status, line): 'already' (a claim of already done with its evidence: the
    site sends it to the verifier), 'partial' (a step: it stays open, the rest added to its Done when), 'failed' for a claim that isn't
    counted (no claim: delivered again as usual), else the status as it was. A group's line that speaks of this ticket alone ("#149 was not
    rebuilt, only recorded as likely fixed") decides for it."""
    line = str(line or ''); own = ''
    m = re.search(r'#%d\b([^#]{0,200})' % int(tid), line)
    if m:
        own = m.group(1)
    said = own if own and (ALREADY.search(own) or UNPROVEN.search(own) or re.search(r'\bfixed\b', own, re.I)) else ''
    if said:
        ok, why = claim_counts(said)
        return ('already', why) if ok and (ALREADY.search(said) or re.search(r'\bfixed\b', said, re.I)) else ('failed', 'no claim for #%d: %s' % (int(tid), why))
    if st == 'refused' and ALREADY.search(line):
        ok, why = claim_counts(line)
        return ('already', why) if ok else ('failed', 'no claim: ' + why)
    if st == 'done' and re.search(r'\bpartial(?:ly)?\b', line, re.I):
        return 'partial', 'a partial delivery: the rest is added to its Done when'
    return st, ''


def rest_of(line):
    """#2061 r2c: what a partial delivery left ("b151.zip (partial: the Work queue page's count is still to add)" -> the words after partial)."""
    m = re.search(r'\bpartial(?:ly)?\b[:;,—-]*\s*(.+?)\)?\s*$', str(line or ''), re.I)
    return (m.group(1).strip() if m else str(line or '').strip())[:600]


def delivered(t):
    return delivery(t)[0] == 'delivered'


def retake_by(t):
    """The earlier delivery's builder sessions ("Builder (pm-run N, group G)") on a re-taken ticket: their claims are released at the
    re-take, since their zip lived only on their runner (#199: run 49893288187 stopped on run 49863476884's claim of FounderMail.php)."""
    out = []
    for h in t.get('history') or []:
        for m in re.findall(r'Builder \(pm-run \d+, group \d+\)', _line(h) + ' ' + (str(h[1]) if isinstance(h, list) and len(h) > 1 else '')):
            if m not in out:
                out.append(m)
    return out


def order_key(r):
    """#186: one order for the Work queue and the PM's delivery. A ticket's place on the queue's In order fold ("order": the site's
    QueueTruth::sortKey, decisions/0183 §3: expedited, live harm, priority, due date, oldest) comes first; a read without it (an older
    site) falls back to the triage's priority, then the ticket's level, then its number, as before."""
    t = r[4] if len(r) > 4 else {}
    o = t.get('order') if isinstance(t, dict) else None
    return (0, int(o), 0, r[2]) if isinstance(o, int) or (isinstance(o, str) and o.isdigit()) else (1, r[0], r[1], r[2])


def do_groups(q, done_dir, most=1, only=None, plans=None):
    """Pure-ish: the Do tickets ready to deliver, grouped (the triage's group, at most GROUP_MAX a release), the most urgent first.
    Ready: still open in the queue, its scope and Done when checked ("ok"), no session holding it, not delivered already, not at
    Confirmation. A Do ticket whose scope or Done when is missing waits for its plan step (the next release's), named in skipped."""
    vs = do_verdicts(done_dir); live = {int(t['id']): t for t in q.get('tickets', []) if int(t.get('id') or 0) > 0}
    ready, skipped = [], {}
    for i, v in vs.items():
        t = live.get(i)
        why = ('not open' if not t else 'only these tickets were asked' if only and i not in only else
               'delivered already' if delivered(t) else 'a session has it' if (t.get('session') or '').strip() else
               'at Confirmation' if 'confirm' in str(t.get('stage_key') or t.get('stage') or '').lower() else
               '' if v.get('scope') == 'ok' and v.get('done_when') == 'ok' or planned(t) else
               'its plan step is under way' if planning(t) else 'its scope or Done when is missing: its plan step')
        if why == 'its scope or Done when is missing: its plan step' and plans is not None:
            plans.append((PRIO.get(v.get('priority'), 3), int(t.get('priority') or 4), i, v, t))
        if why:
            skipped[why] = skipped.get(why, 0) + 1
            continue
        st, again = delivery(t)
        if st == 'again':
            t = dict(t, retake=again, retake_by=retake_by(t))   # pm-run answers its earlier question and frees the earlier run's claims
        ready.append((PRIO.get(v.get('priority'), 3), int(t.get('priority') or 4), i, v, t))
    ready.sort(key=order_key)
    groups, seen = [], set()
    for p, qp, i, v, t in ready:
        if i in seen:
            continue
        g = [(i, v, t)] + [(j, w, u) for _, _, j, w, u in ready if j != i and j not in seen and (w.get('group') or '') == (v.get('group') or '') and v.get('group')][:GROUP_MAX - 1]
        seen.update(x[0] for x in g)
        team = sorted({m for _, w, _ in g for m in (w.get('team') or [])} | {'builder', 'verifier'}, key=TEAM.index)
        groups.append({'group': v.get('group') or 'ticket %d' % i, 'priority': v.get('priority') or 'P3', 'team': team,
                       'tier4_exec': next((w.get('tier4_exec') for _, w, _ in g if w.get('tier4_exec')), ''),
                       'tickets': [dict(trimmed(u), verdict=w) for _, w, u in g]})
    return (groups[:most] if most else groups), skipped


def plan_groups(plans, most=1):
    """The Do tickets for their plan step, grouped by the triage's group (PLAN_MAX a call), the most urgent first."""
    plans.sort(key=order_key); groups, seen = [], set()
    for p, qp, i, v, t in plans:
        if i in seen:
            continue
        g = [(i, v, t)] + [(j, w, u) for _, _, j, w, u in plans if j != i and j not in seen and v.get('group') and (w.get('group') or '') == v.get('group')][:PLAN_MAX - 1]
        seen.update(x[0] for x in g)
        groups.append({'group': v.get('group') or 'ticket %d' % i, 'priority': v.get('priority') or 'P3',
                       'urgent': any(PRIO.get(w.get('priority'), 3) == 1 or int(u.get('priority') or 4) <= 2 for _, w, u in g),
                       'tickets': [dict(trimmed(u), verdict=w) for _, w, u in g]})
    return groups[:most] if most else groups


def plan_brief(g, key):
    ids = [int(t['id']) for t in g['tickets']]
    L = ['TASK BRIEF · the deciding PM\'s plan step (#%d, the CEO\'s order 2 of release 3) · pm-run %s · group "%s" · tickets %s' % (
        TICKET, key, g['group'], ', '.join('#%d' % i for i in ids)),
        'You are the Project Manager. The triage decided these tickets are Do, but found each one\'s scope or Done when missing (said below).',
        'Write what is missing, so the next delivery run can build them. Read each ticket, the decisions it cites (git grep decisions/) and',
        'the live code it names (traverse-3way-sync/), then write ONLY from what is there: never invent a setting (CLAUDE.md R3).', '', '1. The tickets']
    for t in g['tickets']:
        v = t.get('verdict') or {}
        L += ['- #%d %s' % (int(t['id']), t.get('title') or ''), '  What: ' + short(t.get('what'), 1200),
              '  Goal now: ' + short(t.get('goal') or 'none written', 300), '  Done when now: ' + short(t.get('done_when') or 'none written', 500),
              '  In scope now: ' + short(t.get('in_scope') or 'not written', 500),
              '  The triage found: scope %s; Done when %s' % (short(v.get('scope'), 200), short(v.get('done_when'), 200))]
    L += ['', '2. For each ticket, the moves (each is one command; --as is set by $QUEUE_AS)',
          '- Its goal, one line: python3 tools/page-audit/queue.py goal <id> "<the outcome, for whom>"',
          '- Its Done when, checkable on the live site (a page that shows it, a count, a run that passes): python3 tools/page-audit/queue.py done-when <id> "<check>; <check>"',
          '- Its scope (the site files it touches, app/… or website/…; tools/… for this repository\'s own tooling): python3 tools/page-audit/queue.py plan <id> --scope "<paths>"',
          '- Then: python3 tools/page-audit/queue.py record <id> decision --role project-manager --note "PM plan (#2035): planned — <one line: what you wrote, the decision cited>"',
          '- A real gap (a decision not set, a Founder ruling): instead record ONE question: python3 tools/page-audit/queue.py record <id> question --note "<exactly what is missing and who decides it>"',
          '- FIRST, before writing anything: is it already done on live? Check the live mirror and main. If it is, record (instead of planning it):',
          '  python3 tools/page-audit/queue.py record <id> decision --role project-manager --note "PM plan (#2035): already done — <the evidence>"',
          '  The evidence is a commit, a file:line on the live mirror (traverse-3way-sync/…:N), a passing test you ran (its name and N of N), or a',
          '  live-read row. "Likely", "should", "appears" or anything you did not check is no claim and is not counted (#2061). The site sends a',
          '  counted claim to the verifier, who proves it on live before the ticket closes. No longer wanted: say so in its plan record.',
          '', 'End with exactly one last line: RESULT: done — <n> planned, <m> asked | RESULT: refused — <why>.']
    return '\n'.join(L)


def deliver_brief(g, key):
    ids = [int(t['id']) for t in g['tickets']]; lead = ids[0]
    L = ['TASK BRIEF · the deciding PM\'s delivery (#%d, Jason\'s rulings of 2026-12-16, move 13497) · pm-run %s · group "%s" · tickets %s' % (
        TICKET, key, g['group'], ', '.join('#%d' % i for i in ids)),
        'You are the builder the Project Manager calls within its run: build ONE coherent release that makes these tickets\' Done when true,',
        'test it, and send it with send.py. Then record it and end. The PM run already decided them (Do) and checked their scope and Done when.', '',
        '1. The tickets']
    for t in g['tickets']:
        v = t.get('verdict') or {}
        L += ['- #%d %s' % (int(t['id']), t.get('title') or ''),
              '  What: ' + short(t.get('what'), 1500), '  Goal: ' + short(t.get('goal') or 'none written', 300),
              '  Done when: ' + short(t.get('done_when') or 'none written', 600),
              '  In scope: ' + short(t.get('in_scope') or 'not written', 600), '  The PM\'s triage: ' + short(v.get('why'), 400)]
    L += ['', '2. The team (the PM\'s call)',
          '- You (the builder), then the verifier after Live and the byte check (the site starts it on that event: TaskCall::onLive).',
          '- ' + ('The Design reviewer reviews it on staging (a visitor sees it): keep decisions/0058 §11, R17 at 1280 and 390.' if 'design' in g['team'] else 'No Design reviewer: no visitor sees it. If your change turns out visible to visitors, say so in your result.'),
          '- ' + ('The %s (Tier 4) reviews it on staging with the Prior Ruling Check (money, privacy or access).' % (g.get('tier4_exec') or 'executive over its lane') if 'tier4' in g['team'] else 'No Tier 4 review: nothing high-risk (money, privacy, access). If it touches any, say so in your result.'),
          '', '3. How (the rules that apply; read each before writing)',
          '- CLAUDE.md (loaded) and handoffs/builder-playbook.md: R3 build on what is there (git grep decisions/ and the live mirror first, cite what is set); R7 end to end; R10 the release path; R16 faq.md; R29 no real money; R37 PHP 8.0.',
          '- The live mirror is traverse-3way-sync/ (sync-app/ = app/, sync-storage/ = website/, sync-trvgo/ = trvgo/). Start every file from it; build in a folder OUTSIDE the mirror (send.py puts the mirror back from its own commit).',
          '- Claim before writing: python3 tools/page-audit/checkout.py claim <path>[::<fn>,…] --change|--add --ticket %d --why "<one line>".' % lead,
          '- Test the happy path, the failures and the recovery (php -l every PHP file; the area\'s tools/*-tests where they exist; a test database is running: MariaDB at 127.0.0.1, user tv, password tv).',
          '- release.json: {"ticket": %d, "team_ticket": %d, "title": …, "why": …}; the zip holds real paths (app/…, website/…) and an FAQ entry for what changed, as its own file under app/ui/faq/<topic>/ (tools/page-audit/faq_split.py new gives its path; never wait on another release for it).' % (lead, lead),
          '- Send: python3 tools/page-audit/send.py <zip> --mirror traverse-3way-sync --team-ticket %d --note "<what>; built on Sync: <the mirror\'s last Sync commit time>". Then name it on the ticket: python3 tools/page-audit/queue.py release %d <zip name> --as "$QUEUE_AS". The job lands it on main (land.py).' % (lead, lead),
          '- A re-take whose release was withdrawn by its checks (its "retake" says what they found): fix exactly that, and send it again under a new name (<zip>-2) with "replaces": ["<the withdrawn zip>"] in release.json; nothing else changes.',
          '- A tools-only change (this repository only, no site file): no zip and no send.py; commit it on the branch pm-task-$CALL (git checkout -b pm-task-$CALL && git add <paths> && git commit) and stop; never push to main or merge: the job lands it (land.py).',
          '- Never: a live-site action, a real payment, a file outside its claims, a drop (the zip check blocks drops).',
          '', '4. When you cannot',
          '- A real gap (a decision not set, a key, money): record one question on the ticket (python3 tools/page-audit/queue.py record %d question --as "$QUEUE_AS" --note "<exactly what is missing and who decides it>") and end with RESULT: question — <it>.' % lead,
          '- A step no agent run can do (it needs a person-attended session: a login, a device, a judgment no decision covers): record it once (python3 tools/page-audit/queue.py record %d decision --role project-manager --as "$QUEUE_AS" --note "PM delivery (#2035) step: route: session, because <why>.") and end with RESULT: question — <it>. The site opens one help request on the ticket (Waiting on a session, the CEO\'s lane), never a new ticket (#2035 r3f).' % lead,
          '- Already true on live: end with RESULT: refused — already done: <evidence>, where the evidence is a commit, a file:line on the live mirror, a passing test you ran (its name and N of N) or a live-read row. "Likely", "should", "appears" or anything you did not run is no claim and is not counted (#2061): the ticket is delivered again. A counted claim goes to the verifier, who proves it on live before the ticket closes. In a group, say each ticket\'s own claim as "#N already done: <evidence>".',
          '- Part of it only: say "partial: <what is left>" in the RESULT line; the ticket stays open with the rest added to its Done when.',
          '', 'End with exactly one last line: RESULT: done — <zip name> | RESULT: question — <the question> | RESULT: refused — <why>.']
    return '\n'.join(L)


def result(path):
    """The builder call's RESULT line from its execution file: (status, line). No RESULT line is a failure."""
    text = ''
    try:
        data = json.load(open(path))
        for m in data if isinstance(data, list) else [data]:
            if isinstance(m, dict) and m.get('type') == 'result':
                text = str(m.get('result') or '')
            elif isinstance(m, dict) and m.get('type') == 'assistant':
                for c in (m.get('message') or {}).get('content') or []:
                    if isinstance(c, dict) and c.get('type') == 'text':
                        text = c.get('text') or text
    except Exception as e:
        return 'failed', 'the call left no readable steps (%s)' % str(e)[:120]
    ms = re.findall(r'RESULT:\s*(done|question|refused)\s*[—-]+\s*(.+)', text)
    if not ms:
        return 'failed', 'the call ended with no RESULT line'
    st, line = ms[-1]
    return st, short(line.strip().splitlines()[0], 300)


def queue_ok(path):
    """#2061 r2a: the direct queue read (/api/queue-read.php) is used only when it is the export the browser read makes: ok true, at
    least one ticket, each with its id, stage and words (what, done_when, history), so batches and do-groups read it unchanged."""
    try:
        with open(path, encoding='utf-8') as fh:
            q = json.load(fh)
    except (OSError, ValueError) as e:
        return False, 'not JSON (%s)' % str(e)[:80]
    if not isinstance(q, dict) or q.get('ok') is not True:
        return False, 'the site said: %s' % (((q or {}).get('error') or {}).get('message') if isinstance(q, dict) and isinstance(q.get('error'), dict) else 'not ok')
    ts = q.get('tickets')
    if not isinstance(ts, list) or not ts or q.get('n') != len(ts):
        return False, 'no tickets (n=%s)' % q.get('n')
    need = ('id', 'stage_key', 'title', 'what', 'done_when', 'history', 'releases')
    bad = [str(t.get('id', '?')) for t in ts if not isinstance(t, dict) or any(k not in t for k in need)]
    if bad:
        return False, 'tickets without the export\'s fields: #' + ', #'.join(bad[:5])
    return True, '%d open tickets, %d release records%s' % (len(ts), len(q.get('releases') or []), ('; not read: ' + '; '.join(map(str, q['errors'][:3]))) if q.get('errors') else '')


def main(argv=None):
    ap = argparse.ArgumentParser()
    ap.add_argument('cmd', choices=['batches', 'brief', 'check', 'sample', 'review-brief', 'check-review', 'plan', 'cost', 'capacity', 'do-groups', 'deliver-brief', 'result', 'route', 'routes', 'plan-brief', 'queue-ok', 'ticket-result'])
    ap.add_argument('args', nargs='*')
    ap.add_argument('--out'); ap.add_argument('--size', type=int, default=30); ap.add_argument('--max', type=int, default=0)
    ap.add_argument('--done'); ap.add_argument('--per-lane', type=int, default=4); ap.add_argument('--review')
    ap.add_argument('--key'); ap.add_argument('--move', type=int, default=0); ap.add_argument('--summary'); ap.add_argument('--index')
    ap.add_argument('--tickets', default=''); ap.add_argument('--urgent', action='store_true'); ap.add_argument('--mode', default='triage')
    ap.add_argument('--plans')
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
    if a.cmd == 'capacity':
        try:
            h = json.load(open(a.args[0]))
        except Exception as e:
            h = {}
        ok, why = capacity(h)
        print('ok=%d' % ok); print('why=' + why.replace('\n', ' ')[:400]); return 0
    if a.cmd == 'do-groups':
        only = {int(x) for x in re.findall(r'\d+', a.tickets)} or None
        ps = [] if a.plans else None
        gs, skipped = do_groups(json.load(open(a.args[0])), a.done, a.max, only, ps)
        if a.plans:   # the plan step's groups (#2035 r3): the Do tickets whose scope or Done when is missing, planned in this run
            pg = plan_groups(ps, a.max); os.makedirs(a.plans, exist_ok=True)
            for n, g in enumerate(pg):
                json.dump(g, open(os.path.join(a.plans, 'p%03d.json' % n), 'w'), ensure_ascii=False, indent=1)
            print('pmatrix=' + json.dumps(['%03d' % n for n in range(len(pg))]))
            print('pn=%d' % len(pg))
        os.makedirs(a.out, exist_ok=True)
        for n, g in enumerate(gs):
            json.dump(g, open(os.path.join(a.out, 'g%03d.json' % n), 'w'), ensure_ascii=False, indent=1)
        print('matrix=' + json.dumps(['%03d' % n for n in range(len(gs))]))
        print('n=%d' % len(gs))
        print('skipped=' + ', '.join('%d %s' % (c, w) for w, c in sorted(skipped.items())))
        return 0
    if a.cmd in ('route', 'routes'):
        try:
            h = json.load(open(a.args[0]))
        except Exception as e:
            h = {'_http': 'unreadable answer (%s)' % str(e)[:80]}
        code = a.args[2] if a.cmd == 'route' and len(a.args) > 2 else a.args[1] if a.cmd == 'routes' and len(a.args) > 1 else ''
        if code:   # the HTTP status curl wrote, said in the reason when there is no answer
            h['_http'] = 'no answer within the time limit (curl 000)' if code in ('000', '0') else 'HTTP ' + code
        if a.cmd == 'route':
            r, why = route(h, a.args[1], a.urgent)
            print('route=' + r); print('because=' + why.replace('\n', ' ')[:500]); return 0
        rs, ok = routes(h, a.mode)
        print('ok=%d' % ok)
        print('why=' + '; '.join('%s: %s' % (st, why) for st, (r, why) in rs.items() if r == 'wait').replace('\n', ' ')[:600])
        print('line=' + '; '.join('%s: route: %s, because %s' % (st, r, why) for st, (r, why) in rs.items()).replace('\n', ' ')[:1500])
        for st, (r, why) in rs.items():
            print('route_%s=%s' % (st, r))
        return 0
    if a.cmd == 'plan-brief':
        print(plan_brief(json.load(open(a.args[0])), a.key or '')); return 0
    if a.cmd == 'deliver-brief':
        print(deliver_brief(json.load(open(a.args[0])), a.key or '')); return 0
    if a.cmd == 'ticket-result':
        st, why = ticket_result(a.args[0], a.args[1], int(a.args[2]))
        print('status=' + st); print('why=' + why.replace('\n', ' '))
        if st == 'partial':
            print('rest=' + rest_of(a.args[1]).replace('\n', ' '))
        return 0
    if a.cmd == 'queue-ok':
        ok, why = queue_ok(a.args[0])
        print(('queue read: ' if ok else 'queue read unusable: ') + why); return 0 if ok else 1
    if a.cmd == 'result':
        st, line = result(a.args[0])
        print('status=' + st); print('line=' + line.replace('\n', ' ')); return 0


if __name__ == '__main__':
    sys.exit(main())
