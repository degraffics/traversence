#!/usr/bin/env python3
"""#194 release 1's FAQ (R16), on the newest live faq.md: the refund answer names the approval matrix, and a new entry says
who approves what.   python3 faq-edit.py <live faq.md> <out faq.md>"""
import sys
s = open(sys.argv[1], encoding='utf-8').read()
old = "Every refund, whatever the amount, waits for his OK (decisions/0178 §1), and so does a credit memo (his answer of 2026-11-24: it gives money back in effect)."
assert s.count(old) == 1, 'refund answer'
s = s.replace(old, old + " Since Dec 3, 2026 this is a row of the approval matrix, the one table every approval reads: only Jason, signed in on his own Founder staff login, approves or declines a refund or a credit, any amount; Finance, other staff and the Team's agents can only ask for one, and money never has Undo (a mistaken credit is reversed by a cancelling entry).")
anchor = "### I'm on the Traversence team. Why does a refund wait for Jason?"
assert s.count(anchor) == 1
entry = """### I'm on the Traversence team. Who can approve a change?
Every kind of change has one row in the approval matrix (Dec 3, 2026, approved by Jason): who may suggest it, who approves it, how it goes (a plan on a ticket, or a direct change you confirm), the checks before it's live, and where it's recorded. Every check on the site reads the same table, so the answer is the same wherever you ask. If something isn't yours to approve, it says who can, and the ways forward: open a ticket for the change, or change it now (with a confirmation) where your role allows it. A few rules hold everywhere: only Jason approves a refund or a credit, any amount (anyone else, and the Team's agents, can only ask); none of the Team's agents can suggest or approve a change to its own role, reach or level, or one in its own line of managers; money never has Undo; and a person's own words (a review, a post, a business's text) are never overwritten.

"""
s = s.replace(anchor, entry + anchor)
open(sys.argv[2], 'w', encoding='utf-8').write(s)
print('faq: 1 answer extended, 1 entry added')
