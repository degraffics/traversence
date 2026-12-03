#!/usr/bin/env python3
"""#188's FAQ edit on the newest live faq.md (R16). python3 faq-edit.py <live> <out>"""
import sys
src, out = sys.argv[1], sys.argv[2]
s = open(src, encoding='utf-8').read()
o = "Those never go live by themselves. Until the executive suite's Tier 4 review is built, each comes to the Founder as a Founder ruling (Tier 5) in the Work queue."
n = ("Those never go live by themselves. Since Dec 3, 2026 each waits for its executive's Tier 4 review first (decisions/0180 §3-§4): money for the CFO, "
     "data and privacy for the CIO, public addresses for the CTO, the mission for the CMO, tribal nations' land for the Privacy & 0066 Guards. "
     "Its line on the Releases page says it's held, who reviews it and on which Work ticket. The executive records the review on the release's ticket: "
     "a pass lets it go live on its checks (its record says \"Kept in Tier 4 by the Prior Ruling Check\"), a hold keeps it with the executive's reason, "
     "and only a review that finds it needs a Founder ruling sends it to the Founder as a Decision Brief (Tier 5) in the Work queue. "
     "Real money moving still always needs a person (decisions/0178). The Bookkeeper only documents money: it may write its own bookkeeping entries (each with who and why, reversed rather than deleted), but a release that would make it move or change money or an order's payment state, or call QuickBooks or a payment provider to do so, fails its checks, and a change to its calculations or entries waits for the Accounting Manager's review.")
assert s.count(o) == 1
open(out, 'w', encoding='utf-8').write(s.replace(o, n))
print('faq: 1 edit')
