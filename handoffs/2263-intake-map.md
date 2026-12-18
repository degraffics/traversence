# #2263 r5a: the intake door, its map and the 12 tickets (for the Senior CEO's and Jason's approval)

Nothing runs on live until this is approved. The code is `SupportIntake::receive(source, payload)` (`app/lib/SupportIntake.php`); the map is data:
`releases/support-intake-map.json` (a byte-equal copy ships as `app/data/support-intake-map.json`; `tools/support-step5-tests/r5a.php` keeps them equal and
validates every rule's value against 0184 §1's lists and `app/admin/manifests.php`). The 12 ids are in the map's `first_batch.ids`, run only when its
`approved` names who approved.

## How a Work ticket becomes a support ticket (source `work_queue`)

Each field comes from a rule on the Work ticket's own data; the first rule that matches decides, and the ticket's first thread line says which rule did.
No rule: the field is flagged **needs mapping: <field>**, a provisional value is stored (a ticket can't exist without one) and the first task settles it.

| Support field | Rule (source field → value) | No rule → flagged, provisional |
|---|---|---|
| Channel | `asked_by` = Jason → **Founder**; `asked_by` anyone else → **Agent**; `ticket` audit → Audit; `ticket` resolution → Founder; `who` starts "Session (" → Agent | Agent |
| Category | `gauge` area:issues → **Issue**; area:ideas → Request; area:reports → Report; area:decisions → Decision; `ticket` audit → Alert; resolution → Decision; `ticket` work → **Request** (a Work ticket is something to build or change); Diagnosing confirms | Request |
| Area | `gauge` area:control-board, area:queue → config/control; area:scheduler → config/scheduler; area:alarms → config/alarms; area:preflight → config/preflight; area:releases → config/releases; area:costs → config/costs; area:orders → backoffice/orders; else the ticket's own words (what, why, done when, goal) name **exactly one** `/admin/<module>/<section>` that is in `manifests.php`; two or none decide nothing | config/control (where the Work queue shows it) |
| Priority | `level` critical/urgent/due/routine → 1–4; else the Work priority number 1–4 | Routine |
| Tier | the Work `tier` 1–5 | I |
| Subject | `what`, one line, 255 | (empty refuses the ticket) |
| Request | `what`, then "Why: " `why`, then "Done when: " `done_when` | |
| Sent by | `asked_by`, else `who` | |
| Ticket # | code, by day, as for every ticket (TRV-20261218-…) | |
| Status | **Incoming** (never replayed); the old stage, owner, release, hold, level, tier and gauge are information on the first thread line | |
| Thread | line 1: "Imported from Work-queue ticket #N as received…", the raw record as its evidence; line 2: Received; if flagged, one line "needs mapping: …" | |
| Tasks | the category's playbook (`releases/support-queue-playbooks.json`; shipped copy equal): its Diagnosing steps (Issue: 3, the last "Confirm category and area"); a category with no drafted playbook (all but Issue today) gets the one standing task "Confirm category and area" | |

Run once: the clock's script (`support_tick.php`, the site's own every-5-minutes job, as r5's proof ticket used) calls `SupportIntake::runApproved()`; a Work
ticket already imported (`support_tickets.legacy_task_id`) is skipped, so a second run adds nothing.

## The 12 (from the repo's copy of the Work list, Sync 17:44 UTC; live reads each row itself and applies the same rules)

(a) today's: #2258, #2261, #2263, #2271, #2272, #2266 (queue move 20418, the markDelivery fix), #2274 (queue move 20453, inbound and bounces; not yet in the repo's list, read live).
(b) the 5 most recent open Work tickets with asked_by Jason, not in (a): #2260, #2174, #2162, #2161, #2160 (from `queue.py report`'s "Jason's own requests open: 18"; newest by created time).

| # | Title | Channel | Category | Area | Badge | Old stage | Flagged needs mapping |
|---|---|---|---|---|---|---|---|
| 2258 | Support queue step 3: release-path fixes | Founder | Issue | config/control (provisional) | Routine II | planning | area |
| 2261 | Direct upload page: the ticket number fills itself… | Founder | Request | config/directupload | Urgent I (provisional) | confirmation | tier |
| 2263 | Support queue step 5: build the queue list and ticket page… | Founder | Request | backoffice/support | Urgent I (provisional) | building | tier |
| 2271 | Gate tooling so the integration map is checked by code… | Founder | Request | backoffice/support | Urgent I (provisional) | confirmation | tier |
| 2272 | Playbooks as code: a playbook per category is data… | Founder | Request | config/control (provisional) | Urgent I (provisional) | planning | area, tier |
| 2266 | ReleaseWatch::markDelivery never marks a delivery live when it carries a migration | Agent (asked by Senior CEO) | Request | config/control (provisional) | Urgent I (provisional) | planning | area, tier |
| 2274 | Support replies, inbound and bounces (r4b gaps 1 and 2)… | Founder | Request | config/control (provisional) | Due I (provisional) | planning | area, tier |
| 2260 | Support queue step 4: mockup of the queue list and ticket page… | Founder | Request | config/control (provisional) | Urgent I (provisional) | planning | area, tier |
| 2174 | pm-run's thinking steps (triage, plan) use the site's Batch lane… | Founder | Issue | config/control (provisional) | Routine II | planning | area |
| 2162 | A page the verify can't read goes to the audit team member… | Founder | Issue | config/control (provisional) | Routine II | confirmation | area |
| 2161 | A verify's judging step runs on the Batch lane… | Founder | Issue | config/control (provisional) | Routine I (provisional) | hold | area |
| 2160 | A verify that can't read its page, or a question already answered… | Founder | Issue | config/control (provisional) | Routine II | planning | area |

(The table is the door's own output on those records: `tools/support-step5-tests/r5a.php`.) 10 of the 12 land flagged; each flagged ticket's first task is
"Confirm category and area (needs mapping: …)", and the Issue ones also get the playbook's other two Diagnosing tasks. None is replayed through a stage.

## What needs a ruling before it runs

1. **Provisional values.** A ticket can't be stored without a channel, category, area, priority and tier (0184 §1; `open()` refuses), so a field no rule decides
   is stored with the map's provisional value (above) and flagged on the thread; it is never silent. The alternative is to leave those tickets out until
   someone names the area. Recommend: as built.
2. **Category for "ticket work".** The one rule that isn't an exact source word: a Work ticket whose gauge isn't a TicketIntake type is a **Request**
   (0184: a Work ticket is "something to build or change"). Diagnosing confirms it.
3. **Area buckets.** The Work queue's `area:records`, `area:issues`, `area:backlog` etc. are buckets, not admin sections; only the eight listed map by table.
   The rest take the admin page the ticket itself names, else flag.
4. **Tier.** A Work ticket with no tier gets Tier I flagged (not inferred).
5. **Set (b)** assumes "Jason's own requests" (the report's list, from the live records' `asked_by`) is the asked_by test; the repo's copy of the Work list has no `asked_by` column.

## Gaps (named, not hidden)

- A session with no live shell can't make live data except through a script the site already runs: the clock's script runs the batch once the map names its approver, so the release that carries the approval is the release that imports (nothing runs before).
- The Work queue's own records are not changed or moved: the 12 stay on it; the support copies carry `legacy_task_id` so the cutover (a later ticket) can link and close them.
- The queue's place in the admin menu (Back-Office › Support) is with Jason; not moved.
- `SupportQueue::proof()` stays until the Senior CEO confirms the proof ticket on live.
