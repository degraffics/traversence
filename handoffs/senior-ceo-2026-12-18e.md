# Senior CEO hand-off, 2026-12-18 (fifth), ~21:45 UTC: order of resumption on the weekly reset

From session_01CXLi5iRtWcnwyUVJ9brSka. How to work with Jason: `senior-ceo-2026-12-18.md` §1. State only.
All builders checkpointed and archived; nothing lives only in a container.

## Live
#810 (push reaches Jason, #2290), #811 (re-check clears a pause, #2300), #812 (r5h, #2263).

## Resume in this order
0. Batch lane trigger (#2263 move above 20578): a jobs request file on main -> BatchRun::submit on the push's ping, within the month cap; then run the saved drafts. The session key is refused by its org's network policy; don't send Jason to the Console.
1. #2290 release 3: no stale sends (24h freshness, expire the old pipeline backed up with an Undo, Tier V only). Decision move 20570, incident 20569. `handoffs/2290-2300-checkpoint.md`.
2. #2263 r5h not Go: 00001 and 00009-00012 reached Evaluating; Requests 00002-00008 still Diagnosing (probably the Request playbook's session-owned Diagnosing steps have no runner). `handoffs/r5h-checkpoint.md`, move 20577.
3. #2300 not Go: #784 did not clear by itself after #811 (cause unknown); #2258's press step stays until it does.
4. #2263 r5k (sessions open Support tickets; old queue blocked; import): branch `claude/r5k-support-intake`, `handoffs/r5k-checkpoint.md`, move 20573. Then r5m (agent routines on the Support queue only).
5. #2263 r5h2: decisions index self-replacement (audit.py register(), move 20562), the one-line task row with detail in its fold, DETAILS panel fixes (incident 20568), briefSupport.
6. #2276 h2 (roles.json): PR #2776 unmerged; then r5h's QUEUE_ROLE part; then r5e.
7. Tickets: 'One incident register' (Jason's ruling, move 20561); 'Planning sets each release's run profile' (move 20564).

## Batch
Jobs ready: `research/ai-results/cap-drafts-2026-12-18/jobs.jsonl` on branch `claude/cap-batch-drafts-2026-12-18`. Submit refused: the session key's organization blocks this network (403). Dropped tonight; it goes through the site's lane once item 0 is built.

## Batch drafts ready for the builders (2026-12-19 00:08 UTC, total $0.45)
research/ai-results/: jobs-2263 (r5k diffs; Requests stuck in Diagnosing), jobs-2290 (r3 no stale sends), jobs-2300 (#784 not cleared),
jobs-2301 (incident register: stopped at max_tokens, redraft the rest), jobs-2303 (run profile), jobs-envguard (#2308 loadEnv guard),
jobs-2276 (h2). The site was down 23:09-23:31 UTC from a .env comment that lost its '#' (#2308); recovered, live-read run 50413928851 Go.
On reset, apply first: #2308's guard (Critical), then r5k, r5h2, #2290 r3, #2300, r5e/r5m, h2.
