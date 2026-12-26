# #2530: release 6a, Create ticket for staff, the server (built, not yet handed over, 2026-12-25 21:40 UTC)

**State:** built on the live mirror 2f86cb9 (Sync 21:18 UTC, after #2525 1a and #2532). Files in `handoffs/2530-release/` (app/, website/, release.json); map
`handoffs/2530-map.json` (map_check Go). Plan `handoffs/2530-plan.md` (r3). Test `tools/support-create-tests/support-create-ticket-test.php` 79/0; it needs
`releases/support-intake-map.json` (already carrying the staff block, byte-equal). Branch `claude/2530-create-ticket`; **not in main**, no PR yet.

## Gates
ADR Go with conditions (22490, 22491); Planning Go and design approval (the PM, 14:55 UTC; condition 6 on test tickets built). Build gate: not recorded. A review this session
started didn't finish before the handoff: the next session runs Release & QA's build gate on the final zip as its own agent. Tier 4: the CTO's own session (session_01CXLi5hT79qEYe9Kewj454P) records it on the final sha.

## What's left, in order
1. `zipcheck.py` BLOCKs on files held by releases not yet live: support-founder-answer-2529 (SupportQueue.php, SupportRun.php) and support-reply-drafts-2531
   (support-ticket-console.php, SupportQueue.php). Once both are live and synced: pull the mirror, rebuild each file on the new live copy (the changes are small:
   SupportIntake.php +169/-1, SupportRun.php::startTask +5, SupportQueue.php::nextInOrder +2/-1, support-ticket-console.php::tv_support_private_page 1 line),
   rerun the test, zip, `zipcheck.py` (exit 0), `release_send.py preflight`.
2. Release & QA's build gate and the CTO's Tier 4 on that zip's sha; handover `releases/handover/support-create-staff-2530.{zip,json}` on a claude/ PR
   (json: ticket 2530, note "... built on Sync: <time> UTC", session, drops "", allow_pending as needed).
3. Claims were returned at this handoff (21:40 UTC): claim again before rebuilding: SupportIntake.php::receive (change) and its new functions (add),
   SupportRun.php::startTask, SupportQueue.php::nextInOrder, support-ticket-console.php::tv_support_private_page, app/data/support-intake-map.json,
   website/api/support-create.php, the test.

## For 6b
See the plan's "For 6b" and "r3" sections (the endpoint's acts, release 7's tv-draft.js, FAQ #526, the file target, Look now as release 4 draws it).

## What the system learned
- **A claim expires while a release waits on others.** Four-hour claims taken at Planning lapsed before #2525 went live; zipcheck then refused `receive`. Renew claims
  when a dependency's live date is unknown.
- **A "Needs" release changes your names.** #2525 named the maker `made_by_uid` and kept `sender_uid` as the requester; building against a stand-in with the agreed
  names, then patching onto the live copy, needed no rework.
- **map_check reads a `found` entry as a path up to its first space or colon.** Write `file:function`, with the note after it in brackets with no colon.

## 2026-12-26 01:30 UTC: rebuilt and handed over
Rebuilt on the live 44e8c4b (Sync 01:06 UTC; git merge-file from 2f86cb9, no conflicts). The private page fails closed without access() (#2549, a new test check).
support-create.php's catch opens a system ticket (support-create-failed), and a noGo if that fails. The map got live-read Done-whens at 1280 and 390. PR #2979,
zip sha 576ac41b676e65bc98a8a817277a17d4fb24d22e616fc2db0b718ce529b78f30. **Waiting on:** #2978 (releases/support-intake-map.json, staff source) merged by
the session manager (the hook stops a session merging; a handover PR can't carry releases/); then the named test is 80/80. The build gate (Release & QA) and
Tier 4 (the CTO) were asked. If 3a (#2527) or 1b (#2543) lands first, rebuild on that Sync (console and SupportRun/SupportQueue), rezip, and get the gates again on the new sha.
- **What the system learned:** a release that changes a repo-side reference file (releases/*.json) needs that file in its own PR, merged before the handover, because release-send allows only the pair, handoffs/ and tools/<area>-tests/.
- **01:20 UTC:** Order (PM move 22888): 3a (#2527) first; then 6a and 1b (#2543) rebuild on 3a's live Sync. Tier 4 Go (CTO move 22892) on 576ac41b, with two conditions:
  (1) #2978 merges with this release; (2) made_subject is written raw, so whichever of 6a or 1b goes live second runs it through maskCards on write, adds it
  to maskStored's columns, and sends that rebuild back to the CTO. After a rebuild the zip sha changes, so the build gate and Tier 4 are asked again.

## 2026-12-26 03:55 UTC: live (Release #871, Sync 03:42 UTC, 067d58a), handoff point
Sent by release-send after PR #2979 merged (zip 53ffe581; build 22934, Tier 4 22933). Live check: a signed-out request to /api/support-create.php answers 401
(GET, since the hook refuses a session's POST to the live site, and the sign-in check comes first anyway). live-read.yml `support` run 51892749716 succeeded at 1280
and 390, but this session couldn't download its artifact (the artifact store isn't on its network), so the Project Manager reads the pages from that run. Claims returned.
Next: 6b (the form; see the plan's "For 6b"). Release 4 (#2528), then 3b (#2527), rebuild on 067d58a. 1b (#2543) carries the CTO's condition (2) (made_subject through maskCards and maskStored).
- **What the system learned:** a session can't verify a live-read from inside: GitHub's artifact and log downloads go to a blob host the proxy refuses. A
  live-read run should write its verdict (counts, sideways scroll, a named element found) to the run's job summary or a ticket record, not only to the artifact.
