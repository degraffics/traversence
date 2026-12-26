# Move 22833's ticket: gate roles and the builder's own gate (handoff)

PR #2974 (https://github.com/degraffics/traversence/pull/2974), branch `claude/gate-role-accepted`. Not merged: the builder's
own merge was refused as undermining oversight (it changes the gate machinery). Release & QA (session_01CXLi5m6NqGBnwvLYRogYX1)
reviews; Jason merges.

## What changed
- `tools/page-audit/gate_roles.py`: `problem(gate, role)`, the one rule for a gate Go's role (build: Release & QA or
  `release-qa`/`release-qa-lead`; tier4: its executive); `builder_problem(gate, maker, moves, ticket)`, a planning, build or
  tier4 gate from the session that recorded the ticket's start.
- `release_send.gates()`: reads `gate_roles.problem`; build joins planning and tier4 in "never the builder's own session".
- `queue.py record --gate`: refuses both at record time, naming the accepted form.
- A gate wait on the PR: #2558 (`session_tell`) landed first and does it; this build's `tell_wait` was dropped in the merge with main.
- Test: `tools/workflow-tests/test_gate_role_accepted.py` (12 OK); `gates_test`'s build Go now comes from a separate QA session.

## What the system learned
- A record the tooling accepts but the gate code ignores is a silent wait: the rule lives in one module both read, and is refused
  where it is written.
- A reviewer agent inside the builder's session is still the builder's session: the gate code checks the session id, not the role.
- `refusal_reasons_test.py` has one failure on main already ("a refused handover's record states each reason with no file line"):
  not this change; worth its own ticket.
