# Gate tooling (#2271): hand-off (2026-12-18)

Done: `map_check.py` + `check-tools.json` (fixed map template, Go/No-go per item; a table counts when live code or a delivered migration created it), `layover.py` (test tree = live mirror + zip, no migrations/handoffs/tools/design), the door's runtime-path lint (`package_gate.runtime_reads`), `send.py`'s map rule, `live-read.yml` `support` + `support-live-read.yml` (started by a delivery's Live push), and item 5 as release `smoke-signin-2271` (`Releases::smokeItem`). Tests: `tools/gate-tooling-tests/test_gate_tooling.py` (23), `tools/release-tests/smoke-signin-2271.php` (11). Map: `handoffs/2271-map.json`. PRs #2705, #2706, map_check migrations change 8bfada4. The Senior CEO runs the independent check of the release.

## What the system learned
- The blank Support page was code reading a migration file at run time, not a missing table: migrations run at release, so their tables exist in live's database though live keeps no `app/migrations/`. The refusal is the runtime-read lint; the map check only asks that a table be created by live code or a delivered migration.
- A redirect to sign-in is not an answer: the smoke check now reports it as "couldn't check" (null).
- The site cannot sign in as a test account on live: logins are shown once and never kept on the server (`TestAccounts`). A server-side signed-in smoke check needs a stored staff test login with its TOTP secret, or a new auth path: a Tier 4 security decision, not built. The signed-in read is `live-read` `support`.
- `send.py`'s pipeline check needs MariaDB (`DB_USERNAME`, `DB_PASSWORD`, database `lv_main`); it fails 7 checks on the live copy alone, so they are not a zip's.
- A ticket just opened is not on the site's list for up to an hour, so `queue.py take`/`record` are refused until it appears.
