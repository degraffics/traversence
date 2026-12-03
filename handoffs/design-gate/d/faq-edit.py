#!/usr/bin/env python3
"""Part (d)'s FAQ line (R16): the design review entry says where the before-and-after screens show.
   python3 faq-edit.py <live faq.md> <out faq.md>"""
import sys
s = open(sys.argv[1], encoding='utf-8').read()
old = "and keeps before-and-after screens of its pages at both widths.\n"
assert s.count(old) == 1, 'the design review entry'
s = s.replace(old, "and keeps before-and-after screens of its pages at both widths: open **Before and after** on the release's card on the Releases page, or on its ticket's page, to see each page as it was just before the change and after it.\n")
open(sys.argv[2], 'w', encoding='utf-8').write(s)
print('faq: 1 entry extended')
