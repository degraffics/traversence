"""NEW-NEEDS-SEARCH (ticket #2276, moves 20473 and 20492; R3 "never invent what is already set").
Every "new" item in a map carries the search it rests on; map_check refuses one whose kind already exists, names the existing one, and ends
"Next: reuse <it>, rework in Planning, owner the builder". The case: #2283's founder-ping.yml against the existing queue-ping.yml."""
import json, os, sys, tempfile, unittest, zipfile
ROOT = os.path.normpath(os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', '..'))
sys.path.insert(0, os.path.join(ROOT, 'tools', 'page-audit'))
import map_check  # noqa: E402

REG = json.load(open(os.path.join(ROOT, 'tools', 'page-audit', 'check-tools.json')))
OVER = ['decisions/', 'tools/', '.github/', 'live mirror']
SCHED = "<?php final class Scheduler {\n    public const JOBS = [\n        'founder_mail_tick' => ['Email to the Founder', 'x', 'minute', 15],\n        'sales_tick' => ['Lead scores', 'x', 'hourly', 180],\n    ];\n    public const AUTO = ['founder_mail_tick'];\n}"


def mk(files):
    d = tempfile.mkdtemp()
    for p, t in files.items():
        f = os.path.join(d, p); os.makedirs(os.path.dirname(f), exist_ok=True); open(f, 'w').write(t)
    return d


MIRROR = mk({'sync-app/lib/Scheduler.php': SCHED, 'sync-app/lib/Notify.php': '<?php class Notify { public static function send() {} }',
             'sync-app/lib/SupportIntake.php': '<?php class SupportIntake { public static function receive() {} public static function noGo() {} }',
             'sync-app/lib/FounderMail.php': '<?php class FounderMail { public static function messages() {} }'})
BARE = mk({})   # a mirror with nothing in it: no existing kind


def item(ref, kind='other', terms=('ping',), over=OVER, found=('.github/workflows/queue-ping.yml',)):
    return {'ref': ref, 'kind': kind, 'search': {'terms': list(terms), 'over': list(over), 'found': list(found)}}


def run(new, mirror=MIRROR, zfiles=None):
    z = None
    if zfiles:
        z = os.path.join(tempfile.mkdtemp(), 'r.zip')
        with zipfile.ZipFile(z, 'w') as f:
            for p, t in zfiles.items():
                f.writestr(p, t)
    m = {'path': [{'kind': 'library', 'name': 'app/lib/Notify.php:send'}], 'data': [], 'reuse': [], 'new': new,
         'done_when': [{'page': '/x', 'account': 'executive', 'width': 1280, 'element': 'e', 'expected': 'x', 'stage': 'Verify', 'tool': 'live-read:support'}]}
    return [(i, ok, w) for i, ok, w in map_check.judge(m, map_check.Tree(mirror, z), REG, ROOT) if i.startswith('new')]


class NewNeedsSearch(unittest.TestCase):
    def test_founder_ping_against_queue_ping_is_refused_naming_it(self):
        r = run([item('.github/workflows/founder-ping.yml')])
        self.assertEqual(len(r), 1); i, ok, w = r[0]
        self.assertFalse(ok)
        self.assertIn('a ping workflow already exists: .github/workflows/queue-ping.yml', w)
        self.assertIn('Next: reuse .github/workflows/queue-ping.yml, rework in Planning, owner the builder', w)

    def test_declaring_other_does_not_dodge_the_kind(self):
        self.assertFalse(run([item('.github/workflows/anything-ping.yml', kind='other')])[0][1])

    def test_a_new_non_ping_workflow_with_its_search_passes(self):
        r = run([item('.github/workflows/rules-registry-2.yml', terms=('rules registry',), found=())])
        self.assertTrue(r[0][1], r)

    def test_a_bare_string_carries_no_search_and_is_refused(self):
        r = run(['app/lib/New.php:go'], zfiles={'app/lib/New.php': '<?php function go() {}'})
        self.assertFalse(r[0][1]); self.assertIn('carries no search', r[0][2]); self.assertIn('Next:', r[0][2])

    def test_a_search_must_cover_the_four_places_name_terms_and_a_found_list(self):
        z = {'app/lib/New.php': '<?php function go() {}'}
        for bad, why in ((item('app/lib/New.php:go', over=['decisions/', 'tools/']), 'leaves out'), (item('app/lib/New.php:go', terms=()), 'terms is empty'),
                         ({'ref': 'app/lib/New.php:go', 'kind': 'other'}, 'no "search"'), (item('app/lib/New.php:go', found=['decisions/9999-nothing.md']), 'neither this repo nor the live mirror')):
            r = run([bad], zfiles=z)[0]
            self.assertFalse(r[1]); self.assertIn(why, r[2]); self.assertIn('Next:', r[2])
        self.assertTrue(run([item('app/lib/New.php:go', found=[])], zfiles=z)[0][1])   # a search that returned nothing is a valid search

    def test_a_second_sender_is_refused_naming_notify_send(self):
        r = run([item('app/lib/FounderMail.php:sendPush')], zfiles={'app/lib/FounderMail.php': '<?php function sendPush() {}'})[0]
        self.assertFalse(r[1]); self.assertIn('app/lib/Notify.php:send', r[2]); self.assertIn('rework in Planning, owner the builder', r[2])

    def test_a_second_intake_path_is_refused(self):
        r = run([item('app/lib/SupportIntake.php:failure')], zfiles={'app/lib/SupportIntake.php': '<?php function failure() {}'})[0]
        self.assertFalse(r[1]); self.assertIn('an intake path already exists: app/lib/SupportIntake.php:receive', r[2])

    def test_a_scheduler_job_that_overlaps_a_live_one_is_refused_a_distinct_one_passes(self):
        z = {'app/scripts/founder_digest_tick.php': '<?php // job', 'app/scripts/crawl_cache_tick.php': '<?php // job'}
        r = run([item('app/scripts/founder_digest_tick.php')], zfiles=z)[0]
        self.assertFalse(r[1]); self.assertIn('JOBS[founder_mail_tick]', r[2]); self.assertIn('Next: reuse', r[2])
        self.assertTrue(run([item('app/scripts/crawl_cache_tick.php')], zfiles=z)[0][1])

    def test_an_ordinary_new_function_with_its_search_passes(self):
        self.assertTrue(run([item('app/lib/FounderMail.php:report')], zfiles={'app/lib/FounderMail.php': '<?php function report() {}'})[0][1])

    def test_a_kind_with_nothing_existing_passes(self):
        self.assertTrue(run([item('app/lib/FounderMail.php:sendPush')], mirror=BARE, zfiles={'app/lib/FounderMail.php': '<?php function sendPush() {}'})[0][1])


if __name__ == '__main__':
    unittest.main()
