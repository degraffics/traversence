#!/usr/bin/env python3
"""A session's finished support task (#2263 r5f): appends {n, task, ticket, event: task_done, evidence, session} to releases/support-moves.json.
Refuses empty evidence; n is never reused. The site applies it on the push's ping (SupportRun::fromGit). Usage:
  support_move.py <task id> --ticket <support ticket id> --evidence "<what was checked and the proof>" --session "<call id>"
  support_move.py cannot <task id> --ticket <support ticket id> --why "<why, and what it needs>" --session "<call id>"
A "cannot" (Jason, 2026-12-23: every task gets a response, no dead ends) hands the task to its next owner (SupportRun::onCannot).
"""
import argparse, json, os, sys

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
FILE = os.path.join(os.path.dirname(__file__), '..', '..', 'releases', 'support-moves.json')
REL = 'releases/support-moves.json'


def add_cannot(path, task, ticket, why, session):
    if len(why.strip()) < 10:
        raise SystemExit('refused: say why it cannot be done and what it needs (at least a few words)')
    if not session.strip():
        raise SystemExit('refused: name the session or call')
    d = json.load(open(path)) if os.path.exists(path) else {'moves': []}
    n = max([int(m.get('n', 0)) for m in d['moves']] + [0]) + 1
    d['moves'].append({'n': n, 'task': int(task), 'ticket': int(ticket), 'event': 'cannot', 'why': why.strip(), 'evidence': why.strip(), 'session': session.strip()})
    with open(path, 'w') as f:
        json.dump(d, f, indent=1)
        f.write('\n')
    return n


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
    if len(sys.argv) > 1 and sys.argv[1] == 'cannot':
        a = argparse.ArgumentParser(prog='support_move.py cannot')
        a.add_argument('task'); a.add_argument('--ticket', required=True); a.add_argument('--why', default=''); a.add_argument('--session', default='')
        x = a.parse_args(sys.argv[2:])
        print('move', add_cannot(FILE, x.task, x.ticket, x.why, x.session))
        sys.exit(0)
    a = argparse.ArgumentParser()
    a.add_argument('task'); a.add_argument('--ticket', required=True); a.add_argument('--evidence', default=''); a.add_argument('--session', default='')
    x = a.parse_args()
    print('move', add(FILE, x.task, x.ticket, x.evidence, x.session))
