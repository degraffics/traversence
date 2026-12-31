#!/usr/bin/env python3
"""A workflow run's record on the support queue (support move 494, sm-runs-to-support; decisions/0184: the support queue is the only lane).
pm-run, pm-task and run-failures wrote their run records to the Work queue (queue.py record <id> <kind>, releases/queue-moves.json). They
write them here instead, with the same information, on the support ticket of the Work ticket they are about (support_move.find --work);
a Work ticket with none yet gets one opened through the session door (key sm-work-<id>, linked by its work field, never a second).
The Work queue's history stays where it is (R3: replaced in place, nothing dropped). Usage (queue.py record's arguments, so a call moves as is):
  run_record.py record <Work id> <start|end|decision|question|answer|files|release|result|outcome|incident> --note "…"
                [--as "<Role> (<run>)"] [--role <role>] [--link <url>]... [--context <k>] [--cost <usd>] [--local]
  run_record.py batch <moves.json> [--as "…"] [--local]   # batch.py's deferred moves: each record a support record (its cost kept on it);
                # a spend (the money line) and any move that is not a record still go to queue.py batch
Who: --as, else QUEUE_AS, else "<workflow> (run <GITHUB_RUN_ID>)": the role before " (", the session inside it. Prints "Move <n> …" as
queue.py did, so a caller that reads the number keeps working (the number is now the support move's).
The readers (Release & QA's No-go, move 1210): work_moves / merged_moves give support moves in the Work queue's shape after its history, so
triage.py taken, plan-take, do-groups and ticket-result, and land.py call_zip, see a run record here and a session's start/end on a Work
ticket's support ticket (a take and a free) as they saw queue.py's.
A known gap (#3083, the builder context guard, once merged): a Builder role's build records (start, decision, action, files, release) must
carry --context <k>. A workflow run's builder (pm-run's "Builder (pm-run N, group G)") has no session context to read: run_record passes
--context (and batch's context_k) on when given and invents none, so after #3083 such a record needs the guard to exempt workflow runs or
the caller to pass the call's context.
"""
import argparse, json, os, subprocess, sys

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import support_move   # noqa: E402

QUEUE_KINDS = ('start', 'end', 'decision', 'question', 'answer', 'files', 'release', 'result', 'outcome', 'incident')   # queue.py RECORDS
KIND_MAP = {'outcome': ('result', 'Outcome'), 'incident': ('result', 'Incident')}   # the two the support thread has no kind for


def who(as_=''):
    """(role, session) from --as / QUEUE_AS ("Project Manager (pm-run 123)"), else the workflow's run."""
    s = (as_ or os.environ.get('QUEUE_AS') or '').strip()
    if not s:
        wf, run = os.environ.get('GITHUB_WORKFLOW') or 'workflow', os.environ.get('GITHUB_RUN_ID') or ''
        return wf[:40], ('%s (run %s)' % (wf, run) if run else wf)[:80]
    if ' (' in s and s.endswith(')'):
        role, inner = s.split(' (', 1)
        return role.strip()[:40] or 'system', inner[:-1].strip()[:80] or s[:80]
    return s[:40], s[:80]


def ticket_key(d, work, role, session):
    """The support ticket's key for a Work ticket: the one linked to it, else sm-work-<id>, opened now (pure: edits d)."""
    got = support_move.find(d, work=int(work))
    if got:
        return got[0][1]
    key = 'sm-work-%d' % int(work)
    if any(m.get('event') == 'new' and m.get('key') == key for m in d.get('moves') or []):
        return key
    support_move.add_new(d, 'Work #%d: its run records (pm-run, pm-task, run-failures)' % int(work),
                         'The run records of Work-queue ticket #%d, written by the pm-run, pm-task and run-failures workflows. Since '
                         'decisions/0184 (2026-12-18) the support queue is the only lane, so they land on this thread (support move 494); '
                         "the Work ticket's earlier records stay in releases/queue-moves.json." % int(work),
                         'machinery', 'config/control', role, session, key=key, work=int(work))
    return key


def add_run_record(d, work, kind, note, as_='', role='', links=None, context=None, cost=None):
    """One run record {event: record, key, kind, note, role, session, …} on the Work ticket's support ticket. Pure: edits d, returns (n, key)."""
    if kind not in QUEUE_KINDS:
        raise SystemExit('refused: a run record is one of ' + ', '.join(QUEUE_KINDS))
    if not int(work or 0):
        raise SystemExit('refused: a run record names its Work ticket')
    r, session = who(as_)
    role = (role or '').strip() or r
    k, word = KIND_MAP.get(kind, (kind, ''))
    if word and str(note).strip():
        note = '%s: %s' % (word, str(note).strip())
    key = ticket_key(d, work, role, session)
    n = support_move.add_record(d, k, note, role, session, key=key, links=links, context=context, cost=cost)
    for m in d['moves']:
        if m.get('n') == n:
            m['work'] = int(work)   # the Work ticket it is about, kept as queue.py's record had it
            m['as'] = ((as_ or os.environ.get('QUEUE_AS') or '').strip() or session)[:120]   # queue.py's session string, which the readers match (#2061 r2e)
    return n, key


# ---- The readers (Release & QA's No-go, move 1210): the runs' guards read support moves first, the Work queue's history after ----------

def work_moves(sd):
    """Support moves as the Work queue's move shape, for the readers that guard the runs (triage.taken, plan_take, asked_in; land.call_zip):
    - a run record (run_record.py: work on it) -> {id: <Work id>, session: <its --as>, record: {kind, body, role}};
    - a session's start on a support ticket linked to a Work ticket (new's work, by key or ticket number) -> {id, take: True, session};
      its end -> {id, free: True, session}: a ticket a session took through the support door reads as taken.
    Each keeps support: <n>. Pure; sd is support-moves.json's dict (or its list of moves)."""
    ms = (sd.get('moves') if isinstance(sd, dict) else sd) or []
    by_key = {m.get('key'): int(m['work']) for m in ms if isinstance(m, dict) and m.get('event') == 'new' and m.get('key') and str(m.get('work') or '').isdigit() and int(m['work'])}
    by_ticket = {}
    if by_key:
        try:
            import support_gates
            for k, w in by_key.items():
                for i in support_gates.linked(ms, '', k)[0]:
                    if str(i).isdigit():
                        by_ticket[int(i)] = w
        except Exception:
            pass
    out = []
    for m in ms:
        if not isinstance(m, dict) or m.get('event') != 'record':
            continue
        sess = str(m.get('session') or '')
        if str(m.get('work') or '').isdigit() and int(m['work']):
            out.append({'id': int(m['work']), 'session': str(m.get('as') or ('%s (%s)' % (m.get('role'), sess) if m.get('role') and m.get('role') != sess else sess)),
                        'record': {'kind': m.get('kind'), 'body': m.get('note') or '', 'role': m.get('role') or ''}, 'support': m.get('n')})
            continue
        w = by_key.get(m.get('key')) or by_ticket.get(int(m['ticket']) if str(m.get('ticket') or '').isdigit() else 0)
        if w and m.get('kind') in ('start', 'end'):
            out.append({'id': w, ('take' if m['kind'] == 'start' else 'free'): True, 'session': sess, 'support': m.get('n')})
    return out


def merged_moves(queue_moves, support):
    """The Work queue's moves (its history, R3) then the support moves as work_moves gives them (newer: since 0184 the records land
    there), so a last take or free wins as before. queue_moves: queue-moves.json's dict or list; support: support-moves.json's dict or list."""
    q = (queue_moves.get('moves') if isinstance(queue_moves, dict) else queue_moves) or []
    return list(q) + work_moves(support or [])


def load_json(path):
    try:
        return json.load(open(path)) if path else None
    except Exception:
        return None


def support_beside(queue_path):
    """support-moves.json beside a releases/queue-moves.json path ('' for another file, such as a copy made from main)."""
    return os.path.join(os.path.dirname(queue_path), 'support-moves.json') if os.path.basename(str(queue_path or '')) == 'queue-moves.json' else ''


def batch_moves(d, ms, as_=''):
    """batch.py's deferred moves: each {id, record: {kind, body, role}} a support record; returns ([n…], the moves that are not records)."""
    ns, rest = [], []
    for m in ms:
        rec = m.get('record') if isinstance(m, dict) else None
        if isinstance(rec, dict) and m.get('id'):
            sess = str(m.get('session') or '').strip()
            sp = m.get('spend') if isinstance(m.get('spend'), dict) else None
            cost = rec.get('cost_usd') if rec.get('cost_usd') is not None else (sp or {}).get('usd')
            n, _ = add_run_record(d, m['id'], rec.get('kind') or 'result', rec.get('body') or '', as_ or ('%s (%s)' % (rec.get('role') or 'system', sess) if sess else ''),
                                  rec.get('role') or '', None, rec.get('context_k'), cost)
            ns.append(n)
            if sp:   # the money line's spend stays where the site counts it (the Work queue's spend moves), the record without it
                rest.append({k: v for k, v in m.items() if k != 'record'})
        else:
            rest.append(m)
    return ns, rest


def main(argv):
    if argv[:1] == ['batch']:
        a = argparse.ArgumentParser(prog='run_record.py batch')
        a.add_argument('file'); a.add_argument('--as', dest='as_', default=''); a.add_argument('--local', action='store_true')
        x = a.parse_args(argv[1:])
        ms = json.load(open(x.file))
        _, rest = batch_moves({'moves': []}, ms, x.as_)   # a dry pass: which moves are not records
        if any(isinstance(m, dict) and isinstance(m.get('record'), dict) and m.get('id') for m in ms):
            ns = support_move.send(lambda d: batch_moves(d, ms, x.as_)[0], 'Support move: run records (batch)', x.local)
            print('Move %s: %d run records on the support queue' % (ns[-1] if ns else '?', len(ns)))
        if rest:   # not a record (a ticket's state): it stays the Work queue's
            p = x.file + '.rest.json'
            json.dump(rest, open(p, 'w'), indent=1)
            q = [sys.executable, os.path.join(os.path.dirname(os.path.abspath(__file__)), 'queue.py'), 'batch', p] + (['--local'] if x.local else [])
            return subprocess.run(q).returncode
        return 0
    if argv[:1] != ['record']:
        raise SystemExit(__doc__)
    a = argparse.ArgumentParser(prog='run_record.py record')
    a.add_argument('work', type=int); a.add_argument('kind', choices=QUEUE_KINDS); a.add_argument('--note', default='')
    a.add_argument('--as', dest='as_', default=''); a.add_argument('--role', default=''); a.add_argument('--link', action='append', default=[])
    a.add_argument('--context', type=int); a.add_argument('--cost', type=float); a.add_argument('--local', action='store_true')
    x = a.parse_args(argv[1:])
    n, key = support_move.send(lambda d: add_run_record(d, x.work, x.kind, x.note, x.as_, x.role, x.link, x.context, x.cost),
                               'Support move: run record, Work #%d %s (%s)' % (x.work, x.kind, who(x.as_)[1][:40]), x.local)
    print('Move %s on support ticket %s (Work #%d, %s)%s' % (n, key, x.work, x.kind, ' in the working copy (--local)' if x.local else ' on main'))
    return 0


if __name__ == '__main__':
    sys.exit(main(sys.argv[1:]))
