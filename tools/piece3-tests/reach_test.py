"""reach.py's tests (Piece 3, P3-1) on a small mirror made here: what counts as a use, and the pages reached.
Run: python3 tools/piece3-tests/reach_test.py"""
import json, os, sys, tempfile, zipfile
sys.path.insert(0, os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', 'page-audit'))
import reach as R
ok = bad = 0
def t(n, c, got=None):
    global ok, bad
    if c: ok += 1; print('  ok  ' + n)
    else: bad += 1; print('FAIL  ' + n + ('' if got is None else ' — ' + json.dumps(got, default=list)[:300]))
m = tempfile.mkdtemp()
def w(p, s):
    full = os.path.join(m, p); os.makedirs(os.path.dirname(full), exist_ok=True); open(full, 'w').write(s)
w('sync-app/lib/Orders.php', "<?php\nfinal class Orders { public static function all() {} }\n")
w('sync-app/lib/Quiet.php', "<?php\n// Orders::all() in a comment is not a use\nfinal class Quiet {}\n")
w('sync-app/ui/cart.php', "<?php\nfunction tv_cart_box() { return Orders::all(); }\n")
w('sync-app/ui/shell.php', "<?php\nfunction tv_page_start() {}\n")
w('sync-storage/cart.php', "<?php\nrequire_once __DIR__ . '/../app/ui/cart.php';\necho tv_cart_box();\n")
w('sync-storage/index.php', "<?php\nrequire_once __DIR__ . '/../app/ui/shell.php'; tv_page_start();\necho '<a href=\"/cart.php\">Cart</a>';\n")
w('sync-storage/quiet.php', "<?php\nrequire_once __DIR__ . '/../app/lib/Quiet.php';\n")
w('sync-storage/helpers.php', "<?php\nfunction page_helper_xyz() {}\n")
w('sync-storage/other.php', "<?php\npage_helper_xyz();\n")
w('sync-storage/api/orders.php', "<?php\nOrders::all();\n")
w('sync-storage/js/tv-cart.js', "window.TvCart = {};\n")
w('sync-storage/shop.php', "<?php\necho '<script src=\"/js/tv-cart.js?v=2\"></script>';\n")
texts, used = R.index(m)
d = R.pages_of('app/lib/Orders.php', used)
t('a class reached through a UI part to its page, 2 steps', d.get('/cart.php') == 2, d)
t('a plain link to a page is not a load (/ links to /cart.php)', '/' not in d, d)
t('a name in a comment is not a use', '/quiet.php' not in d, d)
t('an endpoint (api/) is never a page', not any(u.startswith('/api/') for u in d), d)
t("a page's own helper function isn't reached by another page calling the same name", '/other.php' not in R.pages_of('website/helpers.php', used), R.pages_of('website/helpers.php', used))
t('a script reached by its tag, its ?v= left off', R.pages_of('website/js/tv-cart.js', used) == {'/shop.php': 1}, R.pages_of('website/js/tv-cart.js', used))
t('a page reaches itself at 0 steps', R.pages_of('website/cart.php', used) == {'/cart.php': 0})
z = os.path.join(m, 'r.zip')
with zipfile.ZipFile(z, 'w') as f:
    f.writestr('app/lib/Orders.php', 'x'); f.writestr('website/index.php', 'x')
    f.writestr('release.json', json.dumps({'changes': [{'what': 'w', 'where': 'https://traversence.com/admin/backoffice/orders'}], 'also_changes': [{'page': '/shop.php', 'why': 'its cart line'}, {'page': '/x.php'}]}))
pages, exp = R.for_release(m, z)
t('a release: its own page (/), what it names, then the access pages; not /cart.php, which only its library reaches (2026-12-03)', pages == ['/', '/admin/backoffice/orders', '/dashboard.php', '/admin/'], pages)
t('… expected: its pages and what it names; also_changes only with a reason; no /faq.php unless faq.md changes', exp['pages'] == ['/', '/admin/backoffice/orders'] and exp['also_changes'] == [{'page': '/shop.php', 'why': 'its cart line'}], exp)
# #318 (2026-11-27): a file nearly every page loads (the shell's tv-ask.js) reaches them all but draws none of them
m2 = tempfile.mkdtemp()
def w2(p, s):
    full = os.path.join(m2, p); os.makedirs(os.path.dirname(full), exist_ok=True); open(full, 'w').write(s)
w2('sync-app/ui/admin-shell.php', "<?php\nfunction tv_admin_shell() { echo '<script src=\"/js/tv-ask.js\"></script>'; }\n")
w2('sync-app/lib/Lanes.php', "<?php\nfinal class Lanes { public static function all() {} }\n")
w2('sync-storage/js/tv-ask.js', "window.TvAsk = {};\n")
for n in ('a', 'b', 'c', 'd') + tuple('p%02d' % i for i in range(20)):
    w2('sync-storage/admin/%s.php' % n, "<?php\nrequire_once __DIR__ . '/../../app/ui/admin-shell.php'; tv_admin_shell();\n" + ("Lanes::all();\n" if n == 'a' else ''))
w2('sync-storage/admin/e.php', "<?php\necho 'no shell';\n")
z2 = os.path.join(m2, 'r.zip')
with zipfile.ZipFile(z2, 'w') as f:
    f.writestr('website/js/tv-ask.js', 'x'); f.writestr('app/lib/Lanes.php', 'x'); f.writestr('release.json', '{}')
_, e2 = R.for_release(m2, z2)
t('a file within NEAR of half the pages or more is shared', e2['shared'] == ['website/js/tv-ask.js'], e2)
t('… none of its pages is walked (2026-12-03): the look is its own pages and the access pages', e2['pages'] == ['/'] and _ == ['/', '/dashboard.php', '/admin/'], [_, e2['pages']])
t('… and the library\'s reach (Lanes, /admin/a.php) isn\'t looked at either', '/admin/a.php' not in _ and '/admin/a.php' not in e2['drawn'], e2['drawn'])
t('the earlier release: no shared file, so drawn is expected', exp['shared'] == [] and set(exp['drawn']) >= set(exp['pages']) - {'/shop.php'}, exp)

# the narrowed reach (Jason, 2026-11-28): a functions file the release changes reaches only the callers of what changed
m3 = tempfile.mkdtemp()
def w3(p, s):
    full = os.path.join(m3, p); os.makedirs(os.path.dirname(full), exist_ok=True); open(full, 'w').write(s)
DASH = "<?php\nfunction tv_admin_counts() { return 1; }\nfunction tv_admin_status() { return 'a'; }\nfunction tv_admin_dashboard() { return tv_admin_status(); }\n"
w3('sync-app/ui/admin-dashboard.php', DASH)
w3('sync-app/ui/section-rails.php', "<?php\nrequire_once __DIR__ . '/admin-dashboard.php';\nfunction tv_section_rail() { return tv_admin_counts(); }\n")
w3('sync-storage/admin/people.php', "<?php\nrequire_once __DIR__ . '/../../app/ui/section-rails.php';\necho tv_section_rail();\n")
w3('sync-storage/admin/dashboard.php', "<?php\nrequire_once __DIR__ . '/../../app/ui/admin-dashboard.php';\necho tv_admin_dashboard();\n")
def rel3(body):
    z3 = os.path.join(m3, 'r%d.zip' % (abs(hash(body)) % 10**6))
    with zipfile.ZipFile(z3, 'w') as f:
        f.writestr('app/ui/admin-dashboard.php', body); f.writestr('release.json', '{}')
    return R.for_release(m3, z3)[1]
e3 = rel3(DASH.replace("return 'a';", "return 'b';"))
t('narrowed: a change inside tv_admin_status reaches the dashboard that calls it, through its caller', '/admin/dashboard.php' in e3['pages'], e3)
t('narrowed: … not people.php, which loads the file only for tv_admin_counts (#329, #330)', '/admin/people.php' not in e3['pages'], e3)
e4 = rel3(DASH.replace('return 1;', 'return 2;'))
t('narrowed: a change in tv_admin_counts reaches people.php through the side menu', '/admin/people.php' in e4['pages'], e4)
e5 = rel3("<?php\nrequire_once 'x.php';\n" + DASH[6:])
t('narrowed: a change to the file\'s top-level code reaches every page that loads it, as before', '/admin/people.php' in e5['pages'] and '/admin/dashboard.php' in e5['pages'], e5)
t('changed_functions: closed over the file\'s own calls', R.changed_functions(DASH, DASH.replace("return 'a';", "return 'b';")) == {'tv_admin_status', 'tv_admin_dashboard'})
# Look only where it matters (0179 order 2; the CEO's order of 2026-12-03): a release whose files draw no page skips the looks
# at the pages its code reaches; only the access and 0066 look, on one public, one member and one admin page
z6 = os.path.join(tempfile.mkdtemp(), 'r6.zip')
with zipfile.ZipFile(z6, 'w') as f:
    f.writestr('app/lib/Lanes.php', 'x'); f.writestr('app/scripts/releases_tick.php', 'x'); f.writestr('website/api/releases-pull.php', 'x')
    f.writestr('app/migrations/2026-12-03_x.sql', 'x'); f.writestr('release.json', json.dumps({'changes': [{'what': 'w', 'where': 'https://traversence.com/admin/config/releases'}]}))
p6, e6 = R.for_release(m2, z6)
t('backend only: its pages are the access pages alone, not the four admin pages Lanes reaches, nor what it names', p6 == ['/', '/dashboard.php', '/admin/'], p6)
t('… nothing expected or drawn (layout, data and drift there go to the audit), its access pages and backend_only said', e6['pages'] == [] and e6['drawn'] == [] and e6['backend_only'] is True and e6['access_pages'] == p6, e6)
t('draws_pages: a page, a script, a UI part, an admin section, the FAQ, a storefront do', all(R.draws_pages([f]) for f in ('website/index.php', 'website/js/a.js', 'website/css/a.css', 'app/ui/faq.md', 'app/admin/sections.php', 'website/admin/router.php', 'trvgo/index.php')))
t('draws_pages: libraries, scripts, migrations, data and endpoints don\'t', not any(R.draws_pages([f]) for f in ('app/lib/X.php', 'app/scripts/a.php', 'app/migrations/x.sql', 'app/data/x.json', 'website/api/x.php', 'website/admin/api.php', 'website/user/api/x.php', 'release.json')))
z7 = os.path.join(tempfile.mkdtemp(), 'r7.zip')
with zipfile.ZipFile(z7, 'w') as f:
    f.writestr('sync-x', ''); f.writestr('website/admin/a.php', 'x'); f.writestr('release.json', '{}')
t('a small file (not shared) still brings the pages within NEAR of it', '/admin/a.php' in R.for_release(m2, z7)[0], R.for_release(m2, z7)[0])
mm = tempfile.mkdtemp(); os.makedirs(mm + '/sync-app/admin'); open(mm + '/sync-app/admin/manifests.php', 'w').write("'config' => ['sections' => ['control' => 1]]")
t('new_sections: an admin section not in the live manifest is new; one in it, and a page that isn\'t a section, aren\'t',
  R.new_sections(mm, ['/admin/config/identity', '/admin/config/control', '/faq.php'], {}) == ['/admin/config/identity'])
t('new_sections: the release names its own; no manifest to read names only those', R.new_sections(mm, [], {'new_pages': ['/admin/x/y']}) == ['/admin/x/y'] and R.new_sections('/nonexistent', ['/admin/a/b'], {}) == [])
print('\n%d passed, %d failed' % (ok, bad)); sys.exit(1 if bad else 0)
