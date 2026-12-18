#!/usr/bin/env python3
"""The registry can't drift (queue ticket #2276 part 4; Jason, 2026-12-18).

    python3 tools/page-audit/rules_drift.py --base origin/main      (a PR's check: the files changed since the base)
    python3 tools/page-audit/rules_drift.py decisions/0109-admin-engine.md CLAUDE.md   (named files)

Refuses a change to
  - a decision (decisions/*.md) that has no rule in releases/rules.json sourced from it and no "decisions_no_rule" entry giving the reason it holds
    no build rule: whoever changes a decision reads it for rules and records them (or records that there are none);
  - a changed handoffs/senior-ceo-*.md that carries a procedure instead of state and pointers (HANDOFF-NO-PROCEDURE, rules_check.handoff_problems);
  - CLAUDE.md that leaves a rule without its entry, or an entry whose quote no longer matches (rules_registry.registry_errors, every rule);
and always runs the registry's own checks. Pure: git diff names only.
"""
import argparse, os, subprocess, sys

HERE = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, HERE)
import rules_registry as rr  # noqa: E402
import rules_check as rc  # noqa: E402
import fnmatch


def drift_errors(changed, root=rr.ROOT):
    errs = list(rr.registry_errors(root))
    reg = rr.load(root)
    covered = {r['source']['file'] for r in reg['rules']} | set((reg.get('decisions_no_rule') or {}))
    for f in changed:
        if f.startswith('decisions/') and f.endswith('.md') and f != 'decisions/README.md' and os.path.isfile(os.path.join(root, f)) and f not in covered:
            errs.append('%s changed with no rules.json entry: add its rules (releases/rules.json, source file/section/exact quote, applies_to, enforcement) or "decisions_no_rule": {"%s": "<why it holds no build rule>"}' % (f, f))
    pat = (reg.get('handoff_procedure') or {}).get('files', '')
    for f in changed:
        if pat and fnmatch.fnmatch(f, pat) and os.path.isfile(os.path.join(root, f)):
            errs += rc.handoff_problems(f, open(os.path.join(root, f), encoding='utf-8').read(), root)
    return errs


def main(argv=None):
    ap = argparse.ArgumentParser()
    ap.add_argument('files', nargs='*')
    ap.add_argument('--base', default='')
    a = ap.parse_args(argv)
    files = list(a.files)
    if a.base:
        files += subprocess.run(['git', 'diff', '--name-only', a.base + '...HEAD'], cwd=rr.ROOT, capture_output=True, text=True, check=True).stdout.split()
    errs = drift_errors(files)
    for e in errs:
        print('REFUSED: ' + e)
    print('Go' if not errs else 'No-go: %d refusals' % len(errs))
    return 0 if not errs else 1


if __name__ == '__main__':
    sys.exit(main())
