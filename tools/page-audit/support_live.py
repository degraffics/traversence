#!/usr/bin/env python3
"""Which delivery just went live with Support files (ticket #2271; .github/workflows/support-live-read.yml).

    python3 tools/page-audit/support_live.py <before sha> <after sha>

Prints "SUPPORT <zip>" for each deliveries/*.json that changed between the two commits, is "live" now and was not "live" before, and whose
files include a Support page, endpoint or library. Anything else prints nothing, so the workflow starts no read.
"""
import json, os, re, subprocess, sys

SUPPORT = re.compile(r'(?:^|/)(?:support[\w.-]*|Support\w*)\.(?:php|js|css)$|^app/admin/support', re.I)


def show(sha, path):
    r = subprocess.run(['git', 'show', '%s:%s' % (sha, path)], capture_output=True, text=True)
    try:
        return json.loads(r.stdout) if r.returncode == 0 else {}
    except ValueError:
        return {}


def went_live(before, after):
    return after.get('status') == 'live' and before.get('status') != 'live'


def support_files(delivery):
    return sorted(f for f in (delivery.get('files') or {}) if SUPPORT.search(f))


def main(argv):
    before, after = argv[1], argv[2]
    if not before or set(before) == {'0'}:
        before = after + '~1'
    names = subprocess.run(['git', 'diff', '--name-only', before, after, '--', 'deliveries/'], capture_output=True, text=True).stdout.split()
    for n in names:
        if not n.endswith('.json'):
            continue
        b, a = show(before, n), show(after, n)
        if not went_live(b, a):
            continue
        # r5i: a release whose own Done-when names a Support page is read too, whatever files it carries (its own release is its first proof)
        sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
        import support_verify
        if support_files(a) or support_verify.names_support(support_verify.release_of(a.get('zip', ''))):
            print('SUPPORT %s (live_in: %s; %s)' % (a.get('zip', n), a.get('live_in', ''), ', '.join(support_files(a))[:200]))
    return 0


if __name__ == '__main__':
    sys.exit(main(sys.argv))
