#!/usr/bin/env python3
"""#151 job 1, "Queue to standard": builds the batch jobs (ticket 151) from the live queue export.

    python3 build_jobs.py pm    <queue.json>                      # PM (8) pass: jobs-pm.jsonl (+ the shelf job)
    python3 build_jobs.py check <queue.json> <pm-results-dir>     # Ops & Policy (16) check: jobs-check.jsonl

Each role's system prompt is its own rule text from TeamRunner (roles.json, made by roles.php from
sync-app/lib/TeamRunner.php); the standard is standard.md (verbatim excerpts, each cited). Nothing here ranks a ticket.
"""
import json, os, sys

HERE = os.path.dirname(os.path.abspath(__file__))
REL = os.path.relpath(HERE, os.getcwd())
ROLES = json.load(open(os.path.join(HERE, 'roles.json')))
CHUNK = 20
MODEL = 'claude-haiku-5-5'
LONG = 1200   # characters kept per text field

SCHEMA = ('{"id": <ticket id>, "priority": 1|2|3 (the code levels, standard.md §1), "band_suggestion": "P1|P2|P3|P4 or null", '
          '"due": "YYYY-MM-DD or null", "checklist_item": "<item or null>", "r5_link": "checklist|live harm|money|revenue|none", '
          '"lane": "<one of TeamRoster::LANES>", "adrs": ["0181", ...], "blocking": "money|data|address|nations|privacy|live harm|none|gap: <suggestion>", '
          '"action": "keep|fix|split|merge_into|withdraw|park", "merge_into": <id or null>, '
          '"reason": "<one or two sentences citing the standard section>", '
          '"missing_fields": ["goal"|"owner"|"done_when"|"lane"|"due"|"checklist_item"|"adrs"|"design"], '
          '"proposed_fields": {"goal": "...", "done_when": "...", "due": "...", "lane": "...", "adrs": [...], "split_into": ["<part 1 title>", ...]}, '
          '"suggestions": ["Suggest a change to <source>: ..."], "person_set_priority": true|false, "founder_created_or_ruled": true|false}')


def slim(row):
    out = {}
    for k, v in (row or {}).items():
        if v in (None, '', [], {}, '0000-00-00 00:00:00'):
            continue
        if isinstance(v, (dict, list)):
            v = json.dumps(v, ensure_ascii=False)
        v = str(v)
        out[k] = v if len(v) <= LONG else v[:LONG] + ' …[cut]'
    return out


def tickets(qpath):
    q = json.load(open(qpath))
    return [dict(slim({k: v for k, v in t.items() if k != 'row'}), id=int(t['id'])) for t in q['tickets']]   # #200 r2's export: flat


def titles(ts):
    return [{'id': t['id'], 'title': (t.get('title') or '')[:160], 'stage': t.get('stage_key') or t.get('stage', '')} for t in ts]


PM_TASK = """Ticket #151, job 1, "Queue to standard". Check each open Work-queue ticket below against the standard in standard.md
(attached; verbatim, cited). For every ticket, answer with one JSON object of this shape:
{schema}

Rules for your answer:
- priority (1/2/3) and due come only from what standard.md marks SET; checklist_item is the Launch Checklist item it
  ticks, else r5_link names the live harm, money or revenue link, else "none" (logged, not built: action park).
- band_suggestion is SUGGESTED only (standard.md §3a): put it in suggestions as "Suggest a change to 0181 (priority note)"; never invent a scale. blocking names a high-risk territory
  (0180 §4) or live harm only from the ticket's own words; where nothing set applies, "gap: <suggestion>".
- Anything not set is a "Suggest a change to <source>" in suggestions, never a field value.
- adrs: only decisions the ticket's own words or fields name or plainly rest on; never invent a number. If the ticket
  restates something already set, say "already set: <source>" in the reason (R3, R20).
- action: keep (meets the standard), fix (fields missing or wrong: fill proposed_fields), split (bigger than one release,
  R6: list the parts), merge_into (a duplicate: name the ticket), withdraw (obsolete or done: say why), park (P4 or blocked:
  say on what). Merge or withdraw only with the other ticket's id or the evidence in the reason.
- Never propose over a priority a person set (set person_set_priority true and keep it). Mark founder_created_or_ruled
  true when the ticket was created by Jason or carries his ruling.
- Design before build: a ticket that changes a page needs its mockup review before Building; say so in missing_fields
  ("design") if absent. Nothing goes to Needs Founder without a complete brief.
- Use only what the ticket and standard.md say. When unsure, action "fix" with what is missing, never a guess.
Answer with a JSON array of exactly {n} objects, one per ticket, in the order given. No text outside the JSON.

The other open tickets (id, title, stage), for duplicates and dependencies:
{others}

The tickets to check:
{batch}"""

SHELF_TASK = """Ticket #151, job 1, "Queue to standard": the shelf of ready drafts (research/ai-results/ready/, listed below with each
draft's own release.json words). Mark each draft against the open Work-queue tickets (id, title, stage, below) and the
standard in standard.md. Answer a JSON array, one object per draft, in the order given:
{{"draft": "<name>", "verdict": "use|obsolete", "ticket": <id or null>, "reason": "<one sentence: which ticket it serves, or why it is obsolete (done, replaced, its ticket withdrawn, or no ticket)>"}}
"use" only with a ticket id from the list; a draft with no matching open ticket is "obsolete" unless its words name a
live harm or money (then "use" with ticket null and say so). No text outside the JSON.

Open tickets:
{others}

Drafts:
{shelf}"""

CHECK_TASK = """Ticket #151, job 1, "Queue to standard": the Project Manager (8)'s proposals below, for open Work-queue tickets.
As the Operations & Policy Director (16), check each proposal against the cited standard in standard.md (attached) and
the routing policy. Flag any proposal that breaks a cited rule: a band or due date against 0181's priority note; a
priority over one a person set; a withdraw or merge without the other ticket or evidence; a withdraw, merge or park of a
ticket Jason created or ruled on; an ADR number the ticket doesn't rest on; a split that isn't needed (R6) or one that is
missed; a page change sent to Building without its design review; anything to Needs Founder without a complete brief.
Answer a JSON array, one object per proposal, in the order given:
{{"id": <ticket id>, "ok": true|false, "rule": "<the rule it breaks, cited, or null>", "fix": "<the corrected field or action, or null>"}}
No text outside the JSON.

The tickets (as exported) and the PM's proposals:
{pairs}"""


SIMPLE_TASK = """Ticket #151, job 1, "Queue to standard" (CEO decision of 2026-12-03 20:00 UTC, queue move 272: role 15 checks each
ticket's wording and scope for plain, simple language: one release, one clear done-when). As the Cognitive Load &
Simplicity Guardian (15), read each ticket below with the Project Manager (8)'s proposal. Answer a JSON array, one object
per ticket, in the order given:
{{"id": <ticket id>, "ok": true|false, "issue": "<what is unclear or too big, or null>", "title": "<a plainer title, or null>", "done_when": "<one clear done-when, or null>", "split": true|false}}
No text outside the JSON.

The tickets (as exported) and the PM's proposals:
{pairs}"""


def job(jid, role, prompt, max_tokens):
    return {'id': jid, 'ticket': 151, 'model': MODEL, 'max_tokens': max_tokens, 'system': ROLES[role], 'prompt': prompt,
            'files': [os.path.join(REL, 'standard.md')]}


def main(a):
    cmd, qpath = a[0], a[1]
    ts = tickets(qpath)
    import re
    why = {}
    try:   # each ticket's own words where the queue's moves file still holds its "new" move (the export carries no body)
        for m in json.load(open('releases/queue-moves.json'))['moves']:
            n = m.get('new') or {}
            if n.get('what'): why[n['what'].strip()] = (n.get('why') or n.get('words') or '')[:LONG]
    except Exception:
        pass
    for t in ts:
        if why.get(str(t.get('title', '')).strip()): t['why'] = why[t['title'].strip()]
    w3 = [t for t in ts if re.match(r'^(S|M)\d\d\b', str(t.get('title', '')))]   # wave 3 first, its own chunks (session manager, 20:01)
    rest = [t for t in ts if t not in w3]
    others = json.dumps(titles(ts), ensure_ascii=False)
    jobs = []
    if cmd == 'pm':
        parts = [w3[:18], w3[18:]] + [rest[i:i + CHUNK] for i in range(0, len(rest), CHUNK)]
        for k, part in enumerate(x for x in parts if x):
            p = PM_TASK.format(schema=SCHEMA, n=len(part), others=others, batch=json.dumps(part, ensure_ascii=False))
            jobs.append(job('pm-%02d' % k, 'project-manager', p, 450 * len(part) + 2000))
        shelf = json.load(open(os.path.join(HERE, 'shelf.json')))
        jobs.append(job('pm-shelf', 'project-manager', SHELF_TASK.format(others=others, shelf=json.dumps(shelf, ensure_ascii=False)), 120 * len(shelf) + 1500))
        out = 'jobs-pm.jsonl'
    else:
        props = {}
        for f in sorted(os.listdir(a[2])):
            if f.startswith('pm-') and 'shelf' not in f and f.endswith('.json'):
                for p in json.load(open(os.path.join(a[2], f))):
                    props[int(p['id'])] = p
        byid = {t['id']: t for t in ts}
        ids = [i for i in byid if i in props]
        for i in range(0, len(ids), CHUNK):
            pairs = [{'ticket': byid[x], 'pm': props[x]} for x in ids[i:i + CHUNK]]
            jobs.append(job('ops-%02d' % (i // CHUNK), 'ops-policy', CHECK_TASK.format(pairs=json.dumps(pairs, ensure_ascii=False)), 120 * len(pairs) + 1000))
            jobs.append(job('simp-%02d' % (i // CHUNK), 'cognitive-load', SIMPLE_TASK.format(pairs=json.dumps(pairs, ensure_ascii=False)), 160 * len(pairs) + 1000))
        out = 'jobs-check.jsonl'
    with open(os.path.join(HERE, out), 'w') as fh:
        for j in jobs:
            fh.write(json.dumps(j, ensure_ascii=False) + '\n')
    print('%d jobs -> %s (%d tickets)' % (len(jobs), out, len(ts)))


if __name__ == '__main__':
    main(sys.argv[1:])
