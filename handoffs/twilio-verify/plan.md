# #203 Twilio Verify number: the plan (Builder, 2026-12-03)

Ticket: Work queue #203 ("Claim verification by the Twilio Verify number…"; queue move 142). Built on the mirror's
`Sync: 2026-12-03 20:21 UTC`. One release, `twilio-verify.zip`. Every behaviour below has its source.

## What's set (cited)
- 0070 §3 and its note of 2026-12-03 (Tier 5, "B works"): the Verify number moves to Twilio; it reads the sender and
  the code, approves matches with the listed number by itself, and puts the rest in the claims queue; once it's live the
  pilot's personal number comes off the claim page. Other number: an admin contacts them within 48 hours (§3, unchanged).
- 0163's note of 2026-12-03: Twilio approved as a paid service, under about $5 a month; joins the service register with
  those caps; the CFO tracks it. R36's cost source.
- 0108 Messaging: consent, STOP and HELP, 10DLC status. 0173 §3–§4: every outside service is one entry in
  `service-defs.php`; its keys are set through `EnvSettings::setKey` (Founder only, never on staging). 0165: staging holds
  outside calls. R35: the keys are Jason's.

## Build (all in place, extending what's there)
1. `app/lib/service-defs.php` (+ generated lists): a `twilio` entry: company card, the confirmed fees, host
   `api.twilio.com`, keys `TWILIO_ACCOUNT_SID`, `TWILIO_AUTH_TOKEN`, `TWILIO_VERIFY_NUMBER` (.env), staging `hold`.
   So Jason can put the keys in from Outside services (0173 §3) instead of File Manager.
2. `app/lib/TwilioVerify.php` (new): `on()` only when all three keys exist; `signed()` checks `X-Twilio-Signature`
   (HMAC-SHA1 of the URL plus the sorted POST fields, keyed by the auth token); `inbound()` reads the TV-code from the
   text, finds the waiting claim (`managed`) with that code:
   - from the listed phone → `Claims::verify(…, null, 'text', 'Text received from listed number')` (0070 §3, note 2);
   - from another number → claimant phone and a contact-log line "Text received from [number]" on the claim, the
     admins told, the 48-hour due time kept (0070 §3);
   - no matching code → one reply saying so, and how to reach the team (R26);
   - STOP/HELP: Twilio's own opt-out handles STOP; HELP gets the help line (0108).
   The first signed text received records `twilio_live_at`; until then the claim page keeps the pilot number.
3. `website/api/twilio-webhook.php` (new): the webhook. Off (no keys) → 503 "not switched on"; bad signature → 403; each
   message handled once (its MessageSid).
4. `Claims::verifyNumber()`: the Twilio number once `TwilioVerify::live()` (keys present and a signed text received),
   else the pilot number as today. Nothing else on the claim page changes.
5. `faq.md`: the claim entry's text step, from a visitor's view.

No keys → nothing changes for anyone: the claim page shows today's number, the endpoint refuses. No money moves (R29):
texts received are Twilio's charge to Jason's account, within 0163's cap; the site sends nothing out except Twilio's
reply on the same message (TwiML, no API call).

## Confirm (references' "what tripped us up")
- identity-verification-reference: recovery stated with its way forward (no-match reply names the team's email);
  mismatch names both numbers (the admin's queue shows listed vs sender).
- guided-filing-reference: never offer what the flow refuses (no Twilio number shown until it has received a signed
  text); one source of truth (the listed phone from the listing).
