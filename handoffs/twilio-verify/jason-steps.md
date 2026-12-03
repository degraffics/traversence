# Twilio Verify number: Jason's own steps

Your steps only (R35: an outside account and `.env` secrets are yours; no agent creates accounts or holds the keys).
Approved 2026-12-03 (#128, "B works"; decisions/0070 and 0163, notes of that date). The build ticket reads the three
`.env` names below; nothing else is needed from you for the build.

1. **Create the Twilio account** (or sign in): https://www.twilio.com/try-twilio , then upgrade it from trial (add the
   payment method) at https://console.twilio.com/us1/billing/manage-billing/billing-overview
2. **Buy one local number with SMS** (Arizona area code, e.g. 928 for the Four Corners area):
   https://console.twilio.com/us1/develop/phone-numbers/manage/search (Capabilities: SMS; about $1.15 a month).
3. **Register the 10DLC brand and campaign** (US carriers require it before texts are delivered):
   https://console.twilio.com/us1/develop/sms/regulatory-compliance/a2p-10dlc-overview (guide:
   https://www.twilio.com/docs/messaging/compliance/a2p-10dlc). About $20 once, then about $1.50–2 a month.
   - **Brand:** Low-Volume Standard; your legal business name, EIN, business address, website https://traversence.com ,
     and your contact email and phone.
   - **Campaign use case:** Account Notification (or 2FA).
   - **Description:** "Business owners claiming their Traversence listing text a one-time claim code to this number to
     confirm they control the business's phone. We reply once to confirm."
   - **Sample messages:** "Thanks, your Traversence claim TV-1234 is confirmed." and "We got your code TV-1234 from a
     different number; our team will contact you within 48 hours. Reply STOP to opt out, HELP for help."
   - **Opt-in:** "The claimant starts the conversation by texting their claim code shown on the claim page after signing in
     (https://traversence.com/faq.php#how-do-i-claim-my-business)." Opt-out: STOP; help: HELP.
   - Attach the campaign to the number from step 2 (its Messaging Service).
4. **Put the keys into the site's `.env`** (cPanel → File Manager, the `.env` next to the site folders, not inside
   `website/`): https://my.bluehost.com/hosting/app#/cpanel
   ```
   TWILIO_ACCOUNT_SID=AC...        # Console home: https://console.twilio.com/
   TWILIO_AUTH_TOKEN=...           # same page, "Auth Token"
   TWILIO_VERIFY_NUMBER=+1928...   # the number from step 2, in +1 format
   ```
5. **Point the number's incoming texts at the site:** on the number's page
   (https://console.twilio.com/us1/develop/phone-numbers/manage/incoming), "A message comes in" → Webhook → the URL the
   build release names (it's printed on the release's record and in System Configuration → Outside services once live).

The build release checks the keys itself (a test text from the claim page) and only then takes your personal number off
the claim page. Expected spend: under about $5 a month at pilot volume.
