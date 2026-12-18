# Spec: Support ticket page: one-line task rows and the DETAILS panel

Status: **draft for the Design reviewer.** Nothing here changes a decision. Where the sources are silent it says so and flags a suggestion.

## 1. Goal

On the Support ticket page:

1. Each task row reads as one line: result word, a summary of at most 12 words, the next owner. Raw result, evidence and Next move into the row's ▾ fold. RUN appears only where a person truly acts.
2. The DETAILS panel shows SENT BY as the role name (session id in a tooltip/link), clips or truncates no select or value, and never lets the value column touch the right edge.
3. Both layouts (390px and 1280px) are measured by `support-live-read` checks.

**Sources cited:** `decisions/0184` (§1 fields, §2 statuses, §3 table "Each item below is a go/no-go with evidence", §5 "A result with no next step is refused by code" in its 18:20 UTC note, §5 evidence standard); `design/css-theme-brand.md` (§1 header consolidation, §2 colour roles, §3 tokens, motion, 390px rules); CLAUDE.md R15, R17, R23, R24, R26. The `Replaced by 0184 §7 note` marks in CLAUDE.md R5 are kept.

## 2. Gaps and suggestions (not invented here)

- **Support ticket page files are not in the sources given.** I have not seen the render function, endpoint or `support-live-read` script. The file names below are marked *to confirm by `git grep`* (R3) before Build. The integration map (0184 §3 note, 17:25 UTC) must list them, and its Done-when items must each name the tool and account that runs on live.
- **Result word "Blocked":** 0184 defines Go/No-go, plus "couldn't check" as an environment failure. "Blocked" is not defined there. *Suggest a change to 0184 §5: define "Blocked" as a task that cannot proceed because of a claim or Pending sub-class (Other ticket, Requester reply), mapped to the Pending sub-classes of §2, and name its next owner and time as every result must.* Until decided, the page renders the word only if the task data carries it.
- **"Next owner" and the dead-end rule:** 0184 §5 note requires every No-go, "couldn't check" or time-exceeded result to name next step, owner and time. The one-line row shows only the owner; the step and time live in the ▾ fold. A row whose fold lacks Next is a data fault, flagged by the check in §7.
- **12 words is a Tier IV UI call, not an ADR number.** *Suggest a change to 0184 §1 or the playbooks: record "summary ≤ 12 words" as the ticket page's setting.*
- **No existing summary field is confirmed.** If tasks lack a short summary, it is derived by code (first sentence, cut at 12 words at a word boundary), never typed by an agent in chat (R0, R4).
- **Words "RUN shows only where a person truly acts":** 0184 §8 says tasks run by agents with existing tools and that nothing waits on Jason. A person-action is one with no runner (escalates to the senior CEO, #2263 r5f) or a Tier V Decision Brief button. *Confirm the predicate with the PM before Build.*

## 3. Files and functions to change (to confirm by `git grep`)

| Area | Likely file | Change |
|---|---|---|
| Ticket page render | `app/admin/` support section render (via `app/admin/manifests.php`, R14) | Replace the task-row markup; add DETAILS partial |
| Row helper | `app/ui/app-shell.php` (only after `tv_page_start()`, R37) | New `tv_task_row()` |
| Summary and owner derivation | `app/lib/` support tickets class | `summaryOf()` and `nextOwnerOf()` |
| Stylesheet | the shared stylesheet from Release 1 (tokens), served from our server | Row, fold and DETAILS rules; classes compiled by the tailwindcss CLI build |
| FAQ | `app/ui/faq/` | Entry only if visitors see this (R16: admin only; skip, say so) |
| Live-read checks | `support-live-read` script (`live-read.yml`, R7) | Add two checks (§7) |
| Tests | the repo's PHP test location | Row text length, role mapping, RUN predicate |

PHP 8.0 only: no `readonly`, `enum`, first-class callables (R37).

## 4. Data changes

None required. Role name comes from the existing session or agent record. If a role-name lookup column is missing, a migration adds it, **safe twice**: guard with `information_schema`, no `IF NOT EXISTS` inside `ALTER TABLE`, no `DELIMITER` (R34); find the table's database first (0110, `DataMove::GROUPS`). Any `UPDATE` carries `"data_reason"` (R11).

## 5. Step-by-step changes

### 5.1 Task row: one line

Row anatomy (left to right):

1. **Result word:** `Go`, `No-go` or `Blocked`, as a pill. Colour per brand §2: Go = Muted Sage `#92BEA5`; No-go = Grounded Amber `#8f5600` (routine non-blocking), System Red `#a62b2b` only where the item is a genuine halting emergency; Blocked = Taupe `#7A6A52`. The word is always printed, so colour is never the only signal.
2. **Summary:** at most 12 words, single line, `white-space: normal` with the row growing only by wrap at 390 (see §6.1). No ellipsis: a summary beyond 12 words is cut by code at a word boundary, never by CSS.
3. **Next owner:** role name (e.g. "Next: Tier IV executive").
4. **▾ fold toggle**, a 30px round icon action (R17, R23) with a title. Folded content: raw result, evidence (what was checked, how, raw proof, per 0184 §5), Next (step, owner, time).
5. **RUN**, only where `person_acts` is true. Verb says what happens now (R23); no browser dialogs (R24, `data-confirm` / `TvAsk.gate`).

Rules:
- Row visible text (excluding the fold's hidden content) ≤ result word + summary + owner.
- No task line carries ×. No dead end: a row with no Next in its fold shows "Next step missing" in the fold and trips the check (R26).
- The fold is a native disclosure (`<details>`/button with `aria-expanded`), 150ms ease-out, focus ring in the Copper token.

### 5.2 DETAILS panel

- Fields from 0184 §1: Ticket #, Channel, Category, Area, Badge, Status, Assigned, Date / Due. Each is a label/value pair.
- **SENT BY:** role name as visible text, e.g. "Senior CEO". The session id is a tooltip (`title`) and a link to the session's ticket thread, so it is reachable and not on the face.
- **Selects and values:** each `<select>` sizes to its longest option (`min-width` from content, `width: 100%` of its column), no `overflow: hidden` on the control or its parent, no fixed pixel height. Long values (Area path, Ticket #) wrap with `overflow-wrap: anywhere`; the value column keeps `padding-right` of at least `1rem` from the panel edge.
- DETAILS is a section that folds (R15). State goes in the notices box under the command strip (R15), not inside DETAILS.

## 6. Layouts and CSS (brand file)

Tokens used (literal, from `design/css-theme-brand.md` §3 and its 2026-11-19 note): page `#E4DCC5`, section `#EDE6D5`, card `#F6F1E4`, fields in the card colour with a darker edge; headings `#2A1D14` serif; metadata `#7A6A52`; primary action Copper `#C85A17`; Go Sage `#92BEA5`. Motion `150ms ease-out`. Contrast against the canvas at least 4.5:1: so Sage text on Sage-tinted fill is not used for the word; the pill uses a dark label on the Sage fill, checked at Build.

### 6.1 390px

- Edge to edge, card gap `3px`, corner `.5rem`, `tv-bleed` (R17, 0058 §11). No sideways scroll.
- Row: first line = result pill + summary (wraps to at most 2 lines at 12 words); second line = owner, fold ▾ and RUN at the right. 30px round actions, 44px touch target.
- DETAILS: one column, label above value. Select full width, minimum height 44px.

### 6.2 1280px

- Row: one line: pill (fixed `min-width: 4.5rem`) · summary (flexible, `min-width: 0`) · owner (`flex: 0 0 auto`) · ▾ · RUN.
- DETAILS: two-column definition grid, `grid-template-columns: minmax(8rem, 12rem) minmax(0, 1fr)`; value column has `padding-right: 1rem`; the panel sits in a card with the section background and a gap from the viewport edge.

Representative CSS (compiled into the one stylesheet by the tailwindcss CLI; class names are suggestions):

```css
.tv-task{display:flex;flex-wrap:wrap;align-items:center;gap:.5rem;padding:.5rem .75rem}
.tv-task__word{font:600 .8rem/1 Inter,system-ui;padding:.25rem .5rem;border-radius:.5rem}
.tv-task__sum{flex:1 1 12rem;min-width:0;color:#2A1D14}
.tv-task__own{color:#7A6A52;font-size:.85rem}
.tv-task :focus-visible{outline:2px solid #C85A17;outline-offset:2px}
.tv-task *{transition:all 150ms ease-out}
.tv-details{display:grid;grid-template-columns:minmax(8rem,12rem) minmax(0,1fr);gap:.5rem 1rem;padding:.75rem 1.25rem .75rem .75rem}
.tv-details dd{min-width:0;overflow-wrap:anywhere;margin:0}
.tv-details select{width:100%;min-height:44px;overflow:visible}
@media (max-width:767px){.tv-details{grid-template-columns:1fr}}
```

## 7. Tests

Unit (named tests, run in Build, 0184 §3):
- `summaryOf()`: cuts at 12 words, never mid-word; empty input yields "No summary" and trips the data-fault flag.
- Role mapping: SENT BY renders the role name; session id only in `title` and the link.
- RUN predicate: false for tasks with a runner; true only for the person-action cases of §2.
- Access: a user without access to the section gets the greyed reason, not the row (R14).

`support-live-read` checks (read-only, through the test accounts and `live-read.yml`, R7). Each is one defined check in the fixed form of 0184 §8:

| # | Page | Account | Width | Element / data | Expected | Stage |
|---|---|---|---|---|---|---|
| 1 | Support ticket page | Admin test account | 1280, 390 | Each `.tv-task`: visible text with fold content excluded (`innerText` of the row minus `[data-fold]`) | Word count of text after result word and before owner ≤ 12; no row exceeds `word + summary + owner` | Live in Verifying |
| 2 | Same | Same | 1280, 390 | Every `select, input, .tv-details dd`: `scrollWidth ≤ clientWidth` and not `text-overflow: ellipsis`; control's bounding box inside its panel with ≥ 16px from the panel's right edge | Zero violations | Live in Verifying |
| 3 | Same | Same | 390 | `document.documentElement.scrollWidth` | ≤ viewport width (no sideways scroll) | Live in Verifying |
| 4 | Same | Same | 1280, 390 | SENT BY text equals a role name; the session id appears only in `title`/href | Pass | Live in Verifying |
| 5 | Same | Same | 1280, 390 | Each task fold has Next with owner and time | Present on every No-go/Blocked row | Live in Verifying |

Each check reports Go/No-go with evidence (the measured values and a screenshot), and a No-go names its next step, owner and time (0184 §5 notes).

## 8. Done-when (checks code verifies)

1. Checks 1–5 above pass on live at 1280 and 390, signed in on the Admin test account, on a ticket with at least one Go, one No-go and one Blocked task.
2. A rendered ticket has RUN on no row whose `person_acts` is false.
3. No clipped select and no truncated value in DETAILS (check 2), the value column at least 16px from the right edge.
4. Migrations, if any, run twice with no change.
5. The release package passes the door's checks (files in scope, nothing removed, newest live base) and the smoke check (changed pages load without a server error); then Verifying runs the checks above (0184 §3).

## 9. Risks

- **Page files unseen:** Planning's Go is blocked until the integration map names the render path, library, tables and the existing `support-live-read` tool (0184 §3 note). If a "row" helper already exists, extend it rather than adding a new one (R3, NEW-NEEDS-SEARCH).
- **Contrast:** Amber and Sage pills must reach 4.5:1 for their label; verified at Build.
- **Summary quality:** code-derived summaries may read poorly for odd inputs; the fold keeps the full text, so nothing is lost.
- **"Blocked" undefined in 0184:** see §2; the word may be absent until decided.
- **Fold hides the dead-end rule:** a missing Next would be invisible, hence check 5.
- **Live-read is read-only:** layout checks need a ticket on live with the three result kinds; if none exists, the check reports "couldn't check", never "failed", and escalates that ticket rather than opening a new one (0184 §3).
