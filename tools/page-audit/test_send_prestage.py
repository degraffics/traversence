#!/usr/bin/env python3
"""#1126 r5: PRE-STAGE at send (decisions/0183 §2) refuses what the site's checks on staging would find only after the zip is taken.

Lesson (release #578, 2026-12-12 13:10 UTC): flow-r4's migration altered ai_jobs on the main database, where it doesn't live (DataMove::GROUPS
moves it to the pipeline's database; Database::t finds it), so the release withdrew itself on staging. send.py now refuses a migration that
names a moved table, before anything is claimed or sent. Fails on the old send.py (no such check), passes on the new.
Run: python3 tools/page-audit/test_send_prestage.py
"""
import json, os, sys, tempfile, unittest, zipfile

HERE = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, HERE)

DATAMOVE = """<?php
final class DataMove
{
    public const GROUPS = [
        1 => ['Workflows', ['wf_items', 'job_runs'], true],
        4 => ['The data pipeline', ['crawl_jobs', 'ai_jobs' /* moved */, 'identity_facts'], true],
    ];

    public const STAY_MAIN = ['identity_facts'];
}
"""


def guard(sql):
    """send.guard on a zip holding this migration, in-process (nothing claimed, recorded or sent): what it refused, or ''."""
    import argparse, send
    t = tempfile.mkdtemp()
    os.makedirs(os.path.join(t, 'mirror', 'sync-app', 'admin'))
    open(os.path.join(t, 'mirror', 'sync-app', 'admin', 'DataMove.php'), 'w').write(DATAMOVE)
    z = os.path.join(t, 'prestage-test-never-sent.zip')
    plan = {'title': 't', 'why': 'w', 'ticket': 1126, 'proposals': [], 'switch': '', 'changes': [{'what': 'x'}]}
    with zipfile.ZipFile(z, 'w') as f:
        f.writestr('release.json', json.dumps(plan))
        f.writestr('app/migrations/2026-12-12_x.sql', sql)
    try:
        with zipfile.ZipFile(z) as f:
            send.guard(argparse.Namespace(mirror=os.path.join(t, 'mirror')), os.path.basename(z), plan, f)
    except SystemExit as e:
        return str(e.code)
    return ''


class PreStage(unittest.TestCase):
    def test_moved_table_refused(self):
        out = guard('ALTER TABLE ai_jobs ADD COLUMN tokens_cached INT NOT NULL DEFAULT 0;')
        self.assertIn('Refused at PRE-STAGE', out)
        self.assertIn('ai_jobs', out)

    def test_main_table_and_stay_main_pass_this_check(self):
        import send
        moved = send.moved_tables(os.path.dirname(os.path.dirname(os.path.dirname(self._mirror()))))
        self.assertIn('ai_jobs', moved)
        self.assertNotIn('identity_facts', moved)   # STAY_MAIN comes home
        self.assertEqual(send.migration_db_problem('ALTER TABLE control_gauge_tasks ADD COLUMN x INT', moved), '')
        self.assertEqual(send.migration_db_problem('CREATE TABLE IF NOT EXISTS identity_facts (id INT)', moved), '')
        self.assertNotEqual(send.migration_db_problem('INSERT IGNORE INTO `job_runs` (job) VALUES (1)', moved), '')

    def _mirror(self):
        t = tempfile.mkdtemp()
        d = os.path.join(t, 'sync-app', 'admin'); os.makedirs(d)
        open(os.path.join(d, 'DataMove.php'), 'w').write(DATAMOVE)
        return os.path.join(d, 'DataMove.php')


if __name__ == '__main__':
    unittest.main()
