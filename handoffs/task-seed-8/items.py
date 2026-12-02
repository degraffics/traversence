# task-seed-8's items (the release line, as Build & QA (21), for the session manager): the tickets for Jason's direction of
# 2026-12-02 through the CEO, "fix the release bottleneck; agents work from the system" (decisions/0179's note of that day,
# orders 1, 2, 4, 6, 7 and 8). The first is on live already (release #356's migration): named here so send.py knows its
# title; its INSERT is a no-op. Run: python3 items.py > items.json
import json
REC = ('records', 'area:records', 'Goals and records with the roles, live by Mon Nov 30 13:00 UTC')
TRA = ('transition', 'area:transition', 'The transition cutover: our business and conversations on the platform by Dec 15')
SRC = "decisions/0179's note of 2026-12-02 (Jason, through the CEO), order "
J = 'Jason, 2026-12-02, through the CEO: "fix the bottleneck… get back on track for fast and effective deployment". '
ITEMS = [
 (REC, "A passed after-look verdict isn't acted on (#351, #353 stuck at staged)", 1, '1',
  J + 'Order 1, top priority: releases in parallel. Several releases may be on staging at once, published in order; a file that moved on live is rebased or refused loudly, never silently (Releases::movedOnLive lost #351, #353 and #355, about 1.5 hours).'),
 (REC, 'Look only where it matters: no browser looks for releases that change no page', 1, '2',
  J + 'Order 2 (0179 rule 2 and its notes of 2026-11-28): a release that changes no page (backend only, rules, migrations adding rows) goes live on its code tests; one that touches pages gets the look at those pages only. Money, security, private data, access and 0066 checks are never skipped.'),
 (TRA, "The PM agent takes and assigns the queue's tickets", 1, '4',
  'Jason, 2026-12-02, through the CEO: agents work from the system first; sessions only support issues. The Project Manager (8) takes and assigns the tickets on the system (98 late, untaken); an agent\'s output enters the pipeline as a release on its ticket; a session only when its work fails its checks. What else blocks this, beyond AGENTS_API_LIVE, is logged as tickets.'),
 (REC, 'One daily digest instead of per-release Live emails', 2, '6 and 8',
  J + 'Orders 6 and 8: one daily digest of what went live and what needs Jason replaces the per-release Live emails; alarms stay immediate. It carries the measure: releases per day and the median time from inbox to Live.'),
 (REC, 'Nightly Pre-flight stuck at 0 of 193 since Nov 29', 1, '7',
  J + 'Order 7: the nightly Pre-flight has stopped at 0 of 193 since Nov 29 (the System Control Board\'s pop-up). Find why and fix it, and say whether Jason presses Continue or Cancel.'),
]
new = []
for (goal, gauge, parent), what, pri, order, why in ITEMS:
    why = why.replace(';', ',')   # a migration's statements split on semicolons
    assert len(why) <= 400 and len(what) <= 255 and ';' not in what + why, (what, len(why))
    new.append({'goal': goal, 'gauge': gauge, 'parent': parent, 'what': what, 'why': why, 'source': SRC + order, 'stage': 'planning', 'lane': 'it-manager', 'rel': '', 'priority': pri, 'ticket': 'work'})
print(json.dumps({'new': new, 'moved': [], 'withdrawn': []}, indent=1, ensure_ascii=False))
