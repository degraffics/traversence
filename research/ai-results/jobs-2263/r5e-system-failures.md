# Build spec: #2263 r5e, `SupportIntake::failure` and the `system` source

**Ticket:** #2263 (Support queue, step 5). **Governed by:** 0184 §3 (an environment alert escalates the ticket it affects and opens no new one), 0184 §5 note (FAILURE-IS-A-TICKET, from #2276), 0184 §1 (intake needs category and area; the Alert category), 0184 §2 (statuses, Escalated). **Playbook for a failure with no ticket:** `alert` in `releases/support-queue-playbooks.json`.

**Sources I was given:** `decisions/0184`, `handoffs/support-step5-r5t-handoff.md`, `releases/support-queue-playbooks.json`.
**Sources I was not given, so nothing below is invented about them:** `SupportIntake.php`, `SupportRun.php`, `SupportQueue.php`, `handoffs/failure-inventory-2276.md`, `handoffs/2263-r5h-map.json`, `tools/page-audit/rules_check.py`. Every place that needs them is marked **READ FIRST** or **GAP**.

---

## 1. Goal

A failure is never a log line alone (0184 §5 note, FAILURE-IS-A-TICKET). Add one door for code that fails:

`SupportIntake::failure(array $f)`

- **A ticket is affected** (the failure names one): add an escalation or a task on that ticket. Never a new ticket (0184 §3; the note's "on an existing ticket a failure is a task or an escalation, never a new ticket").
- **No ticket is affected:** open one through intake, `SupportIntake::receive('system', …)`, Channel System, Category Alert, so the `alert` playbook runs it.
- Repeat failures of one cause fold into the open ticket (one open ticket per cause).
- Every outcome writes a thread line (0184 §2) and carries a next step with an owner and a time (0184 §5 note, no dead ends).

Done in this ticket: the function, the `system` source, the dedupe key, tests, and the conversion order for the failure sites. The actual conversion of each site is a separate ticket per site (see §6), as the 0184 §5 note says ("each its own ticket").

## 2. Files and functions to change

| File | Change |
|---|---|
| `app/.../SupportIntake.php` (**READ FIRST**: exact path) | Add `failure()`. Add `'system'` to the source list `receive()` accepts, mapped to Channel **System**, Category **Alert**. |
| `app/.../SupportRun.php` | `noRunner` already uses the `system` source *when its map has it* (r5t handoff). Make that source resolve to the new one. Replace r5t's two silent stops (`SupportIntake::noGo`) with `failure()`. |
| `app/.../SupportQueue.php` | Reuse the existing escalate and addTask moves. Add nothing unless the read shows one is missing. |
| `tests/support-step5-tests/r5e.php`, `test_r5e_*.py` | New (§5). |
| `handoffs/2263-r5e-map.json` | Integration map for `map_check.py` (§4). |

Follow the r5t layout: fixtures under `tools/support-step5-tests/`, MariaDB via `MYSQL_TEST_DSN`, and set `SupportQueue::$follow = false` to walk one engine move at a time (r5t handoff).

### `failure()` contract

```
SupportIntake::failure(array $f): array
```

Input fields (all required except `ticket`, `detail`):

| Field | Meaning |
|---|---|
| `ticket` | Ticket number the failure affects, or null |
| `what` | The check, routine or release step that failed |
| `where` | file:function (code failures) or step id (playbook steps) |
| `kind` | `failed` or `couldnt_check` (0184 §3: an environment failure is "couldn't check", never "failed") |
| `area` | Admin module/section from `app/admin/manifests.php` (0184 §1 needs one) |
| `detail` | Evidence: the error text or raw output |
| `next` | `{action, owner, time}`; refused if missing (0184 §5 note) |

Behaviour:

1. Reject `failure()` if `next` is missing or has no owner or time. It returns the refusal reason and raises on the caller (the 0184 §5 note: a result with no next step is refused).
2. Compute the **cause key**: `sha1(kind|what|where|area)`. Look for an open ticket with that key.
3. If `ticket` is set, or an open ticket matches the key: write the thread line, then escalate it one tier, or add a task if the failure is a step of that ticket's own plan. Return `{mode:'existing', ticket, move}`.
4. Otherwise: `receive('system', [...])` with Category Alert, the area, the cause key, and `detail` as the request. Return `{mode:'opened', ticket}`.
5. Mapping to the playbook's own rule: `couldnt_check` follows `on_couldnt_check` (one retry, then Escalated with the check named); `failed` follows the step's `on_no_go`.
6. `failure()` must never throw back into its caller's failure path. If the write itself fails, fall through to the error log **and** return `{mode:'unrecorded'}` so the caller can escalate. Log-only is the last resort, not the design.

**GAP (flag, not decided):** the cause key's storage. If `tickets` has no column to hold it, a migration is needed. *Suggest a change to 0184 §1: add `cause_key` to the intake fields.* Otherwise store it in the ticket's existing intake payload. Decide after reading the schema; do not invent a column.

## 3. Data changes

Only if READ FIRST shows no place for the cause key:

- Migration `add_tickets_cause_key`, safe twice: add the column only if absent (`information_schema` check), index only if absent. No data rewritten.
- Seed the `system` channel value only if channels are a table; if they are an enum or constant, the enum already lists System (0184 §1), so no change.

No other data changes. No existing ticket is touched.

## 4. Step-by-step changes

1. Read `SupportIntake.php` and `SupportRun.php`. Record where `receive()` lists sources and how `noRunner` calls `system`.
2. Write the integration map `handoffs/2263-r5e-map.json` before code. It carries the path end to end (caller, `failure()`, `receive()`, the queue move, thread line, notify), the data it touches, the tools reused (cited), and the **NEW-NEEDS-SEARCH** record: the `git grep` terms run over `decisions/`, `tools/`, `.github/` and the live mirror for an existing failure-to-ticket path, and what they returned. Run `map_check.py` on it. Do not skip the search: 0184 §5's NEW-NEEDS-SEARCH refuses an item whose kind already exists.
3. Add `'system'` to `receive()` with Channel System, Category Alert. Confirm Diagnosing no longer asks for a channel it cannot get.
4. Implement `failure()` per §2.
5. Point `SupportRun::noRunner` and r5t's two silent stops at it. Keep their current Go/No-go behaviour.
6. Add the tests (§5), then run the r4a and related.php suites. **Expect** their one known failure each (addTaskAll thread-line counts, per the r5t handoff). That failure predates r5e and is not to be "fixed" by loosening a test.
7. Package and send through `send.py`. The zip check runs `rules_check.py`; r5e's own diff must pass it.

## 5. Tests

Named tests in `tools/support-step5-tests/r5e.php`:

- `failure` with a ticket: no new ticket row; one escalation or task; one thread line.
- `failure` with no ticket: exactly one new ticket, Channel System, Category Alert, area set.
- Same cause twice: still one open ticket; the second call adds a thread line only.
- Different cause, same area: a second ticket.
- `couldnt_check`: retried once, then Escalated with the check named; never marked `failed`.
- Missing `next`, missing owner, missing time: refused, nothing written.
- Write failure inside `failure()`: returns `unrecorded`, does not throw.
- A step that already ran `noGo` before r5e: now produces a ticket or escalation (a regression guard for r5t's two silent stops).
- `rules_check.py` fixture: a log-only failure path in a test release is refused with file, line, replacement call and the "Next: rework in Build…" text.

## 6. Conversion order for `handoffs/failure-inventory-2276.md`

**I was not given that file, so I cannot list its sites.** The order is the rule, applied once it is read:

1. **Sites that already have a ticket in scope** come first, as the cheapest and safest (an escalation, no new ticket): playbook step failures, then `SupportRun` and `SupportQueue` internals. These touch r5t code and share its tests.
2. **Sites on the money, data and privacy lines** next, because an unseen failure there causes harm (0184 §5 note's own harm list): Billing and correct-data paths, held-names and 0066 checks, release smoke checks.
3. **Release and workflow failures** (send.py, smoke, byte check, ReleaseWatch): these hit Verifying and rollback.
4. **Crawler and ingestion jobs**, then audits and reports.
5. **Low-impact, high-volume sites last**, where folding by cause key matters most.

Within each tier, order by the inventory's own rank (it is "ranked", per 0184). Each site is its own ticket, converted to one `failure()` call, with its own test and its own Done-when. Live code is not refused retroactively (0184 §5 note), so no site is blocked on this order; it is priority only.

## 7. Done-when (checks code can verify)

Form: page or endpoint; account; width; element or data; expected value; stage.

| # | Check | Stage |
|---|---|---|
| 1 | `r5e.php` passes (all §5 cases) | Build test |
| 2 | r4a, related.php, r5t suites pass except their one recorded failure each | Build test |
| 3 | `rules_check.py` on the r5e package: Go | Package |
| 4 | `map_check.py` on `2263-r5e-map.json`: Go, with the NEW-NEEDS-SEARCH record | Planning/Build |
| 5 | On live: trigger a test failure with no ticket as a code-only run; a ticket appears with Channel System, Category Alert, and the Support queue page shows it (page `/admin/support`, Support account, 1280 and 390, row present) | Verifying, live |
| 6 | On live: the same cause triggered twice leaves one open ticket | Verifying, live |

**Gap on item 5:** it needs a way to raise a harmless test failure on live without real harm (R29-style: no real money, no real data). No such tool is named in what I was given. Per 0184 §3 note, a Done-when with no tool to run it is a No-go at Planning, so name that tool before the plan is approved. If none exists, building one is a new tool and is listed in the integration map as built before Design.

## 8. Risks

- **Failure storms.** A failing job could open many tickets. The cause key and a per-key rate limit prevent it; write the limit as a named value, not a number buried in code. **Suggest a change to 0184 §2:** state a ceiling for tickets opened per cause per hour.
- **Recursion.** `failure()` is itself code that can fail. §2 step 6 handles the write failure; test it, since a recursive failure ticket is the worst outcome.
- **Ordering with r5h.** r5h (`handoffs/2263-r5h-map.json`) builds over r5t's `SupportRun.php` and `SupportIntake.php`, and the r5t handoff changed the order: #2276 h2 (`roles.json`) first, then reconcile r5h, then r5e. Do not start r5e's build ahead of that without the senior CEO's say. If h2 changes how `QUEUE_ROLE` and the owner roles resolve, `failure()`'s escalation owner must read from `roles.json`, not a hard-coded role.
- **Tier and owner of a system-opened ticket.** The playbook's `alert` owners are roles; who owns a ticket opened with no sender is not stated in what I was given beyond "Assigned: open" (0184 §1). Do not assign by guess; leave Assigned open and let Incoming's pickup (0184 §2) do it.
- **0184 §3 vs the `alert` playbook.** §3 says an environment alert opens no new ticket; the `alert` playbook handles an alert with no ticket. They are consistent only if `failure()` really checks `ticket` first. That check is the heart of the function and the first test.
- **Stale facts.** The r5t handoff says r5t was not yet Live when written. Confirm r5t's Verify is Go before building on its files.
