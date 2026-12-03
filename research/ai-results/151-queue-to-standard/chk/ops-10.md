[
{"id": 191, "ok": true, "rule": null, "fix": null},
{"id": 192, "ok": false, "rule": "R6 (split missed): the scheduler audit covers 53 timed jobs and is too big for one release; the proposal names no split_into.", "fix": "split_into: one release per job group (internal event-driven jobs first, then outside-service jobs), each sized to finish under 200k context, with the audit list as the first step."},
{"id": 193, "ok": false, "rule": "Park of a ticket Jason ruled on (standard.md §7, R20: his stated direction is the ruling; no park of a Founder-ruled ticket).", "fix": "action: not park. Keep it open, record Jason's 2026-12-03 ruling as the decision cited, fill goal and decision, and route its mockup and design approval per §8."},
{"id": 195, "ok": false, "rule": "Park of a ticket Jason ruled on (standard.md §7, R20).", "fix": "action: not park. Keep it open with goal and decision (0166 and Jason's 2026-12-03 words), and set its Tier 4 review for the money territory (§4) before Building."},
{"id": 196, "ok": false, "rule": "Park of a ticket Jason ruled on (standard.md §7, R20).", "fix": "action: not park. Keep it open with goal and decision (Jason's 2026-12-03 ruling), and its design check (§8) before Building."},
{"id": 197, "ok": true, "rule": null, "fix": null},
{"id": 198, "ok": false, "rule": "Park of a ticket Jason ruled on (standard.md §7, R20); the audit also changes many pages, so it needs its mockup before Building (§8).", "fix": "action: not park. Keep it open with goal and decision; split the audit report first, then per-page folds, each with its mockup approved before Building."},
{"id": 199, "ok": true, "rule": null, "fix": null},
{"id": 202, "ok": true, "rule": null, "fix": null},
{"id": 203, "ok": true, "rule": null, "fix": null},
{"id": 205, "ok": false, "rule": "R5 (checklist item not named): gate 1 is only a candidate item in 0181 §2's note, so it cannot be the goal that ticks an item; a ticket with no named item is logged, not built.", "fix": "checklist_item: null until the owning executive names it; action: log, not build; goal: remove the candidate-gate wording until the item is set."},
{"id": 206, "ok": false, "rule": "R5 (live harm must be named): release speed is an order step in the 0181 §3 note, which does not by itself make a live harm.", "fix": "r5_link: none unless a specific live harm is named on the ticket; if none, log it, not build it."},
{"id": 207, "ok": true, "rule": null, "fix": null},
{"id": 208, "ok": true, "rule": null, "fix": null},
{"id": 209, "ok": true, "rule": null, "fix": null}
]