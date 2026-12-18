#!/usr/bin/env python3
"""A session's finished support task (#2263 r5f): appends {n, task, ticket, event: task_done, evidence, session} to releases/support-moves.json.
Refuses empty evidence; n is never reused. The site applies it on the push's ping (SupportRun::fromGit). Usage:
  support_move.py <task id> --ticket <support ticket id> --evidence "<what was checked and the proof>" --session "<call id>"
"""
import argparse, json, os, sys

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
FILE = os.path.join(os.path.dirname(__file__), '..', '..', 'releases', 'support-moves.json')
REL = 'releases/support-moves.json'


def add(path, task, ticket, evidence, session):
    if not evidence.strip():
        raise SystemExit('refused: a task is done with its evidence (what was checked and the proof)')
    if not session.strip():
        raise SystemExit('refused: name the session or call')
    d = json.load(open(path)) if os.path.exists(path) else {'moves': []}
    n = max([int(m.get('n', 0)) for m in d['moves']] + [0]) + 1
    d['moves'].append({'n': n, 'task': int(task), 'ticket': int(ticket), 'event': 'task_done', 'evidence': evidence.strip(), 'session': session.strip()})
    with open(path, 'w') as f:
        json.dump(d, f, indent=1)
        f.write('\n')
    return n


def add_event(d, event, work, evidence, session, go=None):
    """#2263 r5t: a move about a Work-queue ticket's release (event 'release_live', or 'verify' with go true/false). The support tickets made
    from that Work ticket follow it (SupportRun::onWork). Pure: edits d, returns n."""
    if event not in ('release_live', 'verify'):
        raise SystemExit('refused: event is release_live or verify')
    if not str(evidence).strip() or not str(session).strip():
        raise SystemExit('refused: a move carries its evidence and names its session')
    n = max([int(m.get('n', 0)) for m in d['moves']] + [0]) + 1
    m = {'n': n, 'event': event, 'work': int(work), 'evidence': str(evidence).strip(), 'session': str(session).strip()}
    if event == 'verify':
        m['go'] = bool(go)
    d['moves'].append(m)
    return n


def send_event(event, work, evidence, session, go=None, local=False):
    """Writes the move to releases/support-moves.json on main (one commit, retried when another push wins; as queue.py does), or the local file."""
    if local:
        d = json.load(open(FILE)) if os.path.exists(FILE) else {'moves': []}
        n = add_event(d, event, work, evidence, session, go)
        with open(FILE, 'w') as f:
            json.dump(d, f, indent=1); f.write('\n')
        return n
    import checkout
    old, checkout.REL = checkout.REL, REL
    old_norm, checkout.norm = checkout.norm, (lambda d: d if isinstance(d, dict) and isinstance(d.get('moves'), list) else {'moves': []})
    try:
        return checkout.commit_to_main(lambda d: add_event(d, event, work, evidence, session, go), 'Support move: %s on Work #%s (%s)' % (event, work, session[:40]))
    finally:
        checkout.REL, checkout.norm = old, old_norm


if __name__ == '__main__':
    a = argparse.ArgumentParser()
    a.add_argument('task'); a.add_argument('--ticket', required=True); a.add_argument('--evidence', default=''); a.add_argument('--session', default='')
    x = a.parse_args()
    print('move', add(FILE, x.task, x.ticket, x.evidence, x.session))
