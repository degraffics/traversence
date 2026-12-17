"""#2090: `queue.py report` reads the Report's text from live-read.yml's log (between its markers, each line's timestamp taken off)."""
import importlib.util, os, unittest

spec = importlib.util.spec_from_file_location('wq', os.path.join(os.path.dirname(__file__), '..', 'page-audit', 'queue.py'))
wq = importlib.util.module_from_spec(spec); spec.loader.exec_module(wq)


class ReportLog(unittest.TestCase):
    def test_between_markers(self):
        log = ('\ufeff2026-12-17T12:22:09.62Z Current runner version\n'
               '2026-12-17T12:22:10.00Z === REPORT BEGIN ===\n'
               '2026-12-17T12:22:10.01Z Traversence Report · Dec 17, 2026 12:22 UTC\n'
               '2026-12-17T12:22:10.02Z \n'
               '2026-12-17T12:22:10.03Z Objectives\n'
               '2026-12-17T12:22:10.04Z     Measure: open tickets to zero\n'
               '2026-12-17T12:22:10.05Z === REPORT END ===\n'
               '2026-12-17T12:22:11.00Z Post job cleanup.\n')
        self.assertEqual(wq.report_from_log(log), 'Traversence Report · Dec 17, 2026 12:22 UTC\n\nObjectives\n    Measure: open tickets to zero\n')

    def test_no_report(self):
        self.assertEqual(wq.report_from_log('2026-12-17T12:22:10.00Z ::error::/api/report.php answered HTTP 401\n'), '')
        self.assertEqual(wq.report_from_log('x\n=== REPORT BEGIN ===\nhalf a report'), '')


if __name__ == '__main__':
    unittest.main()
