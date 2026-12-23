# Ticket TRV-20261218-00009 plan: pm-run's thinking steps (triage, plan) on the site's Batch lane (PM, task #46, 2026-12-23)

Design source: handoffs/2067-r6i-design.md (same lane, same fallback). Prior Ruling Check (task 34): passes, stays Tier 2-4 (0180 "Batched, not real time"; 0180 note 2026-12-03; 0183 §4). Limit: the ticket thread is not in this repo; the request is read from its title and task 34's record.

## Scope
- IN: pm-run's triage step and its plan step (the Do tickets missing scope or Done when) run on the site's Batch lane (BatchRun / `site:task-<call>` jobs, `UsageMeter::BATCH_KINDS`), not the repository's own `BATCH_API_KEY` lane in `.github/workflows/pm-run.yml` (`LANE`, `secrets.BATCH_API_KEY`); the verdict checks (`tools/pm-run/triage.py`) and records on the ticket are unchanged; session fallback when `BatchFeeder::why` holds.
- OUT: the deliver step's builder calls and the verify's judging (ticket 11) stay as they are; `tools/batch/batch.py` and its $50/month ledger are untouched; no change to what a verdict means.

## Done when
1. A triage run with the lane open sends each batch of like tickets as a site Batch job (not via `BATCH_API_KEY`); the run's "route: X, because Y" line on #2035 names the site Batch lane.
2. A plan step on the batch route is planned by the site's scope call (`DecidingPm::plans`), recording scope and Done when on the ticket exactly as a session would.
3. An answer that fails the verdict check (`triage.py`) is left unapplied and the batch is retried by the session path, never treated as a verdict.
4. With the lane held (`BatchFeeder::why`) both steps run the session route as today; waiting is recorded with its reason and `DecidingPm::resume` restarts it.
5. Spend stays inside the existing $50/month Batch cap (0183 §4); each job names its ticket.
6. Named tests, each failing before the change: new `tools/deciding-pm-tests/r6i_ticket9_db.php` (MariaDB: triage batch routed to the site lane, failed-verdict fallback, held lane fallback, ticket named on job) and `tools/pm-run/` triage tests still pass; FAQ entry under `app/ui/faq/` shipped in the zip; one site release, live and byte-checked.

## Integration map
- .github/workflows/pm-run.yml: lane step ("The triage lane (batch or session), because") picks the site lane instead of `secrets.BATCH_API_KEY`.
- tools/pm-run/triage.py: answer check and the "route" line.
- app/lib/UsageMeter.php `BATCH_KINDS`, app/lib/BatchFeeder.php `KINDS`/`why`, app/lib/BatchRun.php (`submitTask`, `finish`), app/lib/TaskCall.php (`viaBatch`, `parseBatchAnswer`), app/lib/DecidingPm.php (`plans`, `resume`).
- Shares kinds and files with ticket 11 (judge kind): build after it or in one session with it to avoid a clash.
- tools/deciding-pm-tests/ (new test); app/ui/faq/ new entry; releases/inbox zip via send.py with `ticket` 9.

## Claims (builder takes via checkout.py claim --change before writing; checked `checkout.py list` 2026-12-23: only lost-calls-2263 on SupportRun::sweep active, no overlap)
.github/workflows/pm-run.yml; tools/pm-run/triage.py; app/lib/UsageMeter.php::BATCH_KINDS; app/lib/BatchFeeder.php::KINDS; app/lib/BatchRun.php (only if needed); app/lib/DecidingPm.php::plans; app/ui/faq/ (add). TaskCall.php is ticket 11's: claim only after its release is live.

## Order and size
One builder session, one release, under 200k context: tests first, lane step, plans, FAQ, send.py.
