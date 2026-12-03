# Design before build, with the specialists (ticket #189, queue move 25)

Jason, 2026-12-03, through the CEO: "Design before build. this should include the agent specialists that ensure the site
design is being built right, not just UI/UX." The CEO's recorded decisions: the Editor joins for content, legibility and
readability (move 27); sign-off is the specialists' and the PM's, never Jason's (move 29); the UI/UX designer crafts the
mockups, the Builder builds to them (move 30). Built by the Design-gate Builder (session_01CXLi5m7Hf5kGC9q9DnCuXJ).

| Part | What | Where | State |
|---|---|---|---|
| a | The design gate: a page-changing Work ticket can't leave Planning until the UI/UX designer's mockup at 1280 and 390, each named specialist's pass and the PM's approval are recorded (`DesignGate`, asked by `GaugeTasks::gate`, so a person's move and `QueueDispatch::scope` alike); sessions record with `queue.py design`; the ticket page's **Design review** | `a/build/` (design-gate.zip), `tools/design-gate-tests/gate.php` (28 checks), `tools/queue-dispatch-tests/dispatch.php` (51, two tickets reworded to change no page) | built, waits for #394 (staging-tables.php in flight) |
| b | The design rules as code in every look (`tools/page-audit/design-rules.mjs`) | PR #1859 | look side |
| c | Done-when checks on staging (`release.json` `"done_when"`) | PR #1859 | look side |
| d | Before-and-after screens at 1280 and 390 (`ba-screens.mjs`, the verdict's `"screens"`); on the release card and the ticket (`Releases::screen`, `app/admin/ba-screens.php`, `wire.py`) | PR #1859; `d/build/` (ba-screens.zip), `tools/design-gate-tests/screens.php` (11) | built, after part a |

Builds on what's set (the ADR manager's check, 2026-12-03): R7's design review before release moves earlier, to the mockup
before Building; 0180 §8's fidelity to the approved mockup and the simplicity veto (15 and 12) apply at the mockup and again
at release (the design rules in code); 0180's note of 2026-12-02 (Planning cites what's set). The hard gate is set by 0180's note
"Jason, 2026-12-03 … design before build, signed off by the specialists" (PR #1864, the ADR manager, from Jason's words (queue move 25; "push the design before build to the next so everything from here on is done right",
2026-12-03) sent to the ADR manager to record as a 0180 note.

Who is named (the PM's rule, `DesignGate::proposed`): the Simplicity Guardian (15), the Editorial Director (12) and the Editor (26) on every page change;
the advocates of the account types its pages serve (guest, member, business owner, Staff Views); the Privacy & 0066 Guards
(25) where it touches private data or nations' land. The PM adds or takes one off with its reason. "Data & Trust Governance"
in the CEO's brief is read as the Privacy & 0066 Guards (25), V12's role for it.

Suggested, not decided (recorded on #189 as "Suggest a change to 0058 §11"): the smallest text 11px; plain words at US
grade 8 or below on public pages. Found: white on Burnished Copper (#C85A17) is 4.26:1, under the brand's own 4.5:1.
