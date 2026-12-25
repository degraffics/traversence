#!/usr/bin/env python3
"""#2487 (its Done when: "design_review_2487-test passes"): the design review of the support queue list and ticket page is complete.
Reads the ticket's design records (its "design" moves) and the mockup's folder. It passes only when:
  1. the last recorded mockup names files at 1280 and at 390, and every file it names is here;
  2. what was reviewed is what is here: manifest.json (written by --manifest) holds each file's SHA-256, its own SHA-256 is in the
     mockup move's note, and every state in the README's table has its shot at both widths;
  3. every named role, the ADR manager always among them, passed that mockup (a newer mockup asks each again), and nobody's last word
     on it is "changes"; a role leaves the list only by the Project Manager's move, with its reason;
  4. the Project Manager's own session approved it after the last pass;
  5. the README gives each audit finding (A1 to P2) and each folded-in fault (F1 to F8) a change or a reason it stays, in words.
releases/queue-moves.json keeps only recent moves, so the ticket's design moves are kept whole in design/mockups/2487/records.json
(written by --collect, which copies them from the queue file and never edits one). A kept move that differs from the queue file fails.
    python3 tools/support-step5-tests/design_review_2487.py              (exit 0: complete; 1: what is missing, one line each)
    python3 tools/support-step5-tests/design_review_2487.py --manifest   (hash the mockup's files; prints what the mockup's note must carry)
    python3 tools/support-step5-tests/design_review_2487.py --collect    (keep the newest moves)
    python3 tools/support-step5-tests/design_review_2487.py --self       (the check itself: every way it must refuse)"""
import copy, hashlib, json, os, re, sys

ROOT = os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', '..')
DIR = os.path.join(ROOT, 'design', 'mockups', '2487')
KEPT = os.path.join(DIR, 'records.json')
MANIFEST = os.path.join(DIR, 'manifest.json')
ID = 2487
ROWS = [p + str(i) for p, n in (('A', 8), ('B', 16), ('C', 7), ('P', 2), ('F', 8)) for i in range(1, n + 1)]
PM = ('session_01CXLi5i9BvotZMgLbweXvpN',)      # the Project Manager on this ticket; a hand-over adds the next session here
PLACEHOLDER = re.compile(r'\b(tbd|tbc|todo|fixme|n/?a|later|placeholder|lorem)\b', re.I)


def sha(b): return hashlib.sha256(b).hexdigest()


def reviewed_files():
    """Every file a reviewer judges, by its path from the ticket's folder."""
    shots = sorted(f for f in os.listdir(os.path.join(DIR, 'shots')) if f.endswith('.png'))
    return ['support-queue-2487.html', 'README.md', 'check.mjs', 'shots.py'] + ['shots/' + f for f in shots]


def read(f):
    p = os.path.join(DIR, f)
    return open(p, 'rb').read() if os.path.exists(p) else None


def queue_moves():
    d = json.load(open(os.path.join(ROOT, 'releases', 'queue-moves.json'), encoding='utf-8'))
    return [m for m in d['moves'] if m.get('id') == ID and isinstance(m.get('design'), dict)]


def kept_moves():
    return json.load(open(KEPT, encoding='utf-8')) if os.path.exists(KEPT) else []


def problems(moves, readme, exists, manifest, hashes):
    """What is missing, in plain words; [] when the review is complete. manifest: manifest.json's bytes, or None; hashes: file -> SHA-256 now."""
    out, named, mock, passed, approved = [], {'adr-manager'}, None, {}, 0
    for m in sorted(moves, key=lambda x: x['n']):
        d = m['design']; k, role = d.get('kind'), d.get('role') or ''
        by_pm = any(s in (m.get('session') or '') for s in PM)
        if k == 'name': named.add(role)
        elif k == 'unname':
            if role == 'adr-manager' or not by_pm or len((d.get('note') or '').split()) < 4:
                out.append('move %d takes %s off without the Project Manager and a reason, so it still counts' % (m['n'], role))
            else: named.discard(role); passed.pop(role, None)
        elif k == 'mockup': mock, passed, approved = m, {}, 0
        elif k == 'review': passed[role] = d.get('verdict'); approved = 0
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
    def mv(kind, role='', by='a role (session_x)', **k):
        n[0] += 1; return {'n': n[0], 'id': ID, 'session': by, 'design': dict({'kind': kind, 'role': role}, **k)}
    readme = '| `#a` | One state | `a` |\n' + '\n'.join('| %s | changed in the first step |' % f for f in ROWS)
    hashes = {'support-queue-2487.html': '1', 'shots/a-1280.png': '2', 'shots/a-390.png': '3'}
    man = json.dumps(hashes).encode(); ref = 'design/a-1280.png design/a-390.png'; note = 'manifest ' + sha(man); yes = lambda f: True
    good = [mv('name', 'content-editor', pm), mv('mockup', ref=ref, note=note),
            mv('review', 'adr-manager', verdict='pass'), mv('review', 'content-editor', verdict='pass'), mv('approve', by=pm)]
    def refuses(what, moves=good, text=readme, here=yes, m=man, h=hashes):
        got = problems(moves, text, here, m, h); assert any(what in p for p in got), (what, got)
    def without(x): return {k: v for k, v in hashes.items() if k != x}
    ap = lambda: mv('approve', by=pm)
    assert problems(good, readme, yes, man, hashes) == []
    refuses('no mockup', good[:1])
    refuses('names no file at 390', [good[0], mv('mockup', ref='design/a-1280.png', note=note)])
    refuses('names no file at 390', [good[0], mv('mockup', ref='design/a-1280.png design/a-13905.png', note=note)])
    refuses('not here', here=lambda f: '390' not in f)
    refuses('content-editor has not passed', [x for x in good if x['design']['role'] != 'content-editor' or x['design']['kind'] == 'name'])
    refuses('adr-manager has not passed', [x for x in good if x['design']['role'] != 'adr-manager'])
    refuses('changes asked', good[:4] + [mv('review', 'content-editor', verdict='changes')])
    refuses('not a named role, asked for changes', good[:4] + [mv('review', 'brand-director', verdict='changes'), ap()])
    refuses('has not approved', good[:4])
    refuses('has not approved', good[:3] + [dict(good[4], n=3.5), good[3]])      # approved before the last pass
    refuses('has not approved', good[:4] + [mv('approve')])                      # approved by another session
    refuses('has not passed the last mockup', good + [mv('mockup', ref='design/b-1280.png design/b-390.png', note=note)])
    refuses('still counts', good[:2] + [good[2], mv('unname', 'content-editor', pm), ap()])                                  # no reason
    refuses('still counts', good[:2] + [good[2], mv('unname', 'content-editor', note='it changes no words at all'), ap()])   # not the PM
    off = [mv('name', 'brand-director', pm), mv('unname', 'brand-director', pm, note='it changes no brand element here')]
    assert problems(good[:4] + off + [ap()], readme, yes, man, hashes) == []
    refuses('manifest.json is not here', m=None)
    refuses('does not carry', m=man + b' ')
    refuses('is not the file that was reviewed', h=dict(hashes, **{'support-queue-2487.html': 'changed'}))
    refuses('is not the file that was reviewed', h=dict(hashes, **{'shots/new-390.png': '4'}))
    refuses('shots/a-390.png is not here', h=without('shots/a-390.png'))
    refuses('names no state', text=readme.split('\n', 1)[1])
    for f in ('A1', 'B16', 'C7', 'P2', 'F3', 'F8'):
        line = '| %s | changed in the first step |' % f; assert line in readme
        refuses('%s no change' % f, text=readme.replace(line, ''))
        for bad in ('', 'TBD', 'TBD: we will say this later on'): refuses('%s no change' % f, text=readme.replace(line, '| %s | %s |' % (f, bad)))
    print('the check refuses every incomplete review it is shown')


def main():
    if '--self' in sys.argv: return self_test()
    if '--manifest' in sys.argv:
        b = (json.dumps({f: sha(read(f)) for f in reviewed_files()}, indent=1) + '\n').encode()
        open(MANIFEST, 'wb').write(b)
        return print('manifest.json written. Put this in the mockup\'s --note: manifest ' + sha(b))
    q, kept = queue_moves(), {m['n']: m for m in kept_moves()}
    changed = [m['n'] for m in q if m['n'] in kept and kept[m['n']] != m]
    if '--collect' in sys.argv and not changed:
        kept.update({m['n']: copy.deepcopy(m) for m in q})
        json.dump([kept[k] for k in sorted(kept)], open(KEPT, 'w', encoding='utf-8'), ensure_ascii=False, indent=1)
        return print('%d design moves kept' % len(kept))
    aged = sorted(set(kept) - {m['n'] for m in q})
    kept.update({m['n']: m for m in q})
    p = os.path.join(DIR, 'README.md'); readme = open(p, encoding='utf-8').read() if os.path.exists(p) else ''
    bad = ['move %d as kept differs from the queue file' % x for x in changed] + problems(list(kept.values()), readme, lambda f: os.path.exists(os.path.join(ROOT, f)),
                                                                                                  read('manifest.json'), {f: sha(read(f)) for f in reviewed_files() if read(f) is not None})
    if aged: print('NOTE read from records.json only, no longer in the queue file: moves ' + ', '.join(map(str, aged)))
    for b in bad: print('MISSING ' + b)
    if bad: sys.exit(1)
    print("PASS #%d's design review is complete" % ID)


if __name__ == '__main__': main()
