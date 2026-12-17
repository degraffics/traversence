"""#2067 r2g: the plan step on an Audit ticket (#684, pm-run 50026425210) and a Done when the staging gate can check (#673).

(1) #684 is an Audit ticket at Found. GaugeTasks::STAGES gives an Audit ticket no Planning (Found → Diagnosing → Confirmed → "the
ticket it opens"), so the plan step's goal and Done when were refused ("only Planning/Building/Implementation accept them") and its
question went unanswered (move 15630). Now: triage routes an Audit ticket to its plan step only (never delivered, even with a
"planned" record), plans it apart, and the brief says to open its Work ticket with queue.py open-work; queue.py refuses goal and
done-when on it with that command.
(2) #673's Done when named its page as "promotions.php" and its words without quotes, so nothing was checked on staging. The plan
step writes "/admin/<module>/<section> shows '<words>'" or "<name>-test passes"; queue.py refuses a Done when with neither, unless
--live-only says why (decisions/0183 §2; #2067 r2f).
"""
import argparse, json, os, sys, tempfile
import pytest

HERE = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, HERE)
sys.path.append(os.path.join(HERE, '..', 'page-audit'))
import triage as T  # noqa: E402
import importlib.util  # noqa: E402
import ticket  # noqa: E402
import donewhen as D  # noqa: E402

_spec = importlib.util.spec_from_file_location('tv_queue', os.path.join(HERE, '..', 'page-audit', 'queue.py'))
Q = importlib.util.module_from_spec(_spec); _spec.loader.exec_module(Q)

T684_WHAT = ("Release #481 was stopped by the before-and-after check: Access or privacy (0066 included): This test account could sign "
             "in before and can't after (member, (sign-in), -)")
# #684 as pm-run 50026425210 left it: scope and a "planned" record written (moves 15628-15629), no goal or Done when, the question
T684 = {'id': 684, 'title': T684_WHAT, 'what': T684_WHAT, 'ticket': 'audit', 'stage': 'Found', 'stage_key': 'found', 'lane': 'release-qa-lead',
        'in_scope': 'tools/page-audit/check-kit.mjs, tools/page-audit/beforeafter.mjs', 'goal': '', 'done_when': '',
        'history': [['2026-12-17 10:02', 'Project Manager (pm-run 50026425210, plan 000)', 'PM plan (#2035): planned — #481 withdrew itself ...']]}
T673_DW = ("The Founder's meeting-kit page (in the admin, under promotions.php) lists the kit's five parts, each with a live pass/fail from a "
           "real check: (1) enhanced page: a test listing's page shows <meta name=robots noindex,nofollow> while its account is promotional "
           "and loses it on conversion (0034); (2) prototype store: a draft storefront for that listing opens with Preview and is not public "
           "(0139); (3) GO Codes: three codes (door, handout, event) resolve on trvgo.us and the admin shows each one's count after a test scan "
           "(0094); (4) leave-behind: a printable page shows the claim link and a QR that decodes to it (0081); (5) members' Core trial: a "
           "30/60/90-day trial with review date can be granted from the admin and shows on the member's account, Core only (0034, 0181); all "
           "five rows pass on live")


@pytest.fixture
def docs(monkeypatch):
    with tempfile.TemporaryDirectory() as d:
        os.makedirs(os.path.join(d, 'site-audit', 'results'))
        json.dump({'requests': [{'id': 684, 'what': T684_WHAT, 'stage': 'found', 'ticket': 'audit'},
                                {'id': 2067, 'what': 'The deciding PM', 'stage': 'planning', 'ticket': 'work'}]},
                  open(os.path.join(d, 'site-audit', 'results', 'build-requests.json'), 'w'))
        monkeypatch.setattr(ticket, 'DOCS', d)
        monkeypatch.setenv('QUEUE_AS', 'Builder (test)')
        yield d


def args(**k):
    base = dict(cmd='', id=None, arg=None, what=None, goal=None, done_when=None, scope=None, brief=None, live_only=None, note=None,
                as_='Project Manager (pm-run test, plan 000)', local=False)
    base.update(k)
    return argparse.Namespace(**base)


# ---- (1) #684: an Audit ticket's plan opens its Work ticket --------------------------------------------------------------------

def test_684_audit_is_planned_never_delivered():
    assert T.is_audit(T684) and not T.is_audit({'ticket': 'work', 'stage_key': 'planning'})
    assert T.is_audit({'stage_key': 'diagnosing'}), 'an older export without "ticket": its stage says it'
    with tempfile.TemporaryDirectory() as tmp:
        rd = os.path.join(tmp, 'run-1'); os.makedirs(rd)
        json.dump({'tickets': [{'id': 684, 'verdict': 'do', 'priority': 'P2', 'group': 'release check', 'scope': 'ok', 'done_when': 'ok'}]},
                  open(os.path.join(rd, 'verdicts.json'), 'w'))
        plans = []
        groups, skipped = T.do_groups({'tickets': [T684]}, tmp, most=0, plans=plans)
        assert groups == [], 'a "planned" record on an Audit ticket never makes it deliverable (send.py refuses its ticket at Found)'
        assert skipped == {'an Audit ticket: its plan opens its Work ticket': 1}
        pg = T.plan_groups(plans, 0)
        assert len(pg) == 1 and pg[0]['audit'] is True and [t['id'] for t in pg[0]['tickets']] == [684]
        brief = T.plan_brief(pg[0], '50026425210')
        assert 'AUDIT ticket at found' in brief and 'queue.py' in brief and 'open-work <id>' in brief


def test_audit_and_work_tickets_plan_apart():
    w = dict(T684, id=700, ticket='work', stage='Planning', stage_key='planning', in_scope='', history=[])
    v = {'priority': 'P2', 'group': 'release check'}
    pg = T.plan_groups([(2, 4, 684, v, T684), (2, 4, 700, v, w)], 0)
    assert sorted((g['audit'], [t['id'] for t in g['tickets']]) for g in pg) == [(False, [700]), (True, [684])]


def test_684_goal_and_done_when_on_the_audit_ticket_name_open_work(docs):
    for cmd, arg in (('goal', 'Releases aren\'t stopped when staging\'s database is down'), ('done-when', 'check-kit-test passes')):
        with pytest.raises(SystemExit) as e:
            Q.move_of(args(cmd=cmd, id='684', arg=arg))
        assert 'Audit ticket (at found)' in str(e.value) and 'queue.py open-work 684' in str(e.value)


def test_684_open_work_moves(docs):
    a = args(cmd='open-work', id='684', goal="Releases aren't stopped when staging's database is down (#284)",
             done_when="transient-signin-test passes",   # r6b: every clause one its verifier can read
             scope='tools/page-audit/check-kit.mjs, tools/page-audit/beforeafter.mjs', adds='tools/piece3-tests/transient-signin.mjs')   # r2j: its release adds it
    w, x = Q.open_work(a)
    n = w['new']
    assert n['what'] == 'Fix: ' + T684_WHAT, 'the title GaugeTasks::auditConfirm gives the Work ticket an Audit ticket opens'
    assert n['replaces'] == [684] and n['goal_words'] == a.goal and n['done_when'] == a.done_when and n['gauge'] == 'area:audit'
    assert w['scope'] == a.scope and w['goal'] == a.goal and w['done_when'] == a.done_when and 'id' not in w
    assert w['record']['kind'] == 'decision' and w['record']['body'].startswith(T.PLAN + 'planned — opened from Audit #684')
    assert x == {'session': a.as_, 'id': 684, 'withdraw': x['withdraw']} and n['what'] in x['withdraw']
    # the Work ticket's move passes the site's checks as queue.py sees them: a goal, a scope with paths
    assert T.scoped({'goal': w['goal'], 'done_when': w['done_when'], 'in_scope': w['scope']})


def test_open_work_refusals(docs):
    ok = dict(goal='g', done_when='x-test passes', scope='tools/page-audit/check-kit.mjs')
    with pytest.raises(SystemExit) as e:
        Q.open_work(args(cmd='open-work', id='2067', **ok))
    assert "isn't one" in str(e.value), 'a Work ticket takes goal, done-when and plan'
    with pytest.raises(SystemExit):
        Q.open_work(args(cmd='open-work', id='684', **dict(ok, scope='check-kit.mjs')))
    with pytest.raises(SystemExit) as e:   # r6b: a clause its verifier can't read is refused, live-only or not
        Q.open_work(args(cmd='open-work', id='684', live_only='only a live sign-in shows it', **dict(ok, done_when='sign-in works again')))
    assert "verifier can't read" in str(e.value)
    with pytest.raises(SystemExit) as e:   # readable, but nothing the staging gate checks
        Q.open_work(args(cmd='open-work', id='684', **dict(ok, done_when='the Report shows no red lines on live')))
    assert 'staging' in str(e.value)
    w, _ = Q.open_work(args(cmd='open-work', id='684', live_only='only a live sign-in shows it', **dict(ok, done_when='the Report shows no red lines on live')))
    assert 'live-only Done when: only a live sign-in shows it' in w['record']['body']


# ---- (2) #673: a Done when the staging gate can check ---------------------------------------------------------------------------

def test_673_done_when_has_nothing_for_staging():
    staging, live = D.plan_check(T673_DW)
    assert staging == [] and len(live) == 6, 'the 6 items #673\'s after look listed, all live'
    why = D.plan_problem(T673_DW)
    assert "/admin/<module>/<section> shows '<words>'" in why and '<name>-test' in why and '0183 §2' in why


def test_673_rewritten_in_the_form_is_checked_on_staging():
    dw = ("/admin/growth/meeting-kit shows 'Enhanced page'; /admin/growth/meeting-kit shows 'Core trial'; "
          "meeting-kit-test passes; the Report shows no red lines on live")
    staging, live = D.plan_check(dw)
    assert staging == ["/admin/growth/meeting-kit shows 'Enhanced page'", "/admin/growth/meeting-kit shows 'Core trial'",
                       'meeting-kit-test passes']
    assert live == ['the Report shows no red lines on live'], 'a live-only clause stays as it is'
    assert D.plan_problem(dw) == ''
    # and the gate itself (donewhen.parse) reads the page clauses as staging checks
    assert [c['shows'] for it in D.parse(dw, known={}) for c in it['checks']] == ['Enhanced page', "Core trial"]
    assert D.plan_problem('/listing/blue-door shows \'Claim this listing\'') == '', 'a public path too'


def test_done_when_command_refuses_the_673_form(docs):
    with pytest.raises(SystemExit) as e:
        Q.move_of(args(cmd='done-when', id='2067', arg=T673_DW))
    assert "verifier can't read" in str(e.value)   # r6b reads it before the staging gate does, live-only or not
    with pytest.raises(SystemExit) as e:
        Q.move_of(args(cmd='done-when', id='2067', arg=T673_DW, live_only='needs live data'))
    assert "verifier can't read" in str(e.value)
    with pytest.raises(SystemExit) as e:
        Q.move_of(args(cmd='done-when', id='2067', arg='the Report shows no red lines on live'))
    assert 'nothing in this Done when can be checked on staging' in str(e.value)
    m = Q.move_of(args(cmd='done-when', id='2067', arg='the Report shows no red lines on live', live_only='needs live data'))
    assert m['done_when'] == 'the Report shows no red lines on live'
    with pytest.raises(SystemExit) as e:   # #2067 r2j: a named test nobody writes is refused; its release names the file it adds
        Q.move_of(args(cmd='done-when', id='2067', arg='meeting-kit-test passes; the Report shows no red lines on live'))
    assert 'not in the repo' in str(e.value)
    m = Q.move_of(args(cmd='done-when', id='2067', arg='meeting-kit-test passes; the Report shows no red lines on live', adds='tools/promotions-tests/meeting-kit.php'))
    assert m['done_when'].startswith('meeting-kit-test passes')


def test_plan_brief_asks_for_the_form():
    g = {'group': 'g', 'tickets': [dict(T684, id=700, ticket='work', stage_key='planning', verdict={})]}
    b = T.plan_brief(g, 'k')
    for w in ("/admin/<module>/<section> shows \\'<words>\\'".replace('\\', ''), '<name>-test passes', 'decisions/0183 §2', '#2067 r2f, r2g',
              'promotions.php', '--live-only'):
        assert w in b, w
    assert 'AUDIT ticket at' not in b.split('2. For each ticket')[0], 'a Work ticket is not marked as an Audit one'
