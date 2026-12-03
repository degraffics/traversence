# The before-and-after check: a release names an intended drop (Work queue move 185)

One-shot Builder, session_01CXLi5ifJumYMhxozskRneY, 2026-12-03. A Tier 3 change to a release check, reviewed and merged by
the CEO for the empty Release & QA lane (moves 203–205; Jason ~19:30 UTC: never to him, R20).

**Why:** #405 (#201, needs-founder.zip) withdrew itself on "Fewer rows: 241 before, 216 after" at /admin/config/control,
an intended move to the closed Backlog (the CEO's ruling, move 184).

**Built (tool side only, per the session manager's scope of 19:27 UTC):** #201's Builder's v2 design (CEO-accepted), in
`tools/page-audit/beforeafter.mjs`: release.json's `also_changes` entry `{page, why, fewer, at_least}` (`fewer`: rows,
cards or pins, or a list) turns that drop, on that page and kind only, into a note and an entry in the verdict's new
`named`. `at_least` is required (a whole number, 1 or more); below it, at 0, with no floor or no reason it blocks, saying
why. `pageKey`/`samePage` match a page by its path however it's written (a full address on traversence.com, www. or
staging.trvgo.us, a trailing slash, `/index.php`, a `?query` view, an anchor); another site, `//host/…` or a relative path
names nothing. The partial look and everything not named stay strict; a release without the key still blocks.

**Tests:** `tools/piece3-tests/compare-fewer.test.mjs` 33 (v2's 13 cases included), `compare-closed` 10, and the rest of
piece3-tests' .mjs (see the PR).

**Not here:** showing the named lines on the release's card and in the digest (`BeforeAfter::namedLines`) is follow-up
move 209, a site release. A draft was built and taken out of this PR on the session manager's scope; #201's Builder has
one too.

**Next:** #201's Builder resends `needs-founder-2.zip` with `"also_changes": [{"page": "/admin/config/control", "why":
"…", "fewer": "rows", "at_least": 200}]`.
