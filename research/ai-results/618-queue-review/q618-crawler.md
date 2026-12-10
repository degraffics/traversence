```json
{"area": "Crawler",
 "groups": [
  {"title": "Crawl load receipts add up: every row sent to /api/crawl/loads is counted in exactly one outcome",
   "goal": "Launch gate 4 (#104, the parent of #11), scheduled jobs on time: the crawler's loads report true counts, not \"received 100, accounted for 80\"",
   "done_when": "For each load batch, the ledger's received count equals the sum of its counted outcomes (staged, listed, skipped, already known) on /api/crawl/loads and the W2 places, refresh and identity loads, and no outcome in the reply goes uncounted",
   "brief": "Build the plan recorded on #11 by PM task call 11-261210004003 (2026-12-10): in app/lib/crawler/OpenLoads.php::batch and geofabrikBatch, init $touched before the loop, send rows fold() merged to skipped, and count listed rows (same/covered) only in listed. In app/lib/ControlLedger.php::counts, count the third outcome the reply carries. The apply session adds loads-receipt.php, as task call 11-261210003502 recorded. Source: handoffs/control-board-2026-11-24.md, open notes; #350 (the stall ticket) is closed into this one.",
   "priority": "due",
   "priority_why": "#11 already has a due date. No live harm or money is named, so it is not urgent.",
   "due": "2026-12-21",
   "tier": 3,
   "tier_why": "Multi-file change (ControlLedger.php and OpenLoads.php). It touches no high-risk territory.",
   "owner": "project-manager",
   "replaces": [11, 350],
   "lead": 11,
   "cross_area": [10, 303]},
  {"title": "The sources and crawler review admin pages load on staging without timing out",
   "goal": "A Launch Checklist item (provisional, per #56's note), under Launch gate 4 (#104): admin pages that time out are a defect, not check noise",
   "done_when": "/admin/sources.php (staff, phone and desktop) and /admin/crawler-review.php (phone) load on staging within a Thresholds setting, suggested for Tier 4 on #618, in every pass of the before-and-after check, the retry included",
   "brief": "In #305's before-and-after look (runs 45835669559 and 45842645867, 2026-11-26), both pages timed out at 45 s on staging in every pass. Find why each page is slow and fix it in place (R3: build on what's there). Routed by decisions/0180's appendix (#1460).",
   "priority": "due",
   "priority_why": "#56 already has a due date. No live harm on the public site is named.",
   "due": "2026-12-21",
   "tier": 3,
   "tier_why": "Two admin pages, so the change is likely multi-file. It touches no high-risk territory.",
   "owner": "project-manager",
   "replaces": [56],
   "lead": 56,
   "cross_area": []}
 ],
 "already_done": [],
 "no_longer_needed": [],
 "keep": [
  {"id": 12, "why": "Unique: plain names in crawl alarm titles. Parked after launch by the PM under R5 (0181 §3(D)), so it is logged, not built."},
  {"id": 58, "why": "Unique: the before-and-after check's false blocks from staging data drift. Parked after launch by the PM under R5. Its timeouts overlap #56's pages, for the CEO to note."}
 ]}
```