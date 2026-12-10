#!/usr/bin/env python3
"""#618 release 2: the CEO's recorded review (queue move 1764) applied to the batch's proposals -> the apply plan.

    python3 tools/queue-review-tests/build_apply.py            # writes research/ai-results/618-queue-review/apply.json
    python3 tools/queue-review-tests/build_apply.py --check    # rebuilds in memory and fails if apply.json differs

The CEO's changes, as recorded on #618 (move 1764, 2026-12-10 07:53 UTC):
 (1) in-flight tickets anchor their group: no new ticket for it; the others consolidate into it (its plan, drafts and review
     stay); an in-flight ticket is never replaced, done or retired;
 (2) four overlaps merged into one group each (sign-in limiter, the privacy-check/Unstick loop, the payments checklist (Tier 5
     for the live switch), ClientOrders money);
 (3) the flags: kept open, accepted done with their cited release, Unstick/privacy children retired;
 (4) the rest as proposed: done only with its cited release (live in deliveries/releases/), retired as History, never deleted.
Nothing here is invented: every group's words come from the batch's proposals; a merged group takes its first group's words,
the highest level, the highest tier, the earliest due date and the union of the tickets it replaces.
"""
import glob, hashlib, json, os, sys

DOCS = os.path.normpath(os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', '..'))
HERE = os.path.join(DOCS, 'research', 'ai-results', '618-queue-review')
OUT = os.path.join(HERE, 'apply.json')

REVIEW_MOVE = 1764
INFLIGHT = [6, 10, 11, 22, 43, 47, 48, 370, 372, 373]
# (2): each merge names the tickets that identify its groups; the first group named gives the words
MERGES = [
    ('the sign-in limiter', [230, 312]),
    ('the privacy-check and Unstick loop', [590, 437, 476]),   # G1, G2, G3 (their leads)
    ('the payments checklist (Tier 5 for the live switch)', [429, 109]),
    ('the ClientOrders money fixes', [247, 238]),
]
KEEP_FLAGS = [201, 216, 187, 188, 189, 186, 218, 151, 153, 628]
DONE_ACCEPTED = {613: 446, 622: 452, 624: 455, 609: 476, 656: 469}
RETIRE_ACCEPTED = [336, 337, 351, 641, 371, 349, 672]
LEVELS = ['critical', 'urgent', 'due', 'routine']


def live_releases():
    out = {}
    for f in glob.glob(os.path.join(DOCS, 'deliveries', 'releases', '*.json')):
        try:
            d = json.load(open(f))
        except Exception:
            continue
        n = d.get('id') or d.get('number')
        if n is None:
            b = os.path.basename(f).split('-')
            n = b[3] if len(b) > 3 and b[3].isdigit() else None
        if n is not None and str(d.get('state', '')) == 'live':
            out[int(n)] = d.get('zip', '')
    return out


def build():
    d = json.load(open(os.path.join(HERE, 'proposals.json')))
    live = live_releases()
    groups = [dict(g) for g in d['groups']]
    problems = []
    # (2) merges
    merged = []
    for name, leads in MERGES:
        idx = []
        for l in leads:
            hit = [i for i, g in enumerate(groups) if g.get('lead') == l]
            if len(hit) != 1:
                raise SystemExit('merge %s: no single group led by #%d' % (name, l))
            idx.append(hit[0])
        first = groups[idx[0]]
        m = dict(first)
        m['replaces'] = sorted(set(x for i in idx for x in groups[i]['replaces']))
        m['priority'] = min((groups[i]['priority'] for i in idx), key=LEVELS.index)
        m['tier'] = max(int(groups[i]['tier']) for i in idx)
        dues = sorted(groups[i]['due'] for i in idx if groups[i].get('due'))
        m['due'] = dues[0] if dues else None
        m['merged'] = name
        merged.append((idx, m))
    drop = set(i for idx, _ in merged for i in idx)
    groups = [g for i, g in enumerate(groups) if i not in drop] + [m for _, m in merged]
    infl = set(INFLIGHT)
    keep = set(x['id'] for x in d['keep']) | set(KEEP_FLAGS)
    plan_groups = []
    for g in groups:
        rep = sorted(set(int(x) for x in g['replaces']))
        here = [x for x in rep if x in infl]
        anchor = min(here) if here else 0
        keep |= set(x for x in here if x != anchor)   # (1) a second in-flight ticket in a group is kept, never replaced
        rep = [x for x in rep if x not in infl or x == anchor]
        rep = [x for x in rep if x not in keep or x == anchor]
        e = {'replaces': rep}
        if anchor:
            e['anchor'] = anchor
        else:
            e.update({'title': g['title'], 'goal': g['goal'], 'done_when': g['done_when'], 'brief': g.get('brief', ''),
                      'level': g['priority'], 'level_why': g.get('priority_why', ''), 'tier': int(g['tier']),
                      'lane': g['owner'], 'lead': int(g['lead']) if g.get('lead') else (rep[0] if rep else 0), 'due': g.get('due') or ''})
        if g.get('merged'):
            e['merged'] = g['merged']
        if not rep and not anchor:
            problems.append('a group with nothing left to replace: ' + g['title'][:80])
            continue
        plan_groups.append(e)
    grouped = set(x for e in plan_groups for x in e['replaces']) | set(e.get('anchor', 0) for e in plan_groups)
    done, retire = [], []
    for x in d['already_done']:
        i = int(x['id'])
        if i in infl or i in grouped or i in KEEP_FLAGS:
            keep.add(i) if i not in grouped else None
            continue
        if i in RETIRE_ACCEPTED:
            retire.append({'id': i, 'why': 'An Unstick or privacy-check child: retired as the CEO accepted (queue move %d)' % REVIEW_MOVE})
            continue
        rel = DONE_ACCEPTED.get(i)
        ev = x.get('evidence', '')
        if rel is None:
            import re
            m = re.search(r'release #(\d+)', ev, re.I)
            rel = int(m.group(1)) if m else None
        if rel is None or rel not in live:
            problems.append('#%d proposed done but its cited release is %s: kept' % (i, ('#%d, not live' % rel) if rel else 'not named'))
            keep.add(i)
            continue
        ev = ev if ('#%d' % rel) in ev else 'Release #%d (live)%s' % (rel, (': ' + ev) if ev else '')
        done.append({'id': i, 'evidence': ev[:200]})
    for x in d['no_longer_needed']:
        i = int(x['id'])
        if i in infl or i in grouped or i in KEEP_FLAGS:
            if i not in grouped:
                keep.add(i)
            continue
        retire.append({'id': i, 'why': (x.get('why') or 'No longer needed')[:220]})
    closing = grouped | set(x['id'] for x in done) | set(x['id'] for x in retire)
    keep = sorted((keep - closing) | (infl - closing))
    p = {
        'key': '618-r2', 'ticket': 618, 'review_move': REVIEW_MOVE,
        'source': 'research/ai-results/618-queue-review/proposals.json (batch msgbatch_012jVSqAjT7pMymPPnf75W2E) with the CEO\'s changes (queue move %d)' % REVIEW_MOVE,
        'groups': plan_groups, 'done': sorted(done, key=lambda x: x['id']), 'retire': sorted(retire, key=lambda x: x['id']), 'keep': keep,
        'problems': problems,
    }
    anchored = sum(1 for e in plan_groups if e.get('anchor'))
    p['expect'] = {
        'new': len(plan_groups) - anchored, 'anchored': anchored,
        'consolidated': sum(len([x for x in e['replaces'] if x != e.get('anchor')]) for e in plan_groups),
        'done': len(p['done']), 'retired': len(p['retire']), 'kept': len(keep),
        'tickets': len(set(x for e in plan_groups for x in e['replaces']) | set(e.get('anchor', 0) for e in plan_groups) - {0}) + len(p['done']) + len(p['retire']) + len(keep),
    }
    return p


def main():
    p = build()
    text = json.dumps(p, indent=1, ensure_ascii=False) + '\n'
    if '--check' in sys.argv:
        old = open(OUT).read() if os.path.exists(OUT) else ''
        if old != text:
            raise SystemExit('apply.json differs from the review applied to the proposals: rebuild it')
        print('apply.json matches; sha1', hashlib.sha1(text.encode()).hexdigest())
        return
    open(OUT, 'w').write(text)
    print(json.dumps(p['expect']), 'problems:', len(p['problems']))
    for x in p['problems']:
        print(' -', x)
    print('sha1', hashlib.sha1(text.encode()).hexdigest())


if __name__ == '__main__':
    main()
