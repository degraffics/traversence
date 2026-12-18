# Build spec: #2276 h2, `releases/roles.json` generated from the four sources

Ticket #2276 (moves 20507, 20505). Follow-on: #2263 r5h.
Checklist link (R5): it removes the hand-kept second copy of role rules that lets sessions drift from the site's agents (R0: sessions mirror the agents). If no checklist item or live harm can be named on the ticket, R5 says log it, not build it. State which before starting.

Sources read: `handoffs/roles-h2-mapping-2276.md`, `handoffs/2263-r5h-map.json`, `CLAUDE.md`. Nothing below sets a value those sources already set. Where they are silent, it is flagged.

## 1. Goal

One generated file, `releases/roles.json`, holds each role's parameters (tier, tools and scripts, areas, budget, outputs, escalation), each carrying the source it came from. `align.role_params` already reads it (h1, PR #2753/#2755). A check fails when any source moves and the file does not. The follow-on makes r5h's session start use the same file.

R3 (reuse): `tools/page-audit/rules_gen.py` is the model for the generator. `align.role_params`, `align.GENERIC` and `align.role_of` already exist. `rules_drift.py` and `rules-registry.yml` already exist. `map_check.py` and `has_function` already read the mirror. The only new script is `roles_gen.py`.

## 2. Files and functions to change

| File | Change |
|---|---|
| `tools/page-audit/roles_gen.py` | **New.** `build(root, mirror)` returns the full dict. `write(path)` writes it. `--check` exits 1 if `releases/roles.json` differs from `build()`. `--mirror PATH` as in `map_check.py`. |
| `releases/roles.json` | **New, generated, never hand-edited.** Shape below. |
| `tools/session-hooks/align.py` | `role_params` also returns `scripts` (allowed script names). `pre` honours `tools` plus `scripts`: for a `python3` command, the second word must be in `scripts`, or match a generic gated path. Outside `python3`, the first word must be in `tools`. |
| `tools/page-audit/rules-registry.yml` | Register `roles_gen --check` beside `rules_drift.py`. |
| `tools/rules-tests/test_roles_gen.py` | **New.** See §5. |
| `app/lib/TaskCall.php` (live, via mirror) | Per source 4 of the map, read role rules, kind budget and verdict from `roles.json` instead of keeping separate constants. Done in r5h, not in this release (§7). |
| `app/lib/SupportRun.php:toSession` (live) | Sets `QUEUE_ROLE` from the task owner (§7). |

The playbook steps and DesignGate are read-only sources here: h2 changes none of them. "Read it first" is satisfied by the generator reading them and `align.py` reading the output, plus the r5h follow-on for TaskCall. If you intended the live PHP classes to read `roles.json` in this release, that is a change to **their** code, which lives on the server and is not in this repo. Flagged in §8.

## 3. Output shape

Keys follow what `align.GENERIC` already reads:

```json
{
  "generated_from": {"playbooks": "<sha>", "mirror": "<commit>"},
  "roles": {
    "<roster name>": {
      "number": 8,
      "aliases": ["project-manager"],
      "tier": 3,
      "tools": ["python3", "git", "gh"],
      "scripts": ["queue.py", "ticket.py"],
      "areas": ["decisions/", "territories..."],
      "budget": {"turns": null, "minutes": null, "usd": null},
      "outputs": ["..."],
      "escalation": "Tier 5 -> CEO -> Decision Brief",
      "sources": {"roster": "...", "taskcall": "...", "teamrunner": "...", "designgate": "..."}
    }
  }
}
```

Unknown values are `null`, never a guess. `align.role_params` already treats `null` as "generic gate".

## 4. Step-by-step changes

1. **Key by roster name** (map gap 1). Read `releases/support-queue-playbooks.json` `roster`; the roster name is the key. TeamRunner and DesignGate slugs are `aliases`. The slug-to-name pairs the map states are Project Manager, `project-manager` and UI/UX designer (27), `ux-prototyper`. For other slugs, derive nothing: if a slug has no roster match, write it under `unmapped` in the file and print it. Do not invent the pairing.
2. **From the playbook** (`steps[].owner`, `action`, `tool`, `output`, `time`, `on_no_go`, `on_time_exceeded`): collect, per role, `tools` and `scripts` from `tool.ref` of owned steps, `outputs` from `output.fields/go_no_go/evidence`, `escalation` from `on_time_exceeded` and `on_no_go`, and `budget.minutes` from `time` for the role's priority-keyed entry. Always add the generic gated tools (`python3 tools/page-audit/*`, `git`, `gh`) as the map says.
3. **From the mirror** (`sync-app/lib/`): regex the constant blocks, as `has_function` does, for `TaskCall::KINDS`, `TaskCall::VERDICT`, `TeamRunner::STEPS/STEP_AT/CEILINGS/TERRITORIES/TIER5_WORDS/STEP_COST_MICROS/STEP_AI` and `DesignGate::ROLES/KINDS`. Prefer `app/data/rules.json` via `briefRules()` where the map says it is preferred.
4. **Budget per kind, not per role** (gap 3). Store the entry for the kind the role runs: turns, minutes and dollars from `KINDS`. Mark turns and dollars as parameters only. The hook can enforce time (Stop), not turns or dollars (the harness owns them). Add no check for them.
5. **Tier 5** (gap 5): `escalation` for every role ends at the CEO route from `TIER5_WORDS` and `VERDICT`. Write no new route.
6. **Refuse, do not partial-write** (gap 6): if the mirror is unreadable or a constant block is not found, exit non-zero, print which source and why, and leave the existing file untouched.
7. **Determinism**: sort keys, stable list order, no timestamps in the body (put `generated_from` shas only), so `--check` compares bytes.
8. `align.pre`: add the script-name check from §2. Roles absent from the file keep `GENERIC` behaviour (h1 contract).
9. Register `roles_gen --check` in `rules-registry.yml`.

## 5. Tests (`tools/rules-tests/test_roles_gen.py`)

- The Project Manager (named by all four sources) yields: tier from the roster and 0184 §2, tools/scripts from owned playbook steps, areas from `TERRITORIES`, budget from `KINDS`, outputs from step output and `VERDICT`, and all four entries in `sources`.
- A role absent from one source records `null` for that parameter and a note naming the source. No guessed value.
- `--check` passes on a clean build, and exits 1 after each of these mutations on a fixture copy: a playbook step's `tool`, a `TaskCall::KINDS` row, a `TeamRunner::TERRITORIES` entry, a `DesignGate::ROLES` entry. The failure names the source file that moved.
- `align.pre`: a `python3 queue.py` call is allowed for a role listing `queue.py`; `python3 send.py` is blocked for the same role; a role absent from the file behaves as `GENERIC`.
- Unreadable mirror: exit non-zero and `roles.json` byte-unchanged.
- Running the generator twice yields identical bytes (safe twice).

## 6. Data changes

None to the database. Repo-only. `releases/roles.json` is new and generated, so there is no migration (R11 does not apply).

## 7. Follow-on: #2263 r5h reads the same file

Per `handoffs/2263-r5h-map.json` (reuse `SupportRun::toSession`, `TaskCall::briefFrom/briefRules`, `SupportIntake::tasksFor`; new `TaskCall::briefSupport`; one test `tools/support-step5-tests/r5h.php`):

1. `SupportRun::toSession` sets `QUEUE_ROLE` to the task owner's roster name from the task's owner (`support_tasks`, read only). Until it does, every session is generic (map gap 4).
2. `TaskCall::briefSupport` reads the role entry (tools, areas, budget, outputs, escalation) from `roles.json` shipped with the app, not from its own constants. This is move 20507 point 3.
3. Done-when stays as in the r5h map: `/admin/dashboard/support/3`, executive account, 1280 wide, a session task's call lists the step's inputs, tool, output fields, time for the ticket's priority and `on_no_go`, with ticket number, subject, request and Done-when. Add to that test that `QUEUE_ROLE` equals the task owner's role.
4. Ship `roles.json` with the app: it must be in the r5h zip (R10). This is a repo-to-live file move, so claim it with `checkout.py` and start from the newest live copy.

## 8. Done-when (checked by code)

1. `python3 tools/page-audit/roles_gen.py --check --mirror <mirror>` exits 0 on `main`.
2. `python3 -m pytest tools/rules-tests/test_roles_gen.py` passes, including every mutation case in §5.
3. `rules-registry.yml` lists `roles_gen --check`, and the registry run (`rules_drift.py`) reports no drift.
4. With `QUEUE_ROLE` set to a role in the file, `align.pre` blocks a script not in `scripts`. With it unset, behaviour is unchanged from h1.
5. r5h: `tools/support-step5-tests/r5h.php` passes against `/admin/dashboard/support/3` as above, and a session started from a support task has `QUEUE_ROLE` set from the owner.

## 9. Risks and gaps

- **`align.pre` checks only the first word** (map gap 2), so `queue.py` versus `send.py` cannot be told apart today. The `scripts` field and the one-line `pre` change in §2 fix this. Test it, because a wrong match silently blocks or allows a tool.
- **Regex over PHP constants is brittle.** If a constant is reformatted, the generator must fail loudly (step 6), never return empty. Add one fixture per constant block.
- **Vocabulary mapping is incomplete.** The map gives two slug-to-name pairs. The five V12 roles have no roster number, and the 42 planned agents have no code. Their entries start from the roster alone, with `null` elsewhere (as the map says). Do not fill them from the planned steps in `handoffs/team-agents-rules.md`.
- **Live PHP is not in this repo.** The generator reads the mirror (`--mirror`); run it against a current mirror, and re-run `--check` after each live release.
- **Budget enforcement is partial** (gap 3): time only. Do not describe turns or dollars as enforced.
- **R3 and R5 conditions to record on the ticket**: the ADR manager's "already set" check (R20) on moves 20507 and 20505 before building, citing 0184 §2 and §7 for tier and escalation, and the R5 checklist item or live harm named above.
- **Suggest a change to decisions/0182 §2.2**: it should name the support-ticket brief that `TaskCall::briefSupport` builds, as the r5h map already suggests. This is not applied as decided.
- **Suggest a change to decisions/0184**: add `releases/roles.json` as the single generated home of role parameters, so the site's agents and sessions cite one source. This is not applied as decided.
- **Where this stops (R4, R20):** the work is autonomous within the tickets named. Nothing here reaches Jason: no new money, no Tier 5 route, no change to a high-risk territory's rules.
