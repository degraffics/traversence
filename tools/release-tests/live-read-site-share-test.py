#!/usr/bin/env python3
"""tools/release-tests/live-read-site-share-test.py — #2541's Done-when (plan handoffs/2540-plan.md): live-read.yml reads /api/site-share.php
(#2534) with read=site-share and hours (default 1), as the test Executive, and prints the endpoint's JSON to the log as the other reads do.
  python3 tools/release-tests/live-read-site-share-test.py   (exit 0: no check failed; needs node)
"""
import json, os, re, subprocess, unittest

DOCS = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
PA = os.path.join(DOCS, 'tools', 'page-audit')
YML = open(os.path.join(DOCS, '.github', 'workflows', 'live-read.yml')).read()
MJS = open(os.path.join(PA, 'live-read.mjs')).read()


def node(js):
    p = subprocess.run(['node', '--input-type=module', '-e', js], cwd=PA, capture_output=True, text=True, timeout=60)
    if p.returncode:
        raise AssertionError(p.stderr[-800:])
    return json.loads(p.stdout)


class Workflow(unittest.TestCase):
    def test_the_option_and_its_hours_are_in_the_workflow_and_the_registry(self):
        opts = re.search(r'options: \[([^\]]+)\]', YML).group(1).replace(' ', '').split(',')
        self.assertIn('site-share', opts)
        self.assertIn('site-share', json.load(open(os.path.join(PA, 'check-tools.json')))['live_read'])
        self.assertRegex(YML, r"hours:\n\s+description: [^\n]+\n\s+type: string\n\s+default: '1'")
        self.assertIn("HOURS: ${{ inputs.read == 'site-share' && inputs.hours || '' }}", YML)
        self.assertIn('-gt 720', YML)   # checked in the workflow before the sign-in (ADR condition 3)
        self.assertLessEqual(len(re.findall(r'^      [a-z_]+:\n        description:', YML, re.M)), 25, "GitHub's limit on a dispatch's inputs")

    def test_the_read_signs_in_as_the_test_executive_and_reads_get_only(self):
        self.assertIn("'site-share': () => (hoursOf(process.env.HOURS) ? [] : null)", MJS)
        self.assertIn("readSiteShare.toString()", MJS)
        self.assertIn("['GET', 'HEAD'].includes(r.request().method())", MJS)   # the read-only fence covers it
        self.assertIn("const AS = READ === 'founder'", MJS)   # executive unless as=founder


class Read(unittest.TestCase):
    def test_hours_default_one_and_bad_values_are_refused(self):
        got = node("import { hoursOf } from './live-read-site-share.mjs'; console.log(JSON.stringify(['', '1', '24', '720', '0', '721', '1.5', 'x', '-3', '9999'].map(hoursOf)));")
        self.assertEqual(got, [1, 1, 24, 720, None, None, None, None, None, None])

    def test_it_gets_the_endpoint_and_prints_its_json_between_markers(self):
        got = node("""import { readSiteShare, logLines } from './live-read-site-share.mjs';
            const seen = []; const body = { ok: true, hours: 6, site: 9, sessions: 2, words: 'Site 9 of 11 moves (81%)', tickets: [{ id: 5 }] };
            const f = async (u, o) => { seen.push([u, o.method, o.credentials]); return { status: 200, text: async () => JSON.stringify(body) }; };
            const res = await readSiteShare(6, f);
            const quiet = logLines(res, 6, false), loud = logLines(res, 6, true);
            console.log(JSON.stringify({ seen, res, quiet, loud }));""")
        self.assertEqual(got['seen'], [['/api/site-share.php?hours=6', 'GET', 'same-origin']])
        self.assertTrue(got['quiet']['ok']); self.assertEqual(len(got['quiet']['lines']), 1)   # counts only, without to_log
        self.assertIn('::notice title=Site share (6 h)::', got['quiet']['lines'][0]); self.assertIn('site 9', got['quiet']['lines'][0])
        self.assertNotIn('tickets', got['quiet']['lines'][0])
        loud = got['loud']['lines']
        self.assertEqual(loud[1], '=== SITE-SHARE BEGIN ==='); self.assertEqual(loud[-1], '=== SITE-SHARE END ===')
        import base64
        b = ''.join(l.split(' ', 2)[2] for l in loud if l.startswith('SITESHAREB64 '))
        self.assertEqual(json.loads(base64.b64decode(b))['tickets'], [{'id': 5}], 'the whole JSON, readable from the log')

    def test_the_read_runs_from_its_source_alone_as_the_page_runs_it(self):
        got = node("""import { readSiteShare } from './live-read-site-share.mjs';
            const f = async (u) => ({ status: 200, text: async () => JSON.stringify({ ok: true, url: u }) });
            const alone = (0, eval)('(' + readSiteShare.toString() + ')');   // as live-read.mjs's p.evaluate runs it: no module scope
            console.log(JSON.stringify(await alone(3, f)));""")
        self.assertEqual(got, {'status': 200, 'json': {'ok': True, 'url': '/api/site-share.php?hours=3'}})

    def test_a_refusal_or_a_page_that_is_not_json_fails_the_read(self):
        got = node("""import { readSiteShare, logLines } from './live-read-site-share.mjs';
            const html = async () => ({ status: 200, text: async () => '<html>sign in</html>' });
            const denied = async () => ({ status: 403, text: async () => JSON.stringify({ ok: false, error: 'staff only' }) });
            const down = async () => { throw new Error('net'); };
            const out = []; for (const f of [html, denied, down]) out.push(logLines(await readSiteShare(1, f), 1, true));
            console.log(JSON.stringify(out));""")
        self.assertEqual([o['ok'] for o in got], [False, False, False])
        self.assertIn('not JSON', got[0]['lines'][0]); self.assertIn('HTTP 403: staff only', got[1]['lines'][0]); self.assertIn('HTTP 0', got[2]['lines'][0])
        self.assertTrue(all(o['lines'][0].startswith('::error::') and len(o['lines']) == 1 for o in got))


if __name__ == '__main__':
    unittest.main()
