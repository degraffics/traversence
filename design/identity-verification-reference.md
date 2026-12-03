# Reference: identity verification (Jason, 2026-12-03)

Jason, 2026-12-03, after verifying his own account on the Arizona Corporation Commission's business portal: "this is a
good verification process for us. document it as a reference." A reference to build to, not a decision: building it
is a Work-queue ticket, ADR-checked first (R3, R20). Screenshots aren't kept here: they show his ID, face and a live
verification code. The same flow, step by step, with the sign-up ideas: `research/ideas/2026-12-03-signup-preferences.md`.

## 1. The account page: a security meter, and a clear next step

Desktop, the account's Account Information page:
- **A security meter** (a half-ring gauge) with its stages labelled around it: Password → Email & Phone Verified →
  Identity Verified. The centre names the level ("Standard Security", with a lock) and one line under it says what
  raises it ("Verify your phone number and identity to achieve the highest level of security").
- **A status card** (green edge and shield, "STANDARD SECURITY"): what's done ("You've successfully set up two-factor
  authentication") and what's recommended next.
- **Before the step, the one thing that makes it fail:** an underlined line, "Please ensure your first name, last name,
  middle name, and suffix are entered exactly as they appear on your ID card. In the next step, your name will be
  verified against your ID."
- **What to have ready:** the accepted documents listed (state driver's licence or photo ID, Permanent Resident Card or
  Visa, Passport or Passport Card).
- **Recovery, stated up front:** "If you exit the verification process on your phone for any reason, you must use a new
  QR code… click Refresh QR Code", with the **Refresh QR Code** button beside it.

## 2. Hand-off to the phone

Right panel, "ID Verification" under the agency's seal: **Continue on your phone**: "Scan the QR on your camera, or send
yourself a link to get started", with two tabs, **Scan QR** and **Send SMS**. The QR is single-use. "verified by
incode" sits at the foot: the provider is named, the agency's seal leads.

## 3. On the phone (the provider's pages, the agency's seal on each)

1. **Start**, with a language choice.
2. **Consent for biometric processing** in plain parts (purpose; data collected: face geometry and the ID's barcode
   data; retention: the earlier of "as long as needed" or each state's limit). Two separate boxes: the provider's
   Privacy Policy and Terms (**required**); use of the data to improve the provider's products (**voluntary**,
   withdrawable). Continue is greyed until the required box is ticked.
3. **Select how to verify:** Identity Card or Passport.
4. **Front of the ID:** an illustration, "Ensure your ID is readable", "The photo will be taken automatically", **Let's
   scan**. The site's own camera explainer ("This lets you take a photo of your ID and face for verification purposes",
   Allow / Don't allow) comes **before** the browser's permission prompt.
5. **Capture:** a frame, a countdown, "Don't move your ID for a few seconds", "All data is encrypted" →
   **Analyzing…** (progress bar) → **Successfully processed! Now let's capture the back**.
6. **Back of the ID**, the same way.
7. **Take a selfie:** "Keep a neutral expression, find balanced light and remove any glasses and hats"; "Stay still,
   selfie will be taken automatically"; a face outline to fit.
8. **Verifying identity:** the selfie beside the ID photo → **Matched!** with "Liveness success" → **Continue**.
9. **Done:** "Thank you for submitting your information. Please see your account screen for your verification status."

## 4. Back on the account page

- **On a mismatch:** a pop-up naming both versions and the fix: "Identity verification has failed because the name did
  not match the ID. Name in the profile is Jason Layne DeGraff and name during verification is JASON LAYNE DE GRAFF.
  Please correct your name and try again." (One retry after correcting the profile.)
- **On success:** "Congratulations! Your account is now verified. A verification badge has been added to your
  account." The meter's last stage, Identity Verified, fills.

## 5. What to take for Traversence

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

**Not set, so open before any build:** verifying a *person's* identity is a paid outside service and biometric data
(high-risk territory, 0180; R36 no expense without income), so it's a Founder decision (Tier 5) first. Today we verify
*businesses*: the Verify number and a rep's in-person visit (0070, #128).
