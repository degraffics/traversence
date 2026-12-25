#!/usr/bin/env python3
"""#2487 (its Done when: "design_review_2487-test passes"): the design review of the support queue list and ticket page is complete.
Reads the ticket's design records (its "design" moves) and the mockup's folder. It passes only when:
  1. the last recorded mockup names files at 1280 and at 390, and every file it names is here;
  2. what was reviewed is what is here: manifest.json (written by --manifest) holds each file's SHA-256, its own SHA-256 is in the
     mockup move's note, and every state in the README's table has its shot at both widths; result.json (written by check.mjs when
     every state passes) is of these same files;
  3. every named role, the ADR manager always among them, passed that mockup (a newer mockup asks each again), and nobody's last word
     on it is "changes"; each review is recorded under its own role's name, never the designer's; a role leaves the list only by the
     Project Manager's move, with its reason, and the roles first named (ROLES) are asked for even if their move is gone;
  4. the Project Manager's own session approved it after the last pass;
  5. the README gives each audit finding (A1 to P2) and each folded-in fault (F1 to F8) a change or a reason it stays, in words.
releases/queue-moves.json keeps only recent moves (about six hours), so the ticket's design moves are read from git: each commit on main that
recorded one ("Queue: … design 2487") still holds it whole. design/mockups/2487/records.json keeps a copy for a reader (--collect). A kept move
that no commit holds fails, and so does one the copy is missing.
    python3 tools/support-step5-tests/design_review_2487.py              (exit 0: complete; 1: what is missing, one line each)
    python3 tools/support-step5-tests/design_review_2487.py --manifest   (hash the mockup's files; prints what the mockup's note must carry)
    python3 tools/support-step5-tests/design_review_2487.py --collect    (keep the newest moves)
    python3 tools/support-step5-tests/design_review_2487.py --self       (the check itself: every way it must refuse)"""
import copy, hashlib, json, os, re, subprocess, sys

ROOT = os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', '..')
DIR = os.path.join(ROOT, 'design', 'mockups', '2487')
KEPT = os.path.join(DIR, 'records.json')
MANIFEST = os.path.join(DIR, 'manifest.json')
CHECKED = ['support-queue-2487.html', 'README.md', 'check.mjs', 'shots.py']
ID = 2487
ROWS = [p + str(i) for p, n in (('A', 8), ('B', 16), ('C', 7), ('P', 2), ('F', 8)) for i in range(1, n + 1)]
PM = ('session_01CXLi5i9BvotZMgLbweXvpN',)      # the Project Manager on this ticket; a hand-over adds the next session here
ROLES = {'adr-manager': 'ADR manager', 'ui-ux-reviewer': 'UI/UX reviewer', 'cognitive-load': 'Simplicity Guardian', 'editorial-director': 'Editorial Director',
         'content-editor': 'Editor', 'release-qa-lead': 'Release & QA', 'advocate-staff-views': 'Staff Views advocate', 'privacy-guards': 'Privacy'}
START = '2026-12-25 00:00 +0000'               # the day this ticket began: how far back git is read
PLACEHOLDER = re.compile(r'\b(tbd|tbc|todo|fixme|n/?a|later|placeholder|lorem|not (?:done|decided|started)|nothing (?:was|is|has been) (?:done|changed)|(?:to be|will be) (?:done|decided))\b', re.I)


def sha(b): return hashlib.sha256(b).hexdigest()


def reviewed_files():
    """Every file a reviewer judges, by its path from the ticket's folder."""
    shots = sorted(f for f in os.listdir(os.path.join(DIR, 'shots')) if f.endswith('.png'))
    return CHECKED + ['result.json'] + ['shots/' + f for f in shots]


def read(f):
    p = os.path.join(DIR, f)
    return open(p, 'rb').read() if os.path.exists(p) else None


def queue_moves():
    d = json.load(open(os.path.join(ROOT, 'releases', 'queue-moves.json'), encoding='utf-8'))
    return [m for m in d['moves'] if m.get('id') == ID and isinstance(m.get('design'), dict)]


def git(*a):
    r = subprocess.run(['git', '-C', ROOT] + list(a), capture_output=True, text=True)
    return r.stdout if r.returncode == 0 else ''


def history_moves():
    """Every design move of this ticket as main's commits recorded it, by number; and whether git reaches back to the ticket's first day."""
    out = {}
    for c in git('log', 'origin/main', '--since=' + START, '--grep=design %d$' % ID, '--format=%H', '--', 'releases/queue-moves.json').split():
        for m in json.loads(git('show', c + ':releases/queue-moves.json') or '{"moves":[]}')['moves']:
            if m.get('id') == ID and isinstance(m.get('design'), dict): out.setdefault(m['n'], m)
    return out, bool(git('log', 'origin/main', '--until=' + START, '-1', '--format=%H').strip())


def kept_moves():
    return json.load(open(KEPT, encoding='utf-8')) if os.path.exists(KEPT) else []


def problems(moves, readme, exists, manifest, hashes, result):
    """What is missing, in plain words; [] when the review is complete. manifest: manifest.json's bytes, or None; hashes: file -> SHA-256 now."""
    out, named, mock, passed, approved = [], set(ROLES), None, {}, 0
    for m in sorted(moves, key=lambda x: x['n']):
        d = m['design']; k, role = d.get('kind'), d.get('role') or ''
        by_pm = any(s in (m.get('session') or '') for s in PM)
        if k == 'name': named.add(role)
        elif k == 'unname':
            if role == 'adr-manager' or not by_pm or len((d.get('note') or '').split()) < 4:
                out.append('move %d takes %s off without the Project Manager and a reason, so it still counts' % (m['n'], role))
            else: named.discard(role); passed.pop(role, None)
        elif k == 'mockup': mock, passed, approved = m, {}, 0
        elif k == 'review':
            who = re.split(r'\s*\(', m.get('session') or '')[0].strip().lower()
            if role in ROLES and not who.startswith(ROLES[role].lower()): out.append('move %d reviews as %s but was recorded by "%s": it does not count' % (m['n'], role, who))
            elif mock and who == re.split(r'\s*\(', mock.get('session') or '')[0].strip().lower(): out.append('move %d reviews as %s but was recorded by the mockup\'s own designer: it does not count' % (m['n'], role))
            else: passed[role] = d.get('verdict')
            approved = 0
        elif k == 'approve': approved = m['n'] if by_pm and mock and all(passed.get(r) == 'pass' for r in named) else 0
    if not mock: return out + ['no mockup is recorded']
    ref = mock['design'].get('ref') or mock['design'].get('link') or ''
    files = re.findall(r'design/[\w./-]+\.(?:png|html)', ref)
    for w in ('1280', '390'):
        if not any(f.endswith('-%s.png' % w) for f in files): out.append('the mockup (move %d) names no file at %s' % (mock['n'], w))
    out += ['the mockup names %s, which is not here' % f for f in files if not exists(f)]
    # what was reviewed is what is here
    if manifest is None: out.append('manifest.json is not here')
    else:
        if sha(manifest) not in (mock['design'].get('note') or ''): out.append('the mockup (move %d) does not carry the SHA-256 of manifest.json: record the mockup again' % mock['n'])
        kept = json.loads(manifest)
        out += ['%s is not the file that was reviewed' % f for f in sorted(set(kept) | set(hashes)) if kept.get(f) != hashes.get(f)]
    if result is None: out.append('result.json is not here: run check.mjs in full, and it must pass')
    else:
        got = json.loads(result); want = {f: h for f, h in hashes.items() if f in CHECKED or f.startswith('shots/')}
        if got.get('passed') != 'All pass' or got.get('files') != want: out.append('the last full pass of check.mjs was not on these files: run it again')
    shots = re.findall(r'^\|\s*`#[\w-]+`\s*\|[^|]*\|\s*`([\w-]+)`\s*\|', readme, re.M)
    if not shots: out.append("the README's table names no state")
    out += ['shots/%s-%s.png is not here' % (s, w) for s in shots for w in ('1280', '390') if 'shots/%s-%s.png' % (s, w) not in hashes]
    if len(named) < 2: out.append('no specialist is named')
    out += ['%s has not passed the last mockup (move %d)%s' % (r, mock['n'], ': changes asked' if passed.get(r) == 'changes' else '')
            for r in sorted(named) if passed.get(r) != 'pass']
    out += ['%s, not a named role, asked for changes on the last mockup' % r for r in sorted(set(passed) - named) if passed[r] != 'pass']
    if not approved: out.append('the Project Manager has not approved it since the last pass')
    for f in ROWS:
        row = re.search(r'^\|\s*%s\s*\|(.*)\|\s*$' % f, readme, re.M); say = row.group(1) if row else ''
        if len(re.findall(r'[A-Za-z]{2,}', say)) < 4 or PLACEHOLDER.search(say): out.append("the README's map gives %s no change and no reason" % f)
    return out


def self_test():
    n = [0]; pm = 'Session (%s)' % PM[0]
    def mv(kind, role='', by='', **k):
        n[0] += 1; by = by or ('UI/UX designer' if kind == 'mockup' else ROLES.get(role, 'A role')) + ' (session_x)'; return {'n': n[0], 'id': ID, 'session': by, 'design': dict({'kind': kind, 'role': role}, **k)}
    readme = '| `#a` | One state | `a` |\n' + '\n'.join('| %s | changed in the first step |' % f for f in ROWS)
    hashes = {'support-queue-2487.html': '1', 'result.json': '9', 'shots/a-1280.png': '2', 'shots/a-390.png': '3'}
    res = json.dumps({'passed': 'All pass', 'files': {k: v for k, v in hashes.items() if k != 'result.json'}}).encode()
    man = json.dumps(hashes).encode(); ref = 'design/a-1280.png design/a-390.png'; note = 'manifest ' + sha(man); yes = lambda f: True
    good = [mv('name', 'content-editor', pm), mv('mockup', ref=ref, note=note),
            mv('review', 'adr-manager', verdict='pass'), mv('review', 'content-editor', verdict='pass'), mv('approve', by=pm)]
    more = [mv('review', x, verdict='pass') for x in ROLES if x not in ('adr-manager', 'content-editor')]
    for k, m in enumerate(more): m['n'] = 3 + (k + 1) / 100
    good = good[:3] + more + good[3:]; last = len(good) - 1; quick = good[:last]     # quick: everything but the approval
    def refuses(what, moves=good, text=readme, here=yes, m=man, h=hashes, res=res):
        got = problems(moves, text, here, m, h, res); assert any(what in p for p in got), (what, got)
    def without(x): return {k: v for k, v in hashes.items() if k != x}
    ap = lambda: mv('approve', by=pm)
    assert problems(good, readme, yes, man, hashes, res) == []
    refuses('no mockup', good[:1])
    refuses('names no file at 390', [good[0], mv('mockup', ref='design/a-1280.png', note=note)])
    refuses('names no file at 390', [good[0], mv('mockup', ref='design/a-1280.png design/a-13905.png', note=note)])
    refuses('not here', here=lambda f: '390' not in f)
    refuses('content-editor has not passed', [x for x in good if x['design']['role'] != 'content-editor' or x['design']['kind'] == 'name'])
    refuses('adr-manager has not passed', [x for x in good if x['design']['role'] != 'adr-manager'])
    refuses('changes asked', quick + [mv('review', 'content-editor', verdict='changes')])
    refuses('not a named role, asked for changes', quick + [mv('review', 'brand-director', verdict='changes'), ap()])
    refuses('has not approved', quick)
    refuses('has not approved', good[:last - 1] + [dict(good[last], n=3.5), good[last - 1]])      # approved before the last pass
    refuses('has not approved', quick + [mv('approve')])                      # approved by another session
    refuses('has not passed the last mockup', good + [mv('mockup', ref='design/b-1280.png design/b-390.png', note=note)])
    refuses('still counts', good[:last - 1] + [mv('unname', 'content-editor', pm), ap()])                                  # no reason
    refuses('still counts', good[:last - 1] + [mv('unname', 'content-editor', note='it changes no words at all'), ap()])   # not the PM
    off = [mv('name', 'brand-director', pm), mv('unname', 'brand-director', pm, note='it changes no brand element here')]
    assert problems(quick + off + [ap()], readme, yes, man, hashes, res) == []
    refuses('ui-ux-reviewer has not passed', [x for x in good if x['design']['role'] != 'ui-ux-reviewer'])                     # its naming move is gone too
    refuses('does not count', quick + [mv('review', 'content-editor', 'UI/UX designer (session_x)', verdict='pass'), ap()])
    refuses('has not passed', good[:last - 1] + [mv('review', 'content-editor', 'UI/UX designer (session_x)', verdict='pass'), ap()])
    refuses("mockup's own designer", quick + [mv('name', 'extra-role', pm), mv('review', 'extra-role', 'UI/UX designer (session_x)', verdict='pass'), ap()])
    refuses('result.json is not here', res=None)
    refuses('not on these files', res=res.replace(b'"2"', b'"8"'))
    refuses('not on these files', res=res.replace(b'All pass', b'3 to fix'))
    refuses('manifest.json is not here', m=None)
    refuses('does not carry', m=man + b' ')
    refuses('is not the file that was reviewed', h=dict(hashes, **{'support-queue-2487.html': 'changed'}))
    refuses('is not the file that was reviewed', h=dict(hashes, **{'shots/new-390.png': '4'}))
    refuses('shots/a-390.png is not here', h=without('shots/a-390.png'))
    refuses('names no state', text=readme.split('\n', 1)[1])
    for f in ('A1', 'B16', 'C7', 'P2', 'F3', 'F8'):
        line = '| %s | changed in the first step |' % f; assert line in readme
        refuses('%s no change' % f, text=readme.replace(line, ''))
        for bad in ('', 'TBD', 'TBD: we will say this later on', 'nothing was done here yet'): refuses('%s no change' % f, text=readme.replace(line, '| %s | %s |' % (f, bad)))
    print('the check refuses every incomplete review it is shown')


def main():
    if '--self' in sys.argv: return self_test()
    if '--manifest' in sys.argv:
        b = (json.dumps({f: sha(read(f)) for f in reviewed_files()}, indent=1) + '\n').encode()
        open(MANIFEST, 'wb').write(b)
        return print('manifest.json written. Put this in the mockup\'s --note: manifest ' + sha(b))
    q, (past, whole), kept = queue_moves(), history_moves(), {m['n']: m for m in kept_moves()}
    true = dict(past); true.update({m['n']: m for m in q})
    if '--collect' in sys.argv:
        json.dump([true[k] for k in sorted(true)], open(KEPT, 'w', encoding='utf-8'), ensure_ascii=False, indent=1)
        return print('%d design moves kept' % len(true))
    p = os.path.join(DIR, 'README.md'); readme = open(p, encoding='utf-8').read() if os.path.exists(p) else ''
    bad = [] if whole else ['git does not reach back to this ticket\'s first day here, so its moves can\'t be read: git fetch --shallow-since="2026-12-24" origin main']
    bad += ['records.json holds move %d, which main never recorded so' % n for n in sorted(kept) if true.get(n) != kept[n]]
    bad += ['records.json is missing move %d: run --collect' % n for n in sorted(set(true) - set(kept))]
    bad += problems(list(true.values()), readme, lambda f: os.path.exists(os.path.join(ROOT, f)), read('manifest.json'),
                    {f: sha(read(f)) for f in reviewed_files() if read(f) is not None}, read('result.json'))
    for b in bad: print('MISSING ' + b)
    if bad: sys.exit(1)
    print("PASS #%d's design review is complete" % ID)


if __name__ == '__main__': main()
