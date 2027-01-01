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
import refusal_reasons  # noqa: E402  (#2397)
import rules_dialogs  # noqa: E402  (R24's scan: real dialog calls, not prose)
import mirror_view  # noqa: E402  (sm-preflight-send-drift: the mirror at HEAD)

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
    def __init__(self, m, kinds, docs, zip_files, mirror=None):
        self.m, self.kinds, self.docs, self.zip, self.mirror = m, kinds, docs, zip_files, mirror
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


DIALOG_OK = ('app/ui/js/tv-ask.js', 'website/js/tv-ask.js')   # the one place that replaces them


def check_no_dialogs(ctx):
    """R24: real alert()/confirm()/prompt() calls only (rules_dialogs.find); words in strings and comments are prose (moves 918, 972)."""
    if ctx.zip is None:
        return None
    hits = []
    for n, t in sorted(ctx.zip.items()):
        if not n.endswith(('.php', '.js', '.mjs', '.html')) or n.startswith('app/migrations/') or n.endswith(DIALOG_OK) or n == 'release.json':
            continue
        hits += ['%s:%d %s()' % (n, i, fn) for i, fn in rules_dialogs.find(n, t)]
    if hits:
        return False, 'browser dialogs in changed files (R24: use data-confirm / TvAsk.gate / TvAsk.say): ' + ', '.join(hits[:6]) + (' and %d more' % (len(hits) - 6) if len(hits) > 6 else '')
    return True, 'no alert(), confirm() or prompt() in %d changed file%s' % (len(ctx.zip), '' if len(ctx.zip) == 1 else 's')


# FAILURE-IS-A-TICKET (#2276 moves 20476 and 20492; Jason 2026-12-18: a log line alone is a dead end). The patterns are in releases/rules.json "failure_ticket".
def _masks(src):
    """(no_comments, code_only): src with comments blanked, and with comments and string contents blanked. Newlines and offsets are kept."""
    a, b, i, n = list(src), list(src), 0, len(src)
    while i < n:
        c = src[i]
        if c == '/' and src[i:i + 2] == '//' or c == '#' and src[i:i + 2] != '#[':
            j = src.find('\n', i); j = n if j < 0 else j
            for k in range(i, j): a[k] = b[k] = ' '
            i = j
        elif c == '/' and src[i:i + 2] == '/*':
            j = src.find('*/', i + 2); j = n if j < 0 else j + 2
            for k in range(i, j):
                if src[k] != '\n': a[k] = b[k] = ' '
            i = j
        elif c in '\'"':
            j = i + 1
            while j < n and src[j] != c:
                j += 2 if src[j] == '\\' else 1
            for k in range(i + 1, min(j, n)):
                if src[k] != '\n': b[k] = ' '
            i = j + 1
        else:
            i += 1
    return ''.join(a), ''.join(b)


def _span(code, open_at):
    """Index just past the bracket that closes the one at open_at."""
    pair = {'(': ')', '{': '}', '[': ']'}[code[open_at]]
    depth = 0
    for k in range(open_at, len(code)):
        if code[k] == code[open_at]: depth += 1
        elif code[k] == pair:
            depth -= 1
            if depth == 0: return k + 1
    return len(code)


def _args(text):
    """Top-level comma-split arguments of a call's argument text (the part inside the parentheses)."""
    out, depth, cur, q = [], 0, [], ''
    for i, c in enumerate(text):
        if q:
            cur.append(c)
            if c == q and text[i - 1] != '\\': q = ''
            continue
        if c in '\'"': q = c; cur.append(c)
        elif c in '([{': depth += 1; cur.append(c)
        elif c in ')]}': depth -= 1; cur.append(c)
        elif c == ',' and depth == 0: out.append(''.join(cur).strip()); cur = []
        else: cur.append(c)
    if ''.join(cur).strip(): out.append(''.join(cur).strip())
    return out


def failure_cfg(docs=DOCS):
    try:
        return rr.load(docs).get('failure_ticket') or {}
    except (OSError, ValueError):
        return {}   # a working tree with no registry (a test's copy of the tools): nothing to check against


SELF_FILE = 'app/lib/SupportIntake.php'


def ticket_events(path, cfg):
    """The ticket-event patterns for one file. Inside SupportIntake itself its own doors are called as self::/static:: (#516 r3's
    self::receive('system', … at line 192 was refused by send.py: sm-preflight-send-drift, move 2972 (b)), so there every
    SupportIntake:: pattern also matches self:: and static::."""
    evs = list(cfg['ticket_events'])
    if path == SELF_FILE:
        evs += [e.replace('SupportIntake::', '(?:self|static)::') for e in cfg['ticket_events'] if 'SupportIntake::' in e]
    return evs


def failure_hits(path, src, live_src, cfg):
    """[(line, call text, message expr, pdo expr)] for the log-only failure paths in one PHP file: a log call whose innermost block holds no ticket
    event. A call whose text is already in live's copy of the file is never returned (live code isn't refused retroactively)."""
    nocom, code = _masks(src)
    live = re.sub(r'\s+', '', live_src) if live_src is not None else None
    log_re = re.compile('|'.join(cfg['log_only']))
    ev_re = re.compile('|'.join(ticket_events(path, cfg)))
    fail_words = re.compile(cfg['log_failure_words'], re.I)
    blocks, stack = [], []
    for k, c in enumerate(code):
        if c == '{': stack.append(k)
        elif c == '}' and stack:
            blocks.append((stack.pop(), k + 1))
    out = []
    for m in log_re.finditer(code):
        op = code.find('(', m.end() - 1) if not code[m.end() - 1] == '(' else m.end() - 1
        end = _span(code, op)
        call = src[m.start():end]
        args = _args(src[op + 1:end - 1])
        name = m.group(0).rstrip('( ').strip()
        if name == 'ControlLog::add' and not fail_words.search(call):
            continue   # an ordinary log line, not a failure
        if live is not None and re.sub(r'\s+', '', call) in live:
            continue
        inner = [b for b in blocks if b[0] < m.start() < b[1]]
        lo, hi = min(inner, key=lambda b: b[1] - b[0]) if inner else (0, len(src))
        if ev_re.search(nocom[lo:hi]):
            continue
        idx = {'ControlLog::add': (3, 0), 'ControlAlarms::raise': (5, 0), 'error_log': (0, None)}[name]
        what = args[idx[0]] if len(args) > idx[0] else (args[0] if args else "'a failure'")
        pdo = args[idx[1]] if idx[1] is not None and len(args) > idx[1] else '$pdo'
        out.append((src.count('\n', 0, m.start()) + 1, re.sub(r'\s+', ' ', call)[:110], re.sub(r'\s+', ' ', what)[:140], pdo))
    return out


NEXT_FAILURE = "Next: rework in Build, owner the release's builder, within Build's time allowed"


def failure_problems(zip_files, mirror=None, docs=DOCS):
    """[message] for every log-only failure path the zip's PHP adds. Each names file:line, the replacement filled in, and the Next line."""
    cfg = failure_cfg(docs)
    if not cfg or not zip_files:
        return []
    msgs = []
    si = mirror_view.read(mirror, 'sync-app/lib/SupportIntake.php') if mirror else None   # HEAD, never the working tree (move 2972 (a))
    has_failure = si is None or 'function failure(' in si or 'function failure(' in zip_files.get('app/lib/SupportIntake.php', '')
    for n, t in sorted(zip_files.items()):
        if not n.endswith('.php') or n.startswith('app/migrations/') or n == 'release.json':
            continue
        live = None
        if mirror:
            for k, v in (('app/', 'sync-app/'), ('website/', 'sync-storage/'), ('trvgo/', 'sync-trvgo/')):
                if n.startswith(k):
                    live = mirror_view.read(mirror, v + n[len(k):])   # the mirror's HEAD: a builder's edit in its mirror is not live (move 2972 (a))
        for line, call, what, pdo in failure_hits(n, t, live, cfg):
            refusal_reasons.add('failure-no-ticket', path=n, line=line)
            if not has_failure:   # SupportIntake::failure arrives with r5e; until it is live, name the door that exists (2026-12-19, #2308 hit this)
                msgs.append('%s:%d writes only %s and opens no ticket event (a log line alone is a dead end). Replace with: SupportIntake::receive(\'system\', [\'id\' => \'<stable id>\', \'what\' => %s, \'detail\' => \'<what resolves it, its owner, and when>\', \'component\' => \'<area>\'], %s) (SupportIntake::failure is not live yet), or keep the failure for a later self::ticketEvent(); the log line may stay beside it. %s' % (
                    n, line, call, what, pdo, NEXT_FAILURE))
                continue
            msgs.append('%s:%d writes only %s and opens no ticket event (a log line alone is a dead end). Replace with: %s(%s, %s, \'<what resolves it, its owner, and when>\'); the log line may stay beside it. %s' % (
                n, line, call, cfg['replacement'], pdo, what, NEXT_FAILURE))
    return msgs


def check_failure_is_ticket(ctx):
    if ctx.zip is None:
        return None
    msgs = failure_problems(ctx.zip, ctx.mirror, ctx.docs)
    if msgs:
        return False, '; '.join(msgs[:3]) + ('; and %d more file:line' % (len(msgs) - 3) if len(msgs) > 3 else '')
    return True, 'no log-only failure path added in %d changed file%s' % (len(ctx.zip), '' if len(ctx.zip) == 1 else 's')


# HANDOFF-NO-PROCEDURE (#2276 move 20500): a hand-off carries state and pointers, never procedures. The words are in releases/rules.json "handoff_procedure".
def handoff_problems(path, text, docs=DOCS):
    """[message] for each line of a senior-CEO hand-off that is a procedure: a list item or sentence starting with a procedure verb, holding a
    procedure phrase or a backticked command to run, with no pointer to the catalogue or a playbook on the same line."""
    try:
        cfg = rr.load(docs).get('handoff_procedure') or {}
    except (OSError, ValueError):
        cfg = {}
    if not cfg:
        return []
    verbs = '|'.join(re.escape(v) for v in sorted(cfg['verbs'], key=len, reverse=True))
    start = re.compile(r'^\s*(?:[-*]|\d+[.)])\s+(?:\*\*)?(?:%s)\b' % verbs, re.I)
    out, fence = [], False
    for n, line in enumerate(text.splitlines(), 1):
        if line.strip().startswith('```'):
            fence = not fence
            continue
        low = line.lower()
        if fence or line.lstrip().startswith('#') or not line.strip():
            continue
        if any(p.lower() in low for p in cfg['pointers']):
            continue   # it points to where the procedure lives
        if start.search(line) or any(p in low for p in cfg['phrases']):
            out.append("%s:%d carries a procedure (\"%s\"): a hand-off holds state and pointers only (#2276 move 20500). Replace it with the state and a pointer to the catalogue action or playbook step that owns it (releases/support-queue-actions.json, releases/support-queue-playbooks.json), or convert the procedure to code. Next: rework in Planning, owner the hand-off's author, before its PR merges" % (
                path, n, re.sub(r'\s+', ' ', line.strip())[:90]))
    return out


CHECKS = {'failure_is_ticket': check_failure_is_ticket, 'placement': check_placement, 'manifest_only': check_manifest_only, 'signed_in_live': check_signed_in_live, 'phone_390': check_phone_390, 'no_dialogs': check_no_dialogs}


def read_zip(zpath):
    if not zpath:
        return None
    with zipfile.ZipFile(zpath) as z:
        return {n: z.read(n).decode('utf-8', 'replace') for n in z.namelist() if not n.endswith('/')}


def check(map_path, zpath=None, docs=DOCS, strict=False, mirror=None):
    """(go, results, gaps): results [(rule id, ok, reason)], gaps [(rule id, quote)] for the memory rules that apply."""
    try:
        m = json.load(open(map_path, encoding='utf-8'))
    except (OSError, ValueError) as e:
        return False, [('map', False, "%s can't be read as JSON (%s)" % (map_path, str(e)[:80]))], []
    if not isinstance(m, dict):
        return False, [('map', False, "the map isn't a JSON object")], []
    return judge(m, read_zip(zpath), docs, strict, mirror)


def judge(m, zip_files, docs=DOCS, strict=False, mirror=None):
    reg, chk = rr.load(docs), rr.checks(docs)
    kinds = derive_kinds(m)
    ctx = Ctx(m, kinds, docs, zip_files, mirror)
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
    ap.add_argument('--mirror', default='')
    a = ap.parse_args(argv)
    go, res, gaps = check(a.map, a.zip or None, a.docs, a.strict, a.mirror or None)
    for rid, ok, why in res:
        print('%s  %s: %s' % ('Go   ' if ok else 'No-go', rid, why))
    for rid, q in gaps:
        print('GAP    %s (no check yet): %s' % (rid, rr.norm(q)[:140]))
    print('Go' if go else 'No-go: %d rule%s refused' % (sum(1 for r in res if not r[1]), '' if sum(1 for r in res if not r[1]) == 1 else 's'), '; %d gaps' % len(gaps))
    return 0 if go else 1


if __name__ == '__main__':
    sys.exit(main())
