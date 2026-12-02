#!/usr/bin/env python3
"""task-seed-11: every piece of work in progress or ordered on the live queue, each with the session working it and its state
(the Founder's order of 2026-12-02 ~14:40 UTC, through the session manager: "fix this! The queue is our only way to manage the
work we are doing."). Rows added for new tickets; on six existing ones (ids read live for task-seed-9) only who has it and,
for one, its release, while still unowned as read. Also each open ticket's decision (the ADR manager's map, #1772).

    python3 seed11.py     writes items.json and build/app/migrations/2026-12-02_task_seed_11b.sql
"""
import hashlib, json, os
HERE = os.path.dirname(os.path.abspath(__file__))
FIX = {r['id']: r for r in json.load(open(os.path.join(HERE, '..', 'task-seed-9', 'fixture.json')))['rows']}
WHO = 'task-seed-11 (the Builder)'
BUILDER = 'Builder (session_01CXLi5iyhgwNk36Gm58GdYT)'
LINE = 'Release line (session_01CXLi5jUERktaQyfVHekd5i)'
UIUX = 'UI/UX manager (session_01CXLi5iFFo2GAJHGaCpbpQK)'
ADRM = 'ADR manager (session_01CXLi5hxQXYM7BMVvok45Yt)'
G = {'records': ('area:records', 'Goals and records with the roles, live by Mon Nov 30 13:00 UTC'),
     'transition': ('area:transition', 'The transition cutover: our business and conversations on the platform by Dec 15'),
     'gate1': ('area:gate-paths', 'Launch gate 1: every core path passes as guest and member at 390px, 5 runs in a row'),
     'gate5': ('area:gate-money', 'Launch gate 5: the payments checklist passed in the sandbox, and one real $4.95 purchase and refund by Jason')}
R0 = "Founder rulings of 2026-12-02 (decisions/0178, recorded by the ADR manager); the session manager, 2026-12-02"
T = [  # goal, what, why (<=400), source, priority, due, owner, stage, rel, in_scope
 ('records', 'The Work queue shows what each session is doing, within a minute',
  'Jason, 2026-12-02 ~14:35 UTC: "the work queue is our list of things to do right, so why does it not reflect what the sessions are working on right now?" A session claims its ticket before starting and moves it through its stages with its release, through a small file in git the site pulls within a minute (no release per move); new work is a ticket first; each ticket shows who has it.',
  'Founder question 2026-12-02 ~14:35 UTC and order ~14:40 UTC, the CEO; the session manager, 2026-12-02', 1, '2026-12-03', BUILDER, 'planning', '',
  '(1) A session claims its ticket before starting and moves it (Planning, Building, Implementation, Confirmation, with its release #) through a small file in git that the site pulls within a minute, like release-ping; no release per move. (2) New work is a ticket on the queue first, then started; no seed releases for single tickets. (3) Each ticket shows who has it (the role and the session), its state and its release. (4) Every order names an existing ticket or creates one first. Right after parallel releases (#372), before the code-first rules release; the Builder\'s next build.'),
 ('records', 'Releases in parallel, W6: the site adds a release\'s FAQ entries to the live faq.md at publish',
  'Order 1\'s remaining part (the ADR manager\'s W6): a zip blocked only by faq.md waits for another release to go live. The site adds a release\'s FAQ entries to the live faq.md when it publishes, so two releases with FAQ entries never wait on each other.',
  "decisions/0179's note of 2026-12-02, order 1; handoffs/adr-manager/delay-2026-12-02.md W6", 1, '2026-12-04', BUILDER, 'planning', '', None),
 ('transition', 'Agents: code-first jobs and the escalation flow',
  'Jason, 2026-12-02, through the CEO: each agent step is code first, then escalation to a session; no paid-API rung. One rules release: STEP_AI to code then session, a 12-hour stall for the PM, each agent\'s runbooks and escalation triggers, the help request to the COO\'s rule approval, 4 and 5 retired, 25 a background auditor.',
  "decisions/0180's notes of 2026-12-02 (~13:30, ~13:40, the CEO's correction ~13:45); handoffs/release-line-2026-11-28.md queue item 2", 1, '2026-12-05', BUILDER, 'planning', '',
  'With it: the agent steps that are platform work move into code (stall, sequence, release-watch, policy, schema, privacy, order-check, billing-check, seo; handoffs/team-agents-rules.md, Jason\'s principle at 0180\'s top, #1777); judgment steps stay with agents; and 0180\'s CTO/CIO note\'s four step mismatches (#1774).'),
 ('gate5', 'Terms and FAQ refund section in the standard industry format',
  'Jason, 2026-12-02 ~14:10 UTC: the Terms and the FAQ\'s refund section written in the standard industry format. The ADR manager drafts, the UI/UX manager looks, the Builder ships it with faq.md. Gate 5 (money).', R0, 1, '2026-12-09', ADRM, 'planning', '',
  'Credits last 12 months, where the Terms and FAQ give a credit\'s lifetime, each credit showing its expiry when issued. The deposit becomes non-refundable once the vendor\'s work order is scheduled for production; before that, cancelling refunds it in full; the code\'s cancel window uses that same moment (0178 §2 reads it today as the vendor\'s acceptance: if they differ, fixed here). The live Terms page (website/terms.php) shows 0057\'s placeholders. Filled now (the CEO): the publish date is the release\'s date (Terms and Privacy); line 73\'s [90] stays 90 (days GO Codes stay downloadable if we close); line 96 keeps 30 days\' notice of a price rise; line 93 (sales tax on plans) is the CFO\'s Tier 4 answer from Arizona TPT sources, cited; the deposit wording (#1796). The Privacy page\'s placeholders (hosting, email and SMS provider, analytics and its cookies, log retention, backups, [30]) are filled from live code and .env facts, cited (the CIO\'s lane); no EU or UK representative. Only Jason\'s, asked by the CEO, never invented (R3): the legal business name, the mailing address, the governing state and county, line 108 (White Glove).'),
 ('gate5', 'Billing issues as investigated tickets',
  'Jason, 2026-12-02 ~14:10 UTC: every billing problem opens a billing ticket; code first finds why (payment state, invoice vs order total, vendor bill, duplicate charge), else Finance & Billing and the CFO (T4) investigate. A refund or credit memo ends at a person\'s Approve or Decline (T5, guardReal stays); T5 billing tickets top his queue, emailed and pushed.', R0, 1, '2026-12-09', '', 'planning', '',
  'On a customer\'s report, code checks validity at once: order and payment state, 14 days from tracked delivery, proof approved, duplicate charge, invoice vs order total, vendor bill, the Terms for that kind; it answers and resolves (a fix or credit within the rules) or escalates within minutes (target 15). What code can\'t judge goes to the Finance & Billing agent and the CFO (T4) with the findings (the build proposes their limit). A refund or credit memo (T5) is decided within 24 hours, else re-escalated to Jason as overdue. Intake: a Report a problem form on the order: the item; its kind (shipping damage, print or manufacturing defect, wrong size, material or quantity, missing item, digital fault); each kind\'s proof (package and label photos, a defect close-up, the item beside the approved proof for print); the delivery date from tracking; uploads through the one uploader (R31), kept on the order. On receipt it is validated (proof for the kind, within 14 days of delivery, matches the order, proof approved, the Terms) and answered within minutes: rejected (the Terms\' reason and what would make it valid), accepted (a fix or credit within the rules; refunds still to Jason), or escalated (Finance and the CFO with the findings). Every outcome told to the customer and kept on the order. The form is a page: the UI/UX manager\'s look before it ships. Rulings ~14:10, ~14:20, ~14:30 UTC.'),
 ('gate5', 'Arizona TPT and unclaimed property for store credits',
  'Jason, 2026-12-02 ~14:40 UTC: check that a credit issued instead of a refund reverses Arizona TPT exactly as a refund does (ledger and QuickBooks), and that unused or expired credits are tracked as a liability for Arizona unclaimed-property reporting; fix what doesn\'t. The CFO confirms dormancy and what is reported against Arizona\'s own sources before launch, cited.', R0, 2, '2026-12-13', '', 'planning', '', None),
 ('records', 'ADR manager: drift batches 2 and 3 (D6 to D12) answered and recorded',
  'The ADR manager\'s drift check of 2026-12-02: seven items a session wrote without Jason\'s words (the escalation chain, the promise check\'s block, the search gate, add-only as Tier 2, Ops & Policy\'s solutions, wave 4 bundled, the Hometown walk), each to the CEO for his yes or no, a no recorded as a note and the line taken out.',
  'handoffs/adr-manager/drift-2026-12-02.md, batches 2 and 3', 2, '2026-12-04', ADRM, 'planning', '', None),
 ('records', 'ADR manager: a decision attached to every open ticket, including those made on the site',
  'A Work ticket leaves Planning only with a decision attached (or No decision applies). The ADR manager\'s map (#1772) covers the seeded tickets; tickets made on the site since the seeds are mapped next, and attached by a data release.',
  'handoffs/adr-manager/ticket-decisions-2026-12-02.md; the session manager, 2026-12-02', 2, '2026-12-04', ADRM, 'planning', '', None),
]
S10 = json.load(open(os.path.join(HERE, '..', 'task-seed-10', 'items.json')))
S10 = S10.get('new', S10)
REL10 = {'Order page: Save menu dies': 'split-fix.zip', 'Get Local: a chosen town': 'getlocal-10mi.zip', 'Pulse: the open case stays': 'pulse-one-dialog.zip',
         'Home at 390: the photo credit': 'home-credit.zip', 'Marketplace: Search is a filled': 'market-search.zip', 'Place pop-up at 390': 'place-popup.zip'}
DUE10 = {1: '2026-12-10', 2: '2026-12-14', 3: '2026-12-21'}
for x in S10:
    rel = next((z for k, z in REL10.items() if x['what'].startswith(k)), '')
    T.append(('gate1', x['what'], x['why'][:400], x.get('source', 'handoffs/task-seed-10 (the UI/UX manager, 2026-12-02)'), int(x['priority']), DUE10[int(x['priority'])],
              UIUX, 'building' if rel else 'planning', rel, x.get('in_scope')))
# existing tickets: who has it now (only while nobody has it), and #149's release
OWN = {149: (LINE, 'releases-parallel.zip'), 150: (BUILDER, ''), 151: (BUILDER, ''), 152: (BUILDER, ''), 153: (BUILDER, '')}
ADRS = {77: ['0180'], 145: ['0180'], 146: ['0180'], 20: ['0172', '0098'], 3: ['0176', '0171'], 15: ['0178'], 16: ['0098', '0101'],
        17: ['0177'], 18: ['0101'], 19: ['0178'], 4: ['0171'], 5: ['0171'], 7: ['0171'], 6: ['0171', '0175'], 9: ['0173'], 8: ['0176'],
        84: ['0058', '0181'], 87: ['none']}
q = lambda s: 'NULL' if s is None else "'" + str(s).replace('\\', '\\\\').replace("'", "''") + "'"
md5 = lambda s: hashlib.md5(s.encode('utf-8')).hexdigest()
OPEN = "kind = 'fix' AND cleared_at IS NULL AND undone_at IS NULL"
LOGID = 'SET @l = (SELECT COALESCE(MAX(id), 0) + 1 FROM control_log);'   # explicit ids: staging's copies can lag their AUTO_INCREMENT (#377)
L = ['-- app/migrations/2026-12-02_task_seed_11b.sql: every piece of work in progress or ordered on the Work queue, each with the session',
     '-- working it and its state (the Founder\'s order of 2026-12-02 ~14:40 UTC), and each open ticket\'s decision (#1772), by',
     '-- handoffs/task-seed-11/seed11.py. New tickets only where their goal exists and no ticket has their (gauge, item); on existing',
     '-- tickets only who has it, while nobody does, by id and title\'s MD5 as read. Each logged first. Safe twice.',
     '-- 1. New tickets.']
for g, what, why, src, p, due, owner, stage, rel, scope in T:
    assert len(why) <= 400 and len(what) <= 255, what
    gauge, goal = G[g]
    L += ["SET @n = (SELECT COALESCE(MAX(id), 0) + 1 FROM control_gauge_tasks);",
          "SET @p = (SELECT id FROM control_gauge_tasks WHERE kind = 'fix' AND gauge = 'area:goals' AND item = %s ORDER BY id LIMIT 1);" % q(goal),
          ("INSERT INTO control_gauge_tasks (id, at, tz, gauge, item, kind, what, bucket, value, who, uid, why, source, owner, owner_at, rel, priority, ticket, stage, stage_at, parent_id, due_on, in_scope) "
           "SELECT @n, UTC_TIMESTAMP(), '', %s, %s, 'fix', %s, 'task', '', %s, 0, %s, %s, %s, %s, %s, %d, 'work', %s, UTC_TIMESTAMP(), @p, %s, %s FROM DUAL "
           "WHERE @p IS NOT NULL AND NOT EXISTS (SELECT 1 FROM control_gauge_tasks WHERE gauge = %s AND item = %s);") % (
              q(gauge), q(what), q(what), q(WHO), q(why), q(src[:255]), q(owner), 'UTC_TIMESTAMP()' if owner else 'NULL', q(rel), p, q(stage), q(due), q(scope), q(gauge), q(what))]
L.append('-- 2. Who has the existing ones now (only while nobody has it), and #149\'s release.')
for i, (who, rel) in sorted(OWN.items()):
    c = "FROM control_gauge_tasks WHERE id = %d AND MD5(item) = '%s' AND %s AND owner = ''" % (i, md5(FIX[i]['item']), OPEN)
    L.append(LOGID); L.append("INSERT INTO control_log (id, at, tz, kind, proc, what, who, why) SELECT @l, UTC_TIMESTAMP(), '', 'control', '', %s, %s, '' %s;" % (q('Task #%d taken by %s%s (the Founder\'s order of 2026-12-02: every piece of work on the queue with who is working it)' % (i, who, (', being fixed in ' + rel) if rel else '')), q(WHO), c))
    L.append("UPDATE control_gauge_tasks SET owner = %s, owner_at = UTC_TIMESTAMP()%s WHERE id = %d AND MD5(item) = '%s' AND %s AND owner = '';" % (q(who), (", rel = %s, stage = 'building', stage_at = UTC_TIMESTAMP()" % q(rel)) if rel else '', i, md5(FIX[i]['item']), OPEN))
L.append('-- 3. Each open ticket\'s decision as the ADR manager mapped it (#1772), once.')
for i, adrs in sorted(ADRS.items()):
    for a in adrs:
        c = ("FROM control_gauge_tasks WHERE id = %d AND MD5(item) = '%s' AND %s AND NOT EXISTS (SELECT 1 FROM control_gauge_task_adrs WHERE task_id = %d AND adr = '%s' AND removed_at IS NULL)" % (i, md5(FIX[i]['item']), OPEN, i, a))
        L.append(LOGID); L.append("INSERT INTO control_log (id, at, tz, kind, proc, what, who, why) SELECT @l, UTC_TIMESTAMP(), '', 'control', '', %s, %s, '' %s;" % (q('Task #%d %s' % (i, 'decision none attached: no decision applies' if a == 'none' else 'decision %s attached (the ADR manager\'s map, 2026-12-02)' % a)), q(WHO), c))
        L.append("SET @a = (SELECT COALESCE(MAX(id), 0) + 1 FROM control_gauge_task_adrs);")
        L.append("INSERT INTO control_gauge_task_adrs (id, task_id, adr, at, who) SELECT @a, %d, '%s', UTC_TIMESTAMP(), %s %s;" % (i, a, q(WHO), c))
open(os.path.join(HERE, 'build', 'app', 'migrations', '2026-12-02_task_seed_11b.sql'), 'w', encoding='utf-8').write('\n'.join(L) + '\n')
json.dump({'new': [{'goal': g, 'gauge': G[g][0], 'parent': G[g][1], 'what': w, 'why': y, 'source': s, 'stage': st, 'owner': o, 'rel': r, 'priority': p, 'due': d, 'ticket': 'work'}
                   for g, w, y, s, p, d, o, st, r, _ in T]}, open(os.path.join(HERE, 'items.json'), 'w', encoding='utf-8'), indent=1, ensure_ascii=False)
print(len(T), 'new tickets;', len(OWN), 'owners;', sum(len(v) for v in ADRS.values()), 'decisions')
