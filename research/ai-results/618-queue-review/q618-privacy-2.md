```json
{"area": "Privacy",
 "groups": [
  {"title": "Stop the privacy-check and Unstick loop: no check on a ticket that names no surface, no Unstick of an Unstick",
   "goal": "Live harm: the loop has opened new tickets roughly hourly since 2026-12-08 (ids #561 to #680). Each one is held, stalls, raises an incident and asks for help, so the Work queue fills with tickets that ship nothing (item 10, #618).",
   "done_when": "Once the fix is live, no new 'Privacy and 0066 check for task #N: Unstick task…' or 'Unstick task #N: Privacy and 0066 check…' ticket opens for a period set in a Thresholds setting, suggested for Tier 4 on #618. Every open chain ticket is closed as consolidated into this one. A privacy check still opens for a ticket that names a page, file or table.",
   "brief": "The Privacy & Decision 0066 Guards (release #358) open a check on each Unstick ticket 'by its words', because its title quotes earlier check titles. The Project Manager's stall step (decisions/0180 §5) then opens an Unstick for each stalled check. Each new ticket is held at Planning for a goal, a Done when and a 1280/390 mockup (design before build, releases #395/#401) that it can never get. Change the guard so it skips tickets made by itself or by the stall step that name no surface. Change the stall step so it opens no Unstick for an Unstick or a generated check. Make the design hold skip tickets that change no screen, then close the open chain.",
   "priority": "urgent",
   "priority_why": "The loop keeps opening tickets, incidents and help requests every hour it runs.",
   "due": null,
   "tier": 4,
   "tier_why": "It changes when a privacy and 0066 check opens, which is high-risk territory (privacy, tribal nations' land under 0066). The check's rule itself stays the same, so this is not a Tier 5 rule change.",
   "owner": "project-manager",
   "replaces": [561, 562, 564, 565, 566, 568, 570, 571, 573, 574, 575, 576, 577, 578, 579, 580, 581, 582, 583, 584, 586, 588, 589, 590, 592, 594, 595, 596, 597, 598, 599, 600, 601, 602, 615, 616, 620, 625, 626, 629, 630, 631, 634, 635, 636, 638, 639, 643, 645, 647, 648, 658, 659, 663, 664, 665, 666, 671, 674, 675, 677, 680],
   "lead": 590,
   "cross_area": [437, 461, 462, 480, 481, 482, 483, 485, 486, 492, 493, 494, 498, 499, 501, 502, 503, 504, 505, 506, 507, 508, 509, 510, 511, 512, 514, 517, 519, 520, 521, 522, 523, 524, 525, 527, 528, 529, 530, 531, 532, 533, 534, 535, 536, 537, 538, 539, 540, 541, 542, 543, 544, 545, 546, 547, 548, 549, 550, 551, 552, 553, 554, 555, 556, 557, 558, 559, 560, 563, 567, 569, 572, 585, 587, 591, 593, 617, 619, 627, 632, 681]},
  {"title": "One privacy and 0066 answer for #8, #374 and #613: a person records whether each touches the area",
   "goal": "Protects privacy and the 0066 held names on three real tickets before they ship. These tickets name no Launch Checklist item.",
   "done_when": "Each of #8, #374 and #613 carries a person's recorded answer: either 'does not touch privacy or 0066', or the surfaces to check. Where a ticket touches the area, the check is passed before it ships: no held name, and no personal detail in its page, API answer, page source or log.",
   "brief": "The Privacy Guards opened checks on #8, #374 and #613 by their words only ('no file, page or table named: a person confirms whether it touches the area at all'). No screen is involved, so the mockup hold does not apply. A person reads each parent's plan and records the answer once, on the parent. #613's ask may overlap release #446 ('The Team's steps apply their own result within their tier', live); confirm before checking it.",
   "priority": "routine",
   "priority_why": "No live harm. The parents have not shipped, and the 'urgent' on #642 is a level inherited from its parent, not a judgement from its words.",
   "due": null,
   "tier": 4,
   "tier_why": "High-risk territory: privacy and tribal nations' land (0066).",
   "owner": "project-manager",
   "replaces": [623, 642, 644],
   "lead": 642,
   "cross_area": [439, 476, 487, 491, 497, 641]}
 ],
 "already_done": [
  {"id": 670, "evidence": "Release #476 'Queue truth, part 1: four priority levels, late and stalled as flags, Working only with ac…' is live. It is the fixed build of withdrawn #472 (and #474)."},
  {"id": 669, "evidence": "The same release was sent again as #476 and is live. Release #477 'Before and after: a test account's sign-in that can't reach staging is tried again' is also live."}
 ],
 "no_longer_needed": [
  {"id": 682, "why": "It checks #670, whose fixed build shipped as release #476 (live), so nothing is left to check before ship."}
 ],
 "keep": []}
```