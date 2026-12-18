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
import next_step  # noqa: E402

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
        self.rule = ''

    def text(self, rel):
        if rel not in self._t:
            p = os.path.join(self.docs, rel)
            self._t[rel] = rr.norm(open(p, encoding='utf-8').read()) if os.path.isfile(p) else ''
        return self._t[rel]


def _aos_bullet(ctx, n):
    """Master AOS §8's line for workspace n (normalised), '' when there is none."""
    raw = open(os.path.join(ctx.docs, 'master-aos.md'), encoding='utf-8').read()
    sec = raw.split('## 8. ', 1)[-1].split('\n## 9. ', 1)[0]
    for line in sec.splitlines():
        if re.match(r'\*\s+\*\*%d\. ' % n, line.strip()):
            return rr.norm(line)
    return ''


def check_placement(ctx):
    """AOS-8 / D0109 (admin_section): the section's module is the one 0109 maps to the AOS §8 workspace the plan cites, with that line's own words.
    D0114 / PAGES (public_page): the plan names its 0114 menu with 0114's words, and its row in site-audit/pages.md."""
    rule, m, out = ctx.rule, ctx.m, []
    if rule in ('AOS-8', 'D0109') and 'admin_section' in ctx.kinds:
        p = m.get('placement')
        table = rr.load(ctx.docs)['placement']['workspaces']
        if not isinstance(p, dict) or not p.get('module') or p.get('aos_workspace') in (None, '') or not p.get('quote'):
            return False, 'admin_section: placement needs {module, aos_workspace, quote}: the AOS §8 workspace this section belongs to, and that line\'s own words'
        ws = str(p['aos_workspace'])
        if ws not in table:
            return False, 'aos_workspace %s is not one of Master AOS §8\'s workspaces 1 to 11' % p['aos_workspace']
        if p['module'] not in table[ws]:
            return False, 'module "%s" is not workspace %s\'s: 0109 maps it to %s (placement in the wrong module is how the Support queue went to Back-Office)' % (p['module'], ws, ' or '.join(table[ws]))
        q = rr.norm(p['quote'])
        if len(q) < 20 or q not in _aos_bullet(ctx, int(ws)):
            return False, 'placement.quote is not (20+ characters) from workspace %s\'s line in master-aos.md §8' % ws
        mods = [str(s.get('name', '')).split('/')[0] for s in (m.get('path') or []) if isinstance(s, dict) and s.get('kind') == 'manifest']
        if any(x != p['module'] for x in mods):
            return False, 'the path\'s manifest step is in module "%s", not the cited "%s"' % ([x for x in mods if x != p['module']][0], p['module'])
        out.append('module %s is AOS §8 workspace %s' % (p['module'], ws))
    if rule in ('D0114', 'PAGES') and 'public_page' in ctx.kinds:
        pp = m.get('public_page')
        if not isinstance(pp, dict):
            return False, 'public_page: the map needs {pages_entry, menu, quote}: its row in site-audit/pages.md and its 0114 menu'
        if rule == 'PAGES':
            e = rr.norm(pp.get('pages_entry', ''))
            if len(e) < 3 or e not in ctx.text('site-audit/pages.md'):
                return False, 'public_page.pages_entry "%s" is not in site-audit/pages.md (a release that adds or moves a page updates it in the same release)' % e
            out.append('pages.md has "%s"' % e)
        else:
            menus = rr.load(ctx.docs)['placement']['menus']
            if pp.get('menu') not in menus:
                return False, 'public_page.menu must be one of %s (decisions/0114)' % ', '.join(menus)
            q = rr.norm(pp.get('quote', ''))
            if len(q) < 10 or q not in ctx.text('decisions/0114-navigation-where-and-what.md'):
                return False, 'public_page.quote is not (10+ characters) from decisions/0114'
            out.append('menu %s, 0114 quoted' % pp['menu'])
    return True, '; '.join(out) or 'not applicable to this map'


def check_manifest_only(ctx):
    if 'admin_section' not in ctx.kinds:
        return True, 'not applicable'
    if not any(isinstance(s, dict) and s.get('kind') == 'manifest' for s in ctx.m.get('path') or []):
        return False, 'an admin page is a section in app/admin/manifests.php: the path needs a manifest step (R14, decisions/0109)'
    return True, 'a manifest step is in the path'


SIGNED_IN = ('executive', 'staff', 'member', 'owner')


def check_signed_in_live(ctx):
    """decisions/0184 §3's note: every page is read on live as a person sees it. An admin page: a live-read Done-when, signed in. A public page: a live-read Done-when, signed in or out."""
    dws = [d for d in ctx.m.get('done_when') or [] if isinstance(d, dict)]
    live = [d for d in dws if str(d.get('tool', '')).startswith('live-read:')]
    if 'admin_section' in ctx.kinds:
        ok = [d for d in live if d.get('account') in SIGNED_IN and str(d.get('page', '')).startswith('/admin')]
        if not ok:
            return False, 'admin_section: a Done-when on an /admin page must be run by a live-read tool signed in (account %s); a smoke check or a test file does not load the page as a person' % '/'.join(SIGNED_IN)
    if 'public_page' in ctx.kinds:
        ok = [d for d in live if d.get('account') in SIGNED_IN + ('none', 'guest') and not str(d.get('page', '')).startswith('/admin')]
        if not ok:
            return False, 'public_page: a Done-when on the page must be run by a live-read tool (signed out for a public page, signed in where it differs)'
    return True, '%d live-read Done-when item%s' % (len(live), '' if len(live) == 1 else 's')


def check_phone_390(ctx):
    if not set(ctx.kinds) & set(PAGES):
        return True, 'not applicable'
    if not any(isinstance(d, dict) and d.get('width') == 390 for d in ctx.m.get('done_when') or []):
        return False, 'a page is checked at 390: a Done-when needs width 390 (R17, decisions/0058 §11)'
    return True, 'a 390 Done-when is named'


DIALOG = re.compile(r'(?<![\w$.])(?:window\s*\.\s*)?(alert|confirm|prompt)\s*\(')
DIALOG_OK = ('app/ui/js/tv-ask.js', 'website/js/tv-ask.js')   # the one place that replaces them


def check_no_dialogs(ctx):
    if ctx.zip is None:
        return None
    hits = []
    for n, t in sorted(ctx.zip.items()):
        if not n.endswith(('.php', '.js', '.mjs', '.html')) or n.startswith('app/migrations/') or n.endswith(DIALOG_OK) or n == 'release.json':
            continue
        for i, line in enumerate(t.splitlines(), 1):
            s = line.strip()
            if s.startswith(('//', '*', '/*', '#')) or re.search(r'function\s+(alert|confirm|prompt)\b', line):
                continue
            m = DIALOG.search(line)
            if m:
                hits.append('%s:%d %s()' % (n, i, m.group(1)))
    if hits:
        return False, 'browser dialogs in changed files (R24: use data-confirm / TvAsk.gate / TvAsk.say): ' + ', '.join(hits[:6]) + (' and %d more' % (len(hits) - 6) if len(hits) > 6 else '')
    return True, 'no alert(), confirm() or prompt() in %d changed file%s' % (len(ctx.zip), '' if len(ctx.zip) == 1 else 's')


CHECKS = {'placement': check_placement, 'manifest_only': check_manifest_only, 'signed_in_live': check_signed_in_live, 'phone_390': check_phone_390, 'no_dialogs': check_no_dialogs}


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
                ctx.rule = rid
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
    res = [(i, ok, w if ok else next_step.add('%s: %s' % (i, w), 'rules_check').split(': ', 1)[1]) for i, ok, w in res]   # no dead ends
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
