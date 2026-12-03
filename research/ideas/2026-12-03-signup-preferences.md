# Idea: set contact preferences at sign-up (Jason, 2026-12-03)

Jason, 2026-12-03, with the screenshot beside this file (another site's registration step): "make a note of this. It is
a good way to set up an account from the jump."

What the example does, on the last step of registration:
- **Two-factor code delivery:** the person chooses how they get their sign-in code each time: by email, or by text to
  their cell phone.
- **How we reach them about important things** (there: filing deficiencies), each choice explained: Only email, Only
  text, or Email and text.

Already set, to build on (R3): 0014 (registration flow and email verification), 0108 Messaging (SMS consent recorded per
person, STOP/HELP, quiet hours; Twilio first), 0070/#128 (Twilio as the Verify number, approved 2026-12-03), 0100 (staff
logins and their 2FA). Not set: a member's 2FA, and channel preferences chosen at sign-up.

Status: an idea, logged (R5), not built. A natural follow-on once Twilio (#142) is live; text options only where the
person has consented to texts (0108).

## Second example: identity verification by phone (Jason, 2026-12-03)

The same site, after sign-up (screenshot not kept: it shows his own account name). A pop-up, "Identity Verification
Required": to keep using the account and protect the business, the person scans a QR code and follows the steps on their
phone; until verified, the rest of the site stays limited. A note says that if the profile's name doesn't match the ID,
they can update the name and then start verification.

Already set, to build on: 0070 (claiming and verifying a business: the Verify number, a rep's in-person visit since
#128), 0108 (INFORM data for high-volume sellers), 0142 (the Seller Agreement's records and verification). Not set: ID
verification of the person (a paid outside service: R36, Tier 5). Logged, not built.

### The verification flow itself (Jason's phone, 2026-12-03; screenshots not kept: they show his ID)

Arizona Corporation Commission, run by an outside provider (Incode, "verified by incode", on the provider's own
domain with the Commission's seal):
1. **Start** under the agency's seal and a language choice.
2. **Consent for biometric processing**, in plain parts: purpose, data collected (face geometry; the ID's barcode data),
   retention (the earlier of "as long as needed" or each state's limit, e.g. IL 3 years, TX 1 year). Two separate
   boxes: the provider's Privacy Policy and Terms (**required**), and use of the data to improve the provider's products
   (**voluntary**, can be withdrawn).
3. **Choose the document:** identity card or passport.
4. **Front of the ID:** "the photo will be taken automatically"; the site's own camera explainer comes before the
   browser's permission prompt; a countdown, "Don't move your ID", "All data is encrypted".
5. **Analyzing → Successfully processed**, then the back of the ID, then (typically) a face scan.

Worth copying if we ever verify people (a Tier 5 spend, R36; biometric data is high-risk territory, 0180): our seal
over a provider's flow, consent split into required vs voluntary, our own explainer before the browser's camera prompt,
automatic capture, one step per screen, and a clear end state.
6. **Back of the ID**, then **a selfie** (taken automatically; "neutral expression, balanced light, no glasses or
   hats"), then **Verifying identity** (selfie beside the ID photo) → **Matched! Liveness success** → "see your account
   screen for your status".
7. On the account screen: a progress ring (email and phone verified → identity verified) and, at the end, a
   "Congratulations, your account is now verified" with a badge on the account.

**A lesson from Jason's own run:** it first failed because the profile said "DeGraff" and the ID said "DE GRAFF" (a
space and capitals). The message named both versions and said how to fix it, so it took one retry, but a match that
ignored spaces, capitals and punctuation would have passed first time. If we ever compare names (claims, INFORM, the
Seller Agreement's identity), compare them normalised and show both versions when they differ.

## Third example: consent to official notices by email (Jason, 2026-12-03)

When a business email is entered, a pop-up (red !), "Acknowledgment": "By providing a business email address, the
business consents to receiving official notices from the ACC to that email address." Cancel / I Agree.

For us: when a business gives its email (claim, E-commerce setup, the Seller Agreement), one acknowledgement that
official notices (a paused shop, INFORM requests, policy changes, plan lapses) go there, recorded in the acceptance log
(0142). Builds on 0142, 0108 (INFORM), 0169's lapse notices.
