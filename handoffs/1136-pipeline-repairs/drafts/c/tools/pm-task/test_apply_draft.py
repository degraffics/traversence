#!/usr/bin/env python3
"""apply_draft.py (#628): a draft applied by code, each OLD block exactly once, nothing written on a refusal."""
import hashlib, os, sys, tempfile, unittest

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import apply_draft as A

LIVE = "<?php\n        $after = null;\n        do {\n            $sql = 'SELECT ' . self::keySql($m) . ' AS k';\n        } while ($more);\n        return $out;\n"


def sha(t):
    return hashlib.sha1(t.encode()).hexdigest()[:16]


def draft(fpv, blocks, path='app/lib/S.php', extra=''):
    body = ''.join('<<<<<<< OLD\n%s\n=======\n%s\n>>>>>>> NEW\n' % b for b in blocks)
    return 'PLAN:\n- a change\n\nFILES:\n%s @ %s\n%s\nCHANGES:\n=== %s ===\n%s' % (path, fpv, extra, path, body)


class Apply(unittest.TestCase):
    def setUp(self):
        self.d = tempfile.mkdtemp()
        os.makedirs(os.path.join(self.d, 'mirror/sync-app/lib'))
        open(os.path.join(self.d, 'mirror/sync-app/lib/S.php'), 'w').write(LIVE)

    def run_it(self, text):
        f = os.path.join(self.d, 'draft.md'); open(f, 'w').write(text)
        out = os.path.join(self.d, 'out')
        return A.main([f, '--mirror', os.path.join(self.d, 'mirror'), '--out', out]), out

    def test_mid_line_old_applies(self):
        # #843's hunk 2: an OLD block that ends mid-line ("$sql = 'SELECT '") occurs once and is applied
        code, out = self.run_it(draft(sha(LIVE), [("        $after = null;\n        do {\n            $sql = 'SELECT '", "        $after = null;\n        try {\n        do {\n            $sql = 'SELECT '")]))
        self.assertEqual(code, 0)
        got = open(os.path.join(out, 'app/lib/S.php')).read()
        self.assertIn("try {\n        do {\n            $sql = 'SELECT ' . self::keySql($m)", got)

    def test_whole_line_reading_would_miss(self):
        # the misreading the session made: the block plus its line end is not in the file; the parser never adds it
        self.assertEqual(LIVE.count("            $sql = 'SELECT '\n"), 0)
        files, changes, why = A.parse(draft(sha(LIVE), [("            $sql = 'SELECT '", "            $sql = 'SELECT DISTINCT '")]))
        self.assertEqual((why, changes[0][1]), ('', "            $sql = 'SELECT '"))

    def test_zero_and_twice_refused_nothing_written(self):
        code, out = self.run_it(draft(sha(LIVE), [('        return $out;', '        return $out ?: [];'), ('no such text', 'x')]))
        self.assertEqual(code, 1); self.assertFalse(os.path.exists(out))
        code, out = self.run_it(draft(sha(LIVE), [('        ', 'x')]))
        self.assertEqual(code, 1); self.assertFalse(os.path.exists(out))

    def test_fingerprint_must_match(self):
        code, out = self.run_it(draft('0123456789abcdef', [('        return $out;', '        return [];')]))
        self.assertEqual(code, 1); self.assertFalse(os.path.exists(out))

    def test_new_file(self):
        code, out = self.run_it(draft('new', [('', '<?php\n// new\n')], path='app/lib/N.php'))
        self.assertEqual(code, 0)
        self.assertEqual(open(os.path.join(out, 'app/lib/N.php')).read(), '<?php\n// new\n')
        code, _ = self.run_it(draft('new', [('', 'x')]))   # S.php exists: an empty OLD can't make it
        self.assertEqual(code, 1)

    def test_outside_site_folders_refused(self):
        code, _ = self.run_it(draft('new', [('', 'x')], path='tools/x.py'))
        self.assertEqual(code, 1)

    def test_blocks_in_order_on_one_file(self):
        code, out = self.run_it(draft(sha(LIVE), [('        $after = null;', '        $after = 0;'), ('        return $out;', '        return $out ?? [];')]))
        self.assertEqual(code, 0)
        got = open(os.path.join(out, 'app/lib/S.php')).read()
        self.assertIn('$after = 0;', got); self.assertIn('return $out ?? [];', got)



class ToolsOnly(unittest.TestCase):
    """#1136: a tools-only draft is applied onto this repository, in place; a mixed one is refused."""
    PY = "KEEP = 400\n\ndef f():\n    return KEEP\n"

    def setUp(self):
        self.d = tempfile.mkdtemp()
        os.makedirs(os.path.join(self.d, 'repo/tools/pm-task')); os.makedirs(os.path.join(self.d, 'mirror/sync-app/lib'))
        open(os.path.join(self.d, 'repo/tools/pm-task/land.py'), 'w').write(self.PY)
        open(os.path.join(self.d, 'mirror/sync-app/lib/S.php'), 'w').write(LIVE)

    def run_it(self, text, args=None):
        f = os.path.join(self.d, 'draft.md'); open(f, 'w').write(text)
        repo = os.path.join(self.d, 'repo')
        return A.main([f] + (args if args is not None else ['--repo', repo, '--out', repo]))

    def test_applied_in_place(self):
        rc = self.run_it(draft(sha(self.PY), [('    return KEEP', '    return KEEP + 1')], path='tools/pm-task/land.py'))
        self.assertEqual(rc, 0)
        self.assertIn('return KEEP + 1', open(os.path.join(self.d, 'repo/tools/pm-task/land.py')).read())

    def test_new_workflow_file(self):
        rc = self.run_it(draft('new', [('', 'name: x')], path='.github/workflows/x.yml'))
        self.assertEqual(rc, 0); self.assertEqual(open(os.path.join(self.d, 'repo/.github/workflows/x.yml')).read(), 'name: x')

    def test_stale_fingerprint_refused(self):
        self.assertEqual(self.run_it(draft('0' * 16, [('    return KEEP', 'x')], path='tools/pm-task/land.py')), 1)
        self.assertEqual(open(os.path.join(self.d, 'repo/tools/pm-task/land.py')).read(), self.PY)

    def test_needs_repo(self):
        self.assertEqual(self.run_it(draft(sha(self.PY), [('    return KEEP', 'x')], path='tools/pm-task/land.py'),
                                     ['--mirror', os.path.join(self.d, 'mirror'), '--out', os.path.join(self.d, 'out')]), 1)

    def test_mixed_refused_nothing_written(self):
        text = ('PLAN:\n- x\n\nFILES:\ntools/pm-task/land.py @ %s\napp/lib/S.php @ %s\n\nCHANGES:\n=== tools/pm-task/land.py ===\n'
                '<<<<<<< OLD\n    return KEEP\n=======\n    return 1\n>>>>>>> NEW\n' % (sha(self.PY), sha(LIVE)))
        rc = self.run_it(text, ['--repo', os.path.join(self.d, 'repo'), '--mirror', os.path.join(self.d, 'mirror'), '--out', os.path.join(self.d, 'repo')])
        self.assertEqual(rc, 1); self.assertEqual(open(os.path.join(self.d, 'repo/tools/pm-task/land.py')).read(), self.PY)

    def test_path_out_of_tooling_refused(self):
        self.assertEqual(self.run_it(draft('new', [('', 'x')], path='tools/../CLAUDE.md')), 1)
        self.assertEqual(self.run_it(draft('new', [('', 'x')], path='decisions/0001.md')), 1)
        self.assertEqual(A.kind({'tools/a.py': 'new'}), 'tools'); self.assertEqual(A.kind({'app/a.php': 'new'}), 'site')
        self.assertEqual(A.kind({'tools/a.py': 'new', 'app/a.php': 'new'}), 'mixed'); self.assertEqual(A.kind({'x/a': 'new'}), 'other')

if __name__ == '__main__':
    unittest.main()
