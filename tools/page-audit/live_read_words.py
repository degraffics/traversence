#!/usr/bin/env python3
"""tools/page-audit/live_read_words.py — sm-liveread-words (support move 636; No-go move 1214): the checked results a live-read.yml run
put in its log. The repository is public, so no page's words are ever in the log: a session runs live-read.yml with `expect` (what each
page must show, tools/page-audit/live-read-checks.mjs) and the log says only:
  CHECK PASS|FAIL|UNREAD <page> <key>      CHECK VALUE <page> <key> <n>…      CHECK BAD <key> <why>
The same lines carry a verify's Done-when results (words1…, its selector checks' keys), the site share
(CHECK VALUE site-share share <site> <total>) and the queue export's size (CHECK VALUE queue tickets <open> <releases>).
This reads the run's job logs through gh api (api.github.com; the artifact's blob host is refused here), prints the results, then deletes
the run's log (the TO_LOG rule; --keep to read it again first).

  python3 tools/page-audit/live_read_words.py <run id>              every result: PASS/FAIL <page> <key> [numbers]
  python3 tools/page-audit/live_read_words.py <run id> <key>        one check's results (every page it ran on)
  python3 tools/page-audit/live_read_words.py <run id> --json       {key: [{page, ok, values}]}
  python3 tools/page-audit/live_read_words.py --log <file> [<key>]  the same from a saved log (tests; nothing deleted)
  python3 tools/page-audit/live_read_words.py --open <artifact.zip|.tgz.enc> --out <dir>   a sealed artifact's files (LIVE_READ_KEY set;
      sm-liveread-artifact: the artifact is sealed to that secret, since the repository is public; tools/page-audit/sealed.py)
Exit 0 every result shown passed; 1 a FAIL or a BAD check, or no results (no expect given?); 2 the log couldn't be read.
"""
import argparse, json, os, re, subprocess, sys

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))

REPO = 'repos/degraffics/traversence/actions'
STAMP = re.compile(r'^\ufeff?\d{4}-\d\d-\d\dT[\d:.]+Z ?')
LINE = re.compile(r'^CHECK (PASS|FAIL|UNREAD|VALUE|BAD) (\S+)(?: (.*))?$')


def results(log):
    """-> ({key: [{'page', 'ok', 'values'}]}, [(key, why)]) from the CHECK lines of a log, in order."""
    out, bad = {}, []
    for ln in (log or '').splitlines():
        m = LINE.match(STAMP.sub('', ln.lstrip('\ufeff')).strip())
        if not m:
            continue
        kind, a, rest = m.group(1), m.group(2), (m.group(3) or '').strip()
        if kind == 'BAD':
            bad.append((a, rest))
            continue
        key, _, tail = rest.partition(' ')
        if not key:
            continue
        rows = out.setdefault(key, [])
        if kind == 'VALUE':
            for r in reversed(rows):
                if r['page'] == a:
                    r['values'] = tail.split()
                    break
        else:
            rows.append({'page': a, 'ok': kind == 'PASS', 'values': []} if kind != 'UNREAD' else {'page': a, 'ok': False, 'unread': True, 'values': []})
    return out, bad


def gh(*a):
    return subprocess.run(['gh', 'api', *a], capture_output=True, text=True)


def run_log(run_id):
    p = gh('%s/runs/%d/jobs' % (REPO, run_id), '--jq', '.jobs[].id')
    if p.returncode:
        raise OSError("run %d: its jobs couldn't be read: %s" % (run_id, (p.stderr or p.stdout).strip()[:200]))
    logs = []
    for jid in p.stdout.split():
        q = gh('%s/jobs/%s/logs' % (REPO, jid))
        if q.returncode:
            raise OSError("run %d: job %s's log couldn't be read (deleted already?): %s" % (run_id, jid, (q.stderr or q.stdout).strip()[:200]))
        logs.append(q.stdout)
    return '\n'.join(logs)


def main(argv=None):
    ap = argparse.ArgumentParser(description=__doc__.split('\n')[0])
    ap.add_argument('run', nargs='?', help="live-read.yml's run id")
    ap.add_argument('key', nargs='?', help="one check's key")
    ap.add_argument('--json', action='store_true')
    ap.add_argument('--log', help='a saved log instead of a run (nothing deleted)')
    ap.add_argument('--keep', action='store_true', help="don't delete the run's log after reading")
    ap.add_argument('--open', help='a sealed artifact to open (LIVE_READ_KEY in the environment)')
    ap.add_argument('--out', help='where --open puts its files')
    a = ap.parse_args(argv)
    if a.open:
        import sealed
        if not a.out:
            ap.error('--open needs --out')
        try:
            with open(a.open, 'rb') as f:
                files = sealed.unseal(f.read())
        except (OSError, sealed.SealError) as e:
            print("the sealed artifact couldn't be opened: %s" % e, file=sys.stderr)
            return 2
        os.makedirs(a.out, exist_ok=True)
        for n, b in files.items():
            if re.fullmatch(r'[\w.-]{1,120}', n):
                with open(os.path.join(a.out, n), 'wb') as g:
                    g.write(b)
                print(n)
        return 0
    if a.log and a.run is not None and a.key is None:   # --log FILE KEY: argparse takes KEY as the run
        a.key, a.run = a.run, None
    if not a.log:
        if a.run is None or not a.run.isdigit():
            ap.error('a run id (digits) or --log')
        a.run = int(a.run)
    try:
        if a.log:
            with open(a.log, encoding='utf-8') as f:
                log = f.read()
        else:
            log = run_log(a.run)
    except OSError as e:
        print("the log couldn't be read: %s" % e, file=sys.stderr)
        return 2
    found, bad = results(log)
    if not a.log and not a.keep:
        d = gh('-X', 'DELETE', '%s/runs/%d/logs' % (REPO, a.run))
        if d.returncode:
            print("::warning:: run %d's log wasn't deleted: %s" % (a.run, (d.stderr or d.stdout).strip()[:200]), file=sys.stderr)
    for k, why in bad:
        print('BAD %s %s' % (k, why), file=sys.stderr)
    if a.key:
        if a.key not in found:
            print('no results for "%s"; the log has: %s' % (a.key, ', '.join(found) or 'none'), file=sys.stderr)
            return 1
        found = {a.key: found[a.key]}
    if not found:
        print('no checked results in this log (was the run started with expect?)', file=sys.stderr)
        return 1
    if a.json:
        print(json.dumps(found, indent=1))
    else:
        for k, rows in found.items():
            for r in rows:
                print(' '.join(['PASS' if r['ok'] else 'UNREAD' if r.get('unread') else 'FAIL', r['page'], k] + r['values']))
    return 0 if all(r['ok'] for rows in found.values() for r in rows) and not bad else 1


if __name__ == '__main__':
    sys.exit(main())
