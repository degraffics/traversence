#!/usr/bin/env python3
"""#2383 Done-when 4: one full release from handover to live with no person approving a step.

    python3 tools/page-audit/no_person.py <ticket>

Reads the ticket's moves (releases/queue-moves.json's history on main, release_send.moves_history) and the PR on GitHub:
- release-send's record "Sent and merged by code (release-send): PR #N <zip> …, run <link>";
- that PR's merged_by is github-actions[bot] (the workflow's token), never a person;
- the zip's "Live … byte-checked" record after it;
- the session manager's record of its list_events read over the window (handover PR opened to the Live record): "no person: 0
  permission_response events in <session>" (a script can't call list_events; the session manager records the read).
Exit 0 when all four hold, 1 with what is missing.
"""
import re, sys, os

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import release_send  # noqa: E402

SENT = re.compile(r'Sent and merged by code \(release-send\): PR #(\d+) ([\w.-]+)\.zip')
NOPERSON = re.compile(r'no person: 0 permission_response events in (session_\w+)')


def verdict(moves, merged_by, live_log=''):
    """Pure: (ok, missing). moves: the ticket's moves in order; merged_by: {pr number: login}; live_log: main's commit subjects (the
    site's sync writes "Delivery <stem>: live (release #N, byte-checked)" as a commit, not a ticket move: #2380's proof run, f73fb9f)."""
    bodies = [(int(m.get('n') or 0), str((m.get('record') or {}).get('body', ''))) for m in moves]
    sent = [(n, SENT.search(b)) for n, b in bodies if SENT.search(b)]
    if not sent:
        return False, ['no release-send record "Sent and merged by code" on the ticket']
    n0, m = sent[-1]
    pr, stem = int(m.group(1)), m.group(2)
    missing = []
    if merged_by.get(pr) != 'github-actions[bot]':
        missing.append('PR #%d was merged by %s, not the workflow' % (pr, merged_by.get(pr) or 'nobody yet'))
    live = [n for n, b in bodies if n > n0 and stem in b and re.search(r'\bLive\b', b) and 'byte-checked' in b]
    if not live and re.search(r'^Delivery %s: live \(release #\d+, byte-checked\)' % re.escape(stem), live_log or '', re.M):
        live = ['commit']
    if not live:
        missing.append('no "Live … byte-checked" record for %s.zip after move %d' % (stem, n0))
    if not any(NOPERSON.search(b) for n, b in bodies if n > n0):
        missing.append('no session manager record "no person: 0 permission_response events in <session>" over the window')
    return not missing, missing


def main(argv=None):
    argv = argv if argv is not None else sys.argv[1:]
    if len(argv) != 1 or not argv[0].isdigit():
        sys.exit('no_person.py <ticket>')
    t = int(argv[0])
    release_send.git('fetch', '-q', 'origin', 'main', check=False)
    moves = release_send.moves_history(t)
    gh, merged = release_send.GH(), {}
    for n, b in [(0, str((m.get('record') or {}).get('body', ''))) for m in moves]:
        s = SENT.search(b)
        if s:
            ok, pr = gh.api('pulls/%s' % s.group(1))
            merged[int(s.group(1))] = ((pr or {}).get('merged_by') or {}).get('login', '') if ok else ''
    log = release_send.git('log', '--format=%s', '-n', '2000', 'origin/main', check=False)
    ok, missing = verdict(moves, merged, log)
    print('Done-when 4 holds: no person approved a step.' if ok else 'Not yet: ' + '; '.join(missing))
    return 0 if ok else 1


if __name__ == '__main__':
    sys.exit(main())
