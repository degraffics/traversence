# ADR manager's check: §2C Staging Preview & Release Controls (Jason's FRD, 2026-12-02 ~21:05 UTC), 2026-12-02

**Verdict: open, on already-set ground.** Already set, and kept:

| Part | Already set: source |
|---|---|
| Open on staging as a test account, with the staging bar (the site manager) | 0145 Phase 5; 0159 §5; `Releases::enterUrl`, `stg-enter.php`, `js/stg-bar.js` |
| A release's pages (`Releases::pagesOf`) and its `changes[].where` | `Releases.php`; release.json (playbook §3) |
| The review (UI, UX, Functional) before Publish when a release asks for it, and Publish needs a look on staging | 0179 rule 2 and its notes; `Releases::sendForReview`, `reviewed()`, `lookedAt()` |
| Staging is safe mode, never live; its pill "Staging · safe mode" | 0165; `Staging.php` |

Measured (#383's record): the review email and Open on staging both land on `/` (`to=%2F` is hard-coded), so the three
reviews were marked "[on /]", the public home page, while the change was on the Releases page. The site manager doesn't
show the STAGING pill or label, so a page can't be told from live.

Built (C), nothing dropped: Open on staging chooses the page it opens (the release's own pages first; the default is the
first page it changes); the review email opens there; the release's pages come from its files and its `changes[].where`;
the site manager carries a STAGING badge ("not live until Publish"); and its Review lists the release's pages to open
before each verdict. The review itself and its rule are unchanged: "review": false releases still publish on their checks.
