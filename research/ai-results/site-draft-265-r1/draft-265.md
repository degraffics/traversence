PLAN:
Assumes: routes-check.py (tools/page-audit/routes-check.py) exposes routes_named(), MENUS and REWRITE as module-level names; I was not given its source, so I only reference those names and do not depend on their signatures beyond what is stated in the ticket (routes_named() takes no arguments and returns pages.md addresses; MENUS is a list of repo-relative file paths).
Blocker: I was not given routes-check.py, pages.md or archive.md, so I cannot write the parsing and flag logic without guessing their exact shapes. A guessed shape sends a wrong tool to the apply session.
No CHANGES are given until the source is supplied.

FILES:
tools/page-audit/stray-pages.py @ new
tools/page-audit/test_stray_pages.py @ new

CHANGES:

QUESTIONS:
- Please supply tools/page-audit/routes-check.py (for routes_named(), MENUS, REWRITE and its page/address regexes) and a sample of the archive.md table layout (columns and the Archived/Removed status cells). Without them the address, file and status parsing would be guessed.
