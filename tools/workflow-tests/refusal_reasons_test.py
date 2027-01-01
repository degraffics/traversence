#!/usr/bin/env python3
"""tools/workflow-tests/refusal_reasons_test.py: #2397's Done when. A refused handover's record states each reason with no file line; the
#2393 case names #2387's claim; a refusal with no code reads "reason not classified" and opens a ticket.
  python3 tools/workflow-tests/refusal_reasons_test.py   (exit 0: no check failed)
Offline: a small repo with this repo's own tools copied in, a bare origin beside it and a mirror of a few made-up files. send.py, zipcheck.py,
release_send.py send and land, and queue.py run for real there; nothing here reaches GitHub, the live mirror or a database.
It prints a PASS or FAIL line for each Done-when clause, and never a test's own output.
"""
import ast, datetime, html, io, json, os, re, shutil, subprocess, sys, tempfile, time, unittest, zipfile

DOCS = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
PA = os.path.join(DOCS, 'tools', 'page-audit')
sys.path.insert(0, PA)
sys.path.insert(0, os.path.join(DOCS, 'tools', 'pm-task'))
import donewhen  # noqa: E402
import next_step  # noqa: E402
import refusal_reasons as rr  # noqa: E402
import release_send as rs  # noqa: E402

ME, OTHER = 'session_01CXLi5i2iF2ayR9akzNhTjQ', 'session_01CXLi5jkxGNj998PySqXg77'
STEM, HOLDER = 'support-reply-step-2393', 'donewhen-whole-2387'
RUN = 'app/lib/SupportRun.php'
PLANTED = 'PLANTED-ZQ9'   # in every private place a check reads; it must never be in what a refusal publishes
NOW = datetime.datetime.now(datetime.timezone.utc)
ago = lambda minutes: (NOW - datetime.timedelta(minutes=minutes)).strftime('%Y-%m-%dT%H:%M:%SZ')
shown = lambda t: t[:16].replace('T', ' ')
LIVE_RUN = "<?php\nclass SupportRun {\n    public static function onTask($t) {\n        return 'live " + PLANTED + "';\n    }\n    public static function applyVerify($t) {\n        return 1;\n    }\n}\n"
MINE_RUN = LIVE_RUN.replace("'live " + PLANTED + "'", "'reply " + PLANTED + "'")
MINE_RUN_TOP = MINE_RUN.replace('<?php\n', '<?php\n// a line outside any function: every claim on the file holds it (move 22634)\n', 1)


def sh(*a, cwd=None, date=None):
    env = dict(os.environ, GIT_AUTHOR_NAME='t', GIT_AUTHOR_EMAIL='t@t', GIT_COMMITTER_NAME='t', GIT_COMMITTER_EMAIL='t@t')
    if date:
        env.update(GIT_AUTHOR_DATE=date, GIT_COMMITTER_DATE=date)
    p = subprocess.run(a, cwd=cwd, capture_output=True, text=True, env=env)
    if p.returncode != 0:
        raise RuntimeError('%s: %s' % (' '.join(a[:3]), p.stderr[:300]))
    return p.stdout.strip()


def put(root, files):
    for n, t in files.items():
        f = os.path.join(root, n)
        os.makedirs(os.path.dirname(f), exist_ok=True)
        with open(f, 'w', encoding='utf-8') as fh:
            fh.write(t if isinstance(t, str) else json.dumps(t))


def claim(session, path, fns, release, since=60):
    return {'path': path, 'functions': fns, 'kind': 'change', 'session': session, 'why': 'test ' + PLANTED, 'since': ago(since), 'expires': '2099-01-01T00:00:00Z',
            'release': release, 'callers': {}}


def world_rules():
    """This repo's releases/rules.json with records_fold off: the world's origin is a bare folder, not GitHub, so no records-fold.yml
    can fold a request there, and each record would wait records.WAIT (120 s) for a marker that never comes (sm-refusal-test-hang,
    move 3767). Off, every record lands straight on the world's main, as release-send's own records do in Actions."""
    d = json.load(open(os.path.join(DOCS, 'releases', 'rules.json'), encoding='utf-8'))
    d.setdefault('session_hooks', {})['records_fold'] = False
    return json.dumps(d, indent=1) + '\n'


STEP_LIMIT = 240   # seconds for one release_send.py step; past it the test fails, naming the step, instead of hanging
PART_LIMIT = 800   # seconds for one part of in_parts; past it the part is stopped and every clause fails, with the reason


class World:
    """A repo on main with this repo's tools, its origin, a mirror with one Sync, and one handed-over release on a PR's head."""

    def __init__(self, zip_files, plan=None, claims=(), head_files=None, live=None, ho=None, main_files=None, resend=False, stem=STEM):
        self.t = tempfile.mkdtemp(prefix='rr-')
        self.docs, self.mirror, self.dir = (os.path.join(self.t, x) for x in ('docs', 'mirror', 'ho'))
        self.stem = stem
        origin = os.path.join(self.t, 'origin.git')
        sh('git', 'init', '-q', '--bare', '-b', 'main', origin)
        sh('git', 'clone', '-q', origin, self.docs)
        self.id(self.docs)
        for d in ('page-audit', 'pm-task'):
            shutil.copytree(os.path.join(DOCS, 'tools', d), os.path.join(self.docs, 'tools', d), ignore=shutil.ignore_patterns('__pycache__', 'node_modules', 'test_*'))
        put(self.docs, {'tools/test-db.json': open(os.path.join(DOCS, 'tools', 'test-db.json'), encoding='utf-8').read(), 'releases/rules.json': world_rules(), 'deliveries/README.md': 'log\n',
                        'releases/inbox/.gitkeep': '', 'releases/queue-moves.json': {'moves': []}, 'releases/support-moves.json': {'moves': []}, 'releases/checkouts.json': self.claims_file(claims),
                        'site-audit/results/build-requests.json': {'requests': [{'id': 2393, 'what': 'The Reply step', 'stage': 'building', 'ticket': 'work', 'done_when': ''}]},
                        'site-audit/pages.md': '', 'site-audit/services-ignore.txt': '', 'decisions/0001-x.md': '# 0001. X\n', 'architecture.md': '', 'README.md': '',
                        rr.CHAIN_TEST: "<?php\nt('chain r12', 'the owner\\'s gate opens');\nt('approve', 'the filled gate is approved');\n"})
        put(self.docs, main_files or {})
        self.commit(self.docs, 'main', ago(50))
        sh('git', 'push', '-q', 'origin', 'main', cwd=self.docs)
        put(self.mirror, dict({'sync-app/lib/SupportRun.php': LIVE_RUN, 'sync-app/ui/faq/.keep': '', 'sync-storage/index.php': "<?php echo 1;\n",
                               'sync-trvgo/index.php': "<?php echo 1;\n"}, **(live or {})))
        sh('git', 'init', '-q', '-b', 'main', self.mirror)
        self.id(self.mirror)
        self.sync = ago(45)
        self.commit(self.mirror, 'Sync: %s UTC' % shown(self.sync), self.sync)
        self.plan = {'ticket': 2393, 'title': 't', 'scope': ['app/', 'website/', 'trvgo/'], 'no_tests_reason': 'a test release', 'evidence': 'every check in this suite was run and read',
                     'changes': [{'what': 'x'}], 'done_when_live': 'only live can show it'}
        self.plan.update(plan or {})
        self.plan = {k: v for k, v in self.plan.items() if v is not None}
        os.makedirs(self.dir)
        self.zip = os.path.join(self.dir, stem + '.zip')
        with zipfile.ZipFile(self.zip, 'w') as z:
            z.writestr('release.json', json.dumps(self.plan))
            for n, t in zip_files.items():
                z.writestr(n, t)
        self.ho = dict({'ticket': 2393, 'note': 'The reply, built on Sync: %s UTC' % shown(self.sync), 'session': ME}, **(ho or {}))
        sh('git', 'checkout', '-q', '-b', 'claude/reply-2393', cwd=self.docs)
        put(self.docs, dict({'handoffs/2393-build.md': 'x'}, **(head_files or {})))
        self.head = self.commit(self.docs, 'the handover', ago(40))
        sh('git', 'update-ref', 'refs/remotes/origin/pr-2886', self.head, cwd=self.docs)
        sh('git', 'checkout', '-q', 'main', cwd=self.docs)
        self.h = {'pr': 2886, 'head': self.head, 'branch': 'claude/reply-2393', 'stem': stem, 'ticket': 2393, 'zsha': 'z', 'ho': self.ho, 'risky': '', 'sent': resend}
        put(self.dir, {'handover.json': self.h})

    @staticmethod
    def claims_file(claims):
        return {'about': '', 'claims': list(claims), 'lapsed': []}

    @staticmethod
    def id(d):
        sh('git', 'config', 'user.name', 't', cwd=d)
        sh('git', 'config', 'user.email', 't@t', cwd=d)

    def commit(self, d, msg, date=None):
        sh('git', 'add', '-A', cwd=d)
        sh('git', 'commit', '-qm', msg, '--allow-empty', cwd=d, date=date)
        return sh('git', 'rev-parse', 'HEAD', cwd=d)

    def on_main(self, files, msg='main moves'):
        put(self.docs, files)
        sh('git', 'add', '--', *files, cwd=self.docs)
        sh('git', 'commit', '-qm', msg, cwd=self.docs)
        sh('git', 'push', '-q', 'origin', 'main', cwd=self.docs)

    def step(self, cmd, **env):
        e = {k: v for k, v in os.environ.items() if not re.match(r'GITHUB_|TV_REFUSALS|TICKET|KIND|CLAUDE|QUEUE_AS|DB_|SITE_|TV_APP', k)}
        try:
            p = subprocess.run([sys.executable, os.path.join(self.docs, 'tools', 'page-audit', 'release_send.py'), cmd, '--dir', self.dir, '--mirror', self.mirror],
                               cwd=self.docs, env=dict(e, GIT_TERMINAL_PROMPT='0', **env), capture_output=True, text=True, timeout=STEP_LIMIT, stdin=subprocess.DEVNULL)
        except subprocess.TimeoutExpired:
            raise AssertionError('release_send.py %s ran past %d s (a wait on a fold, the network or stdin?)' % (cmd, STEP_LIMIT))
        return p.returncode, p.stdout + p.stderr

    def send(self, **env):
        rc, self.log = self.step('send', **env)
        self.marker = self.read('refused')
        return rc

    def land(self):
        """land as the workflow runs it: a fresh checkout of main, and from the send job its marker only."""
        sh('git', 'checkout', '-q', '--', '.', cwd=self.docs)
        sh('git', 'clean', '-fdq', cwd=self.docs)
        rc, self.land_log = self.step('land')
        sh('git', 'fetch', '-q', 'origin', '+main:refs/remotes/origin/main', cwd=self.docs)
        self.moves = json.loads(sh('git', 'show', 'origin/main:releases/queue-moves.json', cwd=self.docs))['moves']
        try:   # support move 476: release-send's own records land on the release's support ticket
            sup = json.loads(sh('git', 'show', 'origin/main:releases/support-moves.json', cwd=self.docs))['moves']
        except Exception:
            sup = []
        self.records = [m['record']['body'] for m in self.moves if m.get('record')] + [m['note'] for m in sup if m.get('event') == 'record']
        self.record = self.records[-1] if self.records else ''
        return rc

    def read(self, name):
        try:
            with open(os.path.join(self.dir, name), encoding='utf-8') as f:
                return f.read()
        except OSError:
            return ''

    def public(self):
        """All a refusal publishes: both logs, the marker, send.txt, and the queue file with its records and new tickets."""
        return '\n'.join([self.log, self.marker, self.read('send.txt'), getattr(self, 'land_log', ''), json.dumps(getattr(self, 'moves', []))])

    def close(self):
        shutil.rmtree(self.t, ignore_errors=True)


class Case(unittest.TestCase):
    clause = 0

    def world(self, *a, **k):
        w = World(*a, **k)
        self.addCleanup(w.close)
        return w

    def refused(self, w, code, *says):
        """The release is refused by send, land records it with this code and these words, and nothing private is published."""
        self.assertEqual(w.send(), 1, 'send.py let it through')
        return self.recorded(w, code, *says)

    def zip_check(self, w):
        """The zip check alone, as send.py starts it, for the cases send.py's door stops before."""
        path = os.path.join(w.t, 'reasons')
        p = subprocess.run([sys.executable, os.path.join(w.docs, 'tools', 'page-audit', 'zipcheck.py'), w.zip, '--mirror', w.mirror, '--session', ME], cwd=w.docs,
                           env=dict(os.environ, TV_REFUSALS=path, CHECKOUT_LOCAL='1'), capture_output=True, text=True)
        self.assertEqual(p.returncode, 1)
        self.assertIn(PLANTED, p.stdout)   # the full text still says it where a session runs the check
        with open(path) as f:
            put(w.dir, {'refused': rs.marker(1, ago(0), rr.read(f.read()))})
        w.log, w.marker = '', w.read('refused')

    def recorded(self, w, code, *says):
        self.assertEqual(w.land(), 1)
        self.assertEqual(len(w.records), 1, 'one record')
        for s in (code,) + says:
            self.assertIn(s, w.record, w.record)
        self.assertNotIn(PLANTED, w.public())
        self.assertNotIn('not classified', w.record)
        self.assertLess(len(w.record), 3000)
        self.assertTrue(re.fullmatch(r'release-send %s [0-9a-f]{10}' % w.head[:12], w.record.split('\n')[-1]), 'the key is the last line, whole')
        return w


GO_FIRST = 'Next, the Project Manager: say on this ticket which release goes first.'


class InFlight(Case):
    """Clause 2: the replayed #2393 case names #2387's claim."""
    clause = 2

    def holder(self, **k):
        return self.world({RUN: MINE_RUN_TOP}, claims=[claim(OTHER, RUN, ['applyVerify'], HOLDER + '.zip')], **k)

    def test_the_2393_refusal_names_2387s_claim(self):
        w = self.refused(self.holder(), 'Reason code: in-flight/claim (exit 1)', 'File: ' + RUN, 'Held by: ' + HOLDER, 'Session: ' + OTHER, 'Held since: %s UTC' % shown(ago(60)), GO_FIRST,
                         'python3 tools/page-audit/zipcheck.py releases/handover/%s.zip --mirror "<mirror folder>" --session %s' % (STEM, ME))
        self.assertIn('in-flight/claim: %s, part (top), held by %s (%s), since' % (RUN, HOLDER, OTHER), w.land_log)
        self.assertIn('  in-flight: ' + RUN, w.log)   # the send job says the file; who holds it is looked up on main by land
        self.assertNotIn(HOLDER, w.marker)

    def test_a_claim_released_before_land_says_so(self):
        w = self.holder()
        self.assertEqual(w.send(), 1)
        time.sleep(1.1)   # git keeps whole seconds: the release is after send.py's start
        w.on_main({'releases/checkouts.json': w.claims_file([])})
        w.land()
        for s in ('in-flight/released', 'Was held by: ' + HOLDER, 'Released: ', 'diff --name-only "<commit of this zip\'s Sync>" origin/main -- "sync-app/lib/SupportRun.php"'):
            self.assertIn(s, w.record)

    def test_a_holder_known_only_from_a_branchs_delivery_record_is_sent_already(self):
        w = self.world({RUN: MINE_RUN})
        sh('git', 'checkout', '-q', '-b', 'claude/other', cwd=w.docs)
        put(w.docs, {'deliveries/%s.json' % HOLDER: {'zip': HOLDER + '.zip', 'status': 'pending', 'files': {RUN: {'live': False}}}})
        w.commit(w.docs, 'sent')
        sh('git', 'push', '-q', 'origin', 'claude/other', cwd=w.docs)
        sh('git', 'checkout', '-q', 'main', cwd=w.docs)
        self.refused(w, 'in-flight/sent', 'Held by: %s, already sent' % HOLDER, 'wait for its Sync')

    def test_a_holder_that_cannot_be_read_back_keeps_its_code_and_file(self):
        w = self.holder()
        self.assertEqual(w.send(), 1)
        put(w.dir, {'refused': rs.marker(1, ago(170), [{'code': 'in-flight', 'path': RUN}])})   # a start before the claim was on main
        w.land()
        for s in ('in-flight/unread', 'File: ' + RUN, 'Held by: not shown (the command below shows it)', "the builder: run the command below and write the holder's name"):
            self.assertIn(s, w.record)

    def test_a_claim_on_the_same_function_is_claimed(self):
        w = self.world({RUN: MINE_RUN}, claims=[claim(OTHER, RUN, ['onTask'], '')])
        self.refused(w, 'Reason code: claimed', 'Part: onTask', 'Claimed by: ' + OTHER, 'Claimed since: ')


class EachReason(Case):
    """Clause 1: a refused handover's record states each reason with no file line."""
    clause = 1

    def test_the_door_states_every_reason_at_once(self):
        w = self.world({RUN: MINE_RUN, 'app/other.php': '<?php\n$x = file_get_contents(__DIR__ . "/handoffs/%s");\n' % PLANTED},
                       {'scope': ['app/lib/'], 'evidence': None, 'tests': ['tools/x-tests/gone.php'], 'no_tests_reason': None, 'removes': ['app/lib/OldQueue.php']})
        self.refused(w, 'Not sent, 5 reasons.', 'out-of-scope', 'app/other.php', 'missing-evidence', 'missing-tests', 'runtime-paths', 'removals')

    def test_a_shallow_mirror_is_base_not_provable_with_its_own_next(self):
        w = self.world({RUN: MINE_RUN})
        put(w.mirror, {'sync-app/lib/Later.php': '<?php\n'})
        w.commit(w.mirror, 'Sync: %s UTC' % shown(ago(5)), ago(5))
        deep = w.mirror
        w.mirror = os.path.join(w.t, 'shallow')
        sh('git', 'clone', '-q', '--depth', '1', 'file://' + deep, w.mirror)
        self.refused(w, 'Reason code: base-not-provable', 'check whether any file in the zip has changed on live since its own Sync')

    def test_a_sync_that_changed_the_file_is_a_stale_base(self):
        w = self.world({RUN: MINE_RUN})
        put(w.mirror, {'sync-app/lib/SupportRun.php': LIVE_RUN + '// ' + PLANTED})
        w.commit(w.mirror, 'Sync: %s UTC' % shown(ago(5)), ago(5))
        self.refused(w, 'Reason code: stale-base', 'File: ' + RUN)

    def test_a_failing_named_test_is_named_and_its_output_is_not(self):
        t = 'tools/x-tests/red_test.py'
        w = self.world({RUN: MINE_RUN}, {'tests': [t], 'done_when': [{'test': t, 'what': 'x'}], 'done_when_live': None},
                       head_files={t: "import os\nprint('Refused %s')\nprint('Refused: %s', os.environ.get('TV_REFUSALS'))\nraise SystemExit(1)\n" % (PLANTED, PLANTED)})
        self.refused(w, 'Reason code: named-test', 'Test: ' + t, 'donewhen.py tests --zip releases/handover/%s.zip --mirror "<mirror folder>" --test %s' % (STEM, t))

    def test_a_missing_test_file_is_named(self):
        self.refused(self.world({RUN: MINE_RUN}, {'tests': ['tools/x-tests/nobody_added.php']}), 'missing-tests', 'Test: tools/x-tests/nobody_added.php')

    def test_the_maps_reasons(self):
        page = {'app/admin/x.php': '<?php\n'}
        self.refused(self.world(page), 'Reason code: no-map', 'handoffs/2393-map.json')
        self.refused(self.world(page, {'map': 'handoffs/2393-map.json'}), 'map/no-file', 'Map: handoffs/2393-map.json')
        w = self.world(page, {'map': 'handoffs/2393-map.json'}, head_files={'handoffs/2393-map.json': {'path': [], 'data': [], 'reuse': [], 'new': [], 'done_when': [], 'note': PLANTED}})
        self.refused(w, 'Reason code: map/item', '- handoffs/2393-map.json, item: map.path', '- handoffs/2393-map.json, item: done_when', 'map_check.py handoffs/2393-map.json')

    def test_release_json_and_the_names(self):
        for plan, code in (({'scope': None}, 'no-scope'), ({'no_tests_reason': None}, 'no-tests'), ({'evidence': None}, 'missing-evidence'), ({'more': True}, 'release-json'),
                           ({'switch': PLANTED}, 'switch')):
            with self.subTest(code):
                self.refused(self.world({RUN: MINE_RUN}, plan), 'Reason code: ' + code)

    def test_a_file_off_the_site_and_the_migrations_rules(self):
        self.refused(self.world({RUN: MINE_RUN, 'tools/x.py': '# ' + PLANTED}, {'scope': ['app/', 'tools/']}), 'not-site-path', 'File: tools/x.py')
        m = 'app/migrations/2026-12-24_x.sql'
        self.refused(self.world({m: "UPDATE t SET a = '%s';" % PLANTED}), 'Reason code: data-reason', 'File: ' + m)
        self.refused(self.world({m: "ALTER TABLE t MODIFY a INT; -- %s" % PLANTED}), 'Reason code: not-add-only', 'File: ' + m)

    def test_the_zip_checks_reasons_name_places_and_never_a_line(self):
        faq = 'app/ui/faq/010-x/0010-a.md'
        w = self.world({RUN: MINE_RUN.replace('applyVerify', 'applyAll').replace('return 1;', 'return Nope::missing();'), faq: '### Another question %s?\nx\n' % PLANTED},
                       live={'sync-app/' + faq[4:]: '### What does %s cost?\nx\n' % PLANTED,
                             'sync-app/lib/Nope.php': '<?php\nclass Nope {\n    public static function here() { return 1; }\n}\n'})
        self.zip_check(w)
        self.recorded(w, 'drop/name', 'Removed: applyVerify', 'drop/faq', 'Questions removed: 1', 'new-failure', 'R01: Every method a file calls exists')

    def test_lines_put_live_since_the_base_are_counted_only(self):
        w = self.world({RUN: MINE_RUN})
        put(w.mirror, {'sync-app/lib/SupportRun.php': LIVE_RUN + '// one %s\n// two %s\n' % (PLANTED, PLANTED)})
        w.commit(w.mirror, 'by hand', ago(5))   # not a Sync, so the door's own stale check doesn't meet it
        base = sh('git', 'rev-parse', 'HEAD~1', cwd=w.mirror)[:7]
        put(w.docs, {'deliveries/%s.json' % STEM: {'built_on': base}})   # what the zip check reads the base from
        self.zip_check(w)
        self.recorded(w, 'stale-copy', RUN, 'ive lines it would take out: 2')

    def test_a_resend_says_how_to_put_the_handover_back(self):
        self.refused(self.world({RUN: MINE_RUN}, {'evidence': None}, resend=True), 'missing-evidence', 'This release was sent before but not merged',
                     'Before any push: the builder merges main into the branch')

    def test_the_handovers_flags_are_quoted_for_the_shell(self):
        q = """Why doesn't "Open now" show my shop?"""
        w = self.world({RUN: MINE_RUN_TOP}, claims=[claim(OTHER, RUN, ['applyVerify'], HOLDER + '.zip')], ho={'drops': q})
        self.refused(w, 'in-flight/claim', """--drops 'Why doesn'"'"'t "Open now" show my shop?'""")

    def test_the_same_refusal_is_recorded_once(self):
        w = self.refused(self.world({RUN: MINE_RUN}, {'evidence': None}), 'missing-evidence')
        w.land()
        self.assertEqual(len(w.records), 1)

    def test_no_line_opening_refused_can_carry_the_lines_after_it(self):
        """M5: a headline was cut from the output to its first colon, across line ends."""
        out = 'Refused\n%s first\n%s second\n: end' % (PLANTED, PLANTED)
        old = re.compile(r'^(Refused[^:]*|The zip check[^:]*|In the inbox|Couldn\'t record[^:]*|Check-out refused[^:]*)', re.M)
        self.assertIn(PLANTED, old.search(out).group(1))   # what #2383's public() did
        src = open(os.path.join(PA, 'release_send.py'), encoding='utf-8').read()
        self.assertNotIn('HEADLINE', src)
        self.assertEqual(list(ast.parse(src).body and rs.public.__code__.co_varnames[:2]), ['reasons', 'rel'])   # it is never given the output


class Unclassified(Case):
    """Clause 3: a refusal with no code reads "reason not classified" and opens a ticket."""
    clause = 3
    TITLE = 'A refusal in send.py guard() has no reason code'

    def crash(self):
        """send.py as if a check in guard() had no code: here, it raises."""
        w = self.world({RUN: MINE_RUN})
        p = os.path.join(w.docs, 'tools', 'page-audit', 'send.py')
        s = open(p, encoding='utf-8').read()
        a = 'def guard(a, name, plan, z):\n'
        self.assertEqual(s.count(a), 1)
        w.on_main({'tools/page-audit/send.py': s.replace(a, a + "    raise RuntimeError('%s')\n" % PLANTED)})
        return w

    def test_it_says_so_and_opens_one_ticket(self):
        w = self.crash()
        self.assertEqual(w.send(), 1)
        w.land()
        self.assertIn('Not sent: the check stopped it but gave no reason we can show (reason not classified).', w.record)
        self.assertIn('A ticket was opened to fix the release tool: "%s"' % self.TITLE, w.record)
        new = [m['new'] for m in w.moves if m.get('new')]
        self.assertEqual([(n['what'], n['gauge'], n['type']) for n in new], [(self.TITLE, 'area:release', 'issue')])
        self.assertNotIn(PLANTED, w.public())
        w.land()   # the same head again
        self.assertEqual(len([m for m in w.moves if m.get('new')]), 1)

    def test_an_open_ticket_is_named_at_any_stage_and_none_is_opened(self):
        for stage in ('planning', 'hold', 'confirmation'):
            with self.subTest(stage):
                w = self.crash()
                w.on_main({'site-audit/results/build-requests.json': {'requests': [{'id': 2393, 'what': 'The Reply step', 'stage': 'building', 'ticket': 'work'},
                                                                                    {'id': 2411, 'what': self.TITLE, 'stage': stage, 'ticket': 'work'}]}})
                w.send()
                w.land()
                self.assertIn('already open: #2411 "%s"' % self.TITLE, w.record)
                self.assertFalse([m for m in w.moves if m.get('new')])

    def test_a_ticket_that_cannot_be_opened_is_said(self):
        real = rs.subprocess.run
        rs.subprocess.run = lambda cmd, **k: type('P', (), {'returncode': 1, 'stdout': '', 'stderr': ''})() if 'new' in cmd else real(cmd, **k)
        try:
            out = io.StringIO()
            keep, sys.stdout = sys.stdout, out
            try:
                r = rs.tool_ticket({'code': 'unclassified', 'tool': 'zipcheck.py'}, self.crash().docs)
            finally:
                sys.stdout = keep
        finally:
            rs.subprocess.run = real
        self.assertEqual(r, {'code': 'unclassified/no-ticket', 'ticket_title': 'A refusal in zipcheck.py has no reason code'})
        self.assertIn("couldn't be opened. Whatever the command prints, the Project Manager opens it", rr.render([r], REL))
        self.assertIn("Time allowed for the Project Manager, counted from this record to open that ticket, and from the builder's ticket record to have", rr.render([r], REL))

    def test_a_zip_check_that_crashes_names_the_zip_check(self):
        w = self.world({RUN: MINE_RUN})
        p = os.path.join(w.docs, 'tools', 'page-audit', 'zipcheck.py')
        s = open(p, encoding='utf-8').read()
        a = 'def migration_review(zpath):\n'
        w.on_main({'tools/page-audit/zipcheck.py': s.replace(a, a + '    raise ValueError(1)\n')})
        w.send()
        w.land()
        self.assertIn('"A refusal in zipcheck.py migration_review() has no reason code"', w.record)


REL = dict(stem=STEM, pr=2886, ticket=2393, key='release-send b092771a540d 569cee10d6', me=ME)
EVERY = dict(path=RUN, release='r-1', session=OTHER, since='2026-12-24 21:59', released='2026-12-24 22:09', check='[a] b', name='f', sha='a90cecf', count=2, line=3, rule='R01', title='T',
             test='tools/a-tests/b.php', map='handoffs/2393-map.json', item='map.path', ticket_title='T', ticket_no=1)


def drawn():
    """{state: its record's text} from the approved mockup."""
    s = open(os.path.join(DOCS, 'design', '2397', 'mockup.html'), encoding='utf-8').read()
    out = {}
    for sid, body in re.findall(r'<section id="([^"]+)">(.*?)</section>', s, re.S):
        m = re.findall(r'<li class="run rec">.*?<p>((?:(?!<p>).)*?)</p></li>', body, re.S)
        if m:
            out[sid] = html.unescape(re.sub(r'<br>\n?', '\n', m[-1]))
    return out


class Words(Case):
    """The words are the approved design's (design/2397), and every code has them."""
    clause = 1

    def test_the_drawn_records_are_what_is_written(self):
        H = dict(path=RUN, release=HOLDER, session=OTHER, since='2026-12-24 21:59', released='2026-12-24 22:09')
        SQ, FAQ, CT = 'app/lib/SupportQueue.php', 'app/ui/faq/180-work-queue/0060-support-verify-now.md', rr.CHAIN_TEST
        import audit
        nf = lambda p, l, r='R01': ('new-failure', dict(path=p, line=l, rule=r, title=re.sub(r' \(decisions/.*', '', audit.RULES[r][0])))
        cl, un, stale = ('in-flight/claim', H), ('unclaimed', dict(path=SQ, name='replyDraft')), ('stale-copy', dict(path=FAQ, count=3))
        long_ = 'sizeOfBlackWhiteBlackRunBothWays'
        want, r87 = drawn(), dict(REL, stem=HOLDER, pr=2888, ticket=2387, key='release-send aba757f7084c 6297312b23', me=OTHER)
        cases = {'01-in-flight': [cl], '02-removals': [('removals', dict(path='app/lib/OldQueue.php'))], '03-in-flight-sent': [('in-flight/sent', H)],
                 '04-in-flight-released': [('in-flight/released', H)], '05-in-flight-unread': [('in-flight/unread', H)],
                 '06-two-holders': [cl, ('in-flight/claim', dict(path=RUN, release='support-clock-example', session='session_01CXLi5hT79qEYe9Kewj454P', since='2026-12-24 21:40'))],
                 '07-two-reasons': [cl, un], '08-several': [cl, nf(SQ, 412, 'R13'), nf(RUN, 1207), un],
                 '09-many-places': [nf(SQ, 412, 'R13')] + [nf(RUN, x) for x in (655, 1039, 1207)] + [('new-failure', {'more': 3})],
                 '11-named-test': [('named-test', dict(test='tools/support-tests/test_support_run_loads_queue.php'))], '12-chain-test-not-run': [('chain-test/not-run', dict(test=CT))],
                 '13-stale-copy': [stale], '14-base-not-provable': [('base-not-provable', {})],
                 '15-missing-test': [('missing-tests', dict(test='tools/support-step5-tests/reply_step_requester_account.php'))], '16-resend': [stale],
                 '17-chain-test-fails': [('chain-test/fails', dict(test=CT, check='[approve] the filled gate is approved: Building (or its approve call starts)')),
                                         ('chain-test/fails', dict(test=CT, check=rr.MARKED))],
                 '18-unclassified-new': [('unclassified/new-ticket', dict(ticket_title=Unclassified.TITLE))],
                 '19-unclassified-open': [('unclassified/open-ticket', dict(ticket_title=Unclassified.TITLE, ticket_no=2411))],
                 '20-long-names': [('drop/name', dict(path='app/ui/faq/030-the-directory-get-local/2520-what-happens-when-your-crawler-can-t-confirm-a-business.md', name=long_)),
                                   ('unclaimed', dict(path='app/lib/VerificationPhotoDecoder.php', name=long_))]}
        self.assertGreaterEqual(len(want), 20)
        for sid, rs_ in cases.items():
            with self.subTest(sid):
                rel = r87 if sid.startswith('14') else dict(REL, resend=sid.startswith('16'))
                self.assertEqual(rr.render([dict(f, code=c) for c, f in rs_], rel), want[sid])

    def test_every_code_has_words_a_step_an_owner_and_a_time_and_fits(self):
        self.assertEqual({k for k in next_step.BY_CODE if ', ' not in k}, set(rr.CODES))
        forms = {c.split('/')[0] for c in rr.CODES if c not in rr.FIELDS}
        self.assertEqual(set(rr.FIELDS) - set(rr.CODES), {'in-flight', 'unclassified'})
        self.assertEqual(forms, {'in-flight', 'unclassified'})
        one = lambda c: dict(EVERY, code=c)
        for resend in (False, True):
            rel = dict(REL, resend=resend)
            for a in rr.CODES:
                for t in [rr.render([one(a)], rel)] + [rr.render([one(a), one(b)], rel) for b in rr.CODES if b != a]:
                    self.assertLess(len(t), 3000, a)
                    self.assertEqual(t.split('\n')[-1], REL['key'])
                    self.assertFalse(re.search(r'\{\w+\}', t.replace('{intake}', '')), t)
                    self.assertIn('Time allowed', t)
            self.assertLess(len(rr.render([one(c) for c in rr.CODES], rel)), 3000)

    def test_the_log_never_points_at_a_command_it_does_not_print(self):
        for facts in ({}, EVERY):
            for c in rr.CODES:
                self.assertNotIn('command', '\n'.join(rr.log_lines([dict(facts, code=c)], REL)[1:-1]), c)
        self.assertIn('  in-flight/unread: %s, held by not shown' % RUN, rr.log_lines([{'code': 'in-flight/unread', 'path': RUN}], REL))

    def test_a_very_long_release_name_never_cuts_the_key(self):
        for c in rr.CODES:
            t = rr.render([dict(EVERY, code=c)], dict(REL, stem='x' * 240, resend=True))
            self.assertLess(len(t), 3000)
            self.assertEqual(t.split('\n')[-1], REL['key'])

    def test_a_chain_test_that_stopped_has_its_own_words(self):
        t = rr.render([{'code': 'chain-test/fails', 'test': rr.CHAIN_TEST, 'check': rr.NONE_NAMED}], REL)
        for s in ('New failing check: none named (the test stopped first)', 'correct what stops it', 'If the test stops without the zip too:', 'with and without the zip:\n',
                  'Time allowed for the session manager'):
            self.assertIn(s, t)
        self.assertNotIn('fail on live', t)
        self.assertNotIn('marks', t)

    def test_a_field_that_cannot_be_checked_is_left_out_alone(self):
        t = rr.render([{'code': 'new-failure', 'path': RUN, 'rule': 'R01', 'title': 'T'}], REL)
        self.assertIn('File: %s, line not shown (the command below shows it)' % RUN, t)
        self.assertIn('Site check R01: T', t)
        self.assertNotIn('not shown (the command', rr.render([{'code': 'unclaimed', 'path': RUN}], REL))   # the claim command shows no part
        self.assertIn('not shown (it couldn\'t be checked)', rr.render([{'code': 'claimed'}], REL).replace(rr.BELOW, rr.UNCHECKED))
        self.assertNotIn('UTC', [x for x in rr.render([{'code': 'claimed', 'path': RUN, 'name': 'f'}], REL).split('\n') if x.startswith('Claimed since')][0])

    def test_a_run_too_long_for_the_page_is_not_shown_and_its_command_still_works(self):
        p = 'tools/x-tests/' + 'a' * 60 + '.php'
        t = rr.render([{'code': 'named-test', 'test': p}], REL)
        self.assertIn('Test: not shown', t)
        self.assertIn('--test ' + p, t)


class Source(Case):
    """Every way out of the tools has a code, read from the source, so a new one without a code fails here."""
    clause = 1

    @staticmethod
    def calls(tree, name):
        return [n for n in ast.walk(tree) if isinstance(n, ast.Call) and (getattr(n.func, 'id', '') == name or getattr(n.func, 'attr', '') == name)]

    def test_every_refusal_in_send_py_has_a_code(self):
        tree = ast.parse(open(os.path.join(PA, 'send.py'), encoding='utf-8').read())
        out = []
        for c in self.calls(tree, 'refuse'):
            code = c.args[1] if len(c.args) > 1 else None
            out.append(code.value if isinstance(code, ast.Constant) else getattr(code, 'id', None))
        self.assertGreater(len(out), 20)
        self.assertEqual([c for c in out if c not in rr.FIELDS and c not in ('CODED', 'SESSION_ONLY')], [])
        self.assertEqual(out.count('SESSION_ONLY'), 4)   # --door-only outside the workflow, and --check-only or --check with --door-only (#2540, sm-send-check); a dirty mirror with no worktree at HEAD (sm-preflight-send-drift)
        exits = [n for n in ast.walk(tree) if isinstance(n, ast.Call) and ast.unparse(n.func) == 'sys.exit']
        self.assertEqual(len(exits), 3)   # refuse()'s own, take_claims' (its reasons added just above it), and --check's report (sm-send-check: its reasons added by each refuse it kept)

    def test_every_block_in_zipcheck_py_has_a_code_beside_it(self):
        src = open(os.path.join(PA, 'zipcheck.py'), encoding='utf-8').read()
        final = re.search(r'sys\.exit\(1 if (.+) else 0\)', src).group(1).split(' or ')
        beside = {'blocking': 'new-failure', 'dropped': 'drop/name', 'stale': 'stale-mirror', 'lost': 'stale-copy', 'pending': 'in-flight', 'claimed': 'claimed', 'broken': 'broken-caller',
                  'unclaimed_block': 'unclaimed', 'mig_probs': 'migration', 'defs_bad': 'service-lists', 'faq_bad': 'faq-file'}
        self.assertEqual(set(final), set(beside), 'a new way for the zip check to refuse needs a code')
        added = set(re.findall(r"reasons\.add\('([^']+)'", src))
        self.assertEqual(added, set(beside.values()) | {'drop/faq', 'ticket'})

    def test_every_reason_of_the_door_has_a_code_beside_it(self):
        for f, fn in (('package_gate.py', None), ('send.py', 'map_problems')):
            tree = ast.parse(open(os.path.join(PA, f), encoding='utf-8').read())
            for d in [n for n in tree.body if isinstance(n, ast.FunctionDef) and (n.name == fn or (fn is None and n.name in (
                    'out_of_scope', 'removals', 'missing_tests', 'evidence', 'stale_base', 'runtime_reads')))]:
                says = [n for n in ast.walk(d) if isinstance(n, (ast.Return, ast.IfExp)) and any(isinstance(x, ast.List) and x.elts for x in ast.walk(n))]
                self.assertGreaterEqual(len(self.calls(d, 'add')), len([r for r in says if isinstance(r, ast.Return)]), d.name)
        names = set(re.findall(r'^    found = (.+)$', open(os.path.join(PA, 'package_gate.py'), encoding='utf-8').read(), re.M)[0].replace(' + ', ' ').split(' '))
        self.assertEqual({n.split('(')[0] for n in names if '(' in n}, {'out_of_scope', 'removals', 'missing_tests', 'evidence', 'runtime_reads', 'stale_base'})

    def test_every_code_added_is_known(self):
        for f in ('send.py', 'zipcheck.py', 'package_gate.py', 'rules_check.py'):
            for c in re.findall(r"(?:reasons|why)\.add\('([^']+)'", open(os.path.join(PA, f), encoding='utf-8').read()):
                self.assertIn(c, rr.FIELDS, f)


class Trust(Case):
    """land believes nothing the send job wrote: a PR's test could have written it."""
    clause = 1

    def setUp(self):
        self.w = self.world({RUN: MINE_RUN_TOP}, claims=[claim(OTHER, RUN, ['applyVerify'], HOLDER + '.zip')])
        self.f = rr.Facts(self.w.zip, self.w.mirror, self.w.docs, self.w.head)

    def test_a_forged_marker_says_only_what_main_finds(self):
        put(self.w.dir, {'refused': '\n'.join([json.dumps({'rc': 1, 'started': ago(0)}), json.dumps({'code': 'in-flight', 'path': RUN, 'release': PLANTED, 'session': 'session_' + PLANTED}),
                         json.dumps({'code': 'new-failure', 'path': RUN, 'line': 99999, 'rule': 'R99', 'title': PLANTED}), json.dumps({'code': 'drop/name', 'path': 'app/lib/%s.php' % PLANTED, 'name': PLANTED}),
                         json.dumps({'code': 'named-test', 'test': 'tools/x-tests/%s.php' % PLANTED}), json.dumps({'code': 'stale-mirror', 'sha': 'abcdef1234'}),
                         json.dumps({'code': 'rules', 'map': 'handoffs/%s.json' % PLANTED, 'item': PLANTED}), json.dumps({'code': PLANTED}), PLANTED])})
        self.w.log = self.w.marker = ''
        self.w.land()
        self.assertNotIn(PLANTED, self.w.public())
        self.assertIn('Held by: ' + HOLDER, self.w.record)
        self.assertIn('new-failure', self.w.record)   # the code stays when its facts don't

    def test_oversized_nested_and_unreadable_markers_are_not_classified(self):
        now = NOW
        for bad in ('', 'x' * 500000, '[' * 100000, '{"a":' * 50000, 'null\nnull', '[]\n[]', json.dumps({'code': ['in-flight']}), '\x00\x01'):
            rc, at, reasons = rs.read_marker(bad, now)
            self.assertEqual((rc, at, [r['code'] for r in reasons]), (1, now, ['unclassified']), bad[:20])
        rc, at, _ = rs.read_marker(json.dumps({'rc': 10 ** 9, 'started': '1999-01-01T00:00:00Z'}), now)
        self.assertEqual((rc, at), (1, now))
        self.assertEqual(rs.read_marker(json.dumps({'rc': 1, 'started': '2099-01-01T00:00:00Z'}), now)[1], now)
        self.assertEqual(rs.read_marker(json.dumps({'rc': True, 'started': '2026-12-24T10:00:00'}), now)[:2], (1, now))   # no zone: not a moment

    def damaged(self, how):
        """A release whose release.json reads and whose other file doesn't."""
        w = self.world({RUN: MINE_RUN * 20})
        with zipfile.ZipFile(w.zip, 'w', zipfile.ZIP_DEFLATED) as z:
            z.writestr('release.json', json.dumps(w.plan))
            z.writestr(RUN, MINE_RUN * 20)
        with zipfile.ZipFile(w.zip) as z:
            at = z.getinfo(RUN).header_offset
        with open(w.zip, 'rb') as f:
            b = bytearray(f.read())
        if how == 'damaged':
            i = at + 30 + len(RUN)
            b[i:i + 2] = b'\xff\xff'
        else:   # the encrypted flag, in its own header and in the index
            b[at + 6] |= 1
            b[b.rindex(b'PK\x01\x02') + 8] |= 1
        with open(w.zip, 'wb') as f:
            f.write(bytes(b))
        return w

    def test_a_zip_that_cannot_be_read_is_recorded_once_with_its_key(self):
        """CTO's D1 (move 21596): the send job left no verdict, so the head was sent again every run."""
        for how in ('damaged', 'encrypted'):
            with self.subTest(how):
                w = self.damaged(how)
                self.assertEqual(rr.Facts(w.zip, w.mirror, w.docs).names, {'release.json', RUN})
                self.assertEqual(w.send(), 1)
                self.assertTrue(w.marker, 'the send job left its verdict')
                w.land()
                w.land()
                self.assertEqual(len(w.records), 1)
                self.assertIn('Reason code: ', w.record)
                self.assertTrue(re.fullmatch(r'release-send %s [0-9a-f]{10}' % w.head[:12], w.record.split('\n')[-1]))
                self.assertNotIn(PLANTED, w.public())

    def test_an_error_while_looking_facts_up_never_loses_the_refusal(self):
        def boom(*a, **k):
            raise RuntimeError(PLANTED)
        reasons = [{'code': 'in-flight', 'path': RUN}, {'code': 'claimed', 'path': RUN, 'name': 'onTask'}, {'code': 'unclassified', 'tool': 'send.py'},
                   {'code': 'drop/name', 'path': 'app/lib/%s.php' % PLANTED, 'name': PLANTED}]   # made up: never published, whichever look-up fails
        for name in ('facts_of', 'holders', 'claimed_by', 'tool_ticket', 'rel_of'):
            with self.subTest(name):
                said, real, rec, seen, out = [], getattr(rs, name), rs.record, rs.recorded, io.StringIO()
                # rel_of is asked again without the facts, so it fails only when it is given them
                setattr(rs, name, boom if name != 'rel_of' else lambda h, rc, facts=None: boom() if facts else real(h, rc))
                rs.record, rs.recorded = (lambda *a, **k: said.append(a[2])), (lambda *a, **k: False)
                if name != 'tool_ticket':
                    ticket, rs.tool_ticket = rs.tool_ticket, lambda r, c: {'code': 'unclassified/new-ticket', 'ticket_title': 'T'}
                rs.resolved.__defaults__, keep_d = (rs.DOCS, rs.tool_ticket), rs.resolved.__defaults__
                keep, sys.stdout = sys.stdout, out
                try:
                    rs.record_refusal(self.w.h, self.w.zip, self.w.mirror, 1, NOW, reasons, self.w.docs)
                finally:
                    sys.stdout, rs.record, rs.recorded, rs.resolved.__defaults__ = keep, rec, seen, keep_d
                    if name != 'tool_ticket':
                        rs.tool_ticket = ticket
                    setattr(rs, name, real)
                self.assertEqual(len(said), 1)
                for s in ('(in-flight/', '(claimed)', '(unclassified/', '(drop/name)'):
                    self.assertIn(s, said[0])
                self.assertIn('\nrelease-send ' + self.w.head[:12], said[0])
                self.assertNotIn(PLANTED, said[0] + out.getvalue())

    def test_files_past_the_eight_named_are_still_counted(self):
        """CTO's D2: the count was dropped when in-flight became in-flight/claim."""
        paths = ['app/lib/Held%d.php' % i for i in range(12)]
        w = self.world({p: '<?php\n' for p in paths}, claims=[claim(OTHER, p, ['x'], HOLDER + '.zip') for p in paths])
        reasons = rr.verify(rr.read(''.join(json.dumps({'code': 'in-flight', 'path': p}) + '\n' for p in paths)), rr.Facts(w.zip, w.mirror, w.docs, w.head))
        said = rs.resolved(reasons, w.h, w.zip, NOW, w.docs)
        self.assertEqual({r['code'] for r in said}, {'in-flight/claim'})
        self.assertIn('- and 8 more like these', rr.render(said, REL))
        self.assertIn('12 places', rr.log_lines(said, REL)[0])

    def test_each_fact_is_kept_when_true_and_left_out_when_not(self):
        """A true fact beside a made-up one of the same kind, on a real file: only the made-up one goes (Release & QA's D1, move 21617)."""
        sha = sh('git', 'rev-parse', '--short', 'HEAD', cwd=self.w.mirror)
        lines = len(MINE_RUN_TOP.splitlines())
        for code, base, field, true, false in (
                ('drop/name', {'path': RUN}, 'name', 'applyVerify', 'madeUpName'), ('new-failure', {'path': RUN, 'rule': 'R01'}, 'line', lines, lines + 1),
                ('new-failure', {'path': RUN}, 'rule', 'R01', 'R99'), ('stale-mirror', {}, 'sha', sha, 'abcdef1'), ('removals', {}, 'path', RUN, 'app/lib/MadeUp.php'),
                ('missing-tests', {}, 'test', rr.CHAIN_TEST, 'tools/x-tests/made_up.php'), ('unclassified', {'tool': 'send.py'}, 'function', 'guard', 'madeUp')):
            for v, kept in ((true, True), (false, False)):
                with self.subTest(code=code, field=field, kept=kept):
                    r = dict(base, code=code, **{field: v})
                    self.assertEqual(rr.read(json.dumps(r)), [r], 'its shape is right, so only the look-up can refuse it')
                    self.assertEqual(rr.verify([r], self.f), [r if kept else dict(base, code=code)])

    def test_a_check_name_built_while_the_test_runs_is_held_back(self):
        """C1: only a step and a name that are both words of main's test file are shown."""
        T = dict(code='chain-test/fails', test=rr.CHAIN_TEST)
        got = rr.verify([dict(T, check="[chain r12] the owner's gate opens"), dict(T, check='[approve] got %s' % PLANTED), dict(T, check='[%s] the filled gate is approved' % PLANTED),
                         dict(T, check=PLANTED)], self.f)
        self.assertEqual([r['check'] for r in got], ["[chain r12] the owner's gate opens"] + [rr.MARKED] * 3)

    def test_the_chain_tests_held_back_name_reaches_nothing_public(self):
        """The real pipeline_check, with a php that fails a check it names while it runs."""
        w = self.world({'app/lib/TaskCall.php': '<?php // 2\n'}, live={'sync-app/lib/TaskCall.php': '<?php // 1\n'}, claims=[])
        bin_ = os.path.join(w.t, 'bin')
        put(bin_, {'php': '#!/bin/sh\necho "reasons: $TV_REFUSALS." >> %s/seen\nif grep -q "// 2" "$2/lib/TaskCall.php"; then echo "FAIL  [approve] the filled gate is approved — x %s"; '
                          'echo "FAIL  [approve] built %s"; echo "e2e chain: 0/1 steps pass, 2 checks failed"; exit 1; fi\necho "e2e chain: 1/1 steps pass, 0 checks failed"\nexit 0\n' % (w.t, PLANTED, PLANTED)})
        os.chmod(os.path.join(bin_, 'php'), 0o755)
        self.assertEqual(w.send(PATH=bin_ + os.pathsep + os.environ['PATH']), 1)
        w.land()
        self.assertIn('New failing check: [approve] the filled gate is approved\nNew failing check: not shown (the command below marks it)', w.record)
        self.assertNotIn(PLANTED, w.public())
        with open(os.path.join(w.t, 'seen')) as f:
            self.assertEqual(set(f.read().split('\n')) - {''}, {'reasons: .'})   # the zip's code never learns where its reasons go

    def test_the_service_lists_php_never_learns_where_reasons_go(self):
        """F4: that check runs the zip's own service-defs.php; what it prints stays private."""
        import zipcheck
        app = os.path.join(self.w.t, 'laid')
        put(app, {'lib/service-defs.php': '<?php\n'})
        b = os.path.join(self.w.t, 'bin')
        put(b, {'php': '#!/bin/sh\necho "reasons: $TV_REFUSALS."\nexit 1\n'})
        os.chmod(os.path.join(b, 'php'), 0o755)
        keep = dict(os.environ)
        os.environ.update(TV_REFUSALS=PLANTED, PATH=b + os.pathsep + os.environ['PATH'])
        try:
            said = zipcheck.service_defs_check(self.w.docs, app, ['app/lib/' + sorted(zipcheck.SERVICE_DEFS)[0]])
        finally:
            os.environ.clear()
            os.environ.update(keep)
        self.assertEqual(said, 'reasons: .')

    def test_each_map_item_a_check_can_give_is_known(self):
        import map_check
        m = {'path': [{'kind': 'table', 'name': ' t '}, {'kind': 'x'}, 'no'], 'data': [{'kind': 'file', 'name': 'app/a.php'}, {}, 'no'], 'reuse': ['app/a.php:f'],
             'new': ['app/b.php:g', {'ref': ''}, {'ref': 'app/c.php:h'}], 'done_when': [{'page': '/x'}, 'no']}
        reg = json.load(open(os.path.join(PA, 'check-tools.json'), encoding='utf-8'))
        for mm in (m, {}, []):
            items = {i.strip() for i, _ok, _w in map_check.judge(mm, map_check.Tree(self.w.mirror), reg, self.w.docs)}
            self.assertEqual(items - rr.map_labels(mm), set())
        good = lambda code, item, w=self.w: [r.get('item') for r in rr.verify([{'code': code, 'map': 'handoffs/2393-build.md', 'item': item}], self.f)]
        self.assertEqual((good('rules', 'kinds'), good('rules', 'map'), good('rules', 'R3'), good('rules', 'R999')), (['kinds'], ['map'], ['R3'], [None]))
        self.assertEqual((good('map/item', 'map'), good('map/item', 'map.path')), (['map'], [None]))   # a map that can't be read has one item

    def test_the_cap_loses_no_code_and_counts_the_rest(self):
        text = ''.join(json.dumps({'code': c, 'path': 'app/x%d.php' % i}) + '\n' for c in ('out-of-scope', 'removals', 'stale-base', 'migration', 'not-site-path', 'data-reason') for i in range(50))
        got = rr.read(text + json.dumps({'code': 'no-tests'}))
        self.assertEqual(len([r for r in got if 'more' not in r and r['code'] == 'out-of-scope']), rr.PLACES)
        self.assertEqual({r['code']: r['more'] for r in got if 'more' in r}['out-of-scope'], 50 - rr.PLACES)
        self.assertIn({'code': 'no-tests'}, got)
        self.assertEqual(rr.read(rr.dump(got)), got)   # land reads back what send wrote


class Rerun(Case):
    """Change 5: donewhen.py tests --test runs a refused test as the release check does, and does nothing else (moves 21548, 21559, 21570)."""
    clause = 1
    LIB = 'app/lib/TaskCall.php'

    def bin(self, w, php):
        d = os.path.join(w.t, 'bin')
        put(d, {'php': '#!/bin/sh\n' + php})
        os.chmod(os.path.join(d, 'php'), 0o755)
        return d + os.pathsep + os.environ['PATH']

    def run_it(self, w, *tests, args=(), **env):
        e = {k: v for k, v in os.environ.items() if not re.match(r'GITHUB_|TV_|DB_|MYSQL_|BENCH_', k)}
        e.update(env)
        p = subprocess.run([sys.executable, os.path.join(w.docs, 'tools', 'page-audit', 'donewhen.py'), 'tests', '--zip', w.zip, '--mirror', w.mirror]
                           + [x for t in tests for x in ('--test', t)] + list(args), cwd=w.docs, env=e, capture_output=True, text=True)
        return p.returncode, p.stdout + p.stderr

    def chained(self, body, live='1', **k):
        w = self.world({self.LIB: '<?php // %s\n' % body}, live={'sync-app/lib/TaskCall.php': '<?php // %s\n' % live}, **k)
        return w

    PHP = ('f="$2/lib/TaskCall.php"\nif grep -q "// live-red" "$f"; then echo "FAIL  [approve] the filled gate is approved — x"; echo "e2e chain: 0/1 steps pass, 1 check failed"; exit 1; fi\n'
           'if grep -q "// both" "$f"; then echo "FAIL  [approve] the filled gate is approved — x"; echo "FAIL  [verify] mine — y"; echo "e2e chain: 0/2 steps pass, 2 checks failed"; exit 1; fi\n'
           'if grep -q "// stop" "$f"; then echo "Fatal"; exit 255; fi\necho "e2e chain: 1/1 steps pass, 0 checks failed"; exit 0\n')

    def agree(self, w, path, want):
        """The command's result and send.py's pipeline_check on the same zip."""
        rc, out = self.run_it(w, rr.CHAIN_TEST, PATH=path)
        code = ("import sys; sys.path.insert(0, 'tools/page-audit'); import send; r = send.pipeline_check(sys.argv[1], sys.argv[2]); print('WHY:' + r)")
        told = os.path.join(w.t, 'told')
        p = subprocess.run([sys.executable, '-c', code, w.zip, w.mirror], cwd=w.docs, env=dict(os.environ, PATH=path, TV_REFUSALS=told), capture_output=True, text=True)
        self.reasons = []
        if os.path.exists(told):
            with open(told) as f:
                self.reasons = rr.read(f.read())
        why = p.stdout.split('WHY:')[-1].strip()
        self.assertEqual(rc, want, out)
        self.assertEqual(bool(why), want != 0, why)
        return out, why

    def test_the_chain_test_gives_the_checks_answer(self):
        w = self.chained('fine')
        path = self.bin(w, self.PHP)
        out, _ = self.agree(w, path, 0)
        self.assertIn('  passes\n', out)
        out, _ = self.agree(self.chained('live-red', live='live-red'), path, 0)
        self.assertIn('every check that fails here fails on live without the zip too', out)
        out, why = self.agree(self.chained('both', live='live-red'), path, 1)
        self.assertIn('\n' + donewhen.NEW_CHECK + 'FAIL  [verify] mine', out)
        self.assertIn('\nFAIL  [approve] the filled gate', out)   # it fails on live too, so it isn't marked
        self.assertIn('new with this zip: [verify] mine', why)
        self.assertNotIn('[approve]', why)
        out, _ = self.agree(self.chained('stop'), path, 1)
        self.assertIn('the test stopped before its last line, with the zip only', out)
        out, why = self.agree(self.chained('stop', live='stop'), path, 2)   # #2423: nothing shows the zip is the cause
        self.assertIn('could not run here: on live without this zip it stops before its first check (exit 255)', out)
        self.assertEqual({x['code'] for x in self.reasons}, {'chain-test/not-run'})
        out, _ = self.agree(self.chained('stop', live='live-red'), path, 1)
        self.assertIn('with the zip only', out)
        self.assertIn('Without the zip the test runs on, and 1 of its checks fail on live', out)

    def test_a_test_that_could_not_run_is_never_a_pass(self):
        w = self.chained('fine')
        only = os.path.join(w.t, 'nophp')
        os.makedirs(only)
        for x in ('git', 'python3'):
            os.symlink(shutil.which(x), os.path.join(only, x))
        out, why = self.agree(w, only, 2)
        self.assertIn('  could not run here: ', out)
        self.assertNotIn('it touches the pipeline', out)
        self.assertIn('could not run', why)

    def test_the_check_itself_never_uses_a_database_on_another_machine(self):
        w = self.chained('fine')
        seen = os.path.join(w.t, 'ran')
        code = "import sys; sys.path.insert(0, 'tools/page-audit'); import send; print('WHY:' + send.pipeline_check(sys.argv[1], sys.argv[2]))"
        for db in ({'DB_HOST': 'db.example.com'}, {'DB_DATABASE': 'x'}):
            e = {k: v for k, v in os.environ.items() if not re.match(r'DB_|MYSQL_|BENCH_', k)}
            p = subprocess.run([sys.executable, '-c', code, w.zip, w.mirror], cwd=w.docs, env=dict(e, PATH=self.bin(w, 'touch %s\n' % seen), TV_REFUSALS=os.path.join(w.t, 'told'), **db),
                               capture_output=True, text=True)
            self.assertIn('could not run: ', p.stdout, p.stderr)
        self.assertFalse(os.path.exists(seen))
        with open(os.path.join(w.t, 'told')) as f:
            self.assertEqual({r['code'] for r in rr.read(f.read())}, {'chain-test/not-run'})

    def test_a_named_test_can_use_git_in_a_session(self):
        """Release & QA's D2: a session sets git up by variables, and half of them were dropped as if they were secrets."""
        w = self.world({RUN: MINE_RUN})
        t = 'tools/x-tests/git_test.py'
        put(w.docs, {t: "import subprocess, sys\nsys.exit(subprocess.run(['git', 'log', '-1'], stdout=subprocess.DEVNULL).returncode)\n"})
        rc, out = self.run_it(w, t, GIT_CONFIG_COUNT='1', GIT_CONFIG_KEY_0='x.y', GIT_CONFIG_VALUE_0=PLANTED)
        self.assertEqual(rc, 0, out)
        self.assertFalse([k for k in donewhen.test_env({'GIT_CONFIG_COUNT': '1', 'GIT_CONFIG_KEY_0': 'a', 'GIT_CONFIG_VALUE_0': 'b'}, '/x/app') if k.startswith('GIT_')])

    def test_no_pipeline_file_means_the_check_never_ran_it(self):
        w = self.world({RUN: MINE_RUN})
        rc, out = self.run_it(w, rr.CHAIN_TEST)
        self.assertEqual(rc, 2)
        self.assertIn('the zip touches no pipeline file, so the release check does not run this test for it', out)

    def test_a_named_test_gives_guards_answer(self):
        t = 'tools/x-tests/one_test.py'
        for body, want in (("import os, sys\nassert os.path.isfile(os.path.join(os.environ['TV_APP'], 'lib', 'SupportRun.php'))\n", 0), ("print('why %s')\nraise SystemExit(1)\n" % PLANTED, 1)):
            with self.subTest(want):
                w = self.world({RUN: MINE_RUN})
                put(w.docs, {t: body})
                rc, out = self.run_it(w, t)
                same = donewhen.run_tests([{'test': t, 'what': ''}], w.mirror, w.zip, docs=w.docs)[0]
                self.assertEqual((rc, same['ok']), (want, want == 0), out)
                self.assertEqual('why ' + PLANTED in out, want == 1)   # a session sees the output; no public place does
                self.assertIn("Don't put it in a ticket", out)

    def test_the_exact_line_a_record_prints_runs(self):
        """Release & QA's first: the command as a refused release's record gives it, run through a shell, with only the mirror's folder filled in."""
        a, b = 'tools/x-tests/one_test.py', 'tools/x-tests/two_test.py'
        for tests, code in (((a,), 'named-test'), ((a, b), 'named-test'), ((rr.CHAIN_TEST,), 'chain-test/fails')):
            with self.subTest(tests=tests):
                w = self.chained('both')
                put(w.docs, {a: 'raise SystemExit(1)\n', b: 'raise SystemExit(1)\n'})
                os.makedirs(os.path.join(w.docs, 'releases', 'handover'))
                shutil.copyfile(w.zip, os.path.join(w.docs, 'releases', 'handover', STEM + '.zip'))
                record = rr.render([dict(code=code, test=t, check='[verify] mine') for t in tests], REL)
                line = [x for x in record.split('\n') if 'donewhen.py tests' in x]
                self.assertEqual(len(line), 1, record)
                e = {k: v for k, v in os.environ.items() if not re.match(r'GITHUB_|TV_|DB_|MYSQL_|BENCH_', k)}
                p = subprocess.run(['sh', '-c', line[0].replace('<mirror folder>', w.mirror)], cwd=w.docs, env=dict(e, PATH=self.bin(w, self.PHP)), capture_output=True, text=True)
                last = p.stdout.split('== Result')[-1]
                self.assertEqual(p.returncode, 1, p.stdout + p.stderr)
                for t in tests:
                    self.assertIn(t, last)

    def test_the_chain_test_named_as_a_releases_own_test_gives_both_answers(self):
        w = self.chained('live-red', live='live-red', plan={'tests': [rr.CHAIN_TEST], 'done_when': [{'test': rr.CHAIN_TEST, 'what': 'x'}], 'no_tests_reason': None})
        rc, out = self.run_it(w, rr.CHAIN_TEST, PATH=self.bin(w, self.PHP))
        self.assertIn('Chain check: %s\n  passes' % rr.CHAIN_TEST, out)
        self.assertIn("Named test, the zip's own check: %s\n  fails" % rr.CHAIN_TEST, out)   # that check has no run without the zip
        self.assertEqual(rc, 1)

    def test_every_new_check_is_marked_however_far_up_it_failed(self):
        w = self.chained('far')
        php = 'if grep -q "// far" "$2/lib/TaskCall.php"; then echo "FAIL  [approve] the filled gate is approved — x"; i=0; while [ $i -lt 400 ]; do echo "PASS  a line of output"; i=$((i+1)); done; echo "FAIL  [verify] mine — y"; echo "e2e chain: 0/2 steps pass, 2 checks failed"; exit 1; fi\necho "e2e chain: 1/1 steps pass, 0 checks failed"\nexit 0\n'
        out, _ = self.agree(w, self.bin(w, php), 1)
        want = ['[approve] the filled gate is approved', '[verify] mine']
        self.assertEqual(re.findall(r'^New failing check: FAIL  (.+?) — ', out, re.M), want)
        self.assertEqual(re.findall(r'^  New failing check: (.+)$', out.split('== Result')[1], re.M), want)
        self.assertEqual([x['check'] for x in self.reasons], want)   # the record's list is the marked list

    def test_a_missing_module_is_said_of_this_machine(self):
        w = self.world({RUN: MINE_RUN})
        t = 'tools/x-tests/mod_test.py'
        put(w.docs, {t: 'import not_here_2397\n'})
        rc, out = self.run_it(w, t)
        self.assertEqual(rc, 2, out)
        self.assertEqual(out.count('could not run here: not_here_2397 is not installed on this machine'), 2, out)
        self.assertNotIn('in the release check', out)

    def test_a_test_stopped_for_time_says_it_has_no_output(self):
        w = self.world({RUN: MINE_RUN})
        t = 'tools/x-tests/slow_test.py'
        put(w.docs, {t: 'import time\nprint("%s", flush=True)\ntime.sleep(30)\n' % PLANTED})
        p = os.path.join(w.docs, 'tools', 'page-audit', 'donewhen.py')
        s = open(p, encoding='utf-8').read()
        self.assertEqual(s.count('timeout=120'), 1)
        put(w.docs, {'tools/page-audit/donewhen.py': s.replace('timeout=120', 'timeout=1')})   # this copy only
        rc, out = self.run_it(w, t)
        self.assertEqual(rc, 1, out)
        self.assertIn('The check keeps no output of a test it stops', out)
        self.assertIn('Note: donewhen.py differs from main.', out)

    def test_a_map_lays_the_files_out_as_the_check_does(self):
        m, t = 'app/migrations/2026-12-24_x.sql', 'tools/x-tests/mig_test.py'
        for plan, want in (({}, 0), ({'map': 'handoffs/2393-map.json'}, 1)):
            w = self.world({RUN: MINE_RUN, m: 'SELECT 1;'}, plan)
            put(w.docs, {t: "import os, sys\nsys.exit(0 if os.path.isfile(os.path.join(sys.argv[1], 'migrations', '2026-12-24_x.sql')) else 1)\n"})
            self.assertEqual(self.run_it(w, t)[0], want)

    def test_it_is_refused_before_anything_runs(self):
        w = self.chained('fine')
        seen = os.path.join(w.t, 'ran')
        path = self.bin(w, 'touch %s\n' % seen)
        t = rr.CHAIN_TEST
        put(w.docs, {'tools/page-audit/a.php': 'x', 'tools/x-tests/a.sh': 'x'})
        os.symlink('/etc/passwd', os.path.join(w.docs, 'tools', 'x-tests', 'l.php'))
        for tests, args, env, says in (([t], (), {'GITHUB_ACTIONS': 'true'}, 'this log is public'), ([t], (), {'DB_HOST': 'db.example.com'}, 'loopback only'),
                                       ([t], (), {'DB_DATABASE': 'x'}, 'DB_HOST is not set'), ([t], (), {'MYSQL_TEST_DSN': 'mysql:host=10.0.0.5;dbname=x'}, 'loopback only'),
                                       (['tools/x-tests/../page-audit/a.php'], (), {}, 'is not a test file'), (['tools/page-audit/a.php'], (), {}, 'is not a test file'),
                                       (['/etc/passwd'], (), {}, 'is not a test file'), (['tools/x-tests/a.sh'], (), {}, 'is not a test file'), (['tools/x-tests/l.php'], (), {}, 'is not a test file'),
                                       (['tools/x-tests/none.php'], (), {}, "isn't in this checkout"), ([t], ('--out', os.path.join(w.t, 'o')), {}, 'writes no file')):
            with self.subTest(says=says, tests=tests):
                rc, out = self.run_it(w, *tests, args=args, PATH=path, **env)
                self.assertEqual(rc, 2, out)
                self.assertIn('Refused (nothing was run): ', out)
                self.assertIn(says, out)
        self.assertFalse(os.path.exists(seen))

    def test_no_token_reaches_a_test_and_nothing_is_left_changed(self):
        w = self.chained('fine')
        path = self.bin(w, 'env > %s/env\necho "e2e chain: 1/1 steps pass, 0 checks failed"\nexit 0\n' % w.t)
        state = lambda: [sh('git', 'status', '--porcelain', '--ignored', cwd=d) + sh('git', 'rev-parse', 'HEAD', cwd=d) for d in (w.docs, w.mirror)]
        before = state()
        rc, out = self.run_it(w, rr.CHAIN_TEST, PATH=path, PYTHONDONTWRITEBYTECODE='1', GH_TOKEN=PLANTED, GITHUB_TOKEN=PLANTED, AWS_SECRET_ACCESS_KEY=PLANTED, TV_REFUSALS=PLANTED)
        self.assertEqual(rc, 0, out)
        with open(os.path.join(w.t, 'env')) as f:
            self.assertNotIn(PLANTED, f.read())
        self.assertEqual(state(), before)

    def test_send_py_and_the_claims_are_never_loaded(self):
        code = ("import sys, types; sys.path.insert(0, 'tools/page-audit'); import donewhen; donewhen.rerun(types.SimpleNamespace(test=['tools/x-tests/a.php'], zip=sys.argv[1], mirror=sys.argv[2], "
                "out='', expected='')); print('LOADED', sorted({'send', 'zipcheck'} & set(sys.modules)))")
        w = self.world({RUN: MINE_RUN})
        put(w.docs, {'tools/x-tests/a.php': '<?php\n'})
        e = {k: v for k, v in os.environ.items() if not re.match(r'GITHUB_|DB_|MYSQL_|BENCH_', k)}
        p = subprocess.run([sys.executable, '-c', code, w.zip, w.mirror], cwd=w.docs, env=e, capture_output=True, text=True)
        self.assertIn('LOADED []', p.stdout, p.stderr)

    def test_the_release_checks_own_use_is_unchanged(self):
        """beforeafter.yml: --expected and --out, exit 0 whatever the tests say."""
        w = self.world({RUN: MINE_RUN})
        t, o = 'tools/x-tests/red_test.py', os.path.join(w.t, 'ba-tests.json')
        put(w.docs, {t: 'raise SystemExit(1)\n', 'exp.json': {'done_tests': [{'test': t, 'what': 'x'}]}})
        for exp, n in (('exp.json', 1), ('none.json', 0)):
            p = subprocess.run([sys.executable, 'tools/page-audit/donewhen.py', 'tests', '--expected', exp, '--mirror', w.mirror, '--zip', w.zip, '--out', o], cwd=w.docs,
                               env=dict(os.environ, GITHUB_ACTIONS='true'), capture_output=True, text=True)
            self.assertEqual(p.returncode, 0, p.stderr)
            self.assertEqual([r['ok'] for r in json.load(open(o))], [False] * n)
            self.assertEqual(p.stdout.strip(), '%d named test(s): 0 passed, 0 could not run here' % n)


CLAUSES = {1: "a refused handover's record states each reason with no file line", 2: "the replayed #2393 in-flight case names #2387's claim",
           3: 'an unknown reason reads "reason not classified" and opens a ticket'}


class Result(unittest.TextTestResult):
    bad, ran = set(), set()

    def startTest(self, t):
        super().startTest(t)
        self.ran.add(t.clause)

    def _fail(self, t):
        self.bad.add(getattr(t, 'clause', getattr(getattr(t, 'test_case', None), 'clause', 0)))

    def addError(self, t, e):
        super().addError(t, e)
        self._fail(t)

    def addFailure(self, t, e):
        super().addFailure(t, e)
        self._fail(t)

    def addSubTest(self, t, s, e):
        super().addSubTest(t, s, e)
        if e:
            self._fail(t)


def names(suite):
    for t in suite:
        yield from names(t) if isinstance(t, unittest.TestSuite) else ['.'.join(t.id().split('.')[-2:])]


PARTS = 4


def in_parts(every):
    """The suite in PARTS processes at once, so the release check's 120 seconds hold on a slower machine: (exit code, clauses run, clauses failed)."""
    ps = [subprocess.Popen([sys.executable, os.path.abspath(__file__)], env=dict(os.environ, RR_ONLY=' '.join(every[i::PARTS])), stdout=subprocess.PIPE,
                           stderr=subprocess.STDOUT, text=True) for i in range(PARTS)]
    said, end = [], time.time() + PART_LIMIT
    for i, p in enumerate(ps):
        try:
            said.append(p.communicate(timeout=max(1, end - time.time()))[0])
        except subprocess.TimeoutExpired:
            p.kill()
            said.append((p.communicate()[0] or '') + '\nPart %d of %d stopped: it ran past %d s' % (i + 1, PARTS, PART_LIMIT))
    for p, text in zip(ps, said):
        print(re.sub(r'^(?:PASS|FAIL)  refusal_reasons_test: .*\n?', '', text, flags=re.M).strip())
    ran = sum(int(n) for text in said for n in re.findall(r'^Ran (\d+) tests?', text, re.M))
    print('In all: %d of %d tests ran' % (ran, len(every)))
    got = lambda word: {n for n, words in CLAUSES.items() if any('%s  refusal_reasons_test: %s' % (word, words) in text for text in said)}
    whole = ran == len(every) and not any(p.returncode for p in ps)
    return 0 if whole else 1, got('PASS') | got('FAIL'), got('FAIL') if ran == len(every) else set(CLAUSES)   # a part that died fails them all


if __name__ == '__main__':
    # donewhen.run_tests calls a test with the app's folder as an argument, so the arguments aren't unittest's; RR_ONLY names the tests to run
    if os.environ.get('RR_ONLY'):
        r = unittest.main(argv=sys.argv[:1] + os.environ['RR_ONLY'].split(), exit=False, testRunner=unittest.TextTestRunner(resultclass=Result)).result
        code, ran, bad = 0 if r.wasSuccessful() else 1, Result.ran, set(CLAUSES) if 0 in Result.bad else Result.bad
    else:
        code, ran, bad = in_parts(list(names(unittest.defaultTestLoader.loadTestsFromModule(sys.modules['__main__']))))
    sys.stderr.flush()
    for n, words in CLAUSES.items():
        if n in ran:
            print('%s  refusal_reasons_test: %s' % ('FAIL' if n in bad else 'PASS', words))
    sys.exit(code)
