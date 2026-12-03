# #200 release 1: hand-off (Builder session_01CXLi5k3RTcmUJbBS8puE9u, 2026-12-03)

Plan: `handoffs/session-jobs/plan-2026-12-03.md`, Releases 1, with O1 and Incidents (#200 moves 115–118).

## Live, synced and byte-checked
- **#403 `release-watch.zip`** (PR #1899), live 16:07 UTC; Sync 16:29 UTC `9cf57a3`, 5 files byte-match:
  `app/lib/ReleaseWatch.php` (new), `Releases.php` (goLive's Live event → `ReleaseWatch::onLive`), `BeforeAfter.php`
  (`inFlight` counts a sync waiting for its byte check), `Scheduler.php` (releases_tick's description), `app/ui/faq.md`.
- **#404 `release-watch-2.zip`** (PR #1906), live 16:56 UTC; Sync 16:57 UTC `9edb045`, 2 files byte-match:
  `app/scripts/releases_tick.php` runs `ReleaseWatch::tick` before its early exit; `Releases::tick` no longer calls it.
- Tests: `tools/release-watch-tests/watch.php` 38/38 (MariaDB bench, fake GitHub; `DB_HOST/DB_DATABASE/DB_USERNAME/DB_PASSWORD`).

## What it does
Live → probe (O1) → dispatch `sync.yml` once (a waiting run, one started after the publish, or one asked 2 min ago covers
it) → the byte check on releases_tick (git blob ids against the newest "Sync:" commit) → "Live, byte-checked". A mismatch
asks once more; still mismatched, or no sync in 60 min (no run 3 min after asking: asked once more) → ticket for the
Release & QA Engineering Lead (lane `it-manager`; TeamRoster has no Release & QA lane) + an "Incident:" result record.
Stuck 20 min at Planned/Approved/On staging/Vetted with nothing it waits for, or withdrawn by itself → one ticket per
release and state. State: `site_release_settings` keys `sw:<id>`, `sw:st:<id>`, `sw:probe`, `sw:asked`.

## O1's result (recorded on #200, move 147)
GITHUB_SYNC_TOKEN **may not** start the sync: 403 "Resource not accessible by personal access token" (#404's Live event,
16:56 UTC). So every Live release opens a Work-queue ticket for the session manager to run the sync; the site byte-checks
it once the commit lands and records the outcome on that ticket. Jason's step to end it (R35, the CEO's to brief): give
the token Actions: read and write on degraffics/traverse-3way-sync — https://github.com/settings/personal-access-tokens

## Incident (recorded on #200, move 144)
R7: #403's watch never ran — `releases_tick.php` exits "Nothing scheduled or stepping on." before `Releases::tick`, and
the tests drove the class, not the script. Fixed in #404 with a test of the script's order.

## Left for release 2 and after
Release 2 (session silence, `incident` record kind, per-rule history) and release 3 (R6/R10 docs, retiring the hourly
trigger) per the plan. #403 itself was synced by hand (live before its own watch could run); #404's ticket from the
Live event can be closed once its sync's byte check shows on its record.
