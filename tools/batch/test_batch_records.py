#!/usr/bin/env python3
"""batch.py writes its own Work-queue records (Jason, 2026-12-04): submit and fetch each build one 'start' / 'result' move
per distinct ticket, all in ONE commit; a failing commit never loses the batch or the answers (exit non-zero afterwards).
No network: the API client and the commit function are stubbed. Run: python3 tools/batch/test_batch_records.py"""
import json, os, sys, tempfile, pathlib, unittest
from unittest import mock

HERE = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, HERE)
sys.path.insert(0, os.path.join(HERE, '..', 'page-audit'))
_D = tempfile.mkdtemp(); os.makedirs(os.path.join(_D, 'site-audit', 'results'))
json.dump({'requests': [{'id': 12, 'what': 'a', 'stage': 'planning'}, {'id': 40, 'what': 'b', 'stage': 'building'}]},
          open(os.path.join(_D, 'site-audit', 'results', 'build-requests.json'), 'w'))
os.environ['TICKET_DOCS'] = _D
os.environ['BATCH_API_KEY'] = 'test'
import batch as B  # noqa: E402
import queue as Q  # noqa: E402  (tools/page-audit/queue.py)


def results(*rows):
    return "\n".join(json.dumps(r) for r in rows)


def ok(cid, text, model="claude-opus-5-5", i=1000, o=500):
    return {"custom_id": cid, "result": {"type": "succeeded", "message": {"model": model, "stop_reason": "end_turn",
            "usage": {"input_tokens": i, "output_tokens": o}, "content": [{"type": "text", "text": text}]}}}


class Records(unittest.TestCase):
    def setUp(self):
        self.commits = []
        self.fail = False
        self.who = os.environ.pop('QUEUE_AS', None)

        def fake_commit(apply, msg, local):
            if self.fail:
                raise RuntimeError('push rejected')
            d = {'moves': []}
            apply(d)
            self.commits.append((msg, d['moves']))
            return {'n': len(d['moves'])}
        self._c, Q.commit = Q.commit, fake_commit
        self.tmp = tempfile.mkdtemp()
        os.chdir(self.tmp)
        self.jobs = os.path.join(self.tmp, 'jobs.jsonl')
        rows = [{'id': 'j1', 'ticket': 12, 'prompt': 'p'}, {'id': 'j2', 'ticket': 12, 'prompt': 'p', 'model': 'claude-opus-5-5'},
                {'id': 'j3', 'ticket': 40, 'prompt': 'p'}]
        open(self.jobs, 'w').write("\n".join(json.dumps(r) for r in rows) + "\n")

    def tearDown(self):
        Q.commit = self._c
        if self.who:
            os.environ['QUEUE_AS'] = self.who

    def submit(self, *extra):
        def call(m, url, body=None):
            return json.dumps({"id": "msgbatch_1", "processing_status": "in_progress"})
        B.call = call
        return B.main(["submit", self.jobs, "--max-usd", "9", *extra])

    def fetch(self, rows):
        def call(m, url, body=None):
            return json.dumps({"processing_status": "ended", "results_url": "u", "ended_at": "2026-12-04T10:00:00Z"}) if url != "u" else results(*rows)
        B.call = call
        return B.main(["fetch", "msgbatch_1", "--jobs", self.jobs, "--out", os.path.join(self.tmp, "out")])

    def test_submit_one_commit_one_move_per_ticket(self):
        self.submit()
        self.assertEqual(len(self.commits), 1)
        moves = self.commits[0][1]
        self.assertEqual([m['id'] for m in moves], [12, 40])
        self.assertTrue(all(m['record']['kind'] == 'start' and m['session'] == 'Batch (msgbatch_1)' for m in moves))
        b = moves[0]['record']['body']
        for s in ('msgbatch_1', 'j1', 'j2', 'claude-haiku-5-5', 'claude-opus-5-5', '--max-usd 9.00', 'Estimated cost'):
            self.assertIn(s, b)
        self.assertNotIn('j3', b)

    def test_queue_as_names_who(self):
        os.environ['QUEUE_AS'] = 'PM (session_x)'
        try:
            self.submit()
        finally:
            del os.environ['QUEUE_AS']
        self.assertEqual(self.commits[0][1][0]['session'], 'PM (session_x)')

    def test_fetch_one_commit_one_result_per_ticket(self):
        self.submit()
        self.commits.clear()
        self.fetch([ok('j1', 'A' * 900), ok('j2', ''), ok('j3', 'three')])
        self.assertEqual(len(self.commits), 1)
        m12, m40 = self.commits[0][1]
        self.assertEqual((m12['id'], m40['id']), (12, 40))
        self.assertEqual(m12['record']['kind'], 'result')
        b = m12['record']['body']
        self.assertIn('ended 2026-12-04T10:00:00Z', b)
        self.assertIn('BLANK: 1 (j2)', b)
        self.assertIn('j1.md', b)
        self.assertIn('A' * 600, b)
        self.assertNotIn('A' * 601, b)
        self.assertIn('three', m40['record']['body'])
        self.assertIn('$', b)

    def test_commit_failure_still_saves_answers_and_exits_nonzero(self):
        self.submit()
        self.commits.clear()
        self.fail = True
        with self.assertRaises(SystemExit) as e:
            self.fetch([ok('j1', 'kept'), ok('j3', 'also')])
        self.assertEqual(e.exception.code, 1)
        out = pathlib.Path(self.tmp, 'out')
        self.assertEqual((out / 'j1.md').read_text(), 'kept')
        self.assertTrue((out / 'cost.json').exists())
        moves = json.loads(next(out.glob('queue-moves-fetch-*.json')).read_text())   # the hand-run file is there
        self.assertEqual([m['id'] for m in moves], [12, 40])

    def test_submit_commit_failure_keeps_the_batch(self):
        self.fail = True
        keep = tempfile.mkdtemp()
        with mock.patch('tempfile.mkdtemp', return_value=keep):
            with self.assertRaises(SystemExit) as e:
                self.submit()
        self.assertEqual(e.exception.code, 1)
        self.assertTrue(pathlib.Path(self.tmp, 'jobs.map.json').exists())   # the batch id is saved: nothing lost
        self.assertTrue(pathlib.Path(keep, 'queue-moves-submit-msgbatch_1.json').exists())   # kept for the hand-run fallback

    def test_successful_submit_leaves_no_queue_moves_file(self):
        self.submit()
        self.assertEqual(list(pathlib.Path(self.tmp).glob('queue-moves-submit-*')), [])

    def test_no_record_writes_nothing(self):
        self.submit('--no-record')
        self.assertEqual(self.commits, [])


if __name__ == '__main__':
    unittest.main()
