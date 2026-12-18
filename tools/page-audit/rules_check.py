#!/usr/bin/env python3
"""The rules check (queue ticket #2276; Jason, 2026-12-18: "can we make this a tool for all to use. as set process coded to eliminate this problem once and for all").

    python3 tools/page-audit/rules_check.py handoffs/<ticket>-map.json [--zip release.zip] [--docs <repo>]

Given an integration map (map_check.py's fixed template, plus the fields the rules ask for), it
  1. derives the change kinds from the map's path (a manifest step = admin_section; a website/api step = endpoint; a page under website/,
     trvgo/ or app/ui/ = public_page; a table or data entry carrying a "migration" = migration), plus any the map's "kinds" names (data_fix,
     email, worker, content);
  2. lists every rule in releases/rules.json that applies to those kinds;
  3. runs each code check it can (CHECKS below, the ones whose "in" is rules_check in check-tools.json); a check enforced elsewhere
     (zipcheck, package_gate, map_check...) is named with where it runs, not re-run, so map_check isn't duplicated;
  4. requires every cite rule's map field to be filled (a dict's "quote" must be in the rule's source file);
  5. prints "memory" rules as gaps.
Refuses (exit 1) with the reason per rule. A check that needs a zip and has none is "couldn't check" (a refusal only with --strict).
send.py calls check() beside map_check; playbook_check.py calls rules_registry's check.
"""
import argparse, json, os, re, sys, zipfile

HERE = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, HERE)
import rules_registry as rr  # noqa: E402

DOCS = rr.ROOT
PAGES = ('admin_section', 'public_page')


def derive_kinds(m):
    """Change kinds from the map's path and data, plus the map's own "kinds"."""
    kinds = set(k for k in (m.get('kinds') or []) if isinstance(k, str))
    steps = [s for s in (m.get('path') or []) if isinstance(s, dict)]
    for s in steps:
        k, n = s.get('kind'), str(s.get('name', '')).split(':')[0].strip()
        if k == 'manifest' or n.startswith('app/admin/'):
            kinds.add('admin_section')
        elif n.startswith('website/api/'):
            kinds.add('endpoint')
        elif n.startswith(('website/', 'trvgo/', 'app/ui/')) and n.endswith('.php'):
            kinds.add('public_page')
        if k == 'table' and s.get('migration'):
            kinds.add('migration')
    for d in m.get('data') or []:
        if isinstance(d, dict) and (d.get('migration') or d.get('where') == 'migration'):
            kinds.add('migration')
    return kinds


def resolve(m, field):
    cur = m
    for part in field.split('.'):
        if not isinstance(cur, dict) or part not in cur:
            return None
        cur = cur[part]
    return cur


class Ctx:
    def __init__(self, m, kinds, docs, zip_files):
        self.m, self.kinds, self.docs, self.zip = m, kinds, docs, zip_files
        self._t = {}

    def text(self, rel):
        if rel not in self._t:
            p = os.path.join(self.docs, rel)
            self._t[rel] = rr.norm(open(p, encoding='utf-8').read()) if os.path.isfile(p) else ''
        return self._t[rel]


# name -> fn(ctx) -> (ok, reason) | None ("couldn't check"); the parts that follow add the placement, signed-in, dialog and 390 checks here
CHECKS = {}


def read_zip(zpath):
    if not zpath:
        return None
    with zipfile.ZipFile(zpath) as z:
        return {n: z.read(n).decode('utf-8', 'replace') for n in z.namelist() if not n.endswith('/')}


def check(map_path, zpath=None, docs=DOCS, strict=False):
    """(go, results, gaps): results [(rule id, ok, reason)], gaps [(rule id, quote)] for the memory rules that apply."""
    try:
        m = json.load(open(map_path, encoding='utf-8'))
    except (OSError, ValueError) as e:
        return False, [('map', False, "%s can't be read as JSON (%s)" % (map_path, str(e)[:80]))], []
    if not isinstance(m, dict):
        return False, [('map', False, "the map isn't a JSON object")], []
    return judge(m, read_zip(zpath), docs, strict)


def judge(m, zip_files, docs=DOCS, strict=False):
    reg, chk = rr.load(docs), rr.checks(docs)
    kinds = derive_kinds(m)
    ctx = Ctx(m, kinds, docs, zip_files)
    res, gaps = [], []
    if not kinds:
        res.append(('kinds', False, 'no change kind can be derived from the map\'s path: a step needs a manifest, a website/, trvgo/ or app/ui/ page, a website/api/ endpoint or a "migration", or the map names "kinds"'))
    for r in reg['rules']:
        if not set(r['applies_to']) & kinds:
            continue
        rid, e = r['id'], r['enforcement']
        if e == 'memory':
            gaps.append((rid, r['source']['quote'])); continue
        for c in e.get('code') or []:
            meta = chk.get(c, {})
            if meta.get('status') == 'to_build':
                gaps.append((rid, '%s (check to build): %s' % (c, r['source']['quote']))); continue
            if meta.get('in') == 'rules_check':
                fn = CHECKS.get(c)
                out = fn(ctx) if fn else None
                if out is None:
                    res.append((rid, not strict, "couldn't check %s (needs %s)" % (c, 'the zip' if zip_files is None else 'more of the map')))
                else:
                    res.append((rid, out[0], '%s: %s' % (c, out[1])))
            else:
                res.append((rid, True, '%s is enforced by %s at %s' % (c, meta.get('file', '?'), meta.get('stage', '?'))))
        ci = e.get('cite')
        if ci:
            v = resolve(m, ci['field'])
            if v in (None, '', [], {}):
                res.append((rid, False, 'the map must fill "%s" with %s; rule: "%s" (%s, %s)' % (ci['field'], ci['quote'], rr.norm(r['source']['quote']), r['source']['file'], r['source']['section'])))
            elif isinstance(v, dict) and 'quote' in v and rr.norm(v['quote']) not in ctx.text(r['source']['file']):
                res.append((rid, False, '"%s".quote is not in %s' % (ci['field'], r['source']['file'])))
            else:
                res.append((rid, True, 'cite "%s" filled' % ci['field']))
    return all(ok for _i, ok, _w in res), res, gaps


def main(argv=None):
    ap = argparse.ArgumentParser()
    ap.add_argument('map')
    ap.add_argument('--zip', default='')
    ap.add_argument('--docs', default=DOCS)
    ap.add_argument('--strict', action='store_true')
    a = ap.parse_args(argv)
    go, res, gaps = check(a.map, a.zip or None, a.docs, a.strict)
    for rid, ok, why in res:
        print('%s  %s: %s' % ('Go   ' if ok else 'No-go', rid, why))
    for rid, q in gaps:
        print('GAP    %s (no check yet): %s' % (rid, rr.norm(q)[:140]))
    print('Go' if go else 'No-go: %d rule%s refused' % (sum(1 for r in res if not r[1]), '' if sum(1 for r in res if not r[1]) == 1 else 's'), '; %d gaps' % len(gaps))
    return 0 if go else 1


if __name__ == '__main__':
    sys.exit(main())
