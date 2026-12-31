"""Support move 494 (sm-runs-to-support; decisions/0184): pm-run, pm-task and run-failures write their run records as support moves
(tools/page-audit/run_record.py), never to the Work queue (queue.py record / batch, releases/queue-moves.json)."""
import json, os, re, shutil, subprocess, sys, tempfile, unittest

ROOT = os.path.abspath(os.path.join(os.path.dirname(__file__), '..', '..'))
sys.path.insert(0, os.path.join(ROOT, 'tools', 'page-audit'))
import run_record   # noqa: E402

WF = {w: os.path.join(ROOT, '.github', 'workflows', w + '.yml') for w in ('pm-run', 'pm-task', 'run-failures')}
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
        self.assertIn('Bash(python3 tools/page-audit/run_record.py:*)', open(WF['pm-run']).read())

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


if __name__ == '__main__':
    unittest.main()
