# Wave 3 live check: security and money findings against the live mirror (2026-12-03)

Read-only audit, P1 live-harm check, for the CEO (2026-12-03 19:54 UTC). Auditor session `session_01CXLi5gj1MaduFfyVvGucKG`.

- **Findings checked:** `research/ai-results/w3-4a-extract-findings/extract-security.md` (s01–s25 = its f01–f25) and
  `extract-money.md` (m01–m25 = its f01–f25).
- **Against:** `degraffics/traverse-3way-sync` main at `8eb682b` (Sync: 2026-12-03 19:49 UTC), which is what's live.
  Paths below are in that repo (`sync-storage/` = `website/`, `sync-app/` = `app/`).
- **Verdicts:** FIXED (the current code has the guard), OPEN (still present), OBSOLETE (the code is gone, or the finding is
  wrong on reading the code). Line numbers are current, not the extract's.
- **Result:** 7 fixed, 35 open, 8 obsolete (security 4 / 17 / 4; money 3 / 18 / 4).
- **Ticket moves:** 35 new P1 tickets, queue moves 237–271 in `releases/queue-moves.json`, one per open finding
  (`area:gate-security` or `area:gate-money`). Each one names its draft as a starting point, to verify and never apply blind.
  No duplicates were found on the queue. Fixed and obsolete findings got no ticket.
- No code was edited and nothing was sent to the site. No batch jobs.

## Notes

- **Partly open.** s20: the bearer-code limit and resend cooldown are open, but the "check returns contact details" part is
  wrong (no email or phone is returned). s25: the unauthenticated Held-ledger writes are open, but the stored XSS is obsolete
  (both renderers escape with `tv_w_e`).
- **Verify on live.** s03 and s14 depend on whether the Turnstile keys are set in the live `.env`. s11 depends on whether
  `users.email` has a UNIQUE index. s25 depends on whether staging's `.htaccess` password covers `/api/`.
- **Latent or narrow.** m01's only caller today is the mock-only `mockpaid` action. m21 needs confirm to throw, or the
  200 limit to be passed. m25 may be by design (`AiCredits.php:7`), so its ticket asks to confirm intent first.
- **One root cause.** m04 and m18 share one: no code sets `market_orders.status='refunded'`. Fix them together.
- **Known shipped.** Only the `events` and `team-pm-8` drafts in `research/ai-results/ready/` trace to shipped releases,
  and none of the findings here came from them.

## Table

| Finding | Verdict | Live file:line | Evidence | Ticket move |
|---|---|---|---|---|
| s01 (f01) | OPEN | `sync-storage/api/search_listings.php:407-424` | Map view returns exact lat/lon and phone for every pin with no ListingSafety::isConfidential filter, signed-out callers included. | queue move 237: new P1 ticket (area:gate-security); draft: `research/ai-results/ready/fix-security-search_listings-php/f01` |
| s02 (f02) | OPEN | `sync-storage/api/auth/email/revert.php:61-84` | The revert transaction restores the email and bumps the session version; the forced password reset its comment states is not implemented. | queue move 238: new P1 ticket (area:gate-security); draft: `research/ai-results/ready/fix-security-revert-php/f02` |
| s03 (f03) | OPEN | `sync-storage/api/auth/login.php:14,27-31; sync-app/lib/Captcha.php:20,45` | No sign-in failure limiter exists; Captcha::verify returns early while the Turnstile keys are unset (verify live .env). | queue move 239: new P1 ticket (area:gate-security); draft: `research/ai-results/ready/fix-security-login-php/f03` |
| s04 (f04) | OBSOLETE | `sync-app/lib/Claims.php:997-1003; sync-storage/listing/api/claim.php:109` | Every claim_id action goes through Claims::ownClaim (user_id and status) or an endpoint check. | none |
| s05 (f05) | OPEN | `sync-storage/api/search.php:68-71` | A staff GET ?removed= calls SuggestionFlags::remove with the staff id (sets blocked=1) with no CSRF token; SameSite=Lax allows top-level GET. | queue move 240: new P1 ticket (area:gate-security); draft: `research/ai-results/ready/fix-security-search-php/f05` |
| s06 (f06) | OBSOLETE | `sync-app/bootstrap.php:94-95; sync-storage/api/upload.php:37-38` | bootstrap always issues a 64-hex csrf_token and a member sign-in is required first, so empty==empty cannot occur. | none |
| s07 (f07) | OPEN | `sync-storage/api/trips.php:157-159` | catch (RuntimeException) echoes getMessage(); PDOException extends it, and guest actions run in the same try. | queue move 241: new P1 ticket (area:gate-security); draft: `research/ai-results/ready/fix-security-trips-php/f07` |
| s08 (f08) | FIXED | `sync-app/lib/Releases.php:624; sync-storage/api/stg-bar.php:18` | Releases::verify returns null when the key is empty, so stg-bar answers 401. | none |
| s09 (f09) | OPEN | `sync-storage/api/tag-card.php:15,17` | PageCache 3600s plus browser max-age=600 and nothing clears tagcard: keys, so a hidden or held thing is served up to ~70 min. | queue move 242: new P1 ticket (area:gate-security); draft: `research/ai-results/ready/fix-security-tag-card-php/f09` |
| s10 (f10) | FIXED | `sync-app/lib/ClientOrders.php:2299,2313-2329; sync-storage/api/wire-card.php:12` | The code hash, tries and unlock live in the requester's own session. | none |
| s11 (f11) | OPEN | `sync-storage/api/auth/email/revert.php:80-81` | UPDATE users SET email has no collision check (confirm-change.php:37 has one); no UNIQUE(email) found in the mirror (verify schema). | queue move 243: new P1 ticket (area:gate-security); draft: `research/ai-results/ready/fix-security-revert-php/f11` |
| s12 (f12) | FIXED | `sync-app/lib/TestAccounts.php:75-80` | The test-account bypass also needs HEALTH_TOKEN compared with hash_equals. | none |
| s13 (f13) | OBSOLETE | `sync-app/lib/Auth.php:230-248` | The unconfirmed/closing errors are thrown only after password_verify succeeds. | none |
| s14 (f14) | OPEN | `sync-storage/api/auth/password/request-reset.php:14,21-35; sync-storage/api/auth/register.php:15; sync-app/lib/Auth.php:405-418` | Only the captcha guards these (off without keys); no per-address, per-IP or per-session throttle. | queue move 244: new P1 ticket (area:gate-security); draft: `research/ai-results/ready/fix-security-request-reset-php/f14` |
| s15 (f15) | OPEN | `sync-storage/api/auth/resend-confirmation.php:14-16` | Limit is 3/hour in $_SESSION only (a new cookie resets it); no captcha, no per-address limit. | queue move 245: new P1 ticket (area:gate-security); draft: `research/ai-results/ready/fix-security-resend-confirmation-php/f15` |
| s16 (f16) | OPEN | `sync-storage/api/auth/change-password.php:24-28; sync-app/lib/Auth.php:377; sync-storage/api/auth/email/request-change.php:29-34` | password_verify of the current password with no failure counter or lockout on either endpoint. | queue move 246: new P1 ticket (area:gate-security); draft: `research/ai-results/ready/fix-security-change-password-php/f16` |
| s17 (f17) | OBSOLETE | `sync-app/lib/Claims.php:796-798; sync-storage/listing/api/claim.php:125` | disputes.claim_id is the challenger's own held claim, not the other party's. | none |
| s18 (f18) | OPEN | `sync-storage/listing/api/claim.php:108-111` | The locations action checks only user_id, not claim status, so withdrawn or released claims still list sibling addresses (low). | queue move 247: new P1 ticket (area:gate-security); draft: `research/ai-results/ready/fix-security-claim-php/f18` |
| s19 (f19) | OPEN | `sync-storage/listing/api/evidence.php:30; sync-app/lib/Identity.php:370-377` | ownerUse writes via setListing with no Claims::frozen check and no PROTECTED/queueChange (unlike update-metadata.php:33,46-47). | queue move 248: new P1 ticket (area:gate-security); draft: `research/ai-results/ready/fix-security-evidence-php/f19` |
| s20 (f20) | OPEN | `sync-storage/listing/api/leave.php:46,48,57; sync-app/lib/GuestInquiries.php:225-235; sync-app/lib/ListingMessages.php:174-184` | Bearer-code guessing limited per session only (12/hour); resend mails again with no cooldown. (The contact-details part is wrong: check returns no email or phone.) | queue move 249: new P1 ticket (area:gate-security); draft: `research/ai-results/ready/fix-security-leave-php/f20` |
| s21 (f21) | OPEN | `sync-storage/api/upload.php:52-54` | catch (RuntimeException) returns getMessage() in the 409 JSON; PDOException is a RuntimeException. | queue move 250: new P1 ticket (area:gate-security); draft: `research/ai-results/ready/fix-security-upload-php/f21` |
| s22 (f22) | OPEN | `sync-storage/api/upload.php:24` | The fatal-error JSON includes basename(file) and the line number (low). | queue move 251: new P1 ticket (area:gate-security); draft: `research/ai-results/ready/fix-security-upload-php/f22` |
| s23 (f23) | FIXED | `sync-app/lib/Trips.php:186` | Trips::create validates tz with a regex, falling back to empty. | none |
| s24 (f24) | OPEN | `sync-storage/api/stg-bar.php:31-32` | The [^;"']* capture lets CR/LF from the upstream body into the Cookie header (upstream is our own site; low). | queue move 252: new P1 ticket (area:gate-security); draft: `research/ai-results/ready/fix-security-stg-bar-php/f24` |
| s25 (f25) | OPEN | `sync-storage/api/stg-csp.php:8-16; sync-app/admin/sections.php:1585,1756` | No auth or token on writes to the Held ledger (relies on staging .htaccess; verify it covers /api/). Stored-XSS part obsolete: both renderers escape via tv_w_e. | queue move 253: new P1 ticket (area:gate-security); draft: `research/ai-results/ready/fix-security-stg-csp-php/f25` |
| m01 (f01) | OPEN | `sync-app/lib/ClientOrders.php:1751-1759; sync-app/lib/QrIssue.php:503-507` | When fromQuickBooks returns '' the whole balance is recorded, no tv-pay- lock; only caller today is the mock-only mockpaid action (latent). | queue move 254: new P1 ticket (area:gate-money); draft: `research/ai-results/ready/fix-money-ClientOrders-php/f01` |
| m02 (f02) | FIXED | `sync-app/lib/QuickBooksPay.php:115-121; sync-app/lib/ClientOrders.php:208` | guardReal refuses invoice and charge of sandbox/TEST orders in Production. | none |
| m03 (f03) | OPEN | `sync-app/lib/KindCheckout.php:100,171` | Hold allowed by rental length (<=6 days) though the start can be any future day, so the authorization can lapse before capture. | queue move 255: new P1 ticket (area:gate-money); draft: `research/ai-results/ready/fix-money-KindCheckout-php/f03` |
| m04 (f04) | OPEN | `sync-app/lib/KindCheckout.php:273; sync-app/lib/MarketCheckout.php:518,574,810` | No code sets status=refunded; a gateway refund leaves the order paid, so its tickets still admit at check-in. | queue move 256: new P1 ticket (area:gate-money); draft: `research/ai-results/ready/fix-money-KindCheckout-php/f04` |
| m05 (f05) | OPEN | `sync-app/lib/MarketCheckout.php:726,732-734` | pay_mode read from a stale unlocked row; money moves, then an unconditional UPDATE; two submissions with different damage get different keys. | queue move 257: new P1 ticket (area:gate-money); draft: `research/ai-results/ready/fix-money-MarketCheckout-php/f05` |
| m06 (f06) | OPEN | `sync-app/lib/MarketCheckout.php:518,788; sync-storage/api/market-pay.php:79` | Cancel never expires the Stripe session; a later payment hits confirmAndMark, which skips cancelled, so the charge has no record. | queue move 258: new P1 ticket (area:gate-money); draft: `research/ai-results/ready/fix-money-MarketCheckout-php/f06` |
| m07 (f07) | OPEN | `sync-app/lib/MarketPay.php:290; sync-storage/api/market-pay.php:63-70` | Square idempotency key comes from the single-use card token; a retry with a new token after a timeout can charge twice. | queue move 259: new P1 ticket (area:gate-money); draft: `research/ai-results/ready/fix-money-MarketPay-php/f07` |
| m08 (f08) | FIXED | `sync-app/lib/MarketPay.php:265,278-284,312` | Hold mode uses capture_method=manual; confirm accepts requires_capture at total_cents. | none |
| m09 (f09) | OPEN | `sync-app/lib/AiCredits.php:88` | count() catch returns 0, so a DB error shows full credits and free asks (fails open). | queue move 260: new P1 ticket (area:gate-money); draft: `research/ai-results/ready/fix-money-AiCredits-php/f09` |
| m10 (f10) | OPEN | `sync-app/lib/AiCredits.php:56-57,63` | A failed spend query leaves $spent=0.0, so the cover backstop never trips. | queue move 261: new P1 ticket (area:gate-money); draft: `research/ai-results/ready/fix-money-AiCredits-php/f10` |
| m11 (f11) | OPEN | `sync-app/lib/AiCredits.php:87; sync-app/lib/AiAssist.php:38,45; sync-app/lib/ItemWriter.php:38,49` | The ai_jobs row is written after the AI call, nothing reserved, so parallel asks all pass state(). | queue move 262: new P1 ticket (area:gate-money); draft: `research/ai-results/ready/fix-money-AiCredits-php/f11` |
| m12 (f12) | FIXED | `sync-app/lib/QuickBooksPay.php:692,835,966; sync-app/lib/ClientOrders.php:942` | Our QB payments carry a [TRV:key] mark and applyQuickBooks skips them (residual: unmarked hand entries). | none |
| m13 (f13) | OPEN | `sync-app/lib/ClientOrders.php:2184-2194` | recordPayment reads what's left and records with no tv-pay- lock, racing pay(). | queue move 263: new P1 ticket (area:gate-money); draft: `research/ai-results/ready/fix-money-ClientOrders-php/f13` |
| m14 (f14) | OPEN | `sync-app/lib/ClientOrders.php:2193,2194,2202` | Duplicate key uses the minute: double-posts across a minute boundary, merges identical real payments; the event is logged again. | queue move 264: new P1 ticket (area:gate-money); draft: `research/ai-results/ready/fix-money-ClientOrders-php/f14` |
| m15 (f15) | OPEN | `sync-app/lib/ClientOrders.php:1735,1738,1744` | Card charged before the ledger write; if received() throws nothing is recorded. | queue move 265: new P1 ticket (area:gate-money); draft: `research/ai-results/ready/fix-money-ClientOrders-php/f15` |
| m16 (f16) | OPEN | `sync-app/lib/ClientOrders.php:139-140; sync-app/lib/Costing.php:192` | Any cost_cents>0 counts as COGS; Costing::isChecked never consulted, against 0177 §3 (unchecked: 65%). | queue move 266: new P1 ticket (area:gate-money); draft: `research/ai-results/ready/fix-money-ClientOrders-php/f16` |
| m17 (f17) | OBSOLETE | `sync-app/lib/ClientOrders.php:781,795-801` | Delivery exempt for outside orders is decided (decisions/0101:902); vendorHold still holds production until paid. | none |
| m18 (f18) | OPEN | `sync-app/lib/KindCheckout.php:289` | Same root as m04: refunded orders stay paid and keep downloading. | queue move 267: new P1 ticket (area:gate-money); draft: `research/ai-results/w3-4b-security-money-fixes/ready-fix-money-KindCheckout-php.md (no f18 draft; file-level only)` |
| m19 (f19) | OPEN | `sync-app/lib/KindCheckout.php:156; sync-app/lib/MarketCheckout.php:351-353,379` | freeOn/available checked, then INSERT with no lock or transaction, so concurrent buyers can oversell. | queue move 268: new P1 ticket (area:gate-money); draft: `research/ai-results/w3-4b-security-money-fixes/ready-fix-money-KindCheckout-php.md (no f19 draft; file-level only)` |
| m20 (f20) | OBSOLETE | `sync-app/lib/MarketCheckout.php:304,343,377,381` | item_id is always int and json_encoded before product_id, so the LIKE always matches. | none |
| m21 (f21) | OPEN | `sync-app/lib/MarketCheckout.php:804-805,810` | If confirm throws (or past the 200 limit) the same tick expires pending orders and later ticks never ask again; only the webhook remains (narrow). | queue move 269: new P1 ticket (area:gate-money); draft: `research/ai-results/w3-4b-security-money-fixes/ready-fix-money-MarketCheckout-php.md (no f21 draft; file-level only)` |
| m22 (f22) | OPEN | `sync-app/lib/MarketCheckout.php:574,648; sync-app/lib/MarketPay.php:312` | requires_capture marks the order paid and writeOrder books due() incl. deposit before capture. | queue move 270: new P1 ticket (area:gate-money); draft: `research/ai-results/w3-4b-security-money-fixes/ready-fix-money-MarketCheckout-php.md (no f22 draft; file-level only)` |
| m23 (f23) | OBSOLETE | `sync-app/lib/MarketPay.php:261-269,278-285,314; sync-app/lib/MarketCheckout.php:326` | Line sum = sub+ship+tax = total = due() with no deposit; the deposit path charges exactly due(). | none |
| m24 (f24) | OBSOLETE | `sync-app/lib/MarketPay.php:378-382; sync-app/lib/MarketCheckout.php:733` | Only caller makes one deposit refund per order capped at the deposit; its concurrency gap is m05. | none |
| m25 (f25) | OPEN | `sync-app/lib/AiCredits.php:7,42,55,57,59` | Each co-owner's cover sums the whole business plan, so N owners count it N times (header line 7 suggests by design: confirm intent). | queue move 271: new P1 ticket (area:gate-money); draft: `research/ai-results/w3-4b-security-money-fixes/ready-fix-money-AiCredits-php.md (no f25 draft; file-level only)` |
