#!/usr/bin/env python3
"""Stacks an agent's draft on the agents already built.

    python3 handoffs/team-agents/stack_draft.py <draft.md> <the TeamRunner.php to build on> <step> <out dir>

Each draft was written against the live file of release #346 (handoffs/team-pm-8/build/app/lib/TeamRunner.php) and gives its
changed functions whole, so applying it straight to a later file would drop the agents built in between. This takes, for
each changed function, only the lines the draft ADDS to #346's function, and puts each run of them in the file to build on,
just before the same following line. A draft that changes or removes one of #346's lines stops here for a person's look.
Added functions go in after the function the draft names. BUILT gets the step after the ones already there.
Then: read `diff <the file to build on> <out>/TeamRunner.php` (added lines only), php -l, built-keeps.php, the tests.
"""
import difflib, os, re, sys
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
HERE = os.path.dirname(os.path.abspath(__file__))
BASE = os.path.join(HERE, '..', 'team-pm-8', 'build', 'app', 'lib', 'TeamRunner.php')
import importlib.util
spec = importlib.util.spec_from_file_location('ad', os.path.join(HERE, 'apply_draft.py'))
src = open(os.path.join(HERE, 'apply_draft.py')).read().rsplit('\nmain()', 1)[0]
ad = {}; exec(compile(src, 'apply_draft.py', 'exec'), ad)
span = ad['span']

def main():
    draft, on, step, out = sys.argv[1:5]
    d = open(draft).read(); base = open(BASE).read(); s = open(on).read()
    os.makedirs(out, exist_ok=True)
    print(d.split('\n', 1)[0])
    part = d.split('## TeamRunner.php', 1)[1].split('\n## Test', 1)[0]
    blocks = re.findall(r'^### +`?([A-Za-z_0-9:]+)`?(?:\(\))? *\(([^)]*)\)[^\n]*\n```php\n(.*?)\n```', part, flags=re.M | re.S)
    if len(blocks) != len(re.findall(r'^### ', part, flags=re.M)): sys.exit('STOP: a heading in the draft was not understood')
    for name, how, code in blocks:
        name = name.split('::')[-1]; how = how.strip(); code = code.rstrip('\n') + '\n'
        if name == 'BUILT':
            m = re.search(r"^    public const BUILT = \[(.*)\];$", s, flags=re.M)
            built = [x.strip().strip("'") for x in m.group(1).split(',')]
            if step in built: sys.exit('STOP: ' + step + ' is already in BUILT')
            if step not in code: sys.exit('STOP: the draft\'s BUILT does not name ' + step)
            s = s[:m.start()] + "    public const BUILT = [" + ', '.join("'" + x + "'" for x in built + [step]) + "];" + s[m.end():]
            print('  BUILT:', ', '.join(built + [step])); continue
        if how.startswith('added'):
            a = re.search(r'after +`?([A-Za-z_0-9:]+)', how)
            if span(s, name): sys.exit(f'STOP: {name} (added) is already in the file')
            sp = span(s, a.group(1).split('::')[-1]) if a else None
            if not sp: sys.exit(f'STOP: {name} (added): no place "{how}"')
            s = s[:sp[1]] + '\n' + code + s[sp[1]:]
            print(f'  added {name} after {a.group(1)}: {code.count(chr(10))} lines'); continue
        if not how.startswith('changed'): sys.exit(f'STOP: {name}: "{how}"')
        bs = span(base, name); os_ = span(s, name)
        if not bs or not os_: sys.exit(f'STOP: {name} (changed) is not in the file')
        bl = base[bs[0]:bs[1]].splitlines(keepends=True); dl = code.splitlines(keepends=True); ol = s[os_[0]:os_[1]].splitlines(keepends=True)
        added = 0; pos = 0
        for tag, i1, i2, j1, j2 in difflib.SequenceMatcher(None, bl, dl, autojunk=False).get_opcodes():
            if tag == 'equal': continue
            if tag != 'insert': sys.exit(f'STOP: {name}: the draft changes or removes a line of #346\'s function (needs a person\'s look):\n  ' + ''.join(bl[i1:i2])[:300])
            if i1 >= len(bl): sys.exit(f'STOP: {name}: lines added after the function\'s end')
            nxt = bl[i1]                                    # the line of #346 these come before
            try: k = ol.index(nxt, pos)
            except ValueError: sys.exit(f'STOP: {name}: the line the draft adds before is not in the file to build on:\n  ' + nxt[:200])
            ol[k:k] = dl[j1:j2]; pos = k + (j2 - j1); added += j2 - j1
        s = s[:os_[0]] + ''.join(ol) + s[os_[1]:]
        print(f'  changed {name}: {added} lines added')
    open(os.path.join(out, 'TeamRunner.php'), 'w').write(s)
    for key, fn, fence in (('## Test', 'test.php', 'php'), ('## release.json', 'release.json', 'json')):
        b = re.search(re.escape(key) + r'[^\n]*\n(?:[^\n]*\n)*?```' + fence + r'\n(.*?)\n```', d, flags=re.S)
        if b: open(os.path.join(out, fn), 'w').write(b.group(1) + '\n')
        else: print('  no', key)
    f = re.search(r'## FAQ[^\n]*\n(.*?)\n## release\.json', d, flags=re.S)
    open(os.path.join(out, 'faq.md'), 'w').write((f.group(1).strip() if f else '') + '\n')
    nv = d.split('## Not verified', 1)
    print('Not verified:' + (nv[1].rstrip() if len(nv) > 1 else ' (none given)'))

main()
