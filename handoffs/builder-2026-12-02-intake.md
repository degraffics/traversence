# Hand-off: Builder (session_01CXLi5kymiEd2jbv847PGfa), 2026-12-02 ~21:30 UTC: FRD A → B → C

Jason's FRD (`handoffs/create-new-ticket/frd-2026-12-02.md`); he approved B and C in this session ("Build §2B and §2C as
relayed, releases with no review stop"). One release at a time on staging, in order A → B → C, each "review" absent (publishes
on its checks). Report to the CEO (session_01CXLi5iCdnq53AU3mLSTS9w): one line per release live, the full report after C
(claims, files, check and zipcheck results, live confirmation; "ready for the Bookkeeper Ledger /admin/backoffice/money ticket next").

## A: Create new ticket: #385 (`create-new-ticket-2.zip`), LIVE 2026-12-02 (its claims checked in; the sync and byte check are the session manager's)
- #384 (`create-new-ticket.zip`) withdrew itself: its seed's `control_gauge_task_adrs` insert used auto ids, which lag on
  staging (#377). The -2 gives every seeded row an explicit `MAX(id)+1` (B's and C's seeds too). Hand-off:
  `handoffs/create-new-ticket/README.md`. Once #385 is live: move its ticket to Confirmation, check the claims in.
- Tests: `tools/create-new-ticket-tests/intake.php` (80), `press.js` (15), `tools/task-seed-tests/seed13.php` (7).

## B: Publish & runner delays (`handoffs/publish-delay/`), built, not sent
- ADR check `adr-check.md` (#381 lost 74 min to a verdict push conflict; #383's dispatch started 10 min late).
- `build/app/lib/BeforeAfter.php`: `run()`, `runFrom()`, `runWords()`, the evidence re-ask in `step()` (no run 10 min after
  asking, or a run finished 5 min with no verdict), a note on the card when the run starts; `words()`. Seed: `task-seed-14`.
- `beforeafter.yml` (new copy at `handoffs/publish-delay/beforeafter.yml`, NOT yet in `.github/workflows/`): `run-name`
  "before-after #<N> <phase>" (the site finds runs by it) and the verdict commit rebuilt on the newest main each try. Copy it
  over `.github/workflows/beforeafter.yml` in B's PR: the site side needs the run-name to see runs.
- FAQ: `faq-edit.md` (apply to the live `faq.md` once #385 is live and synced). Then zip (`app` + `release.json`), zipcheck,
  `send.py` (pass `--allow-pending queue-moves,releases-parallel`, stale records).
- Tests: `tools/publish-delay-tests/runs.php` (16); Piece 3's pipeline 22, tickwait 6, ruling1 42, closed 10, rule2 25,
  onstates 7 the same as live; `seed14.php` (7). Bench: mariadb (user t/t, db lv_main), live sync-app copied with the build over.
- Claims (this session's, release publish-delay.zip): `BeforeAfter.php::ask,step,words` change, `BeforeAfter.php` add, `task_seed_14.sql`.
  A fresh session re-claims under its own id (checkout.py claim … --release publish-delay.zip) or send.py claims for it.

## C: Staging preview (`handoffs/staging-preview/`), built, not sent
- ADR check `adr-check.md`. `Releases::pages()/pathOf()/landing()` (own pages first, from files and `changes[].where`), the
  review email lands on `landing()`; Releases page: an "Open at" page select beside Look as (`sections.php::tv_admin_mod_releases`,
  `admin-releases.js`); `stg-bar.js`: STAGING · not live badge, Review lists the release's pages (current marked). Seed `task-seed-15`.
- FAQ: `faq-edit.md`. Tests: `tools/staging-preview-tests/pages.php` (7), `bar.js` (8, 1280 and 390; screens in `screens/`),
  Piece 3 pipeline/ruling1/rule2/closed pass; `seed15.php` (7).
- Claims: `Releases.php::pagesOf,sendForReview,lastLooked`, `sections.php::tv_admin_mod_releases,tv_admin_staging_mirror,(top)`,
  `admin-releases.js`, `stg-bar.js` (change); `Releases.php`, `task_seed_15.sql` (add).

## Before each send
Fetch the mirror (a sync after #385 will move `faq.md` and `control-console.php`); rebuild any file a live release changed
since 51e34e6 (B and C touch none of A's files except `faq.md`). Queue tickets: queue.py moves 4 (A), 5 (B), 6 (C) are on
main, but the site doesn't apply them (queue-pull isn't live); each release's own seed makes its ticket.
