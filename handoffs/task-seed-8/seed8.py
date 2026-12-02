# task-seed-8 (the release line, as Build & QA (21), for the session manager): the Work-queue tickets for Jason's direction of
# 2026-12-02 (decisions/0179's note). Rows added only: no UPDATE, nothing deleted. Ids named (MAX(id)+1, guarded by NOT EXISTS
# on (gauge, item)), as task-seed-6. A ticket's lane is the queue's own routing (TeamRoster::lane). Run: python3 seed8.py
import json
D = json.load(open('items.json')); WHO = 'task-seed-8 (Build & QA, 21)'
def qs(v): return "'" + str(v or '').replace(';', ',').replace("'", "''") + "'"
def find(g, item): return f"SELECT id FROM control_gauge_tasks WHERE kind = 'fix' AND gauge = {qs(g)} AND item = {qs(item)} ORDER BY id LIMIT 1"
out = ["-- app/migrations/2026-12-02_task_seed_8.sql: the Work-queue tickets for Jason's direction of 2026-12-02 through the CEO (decisions/0179's",
       "-- note: fix the release bottleneck, agents work from the system). Adds rows only, each only where its goal exists and no ticket has",
       "-- its (gauge, item), so the one already on live (release #356's) is left as it is. No UPDATE, nothing deleted. Safe twice."]
for x in D['new']:
    assert x['ticket'] == 'work' and x['stage'] == 'planning' and len(x['why']) <= 400 and len(x['source']) <= 255, x['what']
    out.append("SET @n = (SELECT COALESCE(MAX(id), 0) + 1 FROM control_gauge_tasks);")
    out.append(f"SET @p = ({find('area:goals', x['parent'])});")
    out.append("INSERT INTO control_gauge_tasks (id, at, tz, gauge, item, kind, what, bucket, value, who, uid, why, source, rel, priority, ticket, stage, stage_at, parent_id) "
               f"SELECT @n, UTC_TIMESTAMP(), '', {qs(x['gauge'])}, {qs(x['what'])}, 'fix', {qs(x['what'])}, 'task', '', {qs(WHO)}, 0, {qs(x['why'])}, {qs(x['source'])}, '', {int(x['priority'])}, "
               f"'work', 'planning', UTC_TIMESTAMP(), @p FROM DUAL WHERE @p IS NOT NULL AND NOT EXISTS ({find(x['gauge'], x['what'])});")
open('build/app/migrations/2026-12-02_task_seed_8.sql', 'w').write("\n".join(out) + "\n")
print(len(D['new']), 'tickets')
