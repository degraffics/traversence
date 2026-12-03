#!/usr/bin/env python3
"""R2 (the table)'s FAQ edits, applied to the newest live faq.md just before zipping (R16). python3 faq-edit.py <live> <out>"""
import sys
src, out = sys.argv[1], sys.argv[2]
s = open(src, encoding='utf-8').read()
EDITS = [
 ("The list shows what needs you first, late at the top, the first 10 then **Show all**; **Everything open ▾** filters it (Late, Open, Taken, Being fixed). ",
  "Since Dec 3, 2026 the queue is a table in five folds: **Needs Founder** (a ruling only the Founder gives; open), **Active Now** (what a session or a person is working, with how long; open), **Ready to Run** (the Project Manager's check passed and a build session takes it next), **Backlog / Stale** (waiting with the Project Manager, each with what it still needs; quiet a week and past due, or a duplicate, marked Stale) and **Done and withdrawn this week**. Each table's columns are ID, Title, Stage, Assigned role, Area, Status, Last activity, Age and Next action; a heading sorts it, its search finds a ticket by #number, title, role or area (press **/** to jump to it), its **Show ▾** filters it (held, late, stale, Launch or After launch, money, engineering, each ticket type) with counts, and long tables page. On a phone each row is a card. "),
 ("Its one button is the next step (**Take it**, then **Name its release**); **✎** edits what it says, the old words kept in its **History** (the clock icon); **⋯** has the other moves: **Move to a session…**, **Name its release…** and **Withdraw, with a reason…**.",
  "Its one button is the next step (**Take it**, **Assign…**, **Name its release**, **Answer it** or **Open it**); **⋯** has the other moves: **Assign to a role…**, **Take it myself**, **Move to a session…**, **Name its release…**, **Edit it** and **History** (on its page), **Hand off to another lane…** and **Withdraw, with a reason…**. **Assign** lists the 3 or 4 roles that fit its area first (money and bookkeeping: the Accounting Manager, then the Project Manager; engineering and pages: the Release & QA Engineering Lead, then the Project Manager), then **Find a role** and **Show all roles**; it closes with ×, Esc or a click outside. Each press answers in a message at the top of the screen and the tables read their rows again where you are, with no page reload. The **Assigned role** always says who owns it now (the Project Manager owns every ticket) and which session is working it; the **Area** says where it belongs and its area role. In the Backlog each ticket is marked **Launch** (it ticks a launch checklist item, fixes a live harm or protects money) or **After launch**; until the executives' Launch Checklist is ready the label says provisional."),
 ("The list shows each task's priority, its goal how many of its steps are confirmed and its decisions.", "A ticket's page (press its name) shows its priority, its goal, how many of its steps are confirmed and its decisions."),
 ("The filter (one button) also shows each type and each stage, with counts, and the round people icon beside it opens the **Team**.", "The round people icon opens the **Team**."),
]
for o, n in EDITS:
    assert s.count(o) == 1, o[:60]
    s = s.replace(o, n)
open(out, 'w', encoding='utf-8').write(s)
print('faq: %d edits' % len(EDITS))
