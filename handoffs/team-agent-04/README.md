# Agent 04: IT Manager (11), the triage step

Ticket: "Agent online 04 (wave 1): IT Manager (11)". From the earlier draft `research/ai-results/ready/team-it-manager-11`
(written before the rules release), ported by hand onto agent 03's file. It matches its row (04).

- New `app/lib/ItManager.php`; `app/lib/TeamRunner.php`: `BUILT`, `applies()`, `run()`, `accept()` (each calls ItManager).
- `app/ui/faq.md`: one staff entry. Tests: `built-keeps.php` 6; `it-manager-tests.php`; `STAGING=1 php tools/team-tests/it-manager-db.php <root>` 14.
- Send only after agent 03 has its before look; rebuild on the live copy if 03 is live and synced by then.
