# #2067 r2g: the plan step on an Audit ticket, and a Done when the staging gate can check (hand-off, 2026-12-17)

Ticket #2067 (Builder). Tools only: no site release. Tests: `tools/pm-run/test_audit_plan_2067.py` (10), the rest of
`tools/pm-run/` (36) and `tools/piece3-tests/donewhen-2067.test.mjs` pass.

## (1) #684: goal and Done when refused at Found
- **Cause.** #684 is an **Audit** ticket. `GaugeTasks::STAGES['audit']` is Found → Diagnosing → Confirmed → "the ticket it
  opens"; an Audit ticket has no Planning, and `GaugeTasks::move` refuses `planning` on it ("isn't one of an audit ticket's
  stages"). So "move it to Planning first" can't be done. queue.py refused goal and done-when locally (`ticket.py`: only
  Planning, Building, Implementation), while `plan` and `record` (any stage) went through (moves 15628-15629). With a scope and a
  "planned" record, the next triage would have *delivered* #684, and send.py refuses a release on a ticket at Found.
- **Fix.**
  - `triage.py`: `is_audit(t)` (QueueRead's `ticket`, else its stage). `do_groups` never delivers an Audit ticket; it always goes
    to its plan step ("an Audit ticket: its plan opens its Work ticket"). `plan_groups` plans Audit tickets in their own group
    (`audit: true`). `plan_brief` marks each Audit ticket and says to use `open-work`. `KEEP_FIELDS` keeps `ticket`.
  - `pm-run.yml`: a plan group with an Audit ticket takes the `agent` route when `batch` comes back (the site's scope call writes
    fields, it doesn't open tickets).
  - `queue.py open-work <audit id> --goal --done-when --scope [--what] [--brief] [--live-only]`: one commit with (a) the Work ticket,
    new at Planning ("Fix: <what>", `GaugeTasks::auditConfirm`'s title), with its goal, Done when, scope and the "PM plan (#2035):
    planned — opened from Audit #N" record, `replaces` the Audit ticket; (b) the Audit ticket withdrawn and its Work ticket named.
    (b) is there because `QueueReview::replaceInto` keeps a ticket whose plan is already set ("in the draft loop"), which #684's is.
    When (a) consolidated it, the site refuses (b) as already closed.
  - `queue.py goal|done-when` on an Audit ticket: refused, and the message names the `open-work` command.
- **#684 now.** Its question (move 15630) is answered on the ticket. The next deliver run's plan step opens its Work ticket with
  the goal and Done when.

## (2) A Done when written the way the staging gate reads it (decisions/0183 §2; #2067 r2f's "Next")
- `donewhen.plan_check` / `plan_problem` read a Done when the way the gate will. A clause is staging-checkable when it names a page by
  path with the words it shows in quotes, or names "<name>-test passes". At planning the test doesn't have to exist yet: the
  builder writes it.
- `queue.py done-when` and `open-work` refuse a Done when that has no staging-checkable clause, unless
  `--live-only "<why>"` is given. pm-run's partial-delivery rewrite passes `--live-only`, because it keeps the Done when as planned.
- The plan brief now asks for each clause as `/admin/<module>/<section> shows '<words>'` (or a public path) or
  `<name>-test passes`. Live-only clauses stay as written.
- Tested on #673's Done when: 6 items, none staging-checkable, refused. The same Done when rewritten in that form gives 3
  staging checks and 1 live clause.

## What the system learned
- A ticket's **type** decides which moves fit it. The plan step treated every Do ticket as a Work ticket, and the Audit ticket's
  refusal turned into a question nobody owns. The type now goes with the ticket into triage, and the command for that type
  (`open-work`) is named in the brief and in the refusal.
- A step that writes part of a plan and has the rest refused leaves a ticket that looks planned but isn't (#684 had scope and
  "planned" but no goal). The delivery check should follow the stage model, not the records.
- The staging gate's form is now applied where a Done when is written. Before, only send.py checked it, after the work was built.
