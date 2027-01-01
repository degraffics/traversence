"""#2061 r2e: the deciding PM's repeats, watched conditions, held tickets and each ticket's own verdict, on the live cases."""
import re, json, os, sys, tempfile
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import triage as T
import run_failure as F

L = lambda tid, *ls: [['2026-12-17', 'x', 'Task #%d · %s' % (tid, l)] for l in ls]


def test_43_a_plan_question_holds_the_next_plan_until_answered():
    """#43: plan 14434 asked, plan 14454 re-asked "still open", 14478 planned anyway, the question never answered."""
    q = ('Project Manager (pm-run 49966840624, plan 000) asked: PM plan (#2035): #43 can\'t get a Done when from the decisions. '
         'Missing: the prepaid balance amount that becomes Gemini\'s cap, and the revenue that covers it under R36.')
    t = {'id': 43, 'title': 'Gemini paid tier', 'stage': 'Planning', 'history': L(43, 'Project Manager (pm-run 49966840624, plan 000) decided: ' + T.PLAN + 'route: agent, because …', q)}
    assert T.open_question(t).startswith('PM plan (#2035): #43 can\'t get') and T.plan_question(t)
    t2 = dict(t, history=t['history'] + L(43, 'Project Manager (pm-run 49967491377) answered: ' + T.SELF_ANSWER + ' its delivery ended question…'))
    assert T.plan_question(t2), 'pm-run\'s own re-take line is no answer'
    t3 = dict(t, history=t['history'] + L(43, 'PM task call (43-1) decided: the CFO Tier 4 answer: the cap is the $20 prepaid top-up (R36: Jason funded it)'))
    assert T.plan_question(t3) == '', 'its answerer\'s answer frees the plan'
    with tempfile.TemporaryDirectory() as tmp:
        rd = os.path.join(tmp, 'run-1'); os.makedirs(rd)
        json.dump({'tickets': [{'id': 43, 'verdict': 'do', 'group': 'g', 'priority': 'P2', 'scope': 'missing', 'done_when': 'missing'}]}, open(os.path.join(rd, 'verdicts.json'), 'w'))
        ps = []; gs, sk = T.do_groups({'tickets': [t]}, tmp, most=0, plans=ps)
        assert ps == [] and sk == {'its question waits for its answer': 1}, sk
        ps = []; gs, sk = T.do_groups({'tickets': [t3]}, tmp, most=0, plans=ps)
        assert [r[2] for r in ps] == [43], 'answered: its plan step goes on'


def test_118_a_dated_umbrella_is_watched_never_delivered_and_a_repeat_escalates_once():
    """#118: taken 3x (runs 49957651922, 49967491377, 49967976411), each ending on the same question; the answers only "already set"."""
    D = lambda r: 'Project Manager (pm-run %s) decided: %spm-run %s delivers it now' % (r, T.DELIVER, r)
    Q = lambda r: 'Builder (pm-run %s, group 000) reported: PM delivery run %s: question · #118 is the company goal, not a buildable release' % (r, r)
    A = 'PM task call (118-261217032746) decided: the Project Manager (8) Tier 2 answer: already set: decisions/0181 §1'
    h = L(118, D(1), Q(1), A, 'Project Manager (pm-run 2) answered: ' + T.SELF_ANSWER + ' its delivery ended question', D(2), Q(2))
    t = {'id': 118, 'title': 'Launch goal', 'stage': 'Building', 'done_when': 'go/no-go passed Thu Dec 31, 2026 against decisions/0181\'s six gates', 'goal': 'Jan 1', 'history': h}
    st, why = T.delivery(t)
    assert st == 'escalate' and 'question' in why, (st, why)
    assert T.delivery(dict(t, escalated=True))[0] == 'delivered', 'escalated once, never again'
    assert T.delivery(dict(t, history=h + L(118, 'CEO (session_x) answered: split it into the gates\' tickets')))[0] != 'escalate', 'a person\'s answer is new evidence'
    assert T.delivery(dict(t, history=L(118, D(1), Q(1), 'Jason edited: Done when', D(2), Q(2))))[0] != 'escalate', 'an edit of its words is new evidence'
    assert T.watch_due(t).startswith('go/no-go passed Thu Dec 31'), T.watch_due(t)
    with tempfile.TemporaryDirectory() as tmp:
        rd = os.path.join(tmp, 'run-1'); os.makedirs(rd)
        json.dump({'tickets': [{'id': 118, 'verdict': 'do', 'group': 'launch goal', 'priority': 'P2', 'scope': 'ok', 'done_when': 'ok'}]}, open(os.path.join(rd, 'verdicts.json'), 'w'))
        fresh = dict(t, history=[])
        acts = []; gs, sk = T.do_groups({'tickets': [fresh]}, tmp, most=0, acts=acts)
        assert gs == [] and sk == {'a watched condition now': 1} and acts[0]['kind'] == 'decision' and acts[0]['note'].startswith(T.WATCH + 'go/no-go passed'), (sk, acts)
        acts = []; gs, sk = T.do_groups({'tickets': [dict(fresh, watch='the Dec 31 go/no-go')]}, tmp, most=0, acts=acts)
        assert gs == [] and sk == {'watched': 1} and acts == [], 'watched: skipped, nothing recorded again'
        w = dict(fresh, history=L(118, 'CEO decided: ' + T.WATCH + 'the Dec 31 go/no-go; exits on the CEO\'s record'))
        assert T.watch_of(w).startswith('the Dec 31') and T.watch_of(dict(w, history=w['history'] + L(118, 'CEO decided: ' + T.WATCH_END + 'go'))) == ''
    # a delivery whose builder said it is an event becomes the watched condition (its act), never a re-take
    st, why = T.ticket_result('question', '#118 is the company goal, not a buildable release', 118, [118], 'No build can make #118\'s Done when true: it is a dated event (go/no-go passed Thu Dec 31, 2026)')
    assert st == 'watch' and T.result_act(st, why, 118, '9')['note'].startswith(T.WATCH + 'go/no-go passed Thu Dec 31')
    assert T.delivery(dict(t, history=L(118, D(3), 'B reported: PM delivery run 3: watch · its Done when is an event')))[0] == 'delivered'


def test_700_measurement_tickets_are_watched_on_their_runs():
    for d in ('5 green paths.mjs runs in a row on live', 'five consecutive green paths.mjs runs'):
        assert 'paths.mjs runs' in T.watch_due({'done_when': d}), d
    assert T.watch_due({'done_when': 'the page shows the count; tools/x.php passes'}) == ''


def test_run_49969130394_each_ticket_its_own_verdict_and_nothing_taken_is_planned():
    line = ('#366 already done: `DbUpdates::all/ranAlready/run` on the live mirror (sync-app/lib/DbUpdates.php:77,117,171) count a data file '
            'as run only by its own `db_updates_log` entry. `tools/migration-tests/bench_284.php` passed (All passed)')
    ids = [366, 637, 1144]
    moves = [{'id': 1144, 'session': 'Builder (pm-run 49969130394, group 000)', 'record': {'kind': 'question', 'body': "Goal, Done when and scope are 'none written', so a build has nothing to make true."}},
             {'id': 637, 'session': 'Builder (pm-run 49969130394, group 000)', 'record': {'kind': 'question', 'body': "This is the CIO's (with the CTO's) Tier 4 review record, not a build: it needs the reviewer lane to record verdicts on the 3 conditions. No code change is called for; route to the reviewers."}}]
    who = 'Builder (pm-run 49969130394, group 000)'
    r = {i: T.ticket_result('refused', line, i, ids, T.asked_in(moves, who, i)) for i in ids}
    assert r[366][0] == 'already', r[366]
    assert r[637][0] == 'review' and r[1144][0] == 'question', r
    assert T.result_act('review', r[637][1], 637, '1')['note'].startswith(T.REVIEW_NOTE)
    assert T.ticket_result('refused', line, 637, ids, '')[0] == 'failed', 'with no question of its own, #366\'s claim is no verdict for #637'
    assert T.review_record({'title': 'Tier 4 review record: the CIO\'s (with the CTO\'s) review of #1968'})
    assert not T.review_record({'title': 'Rescue counter on the Board'})
    # #1144: delivered with goal, Done when and scope all "none written": the plan step first
    assert not T.scoped({'goal': '', 'done_when': 'x', 'in_scope': 'y'}) and T.scoped({'goal': 'g', 'done_when': 'x', 'in_scope': 'y'})
    # #2061: a session took it (move 14521) a minute before the plan run wrote its plan
    mv = [{'id': 2061, 'session': 'Builder (session_01CXLi5i8mNftUWyXhFUMz3d)', 'take': True}]
    assert T.taken(mv, 2061, '49969130394').startswith('taken by Builder (session_')
    assert T.taken(mv + [{'id': 2061, 'session': 'Builder (session_01CX)', 'free': True}], 2061, '1') == ''
    other = [{'id': 160, 'session': 'Project Manager (pm-run 5)', 'record': {'kind': 'decision', 'body': T.DELIVER + 'pm-run 5 delivers it now'}}]
    assert T.taken(other, 160, '6').startswith('pm-run 5 has it') and T.taken(other, 160, '5') == ''
    assert T.taken(other + [{'id': 2035, 'session': 'PM', 'record': {'kind': 'result', 'body': 'PM run 5 ended (#2035): mode deliver'}}], 160, '6') == ''


def test_group_summary_matches_each_ticket_and_max_turns_after_a_zip_is_done():
    # #160, #81: "done · promise-check-81.zip (partial: …)" was said "done" for the group
    sts = [T.ticket_result('done', 'promise-check-81.zip (partial: the walk is not in the release gate yet)', i, [160, 81])[0] for i in (160, 81)]
    assert sts == ['partial', 'partial'] and T.group_status(sts) == 'partial' and T.group_status(['done', 'partial']) == 'mixed' and T.group_status(['done', 'done']) == 'done'
    with tempfile.TemporaryDirectory() as tmp:
        p = os.path.join(tmp, 'ex.json')
        msgs = [{'type': 'assistant', 'message': {'content': [{'type': 'tool_use', 'id': 'a', 'input': {'command': 'python3 tools/page-audit/send.py /tmp/b/g160.zip --mirror traverse-3way-sync'}}]}},
                {'type': 'user', 'message': {'content': [{'type': 'tool_result', 'tool_use_id': 'a', 'content': 'Sent: releases/inbox/g160.zip'}]}},
                {'type': 'result', 'subtype': 'error_max_turns', 'result': ''}]
        json.dump(msgs, open(p, 'w'))
        st, line = T.result(p)
        assert st == 'done' and line.startswith('g160.zip'), (st, line)
        msgs[1]['message']['content'][0]['content'] = 'Refused: the zip check blocks a drop'
        json.dump(msgs, open(p, 'w'))
        assert T.result(p)[0] == 'failed', 'a refused send is no evidence'


def test_jason_first_and_queue_retry_kept():
    a = (3, 4, 9, {}, {'id': 9, 'order': 1}); b = (3, 4, 8, {}, {'id': 8, 'order': 40, 'asked_by': 'Jason'})
    assert sorted([a, b], key=T.order_key)[0][2] == 8, 'Jason\'s own request first, before the queue\'s order'
    src = open(os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', 'page-audit', 'queue.py')).read()
    assert 'for n in range(5):' in src and 'Retries when someone else\'s push wins' in src, 'queue.py\'s retry is kept (the CEO\'s guard)'


def test_failed_runs_recorded_on_their_ticket_or_lane():
    assert F.where('PM task call', 'pm-task #43 approve 43-261217032018') == (43, 'the ticket its run names')
    assert F.where('PM run (the deciding PM)', 'PM run (the deciding PM)')[0] == 2035
    assert F.where('Release check (before and after)', 'before-after #650 after')[0] == 2061, 'a release number is not a ticket'
    assert F.where('Site audit', 'Site audit')[0] == 2061
    n = F.note('PM task call', 'pm-task #43 approve', 'failure', '1', 'https://x/1', '2')
    assert 'run 1 (attempt 2) ended failure' in n and 'https://x/1' in n
    wf = open(os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', '..', '.github', 'workflows', 'run-failures.yml')).read()
    names = []
    for f in os.listdir(os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', '..', '.github', 'workflows')):
        # sm-agent-job-split: a workflow only ever called (workflow_call, pm-run-plan.yml and pm-run-deliver.yml) runs inside its
        # caller's run, whose failure run-failures.yml already watches; it has no run of its own to watch
        if f.endswith('.yml') and f != 'run-failures.yml' and not re.search(r'(?m)^on:\s*\n\s+workflow_call:\s*$(?![\s\S]*^\s+(push|schedule|workflow_dispatch|repository_dispatch|pull_request)\b)',
                                                                       open(os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', '..', '.github', 'workflows', f)).read()):
            for ln in open(os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', '..', '.github', 'workflows', f)):
                if ln.startswith('name:'):
                    names.append(ln.split(':', 1)[1].strip()); break
    missing = [n for n in names if '      - ' + n + '\n' not in wf]
    assert not missing, 'every workflow is watched for failures: missing ' + ', '.join(missing)
    # sm-run-failures-list (move 2558): the list is derived from the folder, so it can't drift; an exclusion carries its reason
    assert F.sync(check=True) == 0, 'run-failures.yml differs from .github/workflows: run tools/pm-run/run_failure.py sync'
    assert all(str(w).strip() for w in F.EXCLUDE.values()), 'every exclusion gives its reason'
    try:
        F.watched(exclude={'claude.yml': ''}); assert False, 'an exclusion with no reason is refused'
    except ValueError:
        pass
    assert 'Claude Code' not in F.watched(exclude={'claude.yml': 'its reason'}) and 'Failed runs recorded' not in F.watched()



def test_failed_runs_no_flood_no_loop_3131():
    """Release & QA's No-go on PR #3131: Site test setup failed 10 of 11 runs (7 on PRs), each a new #2061 record; queue-ping re-triggered itself."""
    import datetime as dt
    now = dt.datetime(2027, 1, 1, 12, 0, 0)
    rec = lambda n, name, c, at: {'n': n, 'event': 'record', 'kind': 'result', 'at': at,
                                  'note': F.note(name, name, c, str(n), 'https://x/%d' % n)}
    ms = [rec(1, 'Site test setup', 'failure', '2027-01-01T10:00:00Z'), rec(2, 'Site audit', 'failure', '2027-01-01T01:00:00Z')]
    assert F.due(ms, 'Site test setup', 'failure', now) == ('held', 1, '2027-01-01T10:00:00Z'), 'a repeat inside the cooldown adds no record'
    assert F.due(ms, 'Site test setup', 'timed_out', now)[0] == 'new', 'another failure kind is its own record'
    assert F.due(ms, 'Site audit', 'failure', now)[:2] == ('repeat', 2), 'past the cooldown: one record again'
    assert F.due(ms, 'Site', 'failure', now)[0] == 'new', 'a name is matched whole, never by its prefix'
    assert F.due(ms, 'Release send', 'failure', now)[0] == 'new'
    n = F.note('Site audit', 'Site audit', 'failure', '9', 'https://x/9', '1', 2, 14)
    assert '14 run(s) of it ended failure since move 2' in n and 'https://x/9' in n, 'the repeat carries its count and its latest run'
    assert F.due(ms + [{'n': 3, 'event': 'record', 'at': '2027-01-01T11:00:00Z', 'note': n}], 'Site audit', 'failure', now)[0] == 'held'
    # the loop: queue-ping is watched, so its own failure never dispatches queue-ping
    assert not F.pings('Queue ping') and F.pings('Site test setup')
    # Release & QA, move 2608: runs that name their ticket cool down per ticket; #500's failure never holds #501's
    r500 = dict(rec(4, 'Support task call', 'failure', '2027-01-01T11:30:00Z'), work=500)
    assert F.due([r500], 'Support task call', 'failure', now, ticket=500)[0] == 'held'
    assert F.due([r500], 'Support task call', 'failure', now, ticket=501)[0] == 'new', "another ticket's failure is its own record"
    fb = {'n': 5, 'event': 'record', 'at': '2027-01-01T11:40:00Z', 'work': 2061,
          'note': F.note('PM task call', 'pm-task #502', 'failure', '5', 'https://x/5') + ' (its ticket #502 refused the record)'}
    assert F.due([fb], 'PM task call', 'failure', now, ticket=502)[0] == 'held', 'a fallback record on #2061 still holds its own ticket'
    assert F.due([fb], 'PM task call', 'failure', now, ticket=503)[0] == 'new'
    assert F.where('Support task call', 'support-task #500 t1')[0] == 500 and F.where('Support task call', 'support-task #501 t1')[0] == 501
    wf = open(os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', '..', '.github', 'workflows', 'run-failures.yml')).read()
    assert "github.event.workflow_run.event != 'pull_request'" in wf, "a PR's run is left to the PR's own checks"
    assert 'run_failure.py due "$NAME" "$CONCLUSION" "$t"' in wf and '[ "$st" = held ]' in wf and 'if [ "$ping" = yes ]' in wf, 'the workflow obeys due and ping'
    held = wf.index('[ "$st" = held ]')
    assert held < wf.index('run_record.py record') and held < wf.index('queue-ping.yml/dispatches'), 'held: no record, no ping'
    assert "named=\"$t\"" in wf and 'test(\\"#$named' in wf, "a repeat's count is its own ticket's runs"


def test_send_refuses_a_more_the_site_would_drop_2067():
    sys.path.insert(0, os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', 'page-audit'))
    import send
    assert send.more_refused(None) == '' and send.more_refused('r3: every change kicks the PM') == ''
    assert all(send.more_refused(x) for x in (True, 1, '', '  ', ['r3'])), 'r2d\'s "more": true closed #2061 on its Live'


def test_628_an_already_done_plan_is_never_planned_again():
    """#628 was planned twice and found "already done" both times (runs 49973846330, 49974498050, $0.27 together)."""
    t = {'id': 628, 'title': 'x', 'stage': 'Building', 'history': L(628, 'Project Manager (pm-run 49973846330, plan 000) decided: ' + T.PLAN + 'already done — tools/x.py:12; 5/5 pass')}
    with tempfile.TemporaryDirectory() as tmp:
        rd = os.path.join(tmp, 'run-1'); os.makedirs(rd)
        json.dump({'tickets': [{'id': 628, 'verdict': 'do', 'group': 'g', 'priority': 'P2', 'scope': 'missing', 'done_when': 'missing'}]}, open(os.path.join(rd, 'verdicts.json'), 'w'))
        ps = []; gs, sk = T.do_groups({'tickets': [t]}, tmp, most=0, plans=ps)
        assert ps == [] and gs == [] and list(sk) == ['its plan found it already done: its verify decides, never another plan'], sk
