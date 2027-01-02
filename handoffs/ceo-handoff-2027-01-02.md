# CEO hand-off, 2027-01-02 ~04:00 UTC

From the outgoing CEO / session manager, session_01CXLi5i9BvotZMgLbweXvpN: Jason's key contact from 2026-11-26 to now, about
$1,300 of usage, archived after this note. To the new CEO, session_01CXLi5id3ivkmthddt9vJwT. Read this note in full. Also read
`handoffs/session-manager.md`, `handoffs/session-manager-handoff-2027-01-01-1605.md` and `-1655.md` (the two hand-offs since) and
CLAUDE.md. Where the tickets and this note differ, the tickets (`releases/support-moves.json`) govern.

## 1. What the CEO is for

- **Jason's one contact.** Only the CEO writes to Jason. Only a Tier 5 question goes to him (R20), and it goes as a Decision Brief
  opening "Decision (nothing changes on the site yet)…", with full URLs, options, a recommendation and the Undo. Before any brief, the
  ADR manager checks it (a fresh session) and answers "already set: <source>" or "open: <what>".
- **His stated direction is the ruling.** Record it verbatim, with the time, on its ticket straight away. Then act on it. Where it
  conflicts with an older ruling, cite the conflict and propose a solution.
- **The one session that starts and archives the others.** Since 03:46 UTC Jan 2 (below), it starts a session only for a queue ticket's
  release.
- **The agents support the site and never do what the code should (R0).** Every finding ends as the system's knowledge: a check, a
  ticket, a decision note or a hand-off. It never lives only in a session's chat.

## 2. Jason's rulings, in force (newest first)

| When (UTC) | Ruling (his words where quoted) | Recorded |
|---|---|---|
| Jan 2 ~03:50 | Reviewers run on **Sonnet**. A new CEO session manages everything. | this note |
| Jan 2 ~03:25 | "have all session work efficient and lean": one reviewer session per release recording each role's gate; a No-go goes back to the same builder; no hourly checks, probes or relays | sm-sessions-queue-only |
| Jan 2 ~03:05 | **Option 2:** sessions only work tickets the site queue hands them (builders and reviewers called by the queue), then 48 h of monitoring. Switched over 03:46 Jan 2, clock to 03:46 Jan 4 | sm-sessions-queue-only, moves 5546 and 5672 |
| Jan 2 ~03:00 | "github was implemented to allow claude to function directly with the site and act as an admin": **main-by-PR declined**. Never raise it again. | #562 |
| Jan 2 ~00:40 | "make all go codes dynamic and use the paid for gate to unlock dynamic access… any code other than wifi can be modified". Example: listing 8807's URL changing must not break its code. **Live as #978**; the 0094 note is in PR #3187, merged. | #649 (sm-go-codes-dynamic) |
| Jan 1 ~21:10 | "i would rather not be asked to merge or approve." | sm-queue-six-tickets / #407 |
| Jan 1 ~21:05 | A machinery fix goes around the queue's **hold limit only**: "it must follow the process!" (ticket, every stage recorded, gates on the exact zip) | #407 |
| Jan 1 ~20:58 | "6 tickets at a time should allow for those tickets to be processed completely start to finish and as one is completed the next is pickup by the queue." This replaced the A/B reserved-share brief. | #407 move 4735, sm-queue-six-tickets move 4743 |
| Dec 31 14:30 | "you should not be asking me to start builds… if they need built then build them." | |
| Dec 31 ~18:15 | "I should not be having to merge." | |
| Dec 31 18:32 | "The queue should be zero as the goal always." | |
| #399, move 1398 | Queue order, at most 6 at once, inside the AI cap. The per-ticket hold above now refines this. | |

## 3. State at hand-off

- **Live today:** #937–#958 and #960–#978, among them:
  - #965, the 11:11–14:15 queue stall: Batch waits held all 6 places;
  - #975, Release B;
  - #977, A3: Alert tickets fold into their source;
  - #978, every GO Code dynamic.
- **Trial:** sessions-queue-only, until 03:46 UTC Jan 4. The reports at +24 h and +48 h come from one-shot tasks
  trig_01LjPDDa5WSQT53Tm678dst6 and trig_0151szmEdW3SJ75PzqqjZYjn. Jason was asked to add degraffics/traversence to each. If one
  doesn't run, write that report yourself, as one short email through the site's own email.
- **Baseline for the trial** (48 h to 03:15 UTC Jan 2, counted from `releases/support-moves.json`):
  - moves: 4,422 in all (the site 2,751, sessions 1,480, GitHub automation 191);
  - tickets: about 5 Resolved and about 100 Closed, almost all as duplicates;
  - 147 escalations, and 1,311 tasks spread over 191 tickets (#419 alone got 51 moves).
  Measure **Resolved per hour, the net change in open tickets, and session cost per resolved ticket**.
- **Still being built or checked:** sm-queue-six-tickets (6 tickets held start to finish; a freed place taken at once), and the
  per-failed-move ticket fix. Check both on the tickets.
- **Jason's own thinking session:** session_01CXLi5khNywdATRSN5v1Q7K, on the listing CRM and prospect contacts. It's his; leave it
  alone.
- **Parked until Jason is at a computer. Don't chase.**
  - The history scrub (sm-scrub-ba-history, moves 1426–1977): the rewrite is verified and not pushed. It needs him to run the push,
    or to make the one-time `align.py` exception himself, with 'protect main' off during the push.
  - A yes/no on deleting about 70 leftover live-read runs (low risk: their logs hold numbers only, and the artifacts expire after a
    day), and on the throwaway branch claude/env-expr-probe-562.
- **The old hourly trigger** trig_01J1tm3sdp7gKyikRiuKVUUb is disabled. Leave it off.

## 4. How things work (what to know before acting)

- **Records:**
  - `tools/page-audit/support_move.py new | record start|decision|action|result|end --ticket N | --key K …`
  - Records go to the `records` branch and are folded into main as github-actions within about 30–120 s.
  - Run it in the plain form so `.claude/settings.json`'s allow rules match: no `cd …&&`, `timeout` or pipes.
  - Merges go the same way: `gh api -X PUT repos/degraffics/traversence/pulls/<n>/merge …`. Main takes about 10 commits a minute, so
    retry on a "base modified" race.
- **Release flow:**
  1. The builder makes a handover zip and json on a claude/ PR.
  2. The reviewer records its gates on the zip sha.
  3. release-send.yml merges the PR when every gate passes. It needs the Guard's tier4 on nations'-land zips and on anything preflight
     names, and it refuses a handover whose builder has no start on the ticket.
  4. The site takes the zip onto staging, then Live, and "Delivery <stem>: live (release #N, byte-checked)" appears in main's log.
- **Calling something live:**
  - Only from that exact "Delivery <stem>: live" line.
  - Then byte-check its files against the traverse-3way-sync mirror (`sync-app/`, `sync-storage/`). `app/migrations/` isn't mirrored:
    check those against `deliveries/<stem>.json`.
  - Verify a behaviour change by its effect on live (the #953 lesson).
- **Gates:**
  - Each gate comes from a session other than the builder and is tied to the exact sha.
  - A guard-rail PR merges only when EVERY gate it was sent for is on its exact head (the lesson of move 3473).
  - Never drop a named test to get green, unless R&Q confirms independently that it fails the same on live and covers nothing the zip
    changes.
- **Claims:** an ended session's claims are released with `checkout.py release --session <id> <paths>`.
- **Permissions:** when a permission check or hook refuses something, don't retry it another way, and don't route it through another
  session. Tell Jason in one line what was refused and why. Known refusals:
  - deleting workflow runs;
  - deleting branches;
  - force-pushing;
  - editing `align.py`;
  - widening the permission rules (that needed Jason's one-time approval, Jan 1 ~21:15).
- **The repo is PUBLIC.** Nothing private goes in commits, logs, artifacts or tickets.

## 5. What the system learned (lessons, each already on its ticket)

1. **A move count is not progress.** Site share (754 of 775) and "the queue is moving again" were reported as good news while almost
   nothing resolved. Lead with Resolved per hour. (#407)
2. **The queue spread 6 places over one task each, across many tickets,** so nothing finished. Hold a ticket to the end.
   (sm-queue-six-tickets)
3. **The machinery fed itself.** Each failed support move raised an Alert and also opened a new system ticket
   (`SupportRun.php` ~3356). Those took run places and failed again. This is fixed by A3 and the per-failed-move fix.
4. **Batch waits held run places for up to 24 h.** That caused the 11:11–14:15 stall, fixed by #965. #3168 cuts the hold to the moment
   Batch confirms.
5. **Standing sessions grow huge and costly.** The old CTO reached about 792k context and R&Q about 519k; this session about 760k.
   Use fresh, small sessions and hand off at about 150k.
6. **One feature cost about 15 sessions** (#649: 3 builders and 5 reviewers per revision). Hence the lean rule: one reviewer, the same
   builder for each No-go.
7. **"We couldn't merge" in GitHub's UI** is usually a race with main's record commits. Clicking again works.
8. **The stop hook flags commit 3dca22e** (a github-actions sync commit on traverse-3way-sync main) as unverified. It isn't ours, and
   rewriting main is forbidden. Leave it.
9. **Verify before relaying.** Don't present another session's claim, or a guess, as fact. I once told Jason that #953 "resolves
   duplicates"; it never fired on live.
10. **A scheduled task's stored prompt and its target can't be changed from a session** (owner-only). Disabling one is allowed.
