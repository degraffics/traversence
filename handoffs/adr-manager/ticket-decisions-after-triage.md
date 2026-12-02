# ADR manager: the decision for every open ticket after triage (2026-12-02)

Ticket: "The queue's decision links" (parent "The Work queue back under control"). Read from the triage's own snapshot
(`handoffs/task-seed-9/fixture.json`, the live queue at 2026-12-02 13:29 UTC, less what `triage.json` closed or merged):
130 open tickets, each with its decision or "No decision applies". For the Builder: add-only rows in
`control_gauge_task_adrs` (`handoffs/task-adrs.md`). A ticket made after 13:29 UTC isn't here.

| # | Ticket | Decision |
|---|---|---|
| 3 | No Undo on any alarm's acknowledgement: "Seen by …, <time>" as its state line | 0176; 0171; 0178 (money no Undo note) |
| 4 | Diagnose: a step-by-step process in Diagnostics, from one item's dependencies, from the outside in | 0171 |
| 5 | The workflow-shape audit: a report to Jason first | 0171; 0175 |
| 6 | The Ledger tab in Modules: one row per paid account, its cap, spend, bills and source | 0171; 0175 |
| 7 | The Find box in System Configuration ("/" opens it), and each card's top line | 0171 |
| 8 | Request a fix's follow-through: its check runs when the fix goes live, one notice | 0176 |
| 9 | Outside links open in the browser: ↗ with the service and account, the first-tap hint on phones | 0173 |
| 10 | A load batch the server answers 503 is retried after a pause, never failing the whole task | 0160; 0163 |
| 11 | The ledger's receipt counts: "/api/crawl/loads: received 100, accounted for 80" and W2's places, refresh and i | 0160; 0171 |
| 12 | Plain names in alarm titles for /api/crawl/… (alarmTitle) | 0171 |
| 13 | The :17 crowd: spread the hourly jobs over more minutes, and Scheduler::sync moves existing lines | 0163 (Scheduler); CLAUDE.md R35 |
| 14 | M2b: how an order goes: two legs on 0101's fields, a shipping work order with no ship-to comes to us | 0101; 0177 |
| 15 | M3: the Money section: Outstanding with aging, Take a payment across orders, Credits on account | 0178 §3; 0098 |
| 16 | M4: Place an order, guided, the archived E-Commerce orders page retired | 0098; 0101 |
| 17 | M5: several destinations | 0177 |
| 18 | M6: the catalog: Services, Categories | 0101 |
| 19 | M7: credit terms, Net 15 / Net 30, granted by Jason | 0178 §4 |
| 20 | Client order emails through the one dispatcher | 0172; 0098 |
| 21 | A vendor's default category from QuickBooks, once confirmed in the sandbox | 0166 |
| 22 | Work queue phase 2 | 0179 (Piece 2 notes); 0180 |
| 24 | Order #12's books | 0178 |
| 25 | App builder: 0175 R3 | 0175 |
| 26 | App builder: 0175 R4 | 0175 |
| 27 | App store (0169) | 0169 |
| 28 | App store apps | 0169 |
| 29 | W15 Funnel | 0170; 0181 (W15 note) |
| 30 | State licence lists | 0164 |
| 31 | Release B's leftovers | 0163 |
| 32 | Backups for parts with none | 0181 §1 gate 4 |
| 33 | OpenStreetMap coverage | 0164; CLAUDE.md R28 |
| 34 | Dispatch tool, the rest | 0176 |
| 35 | Insights: people vs bots | 0163 |
| 36 | .ai domains: 2 years | No decision applies (domain renewal; 0139 for storefront domains) |
| 37 | Routes on our site (0174 R5) | 0174 |
| 38 | Communications' open items | 0167; 0172 |
| 39 | Pulse load-time warning | 0171 |
| 40 | Area clusters by funnel level | 0170 |
| 41 | Your cleanup, visual fixes, purge lists | 0163 |
| 42 | The migration runner: a data migration is never cleared as already there unrun | 0162 |
| 43 | Gemini on the paid tier | 0164 §0.8; 0180 (notes of 2026-11-26 on Google AI) |
| 44 | The Work queue redesigned around Jason's four stages | 0179 (Piece 2 notes); jason-spec §8 |
| 46 | Attach a document to a task | No decision applies (Work queue tool; 0127 for the upload) |
| 47 | M3's first fix: the order tests green again | 0098; 0178 |
| 48 | The order page at 390: Files and versions, Shipping | 0058 §11 |
| 49 | Every order release's proof includes Order details, Files and Shipping at 390 | 0058 §11; 0178 |
| 50 | Later: book a courier or freight with an outside company | 0177 |
| 51 | Audit cron callers of Access::can() (it returns true with no staff session) | 0109; 0180 §4 (territory 5) |
| 56 | Two admin pages time out on staging (sources, crawler review) | 0145; 0165 |
| 57 | Two 6:13 jobs never started on live (Plans and renewals, Earned storage) | 0163; 0181 §1 gate 4 |
| 58 | Before-and-after check: false blocks from staging's live data | 0179 (notes of 2026-11-28) |
| 67 | Deadlock detection in the Tier 4 review (R3) | 0180 (deadlock note of 2026-11-27) |
| 68 | The zip check refuses seed text longer than its column | 0159 §5; 0162 |
| 69 | The kit's choose and ask boxes have no close button (×) | CLAUDE.md R24 |
| 70 | The Work queue's rows at 390 sit 15px from the edge, not 3px | 0058 §11 |
| 71 | The Work queue's filter greys an item with none | No decision applies (Work queue filter) |
| 77 | Goals and records with the roles, live by Mon Nov 30 13:00 UTC | 0180 (goals with the roles) |
| 78 | The daily goal check: a ticket for the owner when a goal's tickets sit 3 days or its date is at risk | 0180 (note of 2026-12-02 on the PM) |
| 79 | Every open ticket placed under its goal by the Project Manager (8) | 0180 (note of 2026-12-02 on the PM) |
| 80 | Launch gate 1: every core path passes as guest and member at 390px, 5 runs in a row | 0181 §1 gate 1; 0145 |
| 81 | The promise check: every outbound message kind tested in the path checker, its link landing on exactly what it | 0181 (note "The promise check"); 0172 |
| 82 | Repair the path checker: the sign-in selector and the staff two-step (C.2) | 0181 §1 gate 1; 0145 |
| 84 | Layout shift: the shared 0.212, then the directory, hub, login and /trip/ (C.5) | 0058 §11; 0181 §1 gate 1 |
| 85 | Contrast and focus (C.6) | 0058; 0181 §1 gate 1 |
| 86 | Get Local's filter at around 10,000 rows (C.7) | 0181 §1 gate 1; 0060 |
| 87 | The site's stylesheet built once with the tailwindcss CLI, in place of the Play CDN | No decision applies (design/css-theme-brand.md's note) |
| 88 | Launch gate 2: the new paths pass (each 1A town, Shop, plan-buy and Marketplace-buy in the sandbox) | 0181 §1 gate 2 |
| 89 | New paths in paths.mjs: each 1A town, the Shop, plan-buy and Marketplace-buy (C.3) | 0181 §1 gate 2; 0145 |
| 90 | Plans and the Shop buyable end to end: the QR plan and the Maps add-on (F.3) | 0181 §1 gate 2; 0169 |
| 91 | Launch gate 3: 1A's towns built, each with a guide that passed 0164's checks and a person's read | 0181 §1 gate 3 |
| 92 | Winslow: the wrong "We have no listings in …" note above its stay (17) and see (1) results | 0149; 0181 §1 gate 3 |
| 93 | Winslow: a guide (searching "Winslow, AZ" offers none) | 0131; 0181 §1 gate 3 |
| 94 | Build the 341 towns within 200 miles of Four Corners, 1A first, from free sources (D.1) | 0181 §3; 0149 |
| 95 | 1A's staged backlog and Review cleared, and the identity check on its duplicates (D.2) | 0164 (identity check); 0181 §1 gate 3 |
| 96 | W15: every find and listing in its real area, the duplicate areas merged with Undo (D.3) | 0170; 0181 (W15 note) |
| 97 | Colorado and Utah open on team-reviewed records, every law read against its official text | 0181 (CO/UT note); 0164 |
| 98 | The nations' boundaries in CO and UT under 0066 (G1) | 0066; 0181 §3 |
| 99 | Guides in rings: the zone, the ~13 cluster guides, then 1A's towns, inside the $40 cap (E.1) | 0131; 0181 (note "The launch area runs at $0 extra") |
| 100 | Hours: owners add their hours at claim (D.4) | 0108; 0060 (Open now note) |
| 101 | One starter community group per 1A town (D.5) | 0137; 0181 §1 gate 3 |
| 102 | FAQ truth: faq.md:983, an entry on the lock, the repo's faq.md in step with live (E.3) | 0057; 0181 §4 |
| 103 | Laws read from their sources: GovInfo's API (api.data.gov key), the eCFR and Federal Register | 0164 |
| 104 | Launch gate 4: access closed, nightly backups with one restore drill, scheduled jobs on time for 7 days | 0181 §1 gate 4 |
| 105 | notify-founder: each batch.json message carries its own link, the email's "Open it" uses it, else the message  | 0172; 0179 (note of 2026-12-02, order 6) |
| 106 | Mail: SES_MODE into the Service register, DKIM verified on both domains, DMARC to quarantine (B.5) | 0172; 0181 (SES note) |
| 107 | Capacity: one test of many visitors at once on staging, W0 paced in busy hours (B.6) | 0181 §1 gate 4; 0165 |
| 108 | releases_tick every 10 minutes, in the Scheduler bundle (A.2) | 0159 §5; 0179 (notes of 2026-11-28) |
| 109 | Launch gate 5: the payments checklist passed in the sandbox, and one real $4.95 purchase and refund by Jason | 0181 §1 gate 5 |
| 110 | The payments checklist on the test accounts, sandbox only (F.2) | 0181 §1 gate 5; CLAUDE.md R29 |
| 111 | Marketplace payments live: Stripe platform, Square app, MARKET_PAY_ENV=live (F.4) | 0166; 0135; 0181 §1 gate 5 |
| 112 | Sales tax: Automated Sales Tax in QuickBooks, plan taxability, Arizona TPT (F.6) | 0178 (TPT note of 2026-12-02); 0166 |
| 113 | Legal texts: the Terms and Seller Agreement reviewed, then published (F.7) | 0142; 0057; 0181 §1 gate 5 |
| 114 | Launch gate 6: per-page noindex holds on live, then the lock lifts on Jason's date | 0181 §1 gate 6; §4 |
| 115 | Per-page holds: trial and unverified listings, first-look guides, drafts, story-only places, posts and results | 0181 §4 |
| 116 | Sitemap and tags: guides, journeys and public landmarks in, canonical, Open Graph and real descriptions (G.3) | 0181 §4 |
| 117 | Lift the lock: one release removes the fixed noindex, with the FAQ, then Search Console (G.4) | 0181 §4 |
| 118 | The Jan 1, 2027 launch: front end and back end ready for the market roll-out | 0181 |
| 119 | The Marketplace's four sections for Jan 1: Shops and the Aftermarket live, Regional showing what qualifies, Tr | 0135; 0181 (Marketplace note) |
| 120 | Q1: Trade (B2B), the guided flag, and the seller's "made here" tick with the Native-made attestation | 0135; 0181 (Marketplace note) |
| 121 | Three authenticity guides and their FAQ entries before Jan 1 (Native-made vs made in the region) | 0164; 0181 (Marketplace note) |
| 122 | Nations' visitor rules: after launch, a person checks the four nearest nations | 0066; 0181 (visitor rules note) |
| 124 | Brief D: which priced items sell on Jan 1 (F.3) | 0181 §1 gate 2 |
| 125 | Brief D: the Marketplace keys (F.4) | 0166; 0181 §1 gate 5 |
| 126 | Brief D: print at launch: quote by email or self-serve (F.8) | 0098 |
| 127 | Brief D: Order #12 and M2b (F.9) | 0178; 0101 |
| 128 | Brief D: verification: the verify number, and a rep's in-person visit counting (0070, H.1) | 0070 |
| 129 | Brief D: real money once (F.5) | 0181 §1 gate 5 |
| 130 | Brief D: tax (F.6) | 0178 (TPT note); 0166 |
| 131 | Brief D: legal texts (F.7) | 0142 |
| 132 | Brief D: promos and outreach spend (H.2) | 0108; CLAUDE.md R36 |
| 133 | Brief D: the revenue mix (H.3) | 0181 (success ladder note); commercial.md |
| 134 | Brief D: the lock's lift date and Search Console (G.4) | 0181 §4 |
| 135 | Brief D: hosting, after B.6's test | 0181 §1 gate 4 |
| 136 | Brief D: GITHUB_SYNC_TOKEN, which expires Dec 16 | 0163; CLAUDE.md R10 |
| 137 | The pilot's success ladder: 4a 10 Core trials convert by ~Apr 2027, 4b ~73 paying (~$69,800 a year) by ~Oct 20 | 0181 (success ladder note) |
| 138 | The weekly ladder report, counts only: visitors, taps per listing, invites, claims, multipliers partnered | 0181 (success ladder note) |
| 139 | The multiplier kit: a live enhanced page, a prototype store, GO Codes, a leave-behind, members' Core trials | 0181 (multiplier kit note); 0034; 0139 |
| 140 | Up to 3 chambers get the Co-Op Master Hub by a comped grant, each with a review date, AI credits capped | 0181 (chambers note); 0034 |
| 141 | Core-only trials and grants during the pilot | 0181 (pilot trials note); 0108; 0034 |
| 142 | Maker and product stories, magazine-style, and contributors' own journeys, from January | 0164 (magazine model note); 0181 |
| 143 | Relationships with Native makers through the pilot's multipliers, never outreach to a nation | 0066; 0181 (nation land note) |
| 144 | The 1A territory: prospects from 1A's listings and GO Code promo codes (H.2) | 0108; 0181 (selling order note) |
| 145 | The transition cutover: our business and conversations on the platform by Dec 15 | 0180 (notes of 2026-11-26) |
| 146 | Role queues as the agents' inbox: each department and role a queue view with counts and SLA | 0180; jason-spec §7 |
| 147 | The Executive channel: + Add with To: the CEO, answered in its thread | 0180 (note "+ Add, To: the CEO") |
| 148 | task-notes.json and task-rulings.json carried into phase 2 release 1 | 0180 (notes of 2026-11-26); handoffs/work-queue-phase2.md |
| 149 | A passed after-look verdict isn't acted on (#351, #353 stuck at staged) | 0179 (note of 2026-12-02, order 1) |
| 150 | Look only where it matters: no browser looks for releases that touch no page | 0179 (note of 2026-12-02, order 2) |
| 151 | The PM agent takes and assigns the queue's tickets | 0179 (note of 2026-12-02, order 4); 0180 (note of 2026-12-02 ~13:30) |
| 152 | One daily digest instead of per-release Live emails | 0179 (note of 2026-12-02, order 6) |
| 153 | Nightly Pre-flight stuck at 0 of 193 since Nov 29 | 0179 (note of 2026-12-02, order 7); 0163 §10 |

## The six "for a person" tickets (`triage.json` "person")

| # | Ticket | Decision | Who closes it, and how |
|---|---|---|---|
| 77 | Goals and records with the roles, live by Mon Nov 30 | 0180 (goals with the roles) | The goal's owner gives a new date; if none is named, the Project Manager (8) owns it (0181 §2's note: every ticket a real due date) |
| 12 | Plain names in alarm titles for /api/crawl/… | 0171 | IT Manager (11). Under R0 a code read settles it, not a person: `alarmTitle` on the live mirror against #261 and #271; close it if live |
| 56 | Two admin pages time out on staging | 0145; 0165 | IT Manager (11). The scheduled audit's staging timings settle it (R0); if both pages open under the limit, close it citing #310 |
| 57 | Two 6:13 jobs never started on live | 0163; 0181 §1 gate 4 | IT Manager (11). `jobs.json`'s last-run times settle it by code (R0); a job not run in 24 h stays open as gate 4 work |
| 24 | Order #12's books | 0178; 0181's note "Order #12 waits for the Founder" | Jason only ("I will address this after holiday"); dated with the launch goal, Tier 5 |
| 47 | M3's first fix: the order tests green again | 0098; 0178 | The Orders lane (Accounting Manager 10, under the CFO 4): run the order tests and record the result on the ticket |
