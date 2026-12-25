"""Part 1 of ticket #2276: releases/rules.json is whole and true, and claude-docs/rules-enforcement.md is its inventory."""
import copy, json, os, shutil, sys, tempfile, unittest
ROOT = os.path.normpath(os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', '..'))
sys.path.insert(0, os.path.join(ROOT, 'tools', 'page-audit'))
import rules_registry as rr  # noqa: E402


def sandbox():
    d = tempfile.mkdtemp()
    for f in ('CLAUDE.md', 'master-aos.md', 'site-audit/pages.md', 'releases/rules.json', 'tools/page-audit/check-tools.json', 'tools/page-audit/rules_registry.py'):
        os.makedirs(os.path.dirname(os.path.join(d, f)), exist_ok=True)
        shutil.copy(os.path.join(ROOT, f), os.path.join(d, f))
    reg = rr.load(ROOT)
    for f in [r['source']['file'] for r in reg['rules']] + list(reg.get('decisions_no_rule') or {}):
        if not os.path.exists(os.path.join(d, f)):
            os.makedirs(os.path.dirname(os.path.join(d, f)), exist_ok=True)
            shutil.copy(os.path.join(ROOT, f), os.path.join(d, f))
    for c in rr.checks(ROOT).values():
        if isinstance(c, dict) and c.get('file') and not os.path.exists(os.path.join(d, c['file'])):
            os.makedirs(os.path.dirname(os.path.join(d, c['file'])), exist_ok=True)
            shutil.copy(os.path.join(ROOT, c['file']), os.path.join(d, c['file']))
    return d


class T(unittest.TestCase):
    def test_registry_is_clean(self):
        self.assertEqual(rr.registry_errors(ROOT), [])

    def test_every_claude_rule_has_an_entry(self):
        ids = {r['id'] for r in rr.load(ROOT)['rules']}
        self.assertTrue(len(rr.claude_rule_ids(ROOT)) >= 38)
        self.assertFalse([i for i in rr.claude_rule_ids(ROOT) if i not in ids])

    def test_required_sources_present(self):
        ids = {r['id'] for r in rr.load(ROOT)['rules']}
        for i in ('AOS-8', 'D0109', 'D0114', 'D0066', 'D0164', 'D0184-3-map', 'D0184-3-signed-in', 'D0184-5'):
            self.assertIn(i, ids)

    def test_a_changed_quote_is_refused(self):
        d = sandbox()
        reg = rr.load(d); reg['rules'][0]['source']['quote'] = 'a sentence nobody wrote'
        json.dump(reg, open(os.path.join(d, 'releases/rules.json'), 'w'))
        self.assertTrue(any('quote is not in' in e for e in rr.registry_errors(d)))

    def test_a_new_claude_rule_without_an_entry_is_refused(self):
        d = sandbox()
        with open(os.path.join(d, 'CLAUDE.md'), 'a') as f:
            f.write('\n- **R99. A new rule: every build:** text\n')
        self.assertIn('R99: a CLAUDE.md rule with no rules.json entry', rr.registry_errors(d))

    def test_unknown_code_check_and_missing_rank_are_refused(self):
        d = sandbox()
        reg = rr.load(d)
        reg['rules'][3]['enforcement'] = {'code': ['no_such_check']}
        gap = next(r for r in reg['rules'] if r['enforcement'] == 'memory'); del gap['harm_rank']
        json.dump(reg, open(os.path.join(d, 'releases/rules.json'), 'w'))
        e = ' | '.join(rr.registry_errors(d))
        self.assertIn('no_such_check', e); self.assertIn('needs a harm_rank', e)

    def test_inventory_doc_equals_registry(self):
        self.assertEqual(open(os.path.join(ROOT, 'claude-docs', 'rules-enforcement.md'), encoding='utf-8').read(), rr.inventory(ROOT))

    def test_what_failed_today_is_the_first_gap(self):
        first = min((r for r in rr.load(ROOT)['rules'] if r['enforcement'] == 'memory'), key=lambda r: r['harm_rank'])
        self.assertEqual(first['id'], 'AOS-9A')

    # #2392: two rules quoted queue moves, which the queue file drops after about 6 hours
    MOVED = {'HANDOFF-NO-PROCEDURE': 'hand-offs carry only state and pointers, never procedures',
             'SESSION-ALIGNMENT': 'alignment is enforced by the harness and the site, not by memory'}
    QUEUE = 'releases/queue-moves.json'

    def edited(self, rid, moves, **source):
        d = sandbox()
        json.dump({'moves': moves}, open(os.path.join(d, self.QUEUE), 'w'))
        reg = rr.load(d)
        next(r for r in reg['rules'] if r['id'] == rid)['source'].update(source)
        json.dump(reg, open(os.path.join(d, 'releases/rules.json'), 'w'))
        return rr.registry_errors(d)

    def test_a_real_quote_from_a_trimmed_move_still_passes(self):
        rules = {r['id']: r for r in rr.load(ROOT)['rules']}
        for rid, quote in self.MOVED.items():
            self.assertEqual(rules[rid]['source']['quote'], quote)
            self.assertNotEqual(rules[rid]['source']['file'], self.QUEUE)
            self.assertEqual(self.edited(rid, []), [])

    def test_a_made_up_quote_is_refused_on_each(self):
        for rid in self.MOVED:
            e = self.edited(rid, [], quote='a sentence nobody wrote')
            self.assertEqual(len(e), 1); self.assertTrue(e[0].startswith(rid + ': the quote is not in decisions/'), e)

    def test_a_trimmed_source_is_refused_while_the_quote_is_still_there(self):
        for rid, quote in self.MOVED.items():
            e = self.edited(rid, [{'n': 1, 'record': {'body': quote}}], file=self.QUEUE)
            self.assertEqual(len(e), 1); self.assertIn(rid + ': its source releases/queue-moves.json is trimmed', e[0]); self.assertIn('Next: ', e[0])


if __name__ == '__main__':
    unittest.main()
