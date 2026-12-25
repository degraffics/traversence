# #2464: the sign-in code email fits a phone (built and live, 2026-12-25)

**Live** as Release #855 (09:27 UTC, byte-checked by the site, sync b550188): `signin-code-email-2464.zip`, sha256 0144e72c…, PR #2920.
Plan and why: `2464-plan.md`. Map: `2464-map.json`. Design: branch `claude/design-2464`, `design/2464/`. Code: `Mailer::sendCode` only.

## Checked on live (09:29 UTC, by the builder)
- `tools/notify-tests/signin_code_email.mjs` on the synced live file: 23 of 23, in two font setups. The email is 390 wide at 390 (it was 512) and the
  button is 44 px high and pressable all over (only its words were).
- https://traversence.com/faq.php shows "you can press anywhere on the button".
- Another role still has to judge Verifying; this is the builder's own read.

## Open
- **No real mail program has shown this email.** The check is the Founder's own next code email, in Outlook for Windows and on a phone, by 2027-01-08; Release & QA
  owns the record (move 22097). The Outlook frame (`<!--[if mso]>`) is only checked as text.
- At doubled text on a phone the email still scrolls 28 px sideways (it was 122). This, the button's contrast (4.36:1) and the digits 5 px off centre
  are outside this ticket; the Project Manager has them.

## What the system learned
- **"Pixel for pixel the same" is true for one font only.** The old button's height followed the reader's font (42 to 45 px in those tried). The first send was
  refused (move 22130) because the test was written on a machine with Inter; release-send's most likely had another font (its private output wasn't read). Run a
  layout test in at least two fonts before the handover (`FONTCONFIG_FILE` can force one), and fix heights with a line height, not the font's own.
- **`max-width:100%` doesn't shrink a table cell's content in an email.** `width:100%;max-width:480px` with `width="480"` does, with a fixed-width table
  around it for Outlook.
- **Claim a function as `path::function`.** A single colon is taken as another file, and `zipcheck.py` then blocks the zip.
- **To see a release arrive in the mirror, match the file's sha256, not a phrase:** the phrase was already elsewhere in the old file, a false "live".
