# Builder playbook: how a build session works (Jason, 2026-11-18)

Jason, 2026-11-18: "the last couple of sessions have started to make mistakes like failed releases or deviations in
handling communication or processes already established so address the way sessions work to be thorough, efficient,
and accurate while expediting good code and communications." Every build session reads this before its first release.
Each rule below comes from a real mistake (in brackets) so it isn't repeated.

## 1. Before writing code

- **Draft in the batch, verify in the session** (Jason, 2026-11-28: "keep the batch for analysis and drafting, from the $100 credit good to Dec 27, and use sessions only to verify, test and send what it drafted. Good plan."). Analysis and draft patches go through `tools/batch/batch.py` (a `--max-usd` limit; results in `research/ai-results/`). A build session starts from that draft, then verifies it against the live mirror, tests it and sends it through every normal check. Nothing ships from a batch directly. Moving work from the batch back to sessions needs his OK through the CEO.
- **Read the decisions and the live code for the area first**, and the hand-off you were given. If Jason "already
  outlined" it, it's in a decision: find it (`grep -rl` in `decisions/`) before proposing anything. [The hero and stock
  photos process was re-proposed though 0058 §30, 0138 and 0143 §4–5 already set it.]
- **Before asking Jason how something should work, quote the decision.** Search the decision for the area, then ask
  only about a real gap or a conflict, naming the sections ("0171 §6 says the system tries its own fix first; §7 says a
  trip clears by itself; your Overpass answer says a person clears it. Which applies to every trip?"). Never ask him to
  define again what a decision already defines, and never describe how today's code works as if it were the rule.
  Re-read the decision before each release: in a long session, what you read early has been condensed. [3b-3: Jason was
  asked "when should a trip wait for a person?" though 0171 §6 already said the system tries its own fix first.]
- **Start from the newest sync**: fetch the mirror, and if a release went live after its last "Sync:" commit, ask the
  session manager to run one. Never build on a copy held earlier in the session. [#117's follow-up was nearly built on 01:32.]
- **Claim before writing** (`checkout.py claim`), as CLAUDE.md says.
- **Nothing else in flight on your files, just before merging.** Check main's release records for another release
  Planned or On staging that touches a file you carry; if one does, wait for it to go live and sync, then rebuild that
  file on the new live copy. [#270 (Orders release A) overwrote #269's (the board's) lines in kit-css.php, tools.php and
  faq.md: both were merged a minute apart, and the mirror check ran before #269 had synced.]
- **Build with live data, through the test accounts** (Jason, 2026-11-23: "this is why we have those accounts, we use them
  for building and audits, so we should not be reinventing things when we already have the tools to do our job"): check a
  build's state, examples and mockups against the live site's own records, never by guessing or sample rows alone. Start
  `.github/workflows/live-read.yml` (Run workflow: `orders`, or `order` with its number): it signs in as the test
  Executive from `CHECK_ACCOUNTS`, opens only those admin pages, presses nothing (every write is refused), and keeps the
  text and pictures as a 1-day artifact. Never build a new access path when one exists. What's read stays out of the
  repo (clients' names and details are private); the health report stays totals only (0145 §1).

## 2. Building

- **Fix it where it's seen.** A step, a warning or a held line carries the button that fixes it, on that card; another
  tool opens in a drawer (`at_hand`, `data-peek-frame`), never a new page. [Jason: "Fix it can't take me to another
  page. I already explained this."]
- **Every action has its way back on the same card.** A "Leave it paused" needs a "Switch it on"; a hold names what
  lifts it. [W1 stayed paused with no way to resume it on the card.]
- **A press comes back to where it was pressed**, with its answer beside it (`TvAsk.say`), never a reload at the top.
  [Start's buttons reloaded the page, so "Check again" looked like nothing happened.]
- **A hold is as narrow as its cause**: one red line holds only what uses it; one timeout is retried, not a stop.
  [The hub lines held the whole system; W1 stopped on one Overpass timeout.]
- **Words stay true.** When behaviour changes, change every notice, note, FAQ entry and code header that described the
  old behaviour, in the same release. [The "until Release B" notes; Start's header still describing the old pacing.]
- **Downloads and reports work on a phone** (a file, or a page that opens). [Start's Report didn't download.]

### The principles (Jason, 2026-11-19: "Talk with manager about the principles to avoid these requests")

Each one comes from a request Jason had to send. Build to them, and the session manager reviews against them (8).

1. **The system fixes first; a person is the last resort.** Before anything waits on a person, the system tries what it
   can: retry, re-check, re-run, start again after its check. A person is asked only for what needs one: a decision, a
   key, money, someone outside. **Exception:** a site that refused or blocked us is held until a person reactivates it,
   and the system never retries it on its own (Overpass; 0164's R-rules). Retrying is for our own failures and
   timeouts, never for someone else's refusal. [A slow call stopped W1 and waited for an admin.]
2. **Stop only for harm, never for "doing less".** A stop is for a refusal, being out of budget, or risk to data or
   money. Slowness and partial work are warnings that clear themselves. A stop is as narrow as its cause. The
   same exception as 1 applies: a refusal or block is held for a person. **When a retry or crash becomes a trip is
   already decided** (0171 §5, Jason's 3c note): a warning while the system tries again, a trip when a back-off reaches
   its case limit or a crash outlasts its tries. This principle doesn't reopen it. [Slow trips stopped W1 and W4; 4e.
   Proposing "server errors never trip" re-asked 3c's rule: "We already have a rule for how trips get set", 2026-11-19.]
3. **Every alarm carries the button that resolves it.** Never a question to get past ("What fixed it?"), never only
   "more info". If the system can't fix it, the alarm names the one thing a person must do, with the button or the
   exact link. A button that can't work yet is greyed with the reason. The fix follows CLAUDE.md's Pulse rule: a step
   doable from the alarm is a button that does it; a step at an outside service carries its link. [Resolve only asked
   for words; 4e made it "Check and start again".]
4. **Words follow the state as it is now.** An alarm, a row or a trend says what's true now, refreshed when the state
   changes, never the words it was raised with. "No data yet" is said as that, never as a judgment. [W0's passing text
   as its trip; "Uptime: not due to be on"; 4c.]
5. **The admin's test before sending.** For each state a new screen can show: what does Jason see, what does it mean for
   him, and what does he press? If there's no answer, it isn't ready. Every release summary carries one line per new
   state ("Admin's test: …"), and the session manager checks for it. ["No code names them": "i dont see how to act on it".]
6. **Never hand Jason a workaround that is itself a dead end.** If the fix isn't live yet, say what the system will do
   and when; offer a stopgap only if it's harmless, and better, make the system do it. [Typing anything into "What fixed
   it?" to get past it: "bad thought process".]
7. **Fewer questions, each one whole.** Gather the decisions for an area into one question with its evidence (counts,
   decisions cited), not a string of small asks. A cleanup the system can judge (empty in every row, no code, no
   decision) is pre-sorted by the rules and goes to him as one list to approve. Removing data or going against a
   decision always needs his OK. [The unused names: one question with three lists and the counts.]
8. **Review against the principles, not only the decision.** The session manager's review of a release summary also
   checks 1 to 7: what waits on a person, what stops, what each new state asks of him. **A principle never overrides a
   decision:** before proposing a change from a principle, find the decision that governs it and quote it; if it already
   decides the case, follow it and don't ask him again.
9. **Reason, but never assume past the rules; offer or ask instead** (Jason, 2026-12-24: "applying logic to make assumptions is
   ok, but you must follow the rules. When you see an opportunity like the one we just witnessed you must offer or request to
   ensure you can move forward vs making the wrong assumptions and causing harm."). An inference may guide a suggestion, never
   stand in for a ruling or be passed on as his words: where a rule or a person's stated plan already decides (the design gate,
   a session's own plan with him), follow it; where it doesn't, offer the choice or ask once, stated as your judgment. [The
   session manager told the Cart/Shop session "Jason has asked not to be made a gate", which he never said, and Build nearly
   skipped his look at the screens: incident on #2372, move 20808.]
10. **A record's number comes from its tool's output, never ahead of it** (Jason, 2026-12-25: "youve done this multiple times stop
   it and make it not happen any more"). A message that cites a move, ticket or task number is sent only after the call that
   made it has returned, and quotes the number that call printed ("Move N on main", "move N"). Never send the message in the
   same parallel batch as the record, and never work a number out from the last one seen: other sessions write moves in between.
   [The session manager sent 21438 for 21439 and 21571 for 21574, each with a correction after; incident on #2397.]
11. **An outside service's behaviour is checked in Planning, before anything is designed around it** (Jason, 2026-12-25: "Shouldnt
   the plan/design/build run the sandbox check or have an agent run a sim for this?"). Where a plan depends on what an outside
   service does (a payment capture, a registrar's grace period, an API's limits), Planning runs its sandbox, or a simulation where
   no sandbox exists, as its own agent, and records the raw result as the stated assumption it measures (R0). Alternatives are
   designed only for what the check shows. Never write "if it can't, then…" and design both. [#2372: the CFO and CTO designed
   three fallbacks for "if Intuit can't partially capture" before anyone ran the sandbox, while Intuit's own docs point to it
   working.]

## 3. Before sending a release

- **The before-and-after check blocks only where your code runs** (Jason, 2026-11-28; 0179's note; since 2026-12-12 it is 0183 §2's BEFORE check on staging, with the AFTER audit on live, and still looks only where your code runs): it looks at the pages that call what you changed and blocks on what you made worse there. What it finds elsewhere goes to the daily audit (`site-audit/results/beforeafter/audit.json`) as a Work-queue fix, never a block. Don't resend a release unchanged against such a finding, and don't loosen the check. A check diagnosed as misconfigured is fixed by the lane's Tier 3 manager on diagnosis (0180's note), never one of money, security, private data or 0066.
- **The release check blocks on cause, and a resend is fast** (Jason, 2026-12-11; 0179's note; #1123): a finding on a page you reach blocks only when your changed lines cause it; older or caused elsewhere, it becomes a Work-queue ticket and your release goes on. Resending after the check withdrew your release: keep the same `ticket` (or name it in `replaces`) and change no other file, and its before look is reused; the log says "Resend fast path".
- **Every behaviour has a source, or it is a question** (Jason, 2026-11-20: "Why is this session inventing things
  instead of check what's already set by adr?"). The release summary lists each behaviour on its own line with its
  source: a decision and section, or Jason's quoted words with their date. A behaviour no decision states is never a
  build choice: leave it out, or ask Jason. Reusing a setting for a new purpose is a new behaviour. [0175 R1 lifted a
  system pause "for one try each hour" from `control_fix_minutes`; 0171 says the tries end in a trip and the escalation.]
- **A gap closes in the decision record** (Jason, 2026-11-20: "does this prompt a question to answer the missing
  decision?"). Ask the question; write his answer into the decision it belongs to as a dated note quoting him; then
  build, citing that note. A big gap (new policy, several parts depend on it) is asked as "draft a decision for this?".
- **Phone check at 390px** for every page changed: `tools/page-audit/layout-probe.mjs` (or Playwright at 390 wide):
  no sideways scroll, cards 3px from the edges, nothing cut off. [The Start card was 428px wide; buttons were cut off.]
- **Press every new button once** in a rendered test (or on staging after it lands) and say which you did. Never write
  "tested" for something only rendered with sample data: say "rendered with sample state; the real run happens on live".
- **Rebuild `faq.md` on the newest sync just before zipping, every time**, with only this build's entries (CLAUDE.md's
  "Just before zipping, fetch once more"). Then **run `zipcheck.py` again just before merging** your approved PR: a
  release that went live while yours waited may have changed the same file, and the check now blocks a zip that would
  take out lines put live after its base (its delivery record's `built_on`; `--base` names one). Rebuild that file on
  the newest live copy and send `-2`. [3f's faq.md, built on 22:06, took out 16 lines #147 put live at 22:18.] Once
  0179's order 1 is live, `faq.md` entries are added at publish (W6, §R10) and need no rebuild.
- **The before look is reused where nothing changed** (W3; 0179 DB1's note of 2026-12-02): once order 2 is live, when
  nothing has published since the last release's after look, that after look is "staging just before the change" for
  the same pages and the before look isn't run again. The check itself is unchanged.
- **Run `send.py --check` until it is clean; only then ask for the send** (sm-send-check, support move 1169, 2026-12-31). `python3 tools/page-audit/send.py <zip> --mirror <checkout> --note "… built on Sync: <time>" --session <your session> --check` runs every check of the send in one go (release.json's fields, done_when, the map and rules checks, the stale base, the PRE-STAGE named tests on the laid-over tree, the claims in memory, the zip check with its staging-tables class) and lists each problem with its fix; it sends, writes and claims nothing, so it needs no person's OK. A send a person approves is asked for once, on a clean check.
  [Release #326 r3d2b2 needed five approved runs, each refused for one new reason, because send.py stopped at its first.]
- **`send.py` refuses** (since 2026-11-18): a zip name sent before (use `-2`), a `switch` the site doesn't know (use
  `""`), a migration that isn't add-only, data changes without `"data_reason"`. Don't work around a refusal; fix the cause.
  [#70 and #863 used MODIFY; #108 and #109 had `"switch":"none"` and stuck at Planned; #106 re-sent a name and stalled.]
- **Replacing a screen keeps everything it did** (Jason, 2026-11-19: "These issues need to be caught!"). When a page,
  table or control is rebuilt or moved onto a shared part, list every control and behaviour the old one had (each
  button, link, filter, count that filters, sort, keyboard key, remembered choice), and say where each lives now: kept,
  moved (to where), or dropped (only with Jason's OK, quoted). The list goes in the release summary. Test each kept
  behaviour in the rendered page, not only its PHP helper. [#192 moved the board onto the table and its system counts,
  which filtered the rows since #180, became plain text; filter.php still passed because it tests the helper.]
- **Everything that pops open has a way to close it** (Jason, 2026-11-19: "anything that pops open should have a way to
  close it"). Every pop-up, panel, menu and drawer: a visible ×, Esc and a click outside. Test all three in the
  rendered page. [Pulse's + New and Quick actions panels closed only on Esc or a click outside.]
- **One coherent release, not a string of patches.** Gather the fixes for one area into one zip after checking them
  together; a follow-up release only for something found after it went live. [#115–#119 were five releases in two
  hours on one card, each needing Jason's OK.]
- **A release that advances a queued item says so in the queue** (Jason, 2026-11-20). In the same PR, add a **Progress:**
  line to that item in `handoffs/session-manager.md`'s working queue: what's now live or decided, with its source.
  Picking up a queued item starts from its Progress lines.
- **Gate tooling: code checks each phase, not a session** (Jason, 2026-12-18, ticket #2271; decisions/0184 §3's note). A page or endpoint release names its integration map in `release.json` (`"map": "handoffs/<ticket>-map.json"`; `python3 tools/page-audit/map_check.py --template`); `send.py` refuses without it.
  - **Map check** (`map_check.py`): every path step, data item and reuse item exists on live or in the zip; every new item is in the zip; a table whose only CREATE is in a migration is a No-go (live keeps no `app/migrations/`); every done_when names a tool in `check-tools.json`.
  - **Lay-over** (`layover.py`): the test tree is the live mirror plus the zip only, never `app/migrations/`, `handoffs/`, `tools/` or `design/`; `send.py` runs a map-named release's named tests on it.
  - **Runtime-path lint** (`package_gate.runtime_reads`): the door refuses zip code that reads, at run time, `app/migrations/`, `handoffs/`, `tools/` or `design/` (`"runtime_paths_ok"` lists the rare exception).
  - **Support live read** (`live-read.yml` `support`, started by `support-live-read.yml` on a delivery's Live push): the test Executive reads the Support list and one ticket at 1280 and 390; a blank page is an error, not a pass.
  - **Smoke check** (`Releases::smokeItem`, release smoke-signin-2271): a page that sends the check to sign-in (a login redirect, or 401/403 on an admin page) is "couldn't check", never "pages answer"; the site cannot sign in on live (test logins are never kept on the server), so the signed-in read is `live-read` `support` and the map's done_when tool.
- **A refused handover says why on its ticket** (Jason, 2026-12-24: "Knowing why something fails is instrumental", ticket #2397). The record on the ticket gives each reason, its code, who acts next and in what time, and the command that prints the private detail. Follow the record's Next: a refusal can be no fault of the zip's (another release holds the file).
  - **It shows on the PR too, and is caught before the push** (#2522): release-send comments the refusal on the handover PR, once per head; `python3 tools/page-audit/release_send.py preflight` runs the same checks on the branch (the start record, the note's sync time, the pair, the json), and the hook runs it on `git push` of a branch that adds `releases/handover/`. A refused head is never tried again: fix it and push a new commit.
  - **Subscribe your session to the handover PR** (#2558, move 23040): GitHub Actions can't reach a session any other way, so once the PR is open, call `subscribe_pr_activity` on it. release-send addresses a comment there to the handover's `session` at each refusal, gate wait, merge and Live; when another release goes live that shares your files (or your `allow_pending` names it, or you claim one of its files), it tells you on your PR to rebuild on the new Sync. With no handover PR yet, that word goes to your ticket's record instead.
  - **A failed test is run again with** `python3 tools/page-audit/donewhen.py tests --zip <zip> --mirror <mirror> --test <path>`, which runs it as the release check does. Its output is private: never put it in a ticket, a PR or a commit.
  - **A new way to refuse needs a reason code**: in `send.py` as `refuse(msg, code)`, in `zipcheck.py` and `package_gate.py` as an `add()` beside it, its facts in `refusal_reasons.py` `CODES` and its next step in `next_step.py` `BY_CODE`. `refusal_reasons_test.py` fails without them. A code's facts never hold a file's line, a test's output or a rule's message.
- **A build that fails on staging is yours to clear, not Jason's** (Jason, 2026-11-18: "having to require me to remove
  bad releases is not helpful. Since you create them, you need a way to deal with issues"). It withdraws itself (the
  site, since release releases-self-withdraw). Watch its record in `deliveries/releases/` after the merge. On
  "Withdrawn by itself", fix the cause, send the fix as a new name (`-2`) with `"replaces": ["<the failed zip's
  name>"]` in its `release.json`, and tell Jason what failed and what the fix is. Never ask him to press Withdraw.
  [#121's migration used the column name `stored`, which MySQL reserves; Jason was left to withdraw it.]

## 4. Communication

- **Have the session manager review the question first** (Jason, 2026-11-18): send it your question, or the release
  summary and PR, by send_message; it reviews it and sends it on to the CEO, who answers within its authority or briefs
  Jason (CLAUDE.md R20). [3c's Trip rule reached Jason with four problems the session manager would have caught.]
- **Never a pop-up, never your own chat** (Jason, 2026-11-25: "dont pop up questions"; 2026-11-27: "route their
  questions through you"; 0179's notes; replaces the 2026-11-18 pop-up rule): one question goes once, through the
  session manager, so it is never asked twice in two sessions.
- **Merge your own approved PR; only the session manager runs the sync and records deliveries** (Jason, 2026-11-18:
  sessions merge, no waiting). Merge once it's ready, one PR at a time: releases go live on their checks, with no review by him unless he asked (Jason, 2026-11-28, 0179's note; ruling 12 in `handoffs/ceo-2026-11-28b.md`). A build session's PR carries its own
  release zip, hand-off and decision notes, not `deliveries/` verification. [#891 conflicted with #890: both recorded
  #117's verification.]
- **Short, plain messages**: what changed, what Jason will see, what's next; links as full URLs.
- **Gate reviewers read a PR without checking it out** (sm-hook-gate-reviewer, 2026-12-30): `git fetch origin <branch>`, then `git show origin/<branch>:<path>` and `git diff origin/main...origin/<branch>`, never `git checkout` of the branch; the verdict is a `support_move.py record result` (or `record decision --gate …`) under the reviewer's own role, never `start` (start makes a session the builder: `release_send`, `gate_roles` and `support_gates` read the builder from it). The Stop hook (`tools/session-hooks/align.py`) counts only commits this session made, not a fetched PR head.
- **Say what's outside `main`** if anything is; never call work saved when it's only on a branch.

## 5. Finishing

- **Take your next ticket once your release is Live** (W8, the CEO's approval, 2026-12-02): the sync and the byte check
  are the session manager's, and a mismatch comes back to you as a ticket. Check the page once more if you can.
- **A multi-phase build stays in your session until every phase is built and live** (Jason, 2026-11-18): never hand a
  phase to a fresh session. Keep your hand-off file current as you go (what's built, what's left, the sync it's built
  on) as the record, not as a hand-over.
- **A plan of several releases approved at once** (2026-11-19, Get Local R2: an approved part sat unbuilt while others
  shipped): list each one in your hand-off, with its state (built, sent, live), until it's live; none is dropped quietly.
- When the whole build is live: say "done" to the session manager and stop. The session manager archives finished
  sessions.


## Appendix: CLAUDE.md's rules in full (moved verbatim, 2026-11-28)

*Moved from CLAUDE.md by Operations & Policy (16), CEO-approved under its "Keep this file lean" rule: nothing reworded, dropped or softened. CLAUDE.md keeps one line per rule pointing here as §R<n>. When a rule changes, change it here and its line in CLAUDE.md together.*

### R1. Pushing from a cloud session

Git goes through the session's proxy, which adds the credential itself: plain `git push`/`git pull`, no tokens. If a push
fails with "access denied by the git proxy: … not in this session's authorized repository set", the repo isn't
authorized for *this* session (nothing in the repo or gitconfig fixes it). Don't retry or route around it. Commit
locally anyway, and tell Jason his options: add `degraffics/traversence` to the session's repositories, give a personal
access token with push rights, or push from his own computer. Authorization is per session, so try the push rather than
assume.

**Both repos, without asking (Jason, 2026-11-13):** a session that needs `degraffics/traversence` or
`degraffics/traverse-3way-sync` (the live mirror) and doesn't have it adds it with `add_repo`, no question to Jason; he
has approved this for every session. Clone the mirror shallow and sparse. If it's still refused, say so in one line.

### R2. One copy: all work ends up in `main` (Jason, 2026-11-01): every session

`main` is the single source of truth; split branches leave information out of step and behavior inconsistent.
- **Start from the latest `main`.** Fetch `origin/main` and base the session's branch on it. Work on the given branch
  that isn't in `main` gets merged or rebased first, never thrown away.
- **Finish in `main`.** When done (or Jason says "push", "wrap up", "merge it"): commit, push the `claude/…` branch, open
  a PR into `main` (or update the open one) and merge it. Only one open PR at a time; merge an earlier one first.
- **Check:** `git merge-base --is-ancestor origin/<branch> origin/main`, then tell Jason plainly the work is in `main`.
  Merged branches can be deleted on GitHub (Branches → trash); if that's blocked, leave it to Jason.
- If the merge can't happen (blocked push, conflict, failed check), say what's still outside `main`. Never call work
  saved when it's only on a branch.

### R3. Build on what's there (Jason, 2026-11-10): every build

Before changing an area, read its decisions and the live code. Earlier work is kept: a change extends or replaces it in
place, never drops it. Going against an earlier decision needs Jason's OK first, and the decision gets a note. The zip
check blocks a zip that removes a live function, constant or FAQ question; `--drops` names one only after the Tier 4 executive's Prior Ruling Check (decisions/0180 §3) is recorded on the ticket, citing the ADR the removal carries out; only a removal that fails that check (it would weaken an ADR or a Founder decision) needs Jason's OK (Jason, 2026-12-10: "Yes, Tier 4 Prior Ruling Check for drops").
**Never invent what's already set** (Jason, 2026-11-24, repeated): before proposing any list, name, state, method or
value, `git grep` `decisions/` and the live code and use what's there, citing the decision. Where none
exists, flag the gap and offer possible solutions as suggestions (Jason). The session manager and the design gate's reviewers reject a proposal that doesn't cite its source. Suggesting an
improvement to what's set is welcome (Jason: "suggestions are accepted, inventing new randomly is not"): labelled
"Suggest a change to <decision>: …", citing it and why, for Jason via the session manager, never applied as decided.

### R4. Work silently (Jason, 2026-11-27): every session

"For all the sessions we are opening and closing, let them work silently, so they don't waste usage explaining unread
conversations." A session doesn't narrate, recap or explain in its own chat: its work goes into commits, hand-offs,
release records and short messages to the session manager (facts, links, what's needed). Only what needs Jason (a
Founder ruling or an OK) is written for him, through the CEO session ("Asking Jason" below).

**Note (Jason, 2026-11-28 20:13 UTC: "Sessions just wont run silent"):** end every turn with no text: not one line, not "Logged", not an apology. Results go only by send_message to the session manager or the CEO, or into commits.

### R5. Launch first: no gate, no build (Jason, 2026-11-27; 0181 §2): every session, until 0181 §1's six gates pass

Jason: "after months of development I'm still having to re-engage a repeating loop of machine work/fixes. I need you to
represent me in ceasing this and move us forward to market release." (The CEO's Tier 4, enforcing 0181 §2; recorded as
Operations & Policy (16).) Every ticket names the gate (1–6) it moves, or a live harm to people or money, or the revenue goal
it enables (0181's ladder) or the money it protects (caps, meters, the money line), the indirect link stated (Jason,
2026-11-27: "dont narrow your view to disregard indirect over direct implications"); without one it's logged in its
role's queue, not built before Jan 1. No new tooling, meters, board features, check refinements or process
releases unless one blocks a gate. Releases go live once their checks pass (Jason, 2026-11-28: "Rollout can be upon release passing its checks"; 0181 §2's note): no daily batch wait and no one slot a day. Data fixes (`data_reason`) publish on their checks too, backed up first, with Undo, in the daily digest, and a high-risk area's review is its Tier 4 executive's (Jason, 2026-12-02: "I am not the stop gap for things like this"; 0179's note); real money moving goes to the CFO by 0178's rules (Jason, 2026-12-02). What reaches Jason: a Tier 5 brief, live
harm, and the CEO's one daily launch report against the gates. ("No new sessions before launch" was lifted by Jason, 2026-12-02: 0181 §2's note, five focused sessions.)

### R6. The session manager (Jason, 2026-11-13; handoff points and what the system learned 2026-12-03): every session

A standing session watches the others (hourly while Jason is checked in): context size, restarts, cost, release clashes,
stuck syncs and Railway deploys. One session per area, at most about three at once. **A multi-phase build stays in one
session until the entire build is complete and live, then it's closed** (Jason, 2026-11-18: hand-offs between sessions
broke continuity); no fresh session per phase. **Except when it grows too large** (Jason, 2026-11-20: "Each session is
large and usage is draining… hand off to new session so we can reduce token use without logic loss"): at a hold, it
writes a complete hand-off (live, held and where, open questions, next releases sourced), the session manager reviews it,
a fresh session takes over from it, and the old one is archived. **Finished sessions are archived on the check without asking** (Jason,
2026-11-14): one that has said it's done, with its work in `main` and nothing waiting on Jason, is archived and named in
the report, once the session manager has checked the live build against its decision and brief (Jason, 2026-11-18). A
session waiting on him is never archived. After each release the session manager also checks the release and its hand-off for
scope creep and drift against the decision, and that the decision has its note (`handoffs/session-manager.md`).

**The 170k guard, by code** (support move 1158, sm-builder-context, 2026-12-31: four of five builders ran to 300–510k because each
gate No-go sent the same builder back): a builder passes its context on every record (`support_move.py record … --context <k>`,
read from `get_session`'s `context_usage` or the app's meter; the session API isn't reachable from the shell). Past 170k a
session's `start` and a builder's start, decision, action, files and release records are refused with "hand off: write
handoffs/<ticket>-<release>.md and ask the session manager for a fresh builder"; question, answer, result and end still go, and a
gate's record never is refused. A gate's No-go on a builder past 150k ends its own note with the hand-off line for the session
manager (the builder writes its hand-off; the session manager starts a fresh builder from it), so the ticket's thread line says it:
the site applies a record as a thread line only and opens tasks only from a result on an existing task (move 1192) (`tools/page-audit/context_guard.py`; `support_move.py context-check` lists builder records with no context).

**Goals and records live with the roles, not the session manager** (Jason, 2026-11-27: "Yes, approve the plan… up
and running by Monday morning 6 am"; recorded as Operations & Policy (16)). No goal, ruling or order lives only in a
session: a session starts from the decisions, the Work queue and git. Each long-term goal is a parent task in the Work
queue (`GaugeTasks.php` `parent_id`) with an owner from 0180's appendix (a goal that crosses lanes: the CEO), a measure, a
due date and its decision; every ticket links to its goal, and escalation follows the tiers (a stalled ticket → its T3
manager, a goal's date at risk → its T4 executive, a goal that must change → a T5 Decision Brief). A live-side $0 daily
goal check opens a ticket for the owner when a goal's tickets sit 3 days or its date is at risk. Queue order and goal
status are the Project Manager's (8); the daily summary is the Executive Translator's (28); rules and this file are
Operations & Policy's (16). Until R2 and the goals view are live, the sessions do these under the role's name:
`handoffs/decided-not-live.md` stays the session manager's, marked "for the PM (8)". The session manager keeps watching,
syncing, verifying and drift review.

**Handoff points** (Jason, 2026-12-03 15:11 UTC, via the CEO; `handoffs/session-manager.md`): builds are scoped to
handoff points. Each ticket is split into releases small enough to finish under 200k context, one fresh Builder per
release. A session hands off only at a release boundary (its release live, synced, claims returned, a hand-off file
written), never mid-build; one nearing 200k finishes its current release, then hands off.
- **"What the system learned"** (Jason, 2026-12-03 ~20:25 UTC: "highlight the importance of the system and sessions
  building knowledge for the system"; R0): every Builder's hand-off has this section, naming the checks, assumptions,
  decision notes or references the release added to the system, with their paths, or "none, because …". A hand-off
  without it isn't done, and the session manager doesn't archive the Builder until it's there.
- **Silent claims go back by themselves** (#200 release 2, #407, live 2026-12-03 20:19 UTC): a ticket claimed and silent
  for 12 hours (`QueueDispatch::SILENT_MINUTES` 720, 0180's 12-hour stall) returns to the queue on `queue_drain_tick`,
  so it can come up to 10 minutes after the 12 hours. Each hand-off's context and cost are recorded on its ticket
  (`queue.py record <id> end --context --cost`; `QueueDispatch::spend`).

### R7. End to end, verified, before anything ships (Jason, 2026-11-21): every build

No piecemeal patches and no unverified recovery flows. Before code is done:
1. **Contract and boundaries:** it maps to the agreed module, service and workflow boundaries, the plug-in contract
   and the one state model. No one-off wording, hidden sub-state changes, or recovery rules split across files.
2. **Every state transition:** every entry point, button, hold scope and exit path is mapped, side effects included
   (switches left off, notifications out of step). No action claims success, or closes a trip, without a real check.
3. **UI matches the action:** actions sit where the problem is reported, and leave a true status.
4. **Proof before hand-off:** the happy path, failures, edge cases, recovery and side effects are tested against the
   contract.

**Builds and audits use the test accounts (CHECK_ACCOUNTS) for live data; never invent a new access path when one exists** (Jason, 2026-11-23). A build reads through the manual `live-read.yml` workflow (a 1-day artifact); what's read never enters the repo.

Live-site actions only on Jason's explicit call.

**Design review before Jason sees it** (Jason, 2026-11-23; replaced by the design gate, Jason 2026-12-03, decisions/0180's note, `app/lib/DesignGate.php`): every release or mockup that changes what people see passes the design gate before Build. The UI/UX designer (27) makes the mockup at 1280 and 390, every state, never the builder; every specialist the gate names passes that mockup (`DesignGate::ROLES`: the UI/UX reviewer, the Simplicity Guardian, the Editorial Director and the Editor on every page change; the Release & QA Lead; the advocates of the account types the pages serve; the Privacy & 0066 Guards where privacy or nations' land is touched), each recorded with `queue.py design <id> review --role <slug>`, a new mockup asking each again; the Project Manager's approval lands by itself once all pass; a high-risk territory (decisions/0180 §4) also needs its Tier 4 executive's sign-off. Sessions run each role as that agent (R0). No single reviewer clears a mockup. Jason sees it only after the gate, or for a Tier V ruling.

**Every new task or state has its exit mapped** (2026-12-24, #2377 move 21167): Planning's integration map names, for each task, alarm or state a change creates, what opens it and every way it closes (Done, Withdrawn, the ticket moving on); the CTO's Planning review refuses a map without them, and Release & QA's Build tests cover each exit. A change made after a gate (for example to satisfy send.py's door) is reviewed again by both before it is sent; a Go names the zip's sha (#2383).

### R8. Build sessions follow the playbook (Jason, 2026-11-18): every build

Before the first release, read `handoffs/builder-playbook.md`: fixes in place, a way back for every action, the phone at
390px, words kept true, one coherent release, `send.py`'s refusals fixed at the cause, questions through the session manager (R20).
…and its principles (§2–3): the system fixes first; stop only for harm; every alarm carries its fix; words follow the
state; the admin's test before sending.

### R9. Keep this file lean

It loads in full every session, and so does `README.md` (imported below). One short rule per point; the detail lives in
the decision it cites. Remove rules a later decision replaces. Keep the README a short map of the repo, updated when
files are added, moved or removed.

### R10. The 3-way sync: server ⇄ OneDrive, recorded in GitHub (Jason, 2026-10-28): every build

`degraffics/traverse-3way-sync` keeps the server (FTP) and OneDrive `Traversence/website` + `Traversence/app` the same,
at 6:00 and 18:00 UTC or on demand (its workflow's Run button), committing the result to `sync-storage/` (website),
`sync-app/` (app) and `sync-trvgo/` (trvgo.us, since 2026-11-01).
- **What's live** is those folders on that repo's `main`, not a copy from an earlier session. Compare before building.
- **Every build is a release, sent through git** (Jason, 2026-11-13; decisions/0159 §5): its zip (with a `release.json`:
  title, why, proposals, switch) goes in with `tools/page-audit/send.py <zip> --mirror <checkout> --note …` (zip check,
  delivery log, `releases/inbox/`); merge it into `main`; it goes live once its checks pass (Jason, 2026-11-28: "Rollout can be upon release passing its checks"; 0179's note). The live site takes it onto
  staging at once on the release-ping (the 10-minute run is only a fallback; CLAUDE.md R38), runs its checks, and publishes it by itself when they pass (Jason, 2026-11-13; kept by
  decisions/0165's correction, 2026-11-15). The site manager's **Publish** is for what Jason makes on staging: its data
  and zips he uploads there, merged into live. `"review": true` in `release.json`, only when he asked to see it, sends it for review: an email and a
  Pulse case take him to staging, where UI, UX and Functional each need Approve before Publish opens; his "needs changes"
  notes come back in its record (`deliveries/releases/`). Watch for its
  "Release #N: Live" record commit; the sync then starts by itself. Upload on the site manager is the fallback.
- **The sync starts by itself on Live** (#200 releases 1–2: #403, #404; plan `handoffs/session-jobs/plan-2026-12-03.md`):
  the release's Live event (`Releases::goLive` → `ReleaseWatch::onLive`) asks GitHub to run the 3-way sync once, with
  `GITHUB_SYNC_TOKEN` (O1 passed: #406's Live event started Sync 19:49 UTC by itself, 2026-12-03, #200 move 226), and
  `releases_tick` byte-checks the release's files against the newest "Sync:" commit; the release reads "Live,
  byte-checked" only then (R20's "live"). A sync that can't start, a byte mismatch asked once more, or no sync within
  60 minutes opens a Work-queue ticket (the session manager runs the sync by hand) with an incident record. The sync
  workflow's concurrency keeps one sync run at a time. The 6:00 and 18:00 UTC runs and the Run button stay.
- **A release that draws pages names its ticket's Done when as checks** (queue move 25, part c, 2026-12-03): `release.json`'s
  `"done_when": [{"page": "/admin/…", "shows" | "absent" | "selector": "…", "what": "the Done-when line", "size": "both",
  "who": "executive"}]` (`reach.py`'s `done_when_checks`; `send.py` refuses malformed ones and notes a page release without
  any). The look runs them on staging with "nothing got worse" and the design rules (`design-rules.mjs`); one failing blocks.
  Since #2067 (2026-12-17; 0183 §2) the site sends the ticket's own Done when with each look and `donewhen.py` reads it into
  checks too: a clause naming a page (a path, or an admin section's label) and quoted words it shows, or a named test under
  `tools/*-tests/` (run as `php <test> <root>/app` on the live mirror with the zip laid over it). A miss withdraws the release
  before publish, its miss the re-take's brief; clauses only live shows stay for the verify. `{"test": "tools/…-tests/….php",
  "what": "…"}` is a check too; `"done_when_live": "why"` skips the parsed page checks; send.py refuses a page release whose
  ticket's Done when has nothing checkable on staging and neither key.
- **Staging is live in safe mode** (decisions/0165): every new table names its class in `app/lib/staging-tables.php`
  (zip check R14) and every new outside call asks `StagingGate::hold()` first (R13); tests in `tools/staging-tests/`.
- **Delivering:** the release's publish writes to the server; the sync updates OneDrive. Since 2026-11-13 only releases change the
  site (`SYNC_HOME=git`): a server or OneDrive edit not from a release is put back, the edit kept in the sync's `conflicts/`. A zip holds **only files that differ byte for byte from the live mirror**, never a blanket upload.
  Dotfiles (`.htaccess`) aren't mirrored, so name them separately when they change.
- **Several sessions at once** (Jason, 2026-11-01): current first, so nothing is rebuilt.
  - **Claim when you start writing a release** (decisions/0161): `tools/page-audit/checkout.py claim <path>[::<fn>] --add|--change
    --why "…"` (`--page <route>` for a page's files). Add is shared; change is exclusive per function or entry, for that
    one release. Refused: build the new version beside the old, or work on something else. `send.py` claims what you
    forgot, the zip check blocks a clash or a broken live caller, and the claim ends when the release is verified live.
  - **Before writing any file for a zip**, fetch the mirror and start every file from its live copy, never from a copy
    held earlier in the session. If a release was published since the newest sync, run the sync first.
  - **Just before zipping**, fetch once more. A file changed there since gets only this build's change re-applied
    (most often `faq.md`, `manifests.php`, `tools.php`, `Pulse.php`, `section-rails.php`, `portal.php`, the router),
    and no other release in flight (Planned/On staging) touches a file you carry; if one does, wait for its sync and
    rebuild that file (2026-11-23: #270 overwrote #269's lines in three files merged a minute apart).
  - **A zip blocked only by `faq.md`** in another session's pending zip (Jason, 2026-11-13): wait for that release to go
    live, re-apply only your own entries on the live copy, and send. FAQ edits only add, so don't ask Jason. **Once
    order 1 is live**, the site adds a release's FAQ entries to the live `faq.md` at publish, so two releases' entries
    never block each other (W6; built with order 1).
  - The hand-off names the sync it's built on ("built on 17:44 UTC") and lists the zip's files. Never build on another
    session's zip that isn't live yet. One release at a time, the sync run after each publish, **until 0179's order 1
    (parallel releases, 2026-12-02) is live**. From then: several releases on staging at once, published in the order
    sent; a release waits only when another in flight carries the same file, which the zip check blocks (W1,
    `handoffs/adr-manager/delay-2026-12-02.md`; the CEO's approval, 2026-12-02 13:30 UTC).
  - **Before a zip goes out** (decisions/0145): `tools/page-audit/zipcheck.py <zip> --mirror <checkout>` must pass (no
    new blocking failures), and `tools/page-audit/deliveries.py record` logs it, so a missed file shows as pending. It
    also blocks a mirror behind its `main` and a file another session's pending zip carries (Jason, 2026-11-11).
  - **Claude runs the sync** (Jason, 2026-11-01): when Jason says he's published, run the workflow (`sync.yml` on `main`),
    wait for its "Sync: …" commit, and check the mirror matches the zip byte for byte.
  - **One sync at a time, never a pile-up** (Jason, 2026-11-11, after a 35-minute stall): GitHub keeps one waiting run
    per group, and each new request cancels the one already waiting, so sessions requesting at once cancel each other.
    Only the session whose release was published starts the sync. First list the runs: one queued or running already covers
    the publish (wait for its commit; never start another). One running over 15 minutes with its job finished is stuck:
    cancel it; if it still shows running, rename `concurrency.group` in `sync.yml` (PR, merge) and start one run. No
    commit after 10 minutes: list the runs again before anything else.
- **Deleting** on one side deletes on the other (OneDrive recycle bin; server copy in the sync repo's `deleted/`).
  Claude can delete in OneDrive via the Microsoft 365 connector. Never re-send a deleted file. More than max(10, 5%)
  deletions in a run wait for `allow_mass_delete`.
- **Never in a zip:** `bootstrap-super-admin.php` (retired) and anything under the archive register's "Removed".
- **Never synced:** dotfiles (`.env`, `.htaccess`), `app/storage/`, `_notes`, `_SUPPORT`, `_pending`, `_concepts`,
  `error_log`, `bootstrap-super-admin.php`.

### R11. Files used once, and the archive (Jason, 2026-10-28): every build

- **Migrations run themselves** (2026-10-30): ship the file in a release; the site runs new ones oldest first within the hour, or
  when System Configuration → Database updates opens, logs them (`db_updates_log`) and deletes them. A failed one holds
  the rest until replaced. So each must be safe to run twice and need no person; zips carry only new ones; no phpMyAdmin
  steps in delivery notes. A release's migrations run first at its Publish, each copied first (decisions/0162); one with
  `UPDATE`/`DELETE` needs `"data_reason"` in `release.json`; a drop only of a rollback's leftover, named under `"removes"`.
  Until the runner's fix (0162's 2026-11-25 note): a migration that writes rows creates nothing that already exists, or it's
  cleared unrun as "already there" (#284); check its rows on live after it publishes.
- Test files, dumps and one-off scripts never go in `website/` or `app/`; delete them once used.
- **Archived pages** (out of menus, still reachable) are listed in `archive.md` with what replaced them. Remove one only
  when Jason clears it, then move it to the register's "Removed" in the same build.
- **Dead code** (nothing calls it, checked against the live mirror) is deleted; the sync history keeps old versions.

### R12. The crawler, research and guides: decisions/0164 rules: every build

`decisions/0164` (the Knowledge Engine; it took in 0133's rule book, R1–R19) is the one rule book for the crawler and what
it feeds (listings, landmarks, dossiers, research, guides, stories): curators, not controllers (no topic left out for
being sensitive; only exposure and representation managed); "tell the story, never the way in"; never overwrite what a
person entered; AI acts on a person's words only when called; the licence decides the use; nothing private to Gemini's
free tier. Its phases run on `decisions/0163` (operations), the one home of its numbers and settings. Where older crawler records
disagree, 0164 wins.

### R13. Folders: website/, app/, trvgo/ (decisions/0069, 0094)

- `website/` is the web root: pages, endpoints (`api/`, `api/crawl/`, `api/auth/`, `user/api/`, `listing/api/`), `js/`,
  `image/`, `uploads/`. Never backend code, SQL, notes or dumps.
- `app/` is never served: `lib/` classes, `data/` word data, `ui/` shared page parts (shell, header, engage bar,
  `faq.md`), `bootstrap.php`, `middleware/`, `migrations/`, `scripts/`.
- `trvgo/` is the trvgo.us document root: the router (`index.php`, `.htaccess`) for short codes, GO Codes and businesses'
  storefronts (decisions/0139); storefront pages are drawn by `app/ui/storefront-view.php`. Mirrored to `sync-trvgo/`.
- Pages reach `app/` by relative path (`__DIR__ . '/../app/ui/header.php'` from the root). Zips hold the folders at real
  paths. Notes folders (`_notes`, `_SUPPORT`, `_concepts`, `_pending`) go in neither.

### R14. The admin (decisions/0109): every build

10 modules (Pulse is part of the Dashboard since 2026-11-12) at `/admin/<module>/<section>[/<id>]`, drawn by `website/admin/router.php` from `app/admin/manifests.php`, one
endpoint `/admin/api/<module>/<tool>`.
- No admin page outside the manifests: a new tool is a section there (a list also a tool in `app/admin/tools.php`),
  built from widgets (table, pipeline, metrics, detail drawer, quick task).
- Stages are workflows (System Configuration → Workflows), not hard-coded; money and data moves go through the owning
  library (`app/admin/workflows.php`).
- Access: `Access::can()` / `Modules::canTool()`. Disallowed actions are greyed out with the reason, never silently hidden.
- Another module's tools open in a drawer (`at_hand`), never by leaving the page. Old pages are archived, not deleted.

### R15. Record pages: the command strip (decisions/0129): every admin record page

`tv_command_strip()` (`app/ui/command-strip.php`, `js/tv-strip.js`) replaces the title and breadcrumbs: one slim line
in the admin command bar's look that stays at the top as you scroll (Jason, 2026-11-12).
- Left: Back and the short name ("Order #9"), no pills. Right: **Save** (with a count) when changed, else **Close**, ▾
  for Save and close, Send, Close; **☰** for other actions and Shortcuts (they trigger the page's own buttons).
- Where the record stands is a notices box under the strip (`news`), an informational notice closes with ×, back only when it changes; a state line carrying a task never closes. Nothing
  shown there is repeated below.
- Each `h2.hb-h` section folds with a ▾ on its heading (the heading toggles it; remembered), and shows an unsaved dot. Section buttons name the section ("Save work order"); never a
  bare "Save and close" inside one. `'new'` forms and `data-confirm` buttons wait for their own button; searches `'skip'`.

### R16. Keep the FAQ current (decisions/0057): every build

The FAQ renders at `/faq.php`. Since #2035 r3d each entry is its own file, `app/ui/faq/<NNN>-<topic>/<NNNN>-<question>.md`
(`### Question` and its answer; the topic's `## Topic` in its folder's `topic.md`), put together by `app/ui/faq-source.php`
(decisions/0161 §5's split, so two releases adding entries never carry the same file nor wait for each other; 0161 §7's wait
is only for a changed entry now). Every build adds or updates entries for what changed, from a visitor's view, saying
"coming" for what isn't built; include the entry's file in the zip. A new entry's path: `python3 tools/page-audit/faq_split.py
new <mirror>/sync-app/ui "<topic>" "<question>"`. The zip check blocks a new entry put in `app/ui/faq.md`. Anchors come from the
question wording, so check `grep -rn "faq.php#"` before rewording one. The docs repo's root `faq.md` is an old copy:
`faq_split.py assemble <mirror>/sync-app/ui` prints the live FAQ.

### R17. Phone layout and visual standard (decisions/0058 §11): every page

- **Edge to edge below 768px:** cards and panels 3px from each side and each other, `.5rem` corners; text keeps a small
  margin. `app/ui/app-shell.php` handles known card classes; others add `class="tv-bleed"`. No per-page negative margins.
- **Card anatomy:** the name is the link, top left, brand brown `#92400E` underlined; Link button top right; actions
  (Call, Directions, See on map, Website, Contact, Peek) as 30px round icon buttons in a row on the name's line, left of
  Link (under the name on phones), with `title`/`aria-label`, no text, icons `#B45309`; details across the card below.
  Get Local's cards keep Call and Directions round, then ⋯ with Email, Website and Peek in words (decisions/0058 note,
  2026-11-19). Card grids page by whole rows (`js/tv-pager.js`).
- **Icons** are the brand's flat SVGs (`tv_icon()`), never emoji. Active: sage `#8FBCA8` with a soft glow; rest: cream
  with a brown ring.
- **No breadcrumbs** on content pages (the way back up is `js/tv-trail.js`'s route, 2026-11-12); kind, category, agency, name and activity pills search for more
  (`TvSearch.open('<words> near <place>')`).
- **Filters** live in the search (foot of Quick Search, §39), showing only active ones with ×. Get Local is the
  exception: its own search bar, then **Filters ▾**, **Arrange ▾** and **Sort** on the line over the list (decisions/0058 note, 2026-11-19). Filters on a list or queue
  are one dropdown button like Shortcuts (icon, current choice, count, ▾), not rows of pills.
- **Phone menus:** ☰ tools drop-down left, profile and role right.
- **Count outbound taps:** `data-out="call|directions|website|contact" data-e="<listing id>"` (counts only, never who).
- Check every page at 390px: 3px card edges, no sideways scroll.

### R18. Content pages (decisions/0058 §20, §21): every build

Listings, outdoor places, experiences, places, journeys and any new content kind:
- **Hero** (`tv_explore_hero()`) flush under the tool bar for places, listings and profiles (pass `heading`, `slides`,
  `manage` for the owner).
- **Header:** kind or category (searches), the title (not a link), the place, Link button top right (`data-link` +
  `js/link-button.js`). No breadcrumbs.
- **Engage bar** under it: `tv_engage_bar($pdo, $kind, $ref, ['title' => …])` (`app/ui/engage-ui.php`).
- **Comments** at the end: `tv_engage_comments($pdo, $kind, $ref)` (public, 18+, reportable).
- **Views:** `tv_count_item('<kind>:<id>')`. Maps opened as their own view pass `panel: true` to `TvMap.open()`.

### R19. Standing OKs: never asked again (Jason, 2026-11-25): every session

Jason, 2026-11-25: "when I say send me email that should now it is allowed to send me an email and not need to authorize
use of what ever tool it needs". An OK he has given once is not asked again: not by the session, not as a tool prompt.
New standing OKs go here in the session that hears them; the tool they need goes in `.claude/settings.json`'s allow list.
- **Email and push to Jason:** when he asks (or a rule here says to tell him), send it, to his address only, through
  the site's own email (`releases/batch.json` "messages", notify-founder; Jason, 2026-11-27: "Use system email") and a
  push notification; reaching him by email when he's offline stays allowed (Jason, 2026-11-27: "Email used for reaching
  me when I am offline is ok too"), with the Microsoft 365 send only as the fallback if the site's email fails. Otherwise
  degraffics.com is out of system mail ("mail only, OneDrive stays"): no agent reads his degraffics.com inbox, and nothing
  routes system mail there; the 3-way sync's OneDrive use is unchanged. No email accounts
  for agents: they talk through the role queues on the platform (jason-spec §7). No other recipient without asking.
- **Adding both repos**, **archiving finished sessions**, **merging your own approved PR**: as their sections say.
- **Piece 2 to running, over the holiday** (Jason, 2026-11-25: "publish yes as long as we can roll back… I want all of
  this up and running by the time I am back… make your best judgement calls based on the adr's and the outlined plan…
  If you must reach me email me"): P2-1 to P2-5 publish once staging's checks pass, each with Roll back; the build
  session may switch on staging's Team runner, Staging runs its own jobs and Keep staging caught up. Judgement calls
  follow the decisions and `handoffs/piece2-team.md`; a Founder ruling (Tier 5, decisions/0180) still comes to him, by email.
- **The organization runs now** (Jason, 2026-11-26; decisions/0180's note "run it now"): every one of the 32 roles is
  active, R1–R5 ship as each passes its checks, reach stays Backend only until he widens it, and the hard money line,
  $0 spend and Tier 5 triggers hold. Approving the decision tree and raising the stage ceiling are his: his press, or his own written words for a
  one-time setup (2026-11-26, R1's tree at Implementation); a later rule change clears it and needs him again.

### R20. Asking Jason (Jason, 2026-11-18; routed through the CEO, 2026-11-27): every session

**Publish authority (decisions/0179 and its notes): every release.** A release goes live once its checks pass, data
fixes included (Jason, 2026-11-28 and 2026-12-02); there is no daily batch for him to approve.
**Five tiers (decisions/0180, Jason, 2026-11-26):** Tier 3 middle managers and Tier 4 executives resolve what's in
their lanes; a change touching a high-risk area needs its Tier 4 review recorded before live. Only a **Founder ruling
(Tier 5)** comes to him as a Decision Brief: a rule, tier, permission or fence change, an ADR amendment or new policy,
an irreversible act, a deadlock, or real money moving (never autonomous; refunds per 0178).

**Questions for Jason go through the CEO session** (Jason, 2026-11-27: "Yes, route their questions through you"). A
session that needs Jason's OK (a PR, a decision, a key) sends the question (or the release summary and PR) to the
session manager, never to Jason in its own chat. The session manager reviews it against the decision, the brief and
these rules (scope creep, drift, conflicts, anything already decided); once it's clear to ask, or its fixes are made, it
sends it to the CEO session. **The CEO answers what's within its authority** (Tiers 1–4, the Prior Ruling Check, and
whatever an ADR or his past rulings settle, cited; Jason, 2026-11-27: "I wont be looking at other session, just this one…
if there is a question I need you to answer them as best you can, if you cant email me the questions"). What it can't
(Tier 5, real money, his own presses) goes to him as a Decision Brief through the site's own email (`releases/batch.json`
"messages") and push, **written for him and Gemini to review, never a pop-up** (0179), never a Pulse case, noting
"reviewed by the session manager"; never answered or approved in his name. Jason reads only the CEO session. The session manager reviews it the moment it arrives (R38); only if it
hasn't answered in 10 minutes does the asking session remind it, and in 30 it goes to the CEO marked "not reviewed". The CEO sends
his answer, in his words, to the session manager and the asking session. The session manager never asks the same
question again; it lists what's still open at the top of its replies as **"Waiting for your OK:"** (with each session's
name). **Sessions merge their own PR** once Jason approves it (Jason, 2026-11-18), then tell the session manager the
merge; it runs the sync and records deliveries.

**His stated direction is the ruling** (Jason, 2026-11-27: "this is another issue: always drawing me back into the
decisions I've already made"). When Jason states a direction, that statement is the ruling: the CEO records it and
proceeds, never asking him to confirm what he's said. A question goes to him only for a choice his words don't settle.
The session manager's review checks a recording against his words; it never brings the decision back to him. (Jason,
refining it: "I am open to your suggestions, that is based on you and your team accepting my directions as plausible,
practical, and in fact improves order position and capabilities. When it is not possible or in conflict I am open to
your suggestions based on you citing the issue and offering a solution".) Plausible, practical and an improvement:
recorded and acted on, no question. Not possible or in conflict (a decision, the code, a limit, the money line, 0066):
the CEO cites the issue with its source and offers a solution ("Suggest a change to <decision>…"), and acts on it unless
he redirects; never a yes/no question. The review checks for both.

**Decision or release: said every time** (Jason, 2026-11-24: "make the decisions vs work to live very clear"). Every
question's first words say which it is: **"Decision (nothing changes on the site yet): goes live in <release>, <its
place in the queue>"** or **"Release (live within minutes of its checks passing): <what you'll see, and where>"**. Replies say
"live" only for what's synced and byte-checked. The session manager keeps `handoffs/decided-not-live.md` (each
decision, its release, its place) current with every approval and every release, and its top line in each reply.

**Ticket questions and session records (Jason, 2026-12-03: "yes, add it to the dispatch release. Also every session must be
documented back to the system/ticket so we need accurate historical data to grow system knowledge").** A Builder's or the
session manager's question about a ticket (scope, Done when, a conflict with an ADR or a claim) goes into that ticket's
conversation thread on the Work queue; the Project Manager answers there or escalates by tier (Tier 3–4 manager, then the
COO or CFO); only a Tier 5 ruling reaches Jason, as a Decision Brief through the CEO. Problems with the machinery
(permissions, the sync, usage, sessions clashing) still go to the session manager, then the CEO. Every session documents
its work on the ticket it worked: session, role, start and end, what it decided and why, files and claims, releases and
results, questions and answers, outcome, so the history is accurate and the Project Manager learns from it. Built in the
Work-queue overhaul's dispatch release.

### R21. A link for every place Jason acts (Jason, 2026-11-16): every reply

When a reply sends Jason somewhere to do something (an admin page, a console, a settings screen, a form), give its full
URL, e.g. `https://traversence.com/admin/config/settings`, with an anchor where the page has one, never only a path of
menus. Where the address is his own (a cPanel host, an account id), give the sign-in URL and the clicks from there.
This includes the comments in `.env` blocks and setup steps: every "get it from" line carries its URL.

### R22. Pulse (Jason, 2026-11-01): every build

A step doable from the case is a button that does it (`['do', …]` / `['form', …]` → `Pulse::manage`), not a link. A step
needing an outside service (Railway, QuickBooks, AWS, Cloudflare…) carries its link (`Pulse::SERVICES`, the step's
`ext`); never "go to Railway" without it. One case per kind of chore, a step per item.

### R23. Every action is a task: see it, do it, confirmed, next (Jason, 2026-11-23): every page

Anything that needs someone to act follows four steps: 1. **See the task** (the issue and its evidence, in place);
2. **Do the task** (one button that does it, where it's shown); 3. **Done and confirmed** (the result checked, the
status shown in place of the form; an issue clears itself when its check passes, never by a "mark done"
or sign-off); 4. **The next step**, only within a process (Jason, 2026-11-23: "Don't convolute processes or tasks"): a single task
(one alarm, one payment) ends at its confirmation, the lists and counts updating; a process (placing an order, an
order's life) is single tasks chained by a workflow, so its next step, routed by the choices made, is its own button. No
accounting-only buttons, no form left open after it's done, no notice repeating the new state.
**More than one way forward** (Jason, 2026-11-23: "tool kit for moving something to where it needs to be or edit icon
to modify what has happened so it can get back on track"): each task or state line offers its suggested action, ✎ to
correct what happened (with History), and ⋯ for every other valid move from its state (greyed with the reason when not
allowed).
**Edit or Undo** (Jason, 2026-11-23: "Undo is for processes that must be rolled back as if they were never done"):
a record someone entered (an email, an id, an address, a note, a setting) shows its value with **Edit**, reopening it
in place, the old value kept in History, never Undo. **Undo** is only for an action that did something (a split, a work
order sent, Fix it, a scope approved) and can be rolled back as if never done; where it can't (an email delivered), say
so instead. Money never has Undo: a payment read from QuickBooks shows ↗ to open it there; one recorded here and not
processed has Cancel the record; one processed (charged or posted to QuickBooks) has Refund…, decided by the CFO under 0178 (Jason, 2026-12-02; formerly with Jason's OK)
(decisions/0178).
**Icons for inline actions** (Jason, 2026-11-23: "action icons with tool tips over text saying action urls"): a
record's or row's inline actions (Edit ✎, Copy, Open in a service ↗, Evidence, History, ⋯) are 30px round `tv_icon()`
buttons in the card style, `title` and `aria-label` naming the action and target ("Open Google Cloud billing as …").
The view's one primary action (Fix it, Take a payment, Place an order) and state sentences stay words.
**Outside links open in the browser** (Jason, 2026-11-24: "Sure", to "Should the outside urls open in browser vs in
app?"): services that need a sign-in (QuickBooks, Railway, Google Cloud, Cloudflare, AWS…) open in the browser
(`target="_blank" rel="noopener"`, an ↗ icon whose title names the service and the account); our own pages open in Peek.
On phones, the first outside tap shows one dismissible line: "Opens in your browser. If it asks you to sign in, sign in
there once and choose 'keep me signed in'." (Android decides how an installed app opens them; we control the marking.)
**A button's verb says what happens** (Jason, 2026-11-23: "fix it sounds like an action to be done right now"): Fix it
(or any verb of doing) only where pressing it acts now, a spinner then the real result in place; anything queued for a
person, a build or a later run says so ("Request a fix", "Request the check"), its line naming who has it and what
comes next.
**What the system knows is applied, not asked** (Jason, 2026-11-23, Order #12: "an intelligent system that helps me
process orders"): facts we hold (QuickBooks, the work order, dates, history) are shown, never asked again; only what
can't be known is asked, as a task with its best guess filled in; stale or irrelevant blocks are hidden; an item that
has aged raises its own question ("Ready 21 days. Picked up?").
**Lines that carry tasks have no ×** (2026-11-23, confirmed by the session manager; decisions/0129 note): a record's
state lines (an order's Order · Money · Delivery) hold its tasks, so they stay; × is for notices that only inform.
**A list or a process?** (Jason, 2026-11-23) It's a process if step B needs step A's result, or they all build to one
outcome; a list if they could sensibly be done in any order. A list is a queue (what needs you first, filtered by its
tiles), each row its own cycle, counts dropping as items clear, a batch action only where one fix applies to many. A
process is a guided flow: finished steps fold to a line with Edit, one "next" button, branches by choice. A process may
create list items (proofs, a balance); a workflow may report a list's progress without making it a sequence.

### R24. No browser dialogs; one look for notices (`js/tv-ask.js`): every page

Never `alert()`, `confirm()` or `prompt()`.
- **Everything that pops open closes** (Jason, 2026-11-19: "anything that pops open should have a way to close it"): a
  visible ×, Esc and a click outside, on every pop-up, panel, menu and drawer.
- Needs a yes: `data-confirm="Hide it from the site?" data-yes="Hide it"` (+ `data-danger` for removing or hiding); in
  code `if (!TvAsk.gate(btn, 'Remove this comment?', {yes: 'Remove', danger: true})) return;`. Also
  `TvAsk.confirm(msg, {anchor})`, `TvAsk.ask(label, value)` (one-field form).
- **Notices:** `TvAsk.say(msg, {anchor, bad})`, green ✓ "Success:" / red ! "Error:" beside `anchor`, else a centered
  pop-up. After a form post, the page's message carries `data-tv-flash="ok|error"`. No other success/error boxes.
- **Status lines** are `<p data-tv-status="ok|info|bad" data-tv-label="All clear:">…</p>`, never plain colored text.
- **Peek** at a page without leaving: `<a href="…" data-peek-frame>` or `TvAsk.peek(url, title)`.
- **Busy** (Jason, 2026-11-02): any click that doesn't finish at once shows a spinner on what was clicked,
  `TvAsk.busy(btn, true)` before the request and `false` when it answers, then the answer as the site's notice
  (`TvAsk.say`: beside it, or the centered pop-up when there's no room, as in a Pulse case). Never a button that greys out
  and looks dead.

### R25. Words and lists (decisions/0144, Jason, 2026-11-04): every form

Fields of words (names, descriptions, notes) get spell check and the site's suggestions: `data-spell` on an input (a
textarea gets them unless `spellcheck="false"`); codes, amounts and dates don't. A list whose choices need explaining
carries each choice's meaning (`[key, name, what it is]`), shown by the kit's ⓘ.

### R26. Never a dead end (Jason, 2026-11-09): every page

Wherever a link, code or step stops working (expired, replaced, over a limit, an email that failed), the page offers a
way forward: send it again, and ask our team (a form to our inbox), with our email address. Never a lock-out.
Never offer someone what their account can't use, or should use elsewhere (Jason, 2026-11-11): show the version for
who they are (staff, a business, a member, a guest), or point straight to where theirs is.

### R27. Times where they happened (Jason, 2026-11-10): every page that shows a time

Store the moment and the device's time zone (`Intl…timeZone`, sent with the action). Show it in that zone, always labeled
("Nov 9, 10:00 AM PST"), with `<time datetime="ISO" data-tv-time data-tz="…">` or `TvTime.fmt()` (`js/tv-time.js`);
with no zone stored, in the viewer's. Rolling out page by page from Scan cards.

### R28. Places in search (Jason, 2026-11-10): every build

A city named in a search is always found in the locations data (`zip_coordinates`) and becomes the place, with or
without our data or a hub there: every search is demand. Older rules that hid out-of-area towns ("strict", "names
something here") no longer apply to cities; an unknown word is never dropped before the place is read. One exception: the
whole search is the exact name of something we have ("Four Corners Monument"). While typing, a name of two words or more that
starts a name we have is suggested wherever it is, even when the words also read as a town.
Places come from sources, never hand lists in code: a name searched and not found is looked up (decisions/0148).
OpenStreetMap is its own layer (decisions/0065): its own tables, credited, never copied into our records, so nothing is
shared back; within it, show all it gives. Nothing of ours in reach: its places at once, and the town to the crawler (0149). Its places come only from our copy (Geofabrik's states); Overpass is retired, so outside them there are none (Jason, 2026-11-19).
"Near me" is the nearest first, no cap, with miles; fewer than 3 within 5 mi (30 for the outdoors) says results are lacking
and tells the team (decisions/0060).

### R29. No test moves real money (Jason, 2026-11-10): every build

Test accounts, test orders ("TEST · …" copies, sandbox orders) and test posts never reach a live gateway: anything that
charges, invoices or records a payment goes through `QuickBooksPay::guardReal()` / `testHere()` (decisions/0145).

### R30. Password boxes (`js/tv-password.js`, Jason, 2026-10-16): every page

Every password box gets Show/Hide; new-password boxes (`autocomplete="new-password"`, `minlength`, optional
`data-pw-not`) get a live checklist, and the confirm box `data-pw-match="#id"`. The form won't send until it's ticked.
One-time secrets stay hidden until asked for, with an offer of a new one.

### R31. One uploader (decisions/0127): every build

Every upload goes `js/tv-upload.js` → `/api/upload.php` → `app/lib/Uploads.php`. A new place to upload is a target in
`app/lib/upload-targets.php` (`check`: who, kinds, size, staging; `done`: the owning library handles the file). In pages:
`TvUpload.send(files, {target, ctx, el})` or `TvUpload.bind(input, …)`. Forms with other fields send the file first, then
the form with its id. Before delivering, `grep -rn '\$_FILES\|is_uploaded_file\|move_uploaded_file' app website` may
match only `app/lib/Uploads.php` and `website/api/upload.php`.
Every file input opens the Gallery panel (`js/tv-art.js`, decisions/0143). Staff have no personal Gallery (Jason,
2026-11-05): on admin pages files belong to the record (an order, a business), never to the staff member.

### R32. Links past Bluehost's ModSecurity: every request

A field holding a link (`…?id=…`) gets "Not Acceptable!", so links travel wrapped. POST forms: automatic (`tv-ask.js`
wraps, `app/bootstrap.php` unwraps). JSON `fetch`: `JSON.stringify(window.tvSafe ? tvSafe(body) : body)`, read with
`Response::jsonBody()`. Endpoints reading `php://input` themselves pass it through `Response::unwrap()`.

### R33. Tribal nations' land (decisions/0066): every build

- **Public:** boundaries, key resources and infrastructure, public listings and businesses, publicly known places, with
  the nation's name (`Nations::label()`) and visitor rules (`Nations::rules()`).
- **Held, never shown:** names that may mark sacred, burial or protected sites (`Landmarks::SENSITIVE`) and what's
  specific to the nation (`Landmarks::NATION_SENSITIVE_CLASSES`), until the nation's own tools exist
  (`Landmarks::NATION_TOOLS`) and it says. A place held only by a word, off a nation's land, with its own Wikipedia article moves
  only to story only (named and told, no pin or coordinates); it shows fully only when the managing authority's page says
  it's open to visitors. Archaeological words are held like the sacred and burials (`Landmarks::publiclyKnown()`;
  Jason, 2026-11-14, decisions/0164 R7). "Closed by the nation" reopens only at its request. Never delete the data.
- **On a nation's land, what public sources already present is story only** (Jason, 2026-11-27: "If we find it
  online it is already public, we share its story, we do not show how to violate sovereignty"; 0066's note). It's named
  and told as those sources present it, with "visit only with the authorization of <the nation>" and its visitor rules.
  It never gets a pin, coordinates, directions or access, and an Editor confirms the public source first. A place the
  nation closed, or that no public source names, stays held.
- Anything about a user or owner is private unless they say otherwise.
- All landmark reads go through `Landmarks::visibleSql()` / `visible()`; pins on nation land (`Nations::pin()`) move to a
  public place.

### R34. Migrations for Bluehost's MySQL: every build

Run by `DbUpdates::autoRun` (split on `;`): no `DELIMITER`, no stored procedures. MySQL rejects `ADD COLUMN/INDEX IF NOT
EXISTS` and `DROP … IF EXISTS` inside `ALTER TABLE`; `CREATE TABLE IF NOT EXISTS` is fine. Guard with `information_schema`:

```sql
SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE t ADD COLUMN c INT DEFAULT NULL', 'DO 0')
  FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 't' AND COLUMN_NAME = 'c');
PREPARE q FROM @s; EXECUTE q; DEALLOCATE PREPARE q;
```

(Indexes: `information_schema.STATISTICS`.) Tables may have moved to the admin database (decisions/0110,
`DataMove::GROUPS`, e.g. `products`): find the table first and name its database (see
`app/migrations/2026-12-23_promotions.sql`).

### R35. cPanel through its API (`app/lib/CPanel.php`, Jason, 2026-10-28): every build

New cron jobs go in `Scheduler::JOBS` and `Scheduler::AUTO`; `Scheduler::sync()` adds them within the hour. Mailboxes via
`CPanelMail`. Never send Jason into cPanel, except for `.env` secrets (File Manager) or what the API can't do (say why).
Every cPanel call and every file action past the site's own tree goes through `AccountBoundary` (`app/lib/AccountBoundary.php`,
#746; Jason, 2026-12-09): only Traversence's four folders (`public_html/traversence/`, its `trvgo/`, `staging.trvgo.us/`,
`traversence-private/`) are ever changed; other sites on the account (m2servcore.com, the `website_*` folders) are never
touched, only listed read-only (decisions/0069's note of 2026-12-09).

### R36. No income, no expense (Jason, 2026-11-03): every build

Nothing we build spends Traversence money (a per-use API, email, text, push, ID check, AI call) unless revenue covers
it: inside a paying plan's allowance, a paid top-up, or a fee charged first. Free tiers get only what costs us nothing,
except free members' Moments, Snaps and Keeps, paid from the community budget (3% of revenue, $25 floor; decisions/0154).
System emails the site sends itself (links, notices, work orders) cost nothing and aren't limited by this (Jason, 2026-11-09).
The one exception: Claude writing guides and journeys, inside the AI monthly cap (decisions/0131, 0147: on-demand
builds up to 50% of the daily allowance, the rest queued), and the research and development tools that feed them (research
briefs, topic research, Find it, live events, heritage, names, fixes; decisions/0160 §5). Every call's cost is counted,
failed calls included, so the cap holds. Also a place's description, written once when someone opens a place with no
Wikipedia summary, kept as research (decisions/0148, `place_about`).

### R37. The live server's PHP version: every build

The real version is in `site-audit/results/server.json` (from the health report, daily; site audit P1); the code check (R04)
flags anything newer. Until it's recorded, write to PHP 8.0: no `readonly`, `enum`, first-class callables (`strlen(...)`),
`new` in parameter defaults, `array_is_list()`, `json_validate()`, typed class constants, or standalone `true`/`false`/`null`
types. A helper from `app/ui/app-shell.php` (`tv_icon`, `tv_count_item`…) is called only after `tv_page_start()`.
