#!/usr/bin/env python3
"""A handed-over release, sent and merged by code (#2383; PM's option (c), moves 21159, 21165; R0, 0184 §3 "checked by code").

Builders' sessions stopped all day on send.py and on PR merges (#2374, #2376, #2377, #2379): auto mode refused them, so Jason approved
each by hand. Now a builder never sends or merges a release: it commits the zip as a handover on a claude/ PR, and
.github/workflows/release-send.yml (holding MIRROR_READ_TOKEN) runs send.py's door and merges the PR once every gate on its ticket
is Go. The repository is public: nothing here prints or records a mirror file's contents, a test's output or a diff. A refusal says why (#2397):
send.py and zipcheck.py write each reason as a code with a few named facts (refusal_reasons.py), `land` looks every fact up again with main's
code, and the ticket's record gives the reason, the next step, its owner and its time. A refusal with no code reads "reason not classified"
and opens a ticket for the tool.

    releases/handover/<stem>.zip    the release zip, exactly as send.py would take it
    releases/handover/<stem>.json   {"ticket": 2383, "note": "… built on Sync: YYYY-MM-DD HH:MM UTC", "session": "session_…",
                                     "drops": "", "callers_checked": "", "allow_pending": "", "team_ticket": 0,
                                     "tier4_roles": ["cfo"], "records": ["releases/<name>-map.json"]}   # move 22886: each byte-equal to the zip's app/data/<name>-map.json,
                                                                                # carried on the same PR and merged with the release

    python3 tools/page-audit/release_send.py next --out <dir>       # pick the first open handover PR that is ready; write <dir>/handover.env
    python3 tools/page-audit/release_send.py send --dir <dir> --mirror <mirror>   # send.py with CHECKOUT_LOCAL=1 (no PR code holds a token)
    python3 tools/page-audit/release_send.py land --dir <dir>       # claims on main, outputs on the PR (head pinned), merge, pings, record

A merge refused only for a passing reason gets ONE automatic retry, with no push, on a later run: GitHub's head read lagging the head this
workflow just pushed, or main moving between the verify and the merge (#2448; CTO, Tier 4; land.py PASSING). Every other refusal waits
for a new push: a gate, check, door, conflict, missing test or claim.

Gates (gates()): read from the release's SUPPORT ticket's thread on main (support move 476, Jason 2026-12-26: "support queue numbers only";
releases/support-moves.json, recorded with support_move.py record decision --ticket <support id> --gate … --verdict … [--sha …]; read by
support_gates.py; until support_gates.GRACE_UNTIL also releases/queue-moves.json's git history, then never), the latest record per
gate wins (a later No-go undoes a Go):
- planning (the PM) and tier4 (when required) come from a session other than the builder's;
- build: its role's record (role agents may run as the builder's subagents: a known gap, ruled on by the Tier 4 session);
- build and tier4 must cite this zip's sha256 (--sha), so a Go on an earlier zip never approves a later one;
- #2625: for build and tier4 the latest record on this zip's sha wins (or a later No-go citing no sha), so a non-release PR's Go on its head
  sha on the same ticket never takes the zip's slot; a Go on another sha never counts (tools/workflow-tests/test_gate_per_sha.py);
- design: the ticket's latest DesignGate record is approve or notpage;
- tier4 is required when the release is high-risk: a data_reason, drops, a migration, a pipeline file (send.py PIPELINE), or release.json's
  "high_risk": true for one of 0180's seven territories; drops also need a Prior Ruling Check record.
- tier4, #2578: every executive tier4_roles() derives waits for its own Go on this zip's sha (exec_role of the record's --role), each from
  its own session: a territory's owner (TIER4_OWNER: money the CFO; data, address, privacy the CTO), the CTO for any other high-risk
  reason, and any the handover json, release.json or the ticket's moves name in "tier4_roles". One executive's Go never stands for another's.
- tier4, sm-guard-required (support moves 2749, 3141; 0066, R33): a zip touching NATIONS_PATHS, or with a file calling NATIONS_READERS
  (nations' land code), is high-risk and waits for the
  Privacy & 0066 Guard's own Go on its sha (role 'Privacy & 0066 Guard') as well as the CTO's (tools/workflow-tests/test_guard_required.py).
#2522: a refusal is also told on the PR (tell_pr, once per head and reason), and a builder's `release_send.py preflight` (and the git-push hook)
runs the same pre-door refusals (handover_refusals) before the push. Its test: tools/release-tests/release-send-refusal-test.py.
#2558, move 23040 (session_tell.py): the handover's session is told on its PR at each refusal, wait, merge and Live, and on Live the releases
next in line are told on theirs (`release_send.py wake`); the builder subscribes its session to the PR. Tests: tools/workflow-tests/
test_refusal_reaches_builder.py, tools/workflow-tests/test_live_wakes_next.py.
#2542: on Live, `wake` also gives the release's file claims back on main (return_claims; claims-return-on-live-test.py). #2564: the Project
Manager's latest recorded release order ("#X goes first, then #Y") lets X send over Y's claims, as allow_pending does (order_over, send.py
--ahead-of); Y's claims stay for Y's own zip check (test_order_over_claims.py).
Move 23212: `release_send.py reviewed` merges a non-release PR (docs, handoffs, tools, tests) once Release & QA, from a session that did not
write it, recorded a Go on its head sha and its checks are green (merge_reviewed.py; tools/workflow-tests/test_merge_reviewed_pr.py).
Tests: tools/workflow-tests/release_send_test.py, tools/workflow-tests/gates_test.py, tools/workflow-tests/refusal_reasons_test.py.
"""
import argparse, datetime, hashlib, io, json, os, re, shutil, subprocess, sys, tempfile, zipfile

HERE = os.path.dirname(os.path.abspath(__file__))
DOCS = os.path.dirname(os.path.dirname(HERE))
sys.path.insert(0, HERE)
sys.path.insert(0, os.path.join(DOCS, 'tools', 'pm-task'))
import refusal_reasons  # noqa: E402
import mirror_view  # noqa: E402   sm-preflight-send-drift: the mirror at HEAD, as release-send's fresh checkout
import gate_roles  # noqa: E402
import session_tell  # noqa: E402   #2558, move 23040: the builder's session told on its PR
import map_check  # noqa: E402   #2624: the map path rule send.py refuses by
import support_gates as sg  # noqa: E402   support move 476: the gates on the release's support ticket, not the Work queue

HANDOVER = 'releases/handover/'
INBOX = 'releases/inbox/'
MOVES = 'releases/queue-moves.json'
REPO = 'degraffics/traversence'
STEM = re.compile(r'[A-Za-z0-9._-]+')
NOTE_END = re.compile(r'built on Sync: \d{4}-\d{2}-\d{2} \d{2}:\d{2} UTC\.?\s*$')
SESSION = re.compile(r'session_[A-Za-z0-9]{8,64}')
# what a handover PR may carry besides its pair: the build's record and its tests (never the tools that judge it, a workflow, a site
# path or the inbox: those reach main by their own PRs)
EXTRA_OK = re.compile(r'^(handoffs/[^/]+(/[^/]+)*|tools/[\w-]+-tests/.+)$')
PIPELINE = ('app/lib/TaskCall.php', 'app/lib/QueueReview.php', 'app/lib/QueueDispatch.php', 'app/lib/GaugeTasks.php', 'app/lib/DraftCheck.php',
            'app/lib/TeamRunner.php', 'app/lib/ReleaseWatch.php', 'app/lib/PmCommand.php', 'app/lib/QueueTruth.php', 'app/lib/BatchRun.php',
            'app/lib/Releases.php', 'app/lib/StagingSync.php', 'app/lib/UsageMeter.php')   # send.py PIPELINE (test_release_send keeps them equal)
OPTIONAL = {'drops': str, 'callers_checked': str, 'allow_pending': str, 'team_ticket': int, 'records': list,
            'tier4_roles': (str, list),   # #2578: executives whose Tier 4 Go this release needs, besides its territories'
            'key': str}   # support move 476: the support ticket's key, so gates recorded by key (before its number shows) count
# move 22886: a records file the release's own zip ships (releases/<name>-map.json, byte-equal to the zip's app/data/<name>-map.json),
# declared in the handover json's "records", rides on the handover PR and merges with the release; nothing else under releases/ does
RECORD = re.compile(r'releases/([a-z0-9][a-z0-9-]*-map\.json)')


def records_of(ho):
    """Pure: the handover json's declared records files that may ride on its PR ([] when none or not a list)."""
    rec = (ho or {}).get('records') if isinstance(ho, dict) else None
    return [r for r in rec if isinstance(r, str) and RECORD.fullmatch(r)] if isinstance(rec, list) else []


def record_problems(ho, files, names, read_zip, read_head):
    """Pure but for its readers: why a declared records file can't ride ([] when each can). read_zip(name)/read_head(path) -> bytes or None."""
    out, listed = [], {f.get('filename', ''): f.get('status') for f in files}
    for r in ho.get('records') or []:
        m = RECORD.fullmatch(r) if isinstance(r, str) else None
        if not m:
            out.append('the handover\'s records names %r: only a releases/<name>-map.json the zip ships as app/data/<name>-map.json rides' % (r,))
            continue
        twin = 'app/data/' + m.group(1)
        if listed.get(r) not in ('added', 'modified'):
            out.append('%s is declared in the handover\'s records but the PR doesn\'t add or change it' % r)
        elif twin not in names:
            out.append('%s: the zip ships no %s to be byte-equal to' % (r, twin))
        else:
            a, b = read_head(r), read_zip(twin)
            if a is None or a != b:
                out.append('%s is not byte-equal to the zip\'s %s' % (r, twin))
    return out


# ------------------------------------------------------------------ pure: the handover

def handover_pair(files, records=()):
    """Pure: (stem, problems) from a PR's files [{filename, status}]. records: the handover json's declared records files (move 22886)."""
    names = [f.get('filename', '') for f in files]
    zips = [n for n in names if n.startswith(HANDOVER) and n.endswith('.zip')]
    jsons = [n for n in names if n.startswith(HANDOVER) and n.endswith('.json')]
    if len(zips) != 1 or len(jsons) != 1:
        return '', ['a handover PR carries exactly one releases/handover/<stem>.zip and its <stem>.json (it has %d zip, %d json)' % (len(zips), len(jsons))]
    stem = zips[0][len(HANDOVER):-4]
    out = []
    if jsons[0] != HANDOVER + stem + '.json' or not STEM.fullmatch(stem) or '/' in stem:
        out.append('the handover\'s json is named after its zip: %s%s.json (letters, digits, ".", "_", "-")' % (HANDOVER, stem))
    for f in files:
        n = f.get('filename', '')
        if n in (zips[0], jsons[0]):
            if f.get('status') not in ('added', 'modified'):
                out.append('%s is %s: the handover adds it' % (n, f.get('status')))
            continue
        if not EXTRA_OK.match(n) and n not in records:
            out.append('%s: a handover PR changes only its pair, handoffs/, tools/<area>-tests/ and the records files its json declares '
                       '(never .github/, tools/page-audit/, a site path or releases/inbox/)' % n)
    return stem, out


def handover_problems(pr, ho, plan):
    """Pure: why this handover can't be sent ([] when it can). pr: the PR's JSON; ho: the handover json; plan: the zip's release.json."""
    out = []
    head, base = pr.get('head') or {}, pr.get('base') or {}
    if (head.get('repo') or {}).get('full_name') != (base.get('repo') or {}).get('full_name') or not str(head.get('ref', '')).startswith('claude/'):
        out.append('the PR comes from this repository\'s claude/ branch only (a fork or another branch is never sent)')
    if base.get('ref') != 'main':
        out.append('the PR is into main')
    t = ho.get('ticket')
    if not isinstance(t, int) or t <= 0:
        out.append('the handover json names its ticket as a number ("ticket": 2383)')
    elif plan.get('ticket') != t and str(plan.get('ticket')) != str(t):
        out.append('the zip\'s release.json names ticket %r, the handover %r' % (plan.get('ticket'), t))
    # support move 476: "ticket" is the release's SUPPORT ticket (Jason, 2026-12-26: "support queue numbers only"); its gates are read from
    # that ticket's thread (support_gates.py). A Work-queue number still finds its gates until support_gates.GRACE_UNTIL, then never.
    if re.search(r'YYYY|HH:MM', str(ho.get('note') or '')):   # #2951 (#2522): the template's placeholder left in
        out.append('the handover\'s note still holds the placeholder "YYYY-MM-DD HH:MM": put the mirror\'s last sync time in its place, '
                   'e.g. "built on Sync: 2026-12-25 13:21 UTC" (send.py\'s --note)')
    elif not NOTE_END.search(str(ho.get('note') or '')):
        out.append('the handover\'s note ends "built on Sync: YYYY-MM-DD HH:MM UTC" (send.py\'s --note)')
    if not SESSION.fullmatch(str(ho.get('session') or '')):
        out.append('the handover names the builder\'s session ("session": "session_…"): its files are claimed for it (R10)')
    for k, typ in OPTIONAL.items():
        if k in ho and not isinstance(ho[k], typ):
            out.append('the handover\'s %s is a %s' % (k, ' or '.join(t.__name__ for t in (typ if isinstance(typ, tuple) else (typ,)))))
    extra = sorted(set(ho) - set(OPTIONAL) - {'ticket', 'note', 'session'})
    if extra:
        out.append('the handover json has keys send.py has no flag for: %s' % ', '.join(extra))
    return out


SERVICE_DEFS = ('service-defs.php', 'OutsideServices.php', 'Operations.php', 'StagingGate.php', 'ServiceStages.php')   # zipcheck.py's


TERRITORY_NAMES = ('money', 'data', 'address', 'nations', 'privacy')   # 0180's code-detectable ones (mission and deadlock are declared)


def parse_territories(src):
    """Pure: {territory: [entries]} from TeamRunner.php's source, its libs and paths per territory, PHP comments stripped first (an
    apostrophe in a comment must never flip the quotes: CTO r9 M1); None when the constant or any of TERRITORY_NAMES can't be read."""
    m = re.search(r'const\s+TERRITORIES\s*=\s*\[', src or '')
    if not m:
        return None
    depth, i = 1, m.end()
    while i < len(src) and depth:
        depth += {'[': 1, ']': -1}.get(src[i], 0)
        i += 1
    body = re.sub(r'/\*.*?\*/', '', src[m.end():i], flags=re.S)
    body = '\n'.join(re.sub(r'(^|[\s,\[])//.*$', r'\1', ln) for ln in body.split('\n'))
    out = {}
    for t in re.finditer(r"'([a-z]+)'\s*=>\s*\[", body):
        start, d, j = t.end(), 1, t.end()
        while j < len(body) and d:
            d += {'[': 1, ']': -1}.get(body[j], 0)
            j += 1
        block = body[start:j]
        ent = []
        for key in ('libs', 'paths'):
            k = re.search(r"'%s'\s*=>\s*\[([^\]]*)\]" % key, block)
            if k:
                ent += [('lib:' if key == 'libs' else '') + q for q in re.findall(r"'([^']+)'", k.group(1))]
        if t.group(1) not in out and t.group(1) not in ('libs', 'tables', 'paths', 'jobs', 'services', 'sql'):
            out[t.group(1)] = ent
    if any(n not in out for n in TERRITORY_NAMES):
        return None
    return out


def territories(mirror):
    """TeamRunner::TERRITORIES from the live mirror (Tier 4, move 21224 (2)), or None when it can't be read (high_risk then fails
    closed: CTO r9 M1)."""
    src = mirror_view.read(mirror, 'sync-app/lib/TeamRunner.php')   # HEAD, never a builder's edit in the mirror (sm-preflight-send-drift)
    return parse_territories(src) if src is not None else None


def in_territory(name, terr):
    """Pure: '<territory>: <entry>' this zip path falls under, or ''. A path entry is a site route ('/user/domains/' is
    website/user/domains/…, '/admin/config/dbupdates' is app/admin/config/dbupdates… and website/admin/…) or a repo path
    ('trvgo/index.php'); one without an extension matches as a prefix, one ending '/' as a folder (over-matching is safe)."""
    for terr_name, entries in (terr or {}).items():
        for e in entries:
            if e.startswith('lib:'):
                if name == 'app/lib/%s.php' % e[4:]:
                    return '%s: %s' % (terr_name, e[4:])
                continue
            if e.startswith('/'):
                rest = e[1:]
                bases = ['website/' + rest, 'trvgo/' + rest] + (['app/admin/' + rest[len('admin/'):], 'app/' + rest] if rest.startswith('admin/') else []) \
                    + (['app/' + rest] if rest.startswith('api/') else [])
            else:
                bases = [e]
            for c in bases:
                ext = os.path.splitext(c.rstrip('/'))[1]
                if name == c or name.startswith(c.rstrip('/') + '/') or (not ext and name.startswith(c)):
                    return '%s: %s' % (terr_name, e)
    return ''


def high_risk(names, plan, ho, terr=(), nations=()):
    """Pure: why the release needs its Tier 4 record ('' when it doesn't). terr: parse_territories()'s dict; () when not read here (pick
    without a mirror), None when unreadable (fails closed). nations: zip_nations()'s paths (the readers found in the zip's text; the listed
    paths are matched from names here)."""
    if plan.get('data_reason'):
        return 'it changes live data (data_reason: territory 2, 0180)'
    if (ho.get('drops') or '').strip():
        return 'it drops what is there (R3: Prior Ruling Check)'
    if plan.get('high_risk'):
        return 'release.json marks it high-risk (%s)' % str(plan.get('high_risk'))[:60]
    for n in names:
        if n.startswith('app/migrations/'):
            return 'it carries a migration (%s)' % n
        if n in PIPELINE:
            return 'it changes the release pipeline (%s)' % n
        if n in nations or nations_paths([n]):
            return 'it touches nations\' land code (%s: decisions/0066, R33)' % n
        if n.startswith('app/lib/') and n.count('/') == 2 and os.path.basename(n) in SERVICE_DEFS:
            return 'it changes the outside services\' lists (%s): their php check is not run on a handover' % n
        t = in_territory(n, terr) if terr else ''
        if t:
            return 'it touches a high-risk territory (%s: TeamRunner::TERRITORIES %s)' % (n, t)
    if terr is None:
        return 'TeamRunner::TERRITORIES could not be read from the mirror, so it is treated as high-risk (fails closed)'
    return ''


# Whose Tier 4 each territory needs (#2578; 0179's note of 2026-12-02 item 2: money to the CFO; TeamRunner::tier4EngFrom: data,
# address and privacy are the CTO's). A territory not named here, and every other high-risk reason (a migration, the pipeline, the
# services' lists, data_reason, drops, release.json's high_risk, unreadable territories), is the platform's: the CTO.
TIER4_OWNER = {'money': 'cfo', 'data': 'cto', 'address': 'cto', 'privacy': 'cto'}

# sm-guard-required (support moves 2749, 3141; decisions/0066, CLAUDE.md R33): the nations'-land code. A zip touching any of it needs the
# Privacy & 0066 Guard's own Tier 4 Go on its sha as well as the CTO's, whatever TeamRunner::TERRITORIES says (#489, #510: releases #950,
# #954 touched it). Two rules, kept here and nowhere else: NATIONS_PATHS, exact zip paths (the guard's own code, the pages and endpoints
# that show or take nations' places, and the FAQ's tribal-land entries, by file); and NATIONS_READERS, any PHP or JS file in the zip whose
# text calls the guard (Nations::, HeldNames::, Landmarks::visible…/isProtected/publiclyKnown/NATION…/SENSITIVE/STORY_ONLY, publicPlace(),
# nation_held_points), so a new caller is caught
# without being listed. Test: tools/workflow-tests/test_guard_required.py.
NATIONS_PATHS = ('app/lib/Nations.php', 'app/lib/Landmarks.php', 'app/lib/HeldNames.php', 'app/lib/ListingIdentity.php',
                 'app/lib/SearchIndex.php', 'app/lib/Geocoder.php', 'app/lib/crawler/IntakeStager.php', 'app/lib/CrawlerIngest.php',
                 'app/lib/AddBusiness.php', 'app/lib/ListingLocation.php',
                 'website/admin/nations.php', 'website/admin/landmarks.php', 'website/place/landmark.php', 'website/api/place.php',
                 'website/api/crawl/landmarks.php', 'website/api/ingest.php', 'website/api/held-hashes.php',
                 'app/ui/faq/020-exploring-places/0400-why-does-a-landmark-s-page-have-no-map-or-directions.md',
                 'app/ui/faq/020-exploring-places/0500-how-do-tribal-lands-appear.md',
                 'app/ui/faq/030-the-directory-get-local/0140-why-don-t-some-landmarks-on-tribal-land-show.md',
                 'app/ui/faq/030-the-directory-get-local/1590-where-do-the-visitor-rules-on-a-tribal-place-come-from.md',
                 'app/ui/faq/030-the-directory-get-local/2340-what-does-traversence-show-on-a-tribal-nation-s-land.md',
                 'app/ui/faq/060-posting-guidelines-and-safety/0020-what-about-private-property-and-tribal-lands.md')
NATIONS_READERS = re.compile(rb'\b(?:Nations|HeldNames)::|\bLandmarks::(?:visible\w*|isProtected|publiclyKnown|NATION\w*|SENSITIVE|STORY_ONLY)\b'
                             rb'|\bpublicPlace\s*\(|\bnation_held_points\b')   # R&Q moves 3141, 3158
GUARD = 'guard'   # the role key tier4_roles() and tier4_missing() use for the Privacy & 0066 Guard
ROLE_LABEL = {GUARD: 'Privacy & 0066 Guard'}


def nations_paths(names, read=None):
    """Pure but for read: the zip's paths that are nations'-land code, in order: listed in NATIONS_PATHS, or (read(name) -> bytes or
    None, the zip's copy) a .php or .js file whose text matches NATIONS_READERS."""
    out = []
    for n in names or ():
        if n in NATIONS_PATHS:
            out.append(n)
        elif read and n.endswith(('.php', '.js')):
            b = read(n)
            if b and NATIONS_READERS.search(b):
                out.append(n)
    return out


def zip_nations(z, names):
    """The nations'-land paths of an open zip (nations_paths with its bytes)."""
    return nations_paths(names, lambda n: z.read(n))


EXECS = {'ceo': 'executive officer', 'coo': 'operating officer', 'cfo': 'financial officer', 'cto': 'technology officer',
         'cio': 'information officer', 'cmo': 'marketing officer'}


def exec_role(role):
    """Pure: 'cfo', 'cto', … from a recorded role ('CFO', 'Chief Financial Officer (4)'); '' when it names no executive."""
    r = str(role or '').strip().lower()
    if re.match(r'privacy\b.*\b0066\b.*\bguards?\b', r):   # 'Privacy & 0066 Guard', 'Privacy & Decision 0066 Guards'; never 'CTO (0066 guard)'
        return GUARD
    for k, words in EXECS.items():
        if re.search(r'\b%s\b' % k, r) or words in r:
            return k
    return ''


def named_roles(v):
    """Pure: the executives a 'tier4_roles' value names ('cfo, cto' or ['CFO', 'cto'])."""
    items = v if isinstance(v, (list, tuple)) else re.split(r'[,;\s]+', str(v or ''))
    return {exec_role(x) for x in items if exec_role(x)}


def ticket_roles(moves, ticket):
    """Pure: the Tier 4 roles a ticket's moves name ('tier4_roles' on the move, its new, record or brief)."""
    out = set()
    for m in moves or ():
        if str(m.get('id')) != str(ticket):
            continue
        for d in (m, m.get('new'), m.get('record'), m.get('brief')):
            if isinstance(d, dict) and d.get('tier4_roles'):
                out |= named_roles(d['tier4_roles'])
    return out


def tier4_roles(names, plan, ho, terr=(), moves=(), ticket=None, nations=()):
    """Pure (#2578): every executive whose Tier 4 Go this release needs, sorted; () when it is not high-risk. Each territory the
    zip touches brings its owner; any other high-risk reason brings the CTO; the handover's and the ticket's tier4_roles add theirs."""
    if not high_risk(names, plan, ho, terr, nations):
        return ()
    roles = named_roles(ho.get('tier4_roles')) | named_roles(plan.get('tier4_roles')) | ticket_roles(moves, ticket)
    platform = bool(plan.get('data_reason') or (ho.get('drops') or '').strip() or plan.get('high_risk') or terr is None)
    for n in names:
        t = in_territory(n, terr) if terr else ''
        if t:
            roles.add(TIER4_OWNER.get(t.split(':')[0], 'cto'))
        elif high_risk([n], {}, {}, ()):
            platform = True
    if nations or nations_paths(names):   # sm-guard-required: the Guard's Go, in addition to the CTO's (0066, R33)
        roles |= {GUARD, 'cto'}
    if platform or not roles:
        roles.add('cto')
    return tuple(sorted(roles))


# ------------------------------------------------------------------ pure: the gates

PMRUN = re.compile(r'\bpm-run \d{6,}\b|\bpm-\d{6,}(?:-\d{3})?\b')   # pm-run.yml's QUEUE_AS: "Project Manager (pm-run <run id>)"


def sess_of(move):
    """Pure (sm-sess-of-cse, move 2881): the move's session_ id; a cse_ id is the same session (cse_X is session_X), so it reads as
    session_X. Normalised here, on read, not in support_move.py at record time: records already stored under cse_ ids must count, and
    support_gates.sess_id is the one normaliser the support gates read by. A different session's id never matches."""
    return sg.sess_id(move.get('session'))


def ident(move):
    """The move's maker as an identity: its session_ id (cse_ read as session_), or a pm-run run id; '' for free text (Tier 4, move 21224 (4))."""
    s = sess_of(move)
    if s:
        return s
    m = PMRUN.search(str(move.get('session') or ''))
    return m.group(0) if m else ''


SHA_GATES = ('build', 'tier4')   # gates that cite a sha (--sha): a zip's sha256 or a non-release PR's head


def on_zip(record, zsha):
    """Pure (#2625): the record speaks to this zip: it cites its sha, or it is a No-go citing no sha (a stop never lost for want of a sha)."""
    return record.get('sha') == zsha or (record.get('verdict') == 'nogo' and not record.get('sha'))


def latest_on(ms, zsha):
    """Pure (#2625): the latest of ms (in move order) that speaks to this zip; else the latest of all (its sha is named as the reason)."""
    on = [m for m in ms if on_zip(m.get('record') or {}, zsha)]
    return (on or ms)[-1]


def no_record_on(label, gate, ticket, zsha, role='…'):
    """Pure (support move 487): the wait when no record of this gate speaks to this zip's sha. It names no other zip's move or verdict:
    a record on another sha (an earlier zip, a PR head) is not this zip's block, and two builders read it as one (R3b-2, R3c-1)."""
    return ("%s: no %s record on this zip's sha (%s) yet; records on other shas are not this zip's and do not count "
            "(support_move.py record decision --ticket %s --gate %s --role %s --verdict go --sha %s)" % (label, gate, zsha[:12], ticket, gate, role, zsha))


def tier4_missing(mine, builder, zsha, roles, ticket='<support id>'):
    """Pure (#2578): what is missing for each required executive: its own latest tier4 record, Go, on this zip's sha, from an
    identified session that is not the builder's and that no other required executive's Go came from (one session, one role)."""
    missing, by = [], {}
    for role in roles:
        label = ROLE_LABEL.get(role, role.upper())
        hint = '"%s"' % ROLE_LABEL[role] if role in ROLE_LABEL else role
        ms = [m for m in mine if (m.get('record') or {}).get('gate') == 'tier4' and (m['record'].get('verdict') in ('go', 'nogo'))
              and exec_role(m['record'].get('role')) == role]
        if not ms:
            missing.append('tier4 (%s): no Tier 4 record from the %s (support_move.py record decision --ticket <support id> --gate tier4 --role %s --verdict go --sha <zip sha256>)'
                           % (role, label, hint))
            continue
        m = latest_on(ms, zsha)   # #2625: a Go on another sha (a PR head) never replaces this zip's
        r, who = m['record'], ident(m)
        if not on_zip(r, zsha):   # support move 487: nothing on this zip's sha; never name another zip's record
            missing.append(no_record_on('tier4 (%s)' % role, 'tier4', ticket, zsha, hint))
        elif r['verdict'] != 'go':
            missing.append('tier4 (%s): its latest record is No-go (move %s)' % (role, m.get('n')))
        elif not who:
            missing.append('tier4 (%s): its Go (move %s) names no session_ or pm-run id' % (role, m.get('n')))
        elif builder and who == builder:
            missing.append('tier4 (%s): recorded by the builder\'s own session (move %s); it comes from another session' % (role, m.get('n')))
        elif r.get('sha') != zsha:
            missing.append('tier4 (%s): its Go (move %s) cites %s, not this zip (%s)' % (role, m.get('n'), (r.get('sha') or 'no zip')[:12], zsha[:12]))
        elif who in by:
            missing.append('tier4 (%s): its Go (move %s) comes from the session that gave the %s\'s (%s); each executive\'s from its own session'
                           % (role, m.get('n'), ROLE_LABEL.get(by[who], by[who].upper()), who))
        else:
            by[who] = role
    return missing


def gates(moves, ticket, builder, zsha, risky, drops=False, roles=()):
    """Pure: (ok, missing) for a ticket's gate moves [{n, session, id, record|design…}]. missing names each gate still not Go.
    roles: tier4_roles()'s executives; when risky and given, each needs its own Go (#2578), otherwise any one executive's Go."""
    mine = sorted([m for m in moves if str(m.get('id')) == str(ticket)], key=lambda m: int(m.get('n') or 0))
    ptr = [m['pointer'] for m in mine if m.get('pointer')]   # support move 476: gates left on the Work queue after the switch
    latest, design = {}, None
    for m in mine:
        r = m.get('record') or {}
        if r.get('gate') in ('planning', 'adr', 'build', 'tier4') and r.get('verdict') in ('go', 'nogo'):
            g = r['gate']
            if g in SHA_GATES and not on_zip(r, zsha) and g in latest and on_zip(latest[g]['record'], zsha):
                continue   # #2625: a record on another sha (a non-release PR's head) never replaces this zip's
            latest[g] = m
        d = m.get('design') or {}
        if d.get('kind') in ('approve', 'notpage', 'reopen', 'changes'):
            design = m
    need = ['planning', 'design', 'build'] + (['tier4'] if risky else [])   # plan r3 (7): planning, build, tier4; design from DesignGate.
    # 'adr' is recorded (the ADR manager's Planning check) but not required on its own: the PM's Planning Go comes after it.
    missing = []
    if risky and roles:
        need.remove('tier4')
        missing.extend(tier4_missing(mine, builder, zsha, roles, ticket))
    for g in need:
        if g == 'design':
            if not design or (design.get('design') or {}).get('kind') not in ('approve', 'notpage'):
                missing.append('design: no approve or notpage on the ticket (DesignGate; support_move.py record decision --ticket %s --gate design --verdict notpage --role … --note …)' % ticket)
            continue
        m = latest.get(g)
        if not m:
            missing.append('%s: no gate record (support_move.py record decision --ticket %s --gate %s --verdict go --role … --note …)' % (g, ticket, g))
            continue
        r = m['record']
        if g in SHA_GATES and not on_zip(r, zsha):   # support move 487: nothing on this zip's sha; never name another zip's record
            missing.append(no_record_on(g, g, ticket, zsha, '"Release & QA"' if g == 'build' else '…'))
        elif r['verdict'] != 'go':
            missing.append('%s: its latest record is No-go (move %s)' % (g, m.get('n')))
        elif g in ('planning', 'build', 'tier4') and not ident(m):
            missing.append('%s: its Go (move %s) names no session_ or pm-run id (%r); a gate comes from an identified maker' % (g, m.get('n'), str(m.get('session'))[:60]))
        elif g in ('planning', 'build', 'tier4') and builder and ident(m) == builder:   # build too (move 22833's ticket; R3a: never the builder)
            missing.append('%s: recorded by the builder\'s own session (move %s); it comes from another session' % (g, m.get('n')))
        elif g == 'build' and gate_roles.problem(g, r.get('role')):   # gate_roles: the one rule, refused by queue.py at record time too
            missing.append('build: its Go (move %s) is recorded as %r, not the Release & QA Engineering Lead' % (m.get('n'), r.get('role') or 'no role'))
        elif g == 'tier4' and gate_roles.problem(g, r.get('role')):
            missing.append('tier4: its Go (move %s) names no executive role (--role cto, cio, …)' % m.get('n'))
        elif g in ('build', 'tier4') and r.get('sha') != zsha:
            missing.append('%s: its Go (move %s) cites %s, not this zip (%s)' % (g, m.get('n'), (r.get('sha') or 'no zip')[:12], zsha[:12]))
    if drops and not any('Prior Ruling Check' in str((m.get('record') or {}).get('body', '')) for m in mine):
        missing.append('drops: no Prior Ruling Check recorded on the ticket (R3)')
    if missing and ptr:
        missing.extend(ptr[:1])
    return not missing, missing


def builder_problem(moves, ticket, builder):
    """Pure (CTO M3; Release & QA r1 must-fix 1): the handover's session is the ticket's builder: it recorded the build's start on the
    support ticket (support_move.py record start --ticket <id>). '' when it did. The rule that Planning, Build and Tier 4 come from another session rests on it."""
    starts = [m for m in moves if str(m.get('id')) == str(ticket) and (m.get('record') or {}).get('kind') == 'start']
    if any(sess_of(m) == (sg.sess_id(builder) or builder) for m in starts):
        return ''
    ptr = [m['pointer'] for m in moves if m.get('pointer') and str(m.get('id')) == str(ticket)]
    return ('the handover names %s as its builder, but that session recorded no start on #%s, its support ticket (support_move.py record start '
            '--ticket %s --role "Builder (…)" --note …); the builder is whoever started the build' % (builder, ticket, ticket)) + ('; ' + ptr[0] if ptr else '')


def checks_green(runs):
    """Pure: 'green', 'pending' or 'red: <names>' for a head sha's check runs (none: green; a release PR may carry none)."""
    runs = [r for r in runs if r.get('name') != 'release-send']
    if any(r.get('status') != 'completed' for r in runs):
        return 'pending'
    bad = [r.get('name', '?') for r in runs if r.get('conclusion') not in ('success', 'neutral', 'skipped')]
    return 'red: ' + ', '.join(bad) if bad else 'green'


# ------------------------------------------------------------------ pure: what may be shown in public

def public(reasons, rel):
    """Pure (#2397): what a public log says of a refused release: its codes and the facts verify() found, one line a place. send.py's own output is
    never read for words: before #2397 a headline was cut out of it, and a line that opened "Refused" with no colon let the lines after it through."""
    return '\n'.join(refusal_reasons.log_lines(reasons, rel))


def refusal_key(head_sha, why):
    """Pure: one refusal record per (head sha, reason) (CTO M6), not one every run."""
    return 'release-send %s %s' % (head_sha[:12], hashlib.sha256(why.encode()).hexdigest()[:10])


# ------------------------------------------------------------------ GitHub and git (seams)

def git(*a, cwd=DOCS, check=True):
    p = subprocess.run(['git'] + list(a), cwd=cwd, capture_output=True, text=True)
    if check and p.returncode != 0:
        raise RuntimeError('git %s: %s' % (' '.join(a[:2]), (p.stderr or '').strip()[:200]))
    return p.stdout


class GH:
    def api(self, path, method='GET', fields=None):
        cmd = ['gh', 'api', '-X', method, 'repos/%s/%s' % (REPO, path)]
        for k, v in (fields or {}).items():
            cmd += ['-f', '%s=%s' % (k, v)]
        p = subprocess.run(cmd, capture_output=True, text=True)
        try:
            return p.returncode == 0, json.loads(p.stdout or 'null')
        except ValueError:
            return False, {}

    def open_prs(self):
        ok, prs = self.api('pulls?state=open&base=main&per_page=100')
        return prs if ok and isinstance(prs, list) else []

    def files(self, n):
        ok, fs = self.api('pulls/%d/files?per_page=100' % n)
        return fs if ok and isinstance(fs, list) else []

    def check_runs(self, sha):
        ok, d = self.api('commits/%s/check-runs?per_page=100' % sha)
        return (d or {}).get('check_runs', []) if ok else [{'name': 'check-runs unreadable', 'status': 'queued'}]

    def dispatch(self, wf):
        self.api('actions/workflows/%s/dispatches' % wf, 'POST', {'ref': 'main'})

    def comments(self, n):
        ok, cs = self.api('issues/%d/comments?per_page=100' % n)
        return [c.get('body') or '' for c in cs] if ok and isinstance(cs, list) else None

    def comment(self, n, body):
        return self.api('issues/%d/comments' % n, 'POST', {'body': body})[0]


def moves_history(ticket, cwd=DOCS, limit=300, key='', now=None):
    """Support move 476: the moves the gates read for the release's ticket: its support ticket's thread on main (releases/support-moves.json,
    by number or key), and until support_gates.GRACE_UNTIL the Work queue's moves on the same number too. After the switch a ticket whose
    gates sit only on the Work queue gets a pointer move ({id, pointer}) that gates() and builder_problem() name in their refusal."""
    if not str(ticket).isdigit():   # a support ticket named by its key (merge_reviewed's "Support ticket: <key>")
        key = key or str(ticket)
    support = sg.thread(sg.read_main(cwd), ticket, key, now)
    work = work_history(ticket, cwd, limit) if str(ticket).isdigit() else []
    out = sg.combine(work, support, now)
    p = sg.pointer(work, ticket, now)
    if p and not any((m.get('record') or {}).get('gate') or m.get('design') for m in support):
        out.append({'n': 0, 'id': ticket, 'pointer': p})
    return out


def work_history(ticket, cwd=DOCS, limit=300):
    """Every move on the ticket that main's releases/queue-moves.json has ever held (the file is trimmed; its history isn't)."""
    shas = git('log', '--format=%H', '-n', str(limit), '-G', '"id": %d,' % int(ticket), 'origin/main', '--', MOVES, cwd=cwd).split()
    seen = {}
    for sha in ['origin/main'] + shas:
        try:
            d = json.loads(git('show', '%s:%s' % (sha, MOVES), cwd=cwd))
        except (RuntimeError, ValueError):
            continue
        for m in d.get('moves', []):
            if str(m.get('id')) == str(ticket) and m.get('n') is not None:
                seen.setdefault(int(m['n']), m)
    return [seen[k] for k in sorted(seen)]


def main_moves(cwd=DOCS, now=None):
    """Support move 476: the support file's records on main (as gates() reads them), and the Work queue's until the switch ends."""
    try:
        work = json.loads(git('show', 'origin/main:' + MOVES, cwd=cwd)).get('moves', []) if sg.in_grace(now) else []
    except (RuntimeError, ValueError, AttributeError):
        work = []
    return work + sg.all_records(sg.read_main(cwd))


# ------------------------------------------------------------------ pure: the one retry (#2448)

WORKFLOW = 'release-send (workflow)'
RETRY_AFTER = datetime.timedelta(seconds=60)   # after the refusal, so GitHub's reads have settled (CTO condition 4)
PASSED_BY = '[passing %s %s %s]'               # a refusal's reason code, the head this workflow pushed, the zip's sha256
PASSED_RE = re.compile(r'\[passing ([a-z-]+) ([0-9a-f]{40}) ([0-9a-f]{64})\]\s*$')
RETRIED = 'release-send retry %s '             # recorded before a retry is sent, by the zip's sha256
ONCE = 'this was its one retry, so the next run asks the session manager about it and waits for a new commit on the branch'


def body_of(move):
    return str((move.get('record') or {}).get('body') or '') if move.get('session') == WORKFLOW else ''


def retry_of(moves, head, now):
    """Pure: {ticket, zsha, code} when every refusal of this head is this workflow's own and passing, the last at least RETRY_AFTER ago;
    else None. head: the PR's head as GitHub gives it now."""
    import land as landing
    out = None
    for m in moves:
        body = body_of(m)
        if not body.startswith('release-send %s ' % head[:12]):   # another session quoting the key is no refusal
            continue
        t = PASSED_RE.search(body)
        code, sha, zsha = t.groups() if t else ('', '', '')   # no code: it waits for a push
        try:
            at = datetime.datetime.fromisoformat(str(m.get('at')).replace('Z', '+00:00'))
            settled = now - at >= RETRY_AFTER
        except (ValueError, TypeError):
            return None
        if code not in landing.PASSING or sha != head or not settled or (out and out['zsha'] != zsha):
            return None
        out = {'ticket': m.get('id'), 'zsha': zsha, 'code': code}
    return out


def retried(moves, zsha):
    """Pure: this zip has had its one retry, however that ended. By the zip alone: a retry always pushes a new head."""
    return any(body_of(m).startswith(RETRIED % zsha) for m in moves)


OWN_COMMIT = re.compile(r'(Release [A-Za-z0-9._-]+\.zip: sent by release-send\.yml|Rebuilt on main for [A-Za-z0-9._-]+\.zip)\b')


def own_head(head, cwd=DOCS):
    """The head is a commit this workflow made (put_outputs, or land's rebuild), not a push after it. With the zip's retry spent, such a head waits
    for a push, however the retry ended and whatever the queue file still holds (CTO condition 2). A commit that copies these words only
    makes itself wait."""
    return bool(OWN_COMMIT.match(git('log', '-1', '--format=%s', head, cwd=cwd, check=False)))


def ask_spent(ticket, head, pr, zsha, moves, cwd=DOCS):
    """The zip's one retry is over and its head isn't merged: one question to its owner (0184's note of 2026-12-23), once for this head
    (moves: moves_history's, so the queue file's trim never asks it again)."""
    why = 'PR #%d (sha256 %s) has had its one retry and is not merged' % (pr, zsha)
    key = refusal_key(head, why)
    if not any((m.get('record') or {}).get('kind') == 'question' and body_of(m).startswith('release-send %s ' % head[:12]) for m in moves):   # cmd_land's too
        record(ticket, 'question', '%s: %s. Question for the session manager: what stopped it (the last release-send run on it says)? Next: a new commit on '
               'the branch; nothing else sends it again.' % (key, why), cwd)
    print('PR #%d: head %s has had its one retry; waiting for a new push.' % (pr, head[:12]))


def recorded(key, cwd=DOCS):
    for path in (sg.SUPPORT, MOVES):   # support move 476: release-send's own records go to the support ticket now
        try:
            if key in git('show', 'origin/main:' + path, cwd=cwd):
                return True
        except RuntimeError:
            pass
    return False


def record_target(ticket, cwd=DOCS, now=None):
    """Support move 476: where release-send's own record on the ticket goes: ('support', ticket, key) on its support ticket's thread; during
    the switch a Work-queue number with no support thread yet goes to its linked support ticket (support_move.py new --work), else
    ('work', ticket, '') as before; after it, always the support ticket."""
    if not str(ticket).isdigit():
        return 'support', 0, str(ticket)
    smoves = sg.read_main(cwd)
    if not sg.in_grace(now):
        return 'support', ticket, ''
    if any(str(m.get('ticket') or '') == str(ticket) for m in smoves):
        return 'support', ticket, ''
    _, keys = sg.linked(smoves, ticket, '', work=True)
    if keys:
        return 'support', 0, sorted(keys)[0]
    try:
        on_work = bool(work_history(ticket, cwd, 50))
    except Exception:   # unreadable: the support ticket, the place every record goes after the switch
        on_work = False
    return ('work', ticket, '') if on_work else ('support', ticket, '')


def record(ticket, kind, note, cwd=DOCS):
    """A record on the release's support ticket, as the workflow (role release-send, session WORKFLOW). -> it was written."""
    where, tid, key = record_target(ticket, cwd)
    if where == 'support':
        if kind not in ('start', 'decision', 'question', 'answer', 'action', 'files', 'release', 'result', 'end'):
            kind = 'result'
        return subprocess.run([sys.executable, os.path.join(HERE, 'support_move.py'), 'record', kind] + (['--ticket', str(tid)] if tid else ['--key', key])
                              + ['--role', 'release-send', '--session', WORKFLOW, '--note', note[:3000]], cwd=cwd, check=False).returncode == 0
    env = dict(os.environ, QUEUE_AS=WORKFLOW)
    return subprocess.run([sys.executable, os.path.join(HERE, 'queue.py'), 'record', str(ticket), kind, '--role', 'release-send', '--note', note[:3000]],
                          cwd=cwd, env=env, check=False).returncode == 0


TOLD = '<!-- %s -->'   # the refusal key a PR comment carries (#2522): one comment per head and reason


def told_text(key, pr, text, session=''):
    """Pure (#2522): the PR comment for a refusal. text is what main's code wrote on the ticket (its reasons and their fix, already public
    in releases/queue-moves.json), never send.py's output, a test's or a diff (ADR condition 1, move 22527). #2558: it names the builder's
    session (the handover's "session"), whose subscription to the PR wakes it."""
    to = ('release-send → %s: refused. ' % session) if session_tell.SESSION.fullmatch(str(session or '')) else ''
    return ('**' + to + 'release-send did not send this handover** (head %s).\n\n%s\n\nFix it, then push a new commit to this branch: a refused head '
            'is never tried again (`python3 tools/page-audit/release_send.py preflight` runs the same checks before the push).\n\n%s') % (
        key.split()[1] if len(key.split()) > 1 else '?', text.strip()[:6000], TOLD % key)


def tell_pr(gh, pr, key, text, session=''):
    """The refusal on the PR itself (#2522), once for its key: the builder watching the PR sees it. -> posted. Never fails the run."""
    if not pr or not hasattr(gh, 'comment'):
        return False
    try:
        have = gh.comments(int(pr))
        if have is None or any(TOLD % key in b for b in have):
            return False
        ok = gh.comment(int(pr), told_text(key, pr, text, session))
        print('PR #%d: refusal %s %s on the PR.' % (int(pr), key, 'posted' if ok else 'could not be posted'))
        return bool(ok)
    except Exception as e:   # a comment is a courtesy: the ticket's record stands
        print('PR #%s: refusal not posted (%s).' % (pr, type(e).__name__))
        return False


KEY_RE = re.compile(r'^(release-send [0-9a-f]{12} [0-9a-f]{10})\b')


def told_again(gh, pr, head, cwd=DOCS):
    """#2522 (Release & QA must-fix 2): a head refused on an earlier run whose comment never reached the PR (GitHub down, or a refusal from before
    #2522) is told now, from the record main's code wrote then (its own text, ADR condition 1). Only the queue file's last 6 hours are read."""
    for m in main_moves(cwd):
        k = KEY_RE.match(body_of(m))
        if k and k.group(1).split()[1] == head[:12] and (m.get('record') or {}).get('kind') in ('result', 'question'):
            tell_pr(gh, pr, k.group(1), body_of(m))


def show(sha, path, cwd=DOCS):
    p = subprocess.run(['git', 'show', '%s:%s' % (sha, path)], cwd=cwd, capture_output=True)
    return p.stdout if p.returncode == 0 else None


# ------------------------------------------------------------------ commands

def handover_refusals(pr, files, zb, jb, moves_of, sent=False, read_head=lambda p: None):
    """Pure but for moves_of(ticket) (#2522): the refusals before send.py's door, the same for the workflow's candidate() and a builder's
    preflight, so the two can't drift. -> (stem, facts, why): facts {ho, plan, names, zsha} when why is []; stem '' when the pair can't be named."""
    try:
        declared = records_of(json.loads(jb or b''))
    except ValueError:
        declared = []
    if not sent:
        stem, probs = handover_pair(files, declared)
        if probs:
            return stem, None, probs
    else:
        stem = sent
    try:
        ho = json.loads(jb or b'')
        with zipfile.ZipFile(io.BytesIO(zb or b'')) as z:
            plan = json.loads(z.read('release.json'))
            names = [x for x in z.namelist() if not x.endswith('/')]
            nations = zip_nations(z, names)   # sm-guard-required: the Guard's code, by path or by what the zip's files call
    except (ValueError, KeyError, zipfile.BadZipFile) as e:
        return stem, None, ['the handover\'s zip or json can\'t be read (%s)' % type(e).__name__]
    facts = {'ho': ho, 'plan': plan, 'names': names, 'nations': nations, 'zsha': hashlib.sha256(zb).hexdigest()}
    probs = handover_problems(pr, ho, plan)
    if not probs and ho.get('records'):
        with zipfile.ZipFile(io.BytesIO(zb)) as z:
            probs = record_problems(ho, files, names, lambda n: z.read(n) if n in names else None, read_head)
    if probs:
        return stem, facts, probs
    why = builder_problem(moves_of(ho['ticket'], *([ho['key']] if ho.get('key') else [])), ho['ticket'], ho['session'])
    return stem, facts, [why] if why else []


def candidate(pr, gh, cwd=DOCS, mirror=''):
    """-> (state, info): state 'ready' with the handover's facts, 'wait' (checks pending, gates not yet Go) or 'refused'."""
    n, head = pr['number'], pr['head']['sha']
    files = gh.files(n)
    git('fetch', '-q', 'origin', '+refs/pull/%d/head:refs/remotes/origin/pr-%d' % (n, n), cwd=cwd, check=False)
    sent = sent_handover(files, head, cwd)   # CTO build item 1: sent on an earlier run, not merged: landed, never stranded
    if sent:
        stem, jb = sent
        zb = show(head, INBOX + stem + '.zip', cwd)
    elif any(f.get('filename', '').startswith(HANDOVER) for f in files):
        stem, _ = handover_pair(files)
        zb, jb = (show(head, HANDOVER + stem + '.zip', cwd), show(head, HANDOVER + stem + '.json', cwd)) if stem else (b'', b'')
    else:
        return 'skip', {}
    info = {'pr': n, 'head': head, 'branch': pr['head']['ref'], 'stem': stem, 'sent': bool(sent)}
    moves = {}
    stem, facts, why = handover_refusals(pr, files, zb, jb, lambda t, *k: moves.setdefault(t, moves_history(t, cwd, **({'key': k[0]} if k else {}))), stem if sent else False,
                                         lambda p: show(head, p, cwd))
    if why:
        t = ((facts or {}).get('ho') or {}).get('ticket')
        return 'refused', dict(info, why=why, session=str(((facts or {}).get('ho') or {}).get('session') or ''),
                               **({'ticket': t} if t is not None else {}))
    ho, zsha = facts['ho'], facts['zsha']
    terr = territories(mirror) if mirror else ()
    risky = high_risk(facts['names'], facts['plan'], ho, terr, facts.get('nations', ()))   # pick reads the mirror's TeamRunner.php too (CTO r9 M3): it waits, never loops
    roles = tier4_roles(facts['names'], facts['plan'], ho, terr, moves[ho['ticket']], ho['ticket'], facts.get('nations', ()))   # #2578: each executive's own Go
    ok, missing = gates(moves[ho['ticket']], ho['ticket'], ho['session'], zsha, bool(risky), bool((ho.get('drops') or '').strip()), roles)
    info.update(ticket=ho['ticket'], zsha=zsha, ho=ho, risky=risky, roles=list(roles), session=str(ho.get('session') or ''))
    if not ok:
        return 'wait', dict(info, why=missing, gates=True)
    c = checks_green(gh.check_runs(head))
    if c == 'pending':
        return 'wait', dict(info, why=['checks on %s still running' % head[:12]])
    if c != 'green':
        return 'refused', dict(info, why=['checks on %s: %s' % (head[:12], c)])
    return 'ready', info


SENT_LINE = re.compile(r'^Handover: (\{.*\})\s*$', re.M)


PUSHED = 'release-send pushed %s'
OUTPUTS = lambda stem: {INBOX + stem + '.zip', 'deliveries/%s.json' % stem, 'deliveries/README.md'}


def sent_handover(files, head, cwd=DOCS):
    """(stem, handover json bytes) for a PR whose handover was sent on an earlier run but not merged (the pair replaced by send.py's
    outputs), else None. Nothing here is trusted (Release & QA r3: any workflow's token can make a github-actions[bot] status, and
    anyone can write a commit's author or message): the zip is simply sent again, through send.py's whole door, from main's tree (its
    delivery record is on the branch only), and every gate and the PR-files rule apply as to a fresh handover. A forged "sent" commit
    gains nothing but a fresh send."""
    names = [f.get('filename', '') for f in files]
    zips = [x for x in names if x.startswith(INBOX) and x.endswith('.zip')]
    if len(zips) != 1 or any(x.startswith(HANDOVER) for x in names):
        return None
    stem = zips[0][len(INBOX):-4]
    if not STEM.fullmatch(stem):
        return None
    try:
        msgs = git('log', '--format=%B%x00', 'origin/main..' + head, cwd=cwd)   # this PR's own commits only (CTO r3 D: never main's history)
    except RuntimeError:
        return None
    m = SENT_LINE.search(msgs)   # release-send's commit, or land's rebuild of it (which carries the same line)
    try:
        declared = records_of(json.loads(m.group(1))) if m else []
    except ValueError:
        declared = []
    if not m or any(n not in OUTPUTS(stem) and not EXTRA_OK.match(n) and n not in declared for n in names):
        return None
    return stem, m.group(1).encode()


def cmd_next(a, gh=None, cwd=DOCS):
    gh = gh or GH()
    fresh, again = [], []   # a fresh handover goes before a retry
    for pr in gh.open_prs():   # every run scans every open handover PR (CTO M12: a queued run's event may be dropped)
        head = str(pr['head']['sha'])
        if not recorded('release-send %s ' % head[:12], cwd):
            fresh.append((pr, None))
            continue
        # CTO build item 2: a refused head waits for a new push; #2448: but for one retry when only the merge failed, for a passing reason
        r = retry_of(main_moves(cwd), head, datetime.datetime.now(UTC))
        past = moves_history(r['ticket'], cwd) if r else []
        if r and retried(past, r['zsha']):   # it ended with no refusal of its own (killed, or stopped before the merge)
            ask_spent(r['ticket'], head, pr['number'], r['zsha'], past, cwd)
        elif r:
            again.append((pr, r))
        else:
            told_again(gh, pr['number'], head, cwd)
            print('PR #%d: head %s was refused already; waiting for a new push.' % (pr['number'], head[:12]))
    for pr, r in fresh + again:
        state, info = candidate(pr, gh, cwd, getattr(a, 'mirror', '') or '')
        if state == 'skip':
            continue
        if state in ('refused', 'wait') and info.get('ticket'):
            why = '; '.join(info['why'])
            key = refusal_key(info['head'], why)
            if state == 'refused':
                text = '%s: PR #%d (%s) not sent: %s. Next: the builder fixes it on the branch; the workflow runs again on its next push.' % (
                    key, info['pr'], info['stem'], why)
                tell_pr(gh, info['pr'], key, text, info.get('session', ''))
                if not recorded(key, cwd):
                    record(info['ticket'], 'result', text, cwd)
            elif info.get('gates'):   # #2558: a gate not yet Go, told once per head and list, so the builder asks for it now
                session_tell.tell(gh, info['pr'], info.get('session', ''), 'wait', 'wait ' + key, 'PR #%d (%s) waits for: %s. It is sent by '
                                  'itself once these are recorded (support_move.py record decision --ticket %s --gate …).' % (info['pr'], info['stem'], why, info['ticket']))
            print('PR #%d %s: %s' % (info['pr'], state, why[:400]))
            continue
        if state == 'refused':   # no ticket to record on (the PR's files): the PR is the only place it can be told
            why = '; '.join(info['why'])
            tell_pr(gh, info['pr'], refusal_key(info['head'], why), 'PR #%d not sent: %s.' % (info['pr'], why), info.get('session', ''))
            print('PR #%d refused: %s' % (info['pr'], why[:400]))
            continue
        past = moves_history(info['ticket'], cwd) if not r and own_head(info['head'], cwd) else []
        if retried(past, info['zsha']):
            ask_spent(info['ticket'], info['head'], info['pr'], info['zsha'], past, cwd)
            continue
        if r and (info['zsha'] != r['zsha'] or info['ticket'] != r['ticket'] or not record(
                r['ticket'], 'result', (RETRIED % r['zsha']) + '%s: PR #%d (%s) is sent again with no push, once: its merge was refused for a '
                'passing reason (%s). Every gate and check runs again.' % (info['head'], info['pr'], info['stem'], r['code']), cwd)):
            print('PR #%d: its retry is not the refused zip, or could not be recorded; not sent.' % info['pr'])   # no record, no retry
            continue
        os.makedirs(a.out, exist_ok=True)
        with open(os.path.join(a.out, info['stem'] + '.zip'), 'wb') as f:
            f.write(show(info['head'], (INBOX if info['sent'] else HANDOVER) + info['stem'] + '.zip', cwd))
        with open(os.path.join(a.out, 'handover.json'), 'w') as f:
            json.dump(dict({k: info[k] for k in ('pr', 'head', 'branch', 'stem', 'ticket', 'zsha', 'ho', 'risky', 'sent')}, retry=bool(r)), f)
        with open(os.path.join(a.out, 'handover.env'), 'w') as f:
            f.write('HANDOVER_PR=%d\nHANDOVER_HEAD=%s\nHANDOVER_STEM=%s\n' % (info['pr'], info['head'], info['stem']))
        print('PR #%d ready: %s.zip (sha256 %s) for ticket #%s' % (info['pr'], info['stem'], info['zsha'], info['ticket']))
        return 0
    print('No handover PR is ready.')
    return 0


def overlay_tests(head, ticket, cwd=DOCS, records=()):
    """Only the PR's tools/<area>-tests/ files, its ticket's maps (map_check.MAP_RULE, #2624: handoffs/<ticket>-map.json or a split part's
    handoffs/<ticket>-<part>-map.json, the rule send.py refuses by) and its declared records files (move 22886; byte-checked
    against the zip by pick) are laid over main's code (CTO M1): send.py's own tools stay main's."""
    names = git('diff', '--name-only', 'origin/main...%s' % head, cwd=cwd).split()
    took = []
    for n in names:
        if re.match(r'^tools/[\w-]+-tests/', n) or map_check.map_path_ok(n, ticket) or n in records_of({'records': list(records)}):
            b = show(head, n, cwd)
            if b is not None:
                os.makedirs(os.path.dirname(os.path.join(cwd, n)), exist_ok=True)
                with open(os.path.join(cwd, n), 'wb') as f:
                    f.write(b)
                took.append(n)
    return took


# ------------------------------------------------------------------ a refusal's reasons (#2397): what is kept, looked up and written

UTC = datetime.timezone.utc
CRASHED = re.compile(r'File "[^"\n]*/(send|zipcheck)\.py", line \d+, in (\w+)')
RUN_LONGEST = datetime.timedelta(hours=3)   # longer than the workflow's three jobs can take


def run_send(cmd, cwd, env):
    """send.py with a file for its reasons, outside ho/ and never uploaded: (exit code, its reasons as written, the text of its crash's place)."""
    fd, path = tempfile.mkstemp(prefix='refusals-')
    os.close(fd)
    try:
        p = subprocess.run(cmd, cwd=cwd, env=dict(env, **{refusal_reasons.ENV: path}), capture_output=True, text=True)
        with open(path, encoding='utf-8', errors='replace') as f:
            text = f.read(refusal_reasons.READ_MAX)
    finally:
        os.remove(path)
    reasons = refusal_reasons.read(text)
    if p.returncode != 0:
        at = CRASHED.findall((p.stdout or '') + (p.stderr or ''))
        where = {'tool': at[-1][0] + '.py', 'function': at[-1][1]} if at else {'tool': 'send.py'}
        if not reasons:
            reasons = [dict(where, code='unclassified')]
        elif at:
            reasons = [dict(r, **where) if r['code'] == 'unclassified' and not r.get('function') else r for r in reasons]
    return p.returncode, reasons


def facts_of(h, zp, mirror, cwd):
    import donewhen
    try:
        done_when = donewhen.ticket_done_when(h['ticket'])
    except Exception:   # a list that can't be read: one place fewer to find a name in
        done_when = ''
    return refusal_reasons.Facts(zp, mirror, cwd, h['head'], done_when)


def looked_up(reasons, h, zp, mirror, cwd):
    """(the reasons with the facts main's code finds, where it looked). An error on the way never loses the refusal: the codes are kept alone."""
    try:
        facts = facts_of(h, zp, mirror, cwd)
        return refusal_reasons.verify(reasons, facts), facts
    except Exception as e:   # its kind only: its words can quote a file
        print('The facts could not be looked up (%s): the codes are kept alone.' % type(e).__name__)
        return refusal_reasons.bare(reasons), None


def rel_of(h, rc, facts=None):
    """What the words need of the release itself. A handover flag longer than a line of the record is named, not repeated."""
    ho, flags = h['ho'], []
    for k, flag in (('drops', '--drops'), ('callers_checked', '--callers-checked'), ('allow_pending', '--allow-pending')):
        x = (ho.get(k) or '').strip()
        if x:
            flags.append((flag, x if len(x) <= 120 and x.isprintable() else '<"%s" in the handover json>' % k))
    rel = {'stem': h['stem'], 'pr': h['pr'], 'ticket': h['ticket'], 'me': ho['session'], 'rc': rc, 'flags': flags, 'resend': bool(h.get('sent'))}
    if facts and 'function failure(' in facts.zip.get('app/lib/SupportIntake.php', '') + facts.live('app/lib/SupportIntake.php'):
        rel['intake'] = 'SupportIntake::failure(…)'
    return rel


def marker(rc, started, reasons):
    return json.dumps({'rc': rc, 'started': started}) + '\n' + refusal_reasons.dump(reasons)


def read_marker(text, now=None):
    """Pure: (exit code, when send.py started, reasons) from the send job's marker, which that job's PR code could have written: a time outside this
    run is now, and no readable reason is one that isn't classified."""
    now = now or datetime.datetime.now(UTC)
    rc, at = 1, now
    try:
        d = json.loads((text or '').splitlines()[0])
        if isinstance(d, dict):
            rc = d['rc'] if isinstance(d.get('rc'), int) and not isinstance(d.get('rc'), bool) and 0 < abs(d['rc']) < 256 else 1
            t = datetime.datetime.fromisoformat(str(d.get('started')).replace('Z', '+00:00'))
            at = t if now - RUN_LONGEST <= t <= now else now
    except (ValueError, IndexError, RecursionError, TypeError, OverflowError):
        pass
    return rc, at, refusal_reasons.read(text) or [{'code': 'unclassified', 'tool': 'send.py'}]


CLAIMS = 'releases/checkouts.json'


# ------------------------------------------------------------------ #2564: the PM's recorded release order
# "X goes first, then Y" (a decision record, role Project Manager, naming the tickets): X sends over Y's claims, as allow_pending does. Y's
# claims stay, for Y's own zip check. Test: tools/workflow-tests/test_order_over_claims.py.
TICKET_REF = re.compile(r'(?<!PR )(?<!PR)#(\d{3,6})\b')   # "#2526", never "PR #2970"
ORDER_WORD = re.compile(r'\border\b', re.I)


def pm_order(moves, ticket, builder=''):
    """Pure: the tickets, in order, of the Project Manager's latest release-order decision that names this ticket ([] when none). A record
    from the builder's own session, or with no identified maker, never counts (as gates()' planning)."""
    best, seq_of = None, []
    for m in moves:
        r = m.get('record') or {}
        if r.get('kind') != 'decision' or str(r.get('role') or '').strip().lower() != 'project manager':
            continue
        if not ident(m) or (builder and ident(m) == builder):
            continue
        body = str(r.get('body') or '')
        if not ORDER_WORD.search(body):
            continue
        seq = []
        for t in TICKET_REF.findall(body):
            if t not in seq:
                seq.append(t)
        if str(ticket) not in seq or len(seq) < 2:
            continue
        if best is None or int(m.get('n') or 0) > int(best.get('n') or 0):
            best, seq_of = m, seq
    return seq_of


def claim_ticket_of(c):
    """Pure: a claim's ticket: its why ('#<id> · '), its task call's name, else its release's trailing '-<id>'."""
    import checkout
    t = checkout.claim_ticket(c)
    if t:
        return t
    m = re.search(r'-(\d{3,6})(?:\.zip)?$', str(c.get('release') or ''))
    return m.group(1) if m else ''


def ahead_of(moves, ticket, builder, claims):
    """Pure: the releases (stems) of later-ordered tickets' claims, which this ticket's release sends over."""
    order = pm_order(moves, ticket, builder)
    if str(ticket) not in order:
        return []
    later = set(order[order.index(str(ticket)) + 1:])
    return sorted({os.path.splitext(str(c.get('release')))[0] for c in claims
                   if c.get('release') and claim_ticket_of(c) in later and STEM.fullmatch(os.path.splitext(str(c['release']))[0])})


def order_over(h, cwd=DOCS):
    """ahead_of() for a handover, read from main (the ticket's records and the queue file; the claims). [] when it can't be read."""
    try:
        ho = h.get('ho') or {}
        moves = moves_history(h['ticket'], cwd) + main_moves(cwd)
        got = ahead_of(moves, h['ticket'], str(ho.get('session') or ''), _claims_at('origin/main', cwd)['claims'])
    except Exception as e:   # never stops a send: without it, the claims refuse as before
        print('Release order: not read (%s).' % type(e).__name__)
        return []
    if got:
        print('Release order (the Project Manager\'s latest): #%s sends over the claims of %s.' % (h['ticket'], ', '.join(got)))
    return got



def _claims_at(ref, cwd):
    try:
        d = json.loads(git('show', '%s:%s' % (ref, CLAIMS), cwd=cwd))
        return d if isinstance(d.get('claims'), list) else {'claims': []}
    except (RuntimeError, ValueError, AttributeError):
        return {'claims': []}


def _utc(t):
    import checkout
    return checkout.parse(t).strftime('%Y-%m-%d %H:%M') if t else ''


def holders(h, zp, at, cwd=DOCS, mirror=None):
    """{path: [reason]} for the files another release holds: looked up on main where the zip check looks (claims as they stood when send.py ran, and
    delivery records on main and on branches pushed lately), never taken from the send job."""
    import checkout, zipcheck
    ref = (git('rev-list', '-1', '--before=' + at.strftime('%Y-%m-%d %H:%M:%S +0000'), 'origin/main', cwd=cwd, check=False).strip() or 'origin/main')
    then, now = _claims_at(ref, cwd), _claims_at('origin/main', cwd)
    me = h['ho']['session']
    allowed = {d.strip() for d in (h['ho'].get('allow_pending') or '').split(',') if d.strip()} | {n[:-4] for n in checkout.replaced_names(zp)} | checkout.replaced_names(zp)
    allowed |= set(order_over(h, cwd))   # #2564: the PM's recorded order sends it over later releases' claims
    out, changes = {}, None
    for name, files, where in zipcheck.others_pending(cwd, zp, allowed, me, claims={'claims': []}, fetch=False):   # delivery records: sent already
        for p in files:
            out.setdefault(p, []).append({'code': 'in-flight/sent', 'path': p, 'release': name})
    live = {n for n, d, w in zipcheck._records(cwd, False) if d.get('status') in ('live', 'replaced', 'withdrawn') and w in ('this copy', 'origin/main')}
    held = lambda d, c: any(x.get('session') == c['session'] and x.get('path') == c['path'] and x.get('release') == c['release'] for x in d['claims'])
    for c in checkout.active(then, at):
        rel = os.path.splitext(c.get('release') or '')[0]
        if checkout.parse(c['since']) > at:   # taken since: not what the check met
            continue
        if not rel or rel == h['stem'] or rel in allowed or c.get('session') == me or zipcheck.same_ticket(c.get('session'), me):
            continue
        if not STEM.fullmatch(rel) or not SESSION.fullmatch(str(c.get('session') or '')) or any(r['release'] == rel for r in out.get(c['path'], [])):
            continue
        r = {'code': 'in-flight/claim', 'path': c['path'], 'release': rel, 'session': c['session'], 'since': _utc(c.get('since'))}
        if mirror:   # the same test as the zip check's (move 22634): a claim on other functions of the file holds nothing of this zip's
            changes = zipcheck.zip_touched(zp, mirror) if changes is None else changes
            hit = zipcheck.claim_clash(c.get('functions') or [], changes.get(c['path'], set()))
            if not hit:
                continue
            r['name'] = ', '.join(hit)
        if not held(now, c):
            r['released'] = released_at(ref, c, held, cwd)
            if not r['released']:
                continue
            r['code'] = 'in-flight/released'
        elif rel in live:
            continue   # live already, its claim not given back yet: the builder's command says so
        out.setdefault(c['path'], []).append(r)
    return out


def released_at(ref, claim, held, cwd=DOCS):
    """When main's history first shows the claim gone ('' when it doesn't)."""
    for line in git('log', '--reverse', '--format=%H %ct', ref + '..origin/main', '--', CLAIMS, cwd=cwd, check=False).splitlines():
        sha, _, t = line.partition(' ')
        if not held(_claims_at(sha, cwd), claim):
            return datetime.datetime.fromtimestamp(int(t), UTC).strftime('%Y-%m-%d %H:%M')
    return ''


def claimed_by(r, h, zp, at, cwd=DOCS):
    """The claims on a part, as they stood when send.py ran."""
    import checkout
    ref = (git('rev-list', '-1', '--before=' + at.strftime('%Y-%m-%d %H:%M:%S +0000'), 'origin/main', cwd=cwd, check=False).strip() or 'origin/main')
    if not r.get('path') or not r.get('name'):
        return [r]
    hits = checkout.clashes(_claims_at(ref, cwd), h['ho']['session'], r['path'], [r['name']], at, docs=cwd, replaces=checkout.replaced_names(zp))
    return [dict(r, session=c['session'], since=_utc(c.get('since'))) for c, _hit in hits if SESSION.fullmatch(str(c.get('session') or ''))] or [r]


def tool_ticket(reason, cwd=DOCS):
    """The ticket for a refusal with no code (#2397): the one already open, at any stage, or a new one. Never about the refused release."""
    import ticket as tk
    title = refusal_reasons.ticket_title(reason)
    for i, r in sorted(tk.listed(cwd).items()):
        if r['what'] == title:
            return {'code': 'unclassified/open-ticket', 'ticket_title': title, 'ticket_no': i}
    if title not in tk.pending(cwd):
        p = subprocess.run([sys.executable, os.path.join(HERE, 'queue.py'), 'new', '--gauge', 'area:release', '--type', 'issue', '--what', title, '--why',
                            'release-send could not say why it refused a release: the refusal has no code in tools/page-audit/refusal_reasons.py (#2397). '
                            'Add one, with its words, step, owner and time.'],
                           cwd=cwd, env=dict(os.environ, QUEUE_AS='release-send (workflow)'), capture_output=True, text=True)
        if p.returncode != 0:
            print('The ticket for the missing reason code could not be opened (exit %d).' % p.returncode)
            return {'code': 'unclassified/no-ticket', 'ticket_title': title}
    return {'code': 'unclassified/new-ticket', 'ticket_title': title}


def resolved(reasons, h, zp, at, cwd=DOCS, open_ticket=tool_ticket, mirror=None):
    """The reasons as the record gives them: who holds a file or a part, a rule's name, and the ticket for a refusal with no code."""
    import audit
    held, titles, out = None, None, []

    def one(r):
        nonlocal held, titles
        code = r['code']
        if code == 'in-flight':
            held = holders(h, zp, at, cwd, mirror) if held is None else held
            return held.get(r.get('path')) or [dict(r, code='in-flight/unread')]
        if code == 'claimed':
            return claimed_by(r, h, zp, at, cwd)
        if code == 'new-failure' and r.get('rule'):
            return [dict(r, title=re.sub(r' \(decisions/[^)]*\)$', '', audit.RULES[r['rule']][0]))]
        if code == 'rules' and r.get('item'):
            titles = refusal_reasons.rule_titles(cwd) if titles is None else titles
            return [dict(r, title=titles.get(r['item']) or {'kinds': 'the map names no kind of change', 'map': "the map can't be read"}.get(r['item'], ''))]
        return [open_ticket(r, cwd)] if code == 'unclassified' else [r]

    for r in (r for r in reasons if 'more' not in r):
        try:
            out += one(r)
        except Exception as e:   # one reason that can't be looked up is still given, in the words for that
            print('A reason could not be looked up (%s, %s).' % (r['code'], type(e).__name__))
            out.append({'in-flight': dict(r, code='in-flight/unread'),
                        'unclassified': {'code': 'unclassified/no-ticket', 'ticket_title': refusal_reasons.ticket_title(r)}}.get(r['code'], r))
    for r in (r for r in reasons if 'more' in r):   # the files counted and not named go with the last form their code was given (in-flight/claim, ...)
        form = next((x['code'] for x in reversed(out) if x['code'].split('/')[0] == r['code'] or x['code'] == r['code']), None)
        if form:
            out.append(dict(r, code=form))
    return out


def record_refusal(h, zp, mirror, rc, at, reasons, cwd=DOCS, gh=None):
    """The refusal's record on the ticket, the run log and the PR (#2522), once for this head and these reasons. Every fact is looked up
    here, with main's code."""
    reasons, facts = looked_up(reasons, h, zp, mirror, cwd)
    key = refusal_key(h['head'], refusal_reasons.dump(reasons))
    if recorded(key, cwd):
        print(public(reasons, rel_of(h, rc)))
        tell_pr(gh, h.get('pr'), key, public(reasons, rel_of(h, rc)), (h.get('ho') or {}).get('session', ''))   # recorded earlier, comment failed: told now
        return
    said = resolved(reasons, h, zp, at, cwd, mirror=mirror)
    try:
        rel = dict(rel_of(h, rc, facts), key=key)
    except Exception:   # a file of the mirror that can't be read
        rel = dict(rel_of(h, rc), key=key)
    print(public(said, rel))
    text = refusal_reasons.render(said, rel)
    tell_pr(gh, h.get('pr'), key, text, (h.get('ho') or {}).get('session', ''))
    record(h['ticket'], 'result', text, cwd)


MARKERS = ('sent', 'refused', 'send.txt')   # the send job's only upload (release-send.yml 'sent'; sm-sealed-followups)


def clear_markers(d):
    """Remove every marker the 'sent' artifact takes: only what cmd_send writes this run reaches it (Release & QA No-go, move 2433 (1):
    a PR's test, run with the private mirror checked out, could plant ho/refused or ho/sent)."""
    for m in MARKERS:
        p = os.path.join(d, m)
        if os.path.lexists(p):
            if os.path.isdir(p) and not os.path.islink(p):
                shutil.rmtree(p)
            else:
                os.remove(p)


def cmd_send(a, cwd=DOCS):
    clear_markers(a.dir)
    done = False
    try:
        rc = _send(a, cwd)
        done = True
        return rc
    finally:
        if not done:   # move 2433 (2): a crash still leaves a verdict land can read (no 'sent', so land records it, never a dead end)
            clear_markers(a.dir)
            with open(os.path.join(a.dir, 'send.txt'), 'w') as f:
                f.write('the send step stopped before its verdict')


def _send(a, cwd):
    with open(os.path.join(a.dir, 'handover.json')) as f:
        h = json.load(f)
    ho = dict(h['ho'], ahead_of=order_over(h, cwd))   # #2564: never read from the PR
    took = overlay_tests(h['head'], h['ticket'], cwd, records_of(ho))
    cmd = [sys.executable, os.path.join(HERE, 'send.py'), os.path.join(a.dir, h['stem'] + '.zip'), '--mirror', a.mirror] + send_args(ho)   # #2540: preflight's too
    env = dict(os.environ, CHECKOUT_LOCAL='1')   # claims in the working copy only; taken on main by `land`, which runs no PR code
    for k in [k for k in env if re.search(r'TOKEN|SECRET', k)]:
        env.pop(k)
    started = datetime.datetime.now(UTC).strftime('%Y-%m-%dT%H:%M:%SZ')
    rc, reasons = run_send(cmd, cwd, env)
    clear_markers(a.dir)   # whatever the PR's tests wrote there while send.py ran is gone before cmd_send writes its own
    line = 'sent (exit 0)'
    if rc != 0:   # the marker and send.txt reach a public artifact: only facts looked up here, with main's code, go in (#2397)
        reasons, _facts = looked_up(reasons, h, os.path.join(a.dir, h['stem'] + '.zip'), a.mirror, cwd)
        line = public(reasons, rel_of(h, rc))
        with open(os.path.join(a.dir, 'refused'), 'w') as f:
            f.write(marker(rc, started, reasons))
    print('send.py: ' + line + ('\nTests laid over: %d' % len(took)))
    with open(os.path.join(a.dir, 'send.txt'), 'w') as f:
        f.write(line)
    if rc != 0:
        return 1
    open(os.path.join(a.dir, 'sent'), 'w').write('now')
    return 0


def cmd_land(a, gh=None, cwd=DOCS, landing=None):
    if landing is None:
        import land as landing
    gh = gh or GH()
    with open(os.path.join(a.dir, 'handover.json')) as f:
        h = json.load(f)
    if os.path.exists(os.path.join(a.dir, 'refused')):
        with open(os.path.join(a.dir, 'refused'), encoding='utf-8', errors='replace') as f:
            rc, at, reasons = read_marker(f.read())
        record_refusal(h, os.path.join(a.dir, h['stem'] + '.zip'), a.mirror, rc, at, reasons, cwd, gh)
        return 1
    zipname = h['stem'] + '.zip'
    if not os.path.exists(os.path.join(a.dir, 'sent')):
        record(h['ticket'], 'result', 'release-send: PR #%d (%s) not merged: the send step left no verdict. Next: %s.' % (
            h['pr'], zipname, ONCE if h.get('retry') else 'the next run sends it again'), cwd)
        return 1
    if open(os.path.join(a.dir, 'sent')).read().strip() != 'now':   # CTO r4 must-fix 2: no marker skips the checks below
        record(h['ticket'], 'result', 'release-send: PR #%d (%s) not merged: the send step\'s verdict is unreadable.' % (h['pr'], zipname), cwd)
        return 1
    zp = os.path.join(a.dir, zipname)   # the zip as pick read it from the PR (its artifact), never the send job's copy
    got = hashlib.sha256(open(zp, 'rb').read()).hexdigest() if os.path.isfile(zp) else ''
    if got != h['zsha']:
        record(h['ticket'], 'result', 'release-send: PR #%d (%s) not merged: the handover zip (sha256 %s) is not the gated zip (%s).' % (
            h['pr'], zipname, got[:12] or 'none', h['zsha'][:12]), cwd)
        return 1
    with zipfile.ZipFile(zp) as z:
        plan = json.loads(z.read('release.json'))
        names = [x for x in z.namelist() if not x.endswith('/')]
        nations = zip_nations(z, names)   # sm-guard-required
    terr = territories(a.mirror)
    risky = high_risk(names, plan, h['ho'], terr, nations)   # Tier 4 (2): recomputed here, with the mirror's territories
    moves = moves_history(h['ticket'], cwd)   # CTO r2 S2: a No-go recorded while send.py ran stops it here
    roles = tier4_roles(names, plan, h['ho'], terr, moves, h['ticket'], nations)   # #2578: each executive's own Go on this zip
    ok, missing = gates(moves, h['ticket'], h['ho']['session'], h['zsha'], bool(risky), bool((h['ho'].get('drops') or '').strip()), roles)
    if not ok:
        why = '%s%s' % (('it is high-risk (%s) and ' % risky) if risky else '', '; '.join(missing)[:600])
        key = refusal_key(h['head'], why)   # keyed on the head (CTO r9 M3): skipped until a new push, never re-sent every run
        text = '%s: PR #%d (%s) not merged: %s. Next: record the missing gate, then push to the branch.' % (key, h['pr'], zipname, why)
        tell_pr(gh, h['pr'], key, text, h['ho'].get('session', ''))
        if not recorded(key, cwd):
            record(h['ticket'], 'result', text, cwd)
        return 1
    # Tier 4 (1): send.py's data-only door again, here, with main's code and no PR code: the package gate, map and failure checks,
    # guard's static checks, the zip check (no service-defs php), the claims (main's checkout.py) and main's own delivery record
    overlay_tests(h['head'], h['ticket'], cwd, records_of(h['ho']))   # the PR's tests, map and records as files the door checks for (never run in this job)
    at = datetime.datetime.now(UTC)
    rc, reasons = door(h, zp, a.mirror, cwd)
    if rc != 0:
        record_refusal(h, zp, a.mirror, rc, at, reasons, cwd, gh)
        return 1
    expect = put_outputs(h, cwd)   # send.py's outputs on the PR's branch, pushed onto the verified head with a lease
    if not expect:
        record(h['ticket'], 'result', 'release-send: PR #%d (%s) not merged: its head moved after it was verified, or the push was refused. '
               '%s.' % (h['pr'], zipname, 'A new push is checked by the next run; ' + ONCE if h.get('retry') else 'The next run checks it again'), cwd)
        return 1
    record(h['ticket'], 'result', (PUSHED % expect) + ' for PR #%d %s (sha256 %s): send.py passed; merging.' % (h['pr'], zipname, h['zsha']), cwd)
    kinds = []        # land()'s code when the refusal passes by itself (land.py PASSING)
    mine = [expect]   # the heads this run pushed (its outputs, and any rebuild land() pushes): only these are ever keyed
    landed, line = landing.land(zipname, landing.GH(REPO), cwd=cwd, expect=expect, pr_number=h['pr'], on_push=mine.append, kinds=kinds)
    if landed:
        gh.dispatch('queue-ping.yml')   # land() dispatched release-ping.yml; a push with the workflow's token starts no workflow
        session_tell.tell(gh, h['pr'], h['ho'].get('session', ''), 'merged', 'merged %s' % h['zsha'][:12], 'PR #%d (%s, sha256 %s) is sent '
                          'and merged. The site takes it onto staging and live by itself; release-send tells you here when its files are live '
                          'on the mirror.' % (h['pr'], zipname, h['zsha']))
    run = os.environ.get('RUN_URL', '')
    # not merged: keyed on the last head this run pushed (CTO r5 must-fix 1; never a head someone else pushed meanwhile), so cmd_next
    # skips it until a new push, or until the 6-hour trim of the queue file lets it be tried once more; #2448: a passing reason, coded,
    # gets one retry first, and a second one is a question to its owner (0184's note of 2026-12-23) and waits for a push, trim or not (own_head())
    used = not landed and retried(moves, h['zsha'])   # whatever stopped it this time
    push = '. Next: a new commit on the branch that touches releases/handover/ is tried at once, any other at the next 15-minute run'
    nxt = push + '; this head is tried again after 6 hours.'
    if used:
        nxt = '. This was its one retry. Question for the session manager: what stops the merge of this head?' + push + '; nothing else sends it again.'
    elif kinds:
        nxt = '. Next: tried once more by itself, with no push, on the first release-send run after %s UTC (one runs every 15 minutes). %s' % (
            (datetime.datetime.now(UTC) + RETRY_AFTER * 2).strftime('%H:%M'), PASSED_BY % (kinds[-1], mine[-1], h['zsha']))
    record(h['ticket'], 'release' if landed else 'question' if used else 'result', '%s: PR #%d %s.zip (sha256 %s): %s%s%s' % (
        'Sent and merged by code (release-send)' if landed else refusal_key(mine[-1], line) + ': sent, not merged', h['pr'], h['stem'], h['zsha'],
        line, (', run ' + run) if run else '', '.' if landed else nxt), cwd)
    print(line)
    return 0 if landed else 1


def door(h, zp, mirror, cwd=DOCS):
    """send.py --door-only on the gated zip, from main's tree: (exit code, its reasons). 0: it passed, with the inbox zip and its delivery record
    written by main's code."""
    ho = dict(h['ho'], ahead_of=order_over(h, cwd))   # #2564: read again here, with main's code
    cmd = [sys.executable, os.path.join(HERE, 'send.py'), zp, '--mirror', mirror] + send_args(ho) + ['--door-only']
    rc, reasons = run_send(cmd, cwd, os.environ)
    print('send.py --door-only: ' + ('passed' if rc == 0 else 'refused') + ' (exit %d)' % rc)
    return rc, reasons


def put_outputs(h, cwd=DOCS):
    """send.py's outputs (the inbox zip, its delivery record, deliveries/README.md) committed on the PR's branch with its handover
    pair removed, pushed with a lease on the verified head (CTO M5). -> the new head sha, '' when the head moved."""
    zipname = h['stem'] + '.zip'
    outs = [INBOX + zipname, 'deliveries/%s.json' % h['stem'], 'deliveries/README.md']
    wt = os.path.join(cwd, '.release-send-wt')
    shutil.rmtree(wt, ignore_errors=True)
    git('worktree', 'add', '-q', '--detach', wt, h['head'], cwd=cwd)
    try:
        for o in outs:
            src = os.path.join(cwd, o)
            if os.path.isfile(src):
                os.makedirs(os.path.dirname(os.path.join(wt, o)), exist_ok=True)
                shutil.copyfile(src, os.path.join(wt, o))
                git('add', '--', o, cwd=wt)
        git('rm', '-q', '--ignore-unmatch', '--', HANDOVER + h['stem'] + '.zip', HANDOVER + h['stem'] + '.json', cwd=wt)   # gone already on a resend
        git('-c', 'user.name=release-send', '-c', 'user.email=41898282+github-actions[bot]@users.noreply.github.com', 'commit', '-q', '--allow-empty',
            '--author=release-send <41898282+github-actions[bot]@users.noreply.github.com>', '-m',
            'Release %s: sent by release-send.yml for #%s (handover sha256 %s)\n\nHandover: %s' % (
                zipname, h['ticket'], h['zsha'][:16], json.dumps(h['ho'], sort_keys=True)), cwd=wt)
        sha = git('rev-parse', 'HEAD', cwd=wt).strip()
        p = subprocess.run(['git', 'push', '-q', '--force-with-lease=refs/heads/%s:%s' % (h['branch'], h['head']), 'origin',
                            'HEAD:refs/heads/' + h['branch']], cwd=wt, capture_output=True, text=True)
        return sha if p.returncode == 0 else ''
    finally:
        git('worktree', 'remove', '--force', wt, cwd=cwd, check=False)


# ------------------------------------------------------------------ the builder's pre-flight (#2522)

def branch_files(cwd=DOCS, ref='HEAD'):
    """The PR's files as GitHub will list them: what ref changes against origin/main (merge base), with its status."""
    out = git('diff', '--name-status', '--no-renames', 'origin/main...' + ref, cwd=cwd)
    st = {'A': 'added', 'M': 'modified', 'D': 'removed'}
    return [{'filename': ln.split('\t', 1)[1], 'status': st.get(ln[:1], 'changed')} for ln in out.splitlines() if '\t' in ln]


def find_mirror(cwd=DOCS, given=''):
    """#2540: the live mirror send.py's checks read: --mirror, $TV_MIRROR, or the traverse-3way-sync clone beside the docs repo. '' when none."""
    for m in (given, os.environ.get('TV_MIRROR', ''), os.path.join(os.path.dirname(os.path.abspath(cwd)), 'traverse-3way-sync')):
        if m and os.path.isdir(os.path.join(m, 'sync-app')):
            return m
    return ''


def send_args(ho):
    """send.py's flags from the handover json, as cmd_send and door give them (one list for the three). ho's "ahead_of" is never the
    builder's: cmd_send and door set it from the PM's recorded order (#2564, order_over())."""
    cmd = ['--note', ho.get('note') or '', '--session', ho.get('session') or '']
    if ho.get('ahead_of'):
        cmd += ['--ahead-of', ','.join(ho['ahead_of'])]
    for k, flag in (('drops', '--drops'), ('callers_checked', '--callers-checked'), ('allow_pending', '--allow-pending')):
        if (ho.get(k) or '').strip():
            cmd += [flag, ho[k]]
    if ho.get('team_ticket'):
        cmd += ['--team-ticket', str(ho['team_ticket'])]
    return cmd


NO_MIRROR = ("send.py's checks did not run: no live mirror (give --mirror, set TV_MIRROR, or clone degraffics/traverse-3way-sync beside "
             "this repo, R1). Without them this is not a pass")


def send_check(stem, zb, ho, mirror, cwd=DOCS):
    """#2540: send.py on the handover zip, as release-send's send job runs send.py (its flags, CHECKOUT_LOCAL, no token). sm-send-check: with
    --check, every refusal it would make in one run, its claims (in memory) and zip check included. -> [refusal lines]: '<code>: <send.py's own words>'."""
    d = tempfile.mkdtemp(prefix='preflight-')
    try:
        zp = os.path.join(d, stem + '.zip')
        with open(zp, 'wb') as f:
            f.write(zb)
        env = dict(os.environ, CHECKOUT_LOCAL='1')
        for k in [k for k in env if re.search(r'TOKEN|SECRET', k)]:
            env.pop(k)
        fd, path = tempfile.mkstemp(prefix='refusals-', dir=d)
        os.close(fd)
        p = subprocess.run([sys.executable, os.path.join(HERE, 'send.py'), zp, '--mirror', mirror] + send_args(ho) + ['--check'],
                           cwd=cwd, env=dict(env, **{refusal_reasons.ENV: path}), capture_output=True, text=True)
        if p.returncode == 0:
            return []
        with open(path, encoding='utf-8', errors='replace') as f:
            codes = sorted({r['code'] for r in refusal_reasons.read(f.read(refusal_reasons.READ_MAX))}) or ['unclassified']
        said = ((p.stdout or '') + '\n' + (p.stderr or '')).strip().splitlines()   # both: a warning on one never hides the refusal (Release & QA, 22725)
        tail = said[next((i for i in range(len(said) - 1, -1, -1) if said[i].startswith('send.py --check: ')), max(0, len(said) - 12)):]   # its whole list
        return ['send.py (%s): %s' % (', '.join(codes), ' '.join(tail)[:4000] or 'exit %d' % p.returncode)]
    finally:
        shutil.rmtree(d, ignore_errors=True)


def preflight(cwd=DOCS, ref='HEAD', fetch=True, mirror='', door=True):
    """-> (refusals, waits) for the branch as release-send will read it once pushed: the same handover_refusals() candidate() runs, on
    the branch's files and the ticket's moves on origin/main, then (#2540, door) send.py itself as release-send's send job runs it, up to
    its claims. (None, []) when the branch hands nothing over. Gates not yet Go are waits. door=False: the git-push hook's 8 seconds."""
    if fetch:
        git('fetch', '-q', 'origin', 'main', cwd=cwd, check=False)
    files = branch_files(cwd, ref)
    if not any(f['filename'].startswith(HANDOVER) for f in files):
        return None, []
    branch = git('rev-parse', '--abbrev-ref', ref, cwd=cwd, check=False).strip()
    me = {'full_name': REPO}
    pr = {'number': 0, 'head': {'ref': branch, 'sha': '', 'repo': me}, 'base': {'ref': 'main', 'repo': me}}
    stem, _ = handover_pair(files)
    zb, jb = (show(ref, HANDOVER + stem + '.zip', cwd), show(ref, HANDOVER + stem + '.json', cwd)) if stem else (b'', b'')
    moves = {}
    stem, facts, why = handover_refusals(pr, files, zb, jb, lambda t, *k: moves.setdefault(t, moves_history(t, cwd, **({'key': k[0]} if k else {}))), read_head=lambda p: show(ref, p, cwd))
    if why:
        return why, []
    ho = facts['ho']
    if door:
        m = find_mirror(cwd, mirror)
        why = send_check(stem, zb, ho, m, cwd) if m else [NO_MIRROR]
        if why:
            return why, []
    terr = territories(m) if door and m else ()
    risky = high_risk(facts['names'], facts['plan'], ho, terr, facts.get('nations', ()))
    roles = tier4_roles(facts['names'], facts['plan'], ho, terr, moves[ho['ticket']], ho['ticket'], facts.get('nations', ()))
    _, missing = gates(moves[ho['ticket']], ho['ticket'], ho['session'], facts['zsha'], bool(risky), bool((ho.get('drops') or '').strip()), roles)
    return [], missing


SUBSCRIBE = ('Once the handover PR is open, subscribe this session to it (subscribe_pr_activity): release-send tells its refusals, waits, '
             'merge and Live there, and wakes the next release in line on theirs (#2558, move 23040).')


def cmd_preflight(a, cwd=DOCS):
    why, waits = preflight(cwd, a.ref, not a.no_fetch, getattr(a, 'mirror', ''), not getattr(a, 'no_door', False))
    if why is None:
        print('This branch hands nothing over (no releases/handover/ file against origin/main).')
        return 0
    for w in why:
        print('Refused (release-send would refuse this push): ' + w)
    for w in waits:
        print('Will wait for: ' + w)
    if not why and getattr(a, 'no_door', False):
        print('Pre-door checks passed (--no-door): send.py\'s own checks were not run, so this is not yet a pass.')
    elif not why:
        print('Pre-flight passed: release-send refuses nothing here, send.py --check\'s checks included (#2540, sm-send-check: the door, the '
              'PRE-STAGE tests, the claims taken in memory and the zip check).')
    if why is not None:   # #2558: the only way release-send's word reaches a session is its subscription to the PR
        print(SUBSCRIBE)
    return 1 if why else 0


# ------------------------------------------------------------------ Live wakes the next (move 23040)

def open_handovers(gh, cwd=DOCS):
    """[{pr, stem, session, ticket, names, allow_pending}] for every open handover PR, read off its head as data."""
    out = []
    for pr in gh.open_prs():
        n, head = pr['number'], str(pr['head']['sha'])
        files = gh.files(n)
        stem, _ = handover_pair(files)
        if not stem:
            continue
        git('fetch', '-q', 'origin', '+refs/pull/%d/head:refs/remotes/origin/pr-%d' % (n, n), cwd=cwd, check=False)
        try:
            ho = json.loads(show(head, HANDOVER + stem + '.json', cwd) or b'')
            with zipfile.ZipFile(io.BytesIO(show(head, HANDOVER + stem + '.zip', cwd))) as z:
                names = [x for x in z.namelist() if not x.endswith('/')]
        except (ValueError, zipfile.BadZipFile, RuntimeError):
            continue
        out.append({'pr': n, 'stem': stem, 'session': str(ho.get('session') or ''), 'ticket': ho.get('ticket'), 'names': names,
                    'allow_pending': str(ho.get('allow_pending') or '')})
    return out


def return_claims(stem, builder='', names=(), cwd=DOCS, sent=''):
    """#2542: a release Live on the mirror gives its claims back on main at once: every claim naming it as its release, and its builder's
    claims with no release on its files. -> the claims returned ([] when none held), or None when main couldn't be written. Never raises.
    Test: tools/workflow-tests/claims-return-on-live-test.py."""
    import checkout
    mine = {stem, stem + '.zip'}
    names = set(names)
    at = checkout._when(sent)   # move 3787: a builder's claim taken after the send is for its next work, and stays

    def held(c):
        since = checkout._when(c.get('since'))
        return c.get('release') in mine or (not c.get('release') and builder and c.get('session') == builder and c.get('path') in names
                                            and not (at and since and since > at))

    if not any(held(c) for c in _claims_at('origin/main', cwd)['claims']):
        return []

    def drop(d):
        gone = [c for c in d['claims'] if held(c)]
        d['claims'] = [c for c in d['claims'] if not held(c)]
        return gone

    try:
        gone = checkout.save(drop, 'Check-in: %s.zip is live on the mirror, its claims returned (#2542)' % stem, docs=cwd) or []
    except (SystemExit, Exception) as e:   # noqa: B014: the next wake run tries again
        print('wake: %s.zip\'s claims not returned (%s).' % (stem, str(e)[:200] or type(e).__name__))
        return None
    for c in gone:
        print('wake: returned (live): ' + checkout.describe(c))
    return gone


def merged_zip(stem, zsha, cwd=DOCS):
    """(zip bytes or None, builder session, its commit's time) of a release release-send merged, read from its own commit (sm-wake-nozip, move 2973; move
    3787): main's inbox loses the zip once the site takes it (within minutes) and main never holds the handover json (put_outputs removes
    it), so reading those left the builder '' and skipped the Live: #963's and #965's builder claims stayed held. Main's inbox and
    handover are the fallback (a release sent before its commit said Handover)."""
    import checkout
    sha, builder = checkout.release_commit(stem, cwd, zsha)
    zb = show(sha, INBOX + stem + '.zip', cwd) if sha else None
    if zb is None:
        zb = show('origin/main', INBOX + stem + '.zip', cwd)
    if not builder:
        builder = str(json.loads(show('origin/main', HANDOVER + stem + '.json', cwd) or b'{}').get('session') or '')
    t = git('show', '-s', '--format=%ct', sha, cwd=cwd, check=False).strip() if sha else ''
    sent = datetime.datetime.fromtimestamp(int(t), UTC).strftime('%Y-%m-%dT%H:%M:%SZ') if t.isdigit() else ''
    return zb, builder, sent


def cmd_wake(a, gh=None, cwd=DOCS):
    """Move 23040: each release this workflow merged (the queue's last 6 hours) whose files are now byte-equal on the live mirror is Live:
    recorded on its ticket once, told to its builder on its PR, and told to every release next in line (session_tell.next_in_line) on
    theirs. Never fails the run."""
    gh = gh or GH()
    mirror = find_mirror(cwd, getattr(a, 'mirror', ''))
    if not mirror:
        print('wake: no live mirror; nothing read.')
        return 0
    sync_at, sync_sha = session_tell.mirror_sync(mirror)
    waiting = None
    for rel in session_tell.merged_releases(main_moves(cwd), WORKFLOW):
        key = 'release-send live %s' % rel['zsha'][:12]
        done = recorded(key, cwd)
        try:
            zb, builder, sent = merged_zip(rel['stem'], rel['zsha'], cwd)
            if zb is None:   # sm-wake-nozip: a merged release whose zip is no longer in the inbox is skipped, never the rest of the list
                raise ValueError('no inbox zip')
        except (RuntimeError, ValueError):
            if done:
                return_claims(rel['stem'], cwd=cwd)
            continue
        if hashlib.sha256(zb).hexdigest() != rel['zsha']:
            continue
        blobs = session_tell.zip_blobs(zb)
        if done:   # #2542: Live already; a claim still held (a failed push, or taken before this) goes now
            return_claims(rel['stem'], builder, list(blobs), cwd, sent)
            continue
        if not session_tell.is_live(blobs, session_tell.mirror_tree(mirror, {session_tell.mirror_path(n) for n in blobs})):
            continue
        if waiting is None:
            waiting = open_handovers(gh, cwd)
        nxt = session_tell.next_in_line(rel['stem'], list(blobs), waiting, _claims_at('origin/main', cwd)['claims'])
        back = return_claims(rel['stem'], builder, list(blobs), cwd, sent)   # #2542: after next_in_line read them, before the record says Live
        live = '%s.zip (#%s, PR #%d) is live: its %d synced files are byte-equal on the mirror at Sync %s (%s)' % (
            rel['stem'], rel['ticket'], rel['pr'], len(blobs), sync_at, sync_sha)
        told = '; '.join('%s (%s, %s)' % (n['session'] or '?', ('PR #%d' % n['pr']) if n['pr'] else 'no PR yet: its ticket #%s' % n['ticket'],
                                           n['why']) for n in nxt) or 'none'
        if not record(rel['ticket'], 'result', '%s: %s. Claims returned: %s. Told: its builder %s on PR #%d; next in line: %s.' % (
                key, live, 'not written (the next run tries again)' if back is None else len(back), builder or '?', rel['pr'], told), cwd):
            continue   # told on the next run, once the record is written
        session_tell.tell(gh, rel['pr'], builder, 'live', 'live %s' % rel['zsha'][:12], live + '. Its Live, sync and byte check are '
                          'the Project Manager\'s to record on the ticket.')
        for n in nxt:
            say = '%s, and %s. Rebuild on this Sync\'s live copies now (note: "built on Sync: %s"), then push to your handover PR.' % (
                live, n['why'], sync_at)
            if n['pr']:
                session_tell.tell(gh, n['pr'], n['session'], 'next', 'next %s' % rel['zsha'][:12], say)
            elif n['ticket']:
                record(n['ticket'], 'result', 'release-send next %s %s: %s (for %s)' % (rel['zsha'][:12], n['session'][:20], say, n['session']), cwd)
        print('wake: %s' % live)
    return 0


def cmd_reviewed(a, gh=None, cwd=DOCS):
    """Move 23212: a reviewed non-release PR is merged by code (merge_reviewed.py). Never fails the run."""
    import merge_reviewed
    try:
        merge_reviewed.run(gh or GH(), cwd)
    except Exception as e:   # noqa: B902: the next run tries again
        print('reviewed: stopped (%s).' % (str(e)[:200] or type(e).__name__))
    return 0


def main(argv=None):
    ap = argparse.ArgumentParser()
    sp = ap.add_subparsers(dest='cmd', required=True)
    n = sp.add_parser('next'); n.add_argument('--out', required=True); n.add_argument('--mirror', default='')
    s = sp.add_parser('send'); s.add_argument('--dir', required=True); s.add_argument('--mirror', required=True)
    l = sp.add_parser('land'); l.add_argument('--dir', required=True); l.add_argument('--mirror', required=True)
    f = sp.add_parser('preflight', help='#2522: what release-send would refuse on this branch, before the push')
    f.add_argument('--ref', default='HEAD'); f.add_argument('--no-fetch', action='store_true')
    f.add_argument('--mirror', default='', help='#2540: the live mirror send.py\'s checks read (else $TV_MIRROR, else ../traverse-3way-sync)')
    f.add_argument('--no-door', action='store_true', help='only the checks before send.py (the push hook\'s): never a pass')
    w = sp.add_parser('wake', help='move 23040: a merged release now live on the mirror tells its builder and the next in line')
    w.add_argument('--mirror', default='')
    sp.add_parser('reviewed', help='move 23212: merge a non-release PR once Release & QA, another session, recorded a Go on its head and its checks are green')
    a = ap.parse_args(argv)
    return {'next': cmd_next, 'send': cmd_send, 'land': cmd_land, 'preflight': cmd_preflight, 'wake': cmd_wake, 'reviewed': cmd_reviewed}[a.cmd](a)


if __name__ == '__main__':
    sys.exit(main())
