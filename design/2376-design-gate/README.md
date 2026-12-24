# #2376: the ADR manager in the Design review (mockup, round 3)

The Design review panel on a Work ticket's page (`/admin/config/control`, ticket view: `tv_cb_wq_page` →
`admin/design-review.php` from `DesignGate::lines`), drawn from the real page: the live mirror (`sync-app`) with the round-3
build in `handoffs/design-gate-adr-2376/` laid over it, on a dg_test bench, the Work queue's own CSS and `js/tv-ask.js`
loaded. Each screen is the whole panel, at 1280 and at 390.

| State | Files | What it shows |
|---|---|---|
| held-adr | `held-adr-1280.png`, `held-adr-390.png` | No ADR check yet. First row: "ADR manager · Planning check: to come". Also listed: "ADR manager · mockup review (Design): review to come". Next line: "the ADR manager's check (Planning)". |
| held-adr-waiting | `held-adr-waiting-1280.png`, `held-adr-waiting-390.png` | The site's check handed off to the ADR manager and its question is open. First row: "ADR manager · Planning check: waits for the ADR manager to answer (its Open question, under Sessions on it below)", 4 lines at 390 (the "Note:" label included). Next line: still the check. |
| held-adr-waiting, thread | `held-adr-waiting-thread-1280.png`, `held-adr-waiting-thread-390.png` | The "Sessions on it" section the row points to: the site's ADR check decision ("for the ADR manager: two decisions cover it"), then its question, marked with the "Open question" badge (11.5px, brown on a light-brown tint). No sideways scroll at 390. |
| adr-done | `adr-done-1280.png`, `adr-done-390.png` | Check recorded (green) and mockup recorded. The ADR manager's mockup review is still to come; the next line goes to the UI/UX reviewer. |
| adr-changes | `adr-changes-1280.png`, `adr-changes-390.png` | The review asked for changes; the row shows only the open item ("Suggest a change to 0166 §6a: …"). Next line: "a new mockup with the changes the ADR manager asked for, once each is ruled: …". |
| adr-passed | `adr-passed-1280.png`, `adr-passed-390.png` | "ADR manager · mockup review (Design): passed". The next line moves on to the UI/UX reviewer. |
| early-mockup | `early-mockup-1280.png`, `early-mockup-390.png` | A mockup was recorded an hour before the check (after `DesignGate::$since`), then the check landed. The old mockup no longer counts: "mockup to come". Next line: "…made after the ADR manager's check; the last one came before it". |

The review row's description in every state: "Names the decision behind each thing the mockup does; asks for changes where
none does · named: …".

## What look.mjs found (design rules, the whole page)

All six states (and the thread section), at 390 and 1280: no sideways scroll, 0 contrast failures, 0 emoji. Each has 1 type flag outside the panel:
10.8px "(answered from the records, not guessed)" in the "Ask the PM" form.

## Pre-existing issues (the page's current look, not part of this change)

- Every status line is drawn by `tv-ask.js` with a × and a "Note:"/"Success:" label. R23 says task lines have no ×.
- The "at 1280" and "at 390" mockup links use the browser's default blue underline.
- A "changes" row has the same orange "Note" tone as a review still to come.
- The 10.8px hint in the "Ask the PM" form, above.

Made with `/tmp/claude-0/s/145928300267/scratchpad/designer/states.php` (the six tickets), `render.php` (render-ticket.php
with the site's own ADR check held off, so rendering records none) and `look.mjs` (the whole panel).
