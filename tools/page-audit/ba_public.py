#!/usr/bin/env python3
"""The before-and-after verdict as it may be committed (sm-beforeafter-screens, support move 1252): this repository is public.

beforeafter.mjs compare writes the full verdict, and some of it is the signed-in page itself: a drift block's before and after
are lines of the page's text, a layout block names the controls drawn over each other, an error on a view quotes the console or
a request. The full verdict and the screens travel only in the run's sealed artifact (ba-after-<release>, .github/actions/
sealed-upload). What is committed (site-audit/results/beforeafter/<release>.json and audit.json) keeps what the site decides
from: the verdict, its counts, each finding's rule, account, page, size and pass/fail, and the words that are ours (the rule's
own sentence, the ticket's Done-when, the release's named changes, the design rules' colours); a page's own words become
"(sealed)". The screens are only counted (screens_sealed). It is idempotent, so it also cleans the verdicts already committed.

  ba_public.py <verdict.json | audit.json> ...      rewrites each file in place
"""
import json, re, sys

SEALED = '(sealed)'
# a before or after value that is ours, never the page's: a number, an HTTP status, a state word, a held name's hash prefix,
# a test account's canary address (beforeafter.mjs block() calls)
TOKEN = re.compile(r'^(|-?\d+(\.\d+)?|\d{3} \(sign-in\)|ok|met|missed|enabled|disabled|held [0-9a-f]{8}|check\+[a-z0-9_-]+@)$')
# a finding's sentence is ours up to its first ': '; after it the page's words follow (a control's name, a region's heading, a
# console line), except a count ("Fewer rows: 5 before, 3 after")
COUNTS = re.compile(r'^\d+ before, \d+ after\b')
OURS = {'done'}   # the ticket's Done-when: its expected words
# a design finding (design-rules.mjs designWorse) is "<the standard>: <n> more[: <the page's examples>]": the examples are the page's
# (a contrast sample's text, a table's raw markup: Release & QA's No-go, move 1261), so only the standard, the count, the palette's
# new hex colours and the reading grade stay
DESIGN_KEEP = re.compile(r'^(\d+ more|new colours? #[0-9a-f]{3,8}(, #[0-9a-f]{3,8})*|grade -?\d+(\.\d+)?( \(was -?\d+(\.\d+)?\))?)$', re.I)


def value(x):
    if isinstance(x, (int, float)) or x is None:
        return x
    s = str(x)
    return s if TOKEN.match(s) else SEALED


# a contrast sample is "<ratio>:1 #<text colour> on #<background>: <the page's text>": the ratio and colours are the check's own
# reading and stay; the text is the page's (the Guard's No-go, move 1262). Any other example (a table's markup, an emoji's line,
# a fold's heading, a cut-off sample) is the page's: sealed whole.
SAMPLE = re.compile(r'^(\d+(\.\d+)?:1 #[0-9a-f]{3,8} on #[0-9a-f]{3,8})(: .*)?$', re.I | re.S)


def sample(x):
    m = SAMPLE.match(x)
    return (m.group(1) + (': ' + SEALED if m.group(3) else '')) if m else SEALED


def what(rule, s):
    s = str(s or '')
    if rule in OURS or ': ' not in s:
        return s
    if rule == 'design':
        head, tail = s.split(': ', 1)
        if DESIGN_KEEP.match(tail):
            return s
        n, _, rest = tail.partition(': ')
        if not re.match(r'^\d+ more$', n):
            return head + ': ' + SEALED
        return head + ': ' + n + ': ' + ('; '.join(sample(x) for x in rest.split('; ')) if rest else SEALED)
    head, tail = s.split(': ', 1)
    return s if COUNTS.match(tail) else head + ': ' + SEALED


# beforeafter.mjs RULES: a "first" line (and the resend fast path's quote of the withdrawn release's) is "<rule name>: <what>"
RULES = {'Access or privacy (0066 included)': 'access', 'Layout or phone': 'layout', 'Missing data or a broken flow': 'data',
         'Out-of-scope drift': 'drift', 'Done when: what the ticket asked for': 'done',
         'Design rules (brand, table standard, folds, contrast, type, reading level)': 'design'}
QUOTE = re.compile(r'(rechecked what withdrew it \()(.*?)(\) on )', re.S)


def first_line(t):
    """A quoted "<rule name>: <what>" with the page's words sealed (an unknown rule: all after its first ': ')."""
    for name, rule in RULES.items():
        if t.startswith(name + ': '):
            return name + ': ' + what(rule, t[len(name) + 2:])
    return what('', t)


def quotes(t):
    return QUOTE.sub(lambda m: m.group(1) + first_line(m.group(2)) + m.group(3), str(t))


def finding(x):
    if not isinstance(x, dict):
        return x
    y = dict(x)
    y.pop('ev', None)
    rule = y.get('rule', '')
    if 'what' in y:
        y['what'] = what(rule, y['what'])
    for k in ('before', 'after'):
        if k in y and rule not in OURS:
            y[k] = value(y[k])
    return y


def verdict(v):
    if not isinstance(v, dict):
        return v
    old = {}   # each finding's sentence as compare wrote it → as committed, for the notes that quote it
    for k in ('blocks', 'audit'):
        if isinstance(v.get(k), list):
            out = []
            for x in v[k]:
                y = finding(x)
                if isinstance(x, dict) and x.get('what') and y.get('what') != x.get('what'):
                    old[str(x['what'])] = y['what']
                out.append(y)
            v[k] = out
    if isinstance(v.get('notes'), list):
        notes = []
        for t in v['notes']:
            t = str(t)
            for a, b in old.items():
                t = t.replace(a, b)
            notes.append(quotes(t))
        v['notes'] = notes
    b = v.get('blocks') or []
    if b and isinstance(b[0], dict) and v.get('first'):
        x = b[0]
        v['first'] = f"{x.get('rule_name', x.get('rule', ''))}: {x.get('what', '')} ({x.get('who', '')}, {x.get('page', '')}, {x.get('size', '')})"
    if isinstance(v.get('fast'), dict) and isinstance(v['fast'].get('withdrew'), list):
        v['fast']['withdrew'] = [finding(x) for x in v['fast']['withdrew']]
    if isinstance(v.get('fast'), dict) and v['fast'].get('line'):
        line = str(v['fast']['line'])
        for a, b in old.items():
            line = line.replace(a, b)
        v['fast']['line'] = quotes(line)
    if 'screens' in v:
        s = v.pop('screens')
        v['screens_sealed'] = len(s) if isinstance(s, list) else 0
    return v


def clean(d):
    return [finding(x) for x in d] if isinstance(d, list) else verdict(d)


def main(paths):
    for p in paths:
        with open(p) as f:
            raw = f.read()
        d = json.loads(raw)
        c = clean(json.loads(raw))
        if c == d:
            continue   # nothing of a page's in it: left byte for byte
        with open(p, 'w') as f:
            json.dump(c, f, indent=1)
            f.write('\n')
    return 0


if __name__ == '__main__':
    if len(sys.argv) < 2:
        print(__doc__)
        sys.exit(2)
    sys.exit(main(sys.argv[1:]))
