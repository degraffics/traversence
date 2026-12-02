#!/usr/bin/env python3
"""task-seed-9: the Work queue back under control (decisions/0181 §2's note of 2026-12-02, ~13:25 UTC).

    python3 triage.py <queue.json from live-read's "queue" read>    writes fixture.json, triage.json and the migration

The plan's four steps, by code where code can decide (each rule below names its evidence); what it can't decide is listed
in triage.json's "person" for a person:
  1. close what's already live: a release record (deliveries/releases/) that is live and does the ticket's work;
  2. merge exact or near duplicates: keep the oldest, the others withdrawn "merged into #<kept>";
  3. return every claim idle over 12 hours to unassigned (run-time SQL; goals keep their owners: R6, goals live with roles);
  4. give every open ticket a due date by the plan's order: A release speed, B the team working, C the six launch gates
     (worst-failing first, all before the Dec 22 freeze), D everything else parked after launch with a date.
"""
import glob, hashlib, json, os, re, sys

HERE = os.path.dirname(os.path.abspath(__file__))
DOCS = os.path.normpath(os.path.join(HERE, '..', '..'))
ZIP = 'work-queue-triage.zip'
MIG = os.path.join(HERE, 'build', 'app', 'migrations', '2026-12-02_work_queue_triage.sql')
WHO = 'task-seed-9 (the Builder)'
TICKET = 'The Work queue back under control'
GOAL = 'Goals and records with the roles, live by Mon Nov 30 13:00 UTC'

# 1. Closed as live: the release whose record says it does the work, and why (its title against the ticket's Done when).
LIVE = {
    83: (316, 'device-place.zip', 'search reads a detected or set place inside our areas as that town (its Done when: a device in an area\'s town is that town)'),
    123: (294, 'p3-4-agents.zip', 'Undo on every agent action and a spending limit per agent (its Done when: both live)'),
}
# Audit tickets "Release #N was stopped by the before-and-after check": closed when release #N was replaced by a release of
# the same title that passed its own before-and-after look and is live (found in code below, from the records).

# 2. Merged into the oldest: the same work in other words (each pair read: same fix, same place, same Done when).
MERGE = {
    66: (3, 'the same fix: no Undo on an alarm\'s acknowledgement (handoffs/no-undo.md)'),
    45: (13, 'the same fix: Lead scores and Work order reminders off the :17 crowd (jobs.json, 2026-11-24)'),
    65: (13, 'the same Scheduler bundle: the :02 move and the job spread (jobs.json 2026-11-24, alarm #776)'),
}

# 4. The plan's order. A: release speed (0179's note of 2026-12-02, orders 1, 2, 7, and what stalls releases);
# B: the team working (orders 4, 6 and 8, the PM, the queue's own tools). Dates: A by Dec 5, B by Dec 8.
A = {149: '2026-12-03', 150: '2026-12-04', 108: '2026-12-04', 153: '2026-12-04', 58: '2026-12-05', 42: '2026-12-05', 68: '2026-12-05'}
B = {151: '2026-12-05', 152: '2026-12-05', 79: '2026-12-06', 78: '2026-12-06', 67: '2026-12-07', 44: '2026-12-08', 22: '2026-12-08',
     146: '2026-12-08', 147: '2026-12-08', 148: '2026-12-08'}
# C: the six gates' goals (decisions/0181 §1), worst-failing first, measured from site-audit/results/paths.json (2026-12-02
# 10:00 UTC) and its health: gate 5 (money: its checklist never run, 0 passed), gate 1 (core paths: 10 of 23 passed, 11
# skipped as the checker can't sign in), gate 4 (safety: Scheduled tasks "bad", Pre-flight stopped since Nov 29), gate 3
# (data: 1A's towns and guides not built; Winslow's "no listings"), gate 2 (new paths: 16 of 27), gate 6 (search: the lock
# is live as #315). Each gate's P1s by its day, P2s four days on, P3s by Dec 21, the day before the freeze.
GATES = [(109, 9), (80, 10), (104, 11), (91, 12), (88, 13), (114, 14)]   # goal id, the day in December its P1s are due
LAUNCH = 118   # the Jan 1 launch goal: its own tickets (no gate) by Dec 18; its Founder rulings (Brief D) by Dec 14 (0181)
PARK = '2027-01-15'   # D: after launch, parked with a date


def records():
    out = {}
    for f in glob.glob(os.path.join(DOCS, 'deliveries', 'releases', '*.json')):
        try:
            r = json.load(open(f, encoding='utf-8'))
        except ValueError:
            continue
        out[int(r['id'])] = r
    return out


def md5(s):
    return hashlib.md5(str(s).encode('utf-8')).hexdigest()


def q(s):
    return "'" + str(s).replace('\\', '\\\\').replace("'", "''") + "'"


def main(path):
    snap = json.load(open(path, encoding='utf-8'))
    rows = {int(t['row']['id']): t['row'] for t in snap['tickets']}
    rec = records()
    closed, merged, due, person = {}, {}, {}, []
    for i, (n, z, why) in LIVE.items():
        if i in rows and rec.get(n, {}).get('state') == 'live' and rec[n].get('zip') == z:
            closed[i] = (z, n, why)
    for i, r in rows.items():
        m = re.match(r'Release #(\d+) was stopped by the before-and-after check', r['what'])
        if r['ticket'] != 'audit' or not m:
            continue
        n = int(m.group(1)); t = rec.get(n, {}).get('title')
        rep = sorted(k for k, x in rec.items() if k > n and x.get('title') == t and x.get('state') == 'live')
        if t and rep:
            closed[i] = (rec[rep[0]]['zip'], rep[0], 'release #%d it stopped was replaced by #%d, which passed its own before-and-after look and is live' % (n, rep[0]))
        else:
            person.append([i, r['what'][:120], 'release #%d has no live replacement of the same title' % n])
    for i, (k, why) in MERGE.items():
        if i in rows and k in rows and k < i:
            merged[i] = (k, why)
    gate = {g: d for g, d in GATES}
    for i, r in rows.items():
        if i in closed or i in merged or r['due_on']:
            continue
        p = int(r['priority'] or 3)
        if i in A:
            due[i] = (A[i], 'A')
        elif i in B:
            due[i] = (B[i], 'B')
        elif r['parent_id'] in gate:
            d = gate[r['parent_id']]
            due[i] = ('2026-12-%02d' % (d if p == 1 else min(d + 4, 21) if p == 2 else 21), 'C')
        elif r['parent_id'] == LAUNCH:
            due[i] = ('2026-12-14' if r['ticket'] == 'resolution' else '2026-12-18' if p == 1 else '2026-12-21', 'C')
        else:
            due[i] = (PARK, 'D')
    # what code can't decide
    for i, r in rows.items():
        if r['gauge'] == 'area:goals' and r['due_on'] and r['due_on'] < snap['at'][:10]:
            person.append([i, r['what'][:120], 'a goal past its own due date (%s), set by its owner: a new date is theirs to give' % r['due_on']])
    person += [[12, rows[12]['what'], 'plain names may already be live (#261, #271): a person looks at the board\'s /api/crawl titles'],
               [56, rows[56]['what'], 'may be gone with #310\'s proof fixes: a person opens the two pages on staging'],
               [57, rows[57]['what'], 'jobs.json shows whether the 6:13 jobs run now: a person reads it before it is dated'],
               [24, rows[24]['what'], '"Yours to check" (Jason\'s books): only he closes it; dated with the launch goal'],
               [47, rows[47]['what'], 'the order tests\' state isn\'t read by this release: the Orders lane says whether they are green']]
    person = [p for p in person if p[0] in rows]
    tri = {'snapshot_at': snap['at'], 'open_before': len(rows),
           'closed_live': {str(k): v for k, v in sorted(closed.items())}, 'merged': {str(k): v for k, v in sorted(merged.items())},
           'due': {str(k): v for k, v in sorted(due.items())}, 'person': person}
    json.dump(tri, open(os.path.join(HERE, 'triage.json'), 'w', encoding='utf-8'), indent=1, ensure_ascii=False)
    keep = ['id', 'at', 'tz', 'gauge', 'item', 'kind', 'what', 'bucket', 'who', 'owner', 'owner_at', 'rel', 'priority', 'ticket', 'stage',
            'stage_at', 'parent_id', 'due_on', 'undone_at', 'cleared_at', 'done_when']
    json.dump({'at': snap['at'], 'rows': [{k: r.get(k) for k in keep} for r in rows.values()]},
              open(os.path.join(HERE, 'fixture.json'), 'w', encoding='utf-8'), indent=0, ensure_ascii=False)
    items = {'new': [{'goal': 'records', 'gauge': 'area:records', 'parent': GOAL, 'what': TICKET,
                      'why': 'Jason, 2026-12-02, through the CEO: "address our Work Queue and how it has become out of control". 146 open, 98 late, 47 taken with nobody working: close what is live, merge duplicates, return claims idle 12 hours, a real due date on each (0181 §2 note).',
                      'source': "decisions/0181 §2's note of 2026-12-02, ~13:25 UTC (Jason, through the CEO)", 'stage': 'implementation',
                      'lane': 'it-manager', 'rel': ZIP, 'priority': 1, 'ticket': 'work'}]}
    json.dump(items, open(os.path.join(HERE, 'items.json'), 'w', encoding='utf-8'), indent=1, ensure_ascii=False)
    write_sql(rows, closed, merged, due, items['new'][0])
    print('open %d: closed as live %d, merged %d, dated %d, for a person %d' % (len(rows), len(closed), len(merged), len(due), len(person)))


def write_sql(rows, closed, merged, due, me):
    open_ = 'kind = \'fix\' AND cleared_at IS NULL AND undone_at IS NULL'
    L = ['-- app/migrations/2026-12-02_work_queue_triage.sql: the Work queue back under control (decisions/0181 §2\'s note of',
         '-- 2026-12-02, Jason through the CEO), written by handoffs/task-seed-9/triage.py from the live queue read at its time.',
         '-- Each update only while the ticket is still open and as read (its id and its title\'s MD5), so a person\'s later move stands;',
         '-- each update is first written to the logbook (control_log), so it shows in the ticket\'s History. Safe twice.',
         '-- 0. Its own ticket, under the records goal, at Implementation with this release named: done by itself once live.',
         'SET @n = (SELECT COALESCE(MAX(id), 0) + 1 FROM control_gauge_tasks);',
         'SET @p = (SELECT id FROM control_gauge_tasks WHERE kind = \'fix\' AND gauge = \'area:goals\' AND item = %s ORDER BY id LIMIT 1);' % q(GOAL),
         ('INSERT INTO control_gauge_tasks (id, at, tz, gauge, item, kind, what, bucket, value, who, uid, why, source, rel, priority, ticket, stage, stage_at, parent_id, due_on) '
          'SELECT @n, UTC_TIMESTAMP(), \'\', %s, %s, \'fix\', %s, \'task\', \'\', %s, 0, %s, %s, %s, 1, \'work\', \'implementation\', UTC_TIMESTAMP(), @p, \'2026-12-02\' FROM DUAL '
          'WHERE @p IS NOT NULL AND NOT EXISTS (SELECT 1 FROM control_gauge_tasks WHERE gauge = %s AND item = %s);') % (
             q(me['gauge']), q(me['what']), q(me['what']), q(WHO), q(me['why']), q(me['source']), q(me['rel']), q(me['gauge']), q(me['what'])),
         '-- 1. Closed as live: the release that did its work named on it.']
    log = lambda i, words, more='': ('INSERT INTO control_log (at, tz, kind, proc, what, who, why) SELECT UTC_TIMESTAMP(), \'\', \'control\', \'\', %s, %s, \'\' FROM control_gauge_tasks WHERE id = %d AND MD5(item) = %s AND %s%s;'
                            % (q((('Task #%d ' % i) + words)[:400]), q(WHO), i, q(md5(rows[i]['item'])), open_, more))
    for i, (z, n, why) in sorted(closed.items()):
        how = ('Done: %s (#%d) is live: %s' % (z, n, why))[:255]
        L.append(log(i, 'done: %s' % how[6:]))
        L.append('UPDATE control_gauge_tasks SET cleared_at = UTC_TIMESTAMP(), rel = %s, done_how = %s WHERE id = %d AND MD5(item) = %s AND %s;' % (q(z), q(how), i, q(md5(rows[i]['item'])), open_))
    L.append('-- 2. Merged: the newer withdrawn into the oldest, which it names.')
    for i, (k, why) in sorted(merged.items()):
        how = ('Withdrawn: merged into #%d, %s' % (k, why))[:255]
        L.append(log(i, 'withdrawn: merged into #%d, %s' % (k, why), ' AND EXISTS (SELECT 1 FROM (SELECT id FROM control_gauge_tasks WHERE id = %d AND %s) k)' % (k, open_)))
        L.append('UPDATE control_gauge_tasks SET undone_at = UTC_TIMESTAMP(), done_how = %s WHERE id = %d AND MD5(item) = %s AND %s AND EXISTS (SELECT 1 FROM (SELECT id FROM control_gauge_tasks WHERE id = %d AND %s) k);' % (q(how), i, q(md5(rows[i]['item'])), open_, k, open_))
    L.append('-- 3. Every claim idle over 12 hours back to unassigned: not a goal (its owner is its record), no release named, no move')
    L.append('-- or claim in the last 12 hours. Logged first, one line each.')
    idle = ("%s AND owner <> '' AND rel = '' AND gauge <> 'area:goals' AND owner_at < UTC_TIMESTAMP() - INTERVAL 12 HOUR AND COALESCE(stage_at, at) < UTC_TIMESTAMP() - INTERVAL 12 HOUR"
            " AND id NOT IN (SELECT task_id FROM control_gauge_task_moves WHERE at > UTC_TIMESTAMP() - INTERVAL 12 HOUR)") % open_
    L.append("INSERT INTO control_log (at, tz, kind, proc, what, who, why) SELECT UTC_TIMESTAMP(), '', 'control', '', LEFT(CONCAT('Task #', id, ' returned to the queue: ', owner, ' had it since ', owner_at, ' UTC with nothing moving for over 12 hours'), 400), %s, '' FROM control_gauge_tasks WHERE %s;" % (q(WHO), idle))
    L.append('UPDATE control_gauge_tasks SET owner = \'\', owner_at = NULL WHERE %s;' % idle.replace('id NOT IN (SELECT task_id FROM control_gauge_task_moves', 'id NOT IN (SELECT task_id FROM (SELECT task_id FROM control_gauge_task_moves').replace('INTERVAL 12 HOUR)', 'INTERVAL 12 HOUR) m)'))
    L.append('-- 4. A due date on every open ticket, by the plan\'s order: A release speed, B the team working, C the six gates before')
    L.append('-- the Dec 22 freeze, D after launch. Only where it has none.')
    word = {'A': 'release speed', 'B': 'the team working', 'C': 'the launch gates, before the Dec 22 freeze', 'D': 'after launch, parked'}
    for i, (d, g) in sorted(due.items()):
        L.append(log(i, 'due %s (%s: %s, the Work queue plan of 2026-12-02)' % (d, g, word[g]), ' AND due_on IS NULL'))
        L.append('UPDATE control_gauge_tasks SET due_on = %s WHERE id = %d AND MD5(item) = %s AND due_on IS NULL AND %s;' % (q(d), i, q(md5(rows[i]['item'])), open_))
    open(MIG, 'w', encoding='utf-8').write('\n'.join(L) + '\n')


if __name__ == '__main__':
    main(sys.argv[1])
