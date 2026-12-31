"""#2090: `queue.py report` without HEALTH_TOKEN reads live-read.yml READ=report's log. sm-liveread-words (move 1228): the repository is
public, so that log has the Report's counts only (report_counts.py), never its text; queue.py reads the counts and says where the text is."""
import importlib.util, os, unittest

HERE = os.path.dirname(os.path.abspath(__file__))
PA = os.path.join(HERE, '..', 'page-audit')


def load(name, file):
    spec = importlib.util.spec_from_file_location(name, os.path.join(PA, file))
    m = importlib.util.module_from_spec(spec); spec.loader.exec_module(m)
    return m


wq = load('wq', 'queue.py')
rc = load('rc', 'report_counts.py')

REPORT = ('Traversence Report · Dec 17, 2026 12:22 UTC\n\nObjectives\n    Measure: open tickets to zero\nDone\n    #2541 Private ticket title\n'
          'In progress\nNeeds attention\n    Founder direction: keep it secret\n    Tier 5 brief: Secret brief\n')


class ReportCounts(unittest.TestCase):
    def test_the_log_lines_are_counts_only(self):
        lines = rc.counts(REPORT)
        self.assertEqual(lines[:2], ['CHECK PASS report read', 'CHECK VALUE report size %d %d' % (len(REPORT.splitlines()), len(REPORT))])
        self.assertIn('CHECK PASS report section-in-progress', lines)
        self.assertIn('CHECK FAIL report section-numbers', lines)
        joined = '\n'.join(lines)
        for w in ('Private', 'Founder', 'Secret', 'Measure', '#2541', 'Traversence Report'):
            self.assertNotIn(w, joined)

    def test_queue_reads_the_counts_and_says_where_the_text_is(self):
        log = '\ufeff2026-12-17T12:22:09.62Z Current runner version\n' + ''.join(
            '2026-12-17T12:22:10.%02dZ %s\n' % (i, l) for i, l in enumerate(rc.counts(REPORT))) + '2026-12-17T12:22:11.00Z Post job cleanup.\n'
        c = wq.counts_from_log(log)
        self.assertTrue(c['read'])
        self.assertEqual((c['lines'], c['chars']), (len(REPORT.splitlines()), len(REPORT)))
        self.assertEqual(c['sections'], {'objectives': True, 'done': True, 'in-progress': True, 'needs-attention': True, 'numbers': False})
        t = wq.report_counts_text(c, 'https://github.com/x/runs/1')
        self.assertIn('numbers MISSING', t)
        self.assertIn('/admin/config/control?tab=report', t)
        self.assertNotIn('Private', t)

    def test_no_counts(self):
        self.assertEqual(wq.counts_from_log('2026-12-17T12:22:10.00Z ::error::/api/report.php answered HTTP 401\n'
                                            '2026-12-17T12:22:10.01Z CHECK FAIL report read\n'), {'read': False})
        self.assertEqual(wq.counts_from_log(''), {})

    def test_the_workflow_never_prints_the_text(self):
        with open(os.path.join(HERE, '..', '..', '.github', 'workflows', 'live-read.yml'), encoding='utf-8') as f:
            yml = f.read()
        step = yml.split('- name: The Report (read only)')[1].split('- name:')[0]
        self.assertIn('report_counts.py live-read/report.txt', step)
        for gone in ('REPORT BEGIN', 'cat live-read/report.txt', 'head -c'):
            self.assertNotIn(gone, step)


if __name__ == '__main__':
    unittest.main()
