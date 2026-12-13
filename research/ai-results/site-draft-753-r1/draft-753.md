PLAN:
- Tooling-only slice of decisions/0182 build orders 4 and 5; no site file, no release.
- tools/rules.py (new): `gen()`, `parse_claude()`, `parse_decisions()`, `scoped(kind)`, `check_gaps()`, `main()` with `--check` and `--gaps`. It writes rules.json at the repo root, carrying the sha256 of its two sources (CLAUDE.md, decisions/*.md) so staleness is detectable.
- Rule lines in CLAUDE.md match `- **R<n>[a]. title (who, date): every X:** text`. The parser accepts '.' or ':' after the id, takes the first YYYY-MM-DD in the line as date, treats 'replaces' or 'replaced' as the replaced flag, and reads 'check: <name>' as the check (default 'none'). Decision notes are lines with 'note of YYYY-MM-DD'.
- send.py::guard now loads rules.json after its existing inline refusals, which are kept (R3). A rules.json that is missing or stale refuses the send. Each scoped rule whose check is named runs that check on the zip and refuses citing the rule id.
- send.py::main is unchanged in flow, because guard is called from it. The only extra code is a small helper `rule_refusals` beside guard.
- The checks: with a rule's check at `none`, nothing is added beyond the inline refusals. The check names the code can run are `no_tests_in_zip` (R11) and `php80` (R37); an unknown check name refuses (fail closed, R7).
- .github/workflows/rules.yml (new): on a push to main touching CLAUDE.md or decisions/**, it runs rules.py and commits rules.json. It waits on a Tier 4 review of this draft, as the ticket says.
- Tests: tools/rules-tests/test_rules.py is added by the applying session, not by this draft.
- Assumes: `Ticket::check` and `reach.done_when_problems` are untouched and not involved.
- Assumes: the repo root is `DOCS` in send.py, and rules.py computes the same root as `os.path.dirname(os.path.dirname(__file__))`.
- Assumes: the workflow's commit author is the default github-actions bot, and the branch is not protected against bot pushes. This is unknowable from the files given, so the workflow is the part to review.

FILES:
tools/rules.py @ new
tools/page-audit/send.py @ c1063f190aae6cb3
.github/workflows/rules.yml @ new

CHANGES:
=== tools/rules.py ===
<<<<<<< OLD
=======
#!/usr/bin/env python3
"""rules.json: the rules of CLAUDE.md and decisions/ as data (decisions/0182 build order 4).

    python3 tools/rules.py            regenerate rules.json at the repo root
    python3 tools/rules.py --check    exit 1 if rules.json is stale against CLAUDE.md and decisions/
    python3 tools/rules.py --gaps     list rules whose check is 'none' (a rule no tool enforces yet)
"""
import glob, hashlib, json, os, re, sys

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
OUT = os.path.join(ROOT, 'rules.json')
# '- **R12a. title (who, date): every X:** text' ('.' or ':' after the id)
RULE = re.compile(r'^\s*[-*]\s*\*\*(R\d+[a-z]?)\s*[.:]\s*(.*?)\*\*\s*(.*)$')
DATE = re.compile(r'\b(\d{4}-\d{2}-\d{2})\b')
CHECK = re.compile(r'\bcheck:\s*([A-Za-z0-9_\-]+)')
SCOPE = re.compile(r'\bevery\s+([A-Za-z0-9_\- /]+?)\s*(?::|$)', re.I)
NOTE = re.compile(r'note of (\d{4}-\d{2}-\d{2})')


def read(path):
    with open(path, encoding='utf-8', errors='replace') as f:
        return f.read()


def parse_claude(text):
    """The rules in CLAUDE.md's text: id, title, date, replaced flag, scope kind, check, body."""
    out = []
    for line in text.splitlines():
        m = RULE.match(line)
        if not m:
            continue
        head, body = m.group(2), m.group(3)
        whole = line
        d = DATE.search(whole)
        s = SCOPE.search(head)
        c = CHECK.search(whole)
        out.append({'id': m.group(1), 'title': head.strip(), 'date': d.group(1) if d else '',
                    'replaced': bool(re.search(r'\breplace[sd]\b', whole, re.I)),
                    'scope': s.group(1).strip().lower() if s else 'all',
                    'check': c.group(1) if c else 'none', 'text': body.strip(), 'source': 'CLAUDE.md'})
    return out


def parse_decisions(texts):
    """Dated notes in decisions/*.md ('note of YYYY-MM-DD'): {decision file: [dates]}."""
    out = {}
    for name, text in texts.items():
        dates = [m.group(1) for m in NOTE.finditer(text)]
        if dates:
            out[name] = dates
    return out


def sources():
    claude = read(os.path.join(ROOT, 'CLAUDE.md')) if os.path.exists(os.path.join(ROOT, 'CLAUDE.md')) else ''
    dec = {os.path.basename(p): read(p) for p in sorted(glob.glob(os.path.join(ROOT, 'decisions', '*.md')))}
    return claude, dec


def digest(claude, dec):
    h = hashlib.sha256(claude.encode('utf-8'))
    for k in sorted(dec):
        h.update(k.encode('utf-8'))
        h.update(dec[k].encode('utf-8'))
    return h.hexdigest()


def gen():
    claude, dec = sources()
    return {'sources_sha256': digest(claude, dec), 'rules': parse_claude(claude), 'notes': parse_decisions(dec)}


def load():
    """rules.json as data, or None when it does not exist or is unreadable."""
    try:
        with open(OUT, encoding='utf-8') as f:
            return json.load(f)
    except (OSError, ValueError):
        return None


def is_stale(data=None):
    data = data if data is not None else load()
    if not data:
        return True
    claude, dec = sources()
    return data.get('sources_sha256') != digest(claude, dec)


def scoped(kind, data=None):
    """The live (not replaced) rules whose scope is `kind` or 'all'."""
    data = data if data is not None else load() or {'rules': []}
    kind = (kind or '').lower()
    return [r for r in data.get('rules', []) if not r.get('replaced') and r.get('scope') in ('all', kind)]


def check_gaps(data=None):
    data = data if data is not None else load() or {'rules': []}
    return [r['id'] for r in data.get('rules', []) if not r.get('replaced') and r.get('check', 'none') == 'none']


def main():
    arg = sys.argv[1] if len(sys.argv) > 1 else ''
    if arg == '--check':
        if is_stale():
            print('rules.json is stale or missing: run python3 tools/rules.py')
            sys.exit(1)
        print('rules.json is current.')
        return
    if arg == '--gaps':
        print('Rules with no check (nothing enforces them in a tool): ' + (', '.join(check_gaps()) or 'none'))
        return
    data = gen()
    with open(OUT, 'w', encoding='utf-8') as f:
        json.dump(data, f, indent=1, sort_keys=True)
        f.write('\n')
    print('rules.json: %d rules, %d decisions with notes.' % (len(data['rules']), len(data['notes'])))


if __name__ == '__main__':
    main()
>>>>>>> NEW

=== tools/page-audit/send.py ===
<<<<<<< OLD
import checkout  # noqa: E402
import ticket as ticket_rule  # noqa: E402
=======
import checkout  # noqa: E402
import ticket as ticket_rule  # noqa: E402
sys.path.insert(0, os.path.normpath(os.path.join(os.path.dirname(os.path.abspath(__file__)), '..')))
import rules as rules_mod  # noqa: E402
>>>>>>> NEW

<<<<<<< OLD
def guard(a, name, plan, z):
    stem = name[:-4]
=======
# a rule's named check runs on the zip's file list; a rule whose check is 'none' keeps its inline refusal in guard (R3)
RULE_CHECKS = {
    'no_tests_in_zip': lambda names, z: [n for n in names if re.search(r'(^|/)(tests?|tools)/', n) or re.search(r'(^|/)test_[^/]*$', n)],
    'php80': lambda names, z: [n for n in names if n.endswith('.php') and re.search(r'\b(readonly\s+(class|public|private|protected)|enum\s+\w+\s*[{:])',
                                                                                    z.read(n).decode('utf-8', 'replace'))],
}


def rule_refusals(z, kind='release'):
    """Why rules.json refuses this zip: [] or lines each naming the rule id (decisions/0182 build order 4)."""
    if rules_mod.is_stale():
        return ['rules.json is missing or stale against CLAUDE.md and decisions/: run python3 tools/rules.py and commit it']
    out = []
    names = [n for n in z.namelist() if not n.endswith('/')]
    for r in rules_mod.scoped(kind):
        chk = r.get('check', 'none')
        if chk == 'none':
            continue
        fn = RULE_CHECKS.get(chk)
        if fn is None:   # a rule names a check no code runs: refuse, never wave it through (R7)
            out.append(r['id'] + ' names the check "' + chk + '", which send.py does not know')
            continue
        hit = fn(names, z)
        if hit:
            out.append(r['id'] + ' (' + chk + ') refuses: ' + ', '.join(hit[:5]))
    return out


def guard(a, name, plan, z):
    stem = name[:-4]
>>>>>>> NEW

<<<<<<< OLD
    removes = plan.get('removes') or []
    moved = moved_tables(a.mirror)
=======
    removes = plan.get('removes') or []
    ruled = rule_refusals(z)
    if ruled:
        sys.exit('Refused by rules.json: ' + '; '.join(ruled) + '.')
    moved = moved_tables(a.mirror)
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
      - uses: actions/setup-python@v5
        with:
          python-version: '3.x'
      - run: python3 tools/rules.py
      - name: Commit rules.json if it changed
        run: |
          if git diff --quiet -- rules.json; then exit 0; fi
          git config user.name "github-actions"
          git config user.email "github-actions@users.noreply.github.com"
          git add rules.json
          git commit -m "rules.json regenerated from CLAUDE.md and decisions/"
          git push
>>>>>>> NEW

QUESTIONS:
- None blocks; the workflow is the only part that can't be checked without running it.
