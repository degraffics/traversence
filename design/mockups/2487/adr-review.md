# #2487: ADR manager's review of the mockup (Design), 2026-12-25

**Verdict: changes.** Sixteen things on the page go against a source, and one behaviour has no source. The rest is set, as listed.

Read: all 43 states at 1280 and 390, as opened and with every fold open, their greyed reasons, and the mockup's script. Rulings: moves 22183,
22186, 22199, 22217 and 22223 in full; 0184 on `origin/main` at `d064c52617`; the live mirror `b550188`. The live site wasn't read.
A finding in `audit.md` isn't a source by itself. Where the README cites only the audit, the source is named here.
"Fix n" is in the list below.

## The list

| Behaviour | Set by | Verdict |
|---|---|---|
| One line: where it stands, who acts next | #2330; 0184 §2; moves 22186 (7), 22223 | Set |
| Views and counts: Needs me, Late, Running now, Since yesterday, All open | Moves 22217, 22183 (5) | Set |
| Late, in words, by the ticket's own due date | 0184 §2 "shown late"; move 22217 | Set |
| "Late: no question is open. Project Manager restarts it." | Move 22223 | Set |
| Jason's card: what waits for him, or nothing | 0184 §7 note; R23 | Set |
| Eight columns; "Waiting on" under Assigned | The wireframe; move 22217 | Set |
| Heading holds sort and filter; an active filter shows as a tag | Move 22183 (3); table-standard §4 note | Set |
| Order, badge | 0184 §1 | Set |
| Title opens the ticket; the ▾ opens the row in place | #2330; table-standard §6 | Set |
| Paging and count | table-standard §9 | Set |
| One ticket at a time, Now and Next | 0184 §1 note (#2426) | Set; Next is wrong in one state: fix 2 |
| Paused: who starts it, and what happens to running work | 0184 §1 note (#2426), item 3 | Against it: fix 1 |
| "Active 9:15 AM" | R27 | Against it: fix 3 |
| Status "Pending, Requester reply" | 0184 #2445 note, item 1 | Against it: fix 4 |
| No match, empty, failed to load: each with a way on | R26 | Set, except "logged for the team": fix 5 |

## Jason's answer

| Behaviour | Set by | Verdict |
|---|---|---|
| Review, Decide, Done; the marks approve nothing | Moves 22166, 22184, 22186 (1) | Set |
| What he'd approve, read in place; file links as a fallback | Move 22166; R21 | Set |
| Question, options, recommendation, buttons | 0184 §5 | Set |
| "Decision: nothing changes on the site yet" | R20 | Set |
| Nothing chosen for him; one ask at a time | Move 21976; 0184 #2445 note, item 3 | Set |
| Only his own login answers; words passed on approve nothing | 0184 #2445 note, item 3 | Set |
| "The question itself never expires" | Move 22199; 0184 §2 note | Set. No reminder is drawn, and none is promised |
| Changes: one CEO task with his words, then a new question | Move 22186 (2); 0184 #2445 note, item 3 | Set |
| "Work starts on this ticket's next turn", after ticket 6 | 0184 #2445 note, item 3; #2426 note | Set |
| "If it all passes, this ticket is resolved. You don't need to come back." | 0184 §2: Verifying to Resolved; closes after 3 days | Set |
| No Undo yet; a newer answer counts until work starts | 0184 #2445 note, item 3 | Set |
| Status goes back to Escalated after his answer | 0184 #2445 note, item 2 | Set |
| A send button works once; "We can't tell if your answer arrived" | R24 (`TvAsk.busy`); R26 | Set |
| Two asks: one answered, one left | 0184 #2445 note, item 3; move 22183 (8) | The count is wrong: fix 6 |
| Ask again, Withdraw the question | Move 21931 (1) | Against it: fix 7 |
| Typed words kept on the device and restored | None. Only audit A6 | Suggest: fix 17 |

## The ticket page

| Behaviour | Set by | Verdict |
|---|---|---|
| No command strip, on this page only | Move 22186 (6) | Set |
| Title: ✎ with a reason; the thread keeps old and new, with Undo | Move 22186 (4) | Set |
| Tier: only the Project Manager or the Founder | FAQ `0050-support-ticket-changes-and-undo`; R14 | Set |
| "Finished when", "Stopped"; the record keeps its own words | Move 22217 | Set |
| Run checks, Test the result, Record what someone said: new words for live actions | Move 22217; 0184 §5 | Set |
| Withdrawn tasks leave both numbers; answered ones count | Move 22183 (8) | Set |
| "System steps too"; the raw line and session id in the fold | 0184 §2 (every change keeps its line); `adr-planning.md` §4 | Set |
| Greyed actions say why on a tap | 0109; R23 | Set, except the Reply reason: fix 10 |
| Save only after a change | R15; the wireframe; move 22203 | Set |
| Mark done starts the test | 0184 §2 | Set |
| Reply and Record apart; each says who sees it | 0184 §5; #2445 note, item 3 | Set |
| Copy the link for Jason | R21 | Set |
| An escalation: question, who, by when, Answer for that role only | Move 22223 | Set, except the Status control beside it: fix 13 |
| Answered: back to where it was | 0184 §2 | Set |
| Restart it | Move 22223; 0184 §2 | Its words are wrong: fix 15 |
| Undo on thread lines and withdrawn tasks | Move 21931; 0184 §2 note (#2427) | Against them: fixes 8 and 9 |
| Stopped: the builder tries once more, then someone else | 0184 note of 2026-12-23, ~16:50 UTC | The second step is against it: fix 11 |
| "Ask the Project Manager for the role", Ask for the role | 0180's note, item 6 | Against it: fix 12 |
| Resolved: the requester closes it, says it isn't fixed, or it closes in 3 days | 0184 §2 | Set, except "You can still open it again": fix 14 |
| Linked tickets and likely duplicates only | #2330 "to much text"; `find` reaches the rest | Set if merge and link stay: fix 16 |

## What must change

1. **`list-paused`.** "The Project Manager switches it on" breaks 0184 §1's #2426 note, item 3: only a release changes the pause, on a recorded
   Founder or Project Manager direction. Say: "Next: the Project Manager or Jason directs it, and a release starts it." Row 6, "Stopped by the pause",
   also breaks it: a pause holds tasks as Queued (0184 §2's note of 2026-12-24), and "Stopped" is No-go's word (move 22217). Say: "Queued: held by the pause".
2. **`list-jason-none`.** "Next: File email replies…" is wrong once he has answered. Ticket 5 is back in line ahead of ticket 7 (same priority, tier and
   due date, and older), as `t5-approved` says. Next is "Write a playbook for each ticket category".
3. **Every list state with rows.** "Active 9:15 AM" has no zone (R27). Write "Active 9:15 AM UTC" in the cell. Most opened rows don't show it either.
4. **Every list state that shows ticket 5 waiting.** Ticket 5's status reads "Requester reply". 0184's #2445 note, item 1, shows it as "Requester reply (Jason)".
5. **`list-fail`, `t5-fail-ours`.** "It has been logged for the team" breaks 0184 §5 (FAILURE-IS-A-TICKET): a failure is never only a log line. `list-fail`:
   "The team has a ticket for it." `t5-fail-ours`: "The team has a task for it on this ticket."
6. **`t5-two-answered`.** The count goes from "12 of 14" to "12 of 13". Task 510 is answered, so it counts as done (move 22183, item 8): "13 of 14 done, 1 waiting
   for Jason", with 510 under Done and his answer in the thread.
7. **All `t5-*` states with task 503 waiting.** As Jason, Ask again and Withdraw the question are greyed with a reason that names the Founder as allowed. Move 21931 (1)
   allows him: draw both working, away from his answer. For staff, the reason ends "ask the Project Manager on this ticket" (same move).
8. **`t5-staff`, `t5-withdrawn`, `t5-thread`, `t5-thread-system`, `t7-other`.** Undo on the withdrawn question (task 452 and its line) is drawn working for the Test Executive.
   Move 21931 (1) gives it to the CEO, the Project Manager and the Founder. Undo on a Tier line follows the tier's own rule. Draw both greyed, with the reason.
9. **`t5-*` task 229, `t6-*` task 183.** Withdrawn by the system for naming the wrong tier, with no Undo. 0184 §2's #2427 note, item 2: "Each keeps its Undo."
10. **Tickets 2, 4, 5, 6 and 7.** Reply's reason stops at "Nobody to reply to" (R26: never a dead end). Add what happens instead, as live does: the reply is recorded on
    the thread once every item passes; to reach the person, add a task.
11. **`t6-stopped`.** "If that fails too, the CTO takes it" breaks 0184's note of 2026-12-23, ~16:50 UTC: one retry, then it stops with one question to a named owner, no
    re-handing. The FAQ names the Project Manager. Say: "If that fails too, it stops and asks the Project Manager one question."
12. **`t6-noaccess`.** 0180's note, item 6: the CIO grants roles within the approved roster. Say "Ask the CIO for the role", and send the button's request there as a ticket.
13. **`t7-other`, `t2-long`.** Status offers a step that isn't this reader's: "the higher tier acted" beside an Answer greyed for them (move 22223), and "Closed: it is fixed" on
    a ticket only the requester confirms (0184 §2). Grey each with its reason, or name the event: "Closed: the requester confirmed".
14. **`t2-resolved`.** "You can still open it again" breaks 0184 §2: a closed ticket reopens only if the same problem is reported again. Say: "If the same
    problem comes back, report it and this ticket opens again."
15. **`t4-late`.** "It goes back to Resolving on its next turn": 0184 §2 sends it back at once, to where it was. Only its tasks wait for the turn. Say both.
16. **Every ticket state.** Some live actions are neither drawn nor listed under the README's "Not drawn" (R3: never drop): merging a duplicate, and its Undo; ✎ on "Finished when";
    Withdraw on a task that isn't stopped; ticking a task done with its proof; "They replied to us", which ends a wait for a reply; adding one task to several
    tickets. Draw where each one is, or list it as kept and say where it opens.
17. **`t5-draft`, `t5-fail*`, `t5-change`.** **Suggest a change to R26:** words typed on a ticket are kept on that device until they are sent or thrown away, and shown again on return.
    Tier II (the Project Manager). **Recommended: yes**, since nothing typed is then lost. A draft is never an answer.

Fixes 1 to 16 redraw to what is set and need no ruling. Fix 17 needs the Project Manager's.

**README, Behaviours.** Beside the moves, cite R24 and R26 (send once, not known), R15 (Save) and 0109 (greyed) where it cites only the audit. Add the ones it leaves out: the pause, the
retry after a stop, asking for a role, reopening, Restart it, and who may use Undo.
