#!/usr/bin/env python3
"""#732: claim verification's privacy check: no number in logs (TwilioVerify::safe), none in replies, page and privacy text present."""
import subprocess, sys, os, re
R = os.environ.get('MIRROR', 'traverse-3way-sync')
B = os.environ.get('BUILD', '/tmp/b732')
def src(*c):
    for base in (B, R):
        for p in c:
            f = os.path.join(base, p)
            if os.path.exists(f): return open(f).read()
    sys.exit('missing ' + c[0])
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
for l in tv.splitlines():
    if 'TwiML' in l or 'reply' in l.lower() and "'Traversence" in l:
        chk('reply has no number: ' + l.strip()[:50], not re.search(r'fmtPhone|listed\b|\$from', l.split("'Traversence")[-1]))
# run safe()
code = "<?php class Database{} class Claims{} " + re.sub(r'^<\?php', '', tv).split('final class TwilioVerify', 1)[0].replace("require_once __DIR__ . '/Database.php';", '').replace("require_once __DIR__ . '/Claims.php';", '').replace('declare(strict_types=1);', '') + "final class TwilioVerify {" + re.search(r'public static function safe.*?\n    }\n', tv, re.S).group(0) + "} " + \
  "foreach (['SQLSTATE bad (480) 555-1234 x','from +1 480-555-1234 and 4805551234','code TV-1234 id 12','a 123456 b'] as $m) echo TwilioVerify::safe($m), \"\\n\";"
out = subprocess.run(['php', '-r', code.replace('<?php', '', 1)], capture_output=True, text=True)
lines = out.stdout.splitlines()
chk('php ran: ' + out.stderr[:80], len(lines) == 4)
if len(lines) == 4:
    chk('formatted number masked', '555-1234' not in lines[0] and '34' in lines[0])
    chk('plain and +1 numbers masked', '4805551234' not in lines[1] and '555-1234' not in lines[1])
    chk('short codes kept', 'TV-1234' in lines[2] and '12' in lines[2] and lines[3] == 'a 123456 b')
sys.exit(0 if ok else 1)
