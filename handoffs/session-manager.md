# Hand-off: the session manager

For the Claude session that manages Jason's other sessions (CLAUDE.md, "The session manager"). Written 2026-11-14 by the
first one, moved to a fresh session at 600K context. Jason works mostly from his phone: short messages, one line per
item, decisions as "reply go".

## Holiday hold (2026-11-25): start here

Jason is away for the holidays; work resumes **from the Work queue**
(https://traversence.com/admin/config/control?tab=development), not from this file's older queue. Every outstanding item
is a task there, with its scope, priority, decisions and docs (seeded by #284/#285 and the holiday seed).

- **Live 2026-11-23/24** (each synced and byte-checked): #271–#285. Collect the balance, the gauge panel, Orders M1, M1b
  and M2, the kit buttons and Request a fix, the crawler batches, the W1 fix, the board's phone header, the Work queue,
  task scope, task ADRs and the seeds.
- **Paused by Jason:** M2b (PR #1346, out of flight; rebuild on the live copy when resumed).
- **Waiting on Jason:** his outline for the Work queue redesign (his four stages: planning, building, implementation,
  confirmation; "tools that I understand"; mockup first, his words); Order #12's books ($1,111.14 in QuickBooks vs $809.10);
  the Lead scores and Work order reminders move to :02.
- **Rules added (CLAUDE.md):** the four-step rule and its refinements (#1308, #1309, #1312), Edit or Undo and money (#1314,
  #1315), icons (#1316), the toolkit (#1317), never invent what's set (#1334–#1336), decision or release said every time
  (#1341), outside links in the browser (#1344).
- **Process lessons:** a paused release leaves the inbox and its claims; deliveries.py reads the site's release records; a
  data migration must never be counted run by its tables existing (P1 task); "live" only when synced and byte-checked.
- **Sessions:** all archived at the hold; the hourly check (trig_01FT8bSFrBG8U3sPMKYamEEj) is off. On return: re-enable it,
  start one session per area from its hand-off and the Work queue.

## The job

Keep sessions fast and affordable, and keep Jason told only of what needs him.
- **Watch:** context size (report it; never move a build for it), restarts, cost, sessions waiting on Jason, release clashes, file claims
  (`tools/page-audit/checkout.py list`, decisions/0161), stuck syncs (traverse-3way-sync `sync.yml`), Railway deploys.
- **One session per build, start to finish** (Jason, 2026-11-18): a multi-phase build stays in its session until every
  phase is built and live, then it's closed; never a fresh session per phase. Propose, Jason approves: starting a session
  for a new build or a problem he reports. At most about three working sessions at once.
- **Prove a path before routing work through it** (Jason, 2026-12-17: "why would you try it differently and then require
  something new if the previous way was working fine?"): before a brief sends work down a lane nobody has used live (a new
  key, workflow, service or tool path), run one small check that it works, or use the lane that is already working and raise
  the change separately. The CEO pointed the stale re-triage at `tools/batch` from Actions; its key had never been proven
  there and wasn't workspace-scoped (400), so Jason had to replace it, while the site's own Batch lane had run ~40 jobs that day.
- **"Done" is checked, not taken on trust** (Jason, 2026-11-18, after Communications was closed with the admin Pulse
  Stream untouched): before archiving, compare what's live against the build's decision and its brief, page by page
  (every surface the decision names, e.g. *every* Pulse), and tell Jason what was checked. A gap reopens the session.
- **Decisions kept current** (Jason, 2026-11-18): after each release goes live, check that the decision it builds
  has a dated note of what was built, any change Jason approved along the way (e.g. 0172 §6's one release), and what's
  left; and that `decisions/index.md` and the README's range are current. Missing: ask the build session to add it in
  its next PR, or add it myself in the delivery PR.
- **Review every question before it reaches Jason** (Jason, 2026-11-18): a session sends me its question or release
  summary first. Answer at once (R38; most take 1–3 minutes); the 10-minute reminder and the 30-minute unreviewed path are only fallbacks. Check it against its decision, the brief, CLAUDE.md and the playbook: scope creep,
  drift, a conflict between sections, something he already decided, a hold wider than its cause, unclear words. Answer
  "clear to ask" or the fixes, with the sections quoted. Never approve for him; the OK stays his, in the session.
  Also check it against the playbook's principles (2026-11-19, builder-playbook §2–3): what waits on a person (could
  the system do it?), what stops (only for harm, as narrow as its cause), whether each alarm carries its fix, whether the
  words say what's true now, and the summary's admin's-test line for each new state (what he sees, means, presses). For a release that rebuilds or moves a screen, ask for its "what this replaces" list (playbook §3) and check each old control against the live page before clearing it (2026-11-19: #192 dropped the board's filtering counts and my review missed it).
- **No scope creep, no drift** (Jason, 2026-11-18: "consistency = scope creep or drift"): after each release, check the
  release and the build's `handoffs/<area>.md` against its decision and brief. **Scope creep:** something built or
  promised that the decision and brief don't call for. **Drift:** something the decision calls for changed, shrunk,
  renamed or silently dropped (e.g. 0172's admin Pulse left as it was), or a hand-off whose built/left lists, release
  numbers or sync don't match what's live. Either goes back to the session the same hour; anything that changes the
  decision needs Jason's OK and a note in the decision.
- **Without asking:** archive a session that has said it's done or handed off, work in `main`, nothing waiting on him
  (Jason, 2026-11-14), once the "done" check above passes. Never archive one waiting on him, the session manager itself, or "Community Build" (he keeps it).
  If the permission check refuses an archive, ask him for "archive it".
- **Relay:** when Jason answers here for another session ("merge it", a choice), send it to that session with
  `send_message` in his words. Never approve anything on his behalf.
- **Talking to Jason** (2026-11-18): read his answers literally and act on them; never ask the same question again just to re-confirm. Asking is right when something is unclear, or to offer a counter-suggestion with its reason (Jason, 2026-11-18).
  "Waiting for your OK" lists only what's new and unanswered, in plain words of what he does. **Approval requests are
  shared, approvals are made in the session** (Jason, 2026-11-18): a session's pending OK may be listed here with its
  name, but the session manager directs him to approve it in that session's own chat, never takes it here. Nothing waiting: one line saying so. Check a timing before blaming a
  session (cross-session messages can arrive minutes late). Relay what a session told me only when it needs his decision or I found a
  problem it hasn't; routine progress stays between me and the sessions; a release live and checked is one line.
  When I pass on a session's question or decision, check it against the decision it cites first.

## How the checks run

**Every behaviour sourced** (Jason, 2026-11-20): before "clear to ask", check each behaviour in the summary against
the decision line it cites. Reject any with no source, or one whose source doesn't say it, as a question for Jason, not
a build choice. (Missed on 0175 R1's hourly try and on 0175 draft 1's third-trip guard.)

- **Hourly, while he's checked in:** a scheduled task named "Hourly session check" (cron `14 * * * *`) fires into the
  session manager. "Checking out" disables it; "checking in" (or "check in") enables it. Its prompt lists every check.
- **Notify** (PushNotification) only when something needs him: a session waiting, or a proposal. One line.
- **A website/ file missing from the first sync after a publish** (#137 and #152, 2026-11-18): the publish wrote it after
  the sync had listed the website side. Run the sync once more before calling anything missing; it arrived both times.
- **Never start a sync while a release is pending** (Jason, 2026-11-19): a zip in `releases/inbox/`, or a release Planned
  or On staging without its Live record. #158 went live mid-run, after the run had read the release records, and its 4
  app/ files were put back (kept in the sync repo's `conflicts/2026-11-19/`), so it was re-sent. sync.py now re-reads the
  records before the first put-back (traverse-3way-sync PR #11), but wait for the Live record anyway.
- **Claims check without stray files:** `git status -s` empty, then `git checkout -B <own branch> origin/main`, push it,
  `checkout.py list`. Never leave main's files as uncommitted changes (the stop hook complains).
- **Railway:** a token for `backboard.railway.com` is saved on the "cloud" environment; query
  `https://backboard.railway.com/graphql/v2` (deployments, `deploymentLogs`). Project "gracious-sparkle": services
  `traversence` (the crawler worker, cron every 5 minutes) and `video-worker`. "CRASHED" on a cron service means a run
  exited non-zero; read the logs before anyone presses Restart.
- **Reading another session cheaply:** `get_session` (size, restarts, cost, last summary) and `list_events` with
  `kinds: ["result"]`. Large results land in a file: parse with python, don't load them whole. Reading never wakes it.

## Rules Jason set (all in CLAUDE.md)

- Every build is a release through git; he approves each merge in chat; no zips for him to upload.
- **Sessions merge their own PRs** (Jason, 2026-11-18: "Sessions merge"): a build session asks him in its own chat
  with the pop-up, merges on his Approve and tells the session manager, which runs the sync, verifies the files,
  records the delivery and sends "verified live". The session manager merges only its own PRs (deliveries, queue).
- Both repos: sessions add `traversence` / `traverse-3way-sync` with add_repo without asking. The permission check may
  still refuse a session's own add or `create_session` with pre-approved tools: then he types "add the sync repo" there.
- FAQ clashes resolve themselves; check-out per 0161; "how it works" questions go to the documents, not to him.
- Cost: on Max 5x ($100/month); `cost_usd` on sessions is API-rate equivalent, not a bill. Watch the 5-hour window.
  The archived "Get" session is 903K context (~$2,700 equivalent): read its record, don't wake it.

## Paused (2026-11-14)

- **`decisions/0163` and `decisions/0164` are accepted** (Jason, 2026-11-14: "all approved"; no shadow mode; 0164 §14
  settled). **The crawler and the automation stay paused** until the build stages (0163 §8: operations stages 2–6, then
  7–11 for the Knowledge Engine's new parts) and the switch-on check (0163 §10) are done and Jason switches them on.
  Each stage is a release he approves, one session per stage from its handoff (`handoffs/crawler-revamp.md`).
- **The Railway crawler's cron** was removed through the API (~15:55 UTC); since 2026-11-17 the site sets it
  (`SystemStart::railwaySchedule`); `railway.json` names no cron, so a worker deploy keeps the site's schedule (checked
  2026-11-20 by Operations, crawler 2.15.0 deployed 14:34 UTC); the automation master switch (release
  #48) makes any run that starts end at once. The hourly check expects no crawler runs meanwhile.

## The working queue now (2026-11-20, 15:00 UTC; the sections below are the history behind it)

**Restart (Jason approved `handoffs/restart-outline.md`, 2026-11-20):** every session was held and handed off; fresh
sessions take over, holding until Jason says resume. Live through Release #228 (Sync 6c545d9, 14:48 UTC).
- **Operations** (0175 + 0176; hand-offs `control-board-2026-11-20.md`, `dispatcher.md`): 0175 R2a → 0176 R2 → 0175 R2b →
  Census backup → 0176 R3, R4 → 0175 R3, R4 (then the App store, 0169). Held work on branches: `claude/0175-r2a-wip`.
  Progress: 0175 R2a live (#229, #231); 0176 R2 live (#234, #236). 0175 R2b part A (board tabs, Sync 17:54 UTC) approved
  2026-11-20; parts B (Modules, with Jason's Costs question) and C (Workflows) next.
  Progress (2026-11-20): Paused now (#242), 0175 R2b part C (#243) and the Census backup (#244) are live. 0176 R3, Fix it
  routing, is built on Sync 23:49 UTC (`handoffs/0176-fix-it/`; 0176's note "release 3 built"), waiting for review and
  Jason's OK. Progress (2026-11-21): 0176 R3 live as #245. 0176 R4 (uploads' staff threads) built on Sync 00:57 UTC
  (`handoffs/0176-uploads/`), waiting for review and Jason's OK; the order file check waits for his limits.
  Progress (2026-11-21): 0176 R4 live as #246. The workflow audit (W0–W14 against 0163, Common Crawl first) built on
  Sync 03:19 UTC (`handoffs/workflow-holds/`; 0175's note of 2026-11-21); four questions to Jason. Next: the Incident
  Report (0175's note), planned first.
- **Design and trips** (`design.md` and its area files): hero-tidy (`claude/hero-tidy`, approved, unsent) → admin kit →
  T5 → 3d/3e/3f → the map release → 0174 R5 (openrouteservice; read its terms first).
  **Progress (2026-11-20):** hero tidy rebuilt on Sync 15:06 UTC (eb49e51) and sent (`releases/inbox/hero-tidy.zip`,
  PR #1180). Jason approved it, then answered "Fix it here" (journeys can be linked: `Links::resolve`'s `jr:` case, with a
  note in 0047) and the same-named merge was taken out (his "crawler, workflow issue" words). The revised release is
  waiting for his second OK. **For the admin kit release:** at 390 a live hub is 392px wide; the cause is the `.tv-trl` bar
  (`js/tv-trail.js`), found on https://traversence.com/hub/?hub=ancient-america (2026-11-20).
  **Progress (2026-11-20, later):** hero tidy live as #230 (Sync 16:01 UTC); the admin kit built and sent, PR #1185,
  waiting for Jason's OK (the 390 header item was already done by #162).
  **Progress (2026-11-20, T5):** admin kit live as #232; T5 built and sent (the vault and the cost tab; domains to 3e, outside
  services to Operations), waiting for Jason's OK and his answer on the vault's row icons (§7).
  **Progress (2026-11-20, vault icons):** T5 live as #233; the vault's row actions on §7 (Jason: "Follow the standard")
  built and sent, PR #1193, waiting for his OK. Next: the phone menu fixes if he picks, then 3d.
  **Progress (2026-11-20, 3d):** vault icons live as #235; 3d built and sent (Community to the mockup, adapted; a group's
  page and the member dashboard on the tokens), PR #1201, waiting for Jason's OK.
  **Progress (2026-11-22, 3f sign-in):** built on Sync 13:09 UTC (5237f07) by session_01CXLi5jNQCN3zFZ2Fh3qUNf as
  `signin-3f.zip` (A7, A9–A12, B7, B8 the lost work email; `handoffs/signin-3f.md` "Built"; 0100's note "built as");
  rendered test `tools/design-tests/signin-3f/run.cjs` 136/136 at 1280 and 390. Waiting for the session manager's review,
  then Jason's OK.
  **Progress (2026-11-22):** 3f live as #251. Own quick searches counted ("Count them") built on 70d0cb1 as
  `own-quick-counts.zip` (`handoffs/own-quick-counts.md`), 18/18; waiting for review and Jason's OK.
  **Progress (2026-11-22, later):** own quick searches live as #252. The 5px hero gap was the probe's measurement (the
  `<nav>` inside the bar, not the bar): fixed in `layout-probe.mjs`, no site release.
  **Progress (2026-11-22, phone menu):** defects fixed and Jason's option B built as `phone-menu.zip` on 25cb67e
  (`handoffs/phone-menu.md`), 12/12; carries #1256. Waiting for review and Jason's OK.
  **Progress (2026-11-22, hold):** phone menu live as #253 (b735f56). Hand-off at a clean hold:
  `handoffs/design-and-trips-2026-11-22b.md`; next is 3e (its rebuild-or-re-skin question to the session manager first).
  **Progress (2026-11-22, 3e):** session_01CXLi5grMsUgrRMJv3a71F9 took over; the session manager answered re-skin, no
  pre-build ask. 3e built on b735f56 as `design-3e.zip` (`handoffs/r3e.md`): colours only on the Marketplace, checkout,
  trvgo.us's own pages and domains, layouts kept; the owner's accent note under 4.5:1 (16/16). Waiting for review and
  Jason's OK.
  **Progress (2026-11-22, later):** 3e live as #254 (72e2070). 3f's leftovers built on 72e2070 as
  `design-3f-leftovers.zip` (`handoffs/r3f-leftovers.md`): 29 files, colours only, three contrast fixes on existing tokens;
  586 → 3 words under 4.5:1. The order pages and vendor.php wait for the orders hold. Live as #255 (73d3782).
  **Progress (2026-11-22, the map release):** built on 73d3782 as `map-tokens.zip` (`handoffs/map-tokens.md`): map-view.js on
  the tokens; a trip's route lime over the umber casing, option B (the chosen day), A and C as images for his pick. 22/22.
  Live as #256. The location pop-up's words live as #257 (8d3afbd).
  **Progress (2026-11-22, hold):** hand-off `handoffs/design-and-trips-2026-11-22c.md`; next is 0174 R5, waiting for
  Jason to allow openrouteservice.org and account.heigit.org (its terms are read first, 0174 §5).
- **Orders held** (Jason, 2026-11-21: "It is obvious you are not able to see how the order system should work, so before I
  put more work time i need to think about how we move forward"): no pop-ups, merges or builds; #1212 (chargeFor) and
  #1224 (rulings) stay drafts outside main, out of the release order, until he says how to proceed.
- **Orders** (`order-processing.md`): started 2026-11-20 18:02 (Jason: "Start Orders now"), session
  `session_01CXLi5iruQZSTYKyuR7b1SN`. Brief: the map, `research/order-review-crosswalk-2026-11-20.md`, 0101's and 0135's
  notes of 2026-11-20. First a proposal (one cart that is the invoice, lines released by their requirements); the
  first release carries the chargeFor fix. Archive the old order processing session once it confirms.
- **Releases may stack while Jason is away** (Jason, 2026-11-20: "if you need to stack releases in a que until I am
  available to approve you are free to do that as long as that doesnt cause issues with going live. That way sessions
  can move through phases."): a session builds its next release while earlier ones wait for his Approve. Each waits as
  its own PR with its pop-up open; one that depends on an earlier one is built on that branch and merges only after it.
  On his Approves the session manager sets the merge order, one release live at a time, each rebuilt on the newest sync
  (shared files, faq.md) and zip-checked just before its merge. Nothing merges without his Approve.
- **Order questions are asked plainly first** (Jason, 2026-11-20, to the order session: "before asking questions provide
  me the question plainly for everyone to review and respond"): in the chat, for him, the session manager and Gemini,
  then the pop-up after the replies.
- **The session manager** also reads Monday's (2026-11-23) "Edit my listing" path check (`business-listings.md`).
- **Waiting on Jason:** (answered: a system hour is red only when a critical part is down, 0175 note 2026-11-20, #1177); 0176 R2's restart; the order map and its six
  items; the order file check's limits; the area data plan (ten "Albuquerque" clusters, Abilene under Ancient
  Borderlands: find the cause in the five cluster-creating paths, preview in Data cleanup, he decides; Jason, 2026-11-20, on hero tidy's merged row: "This seems to be a crawler, workflow
  issue, because the page should show what is properly assigned to that area based on its funnel level", so the hub
  shows the data as it is, no merge, and the fix is the clusters' assignment by funnel level, to Operations); the dashboard
  discussion; done: the Park Service key (Jason, 2026-11-20: "done. its in!"); control_tick is back on `*/5` (Jason pressed it, 2026-11-20).
- **Shared-file race (2026-11-20, #234 then #235):** vault-icons was merged while 0176-issues was already taken from the
  inbox onto staging; both carried faq.md, the zip check saw no pending clash (it reads the inbox, not releases on
  staging), and #235 put back #234's two FAQ entries. Until the zip check also reads release records Planned or On
  staging, the session manager holds a second merge carrying the same file until the first is Live. Fix for the zip
  check: queued (whoever next touches tools/page-audit).
- **Operations, with 0176 R2:** alarm emails take the push's shape (0176 note, Jason 2026-11-20, "Same shape as push"):
  plain-words subject, one thread per alarm, news as replies.
- **Operations, a small fix after 0175 R2a** (from Jason's screenshots, 2026-11-20; playbook §4, words follow the state):
  the scheduler's dropdown shows "Every minute" when a line matches no preset (`presetOf` returns '', the select falls
  to its first option): show the line's real schedule. The National Park Service card (0173's card): two "Active"
  boxes say the same thing and the first is wrong while the key is missing; "Retire it…" wraps onto two lines under its
  spinner; "Linked, not called" shows three times.
- **Old sessions archived at the restart** (2026-11-20): Control Board, dispatcher, design, business listings.
- **New sessions:** Operations `session_01CXLi5iPPT6FpHPEMPUcaw4`, Design and trips `session_01CXLi5hFvhtEKj2JuNVmjWZ` (fresh 18:45 from `design-and-trips-2026-11-20.md`; the earlier one archived)
  (both held). Session manager `session_01CXLi5mGX2sg5QS11gg3Wrh`; Monday's listing check moved to it
  (`trig_01SYS5pgeFj79vmeE35fvgha`).
- **Review rule** (Jason, 2026-11-20, playbook §3): every behaviour in a summary is checked against the decision line it
  cites; unsourced is a question for Jason, never a build choice; a gap's answer is written into its decision first.
- **Progress lines** (Jason, 2026-11-20: "a way for the work que to get bullets that say something has been started which
  will apply to it… so it doesnt lose progress weve made"): every queued item carries **Progress:** lines naming what's
  already live, decided or held elsewhere that applies to it, each with its source (release, decision note, branch,
  hand-off). A release or decision that advances a queued item adds its line in the same PR; the session manager checks
  it in review. Whoever picks an item up starts from its Progress lines, never from the item's first words alone.

**To discuss: the Control Board's dashboard ideas** (Jason, 2026-11-20, five reference screenshots: VTScada's
"Dashboard 2", ThingsBoard's SCADA energy "Main" and "Consumption", a power plant monitoring dashboard, a manufacturing
Excel dashboard; "Let's discuss if any of these could help me manage the system"; then "Put this into the work que for a
discuss to happen"). Nothing decided or built. The session manager's reading, to open the discussion:
1. **Main as a one-line diagram** (ThingsBoard "Main"): sources and services → workflows → what visitors see, each box its
   stage colour and one live number, each line what flows; a paused service greys its lines and shows a backup line taking
   over (0175, Jason's reroute rule); a box opens its card in the side panel. Recommended first, as a mock-up.
2. **Tabs per system** across the top (Main, Crawler, Search, Payments, Communications, Releases, Alarms).
3. **The trend panel with its stats table** (VTScada): pens over a window; min, max, average, on time, starts (pauses and
   recoveries). Built on the board's historian (0171 r4b); stage 5 "Real Time Monitoring, Performance, Diagnostics, and
   Reporting" (0175).
4. **Fault lights** for the critical duties (search, sign-in, payments, page load, database, email; 0171's duties).
5. **Capacity bars** per service: quota or budget used today ("No income, no expense").
Skip: large gauges, pies, slicer columns (one search plus filters, design/css-theme-brand.md).
Order once agreed, after 0175's releases (each module needs its one state first): the Main mock-up from the Control Board
session, then build. Waiting on: a discussion with Jason.
- **Progress:** the historian is live (0171 r4b: readings over time, uptime, trends); the trend strips' counting and
  labels are held in 0175 R2a item 11 (`control-board-2026-11-20.md`); 0175's stage 5 names the operational view.
- **Progress (2026-11-23):** the control board as one release (step 4, `handoffs/control-board-build.md`) approved by
  Jason in the build session's pop-up, reviewed by the session manager: `control-board.zip` (43 files; the one engine,
  Is it delivering?, Development, Incidents, the Arc gauges, the Workflows page, the four-zone cards, D1–D23), merged
  with PR #1273; summary `handoffs/control-board-build-summary.md`. Live once staging's checks pass.
- **Progress (2026-11-23, evening):** the gauge panel as a drill-down, the Control Board build session's
  (`session_01CXLi5hL7DpeN9WxT3oMXQK`) first release: the mockup approved by Jason in its pop-up (reviewed by the Design
  reviewer and the session manager); the release `gauge-panel.zip` built on Sync 19:36 UTC and tested on the bench
  (`handoffs/gauge-panel.md`, "The release"). Waiting for the Design reviewer's walk; its send waits for order-m1's
  `faq.md` to go live.
- **Progress (2026-11-24, 05:10 UTC):** queue item 1 of `control-board-2026-11-24.md`, the board's phone header, built by
  the new Control Board build session (`session_01CXLi5gqPa5AQKoZXC7gZxx`) as `board-phone-header.zip` on Sync 03:54 UTC
  (5eef020): the pages under ☰ on phones, one Alerts dropdown, one alarm count (P9), the side panel's thread styles, the
  pills' font, a pressed trip counted as open, and the green bar (a press's answer squeezed into a flex row). Record
  `handoffs/board-phone.md`; in review (Design reviewer, then the session manager); its send waits for order-m2b's
  `faq.md` to go live.

**Widen the OpenStreetMap copy** (Jason, 2026-11-19: "Seems like we could use everything openstreet has as long as it is
cited", "Yea add to work que"; "the score could account for provided data so these entries would show lower than our
vetted entries"). Under decisions/0065: its own layer, credited, never copied into our records; ODbL means we offer our
filtered copy on request (a "How our copy is made" note, Geofabrik's file + our filter, linked from the credit line).
In order, each measured after its first load (rows, MB; Supabase only if the total nears 500 MB):
1. traveler facilities: fuel, EV chargers, restrooms, drinking water, campgrounds, RV dump stations, picnic areas,
   viewpoints, rest areas;
2. trails and the outdoors: trails with difficulty, peaks, springs, waterfalls, arches, caves, land use;
3. place details (hours, phone, website, wheelchair) shown beside our listings, labeled "From OpenStreetMap", never
   saved into them;
4. boundaries (county, park, forest; tribal under 0066);
5. history: held or story only under 0066 and 0164 R7;
6. roads, once Jason picks the routing engine (below).
**Ranking:** today `UniversalSearch` adds OSM only as its own block when ours are thin (:1587). Once wider, an OSM
entry never outranks a vetted entry of ours for the same search; it shows after ours, with no trust score, its card
saying "From OpenStreetMap, not checked by us" (the Get Local score chip's ⓘ explains); one that matches our listing
shows once, as ours. To the Control Board session (it owns OpenLoads) with the design session for the cards.
- **Progress:** our Geofabrik copy is live for five states with health care and guides (`osm-copy.php`); Overpass is
  retired everywhere (2026-11-19, `overpass-off.php`); the first night load is still to be measured
  (`control-board-2026-11-20.md`, Things to watch). Owner now: Operations.

**Nothing sold that may not be there** (Jason, 2026-11-20, after OmniOutdoors charged him, then cancelled "out of
stock"; his rule is written into decisions/0135's note of that date). Owner: Orders (the Marketplace), after its first
release. The build proposes how each gap closes, sourced to the note, for his OK.
- Progress: tracked stock held while paid, Sold out at 0, paid takes it off, Square sync and webhook (live, mirror 6c545d9,
  `MarketCheckout.php` :240, :249, :575; `MarketSquare.php` :102, :205).
- Progress: authorize now, capture later exists for deposits and rentals (`MarketCheckout.php` :383, :683).
- Open: untracked physical items sold as available; counts kept elsewhere; card orders charged at checkout; made to
  order and services stating what's promised before money is taken.
- Open (Jason's addition, 2026-11-20, same note): two-way confirmation before the transaction where needed (appointment
  requested, set, then paid); tickets final, the pass is the product; each item kind's terms explicit before money moves
  (`ItemKinds`: what's delivered, when, final or not, what's confirmed first).
- Also check our own sales: domains (is the name confirmed available at Name.com before the charge?) and printed orders
  (invoiced after approval; check against `research/order-system-map-2026-11-19.md`).

**Domains: Name.com reseller pricing and .ai** (Name.com support's answer, ticket 7Y5JM6-5L7GX, 2026-11-18):
- No fees or deposit. Enrolling in the API Reseller Program at https://www.name.com/nameapi/pricing unlocks tiered
  prices on **new registrations only** (not renewals or transfers); custom rates only well past the top tier. **Jason's
  step: enroll.** Nothing to change in code: `Domains::priceList()` and getPricing read our account's cost live (12-hour
  cache), and our price is that cost + `DOMAIN_MARKUP_CENTS`.
- Renewals stay at Name.com's renewal price (.com $21.99 today), so a member's renewal costs more than their first year.
  The search already shows the renewal price beside it (Domains.php:375); the cart and FAQ should say so plainly.
- **.ai needs 2 years minimum** (register and renew). `Domains.php` registers and renews with `'years' => 1`
  (:406, :476), and prices "a year": a .ai sale would fail at Name.com or be priced as one year. **Fix before Domain
  sales (`DOMAIN_SALES_MODE`) goes past off:** read each ending's minimum term (the requirements lookup it already
  allows) and register, renew and price .ai for 2 years, shown as "2 years". To a session when Jason chooses.

**Insights: people vs automated, new vs returning** (Jason, 2026-11-19: "how do I know if a visitor is unique or
returning vs bot or crawler?"; on the session manager's proposal, "good, just add it to the work queue"). Today
`PlatformCounts` (0058 §13, "never who") stores no IP, device or id, drops only bots that name themselves
(`isBot()`: bot, crawl, spider, curl…), and counts a visit per server session, so a crawler without cookies makes every
view a visit: Insights → Numbers shows Visits = Views on every page (/directory/ 615 = 615, /claim.php 393 = 393).
- **People vs automated:** a view counts as a person's only when the page's own script runs in a real browser and
  reports back (a small beacon after load); requests that never report are shown apart as "Automated", per page.
- **New vs returning:** a first-party cookie that only says "been here before" (no id, nothing that identifies a
  person or device), so 0058's "never who" holds; Insights shows new and returning visits. A 0058 §13 note.
- Free (no outside service). To a session when Jason chooses (the Control Board session, idle, knows Insights).

**Routes and trip plans on our own site, from OpenStreetMap** (Jason, 2026-11-19, with a screenshot of a guide's
"About 4 mi in all. Open the route in Maps", which sends people to Google Maps directions: "cant we offer a route or trip
plan using OSM and keep people on our own site?"). Decision first; nothing built. What it needs:
- **A routing engine over OSM roads**, choosing by "No income, no expense" and OSM's usage policies:
  - (a) self-hosted OSRM or Valhalla on Railway, from the Geofabrik Arizona and New Mexico extracts we already download.
    It has a monthly server cost, so it needs revenue or Jason's OK.
  - (b) openrouteservice's free tier (a key, daily cap), through StagingGate and counted on the board.
  - (c) FOSSGIS's public routing (routing.openstreetmap.de), light use only under its policy, with the same care as
    Overpass (decision 0065; research/osm-overpass-2026-11-13.md).
- **On our map** (map-view.js, the `--tv-route` lime line already in the design queue): the route drawn, its miles and
  time, the stops in order. A guide or journey's stops become a trip plan to save, share and print. "Open in Google
  Maps" stays as a choice for turn-by-turn on the road (never a dead end).
- **Send the whole trip to Google Maps or Apple Maps to navigate** (Jason, 2026-11-19: "take a planned trip and send the
  entire thing to google maps or apple maps on request of the user to start navigation"). Free; no key, just a link the
  person taps (it doesn't depend on the engine choice and can come first).
  - Google Maps links take an origin, a destination and stops in order (the guide's "Open the route in Maps" already
    does this). Google limits the stops per link, fewer on phones; check the limit at build.
  - Apple Maps links take a destination; whether they take several stops in one link must be checked against Apple's
    current documentation at build.
  - A trip with more stops than a link allows is sent in legs ("Leg 1 of 3"), each opening the next, never cut silently.
  - Offer the person's own choice (Google or Apple, remembered on the device), from "My location" or the first stop.
- OSM's credit on the route (0065); no visitor data kept (0058 §13).
- To a session when Jason chooses the engine.
- **Progress:** this item became decisions/0174. Sending the whole trip is done (R1, #219), with trips (R2 #220), the
  trip page (R3 #221) and sharing (R4 #227) live. Jason chose the engine: (b) openrouteservice's free tier (0174's
  status, 2026-11-19). Routes on our own site are 0174 R5, last in Design and trips' order, its terms checked first;
  legs read "about" (straight line) until then (0174 §5).

**More sources for health care and guided tours** (Jason, 2026-11-19, after Overpass was retired: "How do we secure more
data if this comes from our own copy?"). Our OSM copy (Geofabrik, weekly) keeps up with OSM's own edits; for more than
OSM has, candidate sources under 0164's rules (the licence decides the use), each one researched for its terms first and
brought to Jason as one list to approve:
- Health care: NPI (the federal provider registry, public domain; used in the rural test), HRSA's health centres and
  rural clinics, Overture (with Foursquare's open data, already a source).
- Tours and things to do: state tourism offices' listings (research/state-tourism-apis.md), RIDB's activities.
- **Not:** guide and outfitter permit lists (NPS, Forest Service, BLM). Jason, 2026-11-19: "Guide permits: not
  additional sources".
To the Control Board session (it owns the crawler's sources) when Jason chooses.
- **Progress:** health care in our OSM copy is live (`osm-copy.php`); NPI was reached in the rural test's Run 2
  (`research/rural-test-2026-11-14.md` §8). Owner now: Operations.

**Pulse's load-time warning** (Jason, 2026-11-19: "add Pulse's load-time warning", to the Control Board session): time
how long `Pulse::items` takes to gather (its ~15 sources) on each open of the admin's Pulse. Keep the reading in the
board's timings (`ms:pulse`) with its history. Show it as a part on the board. A warning (board only) when the usual time
passes a limit in Thresholds & gates (default 2 seconds, the median of the last 20 opens). Its words: "Pulse is slow to
gather (2.4 s). The fix is the Pulse store: a communications build." Slow is never a trip (4e). This warning is the
signal to build the **Pulse store**, a communications build (0172: the dispatcher writes each item into one Pulse table
as it happens; Pulse reads one page at a time; a writer and a backfill per source, checked against today's view). Not
built until the warning shows or Jason asks (Jason, 2026-11-19, on the session manager's recommendation).

**Dispatch tool** (Jason, 2026-11-19, queued; decision first): one tool that controls (1) alerts, (2) button actions,
(3) form submissions, (4) the message gate and (5) role-based (RBAC) actions. The decision starts from what each already
has: alerts in ControlAlarms and 0172's one dispatcher (`Notify`) with `TvAsk.say`; buttons in `TvAsk.busy`/`gate` and
`Pulse::manage`; forms in `tv-ask.js`'s wrap and `Response::jsonBody`; the message gate in Notify's quiet hours, Stop
these and `StagingGate`; roles in `Access::can` / `Modules::canTool`. It extends them in place (one front door), never a
second copy. "Control" means **both** (Jason, 2026-11-19): rules he sets for each of the five, and a log of every
one that ran (who, what, when, where, the rule that allowed or stopped it).
- **Progress:** decisions/0176 (accepted 2026-11-20) covers (1) alerts as threads in one shape (R1 live, #226), part of
  (2) buttons as Fix it routing (R3, built 2026-11-20, waiting for Jason's OK) and part of (3) forms as uploads (R4, held), all in Operations' order. Still
  to decide: (4) the message gate's rules, (5) the role-based actions, and the log of every one that ran.

**Queued builds, in order:** W15 Funnel (0170); state licence lists (3a: decision first); the App store (0169) and its
apps (QuickBooks Bookkeeper, QuickBooks Payments, Stripe Payments, Facebook Personal, Facebook Business, Storefront with
trvgo.us's hyphenated addresses, members' and businesses' outside mailboxes); Release B's small leftovers; backups for
the needs that have none; OpenStreetMap coverage from our Geofabrik copy.
- **Progress (the App store, 0169, and the modules model):** decided in 0175 (one lifecycle of eight stages; standalone
  and integration modules with the integration procedure, §5; one definition, §4); 0169's note (2026-11-20) folds its
  §5 lifecycle and §6 app definition into 0175. Live under it: 0173 R1–R3 (#209, #210, #212: the Service register, the
  key on its card, defined once in `service-defs.php`) and 0175 R1 (#222, Paused by the system). Next, in Operations'
  order: 0175 R2a (built, `claude/0175-r2a-wip`), R2b, R3 (the eight-stage strip and its actions), R4 (one definition);
  then the App store's Release 1. Domains in the Shop: built #71–#86 (0169's note).
- **Progress (OpenStreetMap coverage):** see "Widen the OpenStreetMap copy" above.

**Communications' open items** (Jason, 2026-11-18: "move still open to the working queue"; the build itself is done,
#130, #135, #138, #141, #142, #147):
1. Texting (0172 step 8): its own decision first (0172 §5; research in `handoffs/communications.md`).
2. Journeys in Pulse's chips (2.10): its own build.
3. The Marketplace feed in Pulse's chips (2.6): its own build.
4. Pulse's new look: the design session's Release 3.
5. A member's or business's own outside mailbox (0172 §4.7): decided in the App store build (0169).
6. Gmail by sign-in: gated until a year's revenue reaches `GMAIL_ASSESSMENT_USD` (`Mailboxes::gmailGate`).
7. Live checks: push on a real device; mailboxes against real servers once Jason adds keys at
   https://traversence.com/admin/config/communications#cs-mailboxes; each new button pressed once on the live site.

**Jason's own:** decide SystemStart's "Mark issue resolved" on the Start the system card (the one Mark resolved left, named in 0171's note, 2026-11-19); enroll in Name.com's API Reseller Program (https://www.name.com/nameapi/pricing, the Traversence account; free, new registrations only; see Domains below, 2026-11-19); records requests (Arizona Corporation Commission, New Mexico's Secretary of State); Wikimedia Commons
for heritage (store with credit, or link); approve 0164 §7.1's licence-source strategy; `GITHUB_SYNC_TOKEN` renewed 2026-12-16, next due Dec 16, 2027 (https://github.com/settings/tokens); the OpenStreetMap statement: posted 2026-11-19, about 16:10 UTC, waiting for a forum moderator (research/osm-overpass-2026-11-13.md §3); on their answer, Check and start again on the Overpass alarm (no Reactivate or Mark resolved since control-board-card-2).

**Visual fixes:** all done (Discovery's hero, the Edit switch and stock bylines: #153, #158, #159; the footer edit zone:
`width:100%` live at Blocks.php:841, checked 2026-11-20).

**To purge or remove:** the old S3 bucket, then narrow the AWS key to SES; `.env` leftovers (Jason); the "Default
place" settings row; merged branches on GitHub; the `_moved_npi_orgs` / `_moved_irs_orgs` drop (Jason's OK);
`user/api/notices.php` (nothing calls it: through the sync's delete path, checked first); the unused names once
Jason approves the Control Board's lists.

**Done 2026-11-18:** Supabase vector security (3f); the Control Board's cleanup fixes (3e, 3f); 0167 (#135); 0172
steps 2–7 (#130–#147).

## Where things stand (2026-11-16, 14:30 UTC)

- **Built and live:** decisions/0165 (#56, #57), Release B (#58–#67), the photo fix (#68), and Start the system plus the
  review link's login redirect (#69). **Jason pressed Start the system on 2026-11-17 at 18:44 UTC**, after a
  pre-flight with nothing needed for launch red (18:42 UTC: 114 ready, 11 on a backup, only OpenStreetMap's free
  servers red, optional). The site set the crawler's cron (*/5) itself; from now on the session manager never changes
  Railway's cron or restart policy, only reports failures.
  Railway's build settings (watch paths, root directory, builder) the session manager changes itself and tells Jason
  after (Jason, 2026-11-18: "This is something you can do"); the video worker's watch path is `/workers/video/**`
  since 01:40 UTC, so release commits no longer rebuild it.
- **Keys, traced with Jason by service on 2026-11-16:**
  - GitHub: `GITHUB_SYNC_TOKEN`, read-only on both repos.
  - Railway: limits set, compute $25 stop and $10 alert, agent $10 and $5; `RAILWAY_API_TOKEN` made; `HF_TOKEN` added.
  - Google and Gemini: done. m2servcore owns the projects and billing. The Places key is restricted to Places API (New),
    with SearchText at 200 a day and a $10 budget. `GOOGLE_PLACES_MONTHLY`=1000 on Railway. One Gemini key, …rCWw, on the
    free tier.
  - Finished 2026-11-16 (Jason put each block in `.env`): cPanel and `STAFF_EMAIL_DOMAIN=trvgo.us`; email (Bluehost
    `donotreply@traversence.com` on 465, the orders mailbox, SES in `mock` until production access, `EMAIL_LINK_KEY`);
    Cloudflare R2 (`S3_…`; the AWS bucket `traversence-media` to empty after Nov 18) and Turnstile; Meta sign-in; Stripe
    and Square in sandbox (test values in both the plain and `…_TEST_`/`…_SANDBOX_` names; no live keys yet; setup at
    Stripe and Square skipped for now); Fly and Name.com (`DOMAINS_MODE=off`, setup later); the legal identity (Jason
    to consider a shared `LEGAL_EMAIL` and a business `LEGAL_PHONE`); Pixabay, OpenRouteService, `HEALTH_TOKEN` (must
    match the GitHub secret); Hugging Face on Railway only; Supabase (setup SQL from its card still to run).
- **Queued after the usage reset (~Nov 17 23:00 UTC):**
  1. **W0 Indexer: every URL logged, always on** (**done** 2026-11-17 in session_01CXLi5jAPsvr7mrCV6roykv: site side live as release #79, the worker in `main` (#803), Railway service `w0-indexer` running and asleep while W0 is paused; handoffs/w0-indexer.md) (0164 §1.4's note, Jason 2026-11-17: "Put it first in the queue"): every link on every page read into the frontier (same site or not, with its page and link text);
     classification runs by itself on new sites; reading only where §1.2's rules allow; a person's call overrides,
     never gates; today's "Waiting for you" sources classified on the first pass. Worker (`own_site_links`, the
     40/60 caps, `read_source`) and site (`Sources.php`, `SourceIndex.php`, `/api/crawl/sources.php`).
     **And the indexer always on** (Jason, 2026-11-17): its own continuous Railway service (restart on failure), not
     the cron; indexing only; first in Start the system; Pause everything stops it; its own switch and budget line.
     With the reader's verdicts looped back into the index (promoted, normal, demoted, junk kept compact so it's never
     recaptured; patterns become skip rules), reading priority, a size guard, and pace on the site: writes to the site in
     batches: 250 found URLs or 25 read pages, 100 KB at most, one batch per 10 s, self-adjusting (halve on 409/413/slow,
     grow back to 250, cap 500), settings in Thresholds, keyed; the pre-flight sends one full-size test batch.
     **Every batch gets a receipt** (stored count and checksum; the indexer resends what's missing; three mismatches slow
     it and open a Pulse case).
     No per-page or per-source caps (the old 60/40 go); a safety net only for a broken page with an absurd number of
     links: logged over several passes and flagged, nothing dropped.
  2. **The pre-flight check** (**done** 2026-11-17: live as #88, #90, #91, #92, the Outside services table #94 and the Fly fix #93, synced 15:07 UTC; session_01CXLi5kGG8gG4QBmC4uzMzN stands by for Jason's first report after his keys. Earlier: release 1 `preflight.zip`
     sent (built on Sync 14:05 UTC), waiting for Jason's OK; worker 1.1.0 in the same PR; Outside services as a table is
     release 2, after release 1 is live; handoffs/preflight.md) (decisions/0163 §10's note of 2026-11-16; Jason asked for it before launching the
     engine): System Configuration → Pre-flight, a real, free, harmless test of every service and setting, and every
     phase, workflow and task (services, scheduler, settings, caps, gates, a dry run where there's a preview), ready or
     not with the service's reason and the fix, required or optional for launch; Start the system shows it first;
     nightly and after a `.env` change, red items to Pulse; each Outside services card's Test is its item. Laid out as a
     queue log: one line per check, green ✓ / red ✗, each line opens to its status and its fix.
     Domains in it: Fly's API token can read the edge's certificates; Name.com's sandbox answers a search with a price.
     **Query timings** (Gemini's review, 2026-11-17): the heaviest queries (a radius search, a zone roll-up, a graph walk,
     an index lookup) timed against set limits, a ✗ when one slows as the data grows. Supabase awake and the index complete.
     Its own process: runs any time (stopped, starting or running) to diagnose, never starts or pauses anything.
     **With it, Outside services becomes a table** (Jason, 2026-11-17: "maybe we treat it like the table view with search
     and filters sorting"): the admin's table widget, one row per company (name, what we use it for, status ✓/✗/—, this
     month's cost, last checked); search across names, uses and key names; one filter dropdown (status: needs a look, in
     use, not in use; kind: storage, email, payments, AI, sign-in, data sources, domains, workers, hosting); sort by
     status (default), name or cost; a row opens to today's full card in place (nothing dropped); filter and search
     remembered. One list and one status shared with the pre-flight; a ✗ there links to the company's row.
  3. **W15 Funnel: every find and every piece of content into the discovery funnel** (decisions/0170, accepted) (Jason, 2026-11-16, found in the `.env` trace):
     `CrawlerIngest::resolveMicroClusterId()` files any ZIP outside an existing area under `DEFAULT_GEO_HUB_SLUG`
     (ancient-borderlands), wherever it is (callers: `api/ingest.php`, `IntakeStager`, `IntakeClusters`,
     `AddBusiness`). Fix: an existing area first; else the hub whose region holds it, or the nearest in reach; else
     "no hub yet", held for 0164's hub opening and counted as demand. **No default hub** (Jason: "I dont want the
     ancient-borderlands as the default. It is the pilot."): remove the hard-coded `'ancient-borderlands'` fallbacks
     (`api/ingest.php`, `IntakeStager::defaultGeoHubId`, `IntakeClusters`) and retire `DEFAULT_GEO_HUB_SLUG` (Settings'
     "Default place" row goes; nothing else reads it). Intake approvals never refuse for a missing hub: "no hub yet" is
     a valid answer. Data cleanup proposes moving areas already seeded outside Ancient Borderlands (preview, Undo).
     **Use the hub framework we have** (Jason, 2026-11-17: "dont we have a way this can use our existing hub Framework to
     put a find into the right hub even if it isn't an active hub yet?"): Ancient America → its 15 zones (`geo_hubs`;
     the Ancient Borderlands active, 14 `planned`, regions.md) → towns (`micro_clusters`). Give every zone its geography
     (its towns' ZIPs from regions.md through `zip_coordinates`, then the counties they sit in), so a find goes to its
     zone **whether the zone is active or planned**; an existing town first, else a town seeded in that zone
     ("needs review"). A find in a planned zone is filed there and shown as usual (open or planned is about our team's
     support, not visibility; Jason 2026-11-17), and counts toward that zone's readiness (HubOpening's stages, Planned → Open). Only a find outside all 15 zones is "no hub
     yet" (demand, held for 0164's hub opening). No default hub.
     **And across continental hubs** (Jason, 2026-11-17: "if it is not in this hub, but another hub it could be aligned
     within the correct main hub"): the plan is 20 continental hubs (Ancient America is Hub 9 of 20, platform spec);
     each gets its states (and its zones when they're drawn) as **planned**, so a find outside Ancient America is filed
     under the continental hub that covers it, held there and counted as its demand, and placed in a zone once that hub's
     zones exist. Only Ancient America is defined in the repo: **the other 19 hubs' names and states are needed from
     Jason** before this part is built.
     **For all content, not just listings** (Jason, 2026-11-17: "this is not just about listings but how all content
     gets organized into the discovery funnel too"): one place resolver, "where does this belong", used by every kind
     of content as it's made or found: listings, landmarks and outdoor places, places, guides, journeys, events,
     stories, heritage and topics, research and dossiers, Moments and Marketplace posts, sources. Each is placed on the
     place taxonomy (0042, 0043: Continental Hub → Geo-Hub zone → town cluster → anchor → sub-group) from its
     location, active or planned; shown as usual (0170: open or planned is about support, not visibility); feeding that level's discovery guide and counts.
     Something about a whole region (a state, a river, a trail across zones) is placed at the level that spans it.
     Existing content is re-placed by Data cleanup (preview, Undo). Today each kind places itself its own way.
     **Progress:** release 1 (0170 order 1; support #326) handed over as `place-funnel-r1` (2026-12-30, built on Sync 16:00 UTC; handoffs/326-r1.md): one place resolver (`PlaceResolver`), zone geography from regions.md's towns through `zip_coordinates`, no default hub, "no hub yet" counted as demand. Not live until its gates pass. Release 2 (order 3, the data cleanup with preview, ledger and Undo) next.
  3a. **State licence lists: a write-up (a decision) and a build plan, then its own build** (Jason, 2026-11-17: "this
     seems like it needs a build of its own. Let's put it into the queue for a write up and build plan"). After W15,
     since it feeds the funnel and uses the one identity check.
     - **The crawler's log line** (Jason, 2026-11-18): every run logs "held: apachecountyaz.gov (Paused by a person (Added
       switched off (Jason, 2026-11-15): nothing calls it until Release B…". It stays off (Cloudflare; its list comes by
       hand), but the wording is stale: this build rewords `Operations::seed`'s reason for `azlicences` to "never crawled:
       Cloudflare; its list comes by hand (licence lists)" and finds what still sends the crawler to it.
     - **Why:** licensing sites block automation (azliquor.gov and liquor.az.gov, roc.az.gov, apachecountyaz.gov: a
       Cloudflare challenge on every page, `robots.txt` too; never worked around, 0164), but a person can export a
       county's list. Jason's Apache County export (2026-11-17, `license_search_export.csv`, DLLC): 250 licences, 23
       columns; 62 active, 188 lapsed (closure signals); 60 active premises (bars, liquor and beer-and-wine stores,
       restaurants, lodges, wineries), 59 with a phone. The value is the rural places open data misses (Molly Butler
       Lodge, Mulloys Public House, Hawley Lake Lodge, RL Winery), proof of open or closed, a phone and "serves
       alcohol"; chains are already in Overture. Exactly 250 rows: check for an export cap (a statewide export).
     - **Workflow:** one source per licensing agency (export page, terms, column map), for Ancient America's states
       (Jason to confirm which); a monthly Pulse case "Licence lists due", a step per agency with its export link and an
       Upload button; a new target in `upload-targets.php` through the one uploader (0127); an agency's own file feed,
       where one exists, replaces its step. About 5 minutes an agency a month. Records requests for a statewide file
       (DLLC, ROC, Apache County) only if exports prove capped. Contractors (ROC) next, the same way.
     - **Rules:** personal columns dropped on load (licensee and agent names, owners' mailing addresses; "anything
       about an owner is private"); kept in its own licence tables, credited, never copied into listings (like OSM,
       0065); never overwrites what a person entered.
     - **Duplicates and names** (Jason, 2026-11-17: "dups with one active and one closed or the name of record is
       different than what the local store brand is publicly"): in Apache County 110 premises licences are only 90
       addresses; 15 have more than one licence, 10 an active beside a lapsed one. Group by premises (address, phone,
       type), not licence: the newest active decides; a lapsed licence beside an active one is history, not a closure
       signal; a closure signal only when nothing at the address is active, and to Review, never automatic; a new name
       at the same address goes to the identity queue ("same place, new owner?"), never a second listing. The licence
       name is never the public name: kept as an alias for search ("Mickey's Again Inc", "Short Stop Markets"); the
       listing shows the owner's or best-attested name. Names cleaned before matching (case, spaces, Inc/LLC, store
       numbers); one identity check (0164 §3.1, `handoffs/duplicates.md`), no second path that makes duplicates.
     - **Write-up first:** a decision for Jason with these rules and the build plan (releases in order), then the build.
  4. **decisions/0169, the Shop's App store and one lifecycle for every app** (accepted 2026-11-16). First: the Shop
     with departments, the App store, the app lifecycle (choose, install, configure, use, update, remove), the Apps page
     and the staff view. Today's Stripe and Square connections keep working until their app is built.
  5. **Then the apps, one release each, in Jason's order** (each built on 0169's lifecycle):
     1. **QuickBooks Bookkeeper:** decisions/0166 steps 1–2 (our ledger and a QuickBooks connector matching today's
        path, run side by side and compared; then the setup step: A or B, the starter chart, the catalog's type,
        income, cost and link, the plan detected);
     2. **QuickBooks Payments:** 0166 step 3's payments layer (routing, the fallback, refunds through the original
        provider, clearing accounts), QuickBooks Payments its first processor;
     3. **Stripe Payments:** 0135's connection moved in, with "Which should I use?" and "Don't have an account?";
     4. **Facebook Personal:** decisions/0168 Phase 1;
     5. **Facebook Business:** 0168 Phase 3 on (waits for Jason's Business Verification and Meta's App Review).
     6. **Storefront:** 0139 moved in; its setup includes the address (keep trvgo.us/<name>, bring a domain, or buy one).
        **With it, trvgo.us's hyphenated addresses** (found 2026-11-17 by the favicon build; Jason: "add to storefront
        app"): `https://trvgo.us/round-valley`, `/sj-portables` and pages like `/shop/about-us` get Apache's own 404
        ("…while trying to use an ErrorDocument") and never reach `trvgo/index.php`; `/abc12` and `/sjportables` do.
        Likely `trvgo/.htaccess`'s rewrite pattern allows only letters and digits: widen it to hyphens and slashes
        (real files and folders still excluded), give trvgo a working ErrorDocument, name the `.htaccess` separately in
        the release (dotfiles aren't synced), and test a hyphenated storefront end to end, including a business's own
        domain through the Fly edge (`X-TV-Host`), untested.
     7. **Domains** (0169 §1a): **live as release #71** (2026-11-17 03:30 UTC, synced and verified; session archived) from session_01CXLi5j7MKBy27a6L7AXRHN (started 2026-11-17 00:53 UTC at
        Jason's ask): Shop → Domains, the account's Domains tab, and the shared wallet (0166 §6a) only. Joining storefronts to the account's domains
        stays with app 6 (Storefront), queued; the storefront's Connect your domain is left as it is until then.

     8. **Outside mailboxes in Pulse** (Jason, 2026-11-18, from the Communications draft decisions/0172 §4.7, PR #903:
        "the app build should address these questions, so move it to the session manager to include into the app build
        queue"). Members get outside mailboxes as an App store add-on; for businesses the app build settles: how a
        business connects its own mailboxes (IMAP/POP, Microsoft sign-in, Gmail, SES receiving), whether it's an add-on,
        in plans, or from which plan up, its price, and set-up and standards. Connection details and rules are in 0172
        §4.7 (once 0172 is approved).
     Others (Square, Tickets, Appointments, Gallery storage, calendars, 1Password…) to be discussed with Jason next.
  6. **The cleanup stage** (its own area; can run beside the above). **Fixes in the code:**
     **Moved to the Control Board** (Jason, 2026-11-18: "clean up fixes that touch the system should move into the
     system board session so they can be addressed as it builds the board"): 18 fixes are now in
     `handoffs/control-board.md` ("Cleanup fixes folded in"), built with the board's releases.
     - Data cleanup's "From visitors" label;
     - Admin search on a phone (seen 2026-11-17, 390px): a result's where-it-lives line takes the row, so names shrink
       to "Na…", "Bus…", "Em…". On phones, put that line under the name, full width.
     - The switch-on check's `BRAVE_API_KEY` hold is correct (Jason, 2026-11-17: Brave and Tavily both present and
       ready; which one a workflow uses is the workflow's matter). (The 36 ungated calls: gated by staging-gate.zip.)
     - **Supabase vector security, its own small release** (handed back by the Control Board session, 2026-11-18):
       `Vectors::setupSql()` (Supabase card) leaves `tv_vectors` without row level security and `tv_match` callable by
       Supabase's public roles. Add `enable row level security` and revoke `tv_match` from anon/authenticated/public with
       a grant to service_role. Jason ran these by hand on 2026-11-16, so live is safe; this makes a fresh setup safe too.
     - **OpenStreetMap coverage reads our Geofabrik copy, its own release** (handed back by the Control Board session,
       2026-11-18: it changes how W1 gathers, which 0171 leaves alone). Coverage jobs (800000013, 800000014) wait on
       Overpass with every server held; read `open_places` (Geofabrik) first like W1 (#101), Overpass only when one is
       open. With it: a crawler run whose only failure is a held service ends ok (Railway showed CRASHED).
     **For Jason to address in the cleanup** (Jason, 2026-11-17: "Add these to the queue for me to address in the clean
     up"):
     - **Records requests to the Arizona Corporation Commission and New Mexico's Secretary of State** for their
       registers as files (or an API, or our host allowed); they unblock the AZCC and NM SoS readers and W14
       (`arizonabusinesscenter.azcc.gov` answers 403 from the build environment; the pre-flight reached both from the
       site). Each site's terms read first (0164).
     - **Wikimedia Commons for heritage (W6):** store its facts with credit, or only link to it. (Suggested: accept
       public domain, CC0, CC BY and CC BY-SA with credit and licence shown, files unaltered; skip no-derivatives and
       non-commercial; National Park Service photos checked per credit.)
     - **Approve the licence-source strategy, decisions/0164 §7.1** ("when the official licence source is blocked or
       lacking": records request, the claim-time registry number, other free authorities, a licensed aggregator only by
       paid override, else "no authority source yet"). It went into `main` with #851 but needs Jason's OK before anything
       is built from it (then queued: W14's five step states, the letter template, the registry-number field and a
       one-look task, a SAM.gov reader, the aggregator's PaidOverride need). Fold queue 3a's monthly manual exports in
       as a step if he agrees.
     - `GITHUB_SYNC_TOKEN` renewed by Jason 2026-12-16 (both repos; Actions and Contents read and write, Metadata read: ReleaseWatch needs Actions write to start the 3-way sync, a read-only token stopped syncs 17:55-19:10 UTC); expires Dec 16, 2027: renew at https://github.com/settings/tokens. (`HF_TOKEN` and
       `BRAVE_API_KEY` are set on Railway.)
     **Visual fixes** (Jason, 2026-11-17: "add to visual fixes queue"):
     - **Discovery's hero doesn't follow the process already decided** (Jason, 2026-11-17: "when I click regions it
       doesnt really feel like the page changes visually … The hero is not changing like it should", then "I thought I
       already outlined this process"). The process: **real photos first** (journeys' photos for that place and the
       places inside it, 0058 §30 and the explore-hero section; then the page's own photos, e.g. landmarks' Commons
       photos), **stock only when there's no real image** and replaced by itself the moment one exists (0138, 0143 §4),
       and stock picked **this place first, then its region, then representative of the subject** (0143 §5,
       `StockLibrary::pick`). The code doesn't: `website/discovery/index.php` (lines ~497, 582, 599, 650) passes no place
       for Regions and Parks (Parks ignores `state=AZ`) and the same subject `landscape` everywhere, and
       `tv_explore_hero()` takes the one stock photo before the page's own landmark photos (`fallback_slides`,
       `dv_hero_photos`, 6 a view). Fix it to that order, each view passing its place (and a subject that fits the
       view), several real photos with arrows; and make switching views visibly change the hero (its photos, the tab
       in the heading, the view's own cards on it as the Overview has).
     - **An empty footer edit zone squeezed to one word per line** (Jason's screenshot, 2026-11-17, under the "Local
       businesses / Cities & towns" counts): the zone "…page, above the footer is empty: Edit to add a section" sits in
       a narrow column, so its tag and text wrap a word a line. The zone should take the full width of its row (or the
       page). Moot for visitors (they don't see empty zones), but goes with "editing switched on".
     - **Page-builder editing is switched on, not always on** (Jason, 2026-11-17: "i would prefer to have to activate
       these feature"): today a staff account with `pages.edit` sees every zone outlined with "Not published yet" and
       Edit on the live site (`Blocks::zone()`, `js/tv-editor.js`). Make it off by default: an **Edit page** switch in
       the profile menu (or the admin bar) turns on editing for that device until turned off; with it off, staff see the
       page exactly as visitors do.
     - **Stock photos show their byline** (Jason, 2026-11-17: "the by line should be shown, with maybe an i icon to show
       more"): replace the "Stock photo · Representative" pill with the photo's credit shown on the photo ("Photo:
       jplenio on Pixabay"), with an ⓘ that opens today's panel (representative photo, licence, link, About stock
       photos). Keep it `tv_icon()` and the brand look; check on phones.
     **To purge or remove** (Jason, 2026-11-17: "put anything that needs to be purged or removed into queue under
     cleanup stage"). Each is checked against the live site first and removed only with Jason's OK where marked ⚑:
     - **Amazon S3:** empty the old bucket `traversence-media` (from 2026-11-18, once a week on R2 shows nothing missing;
       0151 step 5) ⚑, then narrow the AWS key (`AWS_ACCESS_KEY_ID`) to SES sending only, then delete the `#OLD
       S3_BUCKET=traversence-media` line from `.env`.
     - **`.env` leftovers** (Jason removes them; nothing reads them): `MIGRATION_RUNNER_TOKEN` (its scripts are gone),
       `AUTO_IMPORT_MIN_CONFIDENCE` (moved to Thresholds), Cloudflare's stray `token_value=` (the R2 page's token value;
       not read; keep it in 1Password if wanted, don't revoke: it may be the R2 key's own), `DEFAULT_GEO_HUB_SLUG`
       (with the hubs-by-location fix), and `QB_INCOME_ACCOUNT_ID`/`QB_REFUND_ACCOUNT_ID` once 0166's setup step is live.
     - **Settings:** the "Default place" row (goes with the hubs-by-location fix).
     - **Claims:** the lapsed claim on `app/lib/Store.php` by the archived photos session: clear it with `checkout.py`.
     - **GitHub:** merged `claude/…` branches (Branches → trash), keeping `claude/session-manager-checks`.
  7. **Release B's small leftovers:** P3-5 (the owner's "Check these") and P3-2's Facebook-link case.
  8. **Communications, decisions/0172** (accepted 2026-11-18, draft 16; hand-off `handoffs/communications.md`). Builds in
     0172 §6's order (Jason: "Text, Email, Push engines... are separate builds"):
     1. 0171's alarms (the Control Board, building), then 0167, the email engine (its four steps below);
     2. one dispatcher into Pulse;
     3. levels, flags and mailboxes in Pulse;
     4. listing pages and cards (only what a listing can do);
     5. the push engine, its own build;
     6. outside mailboxes (app 8 in item 5);
     7. comments, bookings and groups;
     8. the text decision first (the open questions are in `handoffs/communications.md`), then its engine.
     **0167, the email engine** (accepted 2026-11-16), in its four steps, each a release
     for Jason's review:
     1. System Configuration → Communications: senders, mailboxes from cPanel on every domain, Check and Send me a
        test, domain health read-only; Bluehost sends logged;
     2. manage: make, suspend and reset mailboxes, passwords written to `.env` by the site, the routing table, DNS fixes;
     3. Pulse: incoming mail in the Stream, bounces and complaints as items, the Sent view, failures as cases;
     4. compose in Pulse, with threading; one inbox per person across the mailboxes they oversee, and a From choice (§2a).
  (decisions/0168's phases are apps 4 and 5 in item 2; its later phases follow those.)
  9. **Backups for the needs that have none** (Jason, 2026-11-17: "this needs to be a future build so pass it to the
     session manager for adding to the work queue"). Recorded in decisions/0163's note "the source map, ours first, a
     backup for every need", table "Planned backups" (in PR #840). Not needed for launch; until each is built the
     pre-flight shows it as "no backup yet, planned". Jason's order: database backups and the read-only copy first.
     1. Hosting (Bluehost): nightly database backups to R2 or Supabase; a nightly read-only copy of the public pages
        (guides, listings, places) served from Cloudflare or the Fly edge when Bluehost stops answering (Supabase can't
        run the PHP site).
     2. The engine's host (Railway): Bluehost jobs keep the light tasks; the same crawler image on the traversence Fly
        organization for the heavy ones.
     3. The sync (GitHub Actions): Railway runs `sync.py` on its schedule; the result recorded in git once GitHub is back.
     4. Our payments (QuickBooks): Stripe as a second processor, then wire or check; no card processing of our own (PCI).
     5. Marketplace checkout: the business's other processor if both are connected, else pay at pickup or contact the
        seller.
     (The source map's own builds stay with the pre-flight session after PR #840: (a) the pre-flight judging by need,
     our own data copies checked; (b) W1 reading `open_places` (the Geofabrik copy) before Overpass; (c) the other
     workflows' fallbacks.)
- **Jason, from the Domains build:** set **Own domains on storefronts** to **test** on the Name.com card
  (https://traversence.com/admin/config/services) to try domain sales; **withdraw release #70** (staged, never shipped:
  its migration wasn't add-only; #71 replaced it) on the site manager's Releases page.
- **For Jason to sort out:** the **Chameleon Filter** (brand.md §5, architecture.md §22, 0003, 0131 §3). **Already built
  in guides:** the Visiting / Live here dial and each section's picks (relevance, proximity, kind, season; never paid);
  **Jason's frame (2026-11-17):** the place tree and the topic tree joined by home, touch points and reach (0170 §2)
  "is the chameleon filter in my head": the filter is the lens that, for a visitor's intent, picks which links to follow.
  **still to decide:** the Community track, the filter beyond guides, and its use of the intent tags (0170 §1a): how each place's page shifts emphasis by the visitor's track (Get Local, Let's Explore, Community), which
  tags and items show for each, and the DIKW climb. Phase 4's intent tags (decisions/0170 §1a) are its data; its
  design is Jason's to decide (Jason, 2026-11-17: "put chameleon filter on the queue for me to sort out"), then a
  decision and a build. Two questions with it (2026-11-17): (1) where research finds a real community organization
  with no group, should the Community track invite it to claim its listing and start one? Groups are never
  auto-created; they stay person-made (Jason). (2) When an item is both Get Local and Community (a church, a library),
  which track leads on a place's page? Tabled by Jason for another day.
- **Jason's own, any time:** Meta Business portfolio and Business Verification (0168 Phase 2); the OSM forum statement (`research/osm-overpass-2026-11-13.md` §2), and the SES dashboard
  check for bounces lost while the bot check blocked them.
- **Telling Jason something waits on him (Jason, 2026-11-28: "make sure to email/push a notification when you need me"):** whenever the CEO says a Decision Brief or anything else waits on Jason, the session manager adds one message to `releases/batch.json` "messages" in the same turn: the CEO's title ("Decision waiting: <what>"), and its link set to the CEO session. Run `gauges.py`, then merge. The site emails and pushes it once (FounderMail, founder_mail_tick every 10 minutes, through Notify). It reaches him up to about an hour after the merge, because the site keeps gauges.json for an hour. Carry this into every CEO hand-off.

## Stopping point, 2026-11-28 ~19:00 UTC (usage at 98%; Jason: "Pass what you can to batch so things can continue to progress, queue releases for review when we have usage")
- **Release line** (session_01CXLi5jUERktaQyfVHekd5i, Fable): told to stop building at a clean point; its own note is `handoffs/release-line-2026-11-28.md`. Live today: #334, #338, #339, #340, #341 (each with its Founder notification). Already in the pipeline carries on by itself.
- **Batch fix:** `tools/batch/batch.py` now saves each answer's stop_reason and usage and says BLANK (never a 0-byte answer); `test_batch_blank.py`. Jobs 18/18b/18c were blank because every answer spent its 16,000 output tokens thinking; W3 jobs at 32,000 wrote text.
- **Batch submitted:** `msgbatch_013k6mwxqz3qcisdvk2VCdiZ`, 25 Opus jobs, at most $9.68 (jobs: `handoffs/batch-jobs/w4-agents-and-queue-opus.jsonl`; running total before it $79.31 of the $108 stop): the 22 "planned" agent steps (each on its "Agent online NN" ticket, wave order), then publish-on-pass, the Team page's wording, and deliveries.py's migration-only gap. Search release 1 and the care claim kinds already have ready drafts in `research/ai-results/ready/`.
- **When usage returns (Tue Dec 1 18:00 MST, or sooner on Jason's word):** fetch it (`python3 tools/batch/batch.py fetch msgbatch_013k6mwxqz3qcisdvk2VCdiZ --out research/ai-results/w4-agents-and-queue/`), check for BLANK, then a session verifies, tests and sends each from the queue in order: the rules release first (Jason's Approve press, then raise to Building and Implementation; notify him when it's available), then the agents one at a time in wave order, then the queue items. Nothing ships from a batch unverified. Any agent whose drafted step differs from its row in `handoffs/team-agents-rules.md` needs a new press: tell the CEO before that release.
- **Logged for the queue (CEO, 2026-11-28 20:10 UTC; Jason: "Permission page is ridiculous"):** ticket at Planning under the agents' goal, ahead of wave 2: "Give a role its level and department from its Team card: the suggested one shown with its source, one button to give it (R23; 0180 §2 the Founder gives it)". Seed it with the next seed when usage returns; not built until then.
- **Overage (Jason, 2026-11-28 20:20 UTC: "Release session is ok to use overage to process Releases only. Every thing else can wait."):** past the weekly limit, the release line works only to carry releases through the pipeline to Live, in queue order, including fixing a release's own check failures. No drafting, research, audits or tooling on overage. The session manager uses overage only to record Lives and to tell Jason when he's needed. Every session ends every turn with no text (Jason, 20:13 UTC; CLAUDE.md, #1710).

## Five sessions and the Work queue plan (Jason, 2026-12-02 ~13:25 UTC; decisions/0181 §2's note)
- Sessions reporting here: ADR manager session_01CXLi5hxQXYM7BMVvok45Yt; UI/UX manager session_01CXLi5iFFo2GAJHGaCpbpQK; Builder (the release line session_01CXLi5jUERktaQyfVHekd5i until its hand-off, then a fresh Opus session titled "Builder"). CEO session_01CXLi5iCdnq53AU3mLSTS9w.
- The session manager runs "The Work queue back under control" (0181 §2's note): triage, order A–D, lanes, 12-hour claims, targets (open <= 60 by Dec 6, 0 late P1 by Dec 9); one message to the CEO when triage is done, with the counts.
- **Cut the chatter (Jason, 2026-12-02 ~14:40 UTC: "all sessions need to cut the chatter!"):** no text in any session's chat, the session manager's included (the harness's "user hasn't heard from you" prompt is no reason to write); messages to the CEO only when Jason is needed or the line stops, the rest batched. Put this line in every new session's opening prompt. Usage rules (~14:30): no subagents or Workflow, no batch without a ticket and --max-usd, no polling, checks only where a page changed, read only what the ticket needs, hand off at 200k.
- **New Builder:** session_01CXLi5iyhgwNk36Gm58GdYT (the old release line is archived).
- **Before spawning a Builder (CEO, 2026-12-03 02:15 UTC):** for a line the CEO ordered, tell the CEO before starting a fresh Builder (and the CEO does the same), so two never start for one hand-off. The A-fix Builder is session_01CXLi5hH6efF1azQrLpNVoi and reports to the CEO; the line stops once the A-fix is live (Jason, 2026-12-03).

- 2026-12-03 11:35 UTC (CEO): Jason added PR permissions for Builders in `.claude/settings.json`. They can open a PR, update its branch and merge it through `gh api`, in this repo only. Every new Builder's opening order tells it to use them. Opening orders also carry the ticket number and the "tell the CEO before spawning" rule (above).

- 2026-12-03 12:20 UTC, R38 (Jason; PR #1862): the session manager keeps no timed cadences. The 4-hourly and hourly checks are disabled, and no 15-minute review or hourly id list remains. It acts on events: CEO and Builder messages, a release record landing on main, a sync run finishing. A wait on GitHub is a background watcher that polls politely and backs off, not a timer. R38 was passed to the live Builders (overhaul, design gate, #184) and the #184 reviewer. #184's 20-minute "check bookkeeper-2" reminder is to be replaced by a watch on its release record.

- 2026-12-03 12:21 UTC, CEO's decision on design_due roles (#189). It applies once design-gate.zip is live and byte-checked:
  - (1) The UI/UX manager (session_01CXLi5iFFo2GAJHGaCpbpQK) resumes as the designer, for design_due work only. Its first job is #186's mockups; #166–174 stay parked.
  - (2) On the first design_due that names specialists, the session manager starts one "Specialist reviewer" session (not one per role). It takes each named role in turn and records each verdict separately on the ticket, every veto kept (0180 §8). It may draft with the Batch API. It is archived after a day idle and restarted on the next design_due.
  - (3) The PM's approval is the site's code once every role has passed; there is no PM session.
  - (4) Every session started names its ticket (#189, or the ticket under review), and the CEO is told before any start.

- 2026-12-03 15:04 UTC, Jason's ruling, relayed by the CEO: "Notice should alert and trigger response so only what info is required to do that." No session (CEO, session manager or Builder) sends Jason a push or an email unless he must act. That means a Tier 5 ruling, a step only he can take, or something broken that only he can fix. Each notice holds only what he needs to act, plus the link to the exact place. No status or "it's live" notices. The site-side template change is ticketed (the newest queue move). Every new session's opening order carries this rule.

- 2026-12-03 15:09 UTC, the CEO's usage order (Jason: "a session can chew up a lot of usage in an hour"). On every event it handles (a release change or a message), the session manager runs get_session for each working session. This is event-driven, not a timer (R38).
  - Over 200k context: the session hands off at its next break.
  - Cost rising more than about $10 within an hour, or a session looping on the same step: interrupt it and tell the CEO.
  - Builder opening orders stay short and point to files.
  - The overhaul Builder (472k) and the design-gate Builder (630k) were told to finish what's in flight, write a hand-off and be archived. Fresh Builders follow, one at a time, only for the next ticket.

- 2026-12-03 15:10 UTC, the CEO's next tickets, in order, one fresh lean Builder at a time. Each opening order is short and points to the ticket and its files. The first starts once both current Builders are archived, and the CEO is told in one line before each start.
  1. Queue move 106: scope-only release checks, plus the page-structure check.
  2. Queue move 110: notices to Jason only when he must act.
  3. Queue move 49: the Launch Checklist as the first Project, with the executives' items drafted by Batch at half price.
  4. Queue move 57: R38 applied to the site's timed jobs.
  5. Queue move 108: the stray-page cleanup.
  6. Queue move 72: the Bookkeeper Project, stage 1 standards.
  - #194 part 2 and the approval matrix's remaining wiring go with whichever Builder finishes approval-matrix-2.

- 2026-12-03 15:11 UTC, Jason's rule, now part of R6, relayed by the CEO: builds are scoped to hand-off points. Each ticket is split into releases small enough to finish under 200k context, with one fresh Builder per release. A session hands off only at a release boundary (live, synced, claims returned, hand-off file written), never mid-build. A session nearing 200k finishes its current release, then hands off. The session manager splits each next ticket into releases when it plans the Builder.

- 2026-12-03 15:28 UTC, Jason's direction (R4; from a screenshot of a Builder writing chat text: "This does not look like its working silently"), relayed by the CEO and recorded on #200. Silence is enforced when a session starts. Every `create_session` carries `append_system_prompt`: "R4: write nothing in your own chat; end every turn with no text; status only via tool calls, ticket record moves, and one short send_message to the session manager per result." The opening prompt repeats it. The session manager follows it too.
- 2026-12-03 ~17:45 UTC, Jason's ruling (R4; relayed by the CEO): "if this is a system prompt then we stop fighting it. No need to log it as an incident or stop sessions over it. Just log it as a recurring issue that cant be fixed." The Claude app's "the user hasn't heard from you" nudges can make a session write chat text even with R4 in its system prompt. That's a known, recurring issue, not an incident. Never log, message or stop a session for chat text. R4 stays in `append_system_prompt` (harmless). The post-turn chat-text check is out of #200 r2 (moves 145/146/177 withdrawn, ruling recorded as move 181). Today's chat-text records on #201 are marked as the known issue and aren't counted (move 182).
- 2026-12-03, Jason's direction (via the CEO): "Make your notes about each of them for use against our future builds." Two design references are in main: `design/identity-verification-reference.md` and `design/guided-filing-reference.md`. The ADR manager cites them in planning for any ticket that touches claims or verification (0070, #142), business onboarding or E-commerce setup (0141/0142), the Shop checkout (0169), multi-step admin flows (R23), or address or name entry. Each one's "what tripped us up" table is checked at Confirm. Tell every new Builder whose ticket touches these areas, in its opening prompt.
- 2026-12-03, a third design reference (CEO, from Jason's "Business Registration/EIN"): `design/ein-application-reference.md`. It goes on the ADR manager's standing list next to the other two. Cite it in planning for business onboarding and identity, the sealed tax ID (the identity ticket, moves 198/199), and any form with strict field rules. Its "what tripped us up" table is checked at Confirm.
- 2026-12-03 ~19:40 UTC, standing order (Jason: "why is nothing moving unless I ask for it to move?"; CEO 19:47). The queue moves by itself:
  (1) On every event that frees the lane (a release live and synced, a Builder archived, a ticket blocked on someone else), start the next ready ticket in queue order within the same turn, without waiting to be asked or reporting first.
  (2) A block on one ticket never idles the lane: park it with its reason, take the next, and come back when it's unblocked.
  (3) Run safe work in parallel: planning, ADR checks and design reviews for the next 2–3 tickets run while the current release builds. Only staging is one release at a time (R10) until 0179's parallel releases are live.
  (4) The hourly checker's "Queue idle: start the next ready ticket now" is the backstop, not the trigger.
  (5) Usage guard: about 70% of the week used, resetting Dec 9 01:00 UTC. Until then, launch-gate tickets only, with one-shot Builders. At about 90%, pause new Builders and tell the CEO.
- 2026-12-03 ~19:55 UTC, the priority rule (Jason: "Prioritize the queue with the pm. Set how new work gets Prioritized. Use batch…"; CEO 19:49), recorded as 0181's dated note. P1: a live harm, or a Checklist item due within 7 days or blocking another. P2: the other Checklist items, by due date. P3: money or revenue, with the link stated. P4: logged, not built. Within a band: earliest due, then most unblocked, then smallest. Every new ticket gets its band, due date and Checklist item at intake. Batch (Haiku first, at most $5 per submit and $15 a day) handles non-urgent analysis; sessions apply and verify its answers. If BATCH_API_KEY or the credit refuses, tell the CEO at once.
- 2026-12-03 ~19:50 UTC, Jason's correction (via the CEO): "Pm is not session manager." Per 0180, the Project Manager (8) is its own seat (L3, reporting to the COO) and owns every ticket's priority, intake and pipeline. The session manager assigns sessions and runs releases; it never ranks the queue. "Pull the next ticket" means the next ticket in the PM's order. The PM runs as its own one-shot session per ranking round, recording as "Project Manager (8) (<session id>)".
- 2026-12-03 ~20:00 UTC, Jason's correction (via the CEO): "Project Manager session, no, it is system agent." The Project Manager (8) is the site's system agent (TeamRunner, 0180; R0), never a session. The PM session started at 19:51 was archived unused. The priority rule (0181's note) becomes the PM agent's own code step under ticket #151 ("The PM agent takes and assigns the queue's tickets"), P1, right after #200 r2 or folded into it. Until that's live, the interim re-rank runs as a batch job under #151, and its moves are applied with QUEUE_AS="Project Manager (8) (system agent, batch <id>)". No session ranks anything; sessions only apply the batch's answer.
- 2026-12-03 ~19:54 UTC, batch rules (CEO's review of research/ai-results). $97.50 of the $108 stop is spent across 45 batches, leaving $10.50. Until Jason decides on the stop, only the PM agent's ranking job (Haiku, under $1) may run. Every job is checked against the remaining credit before submit. Standing rules:
  - Just in time only: a job for the ticket being planned now.
  - Analysis, rankings and checks, not whole code files.
  - Haiku first.
  - One pass, no second or third passes.
  - Output budgets sized so answers aren't truncated or blank.
  - Results applied or discarded within 48 hours.
  The ready drafts (dnl-*, promise-faq-*, team-*, search-release-1, care-claim-kind…) are triaged by the PM agent's re-rank: each is marked "use on its ticket" or "obsolete", and nothing stays on the shelf unowned. Wave 3's security and money findings get a P1 live check against the mirror (Auditor session, 2026-12-03).
- 2026-12-03 ~20:10 UTC, Jason (via the CEO): "the batch api has more than a 10 available amount." The $108 stop was our own internal limit, not the credit balance, and it's lifted. Until Jason names a ceiling, the working caps are $5 a submit and $25 a week. Every job is still estimated first, Haiku first, and names its ticket. Record the real cost on each ticket. If the API refuses for lack of credit, stop and tell the CEO. #151's "Queue to standard" isn't held to $10.50, but stays lean.
- 2026-12-03 ~20:20 UTC, Jason: "You've been told you can suggest, not invent, so this is another violation." These entries above are suggestions, not rules in force, until their tier decides them (R3): the priority rule (P1–P4 and its intake step, now marked "proposed" in 0181), the critical/high/medium severity scale (withdrawn), and "estimate +20%". The ADR manager is classifying the rest of today's orders as "set: <source>" or "suggested". Ranking and ordering use only what's cited as set.
- 2026-12-03 ~20:04 UTC (CEO, after the ADR manager's set-or-suggested check; Jason's R3 ruling ~20:20 UTC): the following entries above are **SUGGESTED, not in force**, until their tier decides each:
  - the six batch specifics (just in time; analysis not code; Haiku first; one pass; output sizing; applied or discarded within 48 h);
  - "park blocked tickets" and "plan the next 2–3 in parallel";
  - the launch-gate-only guard until Dec 9 and the 90% pause;
  - the P1–P4 bands and the intake step that gives every ticket its band, due date and checklist item.
  The $5-a-submit and $25-a-week figures are the CEO's, pending Jason (Tier 5, money), who lifted the old $108 stop. What runs meanwhile is only what's SET: the code's priority 1/2/3 (GaugeTasks.php:214), R5, 0181 §2's note (launch-gate and harm only, due dates, A–D order, 12 h claims), 0180's tiers and territories, and batch for drafts (Jason, 2026-11-28). Each suggestion goes onto the queue as one "Suggest a change to <decision>" item in its owning lane: queue and intake with the PM (8), Tier 3, plus the COO's Tier 4 where 0180/0181 are touched; batch practice with the CTO. Nothing new is invented meanwhile.
- 2026-12-03 ~20:15 UTC, Jason's ruling "A" on the batch ceiling: batch has **$50 a month** of API credit, reviewed when #151's results are in (0180's dated note, next to "the amount is the Founder's to set"). Every job is estimated first, names its ticket and records its real cost there. Track month-to-date spend against $50 and stop new submits at the ceiling. The $5/$25 figures are withdrawn.
- 2026-12-03 ~20:25 UTC, Jason: "we need to highlight the importance of the system and sessions building knowledge for the system" (CLAUDE.md R0). **Every Builder's hand-off now has a required section, "What the system learned":** the checks, assumptions, decision notes or references this release added to the system (with their paths), or "none, because …". A hand-off without it isn't done, so the session manager doesn't archive the Builder until it's there. Put this line in every Builder's opening prompt. The learning loop itself is a "Suggest a change to 0145/0179" ticket in the CTO's lane.
- 2026-12-03 ~20:20 UTC, standing check (CEO, after Jason asked why the Dec 2 Builder's push needed him): every "waiting on Jason" item gets a tier check (R20) before it reaches him or stays parked on him. Only Tier 5 is his. Anything else goes back into its lane at once. The Dec 2 Builder (session_01CXLi5ijK1EArAocfTuRAiN) was carried as "blocked on Jason" from the Dec 2 CEO hand-off without that check. Its quarantine branch, claude/quarantine-wq-batch-line, was pushed at 20:19 UTC, and its three files are byte-identical to PR #1816 already in main (a9fd0abd), so nothing needed merging. The session is archived.
- 2026-12-03 ~20:40 UTC, #200 release 3 (docs; `handoffs/session-jobs/handoff-r3.md`): R6 and R10 (CLAUDE.md and the playbook's §R6, §R10) now say what's live: the 3-way sync starts by itself on each release's Live event and the site byte-checks it (#403/#404, `GITHUB_SYNC_TOKEN`; #200 move 226), a failed start opening a ticket for the session manager; a claim silent 12 h goes back to the queue by itself (#407); every hand-off carries "What the system learned". **O2 (who starts and archives Builders) is still open:** #200's records hold no decision. Until it's decided, the session manager starts and archives Builders as now (the plan's option (a), recommended, not ruled); option (b), the site calling Claude's session API, is a paid outside service and Tier 5 (R36; plan-2026-12-03.md, O2). The hourly trigger `trig_01RUjTxT7batJBjcUbPHKp5n` is untouched; the CEO disables it once these docs are merged.
- 2026-12-03 20:26 UTC, correction to the entry above: **O2 is set, not open.** The CEO ruled option (a), recorded as #200 moves 115–116 ("decisions recorded on move 112's ticket"): the session manager starts and archives one-shot Builders on the site's events. Option (b) stays a Tier 5 suggestion. The hourly scheduled task `trig_01RUjTxT7batJBjcUbPHKp5n` was disabled by the CEO at 20:26 UTC, the confirmed action named in #200's approved plan (Undo: re-enable it). #200 is closed.

- 2026-12-04 00:31 UTC (session manager session_01CXLi5mEL5Kcw2wkjvt3Hfn): **session lineage depth limit.** The platform refuses create_session (and reminders/triggers) from a session at lineage depth 8. Each CEO or session-manager hand-off that spawns its successor adds one level, so this session manager (depth 8) can't start Builders. It sends their opening prompts to the CEO, which starts them. The fix: the next hand-off of either role is started from a shallower session (or by Jason), not chained from the current one.

- 2026-12-04 ~00:35 UTC, Jason's ruling (via the CEO; recorded on #285): "the system is supposed to be using batch api and sessions only when needed." **All building and drafting goes through `tools/batch/batch.py`**: one ticket per job, with `--max-usd`. A session is started only for a step no system path can do: applying a fetched batch draft to the live mirror, sending it with `send.py`, and verifying it. It never writes code itself. No new sessions for drafting. Before asking the CEO to start one (it's the only session below the depth limit), the session manager names the step that no batch job or site agent can do.

- 2026-12-04 ~02:22 UTC (CEO, on Jason's "why a session and not the system's CFO?"): **before starting or asking for any session, check `TeamRunner::BUILT` for a system role that owns the step** (e.g. the CFO's Tier 4 is the code step `tier4-money`, asked through the PM on the ticket). A session review of #286 was set aside for this; the incident is on #286. If the system role can't run the step (TeamRunner off on staging, a missing step), that's a Release & QA Lead diagnosis on the ticket, not a session.
- 2026-12-04, also learned: never send Jason a "your step" that no run has shown missing (incident move 957); the failed run itself raises the Founder step.
