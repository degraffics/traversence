# Needs Founder #124–#136: checked, closed or briefed (2026-12-03)

Planning job for the PM (session manager's message, 15:54 UTC; incident on #200, move 124): all 13 read "Tier 5: its brief
is ready" with every brief field empty. The ADR manager checked each against the decisions (`handoffs/adr-manager/
ticket-decisions-after-triage.md:110–122`; the items' source: `research/launch-plan-jan1-2026-11-26.md` §4 F–H, §7 Brief D).

**Why the briefs are here and not on the tickets:** a session can't write a brief's fields yet. The site has
`GaugeTasks::briefEdit()` (fields: decision, why_you, boundary, a_text/pros/cons, b_text/pros/cons, recommend,
delay_impact, cost), but `queue.py` and `QueueDispatch` have no brief move, and records are refused at the Brief stage.
That is part of the fix ticket below. Until it's live, the CEO or PM copies each brief below into its ticket's fields.

## Already set: closed with their source (5), and one folded

| # | Item | Already set by | Where it goes instead |
|---|---|---|---|
| 125 | The Marketplace keys (F.4) | Launch plan F.4 ("entered by him in `.env`, never by an agent"); R35; 0180 §4.1 (agents have no path to a live payment key) | Jason's own step, not a ruling: his steps list with its link, beside #200's O1 token ask |
| 126 | Print at launch (F.8) | 0154 (line 132): "Design, video, print and signs: a quote by email for now." | Closed: quote by email stands for Jan 1 |
| 129 | Real money once (F.5) | 0181's note of 2026-12-03 (2): "a Tier 5 item (Jason's own, like the real $4.95 purchase and refund) stays his"; 0180 §4.1 | Jason's own press on its Launch Checklist item, not a ruling |
| 130 | Tax (F.6) | 0098 (QuickBooks Automated Sales Tax; tax is a liability, never revenue); 0178's note of 2026-12-02 ~14:40 (credits carry TPT; the CFO confirms Arizona's rules against its own sources) | CFO (4), Tier 4, by the Prior Ruling Check; the accountant's confirmation recorded on the ticket |
| 132 | Promos and outreach spend (H.2) | 0108's notes: trials of 30, 60 or 90 days, Core only during the pilot (Jason, 2026-11-27); R36: no spend unless revenue covers it (printed outreach waits for revenue) | Closed |
| 136 | `GITHUB_SYNC_TOKEN`, expires Dec 16 | His `.env` step (R35), not a ruling | Folded into #200's O1 token ask (moves 116, 118); out of Needs Founder |

## Not ready to brief (1)

| # | Item | Why | Next |
|---|---|---|---|
| 135 | Hosting, after B.6's test | The brief's options depend on B.6's capacity test (launch plan B.6), which hasn't run; 0163 already sets the fallback (a read-only copy served from Cloudflare or the Fly edge when Bluehost is down) | Back to Planning; briefed only if B.6 fails |

## Open: briefed (6 written; 3 remain for Jason: #128, #131, #134. #124 and #127 are on hold and #133 already set), one screen each, recommended option first

### #124 Which priced items sell on Jan 1 (F.3)
> **On hold (Jason, 2026-12-03 ~16:05 UTC):** "I am actually reworking this so it needs to be pulled and I will bring my thoughts to CEO once I am ready." Pulled from Needs Founder and parked, not withdrawn. Nothing is built or briefed on plan sales until he brings it to the CEO. The brief below is kept for the record only.
- **Decision:** which priced items can be bought on Jan 1.
- **Why it needs you:** what we sell at launch is new policy (0180 §3); 0108 sets Core-only trials for the pilot, but not which plans and add-ons are on sale.
- **High-risk line:** Money and billing (0180 §4, territory 1).
- **A (recommended): the Core plans (Core Partner $79.95 a month, commercial.md:56) and the QR plan ($14.95 a month or $119.40 a year, commercial.md:110) only**; the Maps add-on after launch. Pros: the smallest billing surface to prove before Dec 22; QR codes are what businesses meet first. Cons: the Maps add-on's revenue waits.
- **B: everything priced** (all plans, the QR plan, the Maps add-on). Pros: full revenue from day one. Cons: more checkout paths to prove in the sandbox before the freeze.
- **If delayed:** the Shop's end-to-end tests (#90) can't be scoped; past Dec 14 it can't be proved before the freeze.
- **Cost:** none.

### #127 Order #12's books, and M2b (F.9)
> **On hold (Jason, 2026-12-03 ~16:14 UTC):** "#12 is an issue but I want to be able to address it via the system, so I will look at it when we are working on how these kinds of issues are handled directly through the system." Order #12 is the first real case for the in-admin money-record correction flow (0178; the approval matrix; the Bookkeeper #184/#72), and it comes back to him through that flow, not as a brief. M2b stays paused. Kept here for the record only.
- **Decision:** how Order #12's books are corrected ($1,111.14 invoiced against $809.10 of lines), and whether M2b resumes.
- **Why it needs you:** 0181's note: "Order #12 waits for the Founder" (Jason, 2026-11-27, "I will address this after holiday"); M2b was paused by you on 2026-11-24.
- **High-risk line:** Money and billing.
- **A (recommended): correct #12 by a cancelling entry for the $302.04 difference, recorded with its reason** (0178: money never has Undo); M2b stays paused until after launch. Pros: the books match the lines; no order-flow change before the freeze. Cons: M2b's two-leg flow waits.
- **B: correct #12 the same way and resume M2b now** (PR #1346 is built and reviewed). Pros: the approved order flow ships. Cons: an order-flow change inside the launch window.
- **If delayed:** the ledger stays $302.04 off; the CFO can't close December's books cleanly.
- **Cost:** none.

### #128 Verification: the verify number, and a rep's in-person visit (H.1)
- **Decision:** (1) suggest a change to 0070: a rep's in-person visit, with evidence, counts as verification; (2) the verify number: stay on today's, or pay for a text provider.
- **Why it needs you:** an amendment to 0070, and a spend (R36).
- **High-risk line:** Privacy and identity (territory 5).
- **A (recommended): yes to in-person visits with evidence (photo at the business, the rep's record in Sales); no paid text provider until revenue covers it.** Pros: the 1A reps can verify without one personal phone; $0. Cons: texting still runs through today's number.
- **B: both: in-person visits and a paid text provider now.** Pros: verification no longer depends on one phone. Cons: a monthly cost before revenue (R36).
- **If delayed:** claims in 1A stall on one person's phone.
- **Cost:** A $0; B a provider's monthly fee (quoted on the ticket).

### #131 Legal texts: the Terms and Seller Agreement (F.7)
- **Decision:** whether the Terms and Seller Agreement publish before an attorney's review.
- **Why it needs you:** publishing them is policy (0142); 0164's note makes an attorney's review advised, not required, for regions, but nothing says the same for the Terms.
- **High-risk line:** The mission's boundaries and Money (refund terms).
- **A (recommended): publish the reviewed drafts on Dec 21 with the attorney's review advised, not required** (as 0164's note for regions); the attorney's comments become a later release. Pros: launch isn't held on an outside calendar. Cons: legal risk until reviewed.
- **B: publish only after the attorney signs.** Pros: lowest legal risk. Cons: launch depends on the attorney's date.
- **If delayed:** checkout can't go live without published Terms (0142's acceptance log).
- **Cost:** A $0 now; B the attorney's fee.

### #133 The revenue mix (H.3)
> **Already set; withdrawn (Jason, 2026-12-03 ~16:12 UTC):** "133 was addressed, it should have the new tiers and all of the shop details for adding and upgrades." Sources: commercial.md §1.1 (five tiers), 0108, 0169. This brief should not have been written (it was logged as an incident on #201). What's left is a Tier 1–2 doc fix: commercial.md §4/§6 are rewritten from those sources. That has its own ticket, which waits behind #124's hold. Kept here for the record only.
- **Decision:** the target revenue mix across the five tiers, for commercial.md §4/§6 (out of date since 10-15).
- **Why it needs you:** commercial targets are the Founder's (0180 §2: new policy).
- **High-risk line:** The mission's boundaries (zero-commission commitment).
- **A (recommended): set the pilot's mix from the decided success ladder** (0181's note: 4a 10 Core trials converting by ~Apr 2027, 4b ~73 paying, ~$69,800 a year by ~Oct 2027), and update commercial.md to match. Pros: one target, already decided in substance. Cons: other tiers' targets wait for pilot data.
- **B: a full five-tier mix now.** Pros: complete plan. Cons: guesses before any pilot data.
- **If delayed:** the weekly ladder report (#138) has no target to read against.
- **Cost:** none.

### #134 The lock's lift date and Search Console (G.4)
- **Decision:** the date the search lock lifts, and the Search Console account.
- **Why it needs you:** 0181 §4: "Lifting it is Jason's call alone: the date and the Search Console account."
- **High-risk line:** Public addresses and routing (territory 3).
- **A (recommended): Jan 1, once every Launch Checklist item is ticked at the Dec 31 go/no-go; Search Console under the company's Google account.** Pros: search opens with launch. Cons: none if the checklist is complete.
- **B: a later date after launch** (e.g. Jan 15). Pros: two weeks of live use before search traffic. Cons: no organic search at launch.
- **If delayed:** G.4's release can't be scheduled inside the freeze plan.
- **Cost:** none.

## The fix (one ticket, live harm, R5)

Opened as: "Needs Founder only with a complete brief, one at a time, one Decide button; Site health findings to the
Release & QA lead". Already set, to cite: 0180 §1 Tier 5 (the 4-part brief), 0179 rule 3 (the Decision Brief's form),
R20 (only a Founder ruling reaches Jason, as a Decision Brief), R23 (one button where it's shown), the matrix's notice row
(queue move 110: notices only when he must act), 0179's notes of 2026-11-28 (findings to the owning lane, the audit), V12
(Release & QA Engineering Lead). New, as suggestions: none beyond the code (the gate already refuses Brief → Waiting
until the fields are filled; the fix is that nothing reaches "Needs Founder" before then, and sessions get a brief move).
