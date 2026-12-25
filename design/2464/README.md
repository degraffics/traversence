# #2464: the sign-in code email fits a phone (mockup r1)

For the design gate, from `handoffs/2464-plan.md` r3. The emails are the HTML the real `Mailer::sendCode` makes, from the draft and from live's copy, drawn in Chromium. Nothing was sent. **This is not a mail program:** Outlook, Gmail, Apple Mail and Yahoo haven't been seen. Names and the staff number are invented; 297597 is a sample code.

Draw them again: `node design/2464/draw.mjs <draft app dir> <live app dir>`

## The shots
All at double density. Each shows only what the window shows, so what runs off the right edge is cut, as on a phone. The thin white edge is the browser's own page margin.

| Shot | What it is |
|---|---|
| `signin-draft-1280.png`, `-390.png` | The staff sign-in email, with its button |
| `signin-live-1280.png`, `-390.png` | The same email as live makes it today |
| `claim-draft-1280.png`, `-390.png` | A code to claim a business: no button |
| `claim-long-name-draft-1280.png`, `-390.png` | The same, with a 56-letter name without a space |
| `signin-draft-large-text-390.png` | The draft with every font size doubled and nothing else changed: a stand-in for a phone set to large text |
| `faq-draft-1280.png`, `-390.png` | FAQ 130/0590: a plain render of its text, not the site's FAQ page. The yellow marks the new sentence for reviewers; it won't be on the site |

## Measured (px)

| | Page width | Side scroll | Card width | Button's link (w x h) |
|---|---|---|---|---|
| Sign-in, live, 1280 | 1280 | 0 | 480 | 166 x 20 |
| Sign-in, **draft**, 1280 | 1280 | 0 | 480 | 222 x 44 |
| Sign-in, live, 390 | 512 | 122 | 480 | 166 x 20 |
| Sign-in, **draft**, 390 | 390 | 0 | 350 | 222 x 44 |
| Claim, draft, 1280 / 390 | 1280 / 390 | 0 / 0 | 480 / 350 | no button |
| Claim, long name, draft, 1280 / 390 | 1280 / 390 | 0 / 0 | 480 / 350 | no button |
| Sign-in, live, large text, 390 (no shot) | 512 | 122 | 480 | 332 x 39 |
| Sign-in, draft, large text, 390 | 418 | 28 | 386 | 360 x 104 |
| All three draft emails, 320 (no shot) | 320 | 0 | 280 | 222 x 44 (sign-in) |

The drawn button is 222 x 44 in both; in the draft all of it is the link.

## What changed, what didn't
- Changed: on a phone the card is the phone's width; the whole button can be pressed; a long name breaks instead of widening the card; one new FAQ sentence.
- Didn't: at 1280 the sign-in shots of live and the draft are the same file, byte for byte. Words, colours, the code box and the order are the same.

## Problems seen
At normal text size the design does its job and I'd keep it. These are for the reviewers; the draft code wasn't touched.

1. **Large text: the paragraph's lines run into each other** ("It works for 10 minutes…"). Its line height is fixed at 21 px. Live has the same line, so it isn't new, but r3 fixed this very fault for the button only. **Suggest:** `line-height:1.5` there (21 px at its size).
2. **Large text: the button's two lines sit to the left**, while everything around them is centred. **Suggest:** `text-align:center` on the link. I tried 1 and 2 on a copy: every other shot stayed byte for byte the same.
3. **Large text still scrolls 28 px sideways**, because the code box can't shrink. All six digits show. The plan says so already.
4. **The FAQ sentence splits a pair.** "It works in the browser where you started signing in" was about the button; after the new sentence, "It" can be read as the email. **Suggest:** put the new sentence after "…signing in there sends a new code."
5. **"Fits the screen" isn't quite true at very large text** (3). The content editor's call.
6. Already on live, outside this ticket: the 12 px brown lines (`#8A7355` on `#FFFBF2`) have a contrast of 4.36 to 1, just under the usual 4.5; the digits sit about 5 px left of centre, from the spacing after the last one.
