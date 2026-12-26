# Hand-off: #2534, how much of the work the site does (release support-site-share-2534, r1 of the ticket)

**Handed over; r3 needs its Build and Tier 4 on the new sha; not live yet.** The zip is `releases/handover/support-site-share-2534.zip` (sha256 `026a6c35…`, r3 of the zip: r2 after the No-gos 22538 and 22540, then StagingTables::OWN for R14), built on the
live mirror `a0c5019`. The plan is `handoffs/2534-plan.md` (r2) and the map is `handoffs/2534-map.json`. The release record and its files
are in `handoffs/2534-release/`.

## What it does
- `app/lib/SiteShare.php` (new) counts each support ticket's moves. A move is a session's when its author names a session id
  (`Rescues::bySession`, the same rule that counts rescues); everything else is the site's. It counts the ticket's thread lines plus the
  queue moves on its Work ticket. `forTickets`, `words` ("Site 9 of 11 moves (81%) · 2 by sessions"), `html`, `summary`.
- `afterMoves` runs after each batch of applied moves (one line at the end of `SupportRun::fromGit` and of `GaugeTasks::fromGit`). For a
  session move on a ticket that isn't machinery work, it opens one System ticket per kind of step the site didn't take (`site-share-<source>-<step>`, e.g.
  `site-share-queue-gate-planning`; the CTO's Tier 4, 22538). Every move it was taken on is a line on that ticket's thread (ticket, n, who),
  and each move is flagged once (`site_share_flags`). Refused moves, new tickets and
  the session door's `new` are never flagged. A fault in the count is a System ticket of its own (`site-share-fault-…`); one the door
  couldn't take is named in the next fault's ticket. Machinery work follows the CTO's Tier IV ruling (22539): channel System, or a
  system-source area given by an author that isn't a session; a session's own area, or the one it named opening the ticket, never counts.
- `GET /api/site-share.php` (Back-Office staff, read-only): `?hours=N` gives the queue's share and the tickets with session moves;
  `?ids=` gives the counts per ticket.
- FAQ: `app/ui/faq/180-work-queue/0140-support-ticket-site-share.md`.

## What's next
- **r2, the display:** once 2a (#2526) and 3a (#2527) are live, add one call to `support-console.php::tv_support_status_row`. Put it on
  the row's meta line, with the queue's 24 h share on its own line above the sections: 2a points out that the split line is per status.
  Also add it to `support-ticket-console.php::tv_support_top_line`'s `$facts` (3a: inside `.st-one`'s `div.sq-f`). Both builders asked
  for it after theirs is live, with this handover after theirs. Design: notpage (move 22533).
- **The check-in:** the session manager's check-in (`trig_01J1tm3sdp7gKyikRiuKVUUb`) reads `/api/site-share.php?hours=1` through
  `live-read.yml` (option verify) once this is live. Its prompt is the session manager's to change.
- **#2534's own support ticket** becomes machinery work once the Project Manager gives it the area `dashboard/support`, under the CTO's
  Tier IV ruling. Until then, this session's own moves on it would be flagged.

- **For r2 (Release & QA's advisories, 22548):** the class docblock still says one machinery ticket per ticket (it's per step);
  `$held` lasts one request; a new machinery ticket's first "Session move:" line repeats its intake detail.
- **At Verifying (the CTO, 22544):** read how many machinery tickets each step kind opened on the first day. Once live, the ADR manager
  writes the Tier IV ruling (22539) into 0184 §8 as a note.

## What the system learned
- **The session rule already existed.** `Rescues::bySession` (#2061) already told a session's move from the site's. Reusing it keeps
  one definition. Grep for the measure's words in the live code, not only in the decisions, before writing a new rule.
- **"Machinery work" had no definition.** It was used in 0183, 0184 §8 and R0 without one. A measure that depends on a word needs that
  word defined first, as a Suggest a change for the right tier (here the CTO's Tier IV), and read from data that already exists (the
  intake map's system areas), never a hand list.
- **The door's checks catch what a test doesn't.** The local package check (package_gate, map_problems, failure_problems run before the
  handover) refused six log-only `catch` blocks and a Done-when on an /admin page with no signed-in read. Run the door locally before the
  handover; each refusal named its fix.
- **Key a machinery ticket by the step, not the ticket.** Keyed by ticket, the PM session's 96 moves on 34 tickets would have made 34
  twins a day (the CTO's count, 22538). The fix is per step, so the ticket is too.
- **Run the code path itself, not only the function it calls.** Release & QA neutered the GaugeTasks hook and the test still passed,
  because it called `afterMoves` directly. A test of a hook runs the caller (`GaugeTasks::fromGit`).
- **Don't tie the display to other builders' releases.** Shipping the count and the endpoint first, and the display after 2a and 3a,
  kept this release off their wait.
