# #661 Listing CRM R1: the build record (Builder, session_01CXLi5kEBNDUjwt5MD8Ysjb, 2027-01-02)

Scope: `research/2027-01-02-listing-crm-prospects.md` §10 R1, and decisions/0141 §2.6 as amended (PR #3193). Built on Sync: 2027-01-02 03:24 UTC.
The zip is `releases/handover/2027-01-02-661-listing-crm-r1-subscribers.zip`. Its map is `handoffs/661-map.json`. It needs PR #3197 (the row in
`site-audit/pages.md`) on main first.

## Design gate (R7: 1280 and 390)
- The mockups, every state: `listing-crm-r1.html` and `listing-crm-r1-mock-<state>-<1280|390>.png` (signup, sent, closed, settings, portal).
- The built pages, rendered by `tools/listing-crm-tests/r1-render.mjs` with test data: `listing-crm-r1-built-<state>-<width>.png`.
- The roles to record (DesignGate::ROLES): the UI/UX reviewer, the Simplicity Guardian, the Editorial Director, the Editor, Release & QA, the
  advocates for guests and business owners, and the Privacy & 0066 Guards (personal data and consent).

## Each behaviour and its source
| Behaviour | Source |
|---|---|
| A subscriber kind: neither prospect nor customer; linking isn't read or written | 0141 §2.6 (amended); research §2 |
| Signup page with no account; GO Code, QR or link opens it; a scan records no one | research §3.1, §3.5; 0094 |
| Name, four unticked ways each with its field and its words, topics unticked | research §3.2 |
| The words are a versioned LegalTexts template (`news_signup`), published with the others (v2026.1) and never waiting for an attorney | research R1; Jason's ruling A (0141's note); LegalTexts LAUNCH |
| Each consent event stores the words' version (label#sha1 of the words shown) | research R1 ("disclosure version"), §5 |
| Email: double opt-in; the link confirms only on a press (mail scanners open links) | research §3.3 |
| Confirmation mail is free system mail, SES personal account, never counted; the site's own mail if SES is off | research §7 (R36's full text; 0137) |
| Texts: the number kept as "waiting"; no text sent in R1 | research R1 ("no text sending yet") |
| Calls and mail: on at signup, or once the email is confirmed when one was given | research §3.3 |
| "Also Link … on Traversence?" after signing up, as a separate, optional step | research §3.4; 0047 |
| The settings link: change ways and topics, pause, stop; a stopped way stops at once | research §3.5 |
| Bots: the question form's check and limits (hidden field, minimum time, sum; tv_gd; 3 a device, 6 a network a day; a turned-off device) | research §3.6; GuestInquiries |
| One signup per email at a business; a second one changes nothing and emails that address its own link | R7 (no account takeover, no enumeration): a build choice, flagged |
| Topics: the business's own; rename, add, retire; a retired one never reused (it keeps its id and name; Bring back returns it as itself) | research §3.2, R1 |
| Starter set for a theater (from its category); other kinds add their own | research §3.2 (only the theater's set is stated: no other set invented) |
| The page opens once someone manages the listing and it has an open topic | GuestInquiries::managed (someone reads it); research §4 (each message is tagged with one topic) |
| Portal: Market 360° → Marketing → Subscribers, every plan; view needs the Customers permission's view, changes its edit | research §5, §7; app/business/trust.php's Linked people (the pattern) |
| List with each way's status, counts by topic and way, call list (Phone only) with Stop calling, mailing labels (Mail only) on screen | research §5, R1 |
| Stop calling: only the person turns calls on again | research §4 ("Stop calling is one tap") |
| Make a GO Code for this page: a link GO Code through QrIssue, free from the member's own free codes, else into the cart (nothing charged) | research R1; QrIssue (see the gap below) |
| Tables in the main database beside guest questions, created in code and by an add-only migration, safe twice | R11, R34; BusinessData opens only from the business router |
| Privacy Policy: a line for the signup page, and tv_gd's line, as v2027.1 (published once Subscribers is on; held as a ticket if someone edited those sections) | research §9; LegalTexts::UPDATES |
| FAQ: three entries | R16 |

## Gaps flagged (not decided here)
- **The listing's free GO Codes:** `QrIssue::freeLeft` counts a member's 5; a business as holder (`owner(..., listing)`) has none, so the
  code is made with the member's own free codes, as the page says. Suggest a change to decisions/0095: a listing's own free codes, if the
  Free plan's "5 free GO Codes" (`commercial.md` §1.3) is meant per listing.
- **Starter sets for other kinds of business:** only the theater's is set (research §3.2). Suggest a change to the research note: sets for
  other kinds, or leave them to add their own.
- **A person asking for their data or its deletion from the settings link** (research §8, state privacy laws): not in R1's list; the FAQ
  sends them to the Privacy Policy. Suggest it for R2, beside the business's delete and the suppression record (research §5).

## Admin's test (what each new state asks of a person)
- Signup page "Not open yet": the business adds a topic (portal, Topics), or starts with its starter set.
- Portal "Not ready": the tables couldn't be made; a system ticket (`subscribers-tables`) is opened for the CTO.
- "Not sent" after signing up: Send again; if mail stays down, a ticket (`subscribers-mail`).
- Texts "waiting for YES": nothing to press in R1; R4 sends the YES text once texts are on.
- Stop calling: the person's choice, kept; only their settings link turns calls on again.

## What the system learned
- `send.py --check` is refused for sessions by the hook; `release_send.py preflight --mirror <mirror>` runs the same checks and prints them.
- A handover PR can't carry `site-audit/pages.md` or `design/`: a new public page needs its pages.md row on main first (its own PR), and the
  mockups live under `handoffs/<ticket>/`.

## r2: the review's No-go fixed (Builder r2, session_01CXLi5ieHtZmzU19HGBLPTK, 2027-01-02; support moves 6122-6162)
Same Sync (2027-01-02 03:24 UTC, mirror b86d127): no shared file went live since r1. Each fix has checks that fail on zip dcc179f3
(r1-flow 16 of 73, r1-render 12 of 59) and pass on the new zip.
| No-go | Fix | Checks |
|---|---|---|
| 6134 (1), 6156 (1): a stopped email restarts from its old confirm link | `byConfirm()` accepts only a `waiting` email (confirm and its page); `save()` (and so Stop everything) clears `confirm_hash`/`confirm_until` when email stops | r1-flow "Stop everything clears the confirm link", "the old confirm link after Stop everything", "confirm only a waiting email" |
| 6129: `.nw-card{display:block}` overrode `[hidden]` | `.nw [hidden]{display:none!important}` | r1-render: no empty card before Sign up, the form gone after it, "Confirmed:" hidden until the press (1280, 390); shots re-taken, with the confirm page added |
| 6134 (3), 6156 (2): known-email signups escape the limits and answer differently; the settings key reaches the browser | every try is a row in the new `biz_sub_tries` (hashes only, kept 2 days), which the 3-a-device and 6-a-network limits count; a known email answers with the same fields and values as a new one (`calls_mail` from the ways ticked); an email signup returns no settings key (it travels only in the email); Send again uses its own token (`resend_hash`), which only asks for one more email to the address (the second-signup path, within 3 a day) | r1-flow "the same answer's shape", "a 4th try with a known email from one device", "a 7th … from one network", "never hands the settings key", "Send again takes its own token"; r1-render "a known email: the same page as a new signup" |
| 6134 (4), 6156 (3): news.php `?id=` showed any entity's name | `Subscribers::listed()`: view.php's filter (`is_suppressed = 0`, its PUBLIC_STATUSES); news.php's `?id=` and `signup()` read "couldn't find that business" otherwise | r1-flow "listed", "a suppressed listing", "a non-public listing"; r1-render "a suppressed listing: not found" |
| 6134 (also): Save said "check your email" after a refused send | the email's line is written after the send: `limit` and `failed` say so, with the way to get a new link | r1-flow "save at the day's send limit", "save when the mail failed", "save when the link went" |

Schema: `biz_subscribers.resend_hash` (unique) and the `biz_sub_tries` table, in Subscribers::DDL and the add-only migration (both safe twice),
and `biz_sub_tries` in staging-tables.php. The tables were never live (R1 didn't ship), so no ALTER is needed.

### r2, second zip (Tier 4 CIO move 6240, Privacy & 0066 Guard move 6239; the reviewer's wording note)
- `save()` is one transaction: the row, the tables' first use and the words' versions are read before it (MySQL commits on DDL), the confirmation
  email goes after commit. A refused save (no topic, no phone) writes no consent event and changes nothing. r1-flow: three checks, failing on 270f5af1.
- At the day's send limit, Save's words no longer point to "the newest one in your email" (stopping Email cleared it): "none was sent: untick
  Email, save, and tick it again tomorrow for a new one". r1-flow checks it.
- Zip sha256 88d943cd3dc715c4b7c363750cf83a456b15aa03896cfdee7aac3cc639668a61 (replaces 270f5af1). r1-flow 78 pass (4 fail on 270f5af1,
  19 on dcc179f3), r1-render 59 pass.
