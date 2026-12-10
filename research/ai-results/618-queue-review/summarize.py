#!/usr/bin/env python3
"""#618 step 2: the batch answers (q618-*.md beside this file) -> proposals.json and proposals.md for the CEO's review.

    python3 summarize.py

Checks coverage: every ticket of each chunk answered exactly once (groups' replaces, already_done, no_longer_needed, keep);
missing, doubled and foreign ids are listed, never silently fixed. Flags for the CEO: Jason's tickets proposed for anything
but keep or a group; a proposed Critical; exempt tickets (a release, Implementation/Confirmation, a Resolution waiting,
Critical) proposed for a group or withdrawal. Nothing is applied from here.
"""
import json, os, re, collections

HERE = os.path.dirname(os.path.abspath(__file__))


def parse(text):
    s = text[text.find('{'):text.rfind('}') + 1]
    try:
        return json.loads(s)
    except Exception:
        return None


def main():
    chunks = {c['job']: c for c in json.load(open(os.path.join(HERE, 'chunks.json')))}
    ex = {int(t['id']): t for t in json.load(open(os.path.join(HERE, 'queue-review-export.json')))['tickets']}
    out = {'groups': [], 'already_done': [], 'no_longer_needed': [], 'keep': [], 'problems': [], 'flags': []}
    seen = collections.Counter()
    for job, c in chunks.items():
        p = os.path.join(HERE, 'q618-%s.md' % job)
        if not os.path.exists(p):
            out['problems'].append('%s: no answer (%s)' % (job, 'error file' if os.path.exists(p.replace('.md', '.error.json')) else 'missing')); continue
        a = parse(open(p).read())
        if not a:
            out['problems'].append('%s: the answer isn\'t one JSON object (cut off?)' % job); continue
        mine = set(c['ids']); got = []
        for g in a.get('groups', []):
            g['job'] = job; g['replaces'] = [int(x) for x in g.get('replaces', [])]; got += g['replaces']; out['groups'].append(g)
        for k in ('already_done', 'no_longer_needed', 'keep'):
            for x in a.get(k, []):
                x['id'] = int(x['id']); x['job'] = job; got.append(x['id']); out[k].append(x)
        seen.update(got)
        missing = sorted(mine - set(got)); foreign = sorted(set(got) - mine)
        dup = sorted(i for i, n in collections.Counter(got).items() if n > 1)
        if missing: out['problems'].append('%s: not answered: %s' % (job, missing))
        if foreign: out['problems'].append('%s: ids not in its chunk: %s' % (job, foreign))
        if dup: out['problems'].append('%s: answered twice: %s' % (job, dup))
    jason = lambda t: bool(re.search(r'\bJason\b|Founder', (t.get('created_by') or '') + ' ' + ' '.join(h[1] + ' ' + h[2] for h in t.get('history') or [])))
    exempt = lambda t: (t.get('release') or '') != '' or t.get('stage_key') in ('implementation', 'confirmation') or (t.get('ticket') == 'resolution' and t.get('stage_key') == 'waiting') or t.get('level') == 'critical'
    for k in ('already_done', 'no_longer_needed'):
        for x in out[k]:
            t = ex.get(x['id'], {})
            if jason(t): out['flags'].append('#%d (%s) proposed %s: Jason created or ruled on it' % (x['id'], t.get('title', '')[:60], k))
            if exempt(t): out['flags'].append('#%d proposed %s but is exempt (release/stage/critical/Resolution)' % (x['id'], k))
    for g in out['groups']:
        if g.get('priority') == 'critical': out['flags'].append('Group "%s" proposed Critical (emails Jason): %s' % (g.get('title', '')[:70], g.get('priority_why', '')))
        for i in g['replaces']:
            if exempt(ex.get(i, {})): out['flags'].append('#%d is in group "%s" but is exempt (release/stage/critical/Resolution)' % (i, g.get('title', '')[:60]))
    json.dump(out, open(os.path.join(HERE, 'proposals.json'), 'w'), indent=1, ensure_ascii=False)
    n = len(ex); rep = sum(len(g['replaces']) for g in out['groups'])
    L = ['# #618 batch review: proposals for the CEO\'s review', '',
         'Batch msgbatch_012jVSqAjT7pMymPPnf75W2E (Opus 5.5), 13 jobs by area, over the live-read export of %d open tickets (run 48497277300). Nothing is applied until the CEO\'s review is recorded on #618.' % n, '',
         '**%d new consolidated tickets replacing %d; %d already done; %d no longer needed; %d kept as they are.** Answered: %d of %d.' % (len(out['groups']), rep, len(out['already_done']), len(out['no_longer_needed']), len(out['keep']), len(seen), n), '']
    L += ['## Problems (coverage)', ''] + (['- ' + p for p in out['problems']] or ['- none']) + ['']
    L += ['## Flags for the CEO', ''] + (['- ' + f for f in out['flags']] or ['- none']) + ['']
    L += ['## New consolidated tickets', '']
    for i, g in enumerate(sorted(out['groups'], key=lambda g: (['critical', 'urgent', 'due', 'routine'].index(g.get('priority', 'routine')) if g.get('priority') in ('critical', 'urgent', 'due', 'routine') else 9, -len(g['replaces']))), 1):
        L += ['### G%d. %s' % (i, g.get('title', '')), '',
              '- **Replaces:** %s%s' % (', '.join('#%d' % x for x in g['replaces']), ('; like actions elsewhere: ' + ', '.join('#%s' % x for x in g.get('cross_area') or [])) if g.get('cross_area') else ''),
              '- **Priority:** %s (%s)%s · **Tier** %s (%s) · **Owner:** %s' % (g.get('priority'), g.get('priority_why', ''), ' · due ' + g['due'] if g.get('due') else '', g.get('tier'), g.get('tier_why', ''), g.get('owner')),
              '- **Goal:** %s' % g.get('goal', ''), '- **Done when:** %s' % g.get('done_when', ''), '- **Brief:** %s' % g.get('brief', ''), '']
    L += ['## Already done (evidence)', ''] + ['- #%d %s: %s' % (x['id'], ex.get(x['id'], {}).get('title', '')[:80], x.get('evidence', '')) for x in out['already_done']] + ['']
    L += ['## No longer needed (why)', ''] + ['- #%d %s: %s' % (x['id'], ex.get(x['id'], {}).get('title', '')[:80], x.get('why', '')) for x in out['no_longer_needed']] + ['']
    L += ['## Kept as they are', ''] + ['- #%d %s: %s' % (x['id'], ex.get(x['id'], {}).get('title', '')[:70], x.get('why', '')) for x in out['keep']] + ['']
    open(os.path.join(HERE, 'proposals.md'), 'w').write('\n'.join(L))
    print('%d groups replacing %d; done %d; not needed %d; keep %d; answered %d/%d; problems %d; flags %d' % (len(out['groups']), rep, len(out['already_done']), len(out['no_longer_needed']), len(out['keep']), len(seen), n, len(out['problems']), len(out['flags'])))


if __name__ == '__main__':
    main()
