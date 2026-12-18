#!/usr/bin/env python3
"""The test tree: the live mirror with the release zip laid over it, and nothing else (ticket #2271; decisions/0184 §3's note).

    python3 tools/page-audit/layover.py <zip> --mirror <traverse-3way-sync checkout> --out <empty dir>

Why: the blank Support page (releases #789-#791) passed every test because the tests ran on a tree live doesn't have: the repo's
app/migrations/ file was in reach, and live keeps none (its migrations run at release and go). The tree is built from sync-app/,
sync-storage/ and sync-trvgo/ (as app/, website/, trvgo/) plus the zip's files, and never from this repo's handoffs/, tools/ or
design/. app/migrations/ is left out even when the zip carries it (a test that needs a table makes it from the code live keeps). Returns
what it left out. `build()` is used by donewhen.run_tests (strict) and by tests.
"""
import argparse, os, shutil, sys, zipfile
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import next_step  # noqa: E402

SITE = (('sync-app', 'app'), ('sync-storage', 'website'), ('sync-trvgo', 'trvgo'))
NOT_KEPT = ('app/migrations/',)


def build(mirror, zip_path, out):
    """Lay mirror + zip into `out`; returns {'files': n, 'left_out': [zip paths not laid]}."""
    left, n = [], 0
    for src, dst in SITE:
        s = os.path.join(mirror, src)
        if os.path.isdir(s):
            shutil.copytree(s, os.path.join(out, dst), symlinks=True, ignore=shutil.ignore_patterns('migrations') if dst == 'app' else None, dirs_exist_ok=True)
    if zip_path and os.path.exists(zip_path):
        with zipfile.ZipFile(zip_path) as z:
            for name in z.namelist():
                if name.endswith('/') or name == 'release.json' or '..' in name.split('/'):
                    continue
                if name.split('/')[0] not in ('app', 'website', 'trvgo'):
                    left.append(name); continue
                if name.startswith(NOT_KEPT):
                    left.append(name); continue
                d = os.path.join(out, name); os.makedirs(os.path.dirname(d), exist_ok=True)
                with open(d, 'wb') as f:
                    f.write(z.read(name))
                n += 1
    total = sum(len(fs) for _r, _d, fs in os.walk(out))
    return {'files': total, 'zip_laid': n, 'left_out': left}


def main(argv=None):
    ap = argparse.ArgumentParser()
    ap.add_argument('zip'); ap.add_argument('--mirror', required=True); ap.add_argument('--out', required=True)
    a = ap.parse_args(argv)
    if os.path.exists(a.out) and os.listdir(a.out):
        sys.exit(next_step.add('--out must be an empty or new directory', 'layover'))
    os.makedirs(a.out, exist_ok=True)
    r = build(a.mirror, a.zip, a.out)
    print('Test tree at %s: %d files (%d from the zip). Left out (live doesn\'t keep them): %s' % (a.out, r['files'], r['zip_laid'], ', '.join(r['left_out']) or 'nothing'))
    return 0


if __name__ == '__main__':
    sys.exit(main())
