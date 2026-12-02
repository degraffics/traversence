#!/usr/bin/env python3
"""Applies an agent's batch draft (research/ai-results/w5-agent-steps/agent-NN-*.md) to the live TeamRunner.php.

    python3 handoffs/team-agents/apply_draft.py <draft.md> <live TeamRunner.php> <out dir>

The draft's "## TeamRunner.php" part holds one block per piece: "### NAME (changed)" replaces that function (its doc
comment to its closing brace) or that const line; "### NAME (added, after OTHER)" goes in after OTHER. It writes
<out>/TeamRunner.php, <out>/test.php, <out>/faq.md and <out>/release.json, and prints what it did. Nothing is trusted:
the session reads the diff against the live file, runs built-keeps.php and the tests.
"""
import re, sys, os

def skip_string(s, i):
    q = s[i]; i += 1
    while i < len(s):
        if s[i] == '\\': i += 2; continue
        if s[i] == q: return i + 1
        i += 1
    return i

def func_span(s, name):
    m = re.search(r'^[ \t]*(?:(?:public|private|protected|static|final)\s+)*function\s+' + re.escape(name) + r'\s*\(', s, flags=re.M)
    if not m: return None
    start = m.start()
    # a doc comment right above
    before = s[:start]
    d = re.search(r'[ \t]*/\*\*(?:(?!\*/).)*\*/[ \t]*\n\Z', before, flags=re.S)
    if d: start = d.start()
    i = s.index('{', m.end()); depth = 0
    while i < len(s):
        c = s[i]
        if c in '\'"': i = skip_string(s, i); continue
        if s.startswith('//', i) or c == '#':
            i = s.index('\n', i); continue
        if s.startswith('/*', i):
            i = s.index('*/', i) + 2; continue
        if c == '{': depth += 1
        elif c == '}':
            depth -= 1
            if depth == 0:
                j = s.index('\n', i) + 1 if '\n' in s[i:] else len(s)
                return start, j
        i += 1
    return None

def const_span(s, name):
    m = re.search(r'^[ \t]*(?:public|private|protected)\s+const\s+' + re.escape(name) + r'\s*=', s, flags=re.M)
    if not m: return None
    i = m.end(); depth = 0
    while i < len(s):
        c = s[i]
        if c in '\'"': i = skip_string(s, i); continue
        if c in '[(': depth += 1
        elif c in '])': depth -= 1
        elif c == ';' and depth == 0:
            return m.start(), s.index('\n', i) + 1
        i += 1
    return None

def span(s, name):
    return func_span(s, name) or const_span(s, name)

def main():
    draft, live, out = sys.argv[1:4]
    d = open(draft).read(); s = open(live).read()
    os.makedirs(out, exist_ok=True)
    print(d.split('\n', 1)[0])
    part = d.split('## TeamRunner.php', 1)[1].split('\n## Test', 1)[0]
    for m in re.finditer(r'^### +`?([A-Za-z_0-9:]+)`?(?:\(\))? *\(([^)]*)\)[^\n]*\n```php\n(.*?)\n```', part, flags=re.M | re.S):
        name, how, code = m.group(1).split('::')[-1], m.group(2).strip(), m.group(3).rstrip('\n') + '\n'
        if how.startswith('changed'):
            sp = span(s, name)
            if not sp: sys.exit(f'STOP: {name} (changed) is not in the live file')
            s = s[:sp[0]] + code + s[sp[1]:]
            print(f'  changed {name}: {s[sp[0]:sp[0]+len(code)].count(chr(10))} lines')
        elif how.startswith('added'):
            a = re.search(r'after +`?([A-Za-z_0-9:]+)', how)
            if span(s, name): sys.exit(f'STOP: {name} (added) is already in the live file')
            sp = span(s, a.group(1).split('::')[-1]) if a else None
            if not sp: sys.exit(f'STOP: {name} (added): no place "{how}" in the live file')
            s = s[:sp[1]] + '\n' + code + s[sp[1]:]
            print(f'  added {name} after {a.group(1)}: {code.count(chr(10))} lines')
        else:
            sys.exit(f'STOP: {name}: "{how}" is neither changed nor added')
    n = len(re.findall(r'^### ', part, flags=re.M))
    got = len(re.findall(r'^### +`?([A-Za-z_0-9:]+)`?(?:\(\))? *\(([^)]*)\)[^\n]*\n```php\n', part, flags=re.M))
    if n != got: sys.exit(f'STOP: {n} headings in the draft, {got} understood')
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
