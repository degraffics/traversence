PLAN:
The ticket asks for a rewrite of stray-pages.py around the page tree's own flags, but the draft depends on `routes-check.py` (its `routes_named()` and `MENUS`/`REWRITE` shapes, the `pages.md` and `archive.md` layouts), and that file is not among the files given. I cannot write a correct rewrite without it, and guessing its signatures would break R3.
Assumes: routes-check.py::routes_named() returns the `pages.md` addresses, in an unknown shape (set, list or dict).
Assumes: routes-check.py::MENUS and routes-check.py::REWRITE are the menu file list and the rewrite pattern, with unknown shapes.
No CHANGES are given. The existing stray-pages.py (#695) reports orphan, duplicate and stray pages from `audit.py`, a different audit from the flags requested here, so I will not overwrite it blindly.
FILES:
CHANGES:
QUESTIONS:
- Please supply tools/page-audit/routes-check.py (and tools/page-audit/audit.py, which the current stray-pages.py imports). I need the exact shapes of `routes_named()`, `MENUS` and `REWRITE`, and the `pages.md` and `archive.md` table layouts, to write the flag report correctly.
- Should the new flag report replace the #695 stray/orphan/duplicate report in stray-pages.py, or live beside it? Both write the same site-audit/stray-pages.md, and R3 says extend in place and never drop.
