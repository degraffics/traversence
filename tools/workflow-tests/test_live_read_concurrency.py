#!/usr/bin/env python3
"""tools/workflow-tests/test_live_read_concurrency.py — sm-liveread-concurrency (support move 3533, the CTO's ruling).

live-read.yml's concurrency group, read from the workflow and evaluated for every read kind its `read` input offers:
  - started by hand (call empty): the group is live-read-<run id>, one per run, so by-hand reads never cancel or hold each other;
  - a verify call (call set): the group is live-read-<call>, the call's own, as #2067 r5 set it;
  - cancel-in-progress stays false; the sealed upload (LIVE_READ_KEY), its always() and the words-free to_log input are unchanged.
  python3 tools/workflow-tests/test_live_read_concurrency.py   (exit 0: every check passed)
"""
import os
import re
import sys
import unittest

import yaml

DOCS = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
WF = os.path.join(DOCS, '.github', 'workflows', 'live-read.yml')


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

    def test_evaluator(self):
        self.assertEqual(evaluate("'a' != '' && format('x-{0}', 'a') || 'y'", {}), 'x-a')
        self.assertEqual(evaluate("'' != '' && format('x-{0}', 'a') || 'y'", {}), 'y')


if __name__ == '__main__':
    r = unittest.main(exit=False, verbosity=1).result
    ok = r.wasSuccessful()
    print(('PASS' if ok else 'FAIL') + ' live-read concurrency: by-hand reads run in live-read-<run id>, verify calls in live-read-<call>')
    sys.exit(0 if ok else 1)
