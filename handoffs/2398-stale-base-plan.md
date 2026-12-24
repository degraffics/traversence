# #2398: a handover is refused only when a later sync really changed one of its files (plan r2)

Ticket #2398 (move 21435; urgent). Builder: session_01CXLi5iHSGbn2Bm9dfmyypJ. Found by #2397's builder and the CTO (moves 21434, 21440).
Reviews of r1: ADR manager Go with conditions (move 21456: A1-A4 here, C1-C4 there); CTO Go with conditions (move 21458: C1-C4). r2 takes them all, each cited where it lands.

## The defect, reproduced (2026-12-24, the real mirror cloned at depth 300)

`package_gate.sync_log(mirror, since)` runs `git log --since=<base>`, which lists only commits after the base. It then calls a shallow copy
complete only if that same list holds a commit at or before the base. That can't be, so `complete` is False on every shallow copy.
`stale_base()` then refuses as soon as one sync is later than the base.

| Base | Later syncs | File asked about | Today | The copy holds a commit before the base |
|---|---|---|---|---|
| Sync 22:30 | 1 (22:37) | one no sync touched | refused, "too shallow" | yes: 1bb47ae, 20:47 |
| Sync 20:00 | 4 | one no sync touched | refused, "too shallow" | yes: e9109d1, 18:34 |

release-send.yml checks the mirror out at depth 300, so every handover meets this once a sync lands after its base.

## What's set, and stays

- A stale base is refused: decisions/0183 §6 and its note 11, 0184 §3 (Package: "newest live base"); R10 says start from the newest live copy (A3).
- A base that can't be shown current is refused too: package_gate.py's header ("or can't be shown not to") and handoffs/support-step3-release-path.md item 4. Both refusals stay, with their words.
- This repairs that rule's code; it is not a new rule, so no Suggest a change (move 21455). Who may fix a misconfigured check: 0180's note of 2026-11-28. Depth 300 is #2383's (moves 21164, 21165) and stays.

## The change: one function, `sync_log` in `tools/page-audit/package_gate.py`

1. On a shallow copy, ask git separately: `git log -1 --until=<base> --format=%ct`. Exit 0 and an answer mean the copy reaches the base, so the listing since it is whole. Anything else means not complete.
2. **Exit codes are read** (C1). If the listing or the shallow question fails, `complete` is False and the commits read so far are still returned, so a partial listing is refused.
3. **The listing runs with `--no-renames` and `-c core.quotePath=false`** (A1, C2). Without them a later sync that moved the zip's file, or changed one with a non-ASCII name, isn't seen under the
   zip's name. The false refusal was hiding both. The real mirror's 300 commits hold neither, so these are guards.
4. A comment beside the query says what it relies on: one straight line of commits, commit times in order (C4). The mirror is that: 300 commits, 0 merges, 0 out of order.

`stale_base()`, every message, the return shape (`commits, complete`) and release-send.yml are unchanged. The header's test path, which names a file that doesn't exist, is corrected.

## Integration map

| Reads it | Effect |
|---|---|
| `send.py` (`package_gate.problems`, the door), run by release-send.yml's send and land jobs, and sessions | a false refusal goes; true ones stay |
| `release_send.py` (runs send.py, publishes the headline), `next_step.py` (the "stale base" step) | unchanged: same words, same prefix |
| `pm-task.yml`, `pm-run.yml` (mirror depth 1) | base = the copy's only sync: no later sync, so it goes, as today; an older base: refused, as today |
| `test_package_gate.py`, `test_gate_tooling.py`, `test_no_dead_ends.py`, `test_checkout_hooks.py`, `release_send_test.py` | pass a stand-in log, or a small or missing mirror; must pass unchanged |
| #2397 (`refusal_reasons`, plan line on `base-not-provable`) | its replay of move 21431 gives `base-not-provable` today; after this fix that case passes the door, so its test needs a copy that doesn't reach the base. Agreed with its session: #2398 goes first on package_gate.py |

No other code calls `sync_log` or `stale_base` (CTO, move 21458).

Files: `tools/page-audit/package_gate.py` (changed), `tools/support-step3-tests/stale_base_test.py` (new), `tools/README.md` (its line), this plan.
Nothing under app/, website/ or trvgo/: no zip, no page, no words people see changed.

## Test: `tools/support-step3-tests/stale_base_test.py`

A small mirror is made with real git, with dated Sync commits, and cloned with `git clone --depth N` over file://. The real `sync_log` runs through `problems()`; no stand-in log.

| # | Case | Expected | On today's code |
|---|---|---|---|
| 1 | reaches past the base; later syncs changed other files | goes | **fails** |
| 2 | reaches past the base; a later sync changed its file | refused, naming it | passes |
| 3 | doesn't reach the base; a file in no listed commit | refused, too shallow | passes |
| 3b | doesn't reach the base; a file in the oldest commit's tree | refused by name (git lists that commit as adding every file) | passes |
| 4 | a full copy: other files, then its file | goes; refused | passes |
| 5 | no later sync, and depth 1 on the base's own sync | goes | passes |
| 6 | the base's own sync, committed seconds after its minute | not a later sync | passes |
| 7 | a later sync moved its file | refused, naming it | refused, as too shallow |
| 8 | a later sync changed a file with a non-ASCII name | refused, naming it | refused, as too shallow |
| 9 | the listing fails after one commit (a stand-in `git` on PATH) | refused | **fails**: a full copy goes |
| 10 | the `--until` question, then the shallow question, fails (same stand-in) | refused | passes |

Four fail on today's code: 1, 7, 8 and 9 (7 and 8 are refused there, but not by name). Only case 1 is the false refusal. 7 to 9 are what fixing case 1 alone would let through, so each is also run once against that partial fix, to show it catches it.

The search behind the new file (A4; 0184 §5): `git grep` for sync_log, stale_base, is-shallow and "too shallow" over tools/ and .github/. The only suite for this check is test_package_gate.py. It isn't extended because the
Done when names `stale_base_test`, #2397 will edit beside it, and that suite is pure (no git); the CTO allows either (move 21440).

Also run: the five suites above, and `sync_log` on the real mirror at depth 300 for the two bases in the table.

## Found beside it, on its own ticket

"The stale-base check passes when it can't read the mirror or the note's sync time isn't real" (opened by this builder): a mirror that isn't a checkout or reads nothing, a base time that names no real sync, a later
commit that isn't a Sync, a second sync in the base's own minute, and the refusal's "--depth=200" (A2, CTO's item 1). Refusing "nothing read" here would refuse every depth-1 mirror on its own base, so it needs its own design.

Left alone: 3b's refusal can name a file no sync changed (refused either way), and the Next line for "too shallow" (#2397's).

## Gates and way back

1. Planning: ADR manager (21455, 21456), CTO (21458), then **the PM's structured Planning Go**.
2. Design: nothing people see changes (no page, no words). Proposed: the PM confirms and the ticket records `design notpage` with that reason (A4).
3. Build: the CTO's review, a plain decision. Then Release & QA's **structured build gate**, which also checks the PR's paths. zipcheck.py reads a zip, and there is none here.
4. Tier 4: the CTO session (session_01CXLi5hT79qEYe9Kewj454P).
5. With no zip, each record names the PR's 40-character head sha in its note, since `--sha` takes only a zip's sha256 (precedents: moves 21224, 21245). release-send doesn't gate a PR with no zip, so the merge waits on these records by hand.

The merge: an ordinary claude/ PR, pinned to the reviewed head, after every gate and while no release-send run is in progress. If it is blocked, the builder stops and tells the session manager (B1, move 21470); never routed around.
Way back: a revert PR; nothing on the live site changes. Verifying: the next handover sent after a later sync passes the stale-base check, read in releases/queue-moves.json.
