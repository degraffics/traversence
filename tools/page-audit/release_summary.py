#!/usr/bin/env python3
"""One release's status in one short block, read only from git: no session polling, no network, no writes
(Jason, 2026-12-02: "a read-only T2 tool that reads the release record, git timeline, beforeafter verdict,
deliveries/<zip>.json byte check, and release.json flags to output one short status block").

  python3 tools/page-audit/release_summary.py 381          # after `git fetch origin main` (or a pull)

Reads: deliveries/releases/*-<N>-*.json (the site's record), `git log --grep "Release #<N>:"` (the timeline),
site-audit/results/beforeafter/<N>.json (the look's verdict), deliveries/<zip>.json (deliveries.py's byte check),
and the release's release.json in handoffs/ (review flag, ticket). Prints one block ending in a status line:
READY FOR PASS, BLOCKED, LIVE AND VERIFIED, LIVE NOT YET VERIFIED, WITHDRAWN, or IN PROGRESS. Exit 0 always.
"""
import glob, json, os, subprocess, sys

ROOT = os.path.normpath(os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', '..'))


def load(path):
    try:
        with open(path, encoding='utf-8') as f:
            return json.load(f)
    except (OSError, ValueError):
        return None


def record(n):
    for f in sorted(glob.glob(os.path.join(ROOT, 'deliveries', 'releases', f'*-{n}-*.json'))):
        r = load(f)
        if r and str(r.get('id')) == str(n):
            return r
    return None


def timeline(n):
    try:
        out = subprocess.run(['git', '-C', ROOT, 'log', 'origin/main', '--reverse', '--format=%cI|%s', '--grep', f'Release #{n}:'],
                             capture_output=True, text=True, timeout=30).stdout
    except (OSError, subprocess.SubprocessError):
        return []
    return [l.split('|', 1) for l in out.splitlines() if f'Release #{n}:' in l]


def release_json(zipname):
    for f in glob.glob(os.path.join(ROOT, 'handoffs', '**', 'release.json'), recursive=True):
        if os.path.basename(os.path.dirname(os.path.dirname(f))) + '.zip' == zipname or os.path.basename(os.path.dirname(f)) + '.zip' == zipname:
            return load(f)
    return None


def main(n):
    r = record(n)
    if not r:
        print(f'Release #{n}: no record in deliveries/releases/ (fetch origin main first).')
        return
    z = r.get('zip', '')
    lines = [f"Release #{n}: {r.get('title', '')}", f"  zip: {z}   state: {r.get('state')}   step: {r.get('step')}   paused: {r.get('paused')}"]
    rj = release_json(z) or {}
    if rj:
        lines.append(f"  ticket: {rj.get('ticket', '-')}   review stop: {bool(rj.get('review'))}")
    for at, msg in timeline(n):
        lines.append(f"  {at[:16].replace('T', ' ')} {at[19:]}  {msg.split(':', 1)[1].strip()[:90]}")
    checks = r.get('checks') or {}
    if isinstance(checks, dict) and checks:
        bad = [i for i in checks.get('items', []) if isinstance(i, list) and len(i) > 1 and i[1] not in (True, 'ok', 'pass', 1)]
        lines.append(f"  checks ({checks.get('where', '?')}): {'ok' if checks.get('ok') else 'FAILED'}" + (f', {len(bad)} not ok' if bad else ''))
    v = load(os.path.join(ROOT, 'site-audit', 'results', 'beforeafter', f'{n}.json'))
    if v:
        lines.append(f"  before/after look: {v.get('verdict')} ({v.get('phase', '')})" + (f" first: {str(v.get('first'))[:100]}" if v.get('verdict') != 'pass' else ''))
    d = load(os.path.join(ROOT, 'deliveries', z.replace('.zip', '.json'))) if z else None
    files = (d or {}).get('files') or {}
    on_live = sum(1 for x in files.values() if isinstance(x, dict) and x.get('live'))
    if d:
        lines.append(f"  byte check: {d.get('status')}, {on_live} of {len(files)} files on live" + (f" ({d.get('live_in')})" if d.get('live_in') else ''))
    st = r.get('state')
    if st == 'withdrawn':
        status = 'WITHDRAWN'
    elif st == 'live':
        status = 'LIVE AND VERIFIED' if d and files and on_live == len(files) else 'LIVE, NOT YET VERIFIED (sync and deliveries.py verify)'
    elif (v and v.get('verdict') == 'block') or (isinstance(checks, dict) and checks and not checks.get('ok')):
        status = 'BLOCKED'
    elif st == 'staged' and (not checks or checks.get('ok')):
        status = 'READY FOR PASS' if rj.get('review') else 'ON STAGING (publishes on its checks)'
    else:
        status = 'IN PROGRESS'
    lines.append(f'  STATUS: {status}')
    print('\n'.join(lines))


if __name__ == '__main__':
    if len(sys.argv) != 2 or not sys.argv[1].lstrip('#').isdigit():
        sys.exit('usage: release_summary.py <release number>')
    main(sys.argv[1].lstrip('#'))
