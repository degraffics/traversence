# #203 Twilio Verify number: Builder's hand-off (session_01CXLi5k72kgy5ZvE5C1LVgf, 2026-12-03)

Ticket #203 (queue move 142). Plan: `plan.md`, ADR-checked (all already set, 20:29 UTC). Jason's steps: `jason-steps.md`
(the CEO's conditions 2 and 3 applied; condition 1, the CIO's review, pending). Draft release files: `release/` (the
new files and `service-defs.php`; the regenerated lists, `Claims.php`, `claim.js` and `faq.md` are rebuilt from the live
copy at send time). Test: `tools/listing-tests/twilio-verify.php <release dir>` (30 checks, all pass).

## State (2026-12-03 21:33 UTC)
- **Live:** release #409 (`twilio-verify.zip`, PR #1968), live 21:30 UTC; all 11 site files byte-match Sync 21:32 UTC
  (ff3bfac), the session manager's check. Ticket #203 at Confirmation.
- Switched off until Jason's three keys exist. Still to do at Confirm, after his keys and test text (jason-steps.md step 6):
  the UI/UX manager's staging look at claim step 2 and https://traversence.com/admin/config/services#svc-twilio at
  1280 and 390; take the 10DLC notice off the Twilio card once Twilio approves the campaign.
- jason-steps.md: the CEO's conditions 1–3 met (CIO pass, move 673; legal name and sealed EIN; $19.50 inside #128's
  spend); the session manager sends its link on main to the CEO.
- Checks: ADR manager (all already set), UI/UX design pass (move 660), CIO Tier 4 final pass (move 673; F1–F3 fixed);
  37 tests in `tools/listing-tests/twilio-verify.php`.

## Behaviours and their sources
- Switched off until all three keys exist (CEO's order 17:14 UTC; R35): `TwilioVerify::on()`; the webhook answers 503.
- Signed texts only (403 otherwise), each MessageSid once; staging takes none (0165).
- From the listed phone: ✓ Verified by itself (0070's note of 2026-12-03, item 2). From another number: still Managed by
  owner, the sender put on the claim and its log, admins told, the 48-hour due time kept (0070 §3).
- The claim page shows the Twilio number only after a signed text reached it (0070's note: "once it's live"; ADR
  manager: the first signed text is the check, R23). Jason's step 6 sends that text (TEST).
- Replies on the same message (TwiML); no outbound API call, so nothing here moves money (R29). Cost: 0163's note.
- The way forward in replies and on the claim page: the team's email, support@traversence.com (faq.md; R26).
- Replies: plain, under 160 characters, each naming Traversence (UI/UX manager, design pass, move 660).
- The Twilio card's 10DLC notice (0108, the ADR manager's note (a)): take it off when Twilio approves the campaign.

Admin's test: the Twilio card shows the three keys as missing until set; the 10DLC notice says what's pending and links
Jason's steps; the claims queue shows a text from another number as a contact-log line with both numbers.

## What the system learned
- twilio.com can't be reached from the cloud sessions, and live-read reads only our own admin pages, so "confirm via
  a site fetch or live-read" can't be done for an outside vendor's pages. A web search of the vendor's own pages
  worked; console deep links couldn't be confirmed, so steps now name the console's menu and the vendor's help articles.
  Suggest a change to R7/R21's practice: a vendor's console URL is cited only from the vendor's docs, never composed.
- The 10DLC campaign type decides the monthly cost: Account Notification or 2FA is a standard use case at $10 a month,
  over 0163's $5 cap; Low Volume Mixed is $1.50. The first draft of the steps had the costly one.
- An endpoint under `/api/` that checks a vendor's signature in a library still trips the audit's R07 unless its name
  says webhook (TOKENLESS in audit.py): name vendor endpoints `*-webhook.php`, as qb-webhook and market-webhook do.
- The zip check's in-flight list keeps withdrawn and superseded zips as "not live yet" (7 stale, plus company-identity once
  it withdrew itself); each needed `--allow-pending` with a byte-check. Ticketed (moves 667/668, the CTO's lane).
- checkout.py `release` matches the path only: naming an entry (`::NEVER`) releases nothing.
- `faq.md` blocks every release while several unpublished zips carry it. 0179 order 1 (FAQ entries at publish) removes
  this; until then a release that only adds an FAQ line queues behind all of them.
