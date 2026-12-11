PLAN:
- Cannot write a correct stray-pages.py from what is given. The brief builds on code and data I was not shown: reach.py's include/href scan (the links it finds on the mirror), routes-check.py's stray evidence, page-map.py, and the format of site-audit/page-tree.md, pages.md and archive.md. The README alone shows none of them.
- Writing the parsers blind would guess formats, return shapes and mirror paths, which R3 and the Assumes rule forbid.
- No CHANGES are given; the questions below block a correct draft.
- Assumes (to be drafted once defined): reach.py::<link-scan function> (name, signature, and the shape of the links it returns for a page), routes-check.py::<stray evidence function>, and the layout of site-audit/page-tree.md, pages.md and archive.md.
- Once supplied, the plan: stray-pages.py with main(), orphans(), duplicates(), strays(), propose(), writing site-audit/stray-pages.md and results/stray-pages.json; README index entry. The test file is written by the applying session.
FILES:
CHANGES:
QUESTIONS:
- Please carry tools/page-audit/reach.py, routes-check.py and page-map.py (or their relevant functions), plus samples of site-audit/page-tree.md, pages.md and archive.md, so the parsers and the shape of the link scan are not guessed.
- Where is the mirror's root on disk when stray-pages.py runs (the path reach.py scans), and where do the admin manifests that count as links live?
