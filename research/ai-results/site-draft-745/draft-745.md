PLAN:
Extend tools/page-audit/routes-check.py with sections 3 (Orphans), 4 (Duplicates) and 5 (Strays), added after section 2 and written into site-audit/routes-check.md. No site files change.
- Orphans: a page in `pages.md` or on the server that no menu file and no other page links to, excluding REWRITE endpoints. Link counting reuses the section 2 pattern, extracted into a helper `link_count`.
- Duplicates: pages sharing the same `<title>` text, or the same include target (a `require`/`include` of one .php file); a group needs at least 2 pages.
- Strays: files under `website/` whose name matches test, tmp, old, backup or copy patterns (R11).
- Each row gets a suggested call (fold in, redirect or retire), left to the executive.
- Section 2 is kept as it is (R3). The summary print gains the new counts.
- Assumes: audit.load returns {repo-relative path: text}, audit.is_page(path) is true for pages, and audit.page_url(path) gives the URL. All three are used by the existing code here.
- Assumes: no Thresholds are needed, since the patterns are fixed name matches, not limits.
- Tests on a fixture mirror and the live rerun are done by the apply session, not here.
FILES:
tools/page-audit/routes-check.py @ 4373a62e6c8d8074
CHANGES:
=== tools/page-audit/routes-check.py ===
<<<<<<< OLD
REWRITE = re.compile(r'(^|/)(router|api)\.php$|sitemap[^/]*\.php$')
=======
REWRITE = re.compile(r'(^|/)(router|api)\.php$|sitemap[^/]*\.php$')

# stray file names: test, tmp, old, backup, copy (R11: none belong in website/)
STRAY = re.compile(r'(^|[/._-])(test|tmp|temp|old|bak|backup|copy)([._-]|\d|$)|\(copy\)|~$', re.I)
TITLE = re.compile(r'<title>\s*([^<]+?)\s*</title>', re.I)
INCLUDE = re.compile(r"(?:require|include)(?:_once)?\s*\(?\s*['\"]([^'\"]+\.php)['\"]", re.I)


def link_count(url, path, files):
    """How many other files link to the page at url."""
    if not url or url == '/':
        return 0
    base = url.rstrip('/')
    if url.endswith('/'):
        pat = re.compile(re.escape(base) + r'(?:/|\?|\'|"|$)')
    else:
        pat = re.compile(re.escape(url) + r'(?![\w.-])')
    return sum(1 for p, src in files.items() if p != path and pat.search(src))
>>>>>>> NEW
<<<<<<< OLD
    open(os.path.join(docs, 'site-audit', 'routes-check.md'), 'w', encoding='utf-8').write('\n'.join(L) + '\n')
    print(f'{len(missing)} route(s) to settle, {len(rows)} unlisted page(s)')
=======
    # 3. orphans: listed or on the server, in no menu and linked from no other page, not a rewrite endpoint
    orphans = []
    for url, path in sorted(pages.items()):
        if REWRITE.search(path) or url == '/':
            continue
        if url.rstrip('/') in menus or link_count(url, path, files) > 0:
            continue
        orphans.append((url, path, 'yes' if (url in routes or path[len('website/'):] in routes) else 'no'))

    # 4. duplicates: the same title, or the same include target
    by_title, by_inc = {}, {}
    for url, path in sorted(pages.items()):
        src = files[path]
        m = TITLE.search(src)
        if m:
            by_title.setdefault(' '.join(m.group(1).split()).lower(), []).append(url)
        for inc in set(INCLUDE.findall(src)):
            by_inc.setdefault(inc, []).append(url)
    dups = [('title', k, v) for k, v in sorted(by_title.items()) if len(v) > 1]
    dups += [('include', k, v) for k, v in sorted(by_inc.items()) if len(v) > 1]

    # 5. strays: files in website/ named like test, tmp, old, backup or copy
    strays = [p for p in sorted(files) if p.startswith('website/') and STRAY.search(p[len('website/'):])]

    L += ['', f'## 3. Orphans ({len(orphans)})', '',
          'Pages no menu file and no other page links to (rewrite endpoints excluded). **Suggested** is for the executive:',
          'fold into a section (and its menu), redirect to its replacement, or retire (then into `archive.md`).', '']
    if orphans:
        L += ['| Address | File | In pages.md | Suggested |', '|---|---|---|---|']
        L += [f'| `{u}` | `{p}` | {i} | ' + ('fold in or redirect (it is registered)' if i == 'yes' else 'retire or fold in (unregistered)') + ' |' for u, p, i in orphans]
    else:
        L += ['None.']
    L += ['', f'## 4. Duplicates ({len(dups)})', '',
          'Pages sharing a title or an include target. **Suggested**: keep one, redirect the others to it.', '']
    if dups:
        L += ['| Shared | Value | Pages | Suggested |', '|---|---|---|---|']
        L += [f'| {k} | `{v}` | ' + ', '.join(f'`{u}`' for u in us) + ' | redirect to one, or fold in |' for k, v, us in dups]
    else:
        L += ['None.']
    L += ['', f'## 5. Strays ({len(strays)})', '',
          'Files in `website/` named like test, tmp, old, backup or copy (R11). **Suggested**: retire.', '']
    if strays:
        L += ['| File | Suggested |', '|---|---|'] + [f'| `{p}` | retire |' for p in strays]
    else:
        L += ['None.']
    open(os.path.join(docs, 'site-audit', 'routes-check.md'), 'w', encoding='utf-8').write('\n'.join(L) + '\n')
    print(f'{len(missing)} route(s) to settle, {len(rows)} unlisted page(s), {len(orphans)} orphan(s), {len(dups)} duplicate group(s), {len(strays)} stray(s)')
>>>>>>> NEW
