"""Support move 494 (sm-runs-to-support; decisions/0184): pm-run, pm-task and run-failures write their run records as support moves
(tools/page-audit/run_record.py), never to the Work queue (queue.py record / batch, releases/queue-moves.json)."""
import json, os, re, shutil, subprocess, sys, tempfile, unittest

ROOT = os.path.abspath(os.path.join(os.path.dirname(__file__), '..', '..'))
sys.path.insert(0, os.path.join(ROOT, 'tools', 'page-audit'))
import run_record   # noqa: E402

WF = {w: os.path.join(ROOT, '.github', 'workflows', w + '.yml') for w in ('pm-run', 'pm-task', 'run-failures')}


def pm_run_text():
    """pm-run.yml with the groups it calls (sm-agent-job-split: its plan and deliver jobs are pm-run-plan.yml and pm-run-deliver.yml)"""
    return ''.join(open(f).read() for f in (WF['pm-run'], os.path.join(ROOT, '.github', 'workflows', 'pm-run-plan.yml'),
                                            os.path.join(ROOT, '.github', 'workflows', 'pm-run-deliver.yml')))
# each workflow's own record: (Work id, kind, who it acts as, as its env sets it)
CASES = {'pm-run': ('2035', 'result', 'Project Manager (pm-run 51)'),
         'pm-task': ('43', 'outcome', 'Verifier (session_x)'),
         'run-failures': ('2061', 'result', 'system · failed runs (#2061)')}


def code_lines(path):
    return [ln for ln in open(path) if not ln.lstrip().startswith('#')]


class Workflows(unittest.TestCase):
    def test_no_writer_left_on_the_work_queue(self):
        for w, p in WF.items():
            text = ''.join(code_lines(p))
            self.assertNotRegex(text, r'queue\.py (record|batch) ', w + ' still writes a run record to the Work queue')
            self.assertIn('tools/page-audit/run_record.py record ', text, w + ' writes its run records as support moves')

    def test_record_acts_and_briefs_go_to_support(self):
        t = open(os.path.join(ROOT, 'tools', 'pm-run', 'triage.py')).read()
        self.assertNotIn("'page-audit', 'queue.py')", t[t.index("if a.cmd == 'record-acts'"):][:600])
        self.assertNotIn('python3 tools/page-audit/queue.py record ', t, "the agents' briefs name the support writer")
        self.assertIn('Bash(python3 tools/page-audit/run_record.py:*)', pm_run_text())

    def test_run_failures_dedupe_reads_both(self):
        self.assertIn('releases/support-moves.json releases/queue-moves.json', open(WF['run-failures']).read())


class Writes(unittest.TestCase):
    def setUp(self):
        self.tmp = tempfile.mkdtemp()
        shutil.copytree(os.path.join(ROOT, 'tools', 'page-audit'), os.path.join(self.tmp, 'tools', 'page-audit'),
                        ignore=shutil.ignore_patterns('node_modules', '__pycache__'))
        os.makedirs(os.path.join(self.tmp, 'releases'))
        self.sup, self.q = (os.path.join(self.tmp, 'releases', f) for f in ('support-moves.json', 'queue-moves.json'))
        json.dump({'moves': [{'n': 7, 'event': 'new', 'key': 'sm-work-43', 'subject': 's', 'request': 'r', 'work': 43}]}, open(self.sup, 'w'))
        json.dump({'moves': [{'n': 1, 'id': 2035}]}, open(self.q, 'w'))
        self.qbefore = open(self.q).read()

    def tearDown(self):
        shutil.rmtree(self.tmp)

    def run_one(self, w):
        work, kind, as_ = CASES[w]
        env = dict(os.environ, QUEUE_AS=as_, GITHUB_WORKFLOW=w)
        r = subprocess.run([sys.executable, os.path.join(self.tmp, 'tools', 'page-audit', 'run_record.py'), 'record', work, kind,
                            '--note', '%s run 51 (attempt 1) ended failure' % w, '--local'], capture_output=True, text=True, env=env, cwd=self.tmp)
        self.assertEqual(r.returncode, 0, r.stderr)
        self.assertRegex(r.stdout, r'^Move \d+ ', 'callers read the move number as before')
        return [m for m in json.load(open(self.sup))['moves'] if m.get('event') == 'record']

    def test_each_writes_a_support_move_and_nothing_to_the_work_queue(self):
        for w in CASES:
            recs = self.run_one(w)
            work, kind, as_ = CASES[w]
            m = recs[-1]
            self.assertEqual(m['work'], int(work))
            self.assertIn('%s run 51' % w, m['note'])
            self.assertEqual(m['role'], as_.split(' (')[0])
            self.assertEqual(m['session'], as_.split(' (', 1)[1][:-1])
            self.assertIn(m['kind'], ('result',), 'outcome and incident are results on the support thread')
            self.assertEqual(open(self.q).read(), self.qbefore, w + ' wrote to the Work queue')
        d = json.load(open(self.sup))['moves']
        self.assertEqual([m['key'] for m in d if m.get('event') == 'record' and m['work'] == 43], ['sm-work-43'], 'a linked ticket is reused')
        self.assertEqual(len([m for m in d if m.get('event') == 'new' and m.get('work') == 2035]), 1, 'a Work ticket without one gets one, once')
        self.assertTrue(json.load(open(self.sup))['moves'][-1]['note'].startswith('run-failures'))
        self.assertTrue([m for m in d if m.get('work') == 43 and m.get('event') == 'record'][0]['note'].startswith('Outcome: '))

    def test_batch_records_go_to_support(self):
        d = {'moves': []}
        ns, rest = run_record.batch_moves(d, [{'id': 2035, 'record': {'kind': 'result', 'body': 'batch b1 submitted', 'role': 'Batch'}, 'session': 'batch-1'},
                                              {'id': 2035, 'stage': 'building'}])
        self.assertEqual(len(ns), 1); self.assertEqual(rest, [{'id': 2035, 'stage': 'building'}])
        self.assertEqual([m['note'] for m in d['moves'] if m['event'] == 'record'], ['batch b1 submitted'])
        d = {'moves': []}
        ns, rest = run_record.batch_moves(d, [{'id': 2035, 'record': {'kind': 'result', 'body': 'fetched'}, 'spend': {'channel': 'batch', 'usd': 0.42}, 'session': 'b'}])
        self.assertEqual([m.get('cost_usd') for m in d['moves'] if m['event'] == 'record'], [0.42], 'the cost stays on the record')
        self.assertEqual(rest, [{'id': 2035, 'spend': {'channel': 'batch', 'usd': 0.42}, 'session': 'b'}], 'the spend stays on the money line')

    def test_refusals(self):
        with self.assertRaises(SystemExit):
            run_record.add_run_record({'moves': []}, 2035, 'bogus', 'x')
        with self.assertRaises(SystemExit):
            run_record.add_run_record({'moves': []}, 2035, 'result', '   ', as_='PM (r)')


sys.path.insert(0, os.path.join(ROOT, 'tools', 'pm-run'))
sys.path.insert(0, os.path.join(ROOT, 'tools', 'pm-task'))
import triage   # noqa: E402
import land     # noqa: E402


class Readers(unittest.TestCase):
    """Release & QA's No-go (move 1210): the runs' guards read support moves first, and the Work queue's history (R3)."""
    def setUp(self):
        self.tmp = tempfile.mkdtemp()
        os.makedirs(os.path.join(self.tmp, 'releases'))
        self.sup, self.q = (os.path.join(self.tmp, 'releases', f) for f in ('support-moves.json', 'queue-moves.json'))
        self.sd = {'moves': [{'n': 7, 'event': 'new', 'key': 'sm-work-43', 'subject': 's', 'request': 'r', 'work': 43}]}
        json.dump({'moves': [{'n': 1, 'id': 9, 'take': True, 'session': 'Builder (session_old)'}]}, open(self.q, 'w'))
        self.save()

    def tearDown(self):
        shutil.rmtree(self.tmp)

    def save(self):
        json.dump(self.sd, open(self.sup, 'w'))

    def rec(self, kind, note, key='sm-work-43', session='session_abc', role='Builder'):
        import support_move
        support_move.add_record(self.sd, kind, note, role, session, key=key, context=40)   # support move 1158: a builder passes its context
        self.save()

    def run_rec(self, work, kind, note, as_):
        run_record.add_run_record(self.sd, work, kind, note, as_=as_, context=40)   # support move 1158: a builder passes its context
        self.save()

    def test_a_session_take_on_the_support_queue_reads_as_taken(self):
        self.assertEqual(triage.taken(triage.load_moves(self.q), 43), '')
        self.rec('start', 'build: planning')
        self.assertEqual(triage.taken(triage.load_moves(self.q), 43), 'taken by session_abc')
        self.rec('end', 'handed off')
        self.assertEqual(triage.taken(triage.load_moves(self.q), 43), '', 'its end frees it')

    def test_a_take_by_its_support_ticket_number_counts_too(self):
        self.sd['moves'].append({'n': 8, 'event': 'result', 'ticket': 31, 'key': 'sm-work-43'})   # the site's number carried with the key
        import support_move
        support_move.add_record(self.sd, 'start', 'build', 'Builder', 'session_n', ticket=31, context=40); self.save()
        self.assertEqual(triage.taken(triage.load_moves(self.q), 43), 'taken by session_n')

    def test_another_runs_plan_record_holds_the_ticket_until_it_ends(self):
        self.run_rec(77, 'decision', triage.PLAN + 'planned — x', 'Project Manager (pm-run 51)')
        self.assertEqual(triage.taken(triage.load_moves(self.q), 77, '52'), 'pm-run 51 has it (Project Manager (pm-run 51)), not ended')
        self.assertEqual(triage.taken(triage.load_moves(self.q), 77, '51'), '', 'its own run is not held off')
        self.run_rec(2035, 'result', 'PM run 51 ended (#2035): mode plan', 'Project Manager (pm-run 51)')
        self.assertEqual(triage.taken(triage.load_moves(self.q), 77, '52'), '')

    def test_plan_take_drops_a_ticket_taken_on_the_support_queue(self):
        self.rec('start', 'build')
        g, left, _ = triage.plan_take({'group': 'g', 'tickets': [{'id': 43}, {'id': 44}]}, triage.load_moves(self.q), '52')
        self.assertEqual([t['id'] for t in g['tickets']], [44])
        self.assertEqual(left, [(43, 'taken by session_abc')])

    def test_the_work_queue_history_still_counts(self):
        self.assertEqual(triage.taken(triage.load_moves(self.q), 9), 'taken by Builder (session_old)')
        self.assertEqual(triage.taken(triage.load_moves(self.q, os.path.join(self.tmp, 'none.json')), 9), 'taken by Builder (session_old)')

    def test_the_cli_reads_the_support_moves_beside_and_named(self):
        self.rec('start', 'build')
        tri = os.path.join(ROOT, 'tools', 'pm-run', 'triage.py')
        r = subprocess.run([sys.executable, tri, 'taken', '43', '--run', '52', '--moves', self.q], capture_output=True, text=True)
        self.assertEqual((r.returncode, r.stdout.strip()), (1, 'taken by session_abc'), r.stderr)
        cp = os.path.join(self.tmp, 'moves-now.json'); shutil.copy(self.q, cp)
        r = subprocess.run([sys.executable, tri, 'taken', '43', '--run', '52', '--moves', cp, '--support-moves', self.sup], capture_output=True, text=True)
        self.assertEqual(r.returncode, 1, r.stderr)

    def test_asked_in_reads_the_builders_question_on_support(self):
        self.run_rec(43, 'question', 'a key is missing', 'Builder (pm-run 51, group 0)')
        self.assertEqual(triage.asked_in(triage.load_moves(self.q), 'Builder (pm-run 51, group 0)', 43), 'a key is missing')

    def test_land_finds_the_calls_release_record_on_support(self):
        self.run_rec(43, 'release', 'trv-2035-43.zip', 'Builder (pm-task 9)')
        mv = {'moves': run_record.merged_moves(json.load(open(self.q)), self.sd)}
        self.assertEqual(land.call_zip(mv, 'Builder (pm-task 9)'), 'trv-2035-43.zip')
        self.assertEqual(land.call_zip(mv, 'Builder (pm-task 8)'), '')

    def test_the_workflow_and_batch_point_at_both(self):
        t = pm_run_text()
        self.assertEqual(t.count('--support-moves releases/support-moves.json'), 3, 'taken, do-groups and plan-take read main\'s support moves')
        self.assertIn('--moves moves-now.json --support-moves support-now.json', t)
        self.assertIn('git show origin/main:releases/support-moves.json > support-now.json', t)
        self.assertIn("'/main:releases/' + f", open(os.path.join(ROOT, 'tools', 'pm-task', 'land.py')).read())
        b = open(os.path.join(ROOT, 'tools', 'batch', 'batch.py')).read()
        self.assertIn('python3 tools/page-audit/run_record.py batch {moves_file}', b)
        self.assertNotIn('python3 tools/page-audit/queue.py batch {moves_file}', b)


if __name__ == '__main__':
    unittest.main()
