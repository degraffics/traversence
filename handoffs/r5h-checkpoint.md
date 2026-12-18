# r5h checkpoint (2026-12-18 ~22:10 UTC), ticket #2263; the CEO's order to stop on the weekly limit

**Done**
- r5h (tickets leave Diagnosing by themselves): release #812, Live, byte-checked (PR #2778 merged; `handoffs/support-step5-r5h/build`, tests `tools/support-step5-tests/r5h.php` 9, r5t 55, r5f 45 on MariaDB). AdrCheck reads a decision "replaced by" itself as standing; an imported ticket's flagged "Confirm category and area" is settled by code with the provisional values on its evidence; `SupportRun::reclaim` (in the sweep) reruns a stopped Diagnosing task by code once.
- Live read after #812 (run 50393846422, support list): TRV-20261218-00001, 00009..00012 (the five Issues) are now Evaluating. NOT Go yet: 00002..00008 (the seven Requests) are still Diagnosing.

**In flight (nothing unpushed)**
- h2 (#2276): `claude/2276-h2-roles`, PR #2776 open, unmerged on the CEO's order: `tools/page-audit/roles_gen.py` writes `releases/roles.json` (42 roles) from the playbooks, TaskCall, TeamRunner and DesignGate (read from the mirror with php); `align.py` reads aliases and `scripts`; tests `tools/rules-tests/test_roles_gen.py`, `test_session_hooks.py` (23 pass). Not registered in `rules-registry.yml` (CI has no mirror checkout). Next on it: merge after the CEO's go, then r5h reads `releases/roles.json` for the session brief.
- Claims on #812's files returned (`checkout.py release`).

**Next**
1. Find why the seven Requests stay in Diagnosing: live-read `support` with `order_id` = a ticket's numeric id (e.g. 3) and `to_log` true, read its Resolution tasks. Earlier read (ticket 3, before r5h): task "Confirm category and area (needs mapping: area, tier)" Working on a call, task "ADR and duplicate check" Blocked (0184 self-replacement). After r5h one of them still holds; likely the Request playbook's own d2 session task ("Understand what is asked", pulled on entering Diagnosing, run by a session that never returns) or a Diagnostic No-go of a different cause. Fix at that cause, test on MariaDB (`mariadbd --datadir=/tmp/mdb --socket=/tmp/mdb/m.sock`, `MYSQL_TEST_DSN='mysql:unix_socket=/tmp/mdb/m.sock;dbname=t'`, site root = mirror `sync-app` with the build overlaid).
2. The old r5h scope (`handoffs/2263-r5h-map.json`: `TaskCall::briefSupport`, a playbook-step brief for `SupportRun::toSession`) is not built; the session task's brief is still the thin one in `SupportRun::toSession`. Reconcile with h2 as the CEO ordered.
3. Then r5e (`SupportIntake::failure`, the system source).

**What the system learned**
- A ticket stuck in a status needs a live read of its own tasks before any fix: the cause of 00001..12 was two things (the register's self-replacement `0184 -> 0184` read as a conflict by AdrCheck; a session call that never returned), neither visible from the code alone.
- `live-read.yml` with `read=support` takes a numeric ticket id in `order_id` for the ticket page (a ticket number string gives the list only).
- Playbook steps are pulled onto a ticket only when it enters Diagnosing (a task event), so tests must add a task first to get the playbook's own steps.
- The Request category's Diagnosing playbook has session-owned steps; code can't settle them, so a Request ticket leaves Diagnosing only when those have a runner (r5h's brief, h2's roles) or a person; the stall is a runner gap, not a rule.
