# Twilio Verify number: Jason's own steps

Your steps only (R35: an outside account and `.env` secrets are yours; no agent creates accounts or holds the keys).
Approved 2026-12-03 (#128, "B works"; decisions/0070 and 0163, notes of that date). **Cost, all part of #128's approved spend (decisions/0163's note of 2026-12-03), not a new ask:** $19.50 once
($4.50 brand + $15 campaign vetting), then under about $5 a month. The build ticket reads the three
`.env` names below; nothing else is needed from you for the build.

1. **Create the Twilio account** (or sign in): https://www.twilio.com/try-twilio , then upgrade it from trial (add the
   payment method) on the console's Billing page (https://console.twilio.com/ , then Billing in its menu)
2. **Buy one local number with SMS** (Arizona area code, e.g. 928 for the Four Corners area):
   console menu Phone Numbers → Manage → Buy a number (newer console: Numbers & senders → Phone Numbers → Set up a new
   phone number); Capabilities: SMS; from $1.15 a month. Twilio's guide:
   https://help.twilio.com/articles/223135247-How-to-Search-for-and-Buy-a-Twilio-Phone-Number-from-Console
3. **Register the 10DLC brand and campaign** (US carriers require it before texts are delivered):
   console menu Messaging → Regulatory compliance (newer console: Numbers & senders → Overview → "Complete A2P
   registration"); guide: https://www.twilio.com/docs/messaging/compliance/a2p-10dlc/quickstart . Fees
   (https://help.twilio.com/articles/1260803965530): $4.50 once for the Low-Volume Standard brand, $15 once for the
   campaign's vetting (not refunded if it fails), then $1.50 a month for a Low Volume Mixed campaign.
   - **Brand:** Low-Volume Standard; legal business name **TRVGO LLC (DBA Traversence)**; the EIN from the sealed record
     (the EIN identity ticket; it isn't written here); business address, website https://traversence.com , and your
     contact email and phone.
   - **Campaign use case:** Low Volume Mixed (Account Notification and 2FA are standard use cases at $10 a month,
     over the approved $5 cap).
   - **Description:** "Business owners claiming their Traversence listing text a one-time claim code to this number to
     confirm they control the business's phone. We reply once to confirm."
   - **Sample messages:** "Thanks, your Traversence claim TV-1234 is confirmed." and "We got your code TV-1234 from a
     different number; our team will contact you within 48 hours. Reply STOP to opt out, HELP for help."
   - **Opt-in:** "The claimant starts the conversation by texting their claim code shown on the claim page after signing in
     (https://traversence.com/faq.php#how-do-i-claim-my-business)." Opt-out: STOP; help: HELP.
   - Attach the campaign to the number from step 2 (its Messaging Service).
4. **Put the keys into the site** (easiest: Settings → Outside services → Twilio, where each key has its own box and is
   checked: https://traversence.com/admin/config/services#svc-twilio ; or by hand in cPanel → File Manager, the `.env` next to the site folders, not inside `website/`): https://my.bluehost.com/hosting/app#/cpanel
   ```
   TWILIO_ACCOUNT_SID=AC...        # Console home: https://console.twilio.com/
   TWILIO_AUTH_TOKEN=...           # same page, "Auth Token"
   TWILIO_VERIFY_NUMBER=+1928...   # the number from step 2, in +1 format
   ```
5. **Point the number's incoming texts at the site:** on the number's page
   (console menu Phone Numbers → Manage → Active numbers, then the number), "A message comes in" → Webhook →
   https://traversence.com/api/twilio-webhook.php , method HTTP POST.
6. **Send one test text:** from your phone, text TEST to the new number. Its reply proves the keys, the webhook and the
   number together; from that moment the claim page shows the Twilio number and your personal number comes off it. Until
   then nothing changes on the site.

The release is switched off until all three keys exist, and the claim page keeps your personal number until step 6. Expected spend: under about $5 a month at pilot volume ($1.15 number + $1.50 campaign + about
$0.01 a text with carrier fees), and $19.50 once.

_Confirmed 2026-12-03 by #203's Builder through a web search of twilio.com's own pages (this environment can't open
twilio.com directly): the fees and menu paths above. Exact console.twilio.com deep links couldn't be confirmed, so the
steps name the console's menu and Twilio's help articles instead._
