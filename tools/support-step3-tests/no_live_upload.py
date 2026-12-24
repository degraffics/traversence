#!/usr/bin/env python3
"""Direct upload r3 (#2261), plan item 10: verifying the page made no live upload. Reads the delivery log in this repo (run from its root):
no deliveries/direct-*.json exists (a direct upload logs one), and release #788's record is Live.
  python3 tools/support-step3-tests/no_live_upload.py [<site app dir, ignored>]"""
import glob, json, os, re, sys
root = os.path.normpath(os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', '..'))
fails = 0
def ok(name, c, got=None):
    global fails
    print(('PASS ' if c else 'FAIL ') + name + ('' if c or got is None else ' - ' + str(got)[:200]))
    fails += 0 if c else 1
d = sorted(x for x in glob.glob(os.path.join(root, 'deliveries', 'direct-*.json')) if re.match(r'direct-\d{8}-\d{6}-', os.path.basename(x)))   # an upload's id: direct-YYYYMMDD-HHMMSS-xxxx
ok('no direct upload delivery is logged (deliveries/direct-<date>-<time>-*.json)', not d, [os.path.basename(x) for x in d])
r = glob.glob(os.path.join(root, 'deliveries', 'releases', '*-788-*.json'))
st = json.load(open(r[0])).get('state') if r else None
ok('release 788 record is live', st == 'live', st)
print('all %d passed' % 2 if not fails else '%d of 2 FAILED' % fails)
sys.exit(1 if fails else 0)
