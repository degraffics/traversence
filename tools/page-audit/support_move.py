#!/usr/bin/env python3
"""A session's finished support task (#2263 r5f): appends {n, task, ticket, event: task_done, evidence, session} to releases/support-moves.json.
Refuses empty evidence; n is never reused. The site applies it on the push's ping (SupportRun::fromGit). Usage:
  support_move.py <task id> --ticket <support ticket id> --evidence "<what was checked and the proof>" --session "<call id>"
  support_move.py cannot <task id> --ticket <support ticket id> --why "<why, and what it needs>" --session "<call id>"
A "cannot" (Jason, 2026-12-23: every task gets a response, no dead ends) hands the task to its next owner (SupportRun::onCannot).
The return contract (#2263 Release A; decisions/0184 §5's note of 2026-12-23), committed to main at once (n is taken on main's copy, never reused):
  support_move.py result <task id> --ticket <id> --outcome done|nogo|question --evidence "<proof>" [--actions '<JSON list>']
                  [--to "<owner>" --question "<the one question>"] --session "<call id>" [--local]
Actions (each applied or refused on the ticket's thread by SupportRun::applyActions): set_field (done_when|tier, with a cite), ruling,
task_add, task_withdraw, task_done, move, reply, release, question (#2263 A2: a task stops with one question to a named owner, no task
made). The done and cannot forms above keep working.
The run's start (#2263 A2), sent by support-task.yml's first step, committed to main at once: the site shows the task Running only then:
  support_move.py started <task id> --ticket <id> --call <call id> --run <Actions run id> [--local]
The session door (Jason, 2026-12-24: "I should see a ticket in the support queue and see everything that has been done even though you are
bypassing the agents and working as sessions"). A session's request is a support ticket first, opened through the one door
(SupportIntake::receive('session', ...), its fields conformed by app/data/support-intake-map.json's session map; a field no rule decides is
flagged "needs mapping"), and the session's records land on that ticket's thread with its role, session and cost (the TaskCall shape):
  support_move.py new --subject "<what>" --request "<the request as received>" --category <Issue|Request|...|machinery|process>
                  --area <module/section> [--tier 1-4] [--priority 2-4] [--done-when "<checks>"] [--asked-by Jason] [--why "..."]
                  --role "<the role it acts as>" --session <session id> [--key <its own key>] [--link <url>]... [--work <Work id>] [--local]
  support_move.py record (--ticket <id> | --key <key>) <start|decision|question|answer|action|files|release|result|end> --note "..."
                  --role "<role>" --session <session id> [--link <PR, commit or queue move>]... [--context <k>] [--cost <usd>] [--local]
  (support move 1158, context_guard.py: a builder passes --context <k>, its context in thousands of tokens; past 170k a session's start and a
  builder's start, decision, action, files and release records are refused with the hand-off line; a gate's No-go on a builder past 150k
  carries the hand-off line for the session manager in its own thread line: the site opens no task from a record, move 1192.)  support_move.py context-check [--since <n>]: builder records with no context
  support_move.py record decision (--ticket <id> | --key <key>) --gate planning|adr|build|tier4|design --verdict go|nogo (design: approve|notpage|
                  changes|reopen) [--sha <zip sha256 | PR head>] --role "<role>" --note "…"   # support move 476: a release's gates live here
  support_move.py record void --move <the start's n> --reason "…" [--role …] [--session <id>] [--self <id>]   # support move 1011
                  A start (and a void) names the session running it (CLAUDE_CODE_REMOTE_SESSION_ID; where that is unknown, --session
                  must equal --self). A void takes back a start that named the wrong session: from that session or the session manager only.
  support_move.py find (--key <key> | --work <Work id>)   # the support ticket a key or an in-flight Work ticket names
new's key (default: made from the session and the subject) finds the ticket again, so a record can name it before its number is known.
--work names the Work-queue ticket it is about: that Work ticket's support ticket is the one (linked, never a second).
"""
import argparse, datetime, json, os, re, sys

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
FILE = os.path.join(os.path.dirname(__file__), '..', '..', 'releases', 'support-moves.json')
REL = 'releases/support-moves.json'


# #2525 (the privacy guard's 22519 (6)): this repository is public. A private support ticket (its ids and session keys in
# releases/support-private.json, written by the site) takes a move's number, kind and outcome only: any words are refused here,
# before they are committed, and the move carries PRIVATE_WORDS instead. Its words are written on the ticket's own page.
PRIVATE_FILE = os.path.join(os.path.dirname(__file__), '..', '..', 'releases', 'support-private.json')
PRIVATE_WORDS = 'private ticket: its words are on its page'


def _now():
    """The record's moment: the session's own, also when the records fold lands it later (records.now, sm-records-off-main)."""
    import records
    return records.now()


def private_list():
    """The private tickets' ids and keys: main's copy where git has it (the newest), else the working file; none when neither is there."""
    txt = None
    try:
        import subprocess
        r = subprocess.run(['git', 'show', 'origin/main:releases/support-private.json'], cwd=os.path.dirname(os.path.abspath(__file__)),
                           capture_output=True, text=True, timeout=20)
        if r.returncode == 0:
            txt = r.stdout
    except Exception:
        txt = None
    if txt is None and os.path.exists(PRIVATE_FILE):
        txt = open(PRIVATE_FILE).read()
    try:
        d = json.loads(txt) if txt else {}
    except ValueError:
        d = {}
    return set(int(x) for x in d.get('tickets', []) if str(x).isdigit()), set(str(x) for x in d.get('keys', []))


def private_words(ticket, key, texts, actions=None):
    """Refuses words on a private ticket (texts: {flag: value}); returns True when the ticket is private (the move then carries PRIVATE_WORDS)."""
    ids, keys = private_list()
    if not ((int(ticket or 0) and int(ticket) in ids) or (str(key or '').strip() and str(key).strip() in keys)):
        return False
    said = [f for f, v in texts.items() if str(v or '').strip() and str(v).strip() != PRIVATE_WORDS]
    if said or actions:
        raise SystemExit('refused: support ticket %s is private: this public repository takes its number, kind and outcome only (%s).'
                         ' Write the words on the ticket\'s own page; leave %s empty here.'
                         % (ticket or key, 'its actions' if actions and not said else ', '.join(said), ', '.join(said) or '--actions'))
    return True


def add_cannot(path, task, ticket, why, session):
    if private_words(ticket, '', {'--why': why}):
        why = PRIVATE_WORDS
    if len(why.strip()) < 10:
        raise SystemExit('refused: say why it cannot be done and what it needs (at least a few words)')
    if not session.strip():
        raise SystemExit('refused: name the session or call')
    d = json.load(open(path)) if os.path.exists(path) else {'moves': []}
    n = max([int(m.get('n', 0)) for m in d['moves']] + [0]) + 1
    d['moves'].append({'n': n, 'task': int(task), 'ticket': int(ticket), 'event': 'cannot', 'why': why.strip(), 'evidence': why.strip(), 'session': session.strip()})
    with open(path, 'w') as f:
        json.dump(d, f, indent=1)
        f.write('\n')
    return n


def add(path, task, ticket, evidence, session):
    if private_words(ticket, '', {'--evidence': evidence}):
        evidence = PRIVATE_WORDS
    if not evidence.strip():
        raise SystemExit('refused: a task is done with its evidence (what was checked and the proof)')
    if not session.strip():
        raise SystemExit('refused: name the session or call')
    d = json.load(open(path)) if os.path.exists(path) else {'moves': []}
    n = max([int(m.get('n', 0)) for m in d['moves']] + [0]) + 1
    d['moves'].append({'n': n, 'task': int(task), 'ticket': int(ticket), 'event': 'task_done', 'evidence': evidence.strip(), 'session': session.strip()})
    with open(path, 'w') as f:
        json.dump(d, f, indent=1)
        f.write('\n')
    return n


# #21221: the site's Done-when limits (SupportRun::DONE_WHEN_MAX, VERIFY_ITEMS_MAX, VERIFY_ITEM_MAX): over them a move is refused here, with
# the limit named, as the site refuses it; nothing is cut.
DONE_WHEN_MAX, VERIFY_ITEMS_MAX, VERIFY_ITEM_MAX = 8000, 20, 1000
# The session door's Done-when goes through SupportIntake::takeDoneWhen, which keeps 2,000 until #21221's intake change (D, after #2380) is
# live: until then the door refuses past 2,000 rather than let the site cut it (CTO, Planning, move 21234).
SESSION_DONE_WHEN_MAX = 2000


def done_when_problem(dw):
    """Pure: '' when Verify can read the Done-when whole, else what is over and its limit (SupportRun::doneWhenProblem's words)."""
    dw = str(dw or '').strip()
    if len(dw) > DONE_WHEN_MAX:
        return 'the Done-when is {:,} characters; the limit is {:,}: shorten it or split the ticket (nothing was cut)'.format(len(dw), DONE_WHEN_MAX)
    items = [x for x in (re.sub(r'^\s*(?:[-*\u2022]|\d{1,2}[.)])\s+', '', l).strip() for l in re.split(r'\r\n|\r|\n', dw)) if x]
    if len(items) > VERIFY_ITEMS_MAX:
        return 'the Done-when has %d items; Verify reads up to %d: join some items or split the ticket (nothing was cut)' % (len(items), VERIFY_ITEMS_MAX)
    for i, x in enumerate(items):
        if len(x) > VERIFY_ITEM_MAX:
            return 'the Done-when\'s item {} is {:,} characters; Verify reads up to {:,} characters an item: split it (nothing was cut)'.format(i + 1, len(x), VERIFY_ITEM_MAX)
    return ''


ACTION_TYPES = ('set_field', 'ruling', 'task_add', 'task_withdraw', 'task_done', 'move', 'reply', 'release', 'question')
OUTCOMES = ('done', 'nogo', 'question')


def check_actions(actions):
    """The typed actions as the site's applier takes them; a malformed one is refused here, before it is sent."""
    if not isinstance(actions, list):
        raise SystemExit('refused: --actions is a JSON list of actions')
    for a in actions:
        if not isinstance(a, dict) or a.get('type') not in ACTION_TYPES:
            raise SystemExit('refused: each action has a type: ' + ', '.join(ACTION_TYPES))
        if a['type'] == 'set_field' and (a.get('field') not in ('done_when', 'tier') or not str(a.get('cite', '')).strip()):
            raise SystemExit('refused: set_field sets done_when or tier, with its cite')
        if a['type'] == 'set_field' and a.get('field') == 'done_when' and done_when_problem(a.get('value')):
            raise SystemExit('refused: ' + done_when_problem(a.get('value')))
    return actions


def add_result(d, task, ticket, outcome, evidence, session, actions=None, to='', question=''):
    """#2263 Release A: one result move {n, task, ticket, event: result, outcome, evidence, actions, session[, to, question]}. Pure: edits d, returns n."""
    if outcome not in OUTCOMES:
        raise SystemExit('refused: the outcome is done, nogo or question')
    if private_words(ticket, '', {'--evidence': evidence, '--question': question}, actions):
        evidence = PRIVATE_WORDS
        if outcome == 'question':
            raise SystemExit('refused: support ticket %s is private: ask its question on the ticket\'s own page' % ticket)
    if not str(evidence).strip():
        raise SystemExit('refused: a result carries its evidence (what was checked and the proof)')
    if not str(session).strip():
        raise SystemExit('refused: name the session or call')
    if outcome == 'question' and (not str(to).strip() or not str(question).strip()):
        raise SystemExit('refused: a question names its one owner (--to) and asks one question (--question)')
    n = max([int(m.get('n', 0)) for m in d['moves']] + [0]) + 1
    m = {'n': n, 'task': int(task), 'ticket': int(ticket), 'event': 'result', 'outcome': outcome, 'evidence': str(evidence).strip(),
         'actions': check_actions(actions or []), 'session': str(session).strip()}
    if outcome == 'question':
        m['to'], m['question'] = str(to).strip(), str(question).strip()
    d['moves'].append(m)
    return n


def send_result(task, ticket, outcome, evidence, session, actions=None, to='', question='', local=False):
    """The result, written to releases/support-moves.json on main (one commit, retried when another push wins), or the local file."""
    if local:
        d = json.load(open(FILE)) if os.path.exists(FILE) else {'moves': []}
        n = add_result(d, task, ticket, outcome, evidence, session, actions, to, question)
        with open(FILE, 'w') as f:
            json.dump(d, f, indent=1); f.write('\n')
        return n
    import checkout
    old, checkout.REL = checkout.REL, REL
    old_norm, checkout.norm = checkout.norm, (lambda d: d if isinstance(d, dict) and isinstance(d.get('moves'), list) else {'moves': []})
    try:
        return checkout.commit_to_main(lambda d: add_result(d, task, ticket, outcome, evidence, session, actions, to, question),
                                       'Support move: task %s %s (%s)' % (task, outcome, str(session)[:40]))
    finally:
        checkout.REL, checkout.norm = old, old_norm


def lands_here(env=None):
    """sm-agent-job-split (move 3493): an agent job's request ('out', TV_RECORDS_OUT) or its fold (TV_FOLD_HEAD). There the done form and a
    cannot without --push land through checkout.land like every record: a read-only job's local file would reach nobody."""
    env = os.environ if env is None else env
    return bool(env.get('TV_FOLD_HEAD') or env.get('TV_RECORDS_OUT'))


def send_done(task, ticket, evidence, session):
    """The done form's move (task_done), landed on main as send_cannot lands a cannot; add()'s checks first, before anything is written."""
    import tempfile
    t = tempfile.NamedTemporaryFile('w', suffix='.json', delete=False); t.write('{"moves": []}'); t.close()
    add(t.name, task, ticket, evidence, session)
    m = json.load(open(t.name))['moves'][0]; os.unlink(t.name)
    import checkout
    old, checkout.REL = checkout.REL, REL
    old_norm, checkout.norm = checkout.norm, (lambda d: d if isinstance(d, dict) and isinstance(d.get('moves'), list) else {'moves': []})
    def apply(d):
        m['n'] = max([int(x.get('n', 0)) for x in d['moves']] + [0]) + 1; d['moves'].append(dict(m)); return m['n']
    try:
        return checkout.commit_to_main(apply, 'Support move: task %s done (%s)' % (task, str(session)[:40]))
    finally:
        checkout.REL, checkout.norm = old, old_norm


def add_started(d, task, ticket, call, run):
    """#2263 A2: the run confirmed its start {n, task, ticket, event: started, call, run, evidence, session}. Pure: edits d, returns n."""
    call, run = str(call).strip(), str(run).strip()
    if not call or not run:
        raise SystemExit('refused: a start names its call (--call) and its run (--run)')
    n = max([int(m.get('n', 0)) for m in d['moves']] + [0]) + 1
    d['moves'].append({'n': n, 'task': int(task), 'ticket': int(ticket), 'event': 'started', 'call': call, 'run': run,
                       'evidence': 'Actions run %s started (call %s)' % (run, call), 'session': call})
    return n


def send_started(task, ticket, call, run, local=False):
    """The start, written to releases/support-moves.json on main (one commit, retried when another push wins), or the local file."""
    if local:
        d = json.load(open(FILE)) if os.path.exists(FILE) else {'moves': []}
        n = add_started(d, task, ticket, call, run)
        with open(FILE, 'w') as f:
            json.dump(d, f, indent=1); f.write('\n')
        return n
    import checkout
    old, checkout.REL = checkout.REL, REL
    old_norm, checkout.norm = checkout.norm, (lambda d: d if isinstance(d, dict) and isinstance(d.get('moves'), list) else {'moves': []})
    try:
        return checkout.commit_to_main(lambda d: add_started(d, task, ticket, call, run), 'Support move: task %s started (%s)' % (task, str(call)[:40]))
    finally:
        checkout.REL, checkout.norm = old, old_norm


def send_cannot(task, ticket, why, session):
    """#2379: a "cannot" committed to releases/support-moves.json on main (one commit, retried when another push wins), as send_started writes a start."""
    import tempfile
    t = tempfile.NamedTemporaryFile('w', suffix='.json', delete=False); t.write('{"moves": []}'); t.close()
    add_cannot(t.name, task, ticket, why, session)   # its checks (a reason, a session), refused before anything is written
    m = json.load(open(t.name))['moves'][0]; os.unlink(t.name)
    import checkout
    old, checkout.REL = checkout.REL, REL
    old_norm, checkout.norm = checkout.norm, (lambda d: d if isinstance(d, dict) and isinstance(d.get('moves'), list) else {'moves': []})
    def apply(d):
        m['n'] = max([int(x.get('n', 0)) for x in d['moves']] + [0]) + 1; d['moves'].append(dict(m)); return m['n']
    try:
        return checkout.commit_to_main(apply, 'Support move: task %s cannot (%s)' % (task, str(session)[:40]))
    finally:
        checkout.REL, checkout.norm = old, old_norm


def add_event(d, event, work, evidence, session, go=None):
    """#2263 r5t: a move about a Work-queue ticket's release (event 'release_live', or 'verify' with go true/false). The support tickets made
    from that Work ticket follow it (SupportRun::onWork). Pure: edits d, returns n."""
    if event not in ('release_live', 'verify'):
        raise SystemExit('refused: event is release_live or verify')
    if not str(evidence).strip() or not str(session).strip():
        raise SystemExit('refused: a move carries its evidence and names its session')
    n = max([int(m.get('n', 0)) for m in d['moves']] + [0]) + 1
    m = {'n': n, 'event': event, 'work': int(work), 'evidence': str(evidence).strip(), 'session': str(session).strip()}
    if event == 'verify':
        m['go'] = bool(go)
    d['moves'].append(m)
    return n


def send_event(event, work, evidence, session, go=None, local=False):
    """Writes the move to releases/support-moves.json on main (one commit, retried when another push wins; as queue.py does), or the local file."""
    if local:
        d = json.load(open(FILE)) if os.path.exists(FILE) else {'moves': []}
        n = add_event(d, event, work, evidence, session, go)
        with open(FILE, 'w') as f:
            json.dump(d, f, indent=1); f.write('\n')
        return n
    import checkout
    old, checkout.REL = checkout.REL, REL
    old_norm, checkout.norm = checkout.norm, (lambda d: d if isinstance(d, dict) and isinstance(d.get('moves'), list) else {'moves': []})
    try:
        return checkout.commit_to_main(lambda d: add_event(d, event, work, evidence, session, go), 'Support move: %s on Work #%s (%s)' % (event, work, session[:40]))
    finally:
        checkout.REL, checkout.norm = old, old_norm


CATEGORY_WORDS = ('Issue', 'Request', 'Question', 'Correction', 'Account', 'Billing', 'Report', 'Decision', 'Alert',
                  'machinery', 'process', 'bug', 'fix', 'change', 'build', 'alarm', 'alert')   # the session map's allowed and table words
RECORD_KINDS = ('start', 'decision', 'question', 'answer', 'action', 'files', 'release', 'result', 'end')   # SupportIntake::RECORD_KINDS


def session_key(session, subject):
    """A new request's default key: the same session and subject give the same key, so a move sent twice is one ticket."""
    import hashlib
    return 'ses-' + hashlib.sha1(('%s|%s' % (str(session).strip(), ' '.join(str(subject).split()).lower())).encode('utf-8')).hexdigest()[:12]


def add_new(d, subject, request, category, area, role, session, tier=None, priority=None, done_when='', asked_by='', why='', key='', links=None, work=0):
    """The session door: {n, event: new, key, subject, request, category, area, [tier, priority, done_when, asked_by, why], role, session, links,
    evidence}. Refused here before it is sent: no subject, request, role or session, a category word the map has no rule for, an area that is not
    module/section, a tier or priority out of range. Pure: edits d, returns (n, key)."""
    subject, request, role, session = ' '.join(str(subject).split()), str(request).strip(), str(role).strip(), str(session).strip()
    if not subject or not request:
        raise SystemExit('refused: a new ticket says what it is (--subject) and the request as received (--request)')
    if not role or not session:
        raise SystemExit('refused: name the role the session acts as (--role) and the session (--session)')
    if category not in CATEGORY_WORDS and category.capitalize() not in CATEGORY_WORDS:
        raise SystemExit('refused: --category is one of ' + ', '.join(CATEGORY_WORDS))
    import re as _re
    if not _re.fullmatch(r'[a-z0-9_]+/[a-z0-9_]+', str(area or '')):
        raise SystemExit('refused: --area is an admin module/section, like config/workflows (app/admin/manifests.php)')
    # #2380 (R20; decisions/0184 §1-§2, 0183 §1): a session sets tier 1-4 and priority 2-4; Tier V comes only by escalation and Critical only
    # on evidence, both settled by the Project Manager (the session map's rules take nothing else: a 5 or a 1 would be flagged, never taken)
    if tier is not None and int(tier) not in (1, 2, 3, 4):
        raise SystemExit('refused: --tier is 1 to 4 for a session (Tier V only by escalation, settled by the Project Manager: decisions/0184 §1-§2, R20)')
    if priority is not None and int(priority) not in (2, 3, 4):
        raise SystemExit('refused: --priority is 2 (Urgent) to 4 (Routine) for a session (Critical only on evidence, settled by the Project Manager: decisions/0183 §1)')
    key = str(key).strip() or session_key(session, subject)
    n = max([int(m.get('n', 0)) for m in d['moves']] + [0]) + 1
    m = {'n': n, 'event': 'new', 'key': key[:120], 'subject': subject[:255], 'request': request[:8000], 'category': category, 'area': area,
         'role': role[:40], 'session': session[:80], 'links': [str(x).strip()[:300] for x in (links or []) if str(x).strip()],
         'evidence': 'Session %s (%s) opens a support ticket: %s' % (session[:80], role[:40], subject[:200])}
    for k, v in (('tier', tier), ('priority', priority)):
        if v is not None:
            m[k] = int(v)
    if int(work or 0) > 0:   # about a Work-queue ticket: its support ticket is the one (linked, never a second)
        m['work'] = int(work)
    if done_when_problem(done_when):   # #21221: refused with its limit, never cut
        raise SystemExit('refused: ' + done_when_problem(done_when))
    if len(str(done_when or '').strip()) > SESSION_DONE_WHEN_MAX:
        raise SystemExit('refused: the session door keeps a Done-when of up to {:,} characters (this one is {:,}) until the site\'s intake keeps it whole: '
                         'open the ticket without it and set it with a cited set_field (nothing was cut)'.format(SESSION_DONE_WHEN_MAX, len(str(done_when).strip())))
    for k, v, mx in (('done_when', done_when, DONE_WHEN_MAX), ('asked_by', asked_by, 2000), ('why', why, 2000)):
        if str(v or '').strip():
            m[k] = str(v).strip()[:mx]
    d['moves'].append(m)
    return n, m['key']


GATE_WORDS = ('planning', 'adr', 'build', 'tier4', 'design')   # support move 476: a release's gates, on its support ticket's thread


def gate_fields(d, kind, note, role, session, ticket, key, gate, verdict, sha):
    """Support move 476 (sm-support-only-gates): a gate's verdict, structured for release_send.gates() (support_gates.py reads it), refused
    here at record time as queue.py refused it: the form, the sha, the role the gate takes (gate_roles) and never the builder's own session.
    -> {} when no gate is given, else {gate, verdict[, sha]}."""
    gate, verdict, sha = str(gate or '').strip(), str(verdict or '').strip(), str(sha or '').strip()
    if not (gate or verdict or sha):
        return {}
    import gate_roles, support_gates
    if kind != 'decision' or gate not in GATE_WORDS:
        raise SystemExit('refused: a gate is recorded as: record decision --ticket <support id> --gate %s --verdict go|nogo --note "…" '
                         '[--sha <the zip\'s sha256>] (design: --gate design --verdict approve|notpage|changes|reopen)' % '|'.join(GATE_WORDS[:4]))
    if verdict not in (support_gates.DESIGN if gate == 'design' else ('go', 'nogo')):
        raise SystemExit('refused: --verdict for the %s gate is %s' % (gate, '|'.join(support_gates.DESIGN if gate == 'design' else ('go', 'nogo'))))
    if sha and not re.fullmatch(r'[0-9a-f]{64}|[0-9a-f]{40}', sha):
        raise SystemExit("refused: --sha is the zip's sha256 (64 hex, sha256sum <zip>), or for a non-release PR its head commit (40 hex)")
    if gate in ('build', 'tier4') and verdict == 'go' and not sha:
        raise SystemExit('refused: a %s Go cites the zip it approves (--sha <its sha256>, or a non-release PR\'s head): a Go on no sha never counts' % gate)
    bad = gate_roles.problem(gate, role) or support_gates.builder_problem(gate, session, d.get('moves') or [], ticket, key)
    if bad:
        raise SystemExit('refused: ' + bad)
    out = {'gate': gate, 'verdict': verdict}
    if sha:
        out['sha'] = sha
    return out


def find(d, key='', work=0):
    """Support move 476: the support ticket a key or a Work ticket names: [(ticket number or None, key)]."""
    import support_gates
    out = []
    for m in d.get('moves') or []:
        if m.get('event') != 'new' or not ((key and m.get('key') == key) or (work and str(m.get('work') or '') == str(work))):
            continue
        ids, _ = support_gates.linked(d['moves'], '', m.get('key'))
        out.append((sorted(ids)[0] if ids else None, m.get('key')))
    return out


def numeric_key(ticket, key):
    """Support key sm-numeric-key (move 1147): an all-digit --key is the ticket's number: (ticket, key, notice). '--key 322' is --ticket 322
    (support_gates.thread() links a record by its number, or by a real key carried with it; a bare '322' key linked nothing and hid C2e's
    gates, moves 1097, 1121, 1130, 1131). A real key is kept as given."""
    k = str(key or '').strip()
    if not k.isdigit() or not int(k):
        return ticket, key, ''
    if int(ticket or 0) and int(ticket) != int(k):
        raise SystemExit('refused: --key %s is all digits, a ticket number, and differs from --ticket %s: name one ticket' % (k, ticket))
    return int(k), '', 'notice: --key %s is all digits: recorded as --ticket %s' % (k, int(k))


def add_record(d, kind, note, role, session, ticket=0, key='', links=None, context=None, cost=None, gate='', verdict='', sha='', now=None):
    """A session's record on its support ticket {n, event: record, ticket|key, kind, note, role, session, links, context_k, cost_usd, evidence}.
    Pure: edits d, returns n."""
    if kind not in RECORD_KINDS:
        raise SystemExit('refused: a record is one of ' + ', '.join(RECORD_KINDS))
    ticket, key, said = numeric_key(ticket, key)
    if said:
        print(said, file=sys.stderr)
    if private_words(ticket, key, {'--note': note}):
        note = PRIVATE_WORDS
    if not str(note).strip():
        raise SystemExit('refused: a record says what happened (--note)')
    if not str(role).strip() or not str(session).strip():
        raise SystemExit('refused: name the role the session acts as (--role) and the session (--session)')
    if not int(ticket or 0) and not str(key or '').strip():
        raise SystemExit('refused: a record names its ticket (--ticket <id>) or its key (--key)')
    g = gate_fields(d, kind, note, role, session, ticket, key, gate, verdict, sha)
    import context_guard   # support move 1158: past 170k a session starts nothing new and a builder builds no further (R6, 0183 §5)
    bad = context_guard.refusal(d['moves'], kind, role, session, ticket, key, context, g.get('gate'))
    if bad:
        raise SystemExit('refused: ' + bad)
    if g.get('gate'):
        word = 'Go' if g['verdict'] == 'go' else 'No-go' if g['verdict'] == 'nogo' else g['verdict']
        if not re.match(r'\s*Gate %s: %s\b' % (g['gate'], re.escape(word)), str(note)):
            note = 'Gate %s: %s. %s' % (g['gate'], word, str(note).strip())
    hand = context_guard.handoff_task(d['moves'], ticket, key, g['verdict']) if g.get('gate') else []
    if hand:   # support move 1158 (fixed per move 1192): a No-go on a builder past 150k carries its hand-off in its own thread line
        note = str(note).strip() + ' ' + ' '.join(h for _, h in hand)
    n = max([int(m.get('n', 0)) for m in d['moves']] + [0]) + 1
    m = {'n': n, 'event': 'record', 'kind': kind, 'note': str(note).strip()[:8000], 'role': str(role).strip()[:40], 'session': str(session).strip()[:80],
         'links': [str(x).strip()[:300] for x in (links or []) if str(x).strip()], 'evidence': str(note).strip()[:2000]}
    if int(ticket or 0):
        m['ticket'] = int(ticket)
    if str(key or '').strip():
        m['key'] = str(key).strip()[:120]
    if context is not None:
        m['context_k'] = max(0, min(int(context), 100000))
    if cost is not None:
        m['cost_usd'] = round(max(0.0, min(float(cost), 100000.0)), 2)
    m.update(g)
    if hand:
        m['handoff_for'] = [b for b, _ in hand]
    m['at'] = (now or _now()).strftime('%Y-%m-%dT%H:%M:%SZ')   # the stop hook and release-send's retry read it
    d['moves'].append(m)
    return n


def running_session(env=None):
    """The session actually running this command (support move 1011): the cloud session's CLAUDE_CODE_REMOTE_SESSION_ID (cse_… is the same
    id as session_…), else ''. CLAUDE_CODE_SESSION_ID is a local UUID, not the session_… id records carry, so it is not read."""
    import support_gates
    env = os.environ if env is None else env
    return support_gates.sess_id(env.get('CLAUDE_CODE_REMOTE_SESSION_ID') or '')


def self_problem(kind, session, running, self_id=''):
    """Pure (support move 1011): '' unless a start or a void names a session that is not the one running it. When the running session can't
    be known (no CLAUDE_CODE_REMOTE_SESSION_ID), --session must equal an explicit --self. Move 1005 named the session manager in a builder's
    start on #326, and gate_roles then read the session manager as #326's builder."""
    import support_gates
    if kind not in ('start', 'void'):
        return ''
    named = support_gates.sess_id(session)
    if running:
        if named != running:
            return ('a %s names the session that runs it: --session %s, but this is %s (CLAUDE_CODE_REMOTE_SESSION_ID); record it from that '
                    'session, or leave --session out' % (kind, session or '(none)', running))
        return ''
    mine = support_gates.sess_id(self_id)
    if not mine:
        return ('this session is not known here (no CLAUDE_CODE_REMOTE_SESSION_ID): a %s needs --self <your own session id> (get_session, '
                'no id) equal to --session' % kind)
    if named != mine:
        return 'a %s names the session that runs it: --session %s is not --self %s' % (kind, session or '(none)', self_id)
    return ''


def add_void(d, target, reason, session, role='', now=None):
    """Pure (support move 1011): takes back a start that named the wrong session. Writes a new record {kind: action, voids: N} on the
    start's ticket and never edits the start; support_gates.voided() and gate_roles then ignore that start. Allowed only to the session the
    start names, or the session manager. Returns n."""
    import support_gates
    try:
        t = int(target)
    except (TypeError, ValueError):
        raise SystemExit('refused: --move is the start\'s move number')
    if not str(reason or '').strip():
        raise SystemExit('refused: a void says why (--reason)')
    start = next((m for m in d['moves'] if int(m.get('n') or 0) == t), None)
    if not start or start.get('event') != 'record' or start.get('kind') != 'start':
        raise SystemExit('refused: move %s is not a start record; only a start is voided' % t)
    if t in support_gates.voided(d['moves']):
        raise SystemExit('refused: move %s is already void' % t)
    who, named = support_gates.sess_id(session), support_gates.sess_id(start.get('session'))
    if not who or (who != named and who not in support_gates.SESSION_MANAGER):
        raise SystemExit('refused: only the session move %s names (%s) or the session manager voids it, not %s' % (t, named or '?', session or '(none)'))
    note = 'Void of move %s (a start naming %s): %s' % (t, named or '?', str(reason).strip())
    if private_words(start.get('ticket') or 0, start.get('key') or '', {'--reason': reason}):
        note = PRIVATE_WORDS
    n = max([int(m.get('n', 0)) for m in d['moves']] + [0]) + 1
    m = {'n': n, 'event': 'record', 'kind': 'action', 'voids': t, 'note': note[:8000], 'evidence': note[:2000],
         'role': (str(role).strip() or ('session manager' if who != named else 'builder'))[:40], 'session': who, 'links': []}
    for f in ('ticket', 'key'):
        if start.get(f):
            m[f] = start[f]
    m['at'] = (now or _now()).strftime('%Y-%m-%dT%H:%M:%SZ')
    d['moves'].append(m)
    return n


def send(apply, msg, local=False):
    """A move written to releases/support-moves.json on main (one commit, retried when another push wins), or the local file."""
    if local:
        d = json.load(open(FILE)) if os.path.exists(FILE) else {'moves': []}
        res = apply(d)
        with open(FILE, 'w') as f:
            json.dump(d, f, indent=1); f.write('\n')
        return res
    import checkout
    old, checkout.REL = checkout.REL, REL
    old_norm, checkout.norm = checkout.norm, (lambda d: d if isinstance(d, dict) and isinstance(d.get('moves'), list) else {'moves': []})
    try:
        return checkout.commit_to_main(apply, msg)
    finally:
        checkout.REL, checkout.norm = old, old_norm


if __name__ == '__main__':
    if len(sys.argv) > 1 and sys.argv[1] == 'new':
        a = argparse.ArgumentParser(prog='support_move.py new')
        for f in ('--subject', '--request', '--category', '--area', '--role', '--session', '--done-when', '--asked-by', '--why', '--key'):
            a.add_argument(f, default='')
        a.add_argument('--tier', type=int); a.add_argument('--priority', type=int); a.add_argument('--link', action='append', default=[])
        a.add_argument('--work', type=int, default=0, help='the Work-queue ticket it is about: its support ticket is the one, linked')
        a.add_argument('--local', action='store_true')
        x = a.parse_args(sys.argv[2:])
        ses = x.session or (os.environ.get('CLAUDE_CODE_REMOTE_SESSION_ID') or '').replace('cse_', 'session_')
        n, k = send(lambda d: add_new(d, x.subject, x.request, x.category, x.area, x.role, ses, x.tier, x.priority, x.done_when, x.asked_by, x.why, x.key, x.link, x.work),
                    'Support move: new ticket (%s)' % ses[:40], x.local)
        print('move', n, 'key', k)
        sys.exit(0)
    if len(sys.argv) > 2 and sys.argv[1] == 'record' and sys.argv[2] == 'void':
        a = argparse.ArgumentParser(prog='support_move.py record void')
        a.add_argument('--move', type=int, required=True); a.add_argument('--reason', default=''); a.add_argument('--role', default='')
        a.add_argument('--session', default=''); a.add_argument('--self', dest='self_id', default='')
        a.add_argument('--local', action='store_true')
        x = a.parse_args(sys.argv[3:])
        run = running_session()
        ses = x.session or run or x.self_id
        bad = self_problem('void', ses, run, x.self_id)
        if bad:
            raise SystemExit('refused: ' + bad)
        print('move', send(lambda d: add_void(d, x.move, x.reason, ses, x.role), 'Support move: void of move %s (%s)' % (x.move, ses[:40]), x.local))
        sys.exit(0)
    if len(sys.argv) > 1 and sys.argv[1] == 'record':
        a = argparse.ArgumentParser(prog='support_move.py record')
        a.add_argument('kind', choices=RECORD_KINDS); a.add_argument('--ticket', type=int, default=0); a.add_argument('--key', default='')
        a.add_argument('--note', default=''); a.add_argument('--role', default=''); a.add_argument('--session', default='')
        a.add_argument('--link', action='append', default=[]); a.add_argument('--context', type=int); a.add_argument('--cost', type=float)
        a.add_argument('--gate', default='', help='support move 476: a release gate (planning|adr|build|tier4|design) on this support ticket')
        a.add_argument('--verdict', default='', help='go|nogo (design: approve|notpage|changes|reopen)')
        a.add_argument('--sha', default='', help="the zip's sha256 (build, tier4), or a non-release PR's head commit")
        a.add_argument('--self', dest='self_id', default='', help='support move 1011: your own session id, when the running session is not known')
        a.add_argument('--local', action='store_true')
        x = a.parse_args(sys.argv[2:])
        run = running_session()
        ses = x.session or run or (x.self_id if x.kind == 'start' else '')
        bad = self_problem(x.kind, ses, run, x.self_id)
        if bad:
            raise SystemExit('refused: ' + bad)
        print('move', send(lambda d: add_record(d, x.kind, x.note, x.role, ses, x.ticket, x.key, x.link, x.context, x.cost, x.gate, x.verdict, x.sha),
                           'Support move: %s record (%s)' % (x.kind, ses[:40]), x.local))
        sys.exit(0)
if __name__ == '__main__':
    if len(sys.argv) > 1 and sys.argv[1] == 'find':
        a = argparse.ArgumentParser(prog='support_move.py find')
        a.add_argument('--key', default=''); a.add_argument('--work', type=int, default=0)
        x = a.parse_args(sys.argv[2:])
        import subprocess, support_gates
        subprocess.run(['git', 'fetch', '-q', 'origin', 'main'], cwd=os.path.dirname(os.path.abspath(__file__)), capture_output=True, timeout=60)
        got = find({'moves': support_gates.read_main(os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__)))))}, x.key, x.work)
        for t, k in got:
            print('support ticket %s key %s' % ('#%s' % t if t else '(number not yet on main)', k))
        sys.exit(0 if got else 1)
    if len(sys.argv) > 1 and sys.argv[1] == 'context-check':   # support move 1158: the stated assumption's measure
        a = argparse.ArgumentParser(prog='support_move.py context-check')
        a.add_argument('--since', type=int, default=1181, help='moves after this n (1181: the guard\'s own build start)')
        x = a.parse_args(sys.argv[2:])
        import context_guard
        d = json.load(open(FILE)) if os.path.exists(FILE) else {'moves': []}
        bad = context_guard.unmeasured(d.get('moves') or [], x.since)
        for m in bad:
            print('no --context: move %s %s %s on %s' % (m.get('n'), m.get('kind'), m.get('session'), m.get('ticket') or m.get('key')))
        print('%d builder record(s) after move %d carry no context' % (len(bad), x.since))
        sys.exit(1 if bad else 0)
    if len(sys.argv) > 1 and sys.argv[1] == 'result':
        a = argparse.ArgumentParser(prog='support_move.py result')
        a.add_argument('task'); a.add_argument('--ticket', required=True); a.add_argument('--outcome', required=True, choices=OUTCOMES)
        a.add_argument('--evidence', default=''); a.add_argument('--actions', default='[]'); a.add_argument('--to', default=''); a.add_argument('--question', default='')
        a.add_argument('--session', default=''); a.add_argument('--local', action='store_true')
        x = a.parse_args(sys.argv[2:])
        try:
            acts = json.loads(x.actions or '[]')
        except ValueError as e:
            raise SystemExit('refused: --actions is not JSON (%s)' % e)
        print('move', send_result(x.task, x.ticket, x.outcome, x.evidence, x.session, acts, x.to, x.question, local=x.local))
        sys.exit(0)
    if len(sys.argv) > 1 and sys.argv[1] == 'started':
        a = argparse.ArgumentParser(prog='support_move.py started')
        a.add_argument('task'); a.add_argument('--ticket', required=True); a.add_argument('--call', default=''); a.add_argument('--run', default='')
        a.add_argument('--local', action='store_true')
        x = a.parse_args(sys.argv[2:])
        print('move', send_started(x.task, x.ticket, x.call, x.run, local=x.local))
        sys.exit(0)
    if len(sys.argv) > 1 and sys.argv[1] == 'cannot':
        a = argparse.ArgumentParser(prog='support_move.py cannot')
        a.add_argument('task'); a.add_argument('--ticket', required=True); a.add_argument('--why', default=''); a.add_argument('--session', default='')
        a.add_argument('--push', action='store_true', help='#2379: commit it to main at once (a run that stops before its session, e.g. no packet)')
        x = a.parse_args(sys.argv[2:])
        print('move', send_cannot(x.task, x.ticket, x.why, x.session) if (x.push or lands_here()) else add_cannot(FILE, x.task, x.ticket, x.why, x.session))
        sys.exit(0)
    a = argparse.ArgumentParser()
    a.add_argument('task'); a.add_argument('--ticket', required=True); a.add_argument('--evidence', default=''); a.add_argument('--session', default='')
    x = a.parse_args()
    print('move', send_done(x.task, x.ticket, x.evidence, x.session) if lands_here() else add(FILE, x.task, x.ticket, x.evidence, x.session))
