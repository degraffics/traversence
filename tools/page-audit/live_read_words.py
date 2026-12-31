#!/usr/bin/env python3
"""tools/page-audit/live_read_words.py — sm-liveread-words (support move 636): the page words a live-read.yml run printed in its log.

A session can't fetch a run's artifact (the blob host is refused), so live-read.yml run with to_log=true prints each page's words between
markers (tools/page-audit/live-read-words.mjs): '=== WORDS BEGIN <name> ===', 'WORDSB64 i/n <base64>' lines, '=== WORDS END <name> ==='.
This reads the run's job log through gh api (api.github.com), decodes the blocks, prints the page asked for, then deletes the run's log
(the TO_LOG rule: a log with live words is deleted once read; --keep to read it again first).

  python3 tools/page-audit/live_read_words.py <run id>                 the names of the pages in the log
  python3 tools/page-audit/live_read_words.py <run id> <name>          that page's words (a name, or the start of one: site-share-1280)
  python3 tools/page-audit/live_read_words.py <run id> --all           every page, each under '## <name>'
  python3 tools/page-audit/live_read_words.py --log <file> [<name>]    the same from a saved log (tests; nothing deleted)
Exit 0 read; 1 no such page or no words in the log (to_log was false?); 2 the log couldn't be read.
"""
import argparse, base64, re, subprocess, sys

REPO = 'repos/degraffics/traversence/actions'
STAMP = re.compile(r'^\ufeff?\d{4}-\d\d-\d\dT[\d:.]+Z ?')
BEGIN = re.compile(r'^=== WORDS BEGIN ([A-Za-z0-9._-]+) ===$')
CHUNK = re.compile(r'^WORDSB64 (\d+)/(\d+) ([A-Za-z0-9+/=]*)$')


def pages(log):
    """-> {name: words} for every complete block in the log, in order (a block without its END, or with a chunk missing, is left out)."""
    out, name, parts, want = {}, None, [], 0
    for ln in (log or '').splitlines():
        body = STAMP.sub('', ln.lstrip('\ufeff')).rstrip('\r')
        m = BEGIN.match(body.strip())
        if m:
            name, parts, want = m.group(1), [], 0
            continue
        if name is None:
            continue
        if body.strip() == '=== WORDS END %s ===' % name:
            if want and len(parts) == want and [p[0] for p in parts] == list(range(1, want + 1)):
                out[name] = base64.b64decode(''.join(p[1] for p in parts)).decode('utf-8', 'replace')
            name = None
            continue
        c = CHUNK.match(body.strip())
        if c:
            parts.append((int(c.group(1)), c.group(3)))
            want = int(c.group(2))
    return out


def pick(found, name):
    """The page named exactly, else the only one whose name starts with it; None when none or several."""
    if name in found:
        return name
    m = [k for k in found if k.startswith(name)]
    return m[0] if len(m) == 1 else None


def gh(*a):
    return subprocess.run(['gh', 'api', *a], capture_output=True, text=True)


def run_log(run_id):
    p = gh('%s/runs/%d/jobs' % (REPO, run_id), '--jq', '.jobs[].id')
    if p.returncode:
        raise SystemExit('run %d: its jobs couldn\'t be read: %s' % (run_id, (p.stderr or p.stdout).strip()[:200]))
    logs = []
    for jid in p.stdout.split():
        q = gh('%s/jobs/%s/logs' % (REPO, jid))
        if q.returncode:
            raise SystemExit('run %d: job %s\'s log couldn\'t be read (deleted already?): %s' % (run_id, jid, (q.stderr or q.stdout).strip()[:200]))
        logs.append(q.stdout)
    return '\n'.join(logs)


def main(argv=None):
    ap = argparse.ArgumentParser(description=__doc__.split('\n')[0])
    ap.add_argument('run', nargs='?', help="live-read.yml's run id")
    ap.add_argument('name', nargs='?', help="a page's name, or the start of one")
    ap.add_argument('--all', action='store_true')
    ap.add_argument('--log', help='a saved log instead of a run (nothing deleted)')
    ap.add_argument('--keep', action='store_true', help="don't delete the run's log after reading")
    a = ap.parse_args(argv)
    if a.log and a.run is not None and a.name is None:   # --log file NAME: argparse takes NAME as the run
        a.name, a.run = a.run, None
    if not a.log:
        if a.run is None or not a.run.isdigit():
            ap.error('a run id (digits) or --log')
        a.run = int(a.run)
    try:
        log = open(a.log, encoding='utf-8').read() if a.log else run_log(a.run)
    except OSError as e:
        print('the log couldn\'t be read: %s' % e, file=sys.stderr)
        return 2
    found = pages(log)
    if not a.log and not a.keep:
        d = gh('-X', 'DELETE', '%s/runs/%d/logs' % (REPO, a.run))
        if d.returncode:
            print('::warning:: run %d\'s log wasn\'t deleted: %s' % (a.run, (d.stderr or d.stdout).strip()[:200]), file=sys.stderr)
    if not found:
        print('no page words in this log (was the run started with to_log=true?)', file=sys.stderr)
        return 1
    if a.all:
        for k, v in found.items():
            print('## %s\n%s' % (k, v))
        return 0
    if not a.name:
        print('\n'.join(found))
        return 0
    k = pick(found, a.name)
    if not k:
        print('no single page named "%s"; the log has: %s' % (a.name, ', '.join(found)), file=sys.stderr)
        return 1
    sys.stdout.write(found[k] if found[k].endswith('\n') else found[k] + '\n')
    return 0


if __name__ == '__main__':
    sys.exit(main())
