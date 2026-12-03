# Reference: identity verification (Jason, 2026-12-03)

Jason, 2026-12-03, after verifying his own account on the Arizona Corporation Commission's business portal: "this is a
good verification process for us. document it as a reference." A reference to build to, not a decision: building it
is a Work-queue ticket, ADR-checked first (R3, R20). Screenshots aren't kept here: they show his ID, face and a live
verification code. The same flow, step by step, with the sign-up ideas: `research/ideas/2026-12-03-signup-preferences.md`.

## 1. Every step, in order (desktop D, phone P)

**Before verification (registration)**
1. **D · Register: account preferences.** Choose how the sign-in code arrives each time: by email, or by text to a cell
   phone. Choose how important notices arrive: Only Email, Only Text, or Email and Text (each explained). Back /
   Register.
2. **D · Pop-up: Identity Verification Required.** Red "i" icon. "To continue using your account and safeguard the
   security of your business, identity verification is now required. Please scan the QR code and follow the on-screen
   instructions… Access to other areas of the website will remain limited until verification is finalized." A pink
   note: "If the name of your profile does not match the identification you provide, you may update the name and begin
   the verification." OK.

**The account page (stays open on the desktop)**
3. **D · Account Information.** A half-ring **security meter**, stages labelled around it: Password → Email & Phone
   Verified → Identity Verified; centre "Standard Security" with a lock; under it "Verify your phone number and identity
   to achieve the highest level of security." A paragraph says the meter rises as registration completes.
4. **D · The warning before the step**, underlined: "Please ensure your first name, last name, middle name, and suffix
   are entered exactly as they appear on your ID card. In the next step, your name will be verified against your ID."
5. **D · Status card** (green edge, shield, "STANDARD SECURITY"): "You've successfully set up two-factor
   authentication. We also recommend verifying your phone number… we'll verify your identity each time you sign in."
6. **D · Identity Verification instructions:** have ready a state driver's licence or photo ID, Permanent Resident Card
   or Visa, Passport or Passport Card; "you will be prompted to scan a QR code on your mobile device". **Important**
   (red): "If you exit the verification process on your phone for any reason, you must use a new QR code… click
   Refresh QR Code." The **Refresh QR Code** button.
7. **D · Right panel, "ID Verification":** the agency's seal; **Continue on your phone**: "Scan the QR on your camera,
   or send yourself a link to get started." Two tabs: **Scan QR** (a single-use QR code, "Scan the QR code to verify on
   your mobile device") and **Send SMS**. "verified by incode" at the foot.

**On the phone (the provider's pages, the agency's seal at the top of each)**
8. **P · Start.** Language (English (US)), the seal, "ID Verification", **Start**.
9. **P · Consent for Biometric Processing.** "All fields marked with * are required." What is consented to: capture,
   use and retention of a face-geometry scan and the ID barcode's data. **Purpose:** verifying identity under the
   provider's Privacy Policy. **Data collected:** faceprint/image; the barcode's data (name, address, date of birth,
   licence type, sex, height, weight, eye colour, ID number). **Retention:** the earlier of "as long as necessary" or
   the stated period (e.g. Illinois 3 years after last engagement, Texas 1 year after the purpose ends).
   Box 1 (**required**): "I have read and agree to the Privacy Policy and Terms of Use." Box 2 (**voluntary**,
   withdrawable): consent to use the data to improve the provider's products. **Continue** stays grey until box 1.
10. **P · Select how to verify:** Identity Card › or Passport ›.
11. **P · Show the front of your ID.** Illustration; "Ensure your ID is readable"; "The photo will be taken
    automatically"; **Let's scan**.
12. **P · Allow camera access** (the site's own sheet, first): "This lets you take a photo of your ID and face for
    verification purposes." Don't allow / Allow.
13. **P · The browser's prompt:** the provider's site "wants to use your camera": Allow while visiting the site / Allow
    this time / Never allow.
14. **P · Taking photo…** "Don't move your ID for a few seconds"; a frame with a 3-2-1 countdown; "All data is
    encrypted"; a ? help button.
15. **P · Analyzing…** a progress bar over the captured image (green frame).
16. **P · Successfully processed!** "Now let's capture the back", the captured front shown; **Scan the back**.
17. **P · Show the back of your ID.** An illustration of turning the card over (the barcode side).
18. **P · Taking photo…** the same capture for the back.
19. **P · Take a selfie.** "Keep a neutral expression, find balanced light and remove any glasses and hats." A face
    outline; "Stay still, selfie will be taken automatically"; **Take selfie**.
20. **P · Selfie capture:** the live camera inside the face outline; it shoots by itself.
21. **P · Success** (green tick).
22. **P · Verifying identity:** the selfie and the ID photo side by side.
23. **P · Matched!** with a "Liveness success" chip; **Continue**.
24. **P · Identity Verification, done:** "Thank you for submitting your information. Please see your account screen for
    your verification status."

**Back on the desktop**
25. **D · If the name doesn't match:** a pop-up (red !): "Identity verification has failed because the name did not
    match the ID. Name in the profile is Jason Layne DeGraff and name during verification is JASON LAYNE DE GRAFF.
    Please correct your name and try again." OK. (Fix the profile name, Refresh QR Code, repeat 8–24.)
26. **D · Verified:** a pop-up (green shield): "Congratulations! Your account is now verified. A verification badge has
    been added to your account." OK. The meter's last stage, Identity Verified, fills.

## 2. What to take for Traversence

| Pattern | Why it's good | Where it fits here (already set) |
|---|---|---|
| A security meter with named stages and the next step under it | One look says where you are and what's next (R23) | Account settings; the claim flow (0070) |
| The failure cause warned **before** the step | Prevents the most common failure | Any check against a document |
| Recovery stated up front, with its button | Never a dead end (R26) | Every multi-device step |
| QR or SMS link to continue on the phone | Desktop users finish with the phone's camera | Twilio Verify number (#128, #142) |
| Our brand leads, the provider is named at the foot | Trust stays with us; honest about who processes | Outside services (0152), the App store (0169) |
| Consent split into required and voluntary, in plain parts | Clear, lawful consent | 0142's acceptance log; 0108 text consent |
| Our own camera explainer before the browser's prompt | Fewer "Never allow" taps | The uploader and camera (R31) |
| Automatic capture, one step per screen, a clear result each time | Few taps, no guessing | The phone at 390 (R17) |
| A mismatch message naming both values and the fix | Fixable in one retry | Every match check |
| A badge when verified | Visible trust | Verified listings (0070) |

**Do better than the reference:** compare names normalised (ignore spaces, capitals and punctuation), so "DeGraff" and
"DE GRAFF" match the first time, and show both versions only when they really differ.

## 3. Our own verification, with no outside service (Jason, 2026-12-03: "we could create verification process for ourselves so no outside system is needed")

The same steps, built in-house. What each part takes:

| Step | How we'd do it | Cost | Difficulty |
|---|---|---|---|
| Desktop → phone hand-off | Our own single-use QR and a texted link (Twilio, #142) | ~1¢ a text | Easy |
| Consent | Our own text in the acceptance log (0142), required vs voluntary | $0 | Easy |
| ID capture | Phone camera in the browser, auto-capture when the card is steady and sharp | $0 | Medium |
| Read the ID | The back's PDF417 barcode (US licences follow the AAMVA standard: name, date of birth, address, ID number, expiry), decoded in the browser with an open-source reader | $0 | Medium |
| Name match | Barcode name vs profile, normalised (spaces, capitals, punctuation) | $0 | Easy |
| Selfie vs ID photo | An open-source face-match model, run in the phone's browser so no face data leaves the device | $0 | Hard |
| Liveness (a real person, not a photo) | Simple challenges (turn your head, blink) checked in the browser | $0 | Hard; weakest part |
| Review | Anything unsure goes to our team's queue with the evidence, as claims do (0070) | staff time | Easy |

**What it's for (Jason, 2026-12-03):** "it's really for business claims and identify within our system adding to credibility scores": verifying a business claim (0070) and a person's identity inside Traversence, each verified step adding to the trust/credibility score (architecture.md §7, the Trust-Weighted model; 0142's Trust score). Not regulated identity checks.

**Stepped plan:** (1) barcode read and name match plus staff review (no biometrics; most of the value); (2) the selfie
match on the device; (3) liveness. Keep only the result, the date and the method; never store ID images or face data
(nothing to leak; biometric laws such as Illinois's and Texas's mostly avoided).

**Limits to state honestly:** a home-built check is weaker against forged IDs and spoofed selfies than a specialist's;
it suits a trust badge and claims, not regulated identity checks (KYC for payments stays with Stripe and Square, 0135).

**Not set, so open before any build:** verifying a *person's* identity is a paid outside service and biometric data
(high-risk territory, 0180; R36 no expense without income), so it's a Founder decision (Tier 5) first. Today we verify
*businesses*: the Verify number and a rep's in-person visit (0070, #128).
