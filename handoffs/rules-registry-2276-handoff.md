# Rules registry and checker (#2276): hand-off (2026-12-18)

Done, all in main: PR #2718 (releases/rules.json, claude-docs/rules-enforcement.md, rules_registry.py), #2720 (rules_check.py; send.py runs it after map_check; playbook_check prints the registry's refusals and gaps), #2721 (placement, signed-in live read, R24, R17 as code), #2722 (rules_drift.py and .github/workflows/rules-registry.yml), #2723 (NO-DEAD-END: dead-end check on playbooks and the action catalogue; `Next:` on every gate refusal, next_step.py). Tests: `tools/rules-tests/` (53). 53 rules: 17 enforced by code or a required citation, 36 gaps. The inventory is generated: `python3 tools/page-audit/rules_registry.py --inventory`.

## The 36 gaps, worst harm first, and what converts next
Order is releases/rules.json `harm_rank`; the full list with reasons is claude-docs/rules-enforcement.md.

Convert next, in this order (each a code check in `rules_check.CHECKS`, named in check-tools.json "checks", with a test):
1. **R33 / D0066 (ranks 2-3), tribal land.** A package check: a changed file that reads `landmarks` or place rows with a raw SELECT, not `Landmarks::visibleSql()` / `visible()`, is refused. Grep the zip's PHP like package_gate's runtime-read lint.
2. **R29 (4), money.** Refuse a zip whose code calls the QuickBooks charge, invoice or payment functions outside `QuickBooksPay::guardReal()` / `testHere()`; same grep method.
3. **R11 / R34 (5-6), migrations.** Lint every `app/migrations/*.sql` in the zip: no `DELIMITER`, no `IF NOT EXISTS` inside `ALTER TABLE`, an `UPDATE`/`DELETE` needs release.json "data_reason". The add-only and data_reason refusals already exist in send.py, so move them into rules_check and add the Bluehost syntax rules.
4. **AOS-9A (1), department homes.** The placement check ties module to the cited workspace, but not to the department table (master-aos.md §9A). Add a table department -> home workspace to rules.json and require the map to name its department.
5. **R16 (13), FAQ.** A public_page or admin_section zip must carry a file under `app/ui/faq/` (or release.json "no_faq_reason").
6. **R2, R5 (8-9).** R2: a check that the PR's branch is an ancestor of main belongs in the session end (a hand-off check). R5: a ticket field "checklist item or harm" read by `queue.py new`.
7. **R15, R17 rest, R23-R25, R30-R32 (page standards).** Extend design-rules.mjs readings (command strip, data-spell, password box, upload path) as rendered checks, then name them in `checks`.

Leave as memory on purpose: R0, R1, R4, R6, R8, R9, R19, R21 (conduct, not build output).

## What the system learned
- A rule is only enforced when a code check names it. The registry now has one place to see which rules have none, and a test (rules_drift.py, a PR workflow) so a decision or CLAUDE.md edit can't leave it behind.
- The Support queue was placed wrongly because no check tied a section's module to the AOS §8 workspace. `placement` refuses it; the quote must come from that workspace's own line. It cannot judge whether the cited workspace is the right one (rank 1 gap): a person still reads the citation.
- A decision's rules are checked only for quotes and entries, not for meaning. `decisions_no_rule` is how a reader records "no build rule here".
- Every refusal now says what resolves it (`Next:`). The pattern table in next_step.py is the place to add a concrete step when a new refusal is added; the test fails a refusal with none.
- `queue.py take 2276` was refused: a ticket just opened isn't on the site's list for up to an hour (gate-tooling handoff). Nothing is recorded on #2276 yet.
- Existing maps (handoffs/2271-map.json) now fail AOS-8 for having no placement. That is intended; add placement when a release reuses one.
