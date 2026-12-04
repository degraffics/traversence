VERDICT: PASS

Pass:
- recheck-excerpts.md:212 defines `public const RETENTION_QUIET_DAYS = 3;`. It is already on the live mirror and the release ships it. `TeamRunner::retentionFrom` (diff, the `$days >= self::RETENTION_QUIET_DAYS` line) and `applies()` for retention (lines 748-749) both resolve to it, so there is no undefined-constant fatal. This closes the one open finding.
- The `applies()` guards (lines 684-749) hold against a second proposal. Each step checks `openProposal`, `dismissedBefore`, `proposedBefore` or `settledBefore`. This carries findings 1–6 from the earlier re-check unchanged, since the diff is the same.
- `Releases::tier4Review`'s reader (line 1813) accepts only bodies that start `Tier 4 review|Review of release #n: pass|hold|ruling`. The in-code verdict body, "Tier 4 verdict, <role> (run #n, TeamRunner <step>)", cannot match it, so it cannot pass a release. This holds on the shown regex.
- `TeamRunner::acts` still excludes brief, release-watch and help requests (`route !== ''`). It also excludes Resolution tickets and a person's tickets, and on Tier 5 only `tier4-*` acts. No Founder ruling is answered, and no money or outside call is added.

Fix before live: none.

Suggested, not blocking:
- Add a test that a failed `accept()` leaves one open proposal and does not retry every hour.
- Keep the release record's two statements. Say that team_tick is no longer QUIET, so it logs every 5 minutes, and that the in-code Tier 4 step verdict does not replace a release's batch review.

Prior Ruling Check:
- decisions/0182 Settled 1 (events plus a 5-minute backstop, stall by priority): `onEvent`, the 5-minute `team_tick` and `stallHours` (P1 1h, P2 4h, else 12h) match it.
- decisions/0182 Settled 2 (spending): no paid call is added. The help request starts no session itself.
- decisions/0182 Settled 3 (approvals): the PM acts at Tiers 1–2 only. `acts` refuses Resolutions and Tier 5, except that a Tier 4 review is recorded as a verdict.
- decisions/0182 bootstrap note, 2026-12-04, item 1: Tier 4 verdicts on releases stay batch jobs until release 3. This release adds only a per-ticket step verdict, which the reader line does not accept as a release review.
- decisions/0180 note of 2026-12-03 item 2 (G2, R3a): this rests on your account of Jason's ~02:45 brief (queue move 996), which I could not verify from the attached files.
- Charter "never" lines (takes a person's ticket, sets a person's priority, answers a Founder ruling): held by `mayWork` and `acts`. "Spends: every step is $0" is superseded by 0182 Settled 2, and nothing is spent here.