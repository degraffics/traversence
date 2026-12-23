#!/usr/bin/env python3
"""A session's finished support task (#2263 r5f): appends {n, task, ticket, event: task_done, evidence, session} to releases/support-moves.json.
Refuses empty evidence; n is never reused. The site applies it on the push's ping (SupportRun::fromGit). Usage:
  support_move.py <task id> --ticket <support ticket id> --evidence "<what was checked and the proof>" --session "<call id>"
  support_move.py cannot <task id> --ticket <support ticket id> --why "<why, and what it needs>" --session "<call id>"
A "cannot" (Jason, 2026-12-23: every task gets a response, no dead ends) hands the task to its next owner (SupportRun::onCannot).
The return contract (#2263 Release A; decisions/0184 §5's note of 2026-12-23), committed to main at once (n is taken on main's copy, never reused):
  support_move.py result <task id> --ticket <id> --outcome done|nogo|question --evidence "<proof>" [--actions '<JSON list>']
                  [--to "<owner>" --question "<the one question>"] --session "<call id>" [--local]
Actions (each applied or refused on the ticket's thread by SupportRun::applyActions): set_field (done_when|tier, with a cite), ruling,
task_add, task_withdraw, task_done, move, reply, release, question (#2263 A2: a task stops with one question to a named owner, no task
made). The done and cannot forms above keep working.
The run's start (#2263 A2), sent by support-task.yml's first step, committed to main at once: the site shows the task Running only then:
  support_move.py started <task id> --ticket <id> --call <call id> --run <Actions run id> [--local]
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


ACTION_TYPES = ('set_field', 'ruling', 'task_add', 'task_withdraw', 'task_done', 'move', 'reply', 'release', 'question')
OUTCOMES = ('done', 'nogo', 'question')


def check_actions(actions):
    """The typed actions as the site's applier takes them; a malformed one is refused here, before it is sent."""
    if not isinstance(actions, list):
        raise SystemExit('refused: --actions is a JSON list of actions')
    for a in actions:
        if not isinstance(a, dict) or a.get('type') not in ACTION_TYPES:
            raise SystemExit('refused: each action has a type: ' + ', '.join(ACTION_TYPES))
        if a['type'] == 'set_field' and (a.get('field') not in ('done_when', 'tier') or not str(a.get('cite', '')).strip()):
            raise SystemExit('refused: set_field sets done_when or tier, with its cite')
    return actions


def add_result(d, task, ticket, outcome, evidence, session, actions=None, to='', question=''):
    """#2263 Release A: one result move {n, task, ticket, event: result, outcome, evidence, actions, session[, to, question]}. Pure: edits d, returns n."""
    if outcome not in OUTCOMES:
        raise SystemExit('refused: the outcome is done, nogo or question')
    if not str(evidence).strip():
        raise SystemExit('refused: a result carries its evidence (what was checked and the proof)')
    if not str(session).strip():
        raise SystemExit('refused: name the session or call')
    if outcome == 'question' and (not str(to).strip() or not str(question).strip()):
        raise SystemExit('refused: a question names its one owner (--to) and asks one question (--question)')
    n = max([int(m.get('n', 0)) for m in d['moves']] + [0]) + 1
    m = {'n': n, 'task': int(task), 'ticket': int(ticket), 'event': 'result', 'outcome': outcome, 'evidence': str(evidence).strip(),
         'actions': check_actions(actions or []), 'session': str(session).strip()}
    if outcome == 'question':
        m['to'], m['question'] = str(to).strip(), str(question).strip()
    d['moves'].append(m)
    return n


def send_result(task, ticket, outcome, evidence, session, actions=None, to='', question='', local=False):
    """The result, written to releases/support-moves.json on main (one commit, retried when another push wins), or the local file."""
    if local:
        d = json.load(open(FILE)) if os.path.exists(FILE) else {'moves': []}
        n = add_result(d, task, ticket, outcome, evidence, session, actions, to, question)
        with open(FILE, 'w') as f:
            json.dump(d, f, indent=1); f.write('\n')
        return n
    import checkout
    old, checkout.REL = checkout.REL, REL
    old_norm, checkout.norm = checkout.norm, (lambda d: d if isinstance(d, dict) and isinstance(d.get('moves'), list) else {'moves': []})
    try:
        return checkout.commit_to_main(lambda d: add_result(d, task, ticket, outcome, evidence, session, actions, to, question),
                                       'Support move: task %s %s (%s)' % (task, outcome, str(session)[:40]))
    finally:
        checkout.REL, checkout.norm = old, old_norm


def add_started(d, task, ticket, call, run):
    """#2263 A2: the run confirmed its start {n, task, ticket, event: started, call, run, evidence, session}. Pure: edits d, returns n."""
    call, run = str(call).strip(), str(run).strip()
    if not call or not run:
        raise SystemExit('refused: a start names its call (--call) and its run (--run)')
    n = max([int(m.get('n', 0)) for m in d['moves']] + [0]) + 1
    d['moves'].append({'n': n, 'task': int(task), 'ticket': int(ticket), 'event': 'started', 'call': call, 'run': run,
                       'evidence': 'Actions run %s started (call %s)' % (run, call), 'session': call})
    return n


def send_started(task, ticket, call, run, local=False):
    """The start, written to releases/support-moves.json on main (one commit, retried when another push wins), or the local file."""
    if local:
        d = json.load(open(FILE)) if os.path.exists(FILE) else {'moves': []}
        n = add_started(d, task, ticket, call, run)
        with open(FILE, 'w') as f:
            json.dump(d, f, indent=1); f.write('\n')
        return n
    import checkout
    old, checkout.REL = checkout.REL, REL
    old_norm, checkout.norm = checkout.norm, (lambda d: d if isinstance(d, dict) and isinstance(d.get('moves'), list) else {'moves': []})
    try:
        return checkout.commit_to_main(lambda d: add_started(d, task, ticket, call, run), 'Support move: task %s started (%s)' % (task, str(call)[:40]))
    finally:
        checkout.REL, checkout.norm = old, old_norm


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
    if len(sys.argv) > 1 and sys.argv[1] == 'result':
        a = argparse.ArgumentParser(prog='support_move.py result')
        a.add_argument('task'); a.add_argument('--ticket', required=True); a.add_argument('--outcome', required=True, choices=OUTCOMES)
        a.add_argument('--evidence', default=''); a.add_argument('--actions', default='[]'); a.add_argument('--to', default=''); a.add_argument('--question', default='')
        a.add_argument('--session', default=''); a.add_argument('--local', action='store_true')
        x = a.parse_args(sys.argv[2:])
        try:
            acts = json.loads(x.actions or '[]')
        except ValueError as e:
            raise SystemExit('refused: --actions is not JSON (%s)' % e)
        print('move', send_result(x.task, x.ticket, x.outcome, x.evidence, x.session, acts, x.to, x.question, local=x.local))
        sys.exit(0)
    if len(sys.argv) > 1 and sys.argv[1] == 'started':
        a = argparse.ArgumentParser(prog='support_move.py started')
        a.add_argument('task'); a.add_argument('--ticket', required=True); a.add_argument('--call', default=''); a.add_argument('--run', default='')
        a.add_argument('--local', action='store_true')
        x = a.parse_args(sys.argv[2:])
        print('move', send_started(x.task, x.ticket, x.call, x.run, local=x.local))
        sys.exit(0)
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
