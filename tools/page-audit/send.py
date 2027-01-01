#!/usr/bin/env python3
"""Send a build to the site through git (decisions/0159 §5, Phase 6).

    python3 tools/page-audit/send.py <zip> --mirror <traverse-3way-sync checkout> --note "…built on Sync: <time>"

release.json must name its Work-queue ticket ("ticket": its id, or a seeded ticket's exact title; ticket.py): without one
nothing is sent (Jason, 2026-11-28). It runs the zip check (it must pass), records the zip in the delivery log, and copies it into releases/inbox/. Then
commit, open a PR and merge it into main: within 10 minutes the live site takes it onto staging as a release (or at once
with Releases ▾ → Check for builds on the site manager). After Jason publishes it, run the sync and
`deliveries.py verify` as for any delivery.

Check-out (decisions/0161 §8): before the zip check it takes the zip's claims for this session (each new file and each
kept-line edit as add, each edit of existing code as a change on the functions or entries it touches), tagged with the
zip's name, so a session that forgot to claim still can't collide. A clash stops the send. The claims are released when
`deliveries.py verify` finds the release live.
"""
import glob, json, argparse, os, re, shutil, subprocess, sys, zipfile

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import checkout  # noqa: E402
import zipcheck  # noqa: E402  (#2622: the add-only rule and its comment-free SQL)
from donewhen import ticket_done_when  # noqa: E402  (guard()'s; #2397 moved it beside what reads it)
import donewhen  # noqa: E402
import rules_gen  # noqa: E402
import package_gate  # noqa: E402
import map_check  # noqa: E402
import rules_check  # noqa: E402
import next_step  # noqa: E402
import refusal_reasons  # noqa: E402
import mirror_view  # noqa: E402  (sm-preflight-send-drift: the mirror at its HEAD)
import ticket as ticket_rule  # noqa: E402

HERE = os.path.dirname(os.path.abspath(__file__))
DOCS = os.path.normpath(os.path.join(HERE, '..', '..'))


CODED = 'coded where it was made'      # the door's, the claims' and the zip check's reasons are added there
SESSION_ONLY = 'never on a handover'   # a refusal release-send.yml can't meet, so it has no public reason


# sm-send-check (support move 1169): `send.py --check` collects every refusal here instead of exiting at the first, so one run names them all
# (release #326 r3d2b2 took five person-approved sends on 2026-12-31, each refused for one new reason). None: the real send, which exits.
CHECK = None
CHECK_NESTED = 'TV_SEND_CHECK_NESTED'   # set while --check runs named tests: a --check inside one leaves them to the outer run


class Stop(Exception):
    """--check: a refusal after which nothing further can be read (no release.json, or not JSON)."""


def refuse(msg, code, tool='send.py', fatal=False, **facts):
    """Exit with the refusal and its Next step (no dead ends, decisions/0184 §5's note): every refusal says what resolves it. code: its public
    reason (#2397; refusal_reasons.CODES), with the facts it names. CODED with nothing added says so: a reason that isn't classified.
    Under --check (CHECK a list) the refusal is kept and the checks go on; fatal: none after it can run."""
    if code == CODED:
        if not refusal_reasons.count():
            refusal_reasons.uncoded(tool, sys._getframe(1).f_code.co_name if tool == 'send.py' else '')
    elif code != SESSION_ONLY:
        refusal_reasons.add(code, **facts)
    if CHECK is not None:
        CHECK.append(next_step.add(msg, 'send'))
        if fatal:
            raise Stop()
        return
    sys.exit(next_step.add(msg, 'send'))


MAX_FILES = 400   # Releases: "a release carries at most 400" (the site's own refusal)


SITE_DIRS = {'sync-app/': 'app/', 'sync-storage/': 'website/', 'sync-trvgo/': 'trvgo/'}


def mirror_in_place(mirror, zpath):
    """#1136 r12 (#13's call 13-261212045502): the live mirror is the live copy, never a workspace. A file the zip carries that was
    edited in the mirror itself is put back from the mirror's own commit (the zip holds the change), so the checks compare the zip
    with what is live and the send isn't logged as no change. Returns the site paths put back."""
    r = subprocess.run(['git', '-C', mirror, 'status', '--porcelain', '--'] + list(SITE_DIRS), capture_output=True, text=True)
    if r.returncode != 0:
        return []
    with zipfile.ZipFile(zpath) as z:
        mine = set(z.namelist())
    back = []
    for line in r.stdout.splitlines():
        st, path = line[:2], line[3:].strip().strip('"')
        site = next((v + path[len(k):] for k, v in SITE_DIRS.items() if path.startswith(k)), '')
        if not site or site not in mine:
            continue
        if st.strip() == '??':   # a new file the session wrote into the mirror: the zip carries it, the mirror never had it
            os.remove(os.path.join(mirror, path))
        else:
            subprocess.run(['git', '-C', mirror, 'checkout', '-q', 'HEAD', '--', path], check=True)
        back.append(site)
    return back


def ahead_of(a):
    """#2564: the later-ordered releases (stems) this one sends over, as release_send.py read the Project Manager's recorded order."""
    return [x.strip()[:-4] if x.strip().endswith('.zip') else x.strip() for x in (getattr(a, 'ahead_of', '') or '').split(',') if x.strip()]


def claim_items(a):
    """The zip's (path, names, kind) to claim, as take_claims and --check's dry run read them."""
    return [(p, names, kind) for p, kind, names in checkout.zip_changes(a.zip, a.mirror)]


def apply_claims(d, a, name, session, items):
    """checkout.take on claims d, as the send takes them: take_claims saves the result to main, --check keeps it in memory only."""
    # #2061 (Jason's move 14443): a clash with a holder whose work isn't active releases that claim first, said on both tickets
    over = checkout.replaced_names(a.zip) | {x + '.zip' for x in ahead_of(a)}   # #2564: later-ordered releases' claims hold nothing against it
    return checkout.take(d, session, items, '', name, a.mirror, replaces=over,   # '': a claim taken earlier keeps its own why; a new one says 'release <zip>'
                         free={'by': os.environ.get('PM_AS') or session})


def take_claims(a, name):
    """Claim the zip's files for this session and this release (decisions/0161 §8). A clash stops the send; a claim that
    can't be written (offline, a refused push) is said and the zip check still checks the clashes."""
    session = checkout.my_session(a.session)
    if not session:
        print('Check-out: no session id (--session), so the zip\'s files weren\'t claimed.')
        return
    items = claim_items(a)
    if not items:
        return
    try:
        res = checkout.save(lambda d: apply_claims(d, a, name, session, items),
                            'Check-out: %s claims the files of %s' % (session, name))
    except SystemExit as e:
        print('Check-out: the claims weren\'t written (%s). Sending anyway; the zip check still checks for clashes.' % e)
        return
    for c in res.get('freed') or []:
        print('Check-out released (its holder\'s work isn\'t active: %s): %s' % (c['freed_why'], checkout.describe(c)))
    if res.get('freed'):
        checkout.record_freed(res['freed'], session, getattr(a, 'ticket', '') or '')
    if res.get('refused'):
        for code, path, part in res.get('parts') or []:
            refusal_reasons.add(code, path=path, name=part)
        print('Check-out refused (nothing was claimed, nothing sent):')
        for r in res['refused']:
            print('  ' + next_step.add(r, 'checkout'))
        sys.exit(1)
    for c in res['taken']:
        print('Claimed: ' + checkout.describe(c))
    for n in res['notes']:
        print('Note: ' + n)


# What the site's Releases page refuses or strands, caught before sending (session manager, 2026-11-18, after #70, #106,
# #108 and #109): the same add-only rule as Releases.php's checks, a switch the site knows, a name never sent before.
# #2622: one copy of the rule, zipcheck's (Releases::addOnlyProblem's twin), read without comments
NOT_ADD_ONLY = zipcheck.NOT_ADD_ONLY


MIG_TABLE = re.compile(r'\b(?:ALTER\s+TABLE|CREATE\s+TABLE(?:\s+IF\s+NOT\s+EXISTS)?|INSERT\s+(?:IGNORE\s+)?INTO|REPLACE\s+INTO|UPDATE|DELETE\s+FROM|CREATE\s+(?:UNIQUE\s+)?INDEX\s+\S+\s+ON)\s+`?(\w+)`?(?!\s*\.)', re.I)


def moved_tables(mirror):
    """#1126 r5 (R34): the tables DataMove::GROUPS moves out of the main database (less STAY_MAIN), read from the live mirror's
    sync-app/admin/DataMove.php; they are reached through Database::t, never by a migration (which runs on the main database)."""
    src = os.path.join(mirror, 'sync-app', 'admin', 'DataMove.php')
    if not os.path.exists(src):
        return set()
    text = open(src, encoding='utf-8', errors='replace').read()
    g = re.search(r'const\s+GROUPS\s*=\s*\[(.*?)\n\s*\];', text, re.S)
    stay = re.search(r'const\s+STAY_MAIN\s*=\s*\[(.*?)\];', text, re.S)
    body = re.sub(r'/\*.*?\*/', ' ', g.group(1), flags=re.S) if g else ''
    out = set()
    for grp in re.findall(r"=>\s*\[\s*'[^']*'\s*,\s*\[(.*?)\]", body, re.S):
        out |= set(re.findall(r"'(\w+)'", grp))
    return out - (set(re.findall(r"'(\w+)'", stay.group(1))) if stay else set())


def migration_db_problem(sql, moved):
    """'' or why a migration is refused at PRE-STAGE: it names a table that lives in its group's own database (#1126 r5: release #578's
    ALTER TABLE ai_jobs ran on the main database, found no ai_jobs and withdrew the release on staging)."""
    for m in MIG_TABLE.finditer(sql):
        if m.group(1) in moved:
            return ('names ' + m.group(1) + ', which lives in its own database (DataMove::GROUPS, Database::t), not the main one a '
                    'migration runs on (R34). Add it in code, in that table\'s database (as AiClient::hasCached adds ai_jobs.tokens_cached), '
                    'or find the table\'s database first')
    return ''


def needs_map(files):
    """A release that changes a page or an endpoint names its integration map (ticket #2271; decisions/0184 §3's note): the admin's and
    UI's parts, trvgo's pages and any website/ PHP (pages and endpoints alike)."""
    return [n for n in files if n != 'release.json' and (n.startswith(('app/admin/', 'app/ui/', 'trvgo/')) or (n.startswith('website/') and n.endswith('.php')))]


def map_problems(plan, files, zpath, mirror):
    """[] when the map is named (or not needed) and Go; else the reasons. The map is in this working tree under map_check.MAP_RULE (#2624)."""
    named = str(plan.get('map') or '').strip()
    pages = needs_map(files)
    if not named:
        if pages:
            refusal_reasons.add('no-map')
            return ['no integration map: this release changes %s, so release.json must name its "map" (handoffs/<ticket>-map.json, the fixed template: python3 tools/page-audit/map_check.py --template; decisions/0184 §3\'s note)'
                    % ', '.join(pages[:3]) + (' and %d more' % (len(pages) - 3) if len(pages) > 3 else '')]
        return []
    f = os.path.normpath(os.path.join(DOCS, named))
    if not map_check.map_path_ok(named, plan.get('ticket')):   # #2624: the one rule release-send's overlay also reads, so preflight agrees
        refusal_reasons.add('map/no-file', map=named)
        return ['release.json\'s "map" is %s, which release-send never lays over main\'s tree: a map is %s' % (named, map_check.MAP_RULE)]
    if not f.startswith(DOCS + os.sep) or not os.path.isfile(f):
        refusal_reasons.add('map/no-file', map=named)
        return ['release.json\'s "map" is %s, which isn\'t a file in this working tree (%s)' % (named, map_check.MAP_RULE)]
    go, res = map_check.check(f, mirror, zpath, DOCS)
    if not go:
        for i, ok, _w in res:
            if not ok:
                refusal_reasons.add('map/item', map=named, item=i.strip())
        return ['the integration map %s is a No-go: ' % named + '; '.join('%s (%s)' % (i, w) for i, ok, w in res if not ok)[:900]]
    rgo, rres, _gaps = rules_check.check(f, zpath, DOCS, mirror=mirror)   # the rules registry (#2276): every rule that applies to this map's kinds of change
    for i, ok, _w in rres:
        if not ok:
            refusal_reasons.add('rules', map=named, item=i)
    return [] if rgo else ['the rules check on %s is a No-go: ' % named + '; '.join('%s (%s)' % (i, w) for i, ok, w in rres if not ok)[:900]]


def failure_problems(contents, mirror):
    """FAILURE-IS-A-TICKET (#2276): a failure path the release adds that only logs is refused, map or no map (code live already has is never refused)."""
    return rules_check.failure_problems(contents, mirror, DOCS)


def door_problems(plan, files, contents, note, zpath, mirror):
    """The door's refusals (package gate, map, failure-is-a-ticket): the one function release-send's send job and a builder's preflight
    reach, both through run() on the mirror at its HEAD (sm-preflight-send-drift, move 2972), so the two can't drift."""
    door = package_gate.problems(plan, [n for n in files if n != 'release.json'], note, mirror, tree_tests(DOCS), contents=contents)
    door += map_problems(plan, files, zpath, mirror)
    door += failure_problems(contents, mirror)
    return door


def tree_tests(docs):
    """The test files under tools/*-tests/ in the working tree, as repo paths (#2067 r2i)."""
    out = set()
    for d in glob.glob(os.path.join(docs, 'tools', '*-tests')):
        for root, _, fs in os.walk(d):
            for f in fs:
                out.add(os.path.relpath(os.path.join(root, f), docs).replace(os.sep, '/'))
    return out


def guard(a, name, plan, z):
    stem = name[:-4]
    if os.path.exists(os.path.join(DOCS, 'deliveries', stem + '.json')):
        refuse(name + ' was sent before (deliveries/' + stem + '.json): the site won\'t take the same name twice. '
                 'Give the rebuilt zip a new name (e.g. ' + stem + '-2.zip).', 'name-used')
    bad = [n for n in z.namelist() if not n.endswith('/') and n != 'release.json' and n.split('/')[0] not in ('app', 'website', 'trvgo')]
    if bad:   # the site refuses these ("not under app/, website/ or trvgo/"; #377's -4): caught here, at the cause
        for n in bad[1:]:
            refusal_reasons.add('not-site-path', path=n)
        refuse('Refused: ' + ', '.join(bad[:5]) + ' is not under app/, website/ or trvgo/ (R11, R13): tests and notes stay in the traversence repo. Take them out of the zip.', 'not-site-path', path=bad[0])
    sw = str(plan.get('switch', '') or '').strip()
    if sw:
        known = False
        for src in (os.path.join(a.mirror, 'sync-app', 'lib', 'Switches.php'),):
            if os.path.exists(src) and ("'" + sw + "' =>") in open(src, encoding='utf-8', errors='replace').read():
                known = True
        if 'app/lib/Switches.php' in z.namelist() and ("'" + sw + "' =>") in z.read('app/lib/Switches.php').decode('utf-8', 'replace'):
            known = True
        if not known:
            refuse('release.json\'s "switch" is "' + sw + '", which isn\'t a switch on the live site or in this zip\'s '
                     'Switches.php: the release would stop at Planned. Use "" for a release without one.', 'switch')
    # the ticket's Done-when checks the look runs on staging (queue move 25, part c): malformed ones are refused here, and a
    # release that draws pages without any is said plainly (its verdict reads only "nothing got worse")
    import reach
    why = reach.done_when_problems(plan)
    if why:
        refuse('release.json: ' + why + '.', 'done-when')
    if not plan.get('done_when') and reach.draws_pages([n for n in z.namelist() if not n.endswith('/') and n != 'release.json']):
        print('Note: this release draws pages and its release.json names no "done_when" checks: its look checks only that '
              'nothing got worse, not that it does what the ticket asked (queue move 25, part c).')
    # #2067 (0183 §2): the ticket's Done when, as the site's list carries it, read into what the look checks on staging; a
    # release that draws pages for a ticket whose Done when names nothing checkable there names its own checks or says why
    dwt = ticket_done_when(plan.get('ticket'))
    draws = reach.draws_pages([n for n in z.namelist() if not n.endswith('/') and n != 'release.json'])
    why = donewhen.problems(dwt, plan, draws, donewhen.sections(a.mirror))
    if why:
        refuse('Refused at PRE-STAGE (nothing was claimed, nothing sent): ' + why + '.', 'done-when')
    # #2067 r2i: a test the Done when or release.json names must be beside the zip before it is sent (land.py checks the commit too)
    miss = donewhen.missing_tests(dwt, plan, tree_tests(DOCS))
    if miss:
        gone = [s for s, _w in donewhen.named_tests(dwt, plan) if not donewhen.test_found(s, tree_tests(DOCS))]
        for s in gone[1:]:
            refusal_reasons.add('missing-tests', test=s)
        refuse('Refused at PRE-STAGE (nothing was claimed, nothing sent): ' + donewhen.missing_why(miss).replace('in the commit being landed', 'in this working tree') + '.', 'missing-tests', test=gone[0])
    # #2067 r2j (the senior CEO, 2026-12-17: "send.py refuses a zip whose ticket's named tests fail locally, so red work never reaches
    # staging; the staging gate stays as backstop"): the named tests run here as the staging look runs them (donewhen.run_tests: the live
    # mirror with this zip laid over it, no secret in their environment); one that fails refuses the send, one that can't run here is said
    _p, named, _l = donewhen.checks_for(dwt, plan, donewhen.sections(a.mirror))
    if named and not os.path.isdir(os.path.join(a.mirror, 'sync-app', 'lib')):
        print('Named tests not run here: the mirror has no sync-app/lib (the staging look runs them).')
    elif named and getattr(a, 'door_only', False):
        print('Named tests not run in the door-only check (#2383: release-send.yml ran them in its send job; the staging look runs them).')
    elif named and CHECK is not None and os.environ.get(CHECK_NESTED):
        print('Named tests not run: this --check runs inside a named test of another --check (a test that runs send.py --check on itself, '
              'as preflight-parity-test.py does, would run without end). The outer --check runs them.')
    elif named:
        if CHECK is not None:   # --check runs the named tests past earlier refusals, so a test that calls --check on itself would recurse
            os.environ[CHECK_NESTED] = '1'
        ran = donewhen.run_tests(named, a.mirror, z.filename, docs=DOCS, strict_lay=bool(plan.get('map')))
        for r in ran:
            print('Named test %s: %s' % (r['test'], 'passes' if r['ok'] else ('could not run here (%s): the staging look runs it' % r['why'] if r['ok'] is None else 'FAILS: ' + r['why'])))
        bad = [r for r in ran if r['ok'] is False]
        if bad:
            for r in bad[1:]:
                refusal_reasons.add('named-test', test=r['test'])
            refuse('Refused at PRE-STAGE (nothing was claimed, nothing sent): its named tests fail here as the staging look would run them: '
                     + '; '.join('%s (%s)' % (r['test'], r['why'][:200]) for r in bad)[:900] + '. Fix the build (or the test) and send again (#2067 r2j).', 'named-test', test=bad[0]['test'])
    if dwt:
        p_, t_, l_ = donewhen.checks_for(dwt, plan, donewhen.sections(a.mirror))
        print('Done when on staging: ' + ('; '.join([c['page'] + ' shows "' + c['shows'] + '"' for c in p_] + [t['test'] + ' passes' for t in t_]) or 'none')
              + (' · left for the verify on live: ' + '; '.join(l_)[:300] if l_ else ''))
    # 0182 build 4 (#699): the rules the zip's paths meet, from rules.json (generated from CLAUDE.md and the decisions); said, never a refusal
    try:
        meet = rules_gen.applying(rules_gen.build(), [n for n in z.namelist() if not n.endswith('/')])
        if meet:
            print('Rules that apply (rules.json): ' + '; '.join(i + (' [' + c + ']' if c else '') for i, _t, c in meet))
        # the shipped copy is read once the live mirror has it; a zip that carries a newer one is the fix
        if 'app/data/rules.json' not in z.namelist():
            why = rules_gen.stale(DOCS, os.path.join(a.mirror, 'sync-app', 'data', 'rules.json'))
            if why and os.path.exists(os.path.join(a.mirror, 'sync-app', 'data', 'rules.json')):
                print('Note: ' + why + ': the Task Briefs carry the older rules until a release ships it.')
    except Exception as e:   # never blocks a send
        print('Note: rules.json not read (' + str(e)[:120] + ')')
    removes = plan.get('removes') or []
    moved = moved_tables(a.mirror) if any(p.startswith('app/migrations/') for p in z.namelist()) else set()
    for p in z.namelist():
        if not (p.startswith('app/migrations/') and p.endswith('.sql')):
            continue
        sql = zipcheck._sql_clean(zipcheck.unwrap_exec(z.read(p).decode('utf-8', 'replace')))   # comments out, outside quotes (#2622: as the site reads it)
        why = migration_db_problem(sql, moved)
        if why:
            refuse('Refused at PRE-STAGE (nothing was claimed, nothing sent): ' + p + ' ' + why + '.', 'wrong-database', path=p)
        m = NOT_ADD_ONLY.search(sql)
        if m and not removes:
            refuse(p + ' isn\'t add-only ("' + m.group(0) + '"): the site\'s "Migrations only add" check fails it. Add a new '
                     'column or table instead (decisions/0162); a removal only of a rollback\'s leftover, named under "removes".', 'not-add-only', path=p)
        if re.search(r'\b(UPDATE|DELETE\s+FROM)\b', sql, re.I) and not plan.get('data_reason'):
            refuse(p + ' changes data (UPDATE/DELETE): release.json needs "data_reason" (decisions/0162).', 'data-reason', path=p)


def fence_check(zpath, mirror, ticket):
    """An agent's release (P3-6; Jason's ruling, 2026-12-11, #1014 move 6005, pipeline A7): it starts from its request in
    build-requests.json and names its ticket in release.json ("team_ticket"), so the site reviews its effect on staging: a
    release whose after look changes a visitor-facing page holds for the Design reviewer and its Tier 4 executive
    (Releases::agentGate). The reach fence no longer refuses it here; only a ticket the Team holds for the Founder
    (brief_to "founder": its front:<id> setting) is refused. reach.py's pages are printed for the record."""
    try:
        reqs = json.load(open(os.path.join(DOCS, 'site-audit', 'results', 'build-requests.json'))).get('requests', [])
    except Exception:
        reqs = []
    req = next((r for r in reqs if int(r.get('id', 0) or 0) == ticket), None)
    if req is None:
        refuse(f'Ticket #{ticket} isn\'t in build-requests.json: a build for an agent\'s brief starts from its request there.', 'team-ticket')
    if req.get('brief_to') == 'founder':
        refuse(f'Ticket #{ticket} is held for the Founder (the Team\'s front:{ticket} setting): it isn\'t a build session\'s to send.', 'team-ticket')
    try:
        rj = json.loads(zipfile.ZipFile(zpath).read('release.json'))
    except Exception:
        rj = {}
    if int(rj.get('team_ticket') or 0) != ticket:
        refuse(f'release.json needs "team_ticket": {ticket}: the site reads it to review an agent\'s release on staging (A7).', 'team-ticket')
    try:
        sys.path.insert(0, HERE)
        import reach
        z = zipfile.ZipFile(zpath)
        names = [n for n in z.namelist() if not n.endswith('/') and n != 'release.json']
        out = reach.fence(mirror, names, {n: z.read(n).decode('utf-8', 'replace') for n in names if n.endswith('.sql')})
    except Exception as e:
        out = {'(reach not read)': [str(e)[:120]]}
    if out:
        print('An agent\'s release (ticket #%d): it may reach visitor-facing pages (%s); its staging look decides, and a change there holds for its reviews.'
              % (ticket, '; '.join(f + ' → ' + ', '.join(p[:3]) for f, p in list(out.items())[:4])[:400]))
    else:
        print(f'An agent\'s release (ticket #{ticket}): every file stays in the backend.')


# #1136 r5 (the CEO at Jason's direction, 2026-12-11): a release that touches the pipeline is sent only once the end-to-end chain test
# (tools/batch-tests/e2e_chain_test.php: intake → … → Done, the tools-only path, a paused ticket getting no call from any path) passes
# on the live mirror with the zip's files over it. It needs php and a test MariaDB (DB_HOST, DB_USERNAME, DB_PASSWORD; never a live one).
PIPELINE = ('app/lib/TaskCall.php', 'app/lib/QueueReview.php', 'app/lib/QueueDispatch.php', 'app/lib/GaugeTasks.php', 'app/lib/DraftCheck.php',
            'app/lib/TeamRunner.php', 'app/lib/ReleaseWatch.php', 'app/lib/PmCommand.php', 'app/lib/QueueTruth.php', 'app/lib/BatchRun.php',
            'app/lib/Releases.php', 'app/lib/StagingSync.php', 'app/lib/UsageMeter.php')
E2E = os.path.join(DOCS, 'tools', 'batch-tests', 'e2e_chain_test.php')


def pipeline_check(zpath, mirror):
    """'' when the zip touches no pipeline file or the chain test passes on mirror + zip; else why it is refused (donewhen.chain_compare: #2397
    moved the comparison there, so a session runs the same one with donewhen.py tests --test and never loads this file)."""
    r = donewhen.chain_compare(zpath, mirror, PIPELINE, E2E, DOCS)
    for line in r['say']:
        print(line)
    if r['why']:
        chain = os.path.relpath(E2E, DOCS).replace(os.sep, '/')
        if r['ok'] is None:
            refusal_reasons.add('chain-test/not-run', test=chain)
        else:
            for how, f in [('', f) for f in r['new']] + [(k, f) for k in ('missing', 'skipped') for f in r[k]] or [('', refusal_reasons.NONE_NAMED)]:   # a check's name is public only once main's test file is seen to hold it (verify())
                refusal_reasons.add('chain-test/fails', test=chain, check=f, **({'how': how} if how else {}))
    return r['why']


def more_refused(more):
    """#2067 r2e: release.json's "more" the site would drop ('' when fine): it must be a non-empty string naming what comes next. r2d's
    "more": true was dropped by the site's Releases::take (a string only), so its Live closed #2061 as if it were the last part."""
    if more is None or (isinstance(more, str) and more.strip()):
        return ''
    return ('release.json\'s "more" is %s: write it as a string naming the releases still to come (e.g. "r3: …; r4: …"), or leave it '
            'out for the last part (#2067: "more": true was dropped, and its Live closed #2061).' % json.dumps(more))


def zipcheck_args(a):
    """zipcheck.py's flags, as the send runs it (the same list for the real send and --check)."""
    return [a.zip, '--mirror', a.mirror, '--docs', DOCS] + (['--drops', a.drops] if a.drops else []) \
        + (['--session', a.session] if a.session else []) + (['--callers-checked', a.callers_checked] if a.callers_checked else []) \
        + (['--allow-pending', ','.join(x for x in [a.allow_pending] + ahead_of(a) if x)] if (a.allow_pending or ahead_of(a)) else []) \
        + (['--no-service-defs'] if a.door_only else [])


def zipcheck_blocks(out):
    """The BLOCK findings in zipcheck's output, each with the lines under it: [text]."""
    found, head = [], False
    for line in out.splitlines():
        st = line.strip()
        if st.startswith('BLOCK'):
            found.append(st)
            head = not line.startswith(' ')   # a section's heading gathers the indented lines under it; an indented BLOCK is one finding
        elif head and line.startswith('  ') and st:
            found[-1] += '\n     ' + st
        else:
            head = False
    return found


def check_after_door(a, name):
    """--check past the door: the claims the send would take (checkout.take on main's claims, in memory: nothing saved), the agent fence,
    the zip check (zipcheck.main itself, reading those in-memory claims, as the real send's zipcheck reads them on main once taken), and
    the inbox name. Every problem goes into CHECK; nothing is claimed, recorded or copied."""
    import contextlib, io
    session = checkout.my_session(a.session)
    claims = None
    if not session:
        CHECK.append('Check-out: no session id (--session), so the send would claim nothing and the zip check counts every change as '
                     'unclaimed. Next: give --session <your session id> (get_session, no id).')
    else:
        items = claim_items(a)
        try:
            claims = checkout.load(DOCS)
        except SystemExit as e:
            print('Check-out: main\'s claims not read (%s); the zip check reads them itself.' % e)
        if claims is not None and items:
            res = apply_claims(claims, a, name, session, items)
            for r in res.get('refused') or []:
                CHECK.append('Check-out would refuse (nothing claimed): ' + next_step.add(r, 'checkout'))
            if res.get('refused'):
                claims = checkout.load(DOCS, fetch=False)   # a refused take leaves its copy part-changed: the zip check reads main's
            for c in res.get('freed') or []:
                print('Check-out would release (its holder\'s work isn\'t active: %s): %s' % (c['freed_why'], checkout.describe(c)))
    if a.team_ticket:
        fence_check(a.zip, a.mirror, a.team_ticket)
    buf = io.StringIO()
    with contextlib.redirect_stdout(buf):
        try:
            zipcheck.main(zipcheck_args(a), claims=claims)
            rc = 0
        except SystemExit as e:
            rc = e.code if isinstance(e.code, int) else 1
            if isinstance(e.code, str):
                print(e.code)
    out = buf.getvalue()
    print(out.rstrip())
    if rc:
        blocks = zipcheck_blocks(out)
        CHECK.extend(('The zip check: ' + b + ('' if 'Next:' in b else '\n     Next: fix it in the zip (or pull the mirror and rebuild on the newest live copy, R10), then run --check again.'))
                     for b in blocks)
        if not blocks:
            CHECK.append('The zip check didn\'t pass (exit %s; its output above). Next: fix what it names, then run --check again.' % rc)
    if os.path.exists(os.path.join(DOCS, 'releases', 'inbox', name)):
        CHECK.append('releases/inbox/%s is in the inbox already. Next: give the rebuilt zip a new name (e.g. %s-2.zip).' % (name, name[:-4]))


def check_report(found):
    """--check's summary: every problem with its fix, then the exit code (0 only when clean)."""
    print('')
    if not found:
        print('send.py --check: clean. Every check of the send passed (nothing was sent, written or claimed). Now ask for the send.')
        return 0
    items = []
    for f in found:   # the door's one refusal lists its reasons: each is its own problem here, with its own fix
        head, _, rest = f.partition('\n - ')
        items += ['At the door: ' + x for x in rest.split('\n - ')] if rest and head.startswith('Refused at the door') else [f]
    items = [x.replace('run send.py again', 'run send.py --check again') for x in items]
    print('send.py --check: %d problem%s (nothing was sent, written or claimed). Fix each, then run --check again until it is clean:'
          % (len(items), '' if len(items) == 1 else 's'))
    for i, f in enumerate(items, 1):
        print('%2d. %s' % (i, f))
    return 1


def cli():
    ap = argparse.ArgumentParser()
    ap.add_argument('zip')
    ap.add_argument('--mirror', required=True)
    ap.add_argument('--note', required=True, help='what it is, ending "built on Sync: <time>"')
    ap.add_argument('--drops', default='')
    ap.add_argument('--session', default='')
    ap.add_argument('--callers-checked', default='')
    ap.add_argument('--allow-pending', default='', help="pending zips (by name) this one is built on, e.g. a release of yours whose files the sync put back")
    ap.add_argument('--ahead-of', default='', help='#2564: later releases (by name) the Project Manager\'s recorded order puts after this one: '
                    'it sends over their claims (release_send.py reads the order; their claims stay)')
    ap.add_argument('--team-ticket', type=int, default=0, help='P3-6, A7: the Work queue ticket whose agent brief this build is; the site reviews its effect on staging (refused only when the Team holds the ticket for the Founder)')
    ap.add_argument('--door-only', action='store_true', help='#2383: the data-only door (no named tests, no chain test, no service-defs php): '
                    'release-send.yml\'s land job, with main\'s code, after its send job ran the tests')
    ap.add_argument('--check-only', action='store_true', help='#2540: release_send.py preflight: every check release-send\'s send job runs '
                    '(the door, the guard, the named tests, the chain test), then stop: no claims, zip check, delivery record or inbox copy')
    ap.add_argument('--check', action='store_true', help='sm-send-check: every check the send makes, its claims and zip check included '
                    '(the claims taken in memory only), each problem with its fix, all in one run; sends nothing, writes nothing to main, '
                    'claims nothing. Run it until it is clean, then send')
    a = ap.parse_args()
    if a.check:
        if a.door_only:
            refuse('Refused: --check runs every check of the send; it never goes with --door-only.', SESSION_ONLY)
        global CHECK
        CHECK = []
        a.check_only = True   # every step below that claims, writes or changes the mirror is skipped as for --check-only
        try:
            run(a)
        except Stop:
            pass
        sys.exit(check_report(CHECK))
    run(a)


def run(a):
    """main() on the mirror as it is live: its committed HEAD (mirror_view.committed), never a builder's edits in its working tree
    (sm-preflight-send-drift, move 2972 (a)). A clean mirror (release-send's fresh checkout) is read in place; a dirty one through a
    worktree at HEAD, so preflight's --check and release-send's send read the same bytes. mirror_in_place still puts back the real
    mirror's copies of the zip's files on a send."""
    try:
        view = mirror_view.committed(a.mirror)
        path = view.__enter__()
    except RuntimeError as e:
        refuse('Refused (nothing was claimed, nothing sent): ' + str(e) + '.', SESSION_ONLY, fatal=True)   # only a builder's own mirror can be dirty
        return
    a.live_mirror, a.mirror = a.mirror, path
    if path != a.live_mirror:
        print('The mirror has edits in its working tree: every check reads it at its commit (HEAD), as release-send does.')
    try:
        main(a)
    finally:
        a.mirror = a.live_mirror
        view.__exit__(None, None, None)


def main(a):
    """The send itself, on cli()'s arguments (preflight-parity-test.py reads this function's order: the check-only stop before the claims)."""
    if a.door_only and os.environ.get('GITHUB_ACTIONS') != 'true':   # #2383: only release-send.yml's land job, after its send job ran the tests
        refuse('Refused: --door-only skips the named tests and the chain test, so it runs only in release-send.yml\'s land job.', SESSION_ONLY)
    if a.check_only and a.door_only:   # #2540 (ADR condition 2): a check-only run is the send job's whole check, never the land job's door
        refuse('Refused: --check-only runs every check of the send job; it never goes with --door-only.', SESSION_ONLY)
    if a.door_only:
        a.note = 'Door-only in release-send.yml (its named tests ran in the send job): ' + a.note   # the note still ends "built on Sync: …"
    name = os.path.basename(a.zip)
    if not name.endswith('.zip') or not all(c.isalnum() or c in '._-' for c in name):
        refuse('The zip\'s name may hold letters, digits, ".", "_" and "-" only (the site refuses others).', 'name-used')
    with zipfile.ZipFile(a.zip) as z:
        if 'release.json' not in z.namelist():
            refuse('No release.json at the zip\'s top: give it a title, why, proposals and switch.', 'release-json', fatal=True)
        try:
            plan = json.loads(z.read('release.json'))
        except ValueError:
            refuse('release.json isn\'t valid JSON.', 'release-json', fatal=True)
        why = ticket_rule.check(plan.get('ticket'))   # no release without its Work-queue ticket (Jason, 2026-11-28); before anything is claimed or recorded
        if why:
            refuse('Refused (nothing was claimed, nothing sent): release.json has ' + why, 'ticket')
        why = more_refused(plan.get('more'))
        if why:
            refuse('Refused (nothing was claimed, nothing sent): ' + why, 'release-json')
        files = [n for n in z.namelist() if not n.endswith('/')]
        if len(files) > MAX_FILES:   # the site takes at most 400 files a release (#2035 r3d2's 653 were "not taken" after it was merged)
            refuse('Refused (nothing was claimed, nothing sent): %d files; a release carries at most %d (the site refuses more). Split it '
                     'into releases that each fit, the later ones naming what comes next in release.json\'s "more".' % (len(files), MAX_FILES), 'too-many-files')
        # the package check at the door (the support queue, step 3, 2026-12-18): out of scope, removals, missing tests, missing evidence, a stale
        # base: each refused here, before anything is claimed or staged, with its reason (package_gate.py; test_package_gate.py)
        contents = {n: z.read(n).decode('utf-8', 'replace') for n in files if n != 'release.json' and n.endswith(package_gate.CODE_EXT)}
        door = door_problems(plan, files, contents, a.note, a.zip, a.mirror)
        if door:
            refuse('Refused at the door (nothing was claimed, nothing sent), %d reason%s:\n - ' % (len(door), '' if len(door) == 1 else 's') + '\n - '.join(door), CODED)
        if not plan.get('changes'):   # the review email, Pulse case and site manager list these (Jason, 2026-11-15: legible on a phone)
            print('Warning: release.json has no "changes" list ([{"what": "a few words", "where": "where to look"}]): the review email falls back to "why" split into its numbered parts.')
        guard(a, name, plan, z)
    back = [] if a.check_only else mirror_in_place(getattr(a, 'live_mirror', '') or a.mirror, a.zip)   # #2540: a check-only run never changes the mirror
    if back:
        print('The mirror had been edited in place: put back from its own commit (the zip carries the change): ' + ', '.join(back))
    why = '' if a.door_only else pipeline_check(a.zip, a.mirror)   # door-only (#2383): no zip code runs; PIPELINE files need Tier 4
    if why:
        refuse('Refused (nothing was claimed, nothing sent): ' + why + '.', CODED)
    if a.check_only:   # #2540: every refusal above is release-send's send job's; what follows holds claims or writes (preflight-parity-test.py)
        if CHECK is not None:   # sm-send-check: --check goes on through the claims (in memory) and the zip check, writing nothing
            return check_after_door(a, name)
        print('Check-only: send.py refuses nothing before the claims. Its zip check (claims, drops, callers) runs next: '
              'python3 tools/page-audit/zipcheck.py <zip> --mirror <mirror> --session <your session>.')
        return
    take_claims(a, name)
    if a.team_ticket:
        fence_check(a.zip, a.mirror, a.team_ticket)
    check = [sys.executable, os.path.join(HERE, 'zipcheck.py')] + zipcheck_args(a)
    if subprocess.call(check) != 0:
        refuse('The zip check didn\'t pass: nothing was sent.', CODED, tool='zipcheck.py')
    if subprocess.call([sys.executable, os.path.join(HERE, 'deliveries.py'), 'record', a.zip, '--mirror', a.mirror, '--note', a.note + ' Sent through git (releases/inbox).']) != 0:
        refuse('Couldn\'t record it in the delivery log: nothing was sent.', 'delivery-log')
    to = os.path.join(DOCS, 'releases', 'inbox', name)
    if os.path.exists(to):
        refuse(to + ' is in the inbox already.', 'name-used')
    shutil.copyfile(a.zip, to)
    print('In the inbox: releases/inbox/' + name + '. Commit, PR and merge into main; the site takes it onto staging within 10 minutes.')


if __name__ == '__main__':
    cli()
