#!/usr/bin/env python3
"""A session's finished support task (#2263 r5f): appends {n, task, ticket, event: task_done, evidence, session} to releases/support-moves.json.
Refuses empty evidence; n is never reused. The site applies it on the push's ping (SupportRun::fromGit). Usage:
  support_move.py <task id> --ticket <support ticket id> --evidence "<what was checked and the proof>" --session "<call id>"
"""
import argparse, json, os, sys

FILE = os.path.join(os.path.dirname(__file__), '..', '..', 'releases', 'support-moves.json')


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


if __name__ == '__main__':
    a = argparse.ArgumentParser()
    a.add_argument('task'); a.add_argument('--ticket', required=True); a.add_argument('--evidence', default=''); a.add_argument('--session', default='')
    x = a.parse_args()
    print('move', add(FILE, x.task, x.ticket, x.evidence, x.session))
