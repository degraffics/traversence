# #2067 r6c: a docs or tools ticket closes on its verifier's pass, citing its change in main (hand-off, 2026-12-17)

Builder session_01CXLi5hWTpmCTFAagV6vs4L, blueprint stage A (decisions/0183's note of 2026-12-17), the CEO/PM's brief (moves 18216,
18222). Built on Sync 20:39 UTC (08284f1).

- **Records on #2067**: start move 18252; ADR check move 18253; back to Building move 18254; decisions move 18319; release move 18320.
- **PR**: #2583, merged into main.

## Release `wq2067-r6c.zip` (site): release #728, Live 21:01:11 UTC, Sync 21:02 UTC (14cbd6a), all 3 files byte-match; the site's byte check 54f764e53

Files: `app/lib/DecidingPm.php`, `app/lib/DraftCheck.php`, and the FAQ entry
`140-how-the-site-works/0190-how-do-you-check-that-a-fix-is-really-finished.md` (a paragraph added).

1. **A ticket with no site files closes on its verifier's pass** (`DecidingPm::confirmOne` → `confirmRepo`).
   - **Which tickets** (`repoOnly`): its plan (`DraftCheck::scopeFor`) names no `app/`, `website/` or `trvgo/` path; it names no
     release; no `.zip` release record and no release.json names it; and its verifier names no live release. Any of those, and the
     release path decides as before: a ticket with site files never closes without its live, byte-checked release.
   - **Its pass**: the newer of a verifier session's record (role verifier) and its verify call's `Task call <call>: done`
     (`verifyCallPass`; #2124 had only the call). Off Confirmation, only a pass since its last stage move counts.
   - **Its evidence**: a commit or PR its records name (`commit <sha>`, `in main (<sha>)`, `Landed on main: <sha>`, `PR #<n>`;
     `mainRefs`) that GitHub says main holds (`DraftCheck::onMain`, and the new `DraftCheck::prOnMain`: the site's
     `git merge-base --is-ancestor`, R2). Newest four, memoised per run (R38). GitHub silent: never guessed, asked on the next event.
     Not in main: said once ("no commit or PR its records name is in main").
   - **Its sketch step**: the Public UI/UX Designers' pre-build sketch step is confirmed as "no screen to sketch" (`noScreenSteps`;
     #2109's step 277 held it). Any other open step still holds it, said.
   - **Its Done**: "Done: its change is in main (commit <sha> (PR #n)) and its verifier passed (record N); no site file, no release;
     closed by the deciding PM (#2067 r6c)", with its Undo (`queue.py pm <id> unconfirm`). The close is shared with the release path
     (`closeDone`).
   - **Events**: the drain (`confirm()`) now also picks a release-less ticket whose verify call passed; `onRecord` judges a verify
     call's done outcome at once.
2. **`verifyVerdict` reads the verifier's closing line.** A longer record ending "Verify: pass" or "Verify: fail — …" (moves 17967,
   17949) is its verdict. Only the last "Verify:", at a line's start or after a sentence's end; "pass" must end the record; never the
   words mid-sentence ("the verifier wrote Verify: pass"), never "Verify: the PM's verifier." (move 17325).

## In main (tools)

- `tools/deciding-pm-tests/r6c_2067_db.php`: 26/26 on the build, 15 fail on the live copy. #2109 (as on live: Confirmation since
  19:57:24, its sketch step, the call's pass, commit 4ab8490a8; its Undo), #2109 as the verifier session left it (move 17967's words),
  #2109 moved back to Building, #2124 (no scope, commit ea11ed76d), a PR in main, a site-file ticket, a ticket with a named release,
  a commit only on a branch, GitHub silent, a later failed verify, a mid-sentence mention, another open step.
- Sweeps, live copy vs build: the 52 suites that load `DecidingPm` or `DraftCheck` give the same results (`deciding_pm_r3c_db.php`
  caught a ticket whose verifier names a live release, fixed before the send). e2e chain 34/36 (its 7 checks fail on live too);
  `tools-only.php` 51/53 on both.

## Still to see on live

- **#2109** (read live at 21:0x UTC: still at Confirmation, not yet judged) closes on the deciding PM's next drain (`resume`) or a verifier record: "PM confirm (#2035): step 1 confirmed: no screen to sketch…", then "closed: its change
  is in main (commit 4ab8490a8)…". Its verify call 2109-261217195724 passed after its last move (19:57:24).
- **#2124** was already closed at 18:40 UTC by `GaugeTasks::advance` as "Done: confirmed"; r6c doesn't reopen it. The next ticket like it
  closes through the PM with its commit named, if the PM's drain reaches it before the queue read's own close.

## Not in r6c (for the CEO/PM to ticket)

- **A verify call's "done" that says "not shown" still counts as a pass** (the CEO's incident, move 18321: #2033 closed on call
  2033-261217201827 while its outcome said "not shown: …" and the independent verifier's "Verify: fail" came 16 s before it). The
  readers are `GaugeTasks::verifyPassed`, `TaskCall::lastVerifyFailed` and r6c's `DecidingPm::verifyCallPass`; an independent
  verifier's fail since the call started should also hold the Done. `TaskCall.php` was held by team-vet-standin-2110-r2.zip's
  pending release when r6c was sent, and r6c was already in flight, so it is r6d's (a fresh session, under 200k).
- **`GaugeTasks::advance` closes a release-less ticket as "Done: confirmed"** with no evidence named (#2124). That path is right for a
  counted "already done" site change (nothing to release), but for repository work it should cite the commit as r6c does.

## What the system learned

- A gate that knows one kind of evidence starves every other kind. `confirmOne` was written for site releases, so a ticket whose
  change lives only in the repository could pass every verify and never close (#2109 sat 25 minutes after its pass, with a session
  watching). Evidence is per kind: a release Live and byte-checked for site files; the commit in main (R2's merge-base) for the rest.
- A parser that reads only the first line misses verdicts written as conclusions. Independent verifiers write their evidence first
  and the verdict last ("(a) PASS … Verify: pass"); the PM's read took only "Verify:" at the start. The rule now matches how the
  verdict is written, with a test that the words mid-sentence never count.
- A step added by a generic flow can outlive its reason. The designers' "sketch the screen" step went onto a docs ticket that has no
  screen and then held its Done. A step whose premise is false for the ticket is confirmed with the reason, on the record, with Undo.
- A stale claim blocks the next builder silently. r6b's claim on `DecidingPm.php` had no release named, so `release-live` couldn't
  return it after #720 went live; r6c released it by hand (its files byte-matched the live copy). A claim should name its release.
