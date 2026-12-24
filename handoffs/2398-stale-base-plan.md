# #2398: a handover is refused only when a later sync really changed one of its files (plan r1)

Ticket #2398 (move 21435; urgent). Builder: session_01CXLi5iHSGbn2Bm9dfmyypJ. Found by #2397's builder and the CTO (moves 21434, 21440).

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

- R10 and package_gate.py's header: refused when a newer sync changed a file the zip carries, **or can't be shown not to have**. Both refusals stay, with their words.
- This is a repair to that rule's code, not a new rule: no Suggest a change.

## The change: one function, `sync_log` in `tools/page-audit/package_gate.py`

On a shallow copy, ask git separately: `git log -1 --until=<base> --format=%ct`. A commit at or before the base in the copy means the listing since the base
is whole. No answer, or a git error, means not complete, so it is still refused. The listing itself, `stale_base()`, every message, the return shape
(`commits, complete`) and the depth in release-send.yml are unchanged. The header's test path, which names a file that doesn't exist, is corrected.

The mirror's history is one straight line (0 merges and 0 out-of-order commit times in the 300-deep copy), so one commit at or before the base proves
nothing between is missing.

## Integration map

| Reads it | Effect |
|---|---|
| `send.py` (`package_gate.problems`, the door), run by release-send.yml's send and land jobs, and sessions | a false refusal goes; true ones stay |
| `test_package_gate.py`, `test_gate_tooling.py`, `test_no_dead_ends.py` | pass a stand-in log or a mirror that isn't there; must pass unchanged |
| #2397 (`refusal_reasons`, plan line on `base-not-provable`) | its replay of move 21431 gives `base-not-provable` today; after this fix that case passes the door, so its test needs a copy that doesn't reach the base. Told to its session |

Files: `tools/page-audit/package_gate.py` (changed), `tools/support-step3-tests/stale_base_test.py` (new), `tools/README.md` (its line), this plan.
Nothing under app/, website/ or trvgo/: no zip, no page, no words people see changed.

## Test: `tools/support-step3-tests/stale_base_test.py`

A small mirror is made with real git, with dated Sync commits, and cloned with `git clone --depth N` over file://. The real `sync_log` runs through `problems()`; nothing stands in for it.

1. Shallow, reaches past the base, later syncs changed other files: goes. Fails on today's code.
2. Shallow, reaches past the base, a later sync changed one of its files: refused, naming it.
3. Shallow, doesn't reach the base, a file no listed sync touched: refused as too shallow.
4. A full copy: goes, and is refused on a changed file, as today.
5. No later sync: goes.
6. The base's own sync, whose commit lands seconds after its minute, isn't a later sync.
7. git fails on the new question: still refused.

Also run: the three suites above, and `sync_log` on the real mirror at depth 300 for the two bases in the table.

## Found beside it, not changed here (for the reviewers)

- A mirror folder that isn't a git checkout, or a failing `git log`, gives an empty list on a copy not marked shallow, so the base check passes. release-send.yml always has a real checkout.
- In a copy that doesn't reach the base, git lists its oldest commit as adding every file, so the refusal can name a file no sync changed. It is refused either way.
- The Next line for "too shallow" says to rebuild the files. #2397 gives that case its own Next.

## Gates and way back

Build is reviewed by the CTO, then Release & QA; Tier 4 is the CTO session's. With no zip, records name the PR's 40-character head sha in the note (`--sha` takes only a zip's sha256), as in #2397's plan.
An ordinary claude/ PR, merged only after every gate and while no release-send run is in progress. Way back: a revert PR; nothing on the live site changes.
Verifying: the next handover sent after a later sync passes the stale-base check, read in releases/queue-moves.json.
