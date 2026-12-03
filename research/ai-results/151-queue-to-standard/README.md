# #151 job 1, "Queue to standard" (2026-12-03)

Operator: session_01CXLi5jjqnkL1P98damESiu, for the session manager. Roles: Project Manager (8) pass; Operations & Policy Director (16) and Cognitive Load & Simplicity Guardian (15) checks (CEO decision, queue move 272). System text: each role's TeamRunner CHARTERS, PROMPTS and STEPS rows (`roles.php` → `roles.json`). Standard: `standard.md`, SET items only (the ADR manager's corrected check, ~20:04 UTC); P1–P4 only as "Suggest a change to 0181".

- Input: live-read run 47191453253 (212 open tickets; the log masked braces, repaired; `queue-export.json`).
- Batches (Haiku 5.5, ticket 151): msgbatch_01SjSuX26TqBaqZnTyJBjhTg $0.0445 (PM, 11 of 12 cut off at the output limit; 175 kept), msgbatch_01WEgxpDrSYPhznSCtfkfdCQ $0.0144 (PM, the 37 cut off), msgbatch_01JffKG4vWi5v5k1nkJfdpV6 $0.0461 (16 and 15). Total $0.105.
- PM proposals: 211 (#200 none: being built). fix 129, park 70, merge_into 10, split 2. Shelf: 41 use, 11 obsolete (`pm-shelf.json`; obsolete is SUGGESTED, not acted on).
- 16 flagged 91; 15 noted wording or scope on 178 (in each ticket's record, never applied).
- Applied by `apply.py` (rules in its docstring) through queue.py batch as "Project Manager (8) (system agent, batch …)": 85 tickets (53 fix, 32 park → hold), 169 moves (`moves-01.json`, `moves-02.json`). Fields only where empty; lanes only confirming the lane the queue shows; no priority changed.
- For the CEO (`for-ceo.json`, 126): flagged by the Operations & Policy Director 91; park proposed for a priority 2 ticket 11; park proposed for an Active ticket 8; Jason created or ruled on it 5; park proposed for a priority 1 ticket 5; merge_into proposed 5; split proposed into ["Part 1 1.
- Top 10 by what is set (the queue's priority, then due date): `top10.json`.
