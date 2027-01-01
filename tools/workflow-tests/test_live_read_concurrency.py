#!/usr/bin/env python3
"""tools/workflow-tests/test_live_read_concurrency.py — sm-liveread-concurrency (support move 3533, the CTO's ruling).

live-read.yml's concurrency group, read from the workflow and evaluated for every read kind its `read` input offers:
  - started by hand (call empty): the group is live-read-<run id>, one per run, so by-hand reads never cancel or hold each other;
  - a verify call (call set): the group is live-read-<call>, the call's own, as #2067 r5 set it;
  - cancel-in-progress stays false; the sealed upload (LIVE_READ_KEY), its always() and the words-free to_log input are unchanged.
The sign-in lockout (incident 2027-01-01 16:41: parallel reads each signed in afresh and tripped the site's "Too many tries"):
  - one "Sign in (one run at a time)" step before the read: it waits its turn behind earlier runs' sign-in steps (live-read-turn.mjs,
    actions: read), keeps the signed-in state in the runner's temp folder (never in the sealed artifact), and the read step uses it;
  - the site's throttle answers are read for their wait (check-kit.mjs throttleWait), waited out with a bounded back-off, and past the
    bound the log says one CHECK FAIL sign-in throttled line; staffIn stops trying once the site says it (each try is another failure).
  python3 tools/workflow-tests/test_live_read_concurrency.py   (exit 0: every check passed)
"""
import datetime
import json
import os
import re
import shutil
import subprocess
import sys
import unittest

import yaml

DOCS = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
WF = os.path.join(DOCS, '.github', 'workflows', 'live-read.yml')
PA = os.path.join(DOCS, 'tools', 'page-audit')
NODE = shutil.which('node')


def text(path):
    with open(path) as f:
        return f.read()


def node(js):
    """Runs an ES module snippet in tools/page-audit (no browser, no network); returns its printed JSON."""
    r = subprocess.run([NODE, '--input-type=module', '-e', js], cwd=PA, capture_output=True, text=True, timeout=60,
                       env={**os.environ, 'CHECK_ACCOUNTS': ''})
    if r.returncode != 0:
        raise AssertionError('node failed: ' + r.stderr[-800:])
    return json.loads(r.stdout.strip().splitlines()[-1])


def load():
    with open(WF) as f:
        d = yaml.safe_load(f)
    d['on'] = d.get('on', d.get(True))  # YAML 1.1 reads the key `on` as True
    return d


TOK = re.compile(r"\s*(?:(?P<s>'(?:[^']|'')*')|(?P<op>&&|\|\||==|!=|\(|\)|,)|(?P<id>[A-Za-z_][\w.\-]*)|(?P<num>\d+))")


def tokens(expr):
    out, i = [], 0
    expr = expr.strip()
    while i < len(expr):
        m = TOK.match(expr, i)
        if not m or m.end() == i:
            raise ValueError('cannot read the expression at: ' + expr[i:])
        i = m.end()
        k = m.lastgroup
        out.append((k, m.group(k)))
    return out


def evaluate(expr, ctx):
    """A small GitHub expression reader: '…', numbers, a.b.c references, format(), ==, !=, &&, ||, brackets."""
    t = tokens(expr)
    pos = [0]

    def peek():
        return t[pos[0]] if pos[0] < len(t) else (None, None)

    def take():
        pos[0] += 1
        return t[pos[0] - 1]

    def primary():
        k, v = take()
        if k == 's':
            return v[1:-1].replace("''", "'")
        if k == 'num':
            return v
        if v == '(':
            r = orx()
            assert take()[1] == ')'
            return r
        if k == 'id':
            if peek()[1] == '(':
                take()
                args = []
                while peek()[1] != ')':
                    args.append(orx())
                    if peek()[1] == ',':
                        take()
                take()
                assert v == 'format', v
                return re.sub(r'\{(\d+)\}', lambda m: str(args[1 + int(m.group(1))]), args[0])
            cur = ctx
            for part in v.split('.'):
                cur = cur.get(part, '') if isinstance(cur, dict) else ''
            return cur
        raise ValueError('unexpected ' + str(v))

    def cmp():
        a = primary()
        while peek()[1] in ('==', '!='):
            op = take()[1]
            b = primary()
            a = (str(a).lower() == str(b).lower()) if op == '==' else (str(a).lower() != str(b).lower())
        return a

    def andx():
        a = cmp()
        while peek()[1] == '&&':
            take()
            b = cmp()
            a = b if a else a
        return a

    def orx():
        a = andx()
        while peek()[1] == '||':
            take()
            b = andx()
            a = a if a else b
        return a

    r = orx()
    assert pos[0] == len(t), 'trailing tokens'
    return r


def group_expr(d):
    g = d['concurrency']['group']
    m = re.fullmatch(r'\$\{\{(.*)\}\}', g.strip(), re.S)
    assert m, 'the group is one ${{ }} expression'
    return m.group(1)


class LiveReadConcurrency(unittest.TestCase):
    def setUp(self):
        self.d = load()
        self.kinds = self.d['on']['workflow_dispatch']['inputs']['read']['options']
        self.expr = group_expr(self.d)

    def group(self, read, call='', run_id='53140000001'):
        return evaluate(self.expr, {'inputs': {'read': read, 'call': call}, 'github': {'run_id': run_id}})

    def test_kinds_listed(self):
        for k in ('support', 'rows', 'site-share', 'queue', 'meta', 'verify'):
            self.assertIn(k, self.kinds)

    def test_by_hand_reads_own_group(self):
        for k in self.kinds:
            a, b = self.group(k, run_id='101'), self.group(k, run_id='102')
            self.assertEqual(a, 'live-read-101', k)
            self.assertNotEqual(a, b, k + ': two by-hand runs must not share a group')
            self.assertNotEqual(a, 'live-read', k)

    def test_verify_call_keeps_its_group(self):
        for k in self.kinds:
            self.assertEqual(self.group(k, call='st-2619-270101092509', run_id='101'), 'live-read-st-2619-270101092509', k)
            self.assertEqual(self.group(k, call='c1', run_id='101'), self.group(k, call='c1', run_id='999'), k)

    def test_no_cancel(self):
        self.assertIs(self.d['concurrency']['cancel-in-progress'], False)
        for job in self.d['jobs'].values():
            self.assertNotIn('concurrency', job)

    def test_sealed_and_words_free_kept(self):
        steps = self.d['jobs']['read']['steps']
        up = [s for s in steps if s.get('uses') == './.github/actions/sealed-upload']
        self.assertEqual(len(up), 1)
        self.assertEqual(up[0]['if'], 'always()')
        self.assertEqual(up[0]['with']['key'], '${{ secrets.LIVE_READ_KEY }}')
        self.assertEqual(up[0]['with']['retention-days'], 1)
        self.assertFalse([s for s in steps if s.get('uses', '').startswith('actions/upload-artifact')])
        self.assertIn('Prints nothing', self.d['on']['workflow_dispatch']['inputs']['to_log']['description'])

    # --- the sign-in lockout (incident 2027-01-01 16:41) ---
    def steps(self):
        return self.d['jobs']['read']['steps']

    def step(self, name):
        m = [s for s in self.steps() if s.get('name') == name]
        self.assertEqual(len(m), 1, name)
        return m[0]

    def test_signin_step_before_read(self):
        names = [s.get('name') for s in self.steps()]
        si, rd = names.index('Sign in (one run at a time)'), names.index('Read the pages (read-only)')
        self.assertEqual(si + 1, rd, 'the sign-in is the step right before the read')
        sign, read = self.step('Sign in (one run at a time)'), self.step('Read the pages (read-only)')
        self.assertEqual(sign['if'], read['if'], 'the sign-in runs for exactly the reads that read pages')
        self.assertEqual(sign['run'], 'node tools/page-audit/live-read-signin.mjs')
        self.assertEqual(sign['env']['SIGNED_IN'], read['env']['SIGNED_IN'])
        self.assertTrue(sign['env']['SIGNED_IN'].startswith('${{ runner.temp }}/'), 'the state stays in the runner temp folder')
        self.assertEqual(sign['env']['GITHUB_TOKEN'], '${{ github.token }}')
        for k in ('READ', 'AS', 'DW_PAGES', 'CHECK_ACCOUNTS'):
            self.assertEqual(sign['env'][k], read['env'][k], k)
        self.assertLessEqual(int(sign['env']['TURN_MAX_S']) + int(sign['env']['WAIT_MAX_S']) + 300,
                             self.d['jobs']['read']['timeout-minutes'] * 60, 'the job outlives the bounded waits')

    def test_state_never_uploaded(self):
        up = [s for s in self.steps() if s.get('uses') == './.github/actions/sealed-upload'][0]
        self.assertEqual(up['with']['path'], 'live-read/')
        self.assertNotIn('live-read-signin', up['with']['path'])
        self.assertEqual(self.step('Read the pages (read-only)')['env']['OUT'], 'live-read')

    def test_permissions_read_only(self):
        self.assertEqual(self.d['permissions'], {'contents': 'read', 'actions': 'read'})

    @unittest.skipUnless(NODE, 'node is needed for the sign-in checks')
    def test_throttle_wait_read(self):
        r = node("""import { throttleWait, LOCK_S } from './check-kit.mjs';
const now = new Date(Date.UTC(2027, 0, 1, 16, 45, 10));
console.log(JSON.stringify({ lock: LOCK_S,
  wait: throttleWait('Too many tries. Wait 3 minute(s) and try again.', now),
  after: throttleWait('Too many tries. Try again after 4:57 pm, or ask an owner.', now),
  otherzone: throttleWait('Too many tries. Try again after 9:57 am, or ask an owner.', now),
  later: throttleWait('Too many tries. Try again later.', now),
  none: throttleWait("That code doesn't match.", now), empty: throttleWait('', now) }));""")
        self.assertEqual(r['lock'], 900)
        self.assertEqual(r['wait'], 180)
        self.assertEqual(r['after'], 11 * 60 + 50 + 60)
        self.assertEqual(r['otherzone'], 900, 'a time past the lock length is another zone: the lock length')
        self.assertEqual(r['later'], 900)
        self.assertEqual(r['none'], 0)
        self.assertEqual(r['empty'], 0)

    @unittest.skipUnless(NODE, 'node is needed for the sign-in checks')
    def test_backoff_bounded(self):
        r = node("""import { backoff } from './live-read-turn.mjs';
console.log(JSON.stringify([backoff(180, 1, 0, 1080), backoff(180, 2, 195, 1080), backoff(180, 3, 405, 1080),
  backoff(180, 4, 645, 1080), backoff(900, 1, 0, 1080), backoff(900, 2, 915, 1080), backoff(2000, 1, 0, 1080)]));""")
        self.assertEqual(r[:3], [195, 210, 240], 'the stated time and a growing margin')
        self.assertIsNone(r[3], 'at most 3 tries')
        self.assertEqual(r[4], 915, 'a whole 15-minute lock is waited out once')
        self.assertIsNone(r[5], 'never past the budget')
        self.assertIsNone(r[6])

    @unittest.skipUnless(NODE, 'node is needed for the sign-in checks')
    def test_turn_order(self):
        """Four reads started together (16:40-16:46's burst): each waits only for the smaller run ids still signing in."""
        r = node("""import { blockers, lastStep, SIGNIN_STEP } from './live-read-turn.mjs';
const run = (id, t = 'Live read support ') => ({ id, status: 'in_progress', display_title: t });
const job = (st, steps) => [{ name: 'read', status: st, steps }];
const signing = job('in_progress', [{ name: 'Set up job', status: 'completed' }, { name: SIGNIN_STEP, status: 'in_progress' }]);
const before = job('in_progress', [{ name: 'Set up job', status: 'in_progress' }]);
const done = job('in_progress', [{ name: SIGNIN_STEP, status: 'completed', completed_at: '2027-01-01T16:46:50Z' }, { name: 'Read the pages (read-only)', status: 'in_progress' }]);
const runs = [run(101), run(102), run(103), run(104), run(99, 'Live read report '), { id: 98, status: 'completed', display_title: 'Live read rows ' }];
const J = { 101: done, 102: signing, 103: before, 104: before };
const of = async (id) => J[id] || [];
const out = {};
for (const me of [101, 102, 103, 104]) out[me] = (await blockers(runs, of, me)).map((b) => [b.id, b.why]);
out.queued = (await blockers([run(201), run(202)], async () => [], 202)).map((b) => [b.id, b.why]);
out.finished = (await blockers([run(301), run(302)], async () => job('completed', []), 302)).length;
out.step = lastStep([done, signing]);
console.log(JSON.stringify(out));""")
        self.assertEqual(r['101'], [], 'the first run signs in at once; a report read and finished runs never hold anyone')
        self.assertEqual(r['102'], [], '101 finished its sign-in: 102 goes while 101 is still reading (the reads stay parallel)')
        self.assertEqual(r['103'], [[102, 'signing in']])
        self.assertEqual(r['104'], [[102, 'signing in'], [103, 'before its sign-in']])
        self.assertEqual(r['queued'], [[201, 'not started']])
        self.assertEqual(r['finished'], 0)
        at = datetime.datetime(2027, 1, 1, 16, 46, 50, tzinfo=datetime.timezone.utc).timestamp()
        self.assertEqual(r['step'], int(at) // 30, 'the earlier sign-in\'s last two-step step, never reused')

    @unittest.skipUnless(NODE, 'node is needed for the sign-in checks')
    def test_wait_turn_bounded(self):
        r = node("""import { waitTurn, SIGNIN_STEP } from './live-read-turn.mjs';
const log = () => {};
let n = 0;
const clears = { runs: async () => [{ id: 1, status: 'in_progress', display_title: 'Live read rows ' }],
  jobs: async () => [{ name: 'read', status: 'in_progress', steps: [{ name: SIGNIN_STEP, status: ++n > 1 ? 'completed' : 'in_progress' }] }] };
const a = await waitTurn({ myId: 2, gh: clears, maxS: 60, log });
const stuck = { runs: clears.runs, jobs: async () => [{ name: 'read', status: 'in_progress', steps: [] }] };
const b = await waitTurn({ myId: 2, gh: stuck, maxS: 0, log });
const broken = { runs: async () => { throw new Error('GitHub API /x answered HTTP 403'); }, jobs: async () => [] };
const c = await waitTurn({ myId: 2, gh: broken, maxS: 60, log });
console.log(JSON.stringify({ a: a.ok, aw: a.waited, b: b.ok, bAhead: b.ahead.length, c: c.ok }));""")
        self.assertTrue(r['a'])
        self.assertGreaterEqual(r['aw'], 14, 'it waited for the earlier sign-in to end')
        self.assertFalse(r['b'], 'past its bound the turn is not taken')
        self.assertEqual(r['bAhead'], 1)
        self.assertTrue(r['c'], 'an unreadable API never blocks the read (the throttle back-off still guards)')

    def test_scripts_say_check_lines_and_stop(self):
        kit = text(os.path.join(PA, 'check-kit.mjs'))
        self.assertIn("if (THROTTLE.test(await alertText(p))) break;", kit, 'staffIn stops trying at the site limit')
        self.assertIn('e.throttled = throttleWait(full)', kit)
        sign = text(os.path.join(PA, 'live-read-signin.mjs'))
        self.assertIn('CHECK FAIL sign-in throttled', sign)
        self.assertIn('CHECK FAIL sign-in turn', sign)
        self.assertIn('jitterMs: 0', sign)
        read = text(os.path.join(PA, 'live-read.mjs'))
        self.assertIn('CHECK FAIL sign-in throttled', read)
        self.assertIn('storageState: state', read)
        self.assertNotIn('await staffIn(ctx, exec)', read, 'the read step signs nothing in when the sign-in step kept its state')
        for src in (sign, read):   # no page words: the CHECK lines carry numbers and the login's role only
            for line in re.findall(r'CHECK FAIL[^`]*`', src):
                self.assertNotIn('e.message', line)
                self.assertNotIn('said', line)

    def test_evaluator(self):
        self.assertEqual(evaluate("'a' != '' && format('x-{0}', 'a') || 'y'", {}), 'x-a')
        self.assertEqual(evaluate("'' != '' && format('x-{0}', 'a') || 'y'", {}), 'y')


if __name__ == '__main__':
    r = unittest.main(exit=False, verbosity=1).result
    ok = r.wasSuccessful()
    print(('PASS' if ok else 'FAIL') + ' live-read concurrency: by-hand reads run in live-read-<run id>, verify calls in live-read-<call>; one sign-in at a time, the throttle waited out or one CHECK FAIL line')
    sys.exit(0 if ok else 1)
