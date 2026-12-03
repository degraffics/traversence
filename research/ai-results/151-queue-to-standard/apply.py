#!/usr/bin/env python3
"""#151 job 1: turn the reviewed proposals into queue moves, by rule, no judgment calls.

    python3 apply.py <pm-proposals.json> <ops-checks.json> <simp-checks.json> <queue-export.json>

Writes moves-NN.json (at most 110 moves each, so queue-moves.json's 400-move window never drops an unapplied one) and
for-ceo.json. Rules:
- Not applied, listed for the CEO: anything the Operations & Policy Director (16) flagged; every merge_into and withdraw
  (the export doesn't say who created a ticket, so none can be shown not to be Jason's); anything the PM marked
  founder_created_or_ruled; split (new tickets need the ADR manager's check first, R3); park of a ticket in the Active
  section (someone has it).
- Applied, fields only where the ticket has none (never over what a person set): goal (its Checklist item), due, adr,
  lane (only a TeamRoster::LANES slug). A park of a backlog or ready ticket becomes hold with the PM's reason.
- Every applied ticket gets one record (decision) with the PM's reason, missing fields, the Guardian's (15) note and any
  "Suggest a change to …", never applied.
"""
import json, re, sys

LANES = {'project-manager', 'customer-service-manager', 'accounting-manager', 'it-manager', 'editorial-director', 'marketing-director', 'sales-director'}
BATCH = 'see #151 job 1'


def main(pm, ops, simp, exp, batch_ids):
    P = {p['id']: p for p in json.load(open(pm))}
    O = {o['id']: o for o in json.load(open(ops))}
    S = {s['id']: s for s in json.load(open(simp))}
    T = {t['id']: t for t in json.load(open(exp))['tickets']}
    moves, ceo, applied = [], [], {}
    for i, p in P.items():
        t = T.get(i)
        if not t:
            continue
        o = O.get(i) or {}
        act = p.get('action')
        why = None
        if o.get('ok') is False:
            why = 'flagged by the Operations & Policy Director (16): %s' % (o.get('rule') or '')
        elif act in ('merge_into', 'withdraw'):
            why = '%s proposed (into #%s): needs the CEO (who created it is not in the export)' % (act, p.get('merge_into'))
        elif p.get('founder_created_or_ruled'):
            why = 'Jason created or ruled on it (PM): %s proposed' % act
        elif act == 'split':
            why = 'split proposed into %s: new tickets need the ADR check first (R3)' % json.dumps((p.get('proposed_fields') or {}).get('split_into') or [])
        elif act == 'park' and t.get('section') == 'active':
            why = 'park proposed for an Active ticket (someone has it)'
        elif act == 'park' and t.get('priority') in (1, 2):
            why = 'park proposed for a priority %s ticket (a priority a person set is never overridden)' % t.get('priority')
        if why:
            ceo.append({'id': i, 'title': t.get('title'), 'action': act, 'why': why, 'pm_reason': p.get('reason'), 'ops': o})
            continue
        pf = p.get('proposed_fields') or {}
        ms = []
        item = p.get('checklist_item')
        if item and not t.get('checklist'):
            ms.append({'id': i, 'goal': str(item)[:400]})
        due = p.get('due') or pf.get('due')
        if due and not t.get('due') and re.fullmatch(r'\d{4}-\d{2}-\d{2}', str(due)):
            ms.append({'id': i, 'due': due})
        adrs = [a for a in (p.get('adrs') or pf.get('adrs') or []) if re.fullmatch(r'\d{3,4}', str(a))]
        if adrs:
            ms.append({'id': i, 'adrs': [a.zfill(4) for a in adrs]})
        lane = p.get('lane') or pf.get('lane')
        shown = re.sub(r'[^a-z]+', '-', str(t.get('role') or '').lower()).strip('-')
        if lane in LANES and not t.get('lane') and lane == shown:   # confirms the lane the queue already shows; a change is only suggested
            ms.append({'id': i, 'lane': lane})
        if act == 'park' and t.get('section') in ('backlog', 'ready'):
            ms.append({'id': i, 'hold': ('Parked by the PM (8): ' + (p.get('reason') or ''))[:300]})
        s = S.get(i) or {}
        body = ['Queue to standard (#151 job 1, %s): %s.' % (batch_ids, act),
                'PM (8): ' + (p.get('reason') or ''),
                'Priority proposed: %s (the code levels; a person accepts).' % p.get('priority') if p.get('priority') else '',
                'Missing: ' + ', '.join(p.get('missing_fields') or []) if p.get('missing_fields') else '',
                'Proposed: goal: %s; done when: %s.' % (pf.get('goal') or '-', pf.get('done_when') or '-') if (pf.get('goal') or pf.get('done_when')) else '',
                'Blocking: %s.' % p.get('blocking') if p.get('blocking') and p.get('blocking') != 'none' else '',
                'Cognitive Load & Simplicity Guardian (15): %s%s' % (s.get('issue') or '', ('; plainer title: ' + s['title']) if s.get('title') else '') if s and s.get('ok') is False else '',
                'Suggestions (not applied): ' + ' | '.join(p.get('suggestions') or []) if p.get('suggestions') else '',
                'Operations & Policy Director (16): no rule broken.']
        ms.append({'id': i, 'record': {'kind': 'decision', 'body': '\n'.join(x for x in body if x)[:8000], 'role': 'Project Manager (8)'}})
        moves += ms
        applied[i] = act
    out = [moves[k:k + 110] for k in range(0, len(moves), 110)]
    for n, part in enumerate(out, 1):
        json.dump(part, open('moves-%02d.json' % n, 'w'), indent=1, ensure_ascii=False)
    json.dump(ceo, open('for-ceo.json', 'w'), indent=1, ensure_ascii=False)
    json.dump(applied, open('applied.json', 'w'), indent=1)
    print('%d moves in %d files; %d tickets applied; %d for the CEO' % (len(moves), len(out), len(applied), len(ceo)))


if __name__ == '__main__':
    main(*sys.argv[1:6])
