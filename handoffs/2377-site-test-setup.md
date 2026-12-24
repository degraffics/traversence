# #2377: one site test setup (queue move 20815): handoff

Builders: session_01CXLi5k1GUx9WJVs2X7D5AR (first build, stopped at Planning), then session_01CXLi5hTr4T5kJNuywjZQ3B (2026-12-24, gates through Live).

## State: in main, live
- **Repo change: in main.** PR #2869 (b25c9698c). Its CI run 51636314373 passed, and run 51640628345 passed again on main after #844.
  - `.github/actions/site-test-setup`: the mirror as site/app, site/website and site/trvgo (real dirs, `cp -a`), with MariaDB 10.11, Chromium and pytest.
  - Used by support-task (14-min step timeout), support-live-read, live-read, pm-task, pm-run deliver and beforeafter.
  - `tools/page-audit/workflow_setup.py`: the guard (+ tests). Its exemptions are `# site-tests: none (<why>)` and `# site-tests: repo-only (<why>)`.
  - `site-test-setup.yml`: runs the guard and the smoke test (ticket 2's page.php 31, gate.php 102 and page.mjs 46 in the setup).
  - support_verify's shared proof: whole words, at least 3.
  - donewhen `test_env`: SITE_APP and SITE_ROOT point at the layover.
- **Site release 1, `support-verify-by-code-2377` (#844): live and byte-checked.**
  - Covers PR #2871, `handoffs/2377-release/`, and the integration map `handoffs/2377-map.json`.
  - In Verifying, a ticket whose Done-when code reads gets no session verify task. Verify by code goes out once each round, at entry or on the clock's catch-up.
  - The Reply step still loads, and a Go that comes before the reply passes once the reply is delivered.
  - A lost call or one that can't start runs once more. After that, the PM gets one question, one task and an alarm; the alarm clears once a Verify starts again.
  - FAQ 0060 was updated, through the design gate: the Editor, the Editorial Director and the PM.
- **Site release 2, `verify-stop-task-2377` (#846): live and byte-checked.**
  - Covers PR #2876 and `handoffs/2377-release-2/`.
  - The stop task ends by code: Done when a Verify is sent after the question, Withdrawn when the ticket leaves for Resolving, and ended by `after()` when the ticket goes to Resolved or Closed.
- **Done-when** (reworded in move 21105): each item is read by code by test. Items 1, 2 and 4 by `tools/workflow-tests/site_setup_test.py`, item 3 by `tools/support-step5-tests/no_session_verify.php`.
- **Open:** ticket 2's own Verify by code, which starts at its next load/derive event or the clock's catch-up. Not seen by 18:35 UTC.

## Reviews (queue moves)
- Planning: ADR manager 21084 → 21103 → 21107 Go; CTO 21089 → 21104 → 21108 Go; PM Go 21110.
- Design: mockup 21111; Editor 21114 → 21116 → 21119 pass; Editorial Director 21113 → 21117 → 21120 pass; PM approval 21122.
- Build: CTO 21121 → 21124 Go, then after send 21138 → 21142 Go; Release & QA 21127 Go, then post-send 21167 No-go.
- Release 2: CTO 21170 → 21173 Go; Release & QA 21186 Go.

## What the system learned
- **The Reply step:** skipping a playbook step must count it as met for the steps that depend on it. Otherwise the Reply step (`.v2` depends on `.v1`) never loads, and the ticket stays stuck in Verifying.
- **Event order:** a Go can arrive before the reply is delivered. Every pass needs a path that is retried on the later event, here the reply task's done event.
- **Lost calls:** a session task's call was retried by `lostCalls`. Replacing it with code means the code's own call needs the same lost-call rule.
- **A failure on a ticket:** it is a task on that ticket, never a new System ticket (0184 §5). The task must end by code once its cause is gone, including on moves `derive` doesn't handle (Resolved and Closed go through `after()`).
- **The door has its own checks.** send.py refuses a release with a missing integration map, an alarm without a ticket event, or a public page in the map. Run `map_check` and `rules_check` before the reviews, not after.
- **Shared test database:** tests that DROP their tables clash on a shared database. Give each reviewer or builder its own, e.g. `lv_<role>`.
- **Symlinked test roots:** a root that is a symlink lets copy-based tests (b1, b2 and api's `cp -r`) write stubs into the real mirror. Use real copies only.
- **Hard links:** a hard-linked site copy (`cp -al`) ties the tests to the mirror. Use `cp -a`.
