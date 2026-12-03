# #203 Twilio Verify number: Builder's hand-off (session_01CXLi5k72kgy5ZvE5C1LVgf, 2026-12-03)

Ticket #203 (queue move 142). Plan: `plan.md`, ADR-checked (all already set, 20:29 UTC). Jason's steps: `jason-steps.md`
(the CEO's conditions 2 and 3 applied; condition 1, the CIO's review, pending). Draft release files: `release/` (the
new files and `service-defs.php`; the regenerated lists, `Claims.php`, `claim.js` and `faq.md` are rebuilt from the live
copy at send time). Test: `tools/listing-tests/twilio-verify.php <release dir>` (30 checks, all pass).

## State
- Built on `Sync: 2026-12-03 20:21 UTC`. Claims held: TwilioVerify.php, twilio-webhook.php, service-defs 'twilio',
  Claims.php::verifyNumber, claim.js. (A stale add claim on `website/api/twilio-sms.php`, the endpoint's first name,
  lapses by itself.)
- **Not sent yet**, two holds: (1) the CIO's Tier 4 review (territory 5), asked on #203 (move 661) and through the
  session manager; (2) the zip check blocks `app/ui/faq.md`: seven zips not yet live carry it (create-new-ticket,
  needs-founder, needs-founder-2, queue-silence, releases-parallel, team-agent-02-fix, team-agent-02-fix-2).
- To send: rebuild faq.md, Claims.php, claim.js and the generated lists (`php tools/page-audit/service-defs.php --write`)
  on the newest sync, zip as `twilio-verify.zip`, `send.py --mirror …`, merge.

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
- `faq.md` blocks every release while several unpublished zips carry it. 0179 order 1 (FAQ entries at publish) removes
  this; until then a release that only adds an FAQ line queues behind all of them.
