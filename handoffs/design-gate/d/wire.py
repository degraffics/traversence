#!/usr/bin/env python3
"""Part (d)'s two calls, applied to the newest live copies just before zipping (start every file from the newest live copy):
the release card (sections.php, tv_admin_mod_releases) and the ticket page (control-console.php, tv_cb_wq_page) show the
before-and-after screens (app/admin/ba-screens.php).
   python3 wire.py <live sync-app> <build folder>"""
import sys, os
app, build = sys.argv[1], sys.argv[2]
os.makedirs(os.path.join(build, 'app', 'admin'), exist_ok=True)

p = os.path.join(app, 'admin', 'sections.php'); s = open(p, encoding='utf-8').read()
old = """                . '</summary><ul class="ak-note" style="list-style:none;padding-left:.2rem;margin:.3rem 0">' . $cl . '</ul></details>';
        }
        // what can be done now"""
assert s.count(old) == 1, 'sections: the checks fold'
s = s.replace(old, """                . '</summary><ul class="ak-note" style="list-style:none;padding-left:.2rem;margin:.3rem 0">' . $cl . '</ul></details>';
            // its pages at 1280 and 390, before and after, as the check saw them (queue move 25, part d)
            require_once __DIR__ . '/../lib/BeforeAfter.php'; if ($sc = BeforeAfter::screens((int) $r['id'])) { require_once __DIR__ . '/ba-screens.php'; $h .= tv_ba_screens((int) $r['id'], $sc); }
        }
        // what can be done now""")
open(os.path.join(build, 'app', 'admin', 'sections.php'), 'w', encoding='utf-8').write(s)

p = os.path.join(app, 'admin', 'control-console.php'); s = open(p, encoding='utf-8').read()
old = """    if (is_file(__DIR__ . '/design-review.php')) { require_once __DIR__ . '/design-review.php'; $h .= tv_cb_wq_design($pdo, $r); }"""
assert s.count(old) == 1, 'control-console: part a is live first'
s = s.replace(old, old + """
    // its release's pages at 1280 and 390, before and after (queue move 25, part d)
    if (trim((string) ($r['rel'] ?? '')) !== '' && is_file(__DIR__ . '/ba-screens.php')) { require_once __DIR__ . '/ba-screens.php'; $h .= tv_ba_screens_for_zip($pdo, (string) $r['rel']); }""")
open(os.path.join(build, 'app', 'admin', 'control-console.php'), 'w', encoding='utf-8').write(s)
print('wired: sections.php (the release card), control-console.php (the ticket page)')
