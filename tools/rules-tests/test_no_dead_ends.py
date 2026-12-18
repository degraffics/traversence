"""NO-DEAD-END (Jason, 2026-12-18: "no gos have steps included to resolve failed instances. no deadends!"; decisions/0184 §5's note):
every failed, timed-out or couldn't-check result names its next step with an owner and a time, and every gate tool's refusal ends in "Next:"."""
import copy, json, os, re, subprocess, sys, tempfile, unittest, zipfile
ROOT = os.path.normpath(os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', '..'))
PA = os.path.join(ROOT, 'tools', 'page-audit')
sys.path.insert(0, PA)
import map_check, next_step, package_gate, playbook_check as pc, rules_check  # noqa: E402

PB = json.load(open(os.path.join(ROOT, 'releases', 'support-queue-playbooks.json')))
REG = json.load(open(os.path.join(PA, 'check-tools.json')))


def errs(pb):
    return pc.check(pb)[0]


def mutate(fn):
    pb = copy.deepcopy(PB); fn(pb['playbooks'][0]['steps']); return errs(pb)


class Playbooks(unittest.TestCase):
    def test_the_real_playbooks_have_no_dead_end(self):
        self.assertEqual([e for e in errs(PB) if 'dead end' in e], [])

    def test_every_step_names_next_owner_time_for_all_three_cases(self):
        for st in PB['playbooks'][0]['steps']:
            for k in ('on_no_go', 'on_time_exceeded', 'on_couldnt_check'):
                self.assertTrue(st[k].get('owner') and st[k].get('time'), (st['id'], k))

    def test_bare_stop_fail_manual_is_refused(self):
        for word in ('stop', 'fail', 'manual', 'Manual.'):
            e = mutate(lambda s: s[0]['on_no_go'].update(action='escalate', detail=word))
            self.assertTrue([x for x in e if 'dead end' in x and 'detail' in x], word)

    def test_missing_owner_time_and_case_are_refused(self):
        self.assertTrue([e for e in mutate(lambda s: s[1]['on_no_go'].pop('owner')) if 'needs an owner' in e])
        self.assertTrue([e for e in mutate(lambda s: s[1]['on_time_exceeded'].pop('time')) if 'needs a time' in e])
        self.assertTrue([e for e in mutate(lambda s: s[2].pop('on_couldnt_check')) if 'no on_couldnt_check' in e])
        self.assertTrue([e for e in mutate(lambda s: s[2]['on_couldnt_check'].update(owner='manual')) if 'needs an owner' in e])

    def test_each_form_needs_its_own_fields(self):
        rw = next(i for i, s in enumerate(PB['playbooks'][0]['steps']) if s['on_no_go']['action'] == 'rework')
        pd = next(i for i, s in enumerate(PB['playbooks'][0]['steps']) if s['on_no_go']['action'] == 'pending')
        es = next(i for i, s in enumerate(PB['playbooks'][0]['steps']) if s['on_no_go']['action'] == 'escalate')
        self.assertTrue([e for e in mutate(lambda s: s[rw]['on_no_go'].update(back_to='nowhere')) if 'back_to' in e])
        self.assertTrue([e for e in mutate(lambda s: s[pd]['on_no_go'].pop('ends_when')) if 'ends_when' in e])
        self.assertTrue([e for e in mutate(lambda s: s[pd]['on_no_go'].update(sub_class='Whenever')) if 'sub_class' in e])
        self.assertTrue([e for e in mutate(lambda s: s[es]['on_no_go'].pop('route')) if 'route' in e])

    def test_every_refusal_has_a_next_line(self):
        e = mutate(lambda s: s[0]['on_no_go'].update(detail='stop'))
        self.assertTrue(e and all('Next:' in x for x in e))


class Actions(unittest.TestCase):
    def test_every_action_on_failure_names_next_owner_time(self):
        self.assertEqual(pc.action_dead_ends(ROOT), [])
        acts = json.load(open(os.path.join(ROOT, 'releases', 'support-queue-actions.json')))['actions']
        self.assertTrue(acts and all(a['failures'] for a in acts))

    def test_an_action_without_them_is_refused(self):
        d = tempfile.mkdtemp(); os.makedirs(d + '/releases')
        a = json.load(open(os.path.join(ROOT, 'releases', 'support-queue-actions.json')))
        a['actions'][0].pop('failures'); a['actions'][1]['failures'][0]['owner'] = 'manual'
        json.dump(a, open(d + '/releases/support-queue-actions.json', 'w'))
        e = pc.action_dead_ends(d)
        self.assertEqual(len(e), 2); self.assertIn('no "failures"', e[0]); self.assertIn('"owner"', e[1])


class GateRefusalsEndInNext(unittest.TestCase):
    def test_package_gate_every_refusal(self):
        out = package_gate.problems({}, ['app/x.php'], 'no base', '/nonexistent', set(), contents={'app/x.php': "<?php file_get_contents('app/migrations/a.sql');"})
        self.assertTrue(len(out) >= 4); self.assertTrue(all('Next:' in o for o in out), out)
        out = package_gate.problems({'scope': ['website/'], 'removes': ['app/lib/Gone.php'], 'tests': ['t.py'], 'evidence': 'x'}, ['app/lib/A.php'], 'built on Sync: 2026-01-01 00:00', '/nonexistent', set())
        self.assertTrue(all('Next:' in o for o in out) and len(out) >= 4, out)

    def test_map_check_every_item_kind(self):
        m = {'path': [{'kind': 'manifest', 'name': 'dashboard/nope'}, {'kind': 'render', 'name': 'app/admin/nope.php'}, {'kind': 'table', 'name': 'no_table'}, {'kind': 'bogus', 'name': 'x'}],
             'data': [{'kind': 'table', 'name': 'no_table', 'access': 'read', 'where': 'zip'}, {'kind': 'file', 'name': 'app/nope.php', 'access': 'read', 'where': 'zip'}],
             'reuse': ['app/nope.php:f', 'bad'], 'new': ['app/nope.php:g'],
             'done_when': [{'page': '/x'}, {'page': '/admin/x', 'account': 'executive', 'width': 390, 'element': 'e', 'expected': 'x', 'stage': 'Verify', 'tool': 'nothing'}]}
        d = tempfile.mkdtemp()
        res = map_check.judge(m, map_check.Tree(d), REG, ROOT)
        bad = [r for r in res if not r[1]]
        self.assertTrue(len(bad) >= 8); self.assertTrue(all('Next:' in r[2] for r in bad), [r for r in bad if 'Next:' not in r[2]])
        res = map_check.judge({}, map_check.Tree(d), REG, ROOT)
        self.assertTrue(all('Next:' in r[2] for r in res if not r[1]))

    def test_rules_check_every_refusal(self):
        d = {'path': [{'kind': 'manifest', 'name': 'backoffice/x'}, {'kind': 'route', 'name': 'website/p.php'}], 'done_when': []}
        go, res, _ = rules_check.judge(d, {'website/p.php': "<script>alert(1)</script>"})
        bad = [r for r in res if not r[1]]
        self.assertFalse(go); self.assertTrue(len(bad) >= 5); self.assertTrue(all('Next:' in r[2] for r in bad), [r for r in bad if 'Next:' not in r[2]])
        _, res, _ = rules_check.judge({'path': []}, None)
        self.assertTrue(all('Next:' in r[2] for r in res if not r[1]))

    def test_playbook_check_cli_refusals(self):
        pb = copy.deepcopy(PB); st = pb['playbooks'][0]['steps'][0]
        st['action'] = 'nope'; st['owner'] = {'kind': 'role', 'role': 'Nobody', 'number': 1}; st['tool'] = {}
        e = errs(pb)
        self.assertTrue(len(e) >= 3 and all('Next:' in x for x in e), e)

    def test_send_every_refusal_has_next(self):
        s = open(os.path.join(PA, 'send.py')).read()
        self.assertEqual(re.findall(r"sys\.exit\(\s*f?['\"]", s), [])   # no bare string exits: they all go through refuse()
        d = tempfile.mkdtemp()
        def run(zname, files, extra=()):
            zp = os.path.join(d, zname)
            with zipfile.ZipFile(zp, 'w') as z:
                for n, t in files.items():
                    z.writestr(n, t)
            r = subprocess.run([sys.executable, os.path.join(PA, 'send.py'), zp, '--mirror', d, '--note', 'x built on Sync: 2026-12-18 00:00', *extra], capture_output=True, text=True, cwd=ROOT)
            return (r.stdout + r.stderr)
        for out in (run('bad name.zip', {'release.json': '{}'}), run('a.zip', {'x': '1'}), run('b.zip', {'release.json': '{nope'}),
                    run('c.zip', {'release.json': '{"title":"t"}', **{'app/f%d.php' % i: '<?php' for i in range(401)}})):
            self.assertIn('Next:', out, out[-300:])

    def test_layover_and_checkout_refusals(self):
        r = subprocess.run([sys.executable, os.path.join(PA, 'layover.py'), '--help'], capture_output=True, text=True)
        self.assertEqual(r.returncode, 0)
        self.assertIn('Next:', next_step.add('Check-out refused: app/x.php is held by another session', 'checkout'))
        self.assertIn('Next:', next_step.add('--out must be an empty or new directory', 'layover'))

    def test_any_message_gets_a_next_for_every_tool(self):
        for tool in next_step.FALLBACK:
            self.assertIn('Next:', next_step.add('something unforeseen failed', tool))
        self.assertEqual(next_step.add('x. Next: do y.', 'send'), 'x. Next: do y.')

    def test_the_rule_is_in_the_registry_as_code(self):
        reg = json.load(open(os.path.join(ROOT, 'releases', 'rules.json')))
        r = next(r for r in reg['rules'] if r['id'] == 'NO-DEAD-END')
        self.assertEqual(r['enforcement']['code'], ['dead_ends', 'next_lines']); self.assertTrue(reg['dead_ends_found'])


if __name__ == '__main__':
    unittest.main()
