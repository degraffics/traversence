#!/usr/bin/env python3
"""The rules registry's own checks (queue ticket #2276; Jason, 2026-12-18: "if we have rules and ADR's but we dont follow them why have them?").

    python3 tools/page-audit/rules_registry.py            check releases/rules.json (exit 1 on any error)
    python3 tools/page-audit/rules_registry.py --inventory   print claude-docs/rules-enforcement.md from the registry

releases/rules.json holds every build-governing rule: id, source {file, section, quote}, applies_to (change kinds), enforcement ({code:[...]}
and/or {cite:{field, quote}}, or "memory", a gap). The check refuses: a quote that isn't in its source file; a source that is trimmed (TRIMMED:
releases/queue-moves.json, whose moves leave after about 6 hours, #2392); a CLAUDE.md R-rule with no entry;
a code name not in check-tools.json's "checks" (or whose file is missing); an unknown change kind; a rule with no enforcement; a gap with no rank.
Pure: reads this repo only.
"""
import json, os, re, sys

HERE = os.path.dirname(os.path.abspath(__file__))
ROOT = os.path.normpath(os.path.join(HERE, '..', '..'))

# Files that drop their older text: a quote found there today is gone tomorrow, and the check turns red on every PR (#2392).
TRIMMED = ('releases/queue-moves.json',)


def norm(s):
    return re.sub(r'\s+', ' ', str(s).replace('**', '').replace('`', '')).strip()


def load(root=ROOT):
    return json.load(open(os.path.join(root, 'releases', 'rules.json'), encoding='utf-8'))


def checks(root=ROOT):
    return json.load(open(os.path.join(root, 'tools', 'page-audit', 'check-tools.json'), encoding='utf-8')).get('checks', {})


def claude_rule_ids(root=ROOT):
    t = open(os.path.join(root, 'CLAUDE.md'), encoding='utf-8').read()
    return re.findall(r'^- \*\*(R\d+a?)\. ', t, re.M)


def registry_errors(root=ROOT):
    errs = []
    reg, chk = load(root), checks(root)
    kinds = reg['kinds']
    ids = [r['id'] for r in reg['rules']]
    for i in set(ids):
        if ids.count(i) > 1:
            errs.append('%s: listed twice' % i)
    for rid in claude_rule_ids(root):
        if rid not in ids:
            errs.append('%s: a CLAUDE.md rule with no rules.json entry' % rid)
    texts = {}
    for r in reg['rules']:
        rid = r.get('id', '?')
        src = r.get('source') or {}
        if not (src.get('file') and src.get('section') and src.get('quote')):
            errs.append('%s: source needs file, section and the exact quote' % rid); continue
        f = os.path.join(root, src['file'])
        if os.path.normpath(src['file']) in TRIMMED:
            errs.append('%s: its source %s is trimmed, so the quote will be gone from it. Next: the rule\'s author records the words, with their move number, in the '
                        'decision or playbook they belong to and cites that file, before the PR merges' % (rid, src['file']))
        elif not os.path.isfile(f):
            errs.append('%s: source file %s is not here' % (rid, src['file']))
        else:
            if f not in texts:
                texts[f] = norm(open(f, encoding='utf-8').read())
            if norm(src['quote']) not in texts[f]:
                errs.append('%s: the quote is not in %s' % (rid, src['file']))
        ap = r.get('applies_to')
        if not ap or any(k not in kinds for k in ap):
            errs.append('%s: applies_to must be change kinds from %s' % (rid, ', '.join(kinds)))
        e = r.get('enforcement')
        if e == 'memory':
            if not isinstance(r.get('harm_rank'), int):
                errs.append('%s: a gap ("memory") needs a harm_rank' % rid)
        elif isinstance(e, dict) and (e.get('code') or e.get('cite')):
            for c in e.get('code') or []:
                if c not in chk or (chk[c].get('status') != 'to_build' and not os.path.isfile(os.path.join(root, chk[c].get('file', '/nonexistent')))):
                    errs.append('%s: code check "%s" is not in check-tools.json "checks" (or its file is missing)' % (rid, c))
            ci = e.get('cite')
            if ci is not None and not (isinstance(ci, dict) and ci.get('field') and ci.get('quote')):
                errs.append('%s: cite needs a map field and the quote it must carry' % rid)
        else:
            errs.append('%s: enforcement must be {code:[...]}, {cite:{...}} or "memory"' % rid)
    for f, why in (reg.get('decisions_no_rule') or {}).items():
        if not (f.startswith('decisions/') and os.path.isfile(os.path.join(root, f))) or not str(why).strip():
            errs.append('decisions_no_rule %s: must be an existing decisions/ file with a reason' % f)
    return errs


def inventory(root=ROOT):
    reg = load(root)
    rules = reg['rules']
    out = ['# Rules enforcement: what is checked by code and what is not', '',
           '*Generated from `releases/rules.json` by `python3 tools/page-audit/rules_registry.py --inventory` (queue ticket #2276, Jason 2026-12-18: "if we have rules and ADR\'s but we dont follow them why have them?"). A test keeps this file equal to the registry. Do not edit it by hand.*', '',
           'Each rule is enforced in one of three ways: **code** (a named check refuses the build), **cite** (the plan must fill a map field with the rule\'s quote), or **memory** (nothing checks it: a gap).', '']
    cnt = lambda f: sum(1 for r in rules if f(r))
    out += ['%d rules: %d enforced by code, %d with a required citation (some both), %d gaps.' % (
        len(rules), cnt(lambda r: isinstance(r['enforcement'], dict) and r['enforcement'].get('code')),
        cnt(lambda r: isinstance(r['enforcement'], dict) and r['enforcement'].get('cite')), cnt(lambda r: r['enforcement'] == 'memory')), '']
    out += ['## Gaps, worst harm first', '', 'What failed on 2026-12-18 is first.', '', '| # | Rule | Source | Why it is a gap |', '|---|---|---|---|']
    for r in sorted((r for r in rules if r['enforcement'] == 'memory'), key=lambda r: r['harm_rank']):
        out.append('| %d | %s | %s %s | %s |' % (r['harm_rank'], r['id'], r['source']['file'], r['source']['section'], r['note'] or '-'))
    out += ['', '## Enforced', '', '| Rule | Applies to | Enforced by | Notes |', '|---|---|---|---|']
    for r in rules:
        e = r['enforcement']
        if e == 'memory':
            continue
        how = []
        if e.get('code'):
            how.append('code: ' + ', '.join(c + (' (to build)' if checks(root).get(c, {}).get('status') == 'to_build' else '') for c in e['code']))
        if e.get('cite'):
            how.append('cite: `%s`' % e['cite']['field'])
        out.append('| %s | %s | %s | %s |' % (r['id'], ', '.join(r['applies_to']), '; '.join(how), r['note'] or '-'))
    out += ['', '## Every rule and its quote', '', '| Rule | Source | Quote |', '|---|---|---|']
    for r in rules:
        out.append('| %s | %s, %s | %s |' % (r['id'], r['source']['file'], r['source']['section'], norm(r['source']['quote']).replace('|', '/')))
    if reg.get('dead_ends_found'):
        out += ['', '## Dead ends found 2026-12-18 and fixed (NO-DEAD-END)', '', '| Where | It was | Fixed |', '|---|---|---|']
        out += ['| %s | %s | %s |' % (x['where'], x['was'], x['fixed']) for x in reg['dead_ends_found']]
    return '\n'.join(out) + '\n'


def main(argv):
    if '--inventory' in argv:
        sys.stdout.write(inventory()); return 0
    errs = registry_errors()
    for e in errs:
        print('REFUSED: ' + e)
    reg = load()
    print('Go' if not errs else 'No-go: %d refusals' % len(errs), '; %d rules, %d gaps' % (len(reg['rules']), sum(1 for r in reg['rules'] if r['enforcement'] == 'memory')))
    return 0 if not errs else 1


if __name__ == '__main__':
    sys.exit(main(sys.argv))
