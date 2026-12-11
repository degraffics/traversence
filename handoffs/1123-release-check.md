# Ticket #1123: the release check blocks on cause; a resend takes a fast path (hand-off, 2026-12-11)

**State:** release #534 (`release-check-cause-1123.zip`) is live (15:54 UTC), synced (Sync 15:55 UTC) and byte-checked by
this session: all six files on the mirror equal the build. Tools in main (PR #2234); the release's record in main
(PR #2239). Claims returned. The ticket is at Implementation; it moves to Confirmation on the evidence below.

**Still owed (the ticket's Done when, on real records):** the first release after #534 must show in its log either
"The release check passed N finding(s) to the audit, not a block …" (part 1) or "Resend fast path: …" (part 2). #534
itself was checked by the code before it (its log still says "the advocates look again"), so it is not the evidence.
Read `deliveries/releases/` for the next releases' logs, and the verdict's `cause` on each block and audit line in
`site-audit/results/beforeafter/<N>.json`. Report the release number and the line to the CEO session and record it on
#1123 (`queue.py record 1123 result`), then `queue.py stage 1123 confirmation`.

**What was built:** decisions/0179's note of 2026-12-11 says it all, with the function names. Tests:
`tools/piece3-tests/cause.test.mjs` (18), `resend-fast.php` (17), and the README there.

**Not built, and why:** the cause is traced only where a finding leaves something to trace (a colour, an emoji). Layout,
data and the other design counts on a page the release draws still block as the release's own: nothing shows them older.
A next step, if a real record shows another kind blocked for an older cause, is to give that kind its evidence (`ev`) in
`beforeafter.mjs`. No new scheduled audit was built: the advocates' audit is the daily site checks and `team_audit_tick`.

## What the system learned
- A check that blocks "where the code runs" still blocks on what the code didn't cause: #528's colour was #526's. The
  cause is in the diff, so the check now reads the diff (`reach.py` `release_diff`) and the live source.
- A live release's record keeps only its live checks; the release check's outcome survives in its log. Evidence for a
  release's check is read from the log lines, not `checks.items`.
- `send.py` blocks on a shared file (`faq.md`) while an earlier release's delivery record still reads pending, though
  it is live: `deliveries.py verify --mirror <checkout>` against the newest sync clears it at the cause.
- The fixture test (`beforeafter.test.mjs`, 50 checks) takes about 20 minutes in a cloud container: run it once, in the
  background, logged to a file.
- The site's PHP benches run here after `apt-get update && apt-get install mariadb-server`, with `DB_HOST`,
  `DB_DATABASE=lv_main`, `DB_USERNAME`, `DB_PASSWORD` in the environment and a copy of the mirror's `sync-app` as `<root>/app`.
