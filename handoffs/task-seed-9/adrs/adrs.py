#!/usr/bin/env python3
"""The open tickets' decisions from handoffs/adr-manager/ticket-decisions-2026-12-02.md (#1772), matched to the live ids
read for task-seed-9 (fixture.json): rows added to control_gauge_task_adrs only, each only while its ticket is open as read
and the decision isn't attached yet. Closed and merged tickets are skipped. 'none' is "No decision applies"."""
import hashlib, json, os
HERE = os.path.dirname(os.path.abspath(__file__))
MAP = {77: ['0180'], 145: ['0180'], 146: ['0180'], 20: ['0172', '0098'], 3: ['0176', '0171'], 15: ['0178'], 16: ['0098', '0101'],
       17: ['0177'], 18: ['0101'], 19: ['0178'], 4: ['0171'], 5: ['0171'], 7: ['0171'], 6: ['0171', '0175'], 9: ['0173'], 8: ['0176'],
       84: ['0058', '0181'], 87: ['none']}
WHO = 'task-seed-9 (the Builder, from the ADR manager)'
rows = {r['id']: r for r in json.load(open(os.path.join(HERE, '..', 'fixture.json')))['rows']}
q = lambda s: "'" + str(s).replace("'", "''") + "'"
L = ['-- app/migrations/2026-12-02_ticket_adrs.sql: each open ticket\'s decision as the ADR manager mapped it',
     '-- (handoffs/adr-manager/ticket-decisions-2026-12-02.md, #1772). Rows added only, each once, while its ticket is open as read. Safe twice.']
for i, adrs in sorted(MAP.items()):
    m = hashlib.md5(rows[i]['item'].encode()).hexdigest()
    for a in adrs:
        cond = ("FROM control_gauge_tasks WHERE id = %d AND MD5(item) = '%s' AND kind = 'fix' AND cleared_at IS NULL AND undone_at IS NULL "
                "AND NOT EXISTS (SELECT 1 FROM control_gauge_task_adrs WHERE task_id = %d AND adr = '%s' AND removed_at IS NULL)") % (i, m, i, a)
        words = 'decision none attached: no decision applies' if a == 'none' else 'decision %s attached (the ADR manager\'s map, 2026-12-02)' % a
        L.append("INSERT INTO control_log (at, tz, kind, proc, what, who, why) SELECT UTC_TIMESTAMP(), '', 'control', '', %s, %s, '' %s;" % (q('Task #%d %s' % (i, words)), q(WHO), cond))
        L.append("INSERT INTO control_gauge_task_adrs (task_id, adr, at, who) SELECT %d, '%s', UTC_TIMESTAMP(), %s %s;" % (i, a, q(WHO), cond))
open(os.path.join(HERE, 'build', 'app', 'migrations', '2026-12-02_ticket_adrs.sql'), 'w').write('\n'.join(L) + '\n')
print(sum(len(v) for v in MAP.values()), 'rows for', len(MAP), 'tickets')
