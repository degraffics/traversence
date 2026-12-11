PLAN:
- Cannot write a correct stray-pages.py: its core logic depends on file formats and the existing routes-check.py contents, none of which I was given.
- The brief says "routes-check.py's sets (pages.md/archive.md vs sync-storage)", "archive.md against website menu/nav files", and "shared nav/menu/rail includes (sync-app/ui, sync-storage)". I do not have routes-check.py, the archive.md and pages.md formats, the mirror's directory layout, or how menus declare hrefs.
- Reusing routes-check.py's sets is required (no new checks, R3, R5), and importing them needs their names and signatures.
- Assumes: none made; every assumption here would be a guess at file formats.

FILES:

CHANGES:

QUESTIONS:
- Please supply tools/page-audit/routes-check.py as a reference: I need the exact names and signatures of the functions or sets that compute unlisted and missing pages, and how they read pages.md, archive.md and sync-storage.
- What is the line format of pages.md and archive.md (how is an address, a file and a status or archive marker written per page)? I need this to parse the archived-but-in-a-menu and removed-but-reachable flags.
- Under traverse-3way-sync/, where do the website page files, sync-app/ui and sync-storage live (relative paths), and how do the nav, menu and rail includes declare their links (PHP href strings, an array, or a data file)?
- How is the mirror commit recorded for the report header (a file such as traverse-3way-sync/.commit, a git command run in that directory, or a passed argument)?
