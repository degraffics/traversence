#!/usr/bin/env python3
"""tools/beforeafter-screens-tests/test_no_committed_screens.py — sm-beforeafter-screens (support move 1252): this repository is public,
and beforeafter.yml committed the JPEGs it took signed in (site-audit/results/beforeafter/screens/<release>/, 85 of 253 admin pages).
Screens now travel only in the run's sealed artifact (.github/actions/sealed-upload) and only the verdict's JSON is committed, through
tools/page-audit/ba_public.py (no page's words). This FAILS when:
  - any `git add` in a .github workflow or action names a screens/ or shots/ path or an image (.jpg .jpeg .png .webp .gif), sweeps
    the tree (-A, --all, -u, .), or adds a folder that one of that workflow's screenshot steps writes into;
  - a workflow's screenshot step (--shots, ba-screens.mjs --out) writes into a folder the repository tracks (it'd be one git add away);
  - an image is tracked under site-audit/results/ (what the workflows commit), screens/ included;
  - beforeafter.yml stops running ba_public.py on the verdict and audit.json before it commits them, or uploads the screens unsealed;
  - ba_public.py keeps a page's words (a design finding's samples and markup included: move 1261), or loses the counts and pass/fail
    the site decides from; or a committed verdict holds a design sample or HTML.
  python3 tools/beforeafter-screens-tests/test_no_committed_screens.py   (no network)
"""
import glob, json, os, re, shlex, subprocess, sys, tempfile, unittest

DOCS = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
GH = os.path.join(DOCS, '.github')
sys.path.insert(0, os.path.join(DOCS, 'tools', 'page-audit'))
import ba_public  # noqa: E402

IMG = re.compile(r'\.(jpe?g|png|webp|gif)\b', re.I)
SHOTWORD = re.compile(r'(^|[/_-])(screens?|shots?|screenshots?)([/_-]|$)', re.I)
SWEEP = {'-A', '--all', '-u', '--update', '.', '*', ':/'}
# a screenshot step's output folder: page-check/beforeafter --shots, ba-screens --out
PRODUCER = re.compile(r'(?:--shots|ba-screens\.mjs\b[^\n]*?--out)\s+("?)([^\s"]+)\1')


def read(p):
    with open(p) as f:
        return f.read()


def workflow_files():
    return sorted(glob.glob(os.path.join(GH, 'workflows', '*.yml')) + glob.glob(os.path.join(GH, 'workflows', '*.yaml'))
                  + glob.glob(os.path.join(GH, 'actions', '*', 'action.yml')))


def shell_vars(text):
    """Simple `name=value` assignments in the workflow's scripts (d=site-audit/results/beforeafter), to read `git add "$d/..."`."""
    out = {}
    for m in re.finditer(r'(?:^|[;\s])([A-Za-z_][A-Za-z0-9_]*)=("?)([^\s";]+)\2', text):
        if '$(' not in m.group(3):
            out.setdefault(m.group(1), m.group(3))
    return out


def expand(arg, vs):
    return re.sub(r'\$\{?([A-Za-z_][A-Za-z0-9_]*)\}?', lambda m: vs.get(m.group(1), m.group(0)), arg)


def git_adds(text):
    """Each `git add` command's path arguments, as written (one list per command)."""
    out = []
    for line in text.splitlines():
        for m in re.finditer(r'\bgit\s+add\b([^;&|#\n]*)', line):
            try:
                args = shlex.split(m.group(1))
            except ValueError:
                args = m.group(1).split()
            out.append([a for a in args if a not in ('-q', '--quiet', '-f', '--force', '--')])
        if re.search(r'\bgit\s+commit\b[^\n#]*\s-[a-zA-Z]*a', line):
            out.append(['-A'])   # commit -a sweeps whatever is tracked and changed
    return out


def problems(text, tracked_tops=()):
    """What in one workflow's text could commit a screen (empty: nothing)."""
    vs = shell_vars(text)
    found = []
    producers = [expand(m.group(2), vs).rstrip('/') for m in PRODUCER.finditer(text)]
    for p in producers:
        top = p.lstrip('./').split('/')[0]
        if top in tracked_tops:
            found.append(f'a screenshot step writes into {p}, a folder the repository tracks')
    for args in git_adds(text):
        for a in args:
            x = expand(a, vs)
            if a in SWEEP or x in SWEEP:
                found.append(f'git add {a} sweeps the tree (it would take any screen a step left there)')
            elif IMG.search(x) or SHOTWORD.search(x):
                found.append(f'git add {a} names a screen or an image')
            else:
                for p in producers:
                    if (p + '/').startswith(x.rstrip('/') + '/'):
                        found.append(f'git add {a} holds {p}, where a screenshot step writes')
    return found


class NoWorkflowCommitsScreens(unittest.TestCase):
    def test_every_workflow(self):
        tracked = subprocess.run(['git', 'ls-files'], cwd=DOCS, capture_output=True, text=True).stdout.split('\n')
        tops = {t.split('/')[0] for t in tracked if '/' in t}
        bad = []
        for f in workflow_files():
            for p in problems(read(f), tops):
                bad.append(f'{os.path.relpath(f, DOCS)}: {p}')
        self.assertEqual(bad, [])

    def test_the_old_beforeafter_step_is_caught(self):
        # the commit step as it was before support move 1252, and a shots folder in the tree: both must fail
        old = ('d=site-audit/results/beforeafter\n'
               'git add "$d/$RELEASE.json" "$d/audit.json"; [ -d "$d/screens/$RELEASE" ] && git add "$d/screens/$RELEASE"\n')
        self.assertTrue(problems(old))
        self.assertTrue(problems('node x.mjs --shots site-audit/results/shots\ngit add site-audit/results\n', {'site-audit'}))
        self.assertTrue(problems('git add -A\n'))
        self.assertTrue(problems('git commit -qam "x"\n'))
        self.assertTrue(problems('git add research/admin-home.png\n'))
        self.assertEqual(problems('git add site-audit/results/load.json site-audit/results/audit.json\n'), [])
        self.assertEqual(problems('node b.mjs capture --shots ba-shots/after\ngit add site-audit/results\n', {'site-audit'}), [])

    def test_no_image_tracked_under_results(self):
        out = subprocess.run(['git', 'ls-files', 'site-audit/results'], cwd=DOCS, capture_output=True, text=True).stdout.split('\n')
        self.assertEqual([f for f in out if IMG.search(f) or '/screens/' in f], [])

    def test_beforeafter_commits_only_the_public_json(self):
        t = read(os.path.join(GH, 'workflows', 'beforeafter.yml'))
        commit = t[t.index('- name: Commit the verdict'):]
        commit = commit[:commit.index('\n      - name:', 1)] if '\n      - name:' in commit[1:] else commit
        self.assertIn('ba_public.py "$d/$RELEASE.json" "$d/audit.json"', commit)
        self.assertLess(commit.index('ba_public.py'), commit.index('git add'))
        self.assertNotIn('screens', ''.join(' '.join(a) for a in git_adds(commit)))
        self.assertRegex(t, r'ba-screens\.mjs[^\n]*\n[^\n]*--out ba-shots/screens')
        # the screens and the full verdict leave the run only sealed, with the after looks
        up = t[t.index('name: ba-after-'):]
        up = up[:up.index('retention-days')]
        self.assertIn('ba-shots/', up)
        self.assertIn('ba-verdict-full.json', up)
        self.assertIn('uses: ./.github/actions/sealed-upload', t[t.rindex('- name:', 0, t.index('name: ba-after-')):t.index('name: ba-after-')])


class PublicVerdict(unittest.TestCase):
    V = {'release': '9', 'verdict': 'block', 'views': 12, 'blocks_total': 3,
         'first': 'Out-of-scope drift: This page changed, and the change doesn\'t name it (executive, /admin/, phone)',
         'blocks': [
             {'rule': 'drift', 'rule_name': 'Out-of-scope drift', 'who': 'executive', 'page': '/admin/', 'size': 'phone',
              'what': 'This page changed, and the change doesn\'t name it', 'before': 'Romero House Ceramics Studio',
              'after': 'Ana Ortiz ana@example.com', 'ev': ['x']},
             {'rule': 'data', 'rule_name': 'Missing data or a broken flow', 'who': 'executive', 'page': '/admin/x', 'size': 'desktop',
              'what': 'Fewer rows: 8 before, 7 after', 'before': 8, 'after': 7},
             {'rule': 'layout', 'rule_name': 'Layout or phone', 'who': 'member', 'page': '/user/', 'size': 'phone',
              'what': 'Controls drawn over each other: Pay Ana Ortiz × Close', 'before': 0, 'after': 1},
             {'rule': 'access', 'rule_name': 'Access or privacy', 'who': 'executive', 'page': '/admin/y', 'size': 'phone',
              'what': 'An error on a view that worked: GET /api/x?email=ana@example.com 500', 'before': '', 'after': 'GET /api/x 500'},
             {'rule': 'done', 'rule_name': 'Done when', 'who': 'executive', 'page': '/admin/z', 'size': 'phone',
              'what': '/admin/z shows \'Report\': "Report" isn\'t on the page', 'before': '', 'after': '"Report" isn\'t on the page'}],
         'audit': [{'rule': 'drift', 'who': 'guest', 'page': '/', 'size': 'phone', 'what': 'A part of the page is gone: Ana\'s farm',
                    'before': 'Ana\'s farm', 'after': ''}],
         'notes': ['guest|/|phone: A part of the page is gone: Ana\'s farm (older: passed to the audit, a Work-queue ticket, not a block)'],
         'done_when': [{'what': 'shows Report', 'ok': False}],
         'screens': [{'page': '/admin/', 'size': 1280, 'before': 'ba-shots/screens/9/admin-1280-before.jpg', 'after': ''}]}

    def test_page_words_sealed_counts_kept(self):
        v = ba_public.clean(json.loads(json.dumps(self.V)))
        s = json.dumps(v)
        for word in ('Romero', 'Ana', 'example.com', '.jpg', '"ev"'):
            self.assertNotIn(word, s)
        b = v['blocks']
        self.assertEqual((b[0]['before'], b[0]['after']), ('(sealed)', '(sealed)'))
        self.assertEqual((b[1]['what'], b[1]['before'], b[1]['after']), ('Fewer rows: 8 before, 7 after', 8, 7))
        self.assertEqual(b[2]['what'], 'Controls drawn over each other: (sealed)')
        self.assertEqual(b[4]['what'], self.V['blocks'][4]['what'])   # the ticket's own Done-when words stay
        self.assertEqual([x['rule'] for x in b], [x['rule'] for x in self.V['blocks']])
        self.assertEqual((v['verdict'], v['blocks_total'], v['done_when']), ('block', 3, self.V['done_when']))
        self.assertEqual(v['screens_sealed'], 1)
        self.assertNotIn('screens', v)
        self.assertTrue(v['first'].startswith('Out-of-scope drift: This page changed'))

    def test_design_samples_sealed(self):
        # Release & QA's No-go (move 1261): a design finding's examples are the page's (contrast samples' text, a table's markup)
        std = 'Text contrast 4.5:1, large text 3:1 (css-theme-brand.md)'
        tab = 'Admin lists through the one table component (table-standard.md)'
        v = {'blocks': [
            {'rule': 'design', 'who': 'executive', 'page': '/admin/settings.php', 'size': 'phone', 'before': 93, 'after': 94,
             'what': std + ': 1 more: 4.26:1 #ffffff on #c85a17: DB_PASSWORD=hunter2 in .env'},
            {'rule': 'design', 'who': 'executive', 'page': '/admin/q', 'size': 'desktop', 'before': 2, 'after': 3,
             'what': tab + ': 1 more: <table class="wq-t"><tr><td>Ana Ortiz</td></tr>'},
            {'rule': 'design', 'who': 'guest', 'page': '/', 'size': 'phone', 'before': 7, 'after': 10,
             'what': 'Colours from the brand palette (css-theme-brand.md): new colours #7a5a00, #fff4cc'},
            {'rule': 'design', 'who': 'guest', 'page': '/', 'size': 'phone', 'before': 8.1, 'after': 11.2,
             'what': 'Plain words (reading level): grade 11.2 (was 8.1)'}],
            'first': 'x',
            'notes': ['Resend fast path: release #9\'s before look reused; rechecked what withdrew it (Design rules (brand, table '
                      'standard, folds, contrast, type, reading level): ' + tab + ': 1 more: <table clas) on /admin/q and the pages'],
            'fast': {'line': 'rechecked what withdrew it (Access or privacy (0066 included): Doesn\'t open now: Timeout\n  - "https://x/ad) on /admin/y'}}
        c = ba_public.clean(json.loads(json.dumps(v)))
        b = c['blocks']
        self.assertEqual(b[0]['what'], std + ': 1 more: 4.26:1 #ffffff on #c85a17: (sealed)')   # ratio and colours: the check's own
        self.assertEqual(b[1]['what'], tab + ': 1 more: (sealed)')
        self.assertEqual(b[2]['what'], v['blocks'][2]['what'])   # the new hex colours are the check's own reading
        self.assertEqual(b[3]['what'], v['blocks'][3]['what'])
        self.assertEqual([(x['before'], x['after']) for x in b], [(x['before'], x['after']) for x in v['blocks']])
        s = json.dumps(c)
        for word in ('hunter2', '.env', '<table', 'Ana', 'https://x'):
            self.assertNotIn(word, s)
        self.assertIn('1 more: (sealed)) on /admin/q', c['notes'][0])
        self.assertIn('Doesn\'t open now: (sealed)) on /admin/y', c['fast']['line'])

    def test_committed_design_findings_hold_no_sample(self):
        piece = r'(\(sealed\)|\d+(\.\d+)?:1 #[0-9a-f]{3,8} on #[0-9a-f]{3,8}(: \(sealed\))?)'
        tail_ok = re.compile(r'^(\d+ more(: ' + piece + '(; ' + piece + ')*)?|' + r'\(sealed\))$', re.I)
        bad = []
        for f in glob.glob(os.path.join(DOCS, 'site-audit', 'results', 'beforeafter', '*.json')):
            d = json.loads(read(f))
            rows = d if isinstance(d, list) else (d.get('blocks') or []) + (d.get('audit') or []) + ((d.get('fast') or {}).get('withdrew') or [])
            for x in rows:
                if not isinstance(x, dict) or x.get('rule') != 'design':
                    continue
                t = str(x.get('what', '')).split(': ', 1)
                if len(t) == 2 and not (ba_public.DESIGN_KEEP.match(t[1]) or tail_ok.match(t[1])):
                    bad.append(f'{os.path.basename(f)}: {t[0][:40]}')
            if isinstance(d, dict):
                texts = [d.get('first') or '', (d.get('fast') or {}).get('line') or ''] + [str(n) for n in d.get('notes') or []]
                texts += [str(x.get(k, '')) for x in rows if isinstance(x, dict) and x.get('rule') != 'done' for k in ('what', 'before', 'after')]
                if any(re.search(r'<[a-z][a-z0-9]*[\s>/]|:1 #[0-9a-f]{3,8} on #[0-9a-f]{3,8}: (?!\(sealed\))', t, re.I) for t in texts):
                    bad.append(f'{os.path.basename(f)}: a design sample or HTML')
        self.assertEqual(bad, [])

    def test_idempotent_and_untouched_when_clean(self):
        once = ba_public.clean(json.loads(json.dumps(self.V)))
        self.assertEqual(ba_public.clean(json.loads(json.dumps(once))), once)
        with tempfile.TemporaryDirectory() as d:
            p = os.path.join(d, '5.json')
            raw = '{"release": "5", "verdict": "pass", "blocks": []}'
            with open(p, 'w') as f:
                f.write(raw)
            ba_public.main([p])
            self.assertEqual(read(p), raw)   # nothing of a page's: left byte for byte

    def test_committed_verdicts_are_public(self):
        # every committed verdict JSON (the Guard's No-go, move 1262): ba_public.py has nothing left to take out of it, and no string
        # anywhere in it (notes, first, fast, blocks, audit) is HTML or a contrast sample's text; only the ticket's own Done-when
        # words (done_when, done_misses, a 'done' finding) and the release's own reasons (named, tickets) are exempt
        files = subprocess.run(['git', 'ls-files', 'site-audit/results/beforeafter/*.json'], cwd=DOCS, capture_output=True,
                               text=True).stdout.split()
        self.assertGreater(len(files), 400)
        page = re.compile(r'<[a-z][a-z0-9]*[\s>/]|</[a-z]|:1 #[0-9a-f]{3,8} on #[0-9a-f]{3,8}: (?!\(sealed\))', re.I)
        bad = []

        def walk(x, f, where):
            if isinstance(x, dict):
                if x.get('rule') == 'done':
                    return
                for k, y in x.items():
                    if k not in ('done_when', 'done_misses', 'named', 'tickets'):
                        walk(y, f, where + '.' + k)
            elif isinstance(x, list):
                for i, y in enumerate(x):
                    walk(y, f, f'{where}[{i}]')
            elif isinstance(x, str) and page.search(x):
                bad.append(f'{f}{where}: page text or HTML')

        for f in files:
            d = json.loads(read(os.path.join(DOCS, f)))
            if ba_public.clean(json.loads(json.dumps(d))) != d:
                bad.append(f'{f}: ba_public.py would still take something out')
            walk(d, os.path.basename(f), '')
        self.assertEqual(bad, [])


if __name__ == '__main__':
    unittest.main(verbosity=2)
