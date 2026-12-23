# Ticket TRV-20261218-00012 plan: a verify that can't read its page, or a question already answered, isn't run again until something changes (PM, task #47, 2026-12-23)

Prior Ruling Check (task 37): already set, not new (handoffs/2067-r6g-repeat-gate.md, 2067-r6h-gap-parks-verify.md). Build brief (build-requests.json, #2160): don't rebuild; write the test; fix only what it shows wrong.

## Scope
- IN: `tools/pm-run-tests/verify-repeat-gate-2160-test.py` (exists, 6 tests) run against both sides: gate.py and the site's TaskCall (skippedByGate, liveGap, start() refusal, Corrections::reverify). Fix only a failure it shows.
- OUT: new gates, new decisions, TaskCall's judging step (ticket 11), any change to what r6g/r6h lifted ("Live-read gap closed", edit, plan, release).

## Done when
1. `verify-repeat-gate-2160-test.py` passes 6 of 6 with the sibling traverse-3way-sync checkout present (test_taskcall_records_the_same_gap included).
2. `tools/deciding-pm-tests/r6h_2067_db.php` passes on the live mirror's TaskCall.php (start() refuses a verify while a gap is open, so Corrections::reverify is capped).
3. TaskCall treats an "asked" outcome on a verify as parked, not failed (`skippedByGate`), shown by a test line.
4. If 1-3 pass: ticket goes to Verifying with the test output as evidence, no release. If one fails: one release fixing only that, FAQ entry if visitor-visible, ticket 12 named in release.json.

## Integration map
gate.py (pm-task.yml gate job) -> TaskCall::skippedByGate/liveGap/onVerifyUnread/start (site) -> Corrections::reverify. Read-only unless a test fails.

## Claims
None now (checkout.py list: only lost-calls-2263 on SupportRun::sweep, no overlap). If a fix is needed the builder claims app/lib/TaskCall.php::start,liveGap,skippedByGate (and Corrections::reverify) first.

## Order and size
One session, under 200k: clone sibling checkout, run both tests, then close or fix.
