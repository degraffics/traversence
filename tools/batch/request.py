#!/usr/bin/env python3
"""Ask the live site to run a jobs file through its own Batch lane (BatchRun, #286; trigger #2263, Jason 2026-12-18).

    python3 tools/batch/request.py <jobs.jsonl path on main> --ticket <Work ticket> --max-usd <limit> [--by "<session or role>"]

Appends {n, at, jobs, ticket, max_usd, by} to releases/batch-requests.json. Commit it to main (a claude/ branch PR); the site's
batch_tick reads main (DocsRepo's 10-minute copy) and sends each new request once through BatchRun::submit, the same month cap,
hold, duplicate check and ticket records as every batch; a refusal is said once on the ticket as an incident. A session's own key is
refused by its organization's network policy (move 20574), so sessions use this, not batch.py submit. The answers land in
research/ai-results/<name>/ on main and a "result" on the ticket.
"""
import argparse, datetime, json, os, sys

ROOT = os.path.normpath(os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', '..'))
FILE = os.path.join(ROOT, 'releases', 'batch-requests.json')


def add(path, jobs, ticket, max_usd, by, root=ROOT):
    if not jobs.endswith('.jsonl') or '..' in jobs.split('/'):
        raise SystemExit('refused: name the jobs file as its path on main (a .jsonl file). Next: commit the jobs file first.')
    if not os.path.isfile(os.path.join(root, jobs)):
        raise SystemExit('refused: %s is not in this working tree. Next: commit it with this request.' % jobs)
    if ticket < 1:
        raise SystemExit('refused: a batch runs on its ticket (--ticket). Next: name the Work ticket.')
    if not (0 < max_usd <= 50):
        raise SystemExit('refused: --max-usd is more than 0 and at most 50 (AuditClock::BATCH_MAX_USD).')
    d = json.load(open(path)) if os.path.exists(path) else {'requests': []}
    n = max([int(r.get('n', 0)) for r in d['requests']] + [0]) + 1
    at = datetime.datetime.now(datetime.timezone.utc).strftime('%Y-%m-%dT%H:%M:%SZ')
    d['requests'].append({'n': n, 'at': at, 'jobs': jobs, 'ticket': ticket, 'max_usd': round(max_usd, 2), 'by': by.strip() or 'a session'})
    with open(path, 'w') as f:
        json.dump(d, f, indent=1)
        f.write('\n')
    return n


if __name__ == '__main__':
    ap = argparse.ArgumentParser()
    ap.add_argument('jobs'); ap.add_argument('--ticket', type=int, required=True); ap.add_argument('--max-usd', type=float, required=True)
    ap.add_argument('--by', default=os.environ.get('QUEUE_AS', ''))
    a = ap.parse_args()
    n = add(FILE, a.jobs, a.ticket, a.max_usd, a.by)
    print('Request %d added to releases/batch-requests.json. Next: commit and merge to main; the site sends it within about 11 minutes.' % n)
