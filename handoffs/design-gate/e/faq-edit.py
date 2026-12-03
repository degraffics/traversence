#!/usr/bin/env python3
"""The auto-approval's FAQ words (R16): python3 faq-edit.py <live faq.md> <out faq.md>"""
import sys
s = open(sys.argv[1], encoding='utf-8').read()
old = "Third, once they've all passed, the Project Manager approves it."
assert s.count(old) == 1, 'the design review answer'
s = s.replace(old, "Third, the moment the last of them passes, the Project Manager's approval is given by the site itself (its row says \"Approved by the PM (system): every role passed\") and the ticket moves on to Building at once.")
open(sys.argv[2], 'w', encoding='utf-8').write(s); print('faq: 1 sentence')
