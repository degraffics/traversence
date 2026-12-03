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
