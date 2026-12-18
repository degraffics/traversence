"""#2263 r5t: the moves a release's Live event and its Verify read write to releases/support-moves.json (support_move.send_event), which the site applies
(SupportRun::onWork). Local mode only: nothing is pushed."""
import json, os, sys, tempfile, unittest

sys.path.insert(0, os.path.join(os.path.dirname(__file__), '..', 'page-audit'))
import support_move  # noqa: E402


class Move(unittest.TestCase):
    def test_events(self):
        d = {'moves': [{'n': 7}]}
        a = support_move.add_event(d, 'release_live', 2263, 'live and byte-checked', 'run 1')
        b = support_move.add_event(d, 'verify', 2263, 'Go', 'run 1', go=True)
        c = support_move.add_event(d, 'verify', 2263, 'No-go', 'run 2', go=False)
        self.assertEqual((a, b, c), (8, 9, 10))
        self.assertEqual(d['moves'][1], {'n': 8, 'event': 'release_live', 'work': 2263, 'evidence': 'live and byte-checked', 'session': 'run 1'})
        self.assertIs(d['moves'][2]['go'], True)
        self.assertIs(d['moves'][3]['go'], False)

    def test_refusals(self):
        for args in (('merge', 1, 'x', 's'), ('verify', 1, '', 's'), ('verify', 1, 'x', ' ')):
            with self.assertRaises(SystemExit):
                support_move.add_event({'moves': []}, *args)

    def test_local_file(self):
        old = support_move.FILE
        with tempfile.TemporaryDirectory() as t:
            support_move.FILE = os.path.join(t, 'support-moves.json')
            try:
                self.assertEqual(support_move.send_event('verify', 5, 'Go', 'run', go=True, local=True), 1)
                self.assertEqual(support_move.send_event('release_live', 5, 'live', 'run', local=True), 2)
                self.assertEqual([m['n'] for m in json.load(open(support_move.FILE))['moves']], [1, 2])
            finally:
                support_move.FILE = old


if __name__ == '__main__':
    unittest.main()
