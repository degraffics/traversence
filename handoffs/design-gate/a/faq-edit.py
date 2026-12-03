#!/usr/bin/env python3
"""Part (a)'s FAQ entry (the design review before Building), applied to the newest live faq.md just before zipping (R16).
   python3 faq-edit.py <live faq.md> <out faq.md>"""
import sys
src, out = sys.argv[1], sys.argv[2]
s = open(src, encoding='utf-8').read()
anchor = "### I'm on the Traversence team. What is the Team page?"
assert s.count(anchor) == 1, 'anchor'
assert "held for its design review?" not in s, 'already there'
entry = """### I'm on the Traversence team. Why is a ticket that changes a page held for its design review?
Since Dec 3, 2026, a ticket that changes a page is designed before it's built, and checked by the specialists who make sure the site is built right, not only by the designer. Before it can move from Planning to **Building**, three things are recorded on it. First, the **UI/UX designer** makes its mockup at 1280 and 390 pixels wide, in the site's own look, from the ticket's Done when. Second, each specialist the **Project Manager** names reviews that mockup and passes it or asks for changes. The **Simplicity Guardian** checks for one clear next action. The **Editor** checks the words: plain, easy to read, clear headings and labels, and text big and dark enough to read. The **advocates** check it as the kinds of accounts that use the page (a visitor, a member, a business, staff). The **Privacy Guards** check anything private or protected. Third, once they've all passed, the Project Manager approves it. A new mockup asks every specialist again. Until then the ticket's row says **Held** in amber with what it's waiting for, like "a design review from the Editor (26)", and the ticket's own page shows each step under **Design review**. The Founder isn't part of this sign-off; a ticket in a high-risk area also gets its executive's review, as before. A ticket that changes no page isn't held; the Project Manager can say so, with its reason. When the build goes to staging, its check now also runs the ticket's Done-when checks, the design rules (the phone width, the brand's colours and icons, the table style, folding sections, contrast, text size and reading level) and keeps before-and-after screens of its pages at both widths.

"""
s = s.replace(anchor, entry + anchor)
open(out, 'w', encoding='utf-8').write(s)
print('faq: 1 entry added')
