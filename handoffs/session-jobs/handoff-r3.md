# #200 release 3: hand-off (one-shot Builder, 2026-12-03)

Plan: `handoffs/session-jobs/plan-2026-12-03.md`, Releases item 3 and "Suggested changes"; releases 1–2 in
`handoff-r1.md` and `handoff-r2.md`. Docs only; no zip, nothing on the site changes.

## Done (this PR)
- `CLAUDE.md` R6 and R10, one line each (R9), and their full text in `handoffs/builder-playbook.md` (§R6, §R10), covering
  only what's live or decided:
  - the 3-way sync starts by itself on Live and is byte-checked (#403/#404; O1 passed with `GITHUB_SYNC_TOKEN`, #200
    move 226: #406's Live event started Sync 19:49 UTC); a failed start, a mismatch or no sync in 60 min opens a ticket
    for the session manager (handoff-r1.md);
  - a claim silent 12 h returns to the queue (#407, `QueueDispatch::SILENT_MINUTES` 720; handoff-r2.md);
  - handoff points (Jason, 15:11 UTC, already in CLAUDE.md R6; the playbook's §R6 lacked it) and "What the system
    learned" in every hand-off (Jason, ~20:25 UTC; `handoffs/session-manager.md`).
- `handoffs/session-manager.md`: a dated note; **O2 listed as open** (no decision in #200's records).
- Not touched: the hourly trigger `trig_01RUjTxT7batJBjcUbPHKp5n` (the CEO disables it once this is merged).

## Open, not applied (no tier decision found in #200's records)
- **O2:** who starts and archives Builders. The plan recommends (a) the session manager on the site's events; (b) is
  Tier 5 (paid API, R36).
- **O3:** whether hand-off moves' context and cost are enough for "session spend per release recorded on its ticket".
- **Suggest a change to CLAUDE.md R6 and `handoffs/session-manager.md`:** the session manager's routine checks (stuck
  releases, syncs, release clashes) become site jobs; it keeps judgement calls and starts one Builder per release.
  Tier 4 (COO/CTO). Stuck releases and syncs are already site jobs (#403/#404); the wording of R6's "watches … release
  clashes, syncs" was kept until this is decided.
- **Suggest a change to 0179's note of 2026-12-03 ~00:45:** the Live event also dispatches the sync and the byte check.
  Tier 3–4. (Live in code; the decision note isn't amended here.)
- **Suggest a change to the playbook's "only the session manager runs the sync" (§ Merge your own approved PR) and §R6's
  "hourly while Jason is checked in":** the first is now the site's Live event (fallback: the session manager); the
  second was replaced by R38's event-driven checks (`handoffs/session-manager.md`, 12:20 UTC). Outside this release's
  R6/R10 scope, so left for Operations & Policy (16).

## What the system learned
- Decision notes: none new; R6/R10 and the playbook now record the live sync-on-Live, the 12 h silence return and the
  hand-off section, each citing its release and ticket move.
- Assumption stated: the 6:00/18:00 UTC sync runs and the Run button remain as fallbacks to the Live dispatch
  (playbook §R10).
- Reference: O2 stays open in `handoffs/session-manager.md` so no session treats option (a) as ruled.
- Checks: none, because this release is docs only.
