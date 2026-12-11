PLAN:
- Add tools/page-audit/stray-pages.py: a read-only audit. It takes --mirror and --docs, calls reach.index(mirror), and writes site-audit/stray-pages.md plus site-audit/results/stray-pages.json. Output is sorted, so a second run gives identical output.
- It has four functions: orphans(texts, used_by), duplicates(texts), strays(...) and propose(row).
- The stray test is the one routes-check.py uses: a page is stray when its address is in neither pages.md nor archive.md. pages.md is read as text for 'url in text'; archive.md the same way, as in routes-check's 'url in archive' test.
- Add tools/page-audit/test_stray_pages.py, per the ticket's description, plus a one-line README index entry.
- Assumes: reach.index(mirror) returns (texts, used_by); texts maps 'website/…' and 'app/…' paths to file text, and used_by maps a path to a collection of paths that link to it.
- Assumes: reach.page_url(path) returns the page address or None for endpoints.
- Assumes: routes-check.py's rewrite list of router-reached admin/portal pages is not an importable name I was given. I do not import routes_named() or that list. I use a local stand-in: any page under website/admin/ or website/portal/ is not called an orphan. Proposals carry their evidence, so the apply session can tighten the stand-in against routes-check.py.
- Assumes: routes-check.py is a hyphenated filename, so it is not importable by name. The stray test therefore reads pages.md and archive.md as text itself, as routes-check does, not by import.
- Assumes: --docs is the directory holding pages.md, archive.md and page-tree.md. The audit's outputs go under a site-audit/ folder beside it.
- Nothing is applied to any page; the report only proposes folds and retirements.

FILES:
tools/page-audit/stray-pages.py @ new
tools/page-audit/test_stray_pages.py @ new
tools/page-audit/README.md @ fb7c8876f45e91fe

CHANGES:
=== tools/page-audit/stray-pages.py ===
<<<<<<< OLD
=======
#!/usr/bin/env python3
"""Stray-page audit (#695): orphan, duplicate and stray pages, each with a
proposed fold or retire. Read only: nothing is applied; the report is a repo file.

  stray-pages.py --mirror <checkout> --docs <docs dir>
"""
import argparse
import json
import os
import re
import sys

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import reach  # noqa: E402

ROUTED = ('website/admin/', 'website/portal/')  # stand-in for routes-check's rewrite list


def _pages(texts):
    out = {}
    for p in texts:
        if not p.startswith('website/') or not p.endswith('.php'):
            continue
        u = reach.page_url(p)
        if u:
            out[p] = u
    return out


def orphans(texts, used_by):
    res = []
    for p, u in sorted(_pages(texts).items()):
        if p.startswith(ROUTED):
            continue
        others = [x for x in (used_by.get(p) or []) if x != p
                  and (x.startswith('website/') or x.endswith('app/admin/manifests.php'))]
        if not others:
            res.append({'page': u, 'file': p, 'kind': 'orphan',
                        'evidence': 'no other page or manifest links to it', 'links': []})
    return res


def _title(t):
    m = re.search(r'<title[^>]*>(.*?)</title>', t, re.S | re.I) or \
        re.search(r'<h1[^>]*>(.*?)</h1>', t, re.S | re.I)
    return re.sub(r'\s+', ' ', re.sub(r'<[^>]+>', '', m.group(1))).strip().lower() if m else ''


def duplicates(texts):
    pages = _pages(texts)
    by_title, by_url, res = {}, {}, []
    for p, u in pages.items():
        t = _title(texts[p])
        if t:
            by_title.setdefault(t, []).append(p)
        by_url.setdefault(u, []).append(p)
    for t, ps in by_title.items():
        if len(ps) > 1:
            for p in ps:
                twin = sorted(x for x in ps if x != p)[0]
                res.append({'page': pages[p], 'file': p, 'kind': 'duplicate',
                            'evidence': 'same title/h1 as ' + pages[twin], 'twin': pages[twin]})
    for u, ps in by_url.items():
        if len(ps) > 1:
            for p in ps:
                twin = sorted(x for x in ps if x != p)[0]
                res.append({'page': u, 'file': p, 'kind': 'duplicate',
                            'evidence': 'one address from two files, twin ' + twin, 'twin': u})
    return res


def strays(texts, pages_md, archive_md):
    res = []
    for p, u in sorted(_pages(texts).items()):
        if u not in pages_md and u not in archive_md:
            res.append({'page': u, 'file': p, 'kind': 'stray',
                        'evidence': 'in neither pages.md nor archive.md'})
    return res


def propose(row, archive_md=''):
    if row.get('twin'):
        return 'fold into ' + row['twin'] + ' (' + row['evidence'] + ')'
    if row['kind'] == 'orphan':
        if row['page'] not in archive_md:
            return 'retire (' + row['evidence'] + '; no archive entry)'
        return 'fold into the page that links most to it (' + row['evidence'] + ')'
    return 'fold into the page tree or retire (' + row['evidence'] + ')'


def _read(path):
    try:
        with open(path, encoding='utf-8') as f:
            return f.read()
    except OSError:
        return ''


def main(argv=None):
    ap = argparse.ArgumentParser()
    ap.add_argument('--mirror', required=True)
    ap.add_argument('--docs', default='.')
    a = ap.parse_args(argv)
    texts, used_by = reach.index(a.mirror)
    pages_md = _read(os.path.join(a.docs, 'pages.md'))
    archive_md = _read(os.path.join(a.docs, 'archive.md'))
    rows = orphans(texts, used_by) + duplicates(texts) + strays(texts, pages_md, archive_md)
    for r in rows:
        r['proposal'] = propose(r, archive_md)
    rows.sort(key=lambda r: (r['kind'], r['page'], r['file']))
    out = os.path.join(a.docs, 'site-audit')
    os.makedirs(os.path.join(out, 'results'), exist_ok=True)
    lines = ['<!-- generated by tools/page-audit/stray-pages.py, do not edit -->',
             '# Stray pages', '',
             '| Page | Kind | Evidence | Proposal |', '|---|---|---|---|']
    for r in rows:
        lines.append('| `%s` | %s | %s | %s |' % (r['page'], r['kind'], r['evidence'], r['proposal']))
    with open(os.path.join(out, 'stray-pages.md'), 'w', encoding='utf-8') as f:
        f.write('\n'.join(lines) + '\n')
    with open(os.path.join(out, 'results', 'stray-pages.json'), 'w', encoding='utf-8') as f:
        json.dump(rows, f, indent=1, sort_keys=True)
        f.write('\n')
    return 0


if __name__ == '__main__':
    sys.exit(main())
>>>>>>> NEW

=== tools/page-audit/test_stray_pages.py ===
<<<<<<< OLD
=======
import importlib.util
import os
import sys

HERE = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, HERE)
spec = importlib.util.spec_from_file_location('stray_pages', os.path.join(HERE, 'stray-pages.py'))
sp = importlib.util.module_from_spec(spec)
spec.loader.exec_module(sp)


def _fixture():
    texts = {
        'website/orphan.php': '<title>Orphan</title>',
        'website/dup-a.php': '<title>Same</title>',
        'website/dup-b.php': '<title>Same</title>',
        'website/linked.php': '<title>Linked</title>',
        'website/manifested.php': '<title>Manifested</title>',
        'website/home.php': '<a href="/linked">x</a>',
    }
    used_by = {
        'website/linked.php': ['website/home.php'],
        'website/manifested.php': ['app/admin/manifests.php'],
        'website/dup-a.php': ['website/home.php'],
        'website/dup-b.php': ['website/home.php'],
        'website/home.php': ['website/linked.php'],
    }
    return texts, used_by


def test_kinds():
    texts, used_by = _fixture()
    o = [r['file'] for r in sp.orphans(texts, used_by)]
    assert 'website/orphan.php' in o
    assert 'website/linked.php' not in o and 'website/manifested.php' not in o
    d = sp.duplicates(texts)
    assert {r['file'] for r in d} == {'website/dup-a.php', 'website/dup-b.php'}
    s = [r['file'] for r in sp.strays(texts, '/home /linked', '')]
    assert 'website/orphan.php' in s and 'website/linked.php' not in s
    for r in d + sp.orphans(texts, used_by):
        assert sp.propose(r)


def test_repeatable(tmp_path=None):
    texts, used_by = _fixture()
    a = sp.orphans(texts, used_by) + sp.duplicates(texts)
    b = sp.orphans(texts, used_by) + sp.duplicates(texts)
    assert a == b
>>>>>>> NEW

=== tools/page-audit/README.md ===
<<<<<<< OLD
`deliveries.py verify` never reads a migration
=======
`stray-pages.py` (#695): one read-only audit of orphan, duplicate and stray pages, with a proposed fold or retire for each (`--mirror`, `--docs`; writes `site-audit/stray-pages.md` and `site-audit/results/stray-pages.json`; `test_stray_pages.py`).

`deliveries.py verify` never reads a migration
>>>>>>> NEW
