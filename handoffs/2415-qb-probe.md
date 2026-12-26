# #2415: QuickBooks' sandbox check (behaviour checks), the Build hand-off

Built on the live mirror 065b93c (Sync: 2026-12-25 04:50 UTC; rounds 1 and 2 on 5fead11). Release zip `releases/handover/qb-probe-2415.zip`
(round 3, sha256 `0a741ff6027106e17d7becccf778edaf5c1da4dcfb8212de4c3b338645930c29`; round 2 was `fbc4bd23…`, refused by release-send 21761; round 1 `7c358d3c…`, No-go by the CTO 21662 and Release & QA 21663), its release.json inside. Handed over for
Release & QA's build gate and the CTO's Tier 4 review; release-send.yml sends it by code once every gate is Go. The builder
didn't run send.py and doesn't merge.

## State

- **Built, not live.** Files: `app/lib/QuickBooksPay.php` (guardSandbox, payCallRaw, sandboxToken, authorize, capture, void,
  chargeById, sandboxSaveCard; payCall wraps payCallRaw), `app/lib/QbProbe.php` (new), `app/scripts/qb_probe_tick.php` (new),
  `app/lib/service-defs.php` (quickbooks `keys`, `behaviour_checks`), `app/lib/Operations.php` (KEYS, generated),
  `app/lib/Scheduler.php` (JOBS, AUTO, OUTSIDE, QUIET, NOT_ON_STAGING), `app/lib/Dispatcher.php` (CLASS_OF routine),
  `app/lib/QueueDispatch.php` (record() hands an asking record to QbProbe::onRecord).
- **Claims** (checkout.py, release qb-probe-2415): the functions above; they end when the release is verified live.
- **Test:** `tools/order-tests/qb-probe.php <root>` with its stand-in `tools/order-tests/qb-probe-standin.php`: 87 passed, 0 failed
  (round 1: 63), including the hook end to end through QueueDispatch::record.
- **Round 2 (21662, 21663):** M1 an ask is a question or decision whose body starts with the ask words (QbProbe::ASK), anchored, in
  QueueDispatch::record and QbProbe::asks; M2 verdicts as expected / NOT as expected / inconclusive / measured (step 3 only after 2a
  was captured and with a business 4xx; 4c only for a status neither AUTHORIZED nor CAPTURED; 2b, voids and reads measured); S1
  guardSandbox refuses unless the row read is the sandbox's row 2; S2 the waiting asks under GET_LOCK, the run key before the ask is
  removed; S3 a run left running past 600 s is marked stuck and said on its ticket, read every tick; S4 the error field redacted;
  S5 a stop after the first failed precondition, token, card on file or hold; the caller scan recursive over app/ and website/;
  both sandbox test cards tried in turn, the one held recorded by its last four digits.
- **Round 3 (release-send 21761, chain-test/fails):** not this zip's. The chain check here, with and without the zip, on the
  whole mirror at 065b93c and at 5fead11, three runs: 34/36 steps, the same 7 checks failing both ways, none new. CI's ten
  "new" failures ([scope], then [approve], [plan], [apply] …) are reproduced exactly, with and without the zip, when GitHub
  can't be read: GaugeTasks::adrs reads the decisions list through DocsRepo from api.github.com, so [scope] finds no decision
  and the chain stops. CI's with-zip run lacked GitHub's answer and its without-zip run had it. No app change; the zip's six
  changed files are byte-identical to round 2's, rebuilt on the 04:50 sync.
- **How it is asked on live:** a question or decision record whose body starts with the ask words (QbProbe::ASK), optionally with "for #2372". It refuses, saying
  why, until `QB_SANDBOX_CLIENT_ID`/`QB_SANDBOX_CLIENT_SECRET` are in live's .env and the sandbox company is connected with
  payments (https://traversence.com/admin/config/register#svc-quickbooks, https://traversence.com/admin/backoffice/payments).
- **Open:** Intuit's docs (developer.intuit.com) were unreachable from the build session: the test card (both 4111111111111111 and
  4112344112344113 are tried; the run records which Intuit held), the capture path and the void path are not confirmed against the docs (the release notes say so; the run's raw codes
  measure them). Items 6 and 7 carry URLs, no values (the CFO reads 7). The 0098 evidence note is a docs PR after each run,
  quoting its #2372 record. `tools/order-tests/README.md`'s index doesn't list the new test yet (this PR holds only the
  handover, this note and the test).

## What the system learned

- **A check:** `tools/order-tests/qb-probe.php` holds QuickBooksPay's sandbox-only methods to their refusals (production,
  mock, a host other than sandbox.api.intuit.com, missing QB_SANDBOX_* keys, no sandbox connection or payments scope, a held
  service), to capture:false and a Request-Id on every hold, to no call outside the stand-in, to one run per asking record,
  and to QbProbe being their only caller.
- **A stated assumption it measures:** `app/lib/service-defs.php` 'quickbooks' 'behaviour_checks' names the ten Intuit
  behaviours #2372 rests on; each run posts Intuit's raw answers to the asking ticket and keeps its own entry
  (site_release_settings `qbprobe:run:<record>`), so the assumption is measured, not remembered (R0, playbook principle 11).
- **A lesson (round 2, 21662/21663):** a probe's verdict is only as honest as its rule: a refusal counts only as a business 4xx after
  the step it follows succeeded, and a step with no stated expectation reads "measured", so a wrong endpoint (404) can never read as
  proof; an ask is anchored (the start of a question or decision), so a review quoting the words never starts a run.
- **A finding for the chain check:** `donewhen.chain_compare` runs the chain test twice on the network; a GitHub read that
  answers in one run and not the other (DocsRepo, api.github.com) shows as a zip's new failures. Related: queue move 21617.
- **A decision note:** decisions/0173's note of 2026-12-25 (the CTO's 21649), on its own docs PR.
- **References:** Intuit's "Process a payment" and "Test basic payment requests in Postman" pages (URLs in release.json's
  notes), found by search only; Automation::NOT_PAUSABLE holds quickbooks, so a QuickBooks hold comes only from ServiceHealth.

## The merge deadlock (2026-12-25)

- send.py passed this release on a retry (move 21839), but PR #2899 was not merged: its head moved after the check (21840).
- The move was the system's own land step, not a builder: `tools/pm-task/land.py` pushed "Rebuilt on main for qb-probe-2415.zip: deliveries/README.md regenerated" at 06:35:58Z (head d3fd8513043e, author "PM task call", github-actions). That commit moved the zip to releases/inbox/ (sha 0a741ff6…0c29, unchanged) and added the delivery log.
- The API still served the old head to release-send's check, and release-send then logged "head d3fd8513043e was refused already; waiting for a new push": a deadlock, since no builder push was due.
- Fix: #2448 (the CTO's Tier IV ruling, move 21877). This handoffs-only commit is the one push that lets release-send run again; the gates cite the zip's sha, so they hold.
- What the system learned: a land step that pushes after the send check must not leave the head looking refused; release-send should re-check a head moved by the system's own land step without waiting for a builder.

## Release 2 (2026-12-25): a void after a partial capture
Jason's go (move 22385): steps 5v and 5w record what the sandbox does with a void sent after the $6.00 partial capture, and
whether the capture survives it. The build never sends such a void (the CTO's 22321). Item 7 now cites Intuit's answer (the CFO's 22335).
Zip qb-probe-2415-2.zip (QbProbe.php only), built on Sync 2026-12-25 14:14 UTC; qb-probe.php 89/0; the zip check is clean.
The 0098 evidence note goes in its own docs PR.
What the system learned: a handover PR carries only its pair, handoffs/ and tools/<area>-tests/, so a decision note
for the same work goes in its own PR (release_send.py handover_pair).

## Release 3 (2026-12-25): a second run reuses the kept card
Record 43648 (release 2's first run): 5v, the void after the partial capture, was refused with 400 PMT-6000, and 5w read the charge as still
CAPTURED. The never-void rule stands. The same run stopped at a0, with 409 PMT-4009 "Card already exists" (incident 22618).
Release 3 takes the card id Intuit names and goes on (QbProbe::existingCard). The stand-in now answers the same way, and the test runs a
second ask in a row. qb-probe.php gives 93 passed, 0 failed. Zip qb-probe-2415-3.zip, built on Sync 16:10 UTC.
What the system learned: a check against an outside sandbox has to run again cleanly on its own leftovers (here, a saved card), and its
stand-in has to keep that state too.
