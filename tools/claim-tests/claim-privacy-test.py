#!/usr/bin/env python3
"""#732: claim verification's privacy check: no number in logs (TwilioVerify::safe), none in replies, page and privacy text present."""
import subprocess, sys, os, re
# Where to read (support ticket twilio-verify-missing): the release check passes the laid-over site's app folder as argv[1]
# (donewhen.run_tests, also TV_APP), so its root holds app/ and website/; by hand, BUILD (a release's unzipped folder) over
# MIRROR (a traverse-3way-sync clone). It used to read only BUILD=/tmp/b732 and a relative mirror, so the check ran it
# against neither and said "missing app/lib/TwilioVerify.php" though the file is live.
APP = sys.argv[1] if len(sys.argv) > 1 else os.environ.get('TV_APP', '')
ROOTS = [os.path.dirname(os.path.abspath(APP))] if APP else []
ROOTS += [x for x in (os.environ.get('BUILD', ''), os.environ.get('MIRROR', 'traverse-3way-sync')) if x]
def src(*c):
    for base in ROOTS:
        for p in c:
            f = os.path.join(base, p)
            if os.path.exists(f): return open(f).read()
    sys.exit('missing %s (looked in %s)' % (c[0], ', '.join(ROOTS)))
ok = True
def chk(n, c):
    global ok; print(('PASS ' if c else 'FAIL ') + n); ok = ok and c
tv = src('app/lib/TwilioVerify.php', 'sync-app/lib/TwilioVerify.php')
hook = src('website/api/twilio-webhook.php', 'sync-storage/api/twilio-webhook.php')
claim = src('website/claim.php', 'sync-storage/claim.php')
js = src('website/js/claim.js', 'sync-storage/js/claim.js')
priv = src('website/privacy.php', 'sync-storage/privacy.php')
chk('claim page offers "Or confirm by text"', 'Or confirm by text' in js and 'claim.js' in claim)
chk('privacy page names Twilio', 'Twilio' in priv)
chk('every error_log in the webhook and TwilioVerify is masked', all('safe(' in l for f in (tv, hook) for l in f.splitlines() if 'error_log(' in l))
# FAILURE-IS-A-TICKET (support twilio-verify-missing): each catch that logs also opens one system ticket through
# SupportIntake::receive, and the text it hands the queue goes through safe() too (no number reaches a ticket either).
def catches(f):
    ls = f.splitlines()
    for i, l in enumerate(ls):
        if 'error_log(' in l and 'catch (' in ''.join(ls[max(0, i - 1):i + 1]):
            w = [l]
            for k in ls[i + 1:i + 4]:
                if k.startswith('}') or k.strip().startswith('header('): break
                w.append(k)
            yield l.strip()[:50], '\n'.join(w)
found = [(n, c) for n, f in (('TwilioVerify', tv), ('webhook', hook)) for c in catches(f)]
chk('the three logging catches are found (%d)' % len(found), len(found) >= 3)
for name, (head, w) in found:
    if True:
        r = w.split("SupportIntake::receive('system'", 1)
        chk(name + ' catch opens a ticket: ' + head, len(r) == 2)
        if len(r) == 2:
            call = r[1].split('], $pdo)', 1)[0]
            chk(name + ' ticket text masked: ' + head, "'detail' => self::safe(" in call or "'detail' => TwilioVerify::safe(" in call)
            chk(name + ' ticket names no raw message: ' + head, '$t->getMessage()' not in call.replace('safe($t->getMessage())', ''))
for l in tv.splitlines():
    if 'TwiML' in l or 'reply' in l.lower() and "'Traversence" in l:
        chk('reply has no number: ' + l.strip()[:50], not re.search(r'fmtPhone|listed\b|\$from', l.split("'Traversence")[-1]))
# run safe()
m = re.search(r'public static function safe.*?\n    }\n', tv, re.S)
chk('TwilioVerify::safe() exists', bool(m))
if not m:
    sys.exit(1)
code = "<?php class Database{} class Claims{} " + re.sub(r'^<\?php', '', tv).split('final class TwilioVerify', 1)[0].replace("require_once __DIR__ . '/Database.php';", '').replace("require_once __DIR__ . '/Claims.php';", '').replace('declare(strict_types=1);', '') + "final class TwilioVerify {" + m.group(0) + "} " + \
  "foreach (['SQLSTATE bad (480) 555-1234 x','from +1 480-555-1234 and 4805551234','code TV-1234 id 12','a 123456 b'] as $m) echo TwilioVerify::safe($m), \"\\n\";"
out = subprocess.run(['php', '-r', code.replace('<?php', '', 1)], capture_output=True, text=True)
lines = out.stdout.splitlines()
chk('php ran: ' + out.stderr[:80], len(lines) == 4)
if len(lines) == 4:
    chk('formatted number masked', '555-1234' not in lines[0] and '34' in lines[0])
    chk('plain and +1 numbers masked', '4805551234' not in lines[1] and '555-1234' not in lines[1])
    chk('short codes kept', 'TV-1234' in lines[2] and '12' in lines[2] and lines[3] == 'a 123456 b')
sys.exit(0 if ok else 1)
