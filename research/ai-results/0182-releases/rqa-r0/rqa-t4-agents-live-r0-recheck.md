VERDICT: CHANGES

Pass:
- TeamRunner::tick: the `array_slice(self::sessionAsks($pdo), 0, 10)` cap resolves finding 1, and the test 'a backlog of asks: 10 a run at most' covers it. The lock is released in finally, and `$busy` stops re-entry.
- TeamRunner::pick($only, $answered) and QueueDispatch::record: a person's answer ($kind === 'answer') clears that ticket from the hour's gap, and the test checks pick without and with `answered`. This resolves finding 2.
- Finding 3: the Tier 4 verdict body ("Tier 4 verdict, <role> (run #n, TeamRunner <step>)") does not match the reader in Releases::tier4Review, which only accepts bodies starting "Tier 4 review|Review of release #n: pass|hold|ruling". TaskCall counts only "Called a task session%". I did not re-verify either reader's code, since it is not in the attached files, so I take both from your statement. On that basis it cannot pass a release or count as a person's or the Founder's approval. Resolved.
- Finding 4: applies() already refuses a step while its own proposal is open or settled. gate checks openProposal itself, and a failed accept leaves one open proposal that blocks a second. Resolved on your account of applies(), which I could not see in the diff.
- Finding 5: QueueDispatch::drain now calls gateRun(), which starts no agent step, and the test 'the drain writes no agent runs' covers it. Events from dispatch() and record() still run one step.
- Finding 6: the approval chain is argued from the brief Jason OKed (queue move 996, 2026-12-04 ~02:45 UTC), which names the STEP_AT change and stall by priority. That brief is a Founder instruction, and R3a lets an approved plan authorize its chain.
- acts() still refuses brief, release-watch, help requests, Resolution tickets and a person's tickets, and on Tier 5 only tier4-* acts. Tests cover this and a Resolution is never answered.
- Stall by priority (P1 1h, P2 4h, else 12h) matches 0182 Settled 1. The audit stays staging-only, and no outside call or money path is added.

Fix before live:
1. TeamRunner::retentionFrom: the diff replaces STALL_DAYS with RETENTION_QUIET_DAYS, and neither the diff nor the provided files define that constant. If it is missing, any retention step that reaches the follow-up branch dies with a fatal error "Undefined constant". Add `public const RETENTION_QUIET_DAYS = 3;` and confirm the retention tests pass. This was in my first review's non-blocking list, and since no code in the attached files defines it, it blocks until confirmed.

Suggested, not blocking:
- Add a test that a failed accept() does not loop across hours.
- Note in the release record that team_tick is no longer QUIET and will log every 5 minutes.
- Per the bootstrap note of 2026-12-04, the in-code Tier 4 verdict does not replace the batch review of a release. State this wherever the release is described (your note already does).

Prior Ruling Check:
- decisions/0182 Settled 1 (events plus 5-minute backstop, stall by priority): implemented. onEvent, the drain at 5 minutes, and stallHours match it.
- decisions/0182 Settled 2 (spending): no new paid calls, and the help request starts no session by itself.
- decisions/0182 Settled 3 (approvals): the PM acts at Tiers 1–2, and acts() excludes Tier 5 and Resolutions.
- decisions/0180 note 2026-12-03 item 2 (G2, R3a): the fingerprint clear is covered by Jason's ~02:45 brief (queue move 996). I rely on your quotation of it.
- decisions/0182 bootstrap note (2026-12-04): Tier 4 verdicts on releases remain batch jobs until release 3. This release adds only a per-ticket step verdict, as you state.
- Charter "never" lines (takes a person's ticket, sets a person's priority, answers a Founder ruling): held by mayWork and acts(). "Spends: every step is $0" is superseded by 0182 Settled 2, and no spending is added.