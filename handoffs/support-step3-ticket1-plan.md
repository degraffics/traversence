# Ticket TRV-20261218-00001 plan: release-path leftovers (PM, task #45, 2026-12-23)

Source: handoffs/support-step3-release-path.md ("Not built") and support-step3-r2-plan.md (Follow-ups); r1 (#784) and r2 (#785) are live and byte-checked. Prior Ruling Check (task 33): PASS, Tier 4, 0184 §3 and §6. Area config/releases (task 3). The ticket's thread is site-side and was not readable here; scope is taken from the records above.

## Scope
- IN: (a) `Releases::pages()` no longer falls back to `/` and `/faq.php` for API-only releases, so one transient timeout can't pause an unrelated release (the release #784 pause); (b) a tick retries a "couldn't check" release (`checks_ok` null) with back-off, never counted as a failure; (c) `ReleaseEnv::slots()` used by the audit's dispatch (AuditClock) to bound looks; (d) a Permissions row for `releases.direct_upload` (default founder).
- OUT: new gates, the direct-upload library's removed code step (Founder ruling 2026-12-18), anything on the Founder's live site actions (R7).

## Done when
1. An API-only release's page check reads only the pages its files name; a timeout on `/` or `/faq.php` can't pause it.
2. A staged release with `checks_ok` null is re-checked by a tick, at most 3 times, back-off 3 s then 9 s then longer; still failing leaves it staged with `AlertEscalate::envAlert`; never `selfWithdraw`.
3. AuditClock calls `ReleaseEnv::slots()` before a look and skips it when under 10 free connections.
4. `Access::can('releases.direct_upload')` is founder through a Permissions row, not the default.
5. Named tests, each failing before the change: extend `tools/support-step3-tests/gate.php` (pages fallback, retry tick, slots skip, permission row); `test_package_gate.py` and page.php/page.mjs still pass.
6. FAQ entry under `app/ui/faq/` if a visitor-visible word changes (checked; likely none); one release, live and byte-checked.

## Integration map
app/lib/Releases.php (`pages`, `checks`); app/lib/ReleaseEnv.php (`slots`); app/lib/AlertEscalate.php (`envAlert`, read only); app/lib/AuditClock.php; app/lib/Scheduler.php (`JOBS`/`AUTO` for the retry tick, or the existing release tick if one fits); app/lib/Permissions seed migration (safe twice, R11/R34); tools/support-step3-tests/gate.php; releases/inbox zip via send.py with `ticket` 1, release.json `scope`, `tests`, `evidence`.

## Claims
Taken by the builder with `checkout.py claim --change` before writing: Releases.php::pages,checks; ReleaseEnv.php::slots; AuditClock.php; Scheduler.php (JOBS/AUTO); the Permissions migration (add). Checked `checkout.py list` 2026-12-23: only lost-calls-2263 (SupportRun::sweep) is live; no overlap.

## Order and size
One builder, one release, under 200k context: tests first, then pages(), retry tick, slots, permission row, send.py. R5: ticks the release-path gate of the Launch Checklist (a live harm: unrelated releases pausing). If it doesn't fit, split: pages() first.
