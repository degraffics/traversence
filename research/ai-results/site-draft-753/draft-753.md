PLAN:
- I cannot see CLAUDE.md or decisions/ (the only files given are the three below plus references), so the R-line and dated-note formats are assumed, and an assumption about unseen text cannot be confirmed here.
- tools/rules.py is new: gen() parses CLAUDE.md R-lines and decisions' dated notes into rules.json, scoped(kind) filters them, check_gaps() lists rules whose check is 'none', and --check fails when rules.json is stale.
- send.py loads rules.json, runs each rule's check on the zip, and refuses with the rule id. Where a rule has no check, send.py keeps its existing refusal inline, so the existing refusals are not dropped (R3). Moving R12/R14/R15 into rule checks needs the shape of those rules in rules.json, which I do not have.
- rules.yml regenerates and commits rules.json on pushes touching CLAUDE.md or decisions/**. It waits on the Tier 4 review of this draft.
- Tests are written by the applying session, not here.

Assumes:
- CLAUDE.md rule lines look like "- R12: text (source)"; a decision's dated note is a line containing "Note of YYYY-MM-DD" or a "YYYY-MM-DD" heading.
- A replaced rule is marked "replaced" in its line.
- A rule's check is named by "check: <name>" in its line, otherwise "none".
- TaskCall::RULES is read-only here and stays as is; moving it onto rules.json is the follow-up in the ticket.

FILES:
tools/rules.py @ new
tools/page-audit/send.py @ c1063f190aae6cb3
.github/workflows/rules.yml @ new

CHANGES:
=== tools/rules.py ===
<<<<<<< OLD
=======
#!/usr/bin/env python3
"""Rules in the system (decisions/0182 build order 4, section 3).

    python3 tools/rules.py            regenerate rules.json at the repo root
    python3 tools/rules.py --check    exit 1 when rules.json is stale
    python3 tools/rules.py --gaps     list rules whose check is 'none'
"""
import json, os, re, sys, glob

ROOT = os.path.normpath(os.path.join(os.path.dirname(os.path.abspath(__file__)), '..'))
OUT = os.path.join(ROOT, 'rules.json')
RLINE = re.compile(r'^\s*[-*]?\s*\**(R\d+[a-z]?)\**\s*[:.\u2014-]\s*(.+)$')
DATE = re.compile(r'(\d{4}-\d{2}-\d{2})')
CHECK = re.compile(r'check:\s*([\w.-]+)', re.I)
SCOPE = re.compile(r'scope:\s*([\w*,/. -]+)', re.I)


def _rule(rid, text, source, date):
    m = CHECK.search(text)
    s = SCOPE.search(text)
    kinds, paths = ['*'], []
    if s:
        for part in [p.strip() for p in s.group(1).split(',') if p.strip()]:
            (paths if '/' in part or '.' in part else kinds).append(part)
        kinds = [k for k in kinds if k != '*'] or ['*']
    return {'id': rid, 'text': text.strip(), 'source': source, 'date': date,
            'scope': {'kinds': kinds, 'paths': paths},
            'check': m.group(1) if m else 'none',
            'replaced': bool(re.search(r'\breplaced\b', text, re.I))}


def parse_claude(text, source='CLAUDE.md'):
    out = []
    for line in text.splitlines():
        m = RLINE.match(line)
        if m:
            d = DATE.search(line)
            out.append(_rule(m.group(1), m.group(2), source + ' ' + m.group(1), d.group(1) if d else ''))
    return out


def parse_decision(text, source):
    out = []
    n = 0
    for line in text.splitlines():
        d = DATE.search(line)
        if d and re.search(r'\bnote\b', line, re.I):
            n += 1
            out.append(_rule(source.split('/')[-1].split('.')[0] + '-n' + str(n), line, source, d.group(1)))
    return out


def gen(root=ROOT):
    rules = []
    p = os.path.join(root, 'CLAUDE.md')
    if os.path.exists(p):
        rules += parse_claude(open(p, encoding='utf-8').read())
    for f in sorted(glob.glob(os.path.join(root, 'decisions', '*.md'))):
        rules += parse_decision(open(f, encoding='utf-8').read(), 'decisions/' + os.path.basename(f))
    return {'rules': rules}


def scoped(kind, data=None):
    data = data if data is not None else json.load(open(OUT))
    return [r for r in data['rules'] if not r['replaced'] and ('*' in r['scope']['kinds'] or kind in r['scope']['kinds'])]


def check_gaps(data=None):
    data = data if data is not None else json.load(open(OUT))
    return [r['id'] for r in data['rules'] if not r['replaced'] and r['check'] == 'none']


def render(data):
    return json.dumps(data, indent=1, sort_keys=True) + '\n'


def stale(root=ROOT):
    p = os.path.join(root, 'rules.json')
    return not os.path.exists(p) or open(p, encoding='utf-8').read() != render(gen(root))


if __name__ == '__main__':
    if '--check' in sys.argv:
        if stale():
            sys.exit('rules.json is stale: run python3 tools/rules.py')
    elif '--gaps' in sys.argv:
        print('\n'.join(check_gaps(gen())))
    else:
        open(OUT, 'w', encoding='utf-8').write(render(gen()))
>>>>>>> NEW

=== tools/page-audit/send.py ===
<<<<<<< OLD
import ticket as ticket_rule  # noqa: E402
=======
import ticket as ticket_rule  # noqa: E402
sys.path.insert(0, os.path.join(os.path.dirname(os.path.abspath(__file__)), '..'))
import rules as rules_mod  # noqa: E402
>>>>>>> NEW
<<<<<<< OLD
def guard(a, name, plan, z):
    stem = name[:-4]
=======
def rule_refusals(z, root=None):
    """Refusals from rules.json: a stale file refuses; a rule whose check is 'no-tests-in-zip' refuses a zip file outside
    app/, website/ and trvgo/. Returns a list of 'Rxx: why' (decisions/0182 build order 4)."""
    root = root or DOCS
    if rules_mod.stale(root):
        return ['rules.json is stale: run python3 tools/rules.py and commit it']
    data = rules_mod.gen(root)
    out = []
    for r in data['rules']:
        if r['replaced'] or r['check'] != 'no-tests-in-zip':
            continue
        bad = [n for n in z.namelist() if not n.endswith('/') and n != 'release.json' and n.split('/')[0] not in ('app', 'website', 'trvgo')]
        if bad:
            out.append(r['id'] + ': ' + ', '.join(bad[:5]) + ' is not under app/, website/ or trvgo/')
    return out


def guard(a, name, plan, z):
    stem = name[:-4]
    refused = rule_refusals(z)
    if refused:
        sys.exit('Refused by rule: ' + '; '.join(refused))
>>>>>>> NEW

=== .github/workflows/rules.yml ===
<<<<<<< OLD
=======
name: rules
on:
  push:
    branches: [main]
    paths:
      - 'CLAUDE.md'
      - 'decisions/**'
permissions:
  contents: write
jobs:
  regenerate:
    runs-on: ubuntu-latest
    steps:
      - uses: actions/checkout@v4
      - run: python3 tools/rules.py
      - run: |
          git config user.name "rules-bot"
          git config user.email "rules-bot@users.noreply.github.com"
          git add rules.json
          git diff --cached --quiet || (git commit -m "Regenerate rules.json" && git push)
>>>>>>> NEW

QUESTIONS:
- None blocks; the parse formats above are assumptions, listed in PLAN.
