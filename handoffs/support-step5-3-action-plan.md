# Ticket TRV-20261218-00003 (Work #2263): action plan for what is left (task 62, Project Manager, 2026-12-19)

Sources read: `handoffs/support-step5-plan.md`, `-r5i-handoff.md`, `-r5t-handoff.md`, `-r5e-handoff.md`, `handoffs/2263-r5h-map.json`, `releases/support-moves.json` (moves 5, 12, 22, 25), `releases/queue-moves.json` (#2263 moves 20408-20615). Nothing here is new policy: it carries out decisions/0184 §1-§8 and its "Order of work", and the design in `design/support-queue-mockup.html` v3.

## Scope
Ticket ask: the support queue list and ticket page per mockup v3 (fields, nine statuses, badge, folding, phone layout), as releases sized to fit; then the migration map, only after the page exists and on Jason's call.
- **Built and live (per the records above):** r1 engine and tables, r2 list, r3 ticket page, r3b Related, r4a/r4b actions and Respond, r5 clock, r5a-r5g intake/moves/runs, r5i live read, r5t status by activity, #818-#824 follow-ups (time-escalation release, Batch lane).
- **Left to build, in order (Senior CEO move 20549):** (1) #2276 h2 `releases/roles.json` (not in this repo yet); (2) r5h (`briefSupport`, runner of the code-run Diagnostic); (3) r5e (`system` intake source, `SupportIntake::failure`); (4) the small font-size release Jason asked for (390 and 1280); (5) the migration map, after (1)-(4) and on Jason's call.
- **Not in scope:** Assigned ownership by lane (0184 §7), the Claim files task, removing the old Work queue page.

## Done-when (each checked by code, never by the builder)
1. r5h: tickets 00001-00012 leave Diagnosing by themselves with thread lines as evidence; `TaskCall::briefSupport` builds the brief from the playbook step and passes the role from `roles.json` (read first, current sources as fallback) / `/admin/dashboard/support` at 1280 and 390, `scrollWidth <= 390`. Test: `tools/support-step5-tests/r5h.php`.
2. r5e: a failure on support_tick/intake becomes a task or escalation on its ticket (never a second ticket for one cause) or enters through `SupportIntake::receive` with source `system` (channel System, category Alert/Audit); `releases/support-intake-map.json` and `app/data/` copy byte-equal; its validator test passes; no log-only `error_log` path remains in changed files.
3. Font: body, request and section text one step smaller on the ticket page at 390 and 1280, brand scale kept; before/after renders read as evidence.
4. Every release: live and byte-checked, then `support_verify.py` reads each page its Done-when names at 1280 and 390 and records Go per item; Verify by a session other than its builder.
5. Ticket: all tasks Done with evidence, status derived by code (Resolving, then Verifying on Live), Verify Go, then Resolved. The migration map is opened as its own ticket and Planning step, not built under this one.

## Integration map (where code is touched)
Fixed template per release via `python3 tools/page-audit/map_check.py --template`; existing maps: `handoffs/2263-r5h-map.json` (r5h; must be reconciled with h2 before building: its `path` keeps `SupportRun::toSession`, `TaskCall::briefRules`/`briefFrom`, `SupportIntake::tasksFor`, `support-queue-playbooks.json`; new `TaskCall::briefSupport`; reads `support_tasks`, `support_tickets`). r5e needs a new map `handoffs/2263-r5e-map.json`:
- path: `SupportIntake::failure` (new), `SupportIntake::noGo` (replaced in place), `SupportIntake::receive`, `SupportQueue::apply` (task/escalate events), `Scheduler::JOBS` (unchanged, R35); data: `support_tickets`, `support_tasks`, `support_thread` (write, via engine only); `releases/support-intake-map.json` + `app/data/support-intake-map.json`.
- reuse (R3, nothing dropped): `SupportIntake`, `SupportQueue::ticket`, `ControlLog::add`, `TicketGuard`; failure path: itself a ticket event (FAILURE-IS-A-TICKET).
- 390 Done-when and an R37 PHP 8.0 check on each map; the mirror (`degraffics/traverse-3way-sync`) is read before each file is touched, claims by function through `checkout.py`, one release at a time (R10).

## Risks / needs
- `releases/roles.json` is absent: h2 must land before r5h (order of move 20549); until then r5h stays held.
- The mirror is not checked out in this session, so the live code was read only through the hand-offs; the builder re-reads the live copy first.
- Usage limit: support runs use the plan, then the Batch lane on the API credit (moves 20613-20614).
