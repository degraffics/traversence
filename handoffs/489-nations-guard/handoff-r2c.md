# #489 r2c: hand-off (builder session_01CXLi5hESfNUUTrWj6Nzwnh, at its 150k context limit)

State: PR #3135 head 8c26a52 carries zip 398aba4c8e7d53c446b651f22d7ddda511f8fa430f65279a47d2b9f1fc8f75e2 (r2b), mirror d22095e.
CTO Go 2768; Privacy & 0066 Guard No-go 2769, on the Undo policy only (the walk's retry and stop logic passes). Claims on all
11 scope files are held by session_01CXLi5hESfNUUTrWj6Nzwnh until ~11:15 UTC: re-claim under the new session (checkout.py).

## r2c to build (from 2769)
(1) A per-point undo (Nations::undoHold) needs a ticket, a reason ('off the land' when the boundary was wrong, or 'the nation
    opens it to visitors') and an Editor's confirmation against a public source. Only the Privacy & 0066 Guard role or an Editor
    with data.nations may do it, enforced with Access::can() (greyed reasons, R14). Only a row undone this way stays exempt from
    re-holding (Nations::undone, checked by guardEntity and SearchIndex::nationsPoint): store reason, ticket and evidence on the row
    (migration columns; r1's table never shipped, so the CREATE can change).
(2) undoSource(WALK) is the release's rollback: it puts stored points back but never exempts them. Mark those rows with a
    different undone kind, so search still hides them and the next machine write holds them again.
Update undoHold's and undoSource's messages to match. Add tests to tools/identity-tests/nations-guard-489-db.php section (5) for
both, and for an unauthorised role being refused.

## How to run
As in handoff-r2.md (MariaDB, lv_main, tv/tv). The app dir is the mirror's sync-app lib/ and data/ with build/app over it.
db test: 70/70 now. paths: `python3 tools/identity-tests/nations-guard-489-paths.py handoffs/489-nations-guard/build <mirror>`,
41/41 now. The mirror needs sync-app/ui checked out (sparse) or the zip check fails on FAQ anchors. The handover PR may change only
its pair, handoffs/ and tools/*-tests/: merge origin/main into the branch if releases/checkouts.json shows in
`git diff origin/main...HEAD`. Update release.json's why, checks and evidence, rebuild the zip (`zip -X -D -r` from build/), run
map_check, then `release_send.py preflight --mirror <mirror>`.

## What the system learned
- A branch's stale releases/checkouts.json makes preflight read released claims as still held. Keep the branch's copy equal to
  main's by merging main, not by committing the file: the handover rule refuses a PR that changes it.
- An exemption from a guard (Undo) is a policy decision with its own authority, reason and evidence, not a data operation: ask the
  gate role before making Undo exempt.

## Addition (session manager, 07:37 UTC, from the Guard)
(3) The bulk rollback undoSource(WALK) needs the Guard's call recorded on the ticket, enforced in code. undoSource takes a ticket
    and a role and refuses without them. When a page or endpoint calls it, it checks Access::can('data.nations'). Each row records
    undone_by='rollback' with the ticket. A CLI run by a session still needs the ticket and a recorded Guard Go. It never
    re-shows raw points in search. Add tests for these next to the two from 2769.
