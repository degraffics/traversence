#!/usr/bin/env python3
"""#735's live case (Jason's screenshot of the Work queue panel, 2026-12-17 ~12:48 UTC), taken from the records in git, for
live_735_test.php: the queue export of 12:44 (site-audit/results/build-requests.json at that commit) and every queue move since
2026-12-13 (releases/queue-moves.json at each of its commits, joined by move number): the PM's delivery plans and run ends (the
records the site's QueueTruth::pmNow reads), and the session-named moves of the 24 hours before 12:48 (what Rescues marks).

    python3 tools/queue-truth-tests/live_735_fixture.py <export commit> > tools/queue-truth-tests/live-735.json
Read only; needs main's history back to 2026-12-13 (git fetch --depth=6000 origin main).
"""
import json, re, subprocess, sys

AT = '2026-12-17T12:48:00Z'


def show(rev, path):
    return json.loads(subprocess.check_output(['git', 'show', '%s:%s' % (rev, path)]))


def main():
    rev = sys.argv[1]
    ex = show(rev, 'site-audit/results/build-requests.json')
    revs = subprocess.check_output(['git', 'log', '--format=%h', '--since=2026-12-13T00:00:00Z', '--until=' + AT, 'origin/main', '--', 'releases/queue-moves.json']).decode().split()
    moves = {}
    for r in revs:
        try:
            for m in show(r, 'releases/queue-moves.json')['moves']:
                moves.setdefault(m['n'], m)
        except Exception:
            pass
    L = [moves[n] for n in sorted(moves) if moves[n]['at'] <= AT]
    delivered, plans, session = {}, {}, []
    for m in L:
        rec = m.get('record') if isinstance(m.get('record'), dict) else {}
        b = rec.get('body', '') or ''
        i = m.get('id')
        at = m['at'].replace('T', ' ').rstrip('Z')
        if b.startswith('PM delivery (#2035): '):
            delivered[str(i)] = {'at': at, 'st': '', 'line': ''}
            plans.setdefault(str(i), at)
        else:
            x = re.match(r'^PM delivery run \d+: (\w+) · (.*?)(?: · cost \$[0-9.]+.*)?$', b, re.S)
            if x and str(i) in delivered:
                delivered[str(i)].update(st=x.group(1), line=x.group(2)[:120])
        if m['at'] > '2026-12-16T12:48:00Z' and re.search(r'\bsession_[0-9A-Za-z]{8,}', m.get('session', '')):
            session.append({'n': m['n'], 'at': at, 'task_id': i, 'session': m.get('session', '')[:80], 'new': 'new' in m})
    tickets = [{'id': r['id'], 'ticket': r.get('ticket') or 'work', 'stage': r.get('stage', ''), 'session': r.get('session', ''), 'rel': r.get('release', '')} for r in ex['requests']]
    out = {'at': AT, 'export_at': ex['at'], 'moves': [L[0]['n'], L[-1]['n']], 'tickets': tickets, 'delivered': delivered, 'plans': plans, 'session_moves': session}
    json.dump(out, sys.stdout, indent=0)
    sys.stdout.write('\n')


if __name__ == '__main__':
    main()
