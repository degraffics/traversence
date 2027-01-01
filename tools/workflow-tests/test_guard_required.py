#!/usr/bin/env python3
"""tools/workflow-tests/test_guard_required.py — sm-guard-required (support move 2749): nations' land code waits for the Guard's Go.

Found on #489: gates() took any executive's tier4 unless tier4_roles() named the roles, so a release touching nations' land code could
go out on the CTO's Go alone, before the Privacy & 0066 Guard's rules (decisions/0066, CLAUDE.md R33). Now a zip touching
release_send.NATIONS_PATHS, or with a file calling the guard (NATIONS_READERS), needs a tier4 Go recorded with role 'Privacy & 0066 Guard' on its sha, in addition to the CTO's.
  python3 tools/workflow-tests/test_guard_required.py   (exit 0: no check failed)
"""
import io, os, sys, unittest, zipfile

DOCS = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
sys.path.insert(0, os.path.join(DOCS, 'tools', 'page-audit'))
import release_send as rs  # noqa: E402

B = 'session_01BUILDERxxxxxxxxxxxxxxx'
PM = 'session_01PMxxxxxxxxxxxxxxxxxxxx'
CTO = 'session_01CTOxxxxxxxxxxxxxxxxxxx'
GUARD = 'session_01GUARDxxxxxxxxxxxxxxxxx'
Z, Z_OLD = 'a' * 64, 'b' * 64
# a mirror whose territories name none of the nations' paths: the Guard is required by the paths alone
TERR = {'money': ['lib:Billing'], 'data': ['lib:DataMove'], 'address': ['/.htaccess'], 'nations': ['lib:Landmarks'],
        'privacy': ['lib:Auth']}
F = 'app/ui/faq/'
NATIONS_ZIPS = (['app/lib/Nations.php'], ['app/lib/ListingIdentity.php'], ['app/lib/SearchIndex.php'], ['app/lib/Geocoder.php'],
                ['app/lib/crawler/IntakeStager.php'], ['app/lib/CrawlerIngest.php'], ['app/lib/HeldNames.php'], ['app/lib/AddBusiness.php'],
                ['app/lib/ListingLocation.php'], ['website/admin/nations.php'], ['website/admin/landmarks.php'],
                ['website/place/landmark.php'], ['website/api/place.php'], ['website/api/crawl/landmarks.php'], ['website/api/ingest.php'],
                [F + '020-exploring-places/0500-how-do-tribal-lands-appear.md'],
                [F + '030-the-directory-get-local/0140-why-don-t-some-landmarks-on-tribal-land-show.md'],
                [F + '030-the-directory-get-local/1590-where-do-the-visitor-rules-on-a-tribal-place-come-from.md'],
                [F + '030-the-directory-get-local/2340-what-does-traversence-show-on-a-tribal-nation-s-land.md'],
                [F + '060-posting-guidelines-and-safety/0020-what-about-private-property-and-tribal-lands.md'],
                ['website/about.php', 'app/lib/Nations.php'])
MIRROR = os.environ.get('TV_MIRROR') or os.path.join(os.path.dirname(DOCS), 'traverse-3way-sync')


def zip_of(files):
    b = io.BytesIO()
    with zipfile.ZipFile(b, 'w') as z:
        for n, t in files.items():
            z.writestr(n, t)
    return zipfile.ZipFile(io.BytesIO(b.getvalue()))


def g(n, sess, gate, verdict, sha=None, role=None):
    r = {'kind': 'decision', 'gate': gate, 'verdict': verdict, 'body': 'x'}
    if sha:
        r['sha'] = sha
    if role:
        r['role'] = role
    return {'n': n, 'id': 510, 'session': 'Session (%s)' % sess, 'record': r}


def base():
    return [g(1, PM, 'planning', 'go'), {'n': 2, 'id': 510, 'session': 'x', 'design': {'kind': 'notpage'}},
            g(3, PM, 'build', 'go', Z, 'Release & QA Engineering Lead')]


def ready(names, moves):
    risky = rs.high_risk(names, {}, {}, TERR)
    return rs.gates(moves, 510, B, Z, bool(risky), roles=rs.tier4_roles(names, {}, {}, TERR))


class GuardRequired(unittest.TestCase):
    def test_nations_paths_need_the_guard_and_the_cto(self):
        for names in NATIONS_ZIPS:
            self.assertTrue(rs.high_risk(names, {}, {}, TERR), names)
            self.assertEqual(rs.tier4_roles(names, {}, {}, TERR), ('cto', 'guard'), names)

    def test_a_nations_zip_with_only_the_ctos_tier4_waits(self):
        for names in NATIONS_ZIPS:
            ok, missing = ready(names, base() + [g(4, CTO, 'tier4', 'go', Z, 'CTO')])
            self.assertFalse(ok, names)
            self.assertEqual(len(missing), 1, missing)
            self.assertIn('tier4 (guard): no Tier 4 record from the Privacy & 0066 Guard', missing[0])
            self.assertIn('--role "Privacy & 0066 Guard"', missing[0])

    def test_with_the_guards_tier4_too_it_is_ready(self):
        for names in NATIONS_ZIPS:
            ok, missing = ready(names, base() + [g(4, CTO, 'tier4', 'go', Z, 'CTO'), g(5, GUARD, 'tier4', 'go', Z, 'Privacy & 0066 Guard')])
            self.assertTrue(ok, (names, missing))

    def test_the_guards_go_does_not_stand_for_the_ctos(self):
        ok, missing = ready(['app/lib/Nations.php'], base() + [g(5, GUARD, 'tier4', 'go', Z, 'Privacy & 0066 Guard')])
        self.assertFalse(ok)
        self.assertEqual(len(missing), 1); self.assertIn('tier4 (cto)', missing[0])

    def test_the_latest_guard_record_on_the_sha_wins(self):
        moves = base() + [g(4, CTO, 'tier4', 'go', Z, 'CTO'), g(5, GUARD, 'tier4', 'go', Z, 'Privacy & 0066 Guard'),
                          g(6, GUARD, 'tier4', 'nogo', Z, 'Privacy & 0066 Guard')]
        ok, missing = ready(['app/lib/Nations.php'], moves)
        self.assertFalse(ok); self.assertIn('tier4 (guard): its latest record is No-go', missing[0])
        ok, _ = ready(['app/lib/Nations.php'], moves + [g(7, GUARD, 'tier4', 'go', Z, 'Privacy & 0066 Guard')])
        self.assertTrue(ok)
        # a Guard Go on an earlier zip never approves this one
        ok, missing = ready(['app/lib/Nations.php'], base() + [g(4, CTO, 'tier4', 'go', Z, 'CTO'),
                                                              g(5, GUARD, 'tier4', 'go', Z_OLD, 'Privacy & 0066 Guard')])
        self.assertFalse(ok); self.assertIn('tier4 (guard)', missing[0])

    def test_one_session_cannot_give_both(self):
        ok, missing = ready(['app/lib/Nations.php'], base() + [g(4, CTO, 'tier4', 'go', Z, 'CTO'), g(5, CTO, 'tier4', 'go', Z, 'Privacy & 0066 Guard')])
        self.assertFalse(ok); self.assertIn('from its own session', missing[0])

    def test_a_new_caller_of_the_guard_is_caught_by_its_text(self):
        for call in (b'<?php $n = Nations::at($lat, $lng);', b'<?php $w = Landmarks::visibleSql("l");', b'<?php HeldNames::held($x);',
                     b'<?php if (Landmarks::isProtected($l)) return;', b'<?php $c = Landmarks::NATION_TOOLS;', b'<?php $s = Landmarks::SENSITIVE;',
                     b'<?php Landmarks::publiclyKnown($l);', b'<?php $k = Landmarks::STORY_ONLY;',
                     b'<?php $p = ListingIdentity::publicPlace($a, $b);', b'<?php $db->query("SELECT 1 FROM nation_held_points");'):
            z = zip_of({'release.json': '{}', 'app/lib/NewReader.php': call, 'website/new.php': b'<?php echo 1;'})
            nations = rs.zip_nations(z, ['app/lib/NewReader.php', 'website/new.php'])
            self.assertEqual(nations, ['app/lib/NewReader.php'], call)
            names = ['app/lib/NewReader.php', 'website/new.php']
            self.assertTrue(rs.high_risk(names, {}, {}, TERR, nations))
            self.assertEqual(rs.tier4_roles(names, {}, {}, TERR, nations=nations), ('cto', 'guard'))
        z = zip_of({'app/lib/Other.php': b'<?php // says Nations but calls nothing; Landmarks::get($id);', 'app/ui/faq/x.md': b'Nations::at'})
        self.assertEqual(rs.zip_nations(z, ['app/lib/Other.php', 'app/ui/faq/x.md']), [])

    def test_the_handover_facts_carry_the_readers(self):
        b = io.BytesIO()
        with zipfile.ZipFile(b, 'w') as z:
            z.writestr('release.json', '{"ticket": 510}'); z.writestr('app/lib/NewReader.php', '<?php Nations::at(1, 2);')
        ho = b'{"ticket": 510, "note": "x built on Sync: 2027-01-01 09:00 UTC", "session": "%s"}' % B.encode()
        files = [{'filename': 'releases/handover/x.zip', 'status': 'added'}, {'filename': 'releases/handover/x.json', 'status': 'added'}]
        _, facts, _ = rs.handover_refusals({'number': 1, 'head': {'ref': 'claude/x', 'sha': 'h'}, 'base': {'ref': 'main'}}, files,
                                           b.getvalue(), ho, lambda t, *k: [], read_head=lambda p: None)
        self.assertEqual(facts['nations'], ['app/lib/NewReader.php'])

    @unittest.skipUnless(os.path.isdir(os.path.join(MIRROR, 'sync-app', 'lib')), 'no live mirror here (TV_MIRROR)')
    def test_every_live_caller_is_caught(self):
        # the live mirror's own files, at their zip paths: each that calls the guard is nations'-land code by its text
        for top, zp in (('sync-app', 'app'), ('sync-storage', 'website')):
            for d, _, fs in os.walk(os.path.join(MIRROR, top)):
                for f in fs:
                    if not f.endswith('.php'):
                        continue
                    full = os.path.join(d, f)
                    with open(full, 'rb') as fh:
                        body = fh.read()
                    if rs.NATIONS_READERS.search(body):
                        name = zp + full[len(os.path.join(MIRROR, top)):]
                        self.assertEqual(rs.nations_paths([name], lambda n: body), [name])
        for f in ('Gemini', 'GuideAudits', 'HelpFind', 'LiveEvents', 'SupportQueue', 'StockLibrary'):   # R&Q move 3158: guard use by isProtected etc.
            live = os.path.join(MIRROR, 'sync-app', 'lib', f + '.php')
            if os.path.isfile(live):
                with open(live, 'rb') as fh:
                    body = fh.read()
                self.assertEqual(rs.nations_paths(['app/lib/%s.php' % f], lambda n: body), ['app/lib/%s.php' % f], f)
        for n in rs.NATIONS_PATHS:   # every listed path is a live file (a wrong path matches nothing: R&Q move 3141)
            live = n.replace('app/', 'sync-app/', 1) if n.startswith('app/') else n.replace('website/', 'sync-storage/', 1)
            self.assertTrue(os.path.isfile(os.path.join(MIRROR, live)), n)

    def test_a_zip_touching_no_nations_path_needs_no_guard(self):
        self.assertEqual(rs.nations_paths(['website/about.php', 'app/ui/faq/020-exploring-places/0100-other.md', 'app/lib/NationsX.php',
                                           'app/lib/IntakeStager.php']), [])
        self.assertEqual(rs.tier4_roles(['app/lib/Auth.php'], {}, {}, TERR), ('cto',))
        self.assertEqual(rs.tier4_roles(['website/about.php'], {}, {}, TERR), ())
        ok, missing = ready(['app/lib/Auth.php'], base() + [g(4, CTO, 'tier4', 'go', Z, 'CTO')])
        self.assertTrue(ok, missing)
        ok, missing = ready(['website/about.php'], base())
        self.assertTrue(ok, missing)

    def test_the_guards_role_is_read_from_its_recorded_names(self):
        for r in ('Privacy & 0066 Guard', 'Privacy & Decision 0066 Guards', 'privacy-0066-guard'):
            self.assertEqual(rs.exec_role(r), 'guard', r)
        self.assertEqual(rs.exec_role('CTO'), 'cto')
        self.assertEqual(rs.exec_role('CTO (0066 guard)'), 'cto')   # R&Q move 3141's advisory: an executive is never read as the Guard
        self.assertEqual(rs.named_roles(['Privacy & 0066 Guard', 'cfo']), {'guard', 'cfo'})


if __name__ == '__main__':
    unittest.main()
