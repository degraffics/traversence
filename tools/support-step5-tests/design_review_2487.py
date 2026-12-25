#!/usr/bin/env python3
"""#2487 (its Done when: "design_review_2487-test passes"): the design review of the support queue list and ticket page is complete.
Reads the ticket's design records (its "design" moves) and the mockup's folder. It passes only when:
  1. the last recorded mockup names files at 1280 and at 390, and every file it names is here;
  2. every named role, the ADR manager always among them, passed that mockup (a newer mockup asks each again);
  3. the Project Manager approved it after the last pass;
  4. the README's fault map gives each folded-in fault (F1 to F8) a change or a reason it stays.
releases/queue-moves.json keeps only recent moves, so the ticket's design moves are kept whole in design/mockups/2487/records.json
(written by --collect, which copies them from the queue file and never edits one). A kept move that differs from the queue file fails.
    python3 tools/support-step5-tests/design_review_2487.py              (exit 0: complete; 1: what is missing, one line each)
    python3 tools/support-step5-tests/design_review_2487.py --collect    (keep the newest moves)
    python3 tools/support-step5-tests/design_review_2487.py --self       (the check itself: every way it must refuse)"""
import copy, json, os, re, sys

ROOT = os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', '..')
DIR = os.path.join(ROOT, 'design', 'mockups', '2487')
KEPT = os.path.join(DIR, 'records.json')
ID, FAULTS = 2487, ['F%d' % i for i in range(1, 9)]


def queue_moves():
    d = json.load(open(os.path.join(ROOT, 'releases', 'queue-moves.json'), encoding='utf-8'))
    return [m for m in d['moves'] if m.get('id') == ID and isinstance(m.get('design'), dict)]


def kept_moves():
    return json.load(open(KEPT, encoding='utf-8')) if os.path.exists(KEPT) else []


def problems(moves, readme, exists):
    """What is missing, in plain words; [] when the review is complete."""
    out, named, mock, passed, approved = [], {'adr-manager'}, None, {}, 0
    for m in sorted(moves, key=lambda x: x['n']):
        d = m['design']; k, role = d.get('kind'), d.get('role') or ''
        if k == 'name': named.add(role)
        elif k == 'unname' and role != 'adr-manager': named.discard(role)
        elif k == 'mockup': mock, passed, approved = m, {}, 0
        elif k == 'review': passed[role] = d.get('verdict'); approved = 0
        elif k == 'approve': approved = m['n'] if mock and all(passed.get(r) == 'pass' for r in named) else 0
    if not mock: return ['no mockup is recorded']
    ref = mock['design'].get('ref') or mock['design'].get('link') or ''
    files = re.findall(r'design/[\w./-]+\.(?:png|html)', ref)
    for w in ('1280', '390'):
        if not any(w in f for f in files): out.append('the mockup (move %d) names no file at %s' % (mock['n'], w))
    out += ['the mockup names %s, which is not here' % f for f in files if not exists(f)]
    if len(named) < 2: out.append('no specialist is named')
    out += ['%s has not passed the last mockup (move %d)%s' % (r, mock['n'], ': changes asked' if passed.get(r) == 'changes' else '')
            for r in sorted(named) if passed.get(r) != 'pass']
    if not approved: out.append('the Project Manager has not approved it since the last pass')
    for f in FAULTS:
        row = re.search(r'^\|\s*%s\b[^|]*\|(.*)$' % f, readme, re.M)
        if not row or not re.search(r'\w{3,}', row.group(1)): out.append('the fault map gives %s no change and no reason' % f)
    return out


def self_test():
    n = [0]
    def mv(kind, role='', **k):
        n[0] += 1; return {'n': n[0], 'id': ID, 'design': dict({'kind': kind, 'role': role}, **k)}
    good = [mv('name', 'content-editor'), mv('mockup', ref='design/a-1280.png design/a-390.png'),
            mv('review', 'adr-manager', verdict='pass'), mv('review', 'content-editor', verdict='pass'), mv('approve')]
    readme = '\n'.join('| %s | changed in step one |' % f for f in FAULTS); yes = lambda f: True
    def refuses(what, moves=good, text=readme, here=yes):
        got = problems(moves, text, here); assert any(what in p for p in got), (what, got)
    assert problems(good, readme, yes) == []
    refuses('no mockup', good[:1])
    refuses('names no file at 390', [good[0], mv('mockup', ref='design/a-1280.png')])
    refuses('not here', here=lambda f: '390' not in f)
    refuses('content-editor has not passed', [x for x in good if x['design']['role'] != 'content-editor' or x['design']['kind'] == 'name'])
    refuses('adr-manager has not passed', [x for x in good if x['design']['role'] != 'adr-manager'])
    refuses('changes asked', good[:4] + [mv('review', 'content-editor', verdict='changes')])
    refuses('has not approved', good[:4])
    refuses('has not approved', good[:3] + [dict(good[4], n=3.5), good[3]])      # approved before the last pass
    refuses('has not passed the last mockup', good + [mv('mockup', ref='design/b-1280.png design/b-390.png')])
    refuses('F8 no change', text='\n'.join(readme.split('\n')[:7]))
    refuses('F3 no change', text=readme.replace('| F3 | changed in step one |', '| F3 |  |'))
    print('the check refuses every incomplete review it is shown')


def main():
    if '--self' in sys.argv: return self_test()
    q, kept = queue_moves(), {m['n']: m for m in kept_moves()}
    changed = [m['n'] for m in q if m['n'] in kept and kept[m['n']] != m]
    if '--collect' in sys.argv and not changed:
        kept.update({m['n']: copy.deepcopy(m) for m in q})
        json.dump([kept[k] for k in sorted(kept)], open(KEPT, 'w', encoding='utf-8'), ensure_ascii=False, indent=1)
        return print('%d design moves kept' % len(kept))
    kept.update({m['n']: m for m in q})
    p = os.path.join(DIR, 'README.md'); readme = open(p, encoding='utf-8').read() if os.path.exists(p) else ''
    bad = ['move %d as kept differs from the queue file' % x for x in changed] + problems(list(kept.values()), readme, lambda f: os.path.exists(os.path.join(ROOT, f)))
    for b in bad: print('MISSING ' + b)
    if bad: sys.exit(1)
    print("PASS #%d's design review is complete" % ID)


if __name__ == '__main__': main()
