# #2376: the ADR manager in the Design review (mockup)

The Design review panel on a Work ticket's page (`/admin/config/control`, ticket view: `tv_cb_wq_page` →
`admin/design-review.php` from `DesignGate::lines`), drawn from the real page: the live mirror (`sync-app`) with the build in
`handoffs/design-gate-adr-2376/` laid over it (its updated `DesignGate.php`, with `adrOpen`), on a dg_test bench, the Work
queue's own CSS and `js/tv-ask.js` loaded. Each screen is the whole panel, at 1280 and at 390.

| State | Files | What it shows |
|---|---|---|
| held-adr | `held-adr-1280.png`, `held-adr-390.png` | No ADR check on the ticket: the first row reads "ADR manager: check to come (Planning)"; the ADR manager is listed among the reviewers ("review to come"); the next line reads "Before Building: the ADR manager's check (Planning)." |
| held-adr-waiting | `held-adr-waiting-1280.png`, `held-adr-waiting-390.png` | The site's check handed off to the ADR manager and its question is open: "ADR manager: check waits for its answer (Planning)"; the next line still names the ADR manager's check. |
| adr-done | `adr-done-1280.png`, `adr-done-390.png` | The site's ADR check recorded ("check recorded (Planning)", green) and a mockup recorded; every review still to come, the ADR manager's among them; the next step goes to the UI/UX reviewer. |
| adr-changes | `adr-changes-1280.png`, `adr-changes-390.png` | The ADR manager asked for changes. Its row shows only the open item ("Paying for a business from your own wallet: Suggest a change to 0166 §6a: …"). The next line leads with it: "a new mockup with the changes the ADR manager asked for (each 'Suggest a change' ruled by its tier first, R20): …". |

## What look.mjs found (design rules, the whole page)

| State | Sideways scroll (390 / 1280) | Contrast | Type below the minimum | Emoji |
|---|---|---|---|---|
| held-adr | none / none | 0 | 1, outside the panel | 0 |
| held-adr-waiting | none / none | 0 | 1, outside the panel | 0 |
| adr-done | none / none | 0 | 1, outside the panel | 0 |
| adr-changes | none / none | 0 | 1, outside the panel | 0 |

The small type is 10.8px "(answered from the records, not guessed)" in the "Ask the PM" form below the panel.

## Pre-existing issues (the page's current look, not part of this change)

- Every status line is drawn by `tv-ask.js` with a × and a "Note:"/"Success:" label. R23 says task lines have no ×.
- The "at 1280" and "at 390" mockup links use the browser's default blue underline.
- A "changes" row has the same orange "Note" tone as a review still to come, so a changes ask looks like a wait.
- The 10.8px hint in the "Ask the PM" form, above.

Made with `/tmp/claude-0/s/145928300267/scratchpad/designer/states.php` (the four tickets), `render.php` (render-ticket.php
with the site's own ADR check held off, so rendering records none) and `look.mjs` (the whole panel, not a 520px cut).
