"""#708 evidence: deliveries/delivery-live-708.json reads live and every file it lists is on the live mirror byte for byte.
python3 tools/delivery-live-tests/record_vs_mirror.py <mirror folder>   (run from the repo root)"""
import hashlib, json, os, sys
mirror = sys.argv[1] if len(sys.argv) > 1 else 'traverse-3way-sync'
d = json.load(open('deliveries/delivery-live-708.json'))
fails = 0
def ok(c, w):
    global fails
    print(('  ok  ' if c else 'FAIL  ') + w); fails += 0 if c else 1
ok(d['status'] == 'live' and 'byte-checked' in d['live_in'], 'record status live: ' + d['live_in'])
ok(isinstance(d['files'], dict) and d['files'], 'files is a non-empty map')
for p, v in d['files'].items():
    m = os.path.join(mirror, p.replace('app/', 'sync-app/', 1).replace('website/', 'sync-storage/', 1))
    same = os.path.isfile(m) and hashlib.sha256(open(m, 'rb').read()).hexdigest() == v['sha256']
    ok(same and v['live'] is True, p + ' is on the mirror, bytes match, marked live')
sys.exit(1 if fails else 0)
