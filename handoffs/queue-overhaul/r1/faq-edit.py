#!/usr/bin/env python3
"""R1 (dispatch)'s FAQ entries, applied to the newest live faq.md just before zipping (playbook §3; R16).
   python3 faq-edit.py <live faq.md> <out faq.md>"""
import sys
src, out = sys.argv[1], sys.argv[2]
s = open(src, encoding='utf-8').read()
old = "It then becomes one Work ticket at Planning, with its plan, tier, decisions and files linked."
new = ("It then becomes one Work ticket at Planning, with its plan, tier, decisions and files linked, and it goes at once to the "
       "Project Manager, which checks it (Dec 3, 2026; see \"What happens to a ticket once it's approved?\").")
assert s.count(old) == 1, 'approval sentence'
s = s.replace(old, new)
anchor = "### I'm on the Traversence team. What is the Team page?"
assert s.count(anchor) == 1, 'anchor'
entry = """### I'm on the Traversence team. What happens to a ticket once it's approved, and what does "ready to run" mean?
The moment the Founder presses **Approve and queue it**, or someone gives a ticket to a person or a role (**Take it**, **Move**, **Give it to the Team**), it's dispatched (Dec 3, 2026). If nobody has it, the **Project Manager** takes it. Only one can hold a ticket, and it never takes one a person or a session already has. The Project Manager then runs its **Pre-Build Scope Gate** at once. The gate checks that the ticket has a goal, a Done when, a decision (or "No decision applies") and someone who has it, and that its conversation is **still missing nothing**. It also checks that it's Tier 1 or 2, touches no high-risk territory (those get an executive's Tier 4 review first), isn't a Founder ruling (Tier 5), moves no real money, and that the release pipeline isn't paused (a charge, refund or payout always keeps a person's check). When everything passes, the ticket moves from Planning to **Building** by itself and its row says **Building · ready to run**. When something doesn't, it stays at Planning and its row says **Held**, in amber, with the exact reason, like "Still missing: Done when". Fix what it names and give it to someone again, or wait: every 10 minutes the queue's drain checks each held ticket again, at most once an hour each, and moves it on once it passes. The drain costs nothing (no AI). The site can't start a Claude session itself, so a Ready to Run ticket is offered to the session manager. It's on the hourly list the session manager reads, written again within minutes when a ticket becomes ready, and offered again each hour until a build session takes it. That session names its release and the ticket moves on as before. The Project Manager stays the owner of every ticket from start to finish; a Claude session that takes one shows as **worked by** that session beside it, and its **area role** (like the Accounting Manager for money work) is set from the page or by a session. Each session records its work on the ticket (when it started and finished, what it decided and why, its files, releases and results, and any question it asks about the ticket, which waits there until it's answered); open the ticket to see them under **Sessions on it**. A session can also open a ticket itself: it goes through the same Project Manager and the same checks as **Create new ticket**, so a Tier 1 or 2 ticket with nothing to check is queued and dispatched the same way, and anything else waits under **New tickets** for the Founder. Changed your mind? **✎** beside its stages sends it back to Planning with your reason, and the approval's **Undo** still works for a day while only the Project Manager has touched it.

"""
s = s.replace(anchor, entry + anchor)
open(out, 'w', encoding='utf-8').write(s)
print('faq: 1 sentence changed, 1 entry added')
