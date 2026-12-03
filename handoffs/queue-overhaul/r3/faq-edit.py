#!/usr/bin/env python3
"""#187's FAQ edit on the newest live faq.md (R16): a new entry after "How do I create a new ticket?". python3 faq-edit.py <live> <out>"""
import sys
src, out = sys.argv[1], sys.argv[2]
s = open(src, encoding='utf-8').read()
a = "### I'm on the Traversence team. What happens to a ticket once it's approved, and what does \"ready to run\" mean?"
n = ("### I'm on the Traversence team. What is the ADR check on my ticket?\n"
     "Since Dec 3, 2026, the site checks every new ticket against what's already decided before it's built: the decisions (ADRs), the FAQ and the build rules. "
     "It's the same check whether the ticket starts in **Create new ticket** or from a Claude session. It answers in one of two ways. "
     "**Already set** names the decision or FAQ answer the work builds on, like \"already set: 0179 (Work queue tickets and the release batch)\". "
     "**Open** says nothing settled covers it yet, so anything new it adds is suggested as a change to a decision and decided at its tier before it's built. "
     "You'll see the answer first under **Conflicts and what is already set**, and in the plan's needs. "
     "Most tickets are answered by the site's own index of the decisions at no cost. "
     "When the index finds a real conflict (it names a decision that's been replaced, or more than one decision could cover it), the site's AI reads them, inside the month's AI cap, and each answer is counted. "
     "When the site still can't tell, or the ticket is Tier 4 or 5 or touches a high-risk area, it asks the **ADR manager**. "
     "Once the ticket is approved, the answer is recorded on it under **Sessions on it**. A question for the ADR manager waits there too. "
     "Until it's answered, the ticket stays at Planning with \"The ADR manager's check\" as its reason. "
     "The moment the ADR manager answers, the ticket is checked again and moves on if nothing else holds it.\n\n")
assert s.count(a) == 1 and "What is the ADR check on my ticket?" not in s
open(out, 'w', encoding='utf-8').write(s.replace(a, n + a))
print('faq: 1 entry')
