# #151 job 1, "Queue to standard" (2026-12-03)

Operator: session_01CXLi5jjqnkL1P98damESiu, for the session manager. Roles: Project Manager (8) pass; Operations & Policy Director (16) and Cognitive Load & Simplicity Guardian (15) checks (CEO decision, queue move 272). System text: each role's TeamRunner CHARTERS, PROMPTS and STEPS rows (`roles.php` → `roles.json`). Standard: `standard.md`, SET items only (the ADR manager's corrected check, ~20:04 UTC); P1–P4 only as "Suggest a change to 0181".

- Input: live-read run 47191453253 (212 open tickets; the log masked braces, repaired; `queue-export.json`).
- Batches (Haiku 5.5, ticket 151): msgbatch_01SjSuX26TqBaqZnTyJBjhTg $0.0445 (PM, 11 of 12 cut off at the output limit; 175 kept), msgbatch_01WEgxpDrSYPhznSCtfkfdCQ $0.0144 (PM, the 37 cut off), msgbatch_01JffKG4vWi5v5k1nkJfdpV6 $0.0461 (16 and 15). Total $0.105.
- PM proposals: 211 (#200 none: being built). fix 129, park 70, merge_into 10, split 2. Shelf: 41 use, 11 obsolete (`pm-shelf.json`; obsolete is SUGGESTED, not acted on).
- 16 flagged 91; 15 noted wording or scope on 178 (in each ticket's record, never applied).
- Applied by `apply.py` (rules in its docstring) through queue.py batch as "Project Manager (8) (system agent, batch …)": 85 tickets (53 fix, 32 park → hold), 169 moves (`moves-01.json`, `moves-02.json`). Fields only where empty; lanes only confirming the lane the queue shows; no priority changed.
- For the CEO (`for-ceo.json`, 126): flagged by the Operations & Policy Director 91; park proposed for a priority 2 ticket 11; park proposed for an Active ticket 8; Jason created or ruled on it 5; park proposed for a priority 1 ticket 5; merge_into proposed 5; split proposed into ["Part 1 1.
- Top 10 by what is set (the queue's priority, then due date): `top10.json`.

## What the system learned

- **The standard, reusable:** `standard.md` is the per-ticket standard built only from what's SET (the ADR manager's corrected
  check, 2026-12-03 ~20:04 UTC): the code's priority 1/2/3 (GaugeTasks.php:214), R5, 0181 §2's note of 2026-12-02, 0180 §1
  tiers and §4 territories, ticket fields (playbook:240–245, queue move 25, TeamRoster::LANES), R6 sizing, R3/R20, today's
  rulings. Anything not set (the P1–P4 bands, scope in/out, a severity scale, "obsolete" drafts) appears only as
  "Suggest a change to <source>". The PM agent's own ranking step should read this, not re-derive it.
- **Size the output per chunk:** 11 of the 12 first-pass answers stopped at max_tokens (about 450 tokens a ticket, with
  Haiku's thinking taking 30–75% of the output). The 8-ticket re-run at 12,000 tokens and the 15-ticket checks at 350 a
  ticket plus 3,000 all finished. For a per-ticket JSON verdict: about 1,000–1,500 output tokens a ticket, chunks of 8–15.
  `build_jobs.py` salvages each complete object with a raw JSON decoder, so a cut-off answer loses only its tail.
- **The export in the log is masked:** live-read's `QUEUEJSON` line in the run log comes back with `{`/`},{` replaced by
  `***` (GitHub's secret masking), and the run's artifact is on a blob host this environment's proxy refuses. The fix used
  here: replace `***` with `},{`, repair the start and the array edges, parse, then check the count against the log's
  "queue: N open tickets" line (212). A durable fix is for live-read to print the export base64-encoded.
- **The export carries no ticket body or creator:** only title, stage, lane, due, priority, Checklist item and owner. Words
  came from queue-moves.json's "new" moves where still held. Without the creator, no merge or withdraw can be shown not to be
  Jason's, so all go to the CEO. Adding `why`, `done_when` and `created_by` to the export would let more apply by rule.
- **queue.py has no priority move for an existing ticket:** priorities were proposed in each ticket's record only. Until
  the site computes rank (0181's R0 follow-up), a ranking job can't apply a priority; it needs a `priority` move (with
  "never over a priority a person set") or the site's own rank.
- **queue-moves.json keeps 400 moves:** batches were cut to 110 moves and sent after the site's ping finished, so no unapplied
  move fell out of the window.

## Round 2 (the CEO's routing of for-ceo.json, 2026-12-03)

- PM (8) revise of 16's 91 flags (msgbatch_01N9J5zXeTvVYfSAJSpBg2dY, $0.0294; all 12 ended cleanly at about 1,500 output
  tokens a ticket), then 16's re-check of those 91 plus the 5 merges (msgbatch_01QUXozXL4gxpAqQEkEoWa6K, $0.0145).
- Applied (queue moves up to 588): 28 tickets (22 fix, 4 park on hold, 2 keep) and 7 merges as withdraw "Duplicate of #N"
  with a record on the target: #154→205, 190→212, 197→213, 209→158, 210→182, 156→206, 157→207. No dates on wave-3
  tickets (asked of the CTO and CFO instead: 35 `ask` moves, up to 509).
- Still disputed: 52 (`r2/disputed.json`). Not applied: splits #41 and #192 (they passed 16, but new tickets need the ADR
  check, R3), #194 (a Builder has it), Jason's #198 (the PM wants a split). Jason's 13 tickets untouched.
- Round 1 + round 2 cost: $0.1489.

## Final round (the CEO's resolution of the 52, 2026-12-03)

- Applied (moves up to 643, `r3-moves.json`, `r3-moves-2.json`): 15 held under R5 (#92–98, 102, 105, 108, 146–148, 205,
  206); 5 to the design gate (#14, 15, 16, 115, 169); 5 asks for missing fields (#24, 89, 90, 137, 189); #235 a recorded
  gap; #112 held for the CFO's Tier 4; lanes it-manager on #103, 106, 107, 113, 175 (175 with the V12-lanes gap); cites on
  #13 (0179, R35, R38; Tier 2–3 unless it updates data) and #114 (0181 §1 gate 6, §4); splits #198 (2 new tickets) and #192
  (3 new tickets), each ADR-checked. #41's split is held: the ADR manager needs its text. #229–234 wait on the CTO and CFO.
- No new batch in this round; job total stays $0.1489.

## What the system learned (final)

- Run the ADR manager's "set or suggested" check before building the standard, not after: two rebuilds of `standard.md`
  came from starting with a list that wasn't yet confirmed as set.
- A rule-breaking proposal is better routed by rules already set (R5 hold, the design gate, an `ask` on the ticket's thread,
  a recorded gap) than sent back for more model passes: the revise pass fixed 39 of 91, and the CEO's rules settled the 52.
- The export should carry each ticket's text and creator. Without them, merges, splits (#41) and Jason's tickets can't be
  decided by rule.
- V12's lanes aren't in TeamRoster::LANES yet. Until they are, the queue's TV_WQ_ALIAS mapping (control-console.php:1753) is
  the cited source for lanes.
- Output size: about 1,500 output tokens a ticket for a revise, and 600 for a check, ran clean. The first pass's 450 did not.
