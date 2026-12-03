# The before-and-after check: a release names an intended drop (#217, Work queue move 185)

One-shot Builder, session_01CXLi5ifJumYMhxozskRneY, 2026-12-03. Tier 3 change to a release check, reviewed and merged by
the CEO for the empty Release & QA lane (moves 203–205; Jason ~19:30 UTC: never to him, R20).

**Why:** #405 (#201, needs-founder.zip) withdrew itself on "Fewer rows: 241 before, 216 after" at /admin/config/control,
an intended move to the closed Backlog (the CEO's ruling, move 184). `beforeafter.mjs`' data rule had no way to be told.
#201's Builder drafted a `fewer` key in its own session; its branch `claude/check-fewer-draft` never reached origin, so
this was rebuilt from move 185's description.

**What's built**

1. `tools/page-audit/beforeafter.mjs`: release.json's `also_changes` entry `{page, why, fewer, at_least}` (`fewer`:
   `rows`, `cards` or `pins`, or a list) turns that drop, on that page and kind only, into a note and the verdict's new
   `named` list. CEO point 1: `at_least` is required (a whole number, 1 or more); below it, at 0, with no floor or no
   reason, it blocks, the block saying why. CEO point 2: `pageKey`/`samePage` match a page however it's written (a full
   address on traversence.com, www. or staging.trvgo.us, a trailing slash, `/index.php`, an anchor, %-escapes); the
   query must match; another site, `//host/…` or a relative path names nothing. Both data-rule sites (the partial look
   and rule 3) use it. Everything not named, and a release without the key, block as before.
2. CEO point 3, the site's side: release `ba-named.zip` (`releases/inbox/`, its build in `build/`):
   `BeforeAfter::namedLines` reads the verdict's `named` and each line goes through `Releases::noteFromCheck`, on the
   release's card and in the daily summary's record, as the far timeouts do. FAQ "What is the before-and-after check?"
   says so.

**Tests:** `tools/piece3-tests/compare-fewer.test.mjs` 32, `named-lines.php` 15 (`php named-lines.php <app copy>`),
`compare-closed.test.mjs` 10, `before-timeout` 12, `ba-screens` 6, `design-rules` 33; `beforeafter.test.mjs` (the fixture
site) as reported on the PR. Not run: `tickverdict.php` (needs MariaDB, not in this container).

**Next:** once ba-named is live and synced, #201's Builder resends `needs-founder-2.zip` rebuilt on that sync (faq.md is in
both) with `"also_changes": [{"page": "/admin/config/control", "why": "…", "fewer": "rows", "at_least": 200}]`.
