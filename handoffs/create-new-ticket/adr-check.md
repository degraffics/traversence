# ADR manager's check: "Create new ticket" (founder intake), 2026-12-02

Ordered by the CEO (2026-12-02 20:40 UTC) on Jason's direction of ~20:15 UTC; brief `handoffs/create-new-ticket-brief.md`.
Checked against `decisions/`, `faq.md`, CLAUDE.md, the seeds (`handoffs/task-seed-*`) and the live code (mirror efc666e,
plus #382's live `control-console.php`).

**Verdict: open.** No decision, FAQ entry or seeded ticket sets a founder intake, intents, reference uploads or a draft
preview. Ticketed as new. What it builds on, already set (cited, not reinvented):

| Part | Already set: source |
|---|---|
| The form it extends | "Add a task", Jason's four fields of 2026-11-24 (`sync-app/admin/control-console.php::tv_cb_workqueue`; `qadd` in `sync-storage/admin/api.php`; `GaugeTasks::add`) |
| Ticket types and stages | `GaugeTasks::TICKETS`, `STAGES` (0179 Piece 2; `handoffs/piece2-team.md` §3.1, §8) |
| Tiers and the high-risk territories | 0180 §1, §3, §4 (`TeamRunner::tier`, `TERRITORIES`, `TIER5_WORDS`; words alone only flag) |
| A Planning ticket's gate | `GaugeTasks::gate`: goal, Done when, a decision (or none), someone has it |
| Decisions list | `GaugeTasks::decisions()` (DocsRepo, else `app/data/decisions-index.php`) |
| Active claims | `Checkouts::now()` (0161 §10) |
| Uploads | 0127 (R31): tv-upload.js → upload.php → Uploads.php, a new target in upload-targets.php |
| No gate, no build | 0181 §1, §2 (R5): a New idea names its gate or is logged |
| Every action a task, Undo, no dead end, no browser dialogs | R23, R24, R26 |

Gaps, with the suggestion built (flagged, not decided anywhere else):
- The four intents' names are Jason's words (the CEO's order): ADR / Vision / Rules; New Ideas; Fixing or Finding Issues;
  Asking for a Report. Each maps onto a Work ticket with a starting area and tier: Suggest a change to 0179 (Piece 2): none.
- An ADR / Vision / Rules ticket from the Founder starts at Tier 5 (0180 §3: a change to the rules is a Founder ruling; R20: his
  stated direction is the ruling).
