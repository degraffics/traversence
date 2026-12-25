# #2464: the sign-in code email fits a phone (mockup r3)

r3 replaces r2 (move 22104, commit 1011955c7e). Only the FAQ sentence changed (the editorial-director, move 22107): "On a phone at its usual text size, the email fits the screen's width, and you can press anywhere on the button." The other nine shots are byte for byte r2's.

r2 replaces r1 (move 22102, commit 432347d83f). The draft took r1's three suggestions: the paragraph's line height grows with the text, the button's words are centred when they wrap, and the FAQ sentence comes after "…sends a new code." Only the large-text and FAQ shots changed; the other eight are byte for byte r1's.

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
- Changed: on a phone the card is the phone's width; the whole button can be pressed; a long name breaks instead of widening the card; at large text the paragraph's lines stay apart and the button's words stay centred; one new FAQ sentence.
- Didn't: at 1280 the sign-in shots of live and the draft are the same file, byte for byte. Words, colours, the code box and the order are the same.

## Still open
At normal text size I see nothing wrong.

1. **Large text still scrolls 28 px sideways** (live: 122), because the code box can't shrink. All six digits show. The plan states it and leaves it. The FAQ sentence now says "at its usual text size", so it's true as written.
2. Already on live, outside this ticket: the 12 px brown lines (`#8A7355` on `#FFFBF2`) have a contrast of 4.36 to 1, just under the usual 4.5 (going to the Project Manager as its own item); the digits sit about 5 px left of centre, from the spacing after the last one.
