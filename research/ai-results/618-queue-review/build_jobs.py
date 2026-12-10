#!/usr/bin/env python3
"""#618 (item 10, step 2): the batch review of every open Work-queue ticket -> jobs.jsonl for tools/batch/batch.py.

    python3 build_jobs.py <queue-review-export.json> [--per 110]     # writes jobs.jsonl and chunks.json beside this file

Input: live-read's `queue-review` export (tools/page-audit/live-read-queue.mjs, deep): each open ticket's words, creator,
stage, level, owner, lane and its History (the logbook's newest 100 lines), plus the site's release records.
One job per chunk of tickets in one area (an area larger than --per is split by id into parts of about equal size); every job also carries the index of
all open tickets (id, area, title) so a group can name a like ticket in another area. Every ticket is answered exactly
once: in a group's "replaces", "already_done" (with evidence), "no_longer_needed" (with why) or "keep" (with why).
Nothing is applied from the answer: the CEO reviews it first (#618 step 3), then code applies the reviewed moves.
"""
import argparse, collections, json, os, re

HERE = os.path.dirname(os.path.abspath(__file__))
MODEL = 'claude-opus-5-5'
LANES = ['project-manager', 'customer-service-manager', 'accounting-manager', 'editorial-director', 'marketing-director',
         'sales-director', 'release-qa-lead']   # TeamRoster::LANES less the retired it-manager (RETIRED_LANES: it-manager -> release-qa-lead)

SYSTEM = """You are the Project Manager's reviewer for Traversence's Work queue (ticket #618, item 10: "One organized queue: review,
consolidate, retire"; Jason, 2026-12-09: "every one needs to be reviewed, slotted as under review and then once a new ticket
consolidating like actions gets a new ticket issued in proper priority and the old tickets should be phased out").
You propose; nothing you write is applied until the CEO reviews it. Use only what the tickets, their History and the release
list say. Never invent numbers, dates, thresholds or facts: where a bound is needed, write "a Thresholds setting, suggested
for Tier 4 on #618". Words: plain, short, no marketing.

What is set (cite, don't re-derive):
- Priority levels (item 8, live as release #476, QueueTruth): critical = live harm, money or the site down (starts at once,
  emails Jason: use it only with that reason stated); urgent = today; due = by its due date (give the date only if a ticket
  already has one); routine = oldest first. A ticket's current level is a hint, not a ruling: about 300 were mapped from an
  old "P1" to urgent in bulk, so re-judge urgency from the words.
- Tiers (decisions/0180 §1): 1-2 routine and standard work (specialists); 3 lane managers' triage, multi-file or cross-lane;
  4 executive review, always when it touches a high-risk territory (money, major data changes, public addresses, tribal
  nations' land, privacy, the mission's boundaries, a deadlock); 5 a Founder ruling (new policy, a rule change, real money,
  an irreversible act). Owner by tier: the lane (role) that does the work, one of: """ + ', '.join(LANES) + """.
- Launch first (R5): until the Launch Checklist is complete a ticket names the checklist item, live harm, the revenue goal or
  the money it protects; otherwise it is logged, not built.
- R3: build on what's there; a ticket whose work a live release already did is "already done" only with evidence (the
  release's name or number and state from the release list, or a History line saying so).
- Exempt from the review's pause, and so normally "keep" unless clearly done: a ticket with a release named, at
  Implementation or Confirmation, a Resolution at "waiting" (Jason's ruling pending), or level critical.
- A ticket Jason created or ruled on (created_by or History naming Jason or the Founder) is never "no_longer_needed" by you:
  put it in a group or "keep", and say "Jason's" in the why.

Group like actions: tickets asking for the same outcome, overlapping fixes to the same page, code or process, a parent and
its near-duplicate children, repeated asks. A group becomes ONE new consolidated ticket. Don't force groups: a ticket with
no like action is "keep". A group needs at least two tickets, or one ticket whose words need a real goal and Done when.

Answer with ONE JSON object and nothing else:
{"area": "<the area>",
 "groups": [{"title": "<new ticket's title, an outcome, under 120 characters>", "goal": "<the Launch Checklist item, live harm,
   revenue goal or money it protects; else the goal it serves>", "done_when": "<checkable: what is true when it's done>",
   "brief": "<2-4 sentences: what to build or change, citing the decisions or files the tickets name>",
   "priority": "critical|urgent|due|routine", "priority_why": "<one line>", "due": "<YYYY-MM-DD only if a replaced ticket has
   it, else null>", "tier": 1-5, "tier_why": "<one line; name the territory if any>", "owner": "<lane>",
   "replaces": [<ids>], "lead": <the replaced id whose History matters most>, "cross_area": [<ids NOT in this chunk
   (the index), like actions for the CEO to join to this group>]}],
 "already_done": [{"id": <id>, "evidence": "<release #/name and state, or the History line>"}],
 "no_longer_needed": [{"id": <id>, "why": "<one line: superseded by what, or why it no longer applies>"}],
 "keep": [{"id": <id>, "why": "<one line: exempt (which), unique, or Jason's>"}]}
Every ticket id in THIS chunk appears exactly once across replaces, already_done, no_longer_needed and keep. Never list an
id from the index that isn't in this chunk in those four; name it only in cross_area."""


def hist(t, n=14):
    h, last = [], None
    for x in t.get('history') or []:   # a repeated line (the drain's "held at Planning" every hour) once, with its count
        w = re.sub(r'^Task #\d+ ', '', x[2])
        if h and w == last:
            h[-1] = [h[-1][0], h[-1][1], h[-1][2] + ' (again)'] if not h[-1][2].endswith('(again)') else h[-1]
            continue
        h.append(x); last = w
    keep = h[:2] + (['…'] if len(h) > n else []) + h[-(n - 2):] if len(h) > n else h
    out = []
    for x in keep:
        if x == '…':
            out.append('  …'); continue
        w = re.sub(r'^Task #\d+ ', '', x[2])
        out.append('  %s %s: %s' % (x[0][:16], x[1][:40], w))
    return out


def card(t):
    f = lambda k: str(t.get(k) or '').strip()
    lines = ['#%d [%s] %s' % (t['id'], f('area') or '?', f('title') or f('what'))]
    meta = ['type ' + (f('ticket') or 'work'), 'stage ' + (f('stage_key') or f('stage')), 'level ' + f('level')]
    for k, lab in (('due', 'due'), ('lane', 'lane'), ('owner', 'owner'), ('release', 'release'), ('session', 'worked by'),
                   ('asked_by', 'asked by'), ('created_by', 'created by'), ('created_at', 'created'), ('tier', 'tier'), ('parent', 'parent')):
        if f(k):
            meta.append('%s %s' % (lab, f(k)))
    lines.append('  ' + ' · '.join(meta))
    for k, lab in (('what', 'What'), ('why', 'Why'), ('goal', 'Goal'), ('done_when', 'Done when'), ('in_scope', 'Scope'),
                   ('source', 'Source'), ('hold', 'Held'), ('status', 'Status'), ('sub', 'Note')):
        v = f(k)
        if v and not (k == 'what' and v == f('title')):
            lines.append('  %s: %s' % (lab, v[:700]))
    hs = hist(t)
    if hs:
        lines.append('  History (%d lines%s):' % (t.get('history_total') or len(t.get('history') or []), ', newest kept' if len(t.get('history') or []) > 14 else ''))
        lines += hs
    return '\n'.join(lines)


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument('export')
    ap.add_argument('--per', type=int, default=110)
    a = ap.parse_args()
    d = json.load(open(a.export))
    ts = sorted(d['tickets'], key=lambda t: t['id'])
    by = collections.defaultdict(list)
    for t in ts:
        by[(t.get('area') or 'Other').strip() or 'Other'].append(t)
    rel = [r for r in d.get('releases', [])]
    rl = ['#%s %s (%s)' % (r.get('_pk', r.get('id', '')), str(r.get('_label') or r.get('zip_name') or r.get('title') or '')[:90], r.get('_status') or r.get('state') or '') for r in rel]
    index = '\n'.join('#%d [%s] %s' % (t['id'], (t.get('area') or '?'), str(t.get('title') or t.get('what') or '')[:110]) for t in ts)
    chunks, jobs = [], []
    for area in sorted(by):
        items = by[area]
        k = -(-len(items) // a.per)   # parts of about equal size, by id
        for p in range(k):
            part = items[p * len(items) // k:(p + 1) * len(items) // k]
            name = re.sub(r'[^a-z0-9]+', '-', area.lower()).strip('-') + ('-%d' % (p + 1) if k > 1 else '')
            chunks.append({'job': name, 'area': area, 'ids': [t['id'] for t in part]})
            prompt = ('Area: %s. Review these %d open tickets (this chunk), as the system prompt says.\n\n=== THE TICKETS OF THIS CHUNK ===\n\n%s\n\n'
                      '=== INDEX: every open ticket on the queue (for cross_area only) ===\n%s\n\n=== RELEASE RECORDS (newest first: #, name, state) ===\n%s\n'
                      % (area, len(part), '\n\n'.join(card(t) for t in part), index, '\n'.join(rl[:300])))
            jobs.append({'id': 'q618-' + name, 'ticket': 618, 'model': MODEL, 'max_tokens': 40000, 'effort': 'medium', 'system': SYSTEM, 'prompt': prompt})
    with open(os.path.join(HERE, 'jobs.jsonl'), 'w') as f:
        for j in jobs:
            f.write(json.dumps(j, ensure_ascii=False) + '\n')
    json.dump(chunks, open(os.path.join(HERE, 'chunks.json'), 'w'), indent=1)
    print('%d tickets, %d areas, %d jobs; prompt sizes (chars): %s' % (len(ts), len(by), len(jobs), [len(j['prompt']) for j in jobs]))


if __name__ == '__main__':
    main()
