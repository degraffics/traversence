VERDICT: CHANGES

Pass:
- TeamRunner::tick and onEvent: the switch check (blocked), the GET_LOCK('team_tick') one-run lock and the once-an-hour GAP are kept. The lock is released in finally.
- Re-entry via self::$busy: records raised by a run's own work (askHelp → record → teamStep → onEvent) hit the busy guard and return '' (TeamRunner::onEvent first line). QueueDispatch::teamStep is wrapped in try/catch, so the caller's own work always stands.
- TeamRunner::acts(): refuses brief and release-watch, any help request (route set), Resolution tickets, and tickets a person owns (mayWork). On Tier 5 tickets only tier4-* acts. This holds the "never answer Tier 5" line.
- TeamRunner::askHelp: settles the run with an UPDATE ... AND settled_at IS NULL guard and checks rowCount, so the help request is raised once. runner-live.php checks it.
- GaugeTasks::report plus QueueDispatch::openHelp: help requests travel in build-requests.json, read-only, wrapped in try/catch.
- stallHours and idleHours: the P1 1h, P2 4h, else 12h rule matches decisions/0182 Settled 1. The one-Unstick-per-child rule and the one-question-per-child rule are kept.
- TeamRunner::audit and tests: the daily audit stays staging-only. The test file covers off-state, once-an-hour, lock-held and a Resolution never answered. No outside call or money path was added.

Fix before live:
1. TeamRunner::tick: `foreach (self::sessionAsks($pdo) as $a) self::askHelp(...)` runs inside the held lock with self::$busy already true, so every record() it makes skips its event step. That is fine. But if sessionAsks returns a large backlog, one tick does unbounded writes, and the "one step a run" rule breaks. Cap it (for example 10 per tick) or move it to a separate guarded pass.
2. TeamRunner::onEvent and QueueDispatch::record: the once-an-hour rule comes from `pick()` excluding any ticket with a team_runs row in the last hour. But `onEvent` fires on every record(), including the runner's own "Tier 4 verdict" decision record and askHelp's question record. Each run adds a team_runs row, so the ticket is blocked for an hour. That is fine, but it also means a real person's answer on that ticket within the hour gets no step. This is acceptable only if the 5-minute backstop is understood to wait the full hour. State it in the release record, or exempt answers (kind 'answer') from the gap.
3. TeamRunner::actOn, Tier 4 branch: `QueueDispatch::record(..., 'decision', ...)` is called while self::$busy is true, so it does not re-enter, but it writes a 'decision' kind that other code may read as a human decision (DesignGate, TaskCall). Use a distinct, clearly labelled kind or confirm no reader treats 'decision' records as approvals. The Tier 4 verdict must not count as a Tier 5 or person approval anywhere.
4. TeamRunner::actOn: when accept() throws, the run stays 'proposed', and the next event or backstop can re-run the same step after the hour. Confirm that applies() does not re-propose over an open proposal for every step, not just gate (it checks openProposal only for gate). Otherwise duplicate proposals can pile up on live. Add a test.
5. QueueDispatch::dispatch is called from the drain (every 5 minutes, up to 40 tickets). Each call now fires teamStep, which takes GET_LOCK and runs pick(), which loads GaugeTasks::queue(). That is up to 40 full-queue loads per drain on the live DB. Throttle it (skip teamStep when `$take` is false and called from the drain), or have pick($id) avoid loading the whole queue.
6. Fingerprint: STEP_AT and the stall rule changed, so the tree's approval clears. The release record says so, but this conflicts with the "tree and roles are locked to what an approved plan set" ruling (note of 2026-12-03, G2/R3a). Say whether Jason's ~02:45 direction authorises the clear. If not, add "Suggest a change to decisions/0180 note 2026-12-03 item 2: ..." and get the Tier 5 OK before live.

Suggested, not blocking:
- Add a test that a failed accept() does not loop.
- Add a flood test: 40 held tickets in one drain run produce at most one step per ticket per hour.
- In the Scheduler description, say plainly that team_tick is no longer QUIET and will log every 5 minutes.
- TeamRunner::retentionFrom now uses RETENTION_QUIET_DAYS; confirm the constant exists in the file (it is not in the diff).

Prior Ruling Check:
- decisions/0182 Settled 1 (speed, 5-minute backstop, stall times): implemented as written.
- 0182 Settled 2 (spending): no new paid calls; the help request starts no session by itself.
- 0182 Settled 3 (approvals): the PM acts at Tiers 1–2; Tier 3–5 are obtained, not self-approved. acts() excludes Resolution tickets and Tier 5 non-review steps.
- decisions/0180 note 2026-12-03 item 2 (G2, tree locked to an approved plan): the fingerprint change clears the approval. See fix 6.
- decisions/0180 note 2026-12-04 bootstrap: Tier 4 verdicts should run as batch review jobs until release 3. This release records them in code on the ticket. Suggest a change to decisions/0182 bootstrap note: either confirm that release 0 supersedes it for Tier 4 steps, or route these verdicts through the batch applier.
- Charter 'never' lines (takes a ticket a person has, sets a priority a person set, answers a Founder ruling): preserved by mayWork and acts(). "Spends: every step is $0" is superseded by 0182 Settled 2, and no spending is added here.