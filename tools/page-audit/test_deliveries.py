#!/usr/bin/env python3
"""Tests for deliveries.py verify: app/migrations/ files are live only per the release record, never from the mirror;
and the README keeps the rows of records a sparse checkout doesn't have (#1366).

    python3 tools/page-audit/test_deliveries.py
"""
import hashlib, importlib.util, json, os, shutil, tempfile, types, unittest

HERE = os.path.dirname(os.path.abspath(__file__))
spec = importlib.util.spec_from_file_location('deliveries', os.path.join(HERE, 'deliveries.py'))
deliveries = importlib.util.module_from_spec(spec)
spec.loader.exec_module(deliveries)

MIG = 'app/migrations/2024_01_add_col.php'
PHP = 'app/src/Page.php'
NOTE = "can't be checked from the mirror; live per the release record"

class VerifyMigrations(unittest.TestCase):
    def setUp(self):
        self.tmp = tempfile.mkdtemp()
        self.dir = os.path.join(self.tmp, 'deliveries')
        self.mirror = os.path.join(self.tmp, 'mirror')
        os.makedirs(os.path.join(self.dir, 'releases'))
        os.makedirs(self.mirror)
        self._dir = deliveries.DIR
        deliveries.DIR = self.dir

    def tearDown(self):
        deliveries.DIR = self._dir
        shutil.rmtree(self.tmp)

    def deliver(self, name, files, note='', recorded='2024-01-01 00:00 UTC'):
        d = {'zip': name + '.zip', 'built_on': 'abc init', 'recorded': recorded, 'note': note,
             'status': 'pending', 'live_in': '',
             'files': {f: {'sha256': hashlib.sha256(b).hexdigest(), 'live': False} for f, b in files.items()}}
        json.dump(d, open(os.path.join(self.dir, name + '.json'), 'w'))

    def mirror_file(self, f, body):
        top, _, rest = f.partition('/')
        p = os.path.join(self.mirror, deliveries.MAP[top], rest)
        os.makedirs(os.path.dirname(p), exist_ok=True)
        open(p, 'wb').write(body)

    def release(self, rid, zipname, state):
        json.dump({'id': rid, 'zip': zipname, 'state': state},
                  open(os.path.join(self.dir, 'releases', '%s-r.json' % rid), 'w'))

    def verify(self):
        deliveries.verify(types.SimpleNamespace(mirror=self.mirror, keep_claims=True))

    def load(self, name):
        return json.load(open(os.path.join(self.dir, name + '.json')))

    def test_migration_only_without_record_stays_pending(self):
        self.deliver('b1', {MIG: b'<?php // m'})
        self.verify()
        d = self.load('b1')
        self.assertEqual(d['status'], 'pending')
        self.assertFalse(d['files'][MIG]['live'])
        self.assertEqual(d['files'][MIG]['check'], NOTE)
        self.assertEqual(d['live_in'], '')

    def test_migration_never_live_from_mirror(self):
        self.deliver('b2', {MIG: b'<?php // m'})
        self.mirror_file(MIG, b'<?php // m')   # byte-identical in the mirror: must still not count
        self.verify()
        d = self.load('b2')
        self.assertEqual(d['status'], 'pending')
        self.assertFalse(d['files'][MIG]['live'])

    def test_release_record_not_live_is_pending(self):
        self.deliver('b3', {MIG: b'<?php // m'})
        self.release(7, 'b3.zip', 'pending')
        self.release(8, 'other.zip', 'live')
        self.verify()
        self.assertEqual(self.load('b3')['status'], 'pending')

    def test_migration_only_live_per_release_record(self):
        self.deliver('b4', {MIG: b'<?php // m'})
        self.release(12, 'b4.zip', 'live')
        self.verify()
        d = self.load('b4')
        self.assertEqual(d['status'], 'live')
        self.assertTrue(d['files'][MIG]['live'])
        self.assertEqual(d['files'][MIG]['check'], NOTE)
        self.assertIn('Release #12', d['live_in'])

    def test_mixed_partial_until_release_record_live(self):
        self.deliver('b5', {PHP: b'<?php echo 1;', MIG: b'<?php // m'})
        self.mirror_file(PHP, b'<?php echo 1;')
        self.verify()
        d = self.load('b5')
        self.assertEqual(d['status'], 'partial')
        self.assertTrue(d['files'][PHP]['live'])
        self.assertFalse(d['files'][MIG]['live'])
        self.assertNotIn('check', d['files'][PHP])

        self.release(13, 'b5.zip', 'live')
        self.verify()
        d = self.load('b5')
        self.assertEqual(d['status'], 'live')
        self.assertTrue(d['files'][MIG]['live'])

    def test_readme_shows_note_for_pending_migration(self):
        self.deliver('b6', {MIG: b'<?php // m'})
        self.verify()
        readme = open(os.path.join(self.dir, 'README.md')).read()
        self.assertIn('`%s` (%s)' % (MIG, NOTE), readme)

    def test_non_migration_mismatch_still_pending(self):
        self.deliver('b7', {PHP: b'<?php echo 1;'})
        self.mirror_file(PHP, b'<?php echo 2;')
        self.verify()
        d = self.load('b7')
        self.assertEqual(d['status'], 'pending')
        self.assertFalse(d['files'][PHP]['live'])

class VerifyReplaced(VerifyMigrations):
    """Move 667: a record whose work a newer record carries becomes "replaced", so zipcheck never sees it in flight."""
    FAQ = 'app/ui/faq.md'

    def test_replaces_note_marks_older_replaced(self):
        self.deliver('nf', {PHP: b'old', self.FAQ: b'q1'}, recorded='2024-01-01 10:00 UTC')
        self.deliver('nf-2', {PHP: b'new', self.FAQ: b'q2'}, note='resend (replaces nf.zip, #405)', recorded='2024-01-01 11:00 UTC')
        self.mirror_file(PHP, b'new'); self.mirror_file(self.FAQ, b'q2')
        self.verify()
        self.assertEqual(self.load('nf-2')['status'], 'live')
        d = self.load('nf')
        self.assertEqual(d['status'], 'replaced')
        self.assertTrue(d['replaced_by'].startswith('nf-2.zip'))

    def test_replaces_release_number_and_chain_to_final(self):
        self.deliver('fix', {PHP: b'a', self.FAQ: b'q'}, recorded='2024-01-01 01:00 UTC')
        self.deliver('fix-2', {PHP: b'b', self.FAQ: b'q'}, note='sent again (replaces #353): same code', recorded='2024-01-01 02:00 UTC')
        self.deliver('fix-3', {PHP: b'c'}, note='third send (replaces #355): only what is not live', recorded='2024-01-01 03:00 UTC')
        self.release(353, 'fix.zip', 'withdrawn'); self.release(355, 'fix-2.zip', 'withdrawn')
        self.mirror_file(PHP, b'c')
        self.verify()
        self.assertEqual(self.load('fix-3')['status'], 'live')
        for n in ('fix', 'fix-2'):
            d = self.load(n)
            self.assertEqual(d['status'], 'replaced', n)
            self.assertTrue(d['replaced_by'].startswith('fix-3.zip'), d['replaced_by'])

    def test_rebuilt_name_live_replaces_older(self):
        self.deliver('cnt', {PHP: b'a'}, recorded='2024-01-01 01:00 UTC')
        self.deliver('cnt-2', {PHP: b'b'}, recorded='2024-01-01 02:00 UTC')
        self.mirror_file(PHP, b'b')
        self.verify()
        self.assertEqual(self.load('cnt')['status'], 'replaced')

    def test_no_successor_is_not_replaced(self):
        # releases-parallel: another record only mentions it ("pending zips allowed"), none replaces it;
        # it closes as withdrawn per its release record (move 668), never as replaced
        self.deliver('rp', {PHP: b'a', self.FAQ: b'q'}, recorded='2024-01-01 01:00 UTC')
        self.deliver('other', {self.FAQ: b'q2'}, note='built on x. Pending zips allowed: rp (#372)', recorded='2024-01-01 02:00 UTC')
        self.release(372, 'rp.zip', 'withdrawn')
        self.mirror_file(self.FAQ, b'q2')
        self.verify()
        d = self.load('rp')
        self.assertEqual(d['status'], 'withdrawn')
        self.assertNotIn('replaced_by', d)

    def test_rebuilt_name_not_live_replaces_nothing(self):
        self.deliver('x', {PHP: b'a'}, recorded='2024-01-01 01:00 UTC')
        self.deliver('x-2', {PHP: b'b'}, recorded='2024-01-01 02:00 UTC')
        self.verify()
        self.assertEqual(self.load('x')['status'], 'pending')

    def test_note_without_shared_file_replaces_nothing(self):
        self.deliver('u', {MIG: b'm'}, recorded='2024-01-01 01:00 UTC')
        self.deliver('v', {PHP: b'b'}, note='replaces u.zip', recorded='2024-01-01 02:00 UTC')
        self.verify()
        self.assertEqual(self.load('u')['status'], 'pending')

class VerifyWithdrawn(VerifyMigrations):
    """Move 668 (fix to 0161 §6, per 0179 DB2): a delivery whose release was withdrawn, and never sent live again,
    closes as "withdrawn", naming the release, so zipcheck never sees it in flight."""

    def test_withdrawn_release_closes_record(self):
        self.deliver('rp', {PHP: b'a'})
        self.release(372, 'rp.zip', 'withdrawn')
        self.verify()
        d = self.load('rp')
        self.assertEqual(d['status'], 'withdrawn')
        self.assertIn('Release #372', d['withdrawn_as'])
        self.assertIn('withdrawn as Release #372', open(os.path.join(self.dir, 'README.md')).read())

    def test_no_release_record_stays_pending(self):
        self.deliver('rp', {PHP: b'a'})
        self.release(5, 'other.zip', 'withdrawn')
        self.verify()
        self.assertEqual(self.load('rp')['status'], 'pending')

    def test_release_not_finished_stays_pending(self):
        self.deliver('rp', {PHP: b'a'})
        self.release(9, 'rp.zip', 'staging')
        self.verify()
        self.assertEqual(self.load('rp')['status'], 'pending')

    def test_later_live_record_wins(self):
        self.deliver('rp', {PHP: b'a'})
        self.release(10, 'rp.zip', 'withdrawn'); self.release(11, 'rp.zip', 'live')
        self.verify()
        d = self.load('rp')
        self.assertEqual(d['status'], 'live')
        self.assertNotIn('withdrawn_as', d)

    def test_withdrawn_after_live_still_live_from_mirror(self):
        self.deliver('rp', {PHP: b'a'})
        self.release(11, 'rp.zip', 'live'); self.release(12, 'rp.zip', 'withdrawn')
        self.mirror_file(PHP, b'a')
        self.verify()
        self.assertEqual(self.load('rp')['status'], 'live')

    def test_files_on_mirror_win_over_withdrawn(self):
        self.deliver('rp', {PHP: b'a'})
        self.release(13, 'rp.zip', 'withdrawn')
        self.mirror_file(PHP, b'a')
        self.verify()
        self.assertEqual(self.load('rp')['status'], 'live')

    def test_withdrawn_reopens_when_sent_live(self):
        self.deliver('rp', {PHP: b'a'})
        self.release(14, 'rp.zip', 'withdrawn')
        self.verify()
        self.assertEqual(self.load('rp')['status'], 'withdrawn')
        self.release(15, 'rp.zip', 'live')
        self.verify()
        d = self.load('rp')
        self.assertEqual(d['status'], 'live')
        self.assertNotIn('withdrawn_as', d)

    def test_hand_closed_withdrawn_stays_withdrawn(self):
        # queue-truth-1b (#2067 r2e-d): closed by hand with no release record of its own; verify reset it to pending and
        # send.py read it as in flight, refusing #1031 and #201
        self.deliver('qt', {PHP: b'a'})
        p = os.path.join(self.dir, 'qt.json'); d = json.load(open(p)); d['status'] = 'withdrawn'; json.dump(d, open(p, 'w'))
        self.verify()
        self.assertEqual(self.load('qt')['status'], 'withdrawn')

    def test_successor_beats_withdrawn(self):
        self.deliver('fx', {PHP: b'a'}, recorded='2024-01-01 01:00 UTC')
        self.deliver('fx-2', {PHP: b'b'}, note='replaces fx.zip', recorded='2024-01-01 02:00 UTC')
        self.release(20, 'fx.zip', 'withdrawn')
        self.mirror_file(PHP, b'b')
        self.verify()
        self.assertEqual(self.load('fx')['status'], 'replaced')

class SparseReadme(unittest.TestCase):
    """#1366 (sm-deliveries-readme): in a sparse checkout the README keeps the rows of records not checked out."""
    def setUp(self):
        self.tmp = tempfile.mkdtemp()
        self.dir = os.path.join(self.tmp, 'deliveries')
        os.makedirs(self.dir)
        self._saved = (deliveries.DIR, deliveries.DOCS, deliveries._git)
        deliveries.DIR, deliveries.DOCS = self.dir, self.tmp
        self.tracked = ['old-a', 'old-b', 'mine']
        self.committed = ''
        def git(*args):
            if args[0] == 'ls-tree':
                return ''.join('deliveries/%s.json\n' % n for n in self.tracked) + 'deliveries/README.md\n'
            if args[0] == 'show':
                return self.committed
            return ''
        deliveries._git = git

    def tearDown(self):
        deliveries.DIR, deliveries.DOCS, deliveries._git = self._saved
        shutil.rmtree(self.tmp)

    def rec(self, name, status, recorded):
        d = {'zip': name + '.zip', 'built_on': 'abc', 'recorded': recorded, 'note': name + ' note', 'status': status,
             'live_in': '', 'files': {'app/x.php': {'sha256': 'h', 'live': status == 'live'}}}
        json.dump(d, open(os.path.join(self.dir, name + '.json'), 'w'))

    def readme(self, rows):
        text = '# Deliveries\n\n| Zip |\n|---|\n' + ''.join('| `%s.zip` | x | live |  |  | %s |\n' % (r, r) for r in rows)
        return text

    def lines(self):
        return [l for l in open(os.path.join(self.dir, 'README.md')).read().splitlines() if l.startswith('| `')]

    def test_sparse_keeps_rows_and_replaces_own_in_place(self):
        open(os.path.join(self.dir, 'README.md'), 'w').write(self.readme(['old-a', 'mine', 'old-b']))
        self.rec('mine', 'pending', '2024-01-02 00:00 UTC')
        self.rec('new', 'pending', '2024-01-03 00:00 UTC')
        deliveries.write_readme()
        L = self.lines()
        self.assertEqual([l.split('`')[1] for l in L], ['new.zip', 'old-a.zip', 'mine.zip', 'old-b.zip'])
        self.assertIn('| pending |', L[2])
        self.assertIn('old-a |', L[1])

    def test_readme_not_checked_out_read_from_git(self):
        self.committed = self.readme(['old-a', 'old-b'])
        self.tracked = ['old-a', 'old-b']
        self.rec('new', 'pending', '2024-01-03 00:00 UTC')
        deliveries.write_readme()
        self.assertEqual([l.split('`')[1] for l in self.lines()], ['new.zip', 'old-a.zip', 'old-b.zip'])

    def test_full_checkout_regenerates(self):
        self.tracked = ['mine']
        open(os.path.join(self.dir, 'README.md'), 'w').write(self.readme(['gone', 'mine']))
        self.rec('mine', 'live', '2024-01-02 00:00 UTC')
        deliveries.write_readme()
        self.assertEqual([l.split('`')[1] for l in self.lines()], ['mine.zip'])


if __name__ == '__main__':
    unittest.main()
