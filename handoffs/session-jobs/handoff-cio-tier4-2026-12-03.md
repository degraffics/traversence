# Hand-off: the CIO's Tier 4 reviews of #218 and #203 (territory 5), 2026-12-03

CIO (6), session_01CXLi5iHitR3ARae2pLCZ8F, under decisions/0180 §3–§4 and the approval matrix's row "A release touching a
high-risk territory" (`handoffs/approval-matrix/matrix-2026-12-03.md` §5). Reviewed against the live mirror at sync 5fc2218.

| Ticket | Verdict (on the ticket) | Prior Ruling Check | Findings |
|---|---|---|---|
| #218 the sealed EIN (claude/ein-identity) | Tier 4 (CIO): pass, on condition F1 (queue move 665) | Kept in Tier 4: 0142's INFORM note of 2026-11-04; queue move 198 | F1 source on the branch for the CIO's read; F2 refuse sealing without APP_SECRET; F3 CP 575 to private S3 and removed on replace; F4 `$cliTest` only under TV_TEST; F5 DataMove group, backup, no-store on the document |
| #203 Twilio Verify number (claude/twilio-verify-203) | Tier 4 (CIO): pass once F1–F3 are fixed (queue move 666) | Kept in Tier 4: 0070 §3 and its note of 2026-12-03 (2); 0163's note of 2026-12-03; 0108 | F1 per-sender limit on code guesses; F2 the Privacy page names Twilio; F3 `twilio_texts` never on staging, sender numbers on unclaimed rows blanked after 30 days (suggested) |

Open for the CIO: #218's source read once its release folder is on the branch; a re-check of #203's F1–F3 on the fixed files.

## What the system learned

- **A Tier 4 review needs the source, not only the plan and tests.** #218's code lived only in the Builder's container;
  #203 put its draft under `handoffs/<job>/release/` on its branch, which made a source review possible. Suggest a change
  to the builder playbook: a release touching a high-risk territory pushes its draft release folder to its branch before
  asking for Tier 4.
- **Short codes plus an open inbound channel make an oracle.** Claim codes are 4 digits (`Claims.php:322`); any inbound
  path that answers "found" and "not found" differently needs a per-sender limit. A check for the audit: every public
  endpoint that looks up a code is rate-limited.
- **`MarketPay::seal` falls back to `DB_PASSWORD`** when `APP_SECRET` is empty (`MarketPay.php:120`): a secret sealed
  that way opens with the database password and is lost when it changes. Suggested: a site check that `APP_SECRET` is
  set wherever sealed values exist.
- **The Privacy page still has placeholders** (`[SMS provider]`, `[hosting company]`, `[email provider]`,
  `[analytics service]`, `privacy.php:118`). Each service approved and switched on should fill its own; suggested as a
  check that names the placeholders left.
