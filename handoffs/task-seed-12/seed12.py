#!/usr/bin/env python3
"""task-seed-12: the two tickets from Jason's rulings of 2026-12-02 (items.json) onto the live Work queue, shipped with the
pipeline-pause release (its ticket is the first). New tickets only where their goal exists and no ticket has their (gauge,
item); explicit ids (MAX(id)+1: staging's copies can lag their AUTO_INCREMENT, #377). Rows added only. Safe twice.

    python3 seed12.py     writes ../pipeline-pause/build/app/migrations/2026-12-02_task_seed_12.sql
"""
import json, os
HERE = os.path.dirname(os.path.abspath(__file__))
OUT = os.path.join(HERE, '..', 'pipeline-pause', 'build', 'app', 'migrations', '2026-12-02_task_seed_12.sql')
WHO = 'task-seed-12 (the pipeline-pause build)'
BUILDER = 'Builder (session_01CXLi5j43PSRGLytBL5HLWv)'
PIPE = 'Release pipeline paused: one switch on the Releases page stops intake, publish and advance'
q = lambda s: 'NULL' if s is None else "'" + str(s).replace('\\', '\\\\').replace("'", "''") + "'"


def split(why):
    """why within 400 characters, cut at a sentence; the whole text kept in in_scope."""
    if len(why) <= 400: return why, None
    cut = why[:400].rfind('. ')
    return why[:cut + 1], why


L = ['-- app/migrations/2026-12-02_task_seed_12.sql: the two tickets from Jason\'s rulings of 2026-12-02 (the release pipeline\'s',
     '-- pause switch, built in this release, and V12 as the roster of record), by handoffs/task-seed-12/seed12.py. New tickets only',
     '-- where their goal exists and no ticket has their (gauge, item). Rows added only; nothing changed or deleted. Safe twice.']
for x in json.load(open(os.path.join(HERE, 'items.json')))['new']:
    why, scope = split(x['why'])
    mine = x['what'] == PIPE
    owner, stage, rel = (BUILDER, 'building', 'pipeline-pause.zip') if mine else ('', x['stage'], '')
    assert len(x['what']) <= 255 and len(why) <= 400
    L += ["SET @n = (SELECT COALESCE(MAX(id), 0) + 1 FROM control_gauge_tasks);",
          "SET @p = (SELECT id FROM control_gauge_tasks WHERE kind = 'fix' AND gauge = 'area:goals' AND item = %s ORDER BY id LIMIT 1);" % q(x['parent']),
          ("INSERT INTO control_gauge_tasks (id, at, tz, gauge, item, kind, what, bucket, value, who, uid, why, source, owner, owner_at, rel, priority, ticket, stage, stage_at, parent_id, due_on, in_scope) "
           "SELECT @n, UTC_TIMESTAMP(), '', %s, %s, 'fix', %s, 'task', '', %s, 0, %s, %s, %s, %s, %s, %d, 'work', %s, UTC_TIMESTAMP(), @p, %s, %s FROM DUAL "
           "WHERE @p IS NOT NULL AND NOT EXISTS (SELECT 1 FROM control_gauge_tasks WHERE gauge = %s AND item = %s);") % (
              q(x['gauge']), q(x['what']), q(x['what']), q(WHO), q(why), q(x['source'][:255]), q(owner), 'UTC_TIMESTAMP()' if owner else 'NULL', q(rel),
              int(x['priority']), q(stage), q(x['due']), q(scope), q(x['gauge']), q(x['what']))]
os.makedirs(os.path.dirname(OUT), exist_ok=True)
open(OUT, 'w').write('\n'.join(L) + '\n')
print(OUT)
