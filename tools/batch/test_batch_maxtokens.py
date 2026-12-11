#!/usr/bin/env python3
"""#264: batch.py refuses (or warns) when a job's expected output exceeds its max_tokens, before anything is sent.
Run: python3 tools/batch/test_batch_maxtokens.py
"""
import json, os, subprocess, sys, tempfile, unittest

HERE = os.path.dirname(os.path.abspath(__file__))
ENV = {k: v for k, v in os.environ.items() if k not in ('BATCH_API_KEY', 'TRV_ANTHROPIC_API_KEY', 'ANTHROPIC_API_KEY')}
_D = tempfile.mkdtemp(); os.makedirs(os.path.join(_D, 'site-audit', 'results'))
json.dump({'requests': [{'id': 12, 'what': 'a', 'stage': 'planning'}]}, open(os.path.join(_D, 'site-audit', 'results', 'build-requests.json'), 'w'))
ENV['TICKET_DOCS'] = _D


def submit(jobs):
    f = os.path.join(tempfile.mkdtemp(), 'jobs.jsonl')
    open(f, 'w').write('\n'.join(json.dumps(j) for j in jobs) + '\n')
    r = subprocess.run([sys.executable, os.path.join(HERE, 'batch.py'), 'submit', f, '--max-usd', '1'], capture_output=True, text=True, env=ENV)
    return r.returncode, r.stdout + r.stderr


class MaxTokens(unittest.TestCase):
    def test_expected_over_max_is_refused(self):
        code, said = submit([{'id': 'a', 'prompt': 'hi', 'ticket': 12, 'max_tokens': 500, 'expect_tokens': 900}])
        self.assertNotEqual(code, 0)
        self.assertIn('Refused (nothing was sent): line 1 (a) expects ~900', said)
        self.assertNotIn('requests, at most', said)

    def test_allow_cut_only_warns(self):
        code, said = submit([{'id': 'a', 'prompt': 'hi', 'ticket': 12, 'max_tokens': 500, 'expect_tokens': 900, 'allow_cut': True}])
        self.assertIn('WARNING', said)
        self.assertIn('1 requests, at most', said)
        self.assertIn('1 warning(s)', said)
        self.assertNotIn('Refused', said)

    def test_expected_within_max_passes_silently(self):
        code, said = submit([{'id': 'a', 'prompt': 'hi', 'ticket': 12, 'max_tokens': 900, 'expect_tokens': 900}])
        self.assertNotIn('WARNING', said)
        self.assertNotIn('Refused', said)
        self.assertIn('0 warning(s)', said)

    def test_many_parts_short_limit_warns_never_refuses(self):
        prompt = '\n'.join(f'{i}. part {i}' for i in range(1, 12))
        code, said = submit([{'id': 'a', 'prompt': prompt, 'ticket': 12, 'max_tokens': 1000}])
        self.assertIn('WARNING', said)
        self.assertNotIn('Refused', said)
        self.assertIn('1 warning(s)', said)


if __name__ == '__main__':
    unittest.main()
