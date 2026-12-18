# Build spec: #2263 r5m: agent routines work the support queue only

## 0. What this spec can and can't say

The sources you gave me are `decisions/0184`, `decisions/0183` and `releases/support-queue-playbooks.json`. **None of them contains the source of `team_tick`, `queue_drain_tick`, `team_audit_tick`, `GaugeTasks` or `QueueDispatch`**, so I can't state what each routine "did" from the code. Every row below marks "What it does today" as one of:

- **Known (cited):** stated in a source I was given.
- **To confirm in step 1:** the file read that must confirm it before step 2 begins.

I have not guessed signatures, schedules or table columns. Where a column name is needed, it is a placeholder in `‹ ›` that step 1 fills in from the live file.

## 1. Goal

Every agent routine reads and writes **`support_tickets` and its tasks only**. No routine reads, claims, advances or writes `control_gauge_tasks`. Each routine either has a named support-queue job drawn from the playbooks, or is **paused with a recorded reason and a next step** (0184 §5 note: no dead ends; a pause names its owner and time).

This is an application of 0184 §1 (the development Work queue is converted into the support queue; "nothing is deleted") and §8 ("the old agent pipeline stays off" until the queue is built; agent logic is added one agent at a time).

## 2. Sources cited

| Source | Used for |
|---|---|
| `decisions/0184` §1, §2, §3, §5, §8 | queue, statuses, gates, "no dead ends", pipeline stays off until built, one agent at a time |
| `decisions/0184` §5 note 2026-12-18 (FAILURE-IS-A-TICKET) | a routine failure is a task/escalation on its ticket, or an intake ticket, never a log line alone |
| `decisions/0183` §4.5, §5, §6, §7 | Delayed on capacity, guard rails trip only the offender, claims, escalation |
| `releases/support-queue-playbooks.json` | the support-queue jobs a routine may take (step ids below) |

## 3. Inventory table

"Support-queue job" cites a playbook step id (`<playbook>.<step>`). "Owner" is the role from the playbook roster. Every "does today" cell is **To confirm in step 1** unless a source gives it.

| Routine | What it does today | Touches `control_gauge_tasks`? | Support-queue job (from playbooks) | Verdict |
|---|---|---|---|---|
| `team_tick` | To confirm in step 1 (0182's TeamRunner moves tickets through role steps: `TeamRunner::route`, `teamrunner_step` values `gate`, `tier4-data`, `tier4-eng`, `tier4-money`, `support`, `audit`, `brief`, `billing-check` appear in the playbook owners) | To confirm | Run each ticket's current step to its playbook owner: the sessions with a `teamrunner_step` (e.g. `issue.e1` → `tier4-data`, `issue.e2` → `gate`, `question.d2` → `support`, `billing.d2` → `billing-check`) | **Re-point** to `support_tickets` tasks |
| `queue_drain_tick` | To confirm; 0183 §3 calls dispatch "events, not timers", and 0184 §2 says only code moves a status, so this is the status-move path | To confirm | Pickup and status moves in 0184 §2: Incoming → Diagnosing (`issue.d1`…`d3` are code steps), Diagnosing → Evaluating on `*.d3`, Resolving → Verifying when all tasks done | **Re-point**; status changes only through the code that writes a thread line (0184 §2) |
| `team_audit_tick` | To confirm; `teamrunner_step: "audit"` is the Operations & Reconciliation Manager, whose steps are `issue.v1`, `report.d2`, `alert.d2`, `*.v1` | To confirm | Verifying (`*.v1`, a code Verify) and Diagnosing for Report/Alert (`report.d2`, `alert.d2`) | **Re-point** |
| `GaugeTasks` | To confirm; the name says it is the `control_gauge_tasks` writer | **Yes, by name** | None. The playbooks contain no gauge-task step | **Pause** (see §5). Its data is migrated, not deleted (0184 §1) |
| `QueueDispatch` | Known: moves tickets and enforces the 12-hour claim lapse (0183 §6 "Live: file claims, the 12-hour lapse (R6, `QueueDispatch`)"); the Critical-state accept (0183 note item 4) | To confirm | Claims as a task (0184 §4): reserve at plan approval, lock at Build start, return at live plus byte check; Critical accept on the state event | **Re-point**; claims move to the support ticket's Claim files task |

## 4. Files and functions to change

Step 1 produces the exact paths. Until then these are the units of change, by routine, not file names:

1. **Each routine's selector.** Replace the read of `control_gauge_tasks` with a read of `support_tickets` (status filter below) and its task rows. Placeholder: `‹support_tasks table›`.
2. **Each routine's writer.** Writes go to the ticket's thread and task rows, through the existing status-moving code. A change of status writes "time, agent, reason" (0184 §2).
3. **A single guard.** One shared function, `‹SupportOnly::assert()›`, called at the top of each routine, that refuses any query touching `control_gauge_tasks`. This is the check that makes the Done-when verifiable (§8). Reuse the existing `TicketGuard` pattern if it fits; confirm by `git grep` in step 1 (R3, 0184 §5 NEW-NEEDS-SEARCH) before declaring a new function.
4. **`GaugeTasks`.** Disabled entry point; class kept, not deleted.

## 5. Per-routine change plan

**`team_tick`.** Select tickets whose status has an open task with a `teamrunner_step`; run that role's step. Failure is a task on the ticket or an escalation, not a log line (0184 §5 FAILURE-IS-A-TICKET). Two failures in a stage escalate one tier (0183 §7).

**`queue_drain_tick`.** Drain `support_tickets` in the 0184 §1 order: Critical first, then highest tier. It must not use a timer as a hold on ready work (0183 §3, R38). A status moves only on its event: `Incoming → Diagnosing` (owner picks up), `Diagnosing → Evaluating` (cause found), `Evaluating → Resolving` (tasks set), `Resolving → Verifying` (all tasks done), `Verifying → Resolved` (pass and a delivered reply, `*.v2`).

**`team_audit_tick`.** Run only the Verifying step and the two audit Diagnosing steps. Environment failure is "couldn't check", never "failed" (0184 §3); it escalates the affected ticket and opens no new one.

**`GaugeTasks`.** Paused. Reason: it operates on the table this ticket removes from the agents, and no playbook step needs it. Recorded on #2263 r5m with:
- **Owner:** Project Manager.
- **Next step:** migrate gauge tasks into `support_tickets` by the migration map (0184 "Order of work" step 4), then delete the routine in its own ticket.
- **Time:** by the migration-map ticket's due date.
This satisfies 0184 §5's "no dead end" rule.

**`QueueDispatch`.** Move claims, the 12-hour lapse and the Critical accept to the support ticket. A Critical ticket may take a reservation but never a lock (0184 §4). Claim clash means Delayed or join the holder's group, never a forced write (0183 §6). A capacity wait stays Delayed within its status and is not a failure (0183 §4.5).

## 6. Data changes

- **No deletion.** `control_gauge_tasks` rows stay; 0184 says "nothing is deleted".
- **No new migration is required** unless step 1 finds `support_tickets` lacks a field the routines need. If so, an idempotent migration, safe to run twice (`CREATE TABLE IF NOT EXISTS` / column-exists check). **Suggest a change to 0184 §1** only if a needed field is not in its field table; do not invent one.
- A row marker `‹agent_paused_at›` on `GaugeTasks`' config is a setting, not a schema change; place it where existing routine on/off flags live (confirm in step 1).

## 7. Step-by-step

1. **Read and cite.** `git grep` `control_gauge_tasks`, `team_tick`, `queue_drain_tick`, `team_audit_tick`, `GaugeTasks`, `QueueDispatch` across the repo and live mirror. Fill the "does today" and "touches gauge" cells. Record the search terms and results on the ticket (NEW-NEEDS-SEARCH).
2. Write the integration map (`handoffs/2263-r5m-map.json`) and pass `map_check.py`.
3. Add the shared guard (reuse if found).
4. Re-point `team_tick`, `queue_drain_tick`, `team_audit_tick`, `QueueDispatch`, in that order, each its own commit.
5. Pause `GaugeTasks`; write the pause record on the ticket.
6. Package, release, byte-check (R10).
7. Verify on live (§8).

## 8. Done-when (each a defined check, 0184 §8 form)

| # | Page/endpoint | Account | Width | Element / data | Expected | Stage |
|---|---|---|---|---|---|---|
| 1 | `‹jobs view›` (the Operations jobs list, `live_read` option `jobs`) | Jason | 1280 | each routine's last-run row | every run's target table is `support_tickets`; none names `control_gauge_tasks` | live, Verifying |
| 2 | query on live DB read-only | CIO (via `live_read`) | n/a | count of reads/writes to `control_gauge_tasks` by the five routines since the release time | 0 | live, Verifying |
| 3 | `GaugeTasks` entry point | n/a | n/a | invocation | refused with the pause reason; row for it on the ticket names owner, next step, time | Build test |
| 4 | a test ticket in `Diagnosing` with an open `gate` task | n/a | n/a | after one `team_tick` | the task ran, a thread line records time, agent, reason | Build test |
| 5 | a Critical ticket entering the queue | n/a | n/a | `QueueDispatch` accept | first call starts on the state event, no timer between | Build test |

Items 1 and 2 need `live_read` tools; confirm `jobs` exists in `check-tools.json` in step 1. If not, item 1 has no tool and is a **No-go at Planning** (0184 §3 note): build it first.

## 9. Tests

- `‹tests/support_only_guard_test.php›`: the guard throws on any statement naming `control_gauge_tasks`.
- One test per re-pointed routine: runs against a fixture `support_tickets` row, asserts the status move and thread line, asserts no gauge query.
- `GaugeTasks` test: refuses and records the pause.
- The chain test (`e2e_chain_test.php`) and zip check pass (0183 §2).

## 10. Risks

1. **The "does today" column is unverified.** Mitigation: step 1 is a gate; no code change starts until it is filled.
2. **Anything still reading gauge tasks** (an admin page, a report) will go stale. Step 1's grep must list every reader, not just the five routines.
3. **Re-pointing before the support queue handles every category** drops work. 0184 §8 names Issue, Request and Question first; the rest wait Pending with a reason until their playbook tasks run.
4. **Pause without a migration** leaves gauge data orphaned. Mitigation: the migration-map ticket is named on the pause record, owner and time attached.
5. **Failure inside a routine** must open or escalate a ticket (0184 §5); a log-only path is refused by `rules_check.py`.

## 11. Gaps

- **Suggest a change to 0184 §1:** it lists the ticket fields but not a *task* table or its columns. If none exists for support tickets, define one by decision before step 4; I have not invented it.
- **Suggest a change to 0183 §3:** it names `team_tick`-style dispatch only as "events, not timers"; it does not say which events start each routine. Step 1 should record the actual trigger per routine, and 0183 amended if it differs.
