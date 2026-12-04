import json, os, pathlib, re, sys, tempfile, unittest
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import pm_batch as pb

ROOT = pathlib.Path(__file__).resolve().parents[2]


class Inputs(unittest.TestCase):
    def env(self, **k):
        e = {'JOBS': 'research/batch/a.jsonl', 'TICKET': '286', 'MAX_USD': '10', 'BATCH_IN': ''}
        e.update(k)
        return e

    def test_ok(self):
        i = pb.inputs(self.env())
        self.assertEqual((i['ticket'], i['name'], i['out']), (286, 'a', 'research/ai-results/a'))

    def test_refused(self):
        for k in ({'JOBS': '../x.jsonl'}, {'JOBS': 'a.json'}, {'TICKET': ''}, {'TICKET': 'x'},
                  {'MAX_USD': '0'}, {'MAX_USD': '51'}, {'MAX_USD': 'ten'}, {'BATCH_IN': 'a b'}):
            with self.assertRaises(ValueError):
                pb.inputs(self.env(**k))


class Jobs(unittest.TestCase):
    def test_one_ticket(self):
        d = tempfile.mkdtemp(); p = pathlib.Path(d, 'j.jsonl')
        p.write_text('{"id":"a","ticket":286}\n\n{"id":"b","ticket":"#286"}\n')
        self.assertEqual(pb.check_jobs(p, 286), 2)
        p.write_text('{"id":"a","ticket":287}\n')
        with self.assertRaises(ValueError):
            pb.check_jobs(p, 286)

    def test_month(self):
        d = tempfile.mkdtemp()
        for n, at, usd in (('a', '2026-12-01T00:00Z', 3.5), ('b', '2026-11-30T00:00Z', 9)):
            pathlib.Path(d, pb.RESULTS, n).mkdir(parents=True)
            pathlib.Path(d, pb.RESULTS, n, 'cost.json').write_text(json.dumps({'at': at, 'usd': usd}))
        self.assertEqual(pb.month_spent(d, '2026-12'), 3.5)


class Poll(unittest.TestCase):
    def test_waits(self):
        w = pb.waits()
        self.assertEqual(w[:5], [1, 2, 4, 8, 10]); self.assertEqual(sum(w), 180); self.assertLessEqual(max(w), 10)

    def test_ended_and_timeout(self):
        seq = iter(['in_progress', 'ended'])
        self.assertEqual(pb.poll('b', status=lambda b: next(seq), sleep=lambda s: None), 'ended')
        self.assertEqual(pb.poll('b', status=lambda b: 'in_progress', sleep=lambda s: None, total=5), 'timeout')

    def test_bad_status_looks_again(self):
        seq = iter([SystemExit('500'), 'ended'])
        def st(b):
            x = next(seq)
            if isinstance(x, BaseException): raise x
            return x
        self.assertEqual(pb.poll('b', status=st, sleep=lambda s: None), 'ended')


class Records(unittest.TestCase):
    def test_incident(self):
        m = pb.incident_move('286', 'msgbatch_1', 'timeout', 'u')
        self.assertEqual(m['record']['kind'], 'incident')
        self.assertTrue(re.match(r'^0182: Batch \(msgbatch_1\)', m['record']['body']))

    def test_missing_key_incident_names_founder_step(self):
        run = 'https://github.com/degraffics/traversence/actions/runs/1'
        m = pb.incident_move('286', '', pb.MISSING_KEY, run)
        b = m['record']['body']
        self.assertEqual(m['record']['kind'], 'incident')
        self.assertIn('BATCH_API_KEY missing', b)
        self.assertIn(run, b)
        self.assertIn('https://github.com/degraffics/traversence/settings/secrets/actions/new', b)
        self.assertIn('Founder step', b)

    def test_present_key_failure_has_no_founder_step(self):
        run = 'https://github.com/degraffics/traversence/actions/runs/1'
        m = pb.incident_move('286', 'msgbatch_1', 'the fetch of msgbatch_1 stopped', run)
        b = m['record']['body']
        self.assertNotIn('BATCH_API_KEY missing', b)
        self.assertNotIn('Founder step', b)
        self.assertNotIn('settings/secrets', b)

    def test_commit_retries_then_clears(self):
        d = tempfile.mkdtemp(); os.chdir(d)
        mp = pathlib.Path(d, 'm.json'); pb.append_moves(mp, [{'id': 286, 'record': {'kind': 'result', 'body': 'x'}}])
        calls = {'push': 0}
        def git(*a):
            if a[0] == 'push':
                calls['push'] += 1; return 0 if calls['push'] == 2 else 1
            return 1 if a[:2] == ('diff', '--cached') else 0
        self.assertEqual(pb.commit('', mp, 'm', git=git, sleep=lambda s: None), 0)
        self.assertFalse(mp.exists())
        self.assertEqual(json.loads(pathlib.Path(pb.REL).read_text())['moves'][0]['id'], 286)


class Workflow(unittest.TestCase):
    def test_steps_name_real_commands(self):
        y = (ROOT / '.github/workflows/batch.yml').read_text()
        for c in re.findall(r'pm_batch\.py ([a-z-]+)', y):
            self.assertIn(c, ('check', 'batch-id', 'poll', 'blank', 'incident', 'commit'))
        for s in ('types: [pm-batch]', 'group: pm-batch-${{', 'secrets.BATCH_API_KEY', 'git config user.name "pm-batch"', '--defer-records'):
            self.assertIn(s, y)

    def test_key_check_step_names_the_error(self):
        y = (ROOT / '.github/workflows/batch.yml').read_text()
        self.assertIn('BATCH_API_KEY missing', y)
        key = y.index('name: BATCH_API_KEY is set')
        self.assertLess(y.index('name: Who commits'), key)
        for step in ('name: What was asked', 'name: Submit', 'name: Poll', 'name: Fetch'):
            self.assertLess(key, y.index(step))


class Defer(unittest.TestCase):
    def test_batch_defers(self):
        import batch
        p = pathlib.Path(tempfile.mkdtemp(), 'm.json'); batch.DEFER = str(p)
        try:
            self.assertTrue(batch.write_records([{'id': 286, 'record': {'kind': 'start', 'body': 'x'}}], 'b1', 'unused', 'submit'))
        finally:
            batch.DEFER = None
        self.assertEqual(json.loads(p.read_text())[0]['session'], 'Batch (b1)')


if __name__ == '__main__':
    unittest.main()
