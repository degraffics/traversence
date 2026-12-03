# 0178: Order money policy: refunds, cancelling, credit, terms, cards and delivery with a balance

**Status:** accepted (Jason, 2026-11-23, in two pop-ups, reviewed by the session manager and the Design reviewer).
**Builds on:** 0098 (fix, credit, then refund; credits 90 days), 0101, 0177 §4 ("Paid in full or overrides"), the order
model (`research/order-model-2026-11-21.md` §1.8, §1.9), the order management design
(`research/order-management-design-2026-11-23.md`, approved the same day as the plan, releases M1–M7).

## Why

The design's §5 collected the money-policy questions for one review instead of asking them one by one. These are his
answers. Each is built in the release named.

## Decision

1. **Refunds: always ask Jason.** Every refund, whatever the amount, waits for his OK. An admin prepares it on the
   order (the amount, the reason, the payment it comes from); it goes to Jason as a Pulse case with Approve and
   Decline; only on Approve is the money sent through QuickBooks. Today any admin can refund any amount
   (`admin/order.php`): that narrows. (M2)
2. **Cancel window: until the vendor accepts the work order.** Cancel is offered until the vendor accepts it with
   their job number; after that it's greyed with the reason ("The vendor accepted the work order on <date>: it can't be
   cancelled; a credit or a refund instead"). Model 1.9's "once production schedules it" is read as the vendor's
   acceptance. (M2)
3. **Credit on account: staff apply it, the system suggests it.** When a client with credit is invoiced, the order
   shows "Credit available: $X · Apply it"; staff press it, with Undo. It is never taken off by itself. This builds the
   missing half of 0098's credits (`credit_used` is written for the first time). (M3)
4. **Credit terms: Net 15 and Net 30, granted by Jason only.** Terms replace "invoice later" (model 1.8); only Jason
   grants them to a client's account, after the credit process; a deposit can still be asked to offset risk. An order
   on terms is due by its terms' date, and the vendor and delivery don't wait for payment (model 1.8: "balance due per
   terms"). (M7)
5. **Card by phone: no keyed cards.** Staff send or copy the client's pay link; the client enters their own card.
   Nothing in the admin takes a card number. (No release: it confirms what's built.)
6. **"Yes, I have it" with money owed** (Jason: "should prompt the admin to address balance, if received, mark paid,
   if not, collect... override with reason, then proceed."):
   - The client's confirmation records the delivery and thanks them; the order does **not** complete.
   - It becomes the order's next task, for the admin: **Delivered, balance due**, with three ways forward where it's
     shown (the board's row, the order page's Money line, a Pulse step):
     - **The money was received** → Record the payment (mark it paid), then the order completes;
     - **It wasn't** → Collect the balance (the payment step, reminders);
     - **Override with a reason** → complete it anyway (an admin; the reason kept in the history; #1307's override).
   - Then it proceeds: once paid or overridden, the order completes and the client gets the thank-you as today.
   (M1, with the state model: Delivered is the fulfilment state, Balance due the money state.)

## Not changed

0177 §4 (the vendor and delivery wait for the whole order's payment, or an admin's release with a reason), 0098's
order of remedies (fix, credit, refund), and `QuickBooksPay::guardReal()` (no test moves real money).

**Note (2026-11-23, Jason, asked in the Orders session's chat about a mockup's "Paid … read from QuickBooks · ✓ Recorded ·
Undo"): "for money, would a undo be correct or would it be cancel unless processed then it would be refunded."** Money
never has Undo. A payment read from QuickBooks shows ↗ to open it there (QuickBooks is the record; a correction is made
there and read again). A payment recorded here and not processed (a check noted, nothing charged or posted to
QuickBooks) has **Cancel the record**, gone as if never recorded. One processed (a card charged, or posted to a
QuickBooks invoice) has **Refund…**, with his OK (§1). Agreed by the session manager as the standing rule; CLAUDE.md's
"Edit or Undo" says it once. Also decided by the session manager the same day (M1b, design §3.6 (a)): a payment
QuickBooks already shows on a linked invoice is applied at once, said as "Paid in QuickBooks <date> · <method/ref>",
corrected with ✎, History kept; it writes nothing outside our records.

**Note (2026-11-23, Jason, in the Orders session's pop-up, reviewed by the session manager): M1b's two QuickBooks
answers**, for design §3.6 (built in M1b):
- **(b) "Yes, post it":** a payment recorded on an order whose QuickBooks invoice was made by hand and linked by its
  number is also received on that invoice in QuickBooks (`QuickBooksPay::recordOtherPayment()`), so it's never entered
  twice. `guardReal()` / `testHere()` hold.
- **(c) "Yes, create it":** a vendor bill recorded on an order (typed, or from their dropped invoice) is also created in
  QuickBooks as a Bill against the vendor (amount, number, date, due), linked to the order. Paying vendors stays a
  separate decision.
He also approved M1b's design (mockups `open`, `open-after`) and M1 (PR #1320) in the same pop-up.

**Note (2026-11-24, Jason, in the Orders M2 session's pop-up, reviewed by the session manager): credit memos wait for him
too.** Asked: "A credit memo also gives money back in effect … Should credit memos wait for your OK too?" Answer: **"Need
my OK"**: Issue a credit memo prepares it; he gets a Pulse case with Approve and Decline, like a refund (§1); nothing is
credited (and nothing made in QuickBooks) until he approves. Built in M2.

**Note (2026-11-25, the Orders session's wrap-up): where it stands.** Live with M2 (#279): §1 refunds and, by the
2026-11-24 note, credit memos prepared on the order and waiting for Jason's Approve or Decline in Pulse; §2 cancel until
the vendor accepts; §5 no keyed cards, the pay link to copy; the money note's ↗ / Cancel the record / Refund… on each
payment. Not built: §6's credit terms (Net 15 / Net 30), M7 in the queue; Outstanding and Take a payment across orders, M3.

**Note (the CFO (4), 2026-11-27, kept in Tier 4 by the Prior Ruling Check; recorded as Operations & Policy (16)): a
refund the business made itself is recorded by the business.** A Marketplace refund made in the business's own Stripe or
Square dashboard (app/business/checkout.php:133) never reached our order: 'refunded' is only displayed
(market/order.php:34), never set, so a refunded ticket order stayed paid and its tickets still checked in at the door
(`KindCheckout::checkIn` checks only for a paid order). The fix: the business's own **Mark refunded** on the order in the
portal records the refund it already made (no money of ours moves) and voids that order's tickets, so check-in refuses
them, with History kept. As a money record it takes **Cancel the record**, not Undo (CLAUDE.md "Edit or Undo": money never
has Undo; a recorded, unprocessed entry has Cancel the record), which restores the paid state and the tickets.
Gateway refund webhooks come later. A gate 5 ticket in the IT lane, after the writeOrder fix, with an independent check.

**Note (Jason, 2026-12-02, ~13:55 UTC, through the CEO): refunds and real charges run through the tiers; replaces §1's
"always ask Jason" and the 2026-11-24 credit-memo note.** Jason: "ADR's should also hand the expectations of this
right?" A real refund, credit memo or charge is handled by the **CFO (4), Tier 4**, by the rules the decisions set, with
the Prior Ruling Check recorded (0180 §3). It reaches Jason (Tier 5) only when no decision covers the case. Unchanged:
money never has Undo (the note of 2026-11-23); R29 and `QuickBooksPay::guardReal()` (no test moves real money); gate 5's
own $4.95 purchase and refund stays his (0181 §1).

**The expectations are already published** (the CEO, 2026-12-02, on Jason's "dont our terms and conditions, FAQ, and
ADR's already outline this?"). The CFO follows them as written, never a restatement: the Terms
(`/terms.php#fix-credit-refund`) and the FAQ ("What if something's wrong with my order?", `faq.md`) set all sales final,
a report within **14 days** of delivery, fix first, then credit (90 days), refund last, custom work final once the proof
is approved, what counts as a fix, the refund to the card or account paid with through QuickBooks with an email when
it's made, plans' started periods not refunded, Marketplace refunds as the business's, and domains not refundable; 0098
(its "Fix it, credit, then refund" note) and §2 above set the order and the cancel window. Where they differ from
anything here, the published Terms win.

**Two points none of them sets** (the ADR manager, 2026-12-02; Suggest a change to 0178, for Jason's yes through the
CEO; not applied):
- **(a) Who sends it:** when the published rule clearly applies (for example, cancelled before the vendor accepts),
  does the platform send the refund by itself, or does a person confirm the CFO's decision? Today 0180 §4.1's code
  guard (`guardReal()`, no agent holds a live payment key) needs a person's press; sending by itself would remove it.
- **(b) The time to send once due:** suggest within 5 business days of the CFO's decision; past it, the ticket escalates.

**Note (Jason, 2026-12-02, ~14:10 UTC, through the CEO): no automatic refunds; billing issues are tickets; replaces the
~13:55 note's "handled by the CFO" for sending money, and its point (a).** Jason: "let's merge our current terms into
the standard industry format and no-automatic refunds, billing issues a tickets that requires investigation. If the
system can identify an specific reason for the issue than an agent must, if an agent cant we have tiers for this.
Refunds ultimately must be authorized by a person, so T5 billing issues will need to be quickly assessed and
prioritized."
- **No automatic refunds.** Every billing issue is a ticket that is investigated. Where the system finds a specific
  reason, the owning agent (the CFO's lane) works it; where it can't, it goes up the tiers (0180 §1).
- **A person authorizes every refund** (Tier 5): `QuickBooksPay::guardReal()` and 0180 §4.1's connector guard stay.
  Tier 5 billing tickets are assessed and prioritized quickly, ahead of other Tier 5 items.
- **The expectations stay the published Terms and FAQ** (the note above), merged into the standard industry layout on
  the ticket "Terms and FAQ refund section in the standard industry format" (gate 5); the draft is
  `handoffs/terms-refunds/draft.md`. Point (b), the time to send once authorized, stays open.

**Note (Jason, 2026-12-02, ~14:20 UTC, through the CEO): the platform judges a report in minutes; a Founder refund in 24
hours.** Jason: "Shouldnt our system be able to take a reported issue from our customer and immediately determine the
validity of it? if so the T5 claim should have 24 hours, the system should have minutes to get it resolved or escalated."
For the ticket "Billing issues as investigated tickets":
1. **On a customer's report, code checks its validity at once:** the order's and payment's state; within 14 days of
   delivery by tracking (the Terms' `#shipping-delays`); proof approved or not; a duplicate charge; the invoice against
   the order total; the vendor's bill; and what the Terms say for that kind of purchase.
2. **It answers the customer and resolves or escalates within minutes** (target 15): a fix or a credit within the rules
   it resolves itself; anything else escalates with what code found.
3. **What code can't judge** (for example, a print defect that needs photos) goes to the Finance agent (19) and the CFO
   (4, Tier 4) with code's findings; their limit is proposed in the build.
4. **A refund or credit memo at Jason (Tier 5) is decided within 24 hours**; past that it re-escalates to him as overdue.
   A person still authorizes every refund (the note above); `guardReal()` stays.

**Note (Jason, 2026-12-02, ~14:30 UTC, through the CEO): an intake that collects the proof; each claim rejected,
accepted or escalated.** Jason: "We need an intake process to collect damage/defect proof to validate customer claims.
Once the system receives and can determine validity it is either rejected, accepted, or escalated."
1. **The intake is the order's "Report a problem" form:** the item; the kind (shipping damage, print or manufacturing
   defect, wrong size, material or quantity, missing item, digital fault); each kind's proof (package and label photos;
   the defect close up; for print work, the item beside the approved proof); the delivery date from tracking. Uploads go
   through the one uploader (R31) and are attached to the order.
2. **On receipt, code validates:** the proof is there for the kind; within 14 days of delivery (Terms `#shipping-delays`);
   it matches the order; the proof was approved or not; what the Terms say (`#fix-credit-refund`, `#what-is-a-fix`).
3. **It answers within minutes** (the note above), one of three:
   - **rejected**, with the Terms' reason and what would change it;
   - **accepted**: a fix or a credit within the rules; a refund still goes to Jason (the notes of ~14:10 and ~14:20);
   - **escalated** to Finance (19) and the CFO (4) with what code found.
4. **Every outcome is told to the customer and kept on the order.**

**Note (Jason, 2026-12-02, ~14:40 UTC, through the CEO): credits last 12 months; a credit carries its tax like a
refund.**
1. **Credits last 12 months** ("12 months fine"), as 0098's ruling of 2026-10-28 and `Orders::CREDIT_MONTHS` already
   set. The published 90 days in the Terms and FAQ is corrected on the ticket "Terms and FAQ refund section in the
   standard industry format" (`handoffs/terms-refunds/draft.md`); each credit shows its end date when it's issued.
2. **Arizona** (his words: "store credits issued instead of cash refunds are treated the same as cash refunds for
   Transaction Privilege Tax (TPT) purposes, while consumer return rights and unclaimed property rules govern how long
   those credits last and how businesses must report them"):
   - a credit given in place of a refund reverses its TPT exactly as a refund does, in the ledger and in QuickBooks;
   - unused and expired credits are tracked as a liability for Arizona's unclaimed-property reporting;
   - before launch, the CFO (4) confirms the dormancy period and what is reported against Arizona's own sources, cited
     on the ticket.
3. The deposit line: settled by the note below.

**Note (Jason, 2026-12-02, ~14:50 UTC, through the CEO): the deposit's moment, and §2's cancel window.** On the Terms'
"[confirm with counsel]" in the deposit line: "this is referring to the vendor work order being scheduled for
production." The Terms read: a deposit isn't refunded if you cancel **once the vendor's work order is scheduled for
production**; before that, cancelling refunds it in full (`handoffs/terms-refunds/draft.md`). §2's cancel window must use
the same moment: it reads it today as the vendor's acceptance (with their job number), which model 1.9 called "once
production schedules it". The Builder checks the code's cancel window and the deposit rule test one and the same event,
and makes them one if they aren't.

**Note (Jason, 2026-12-02, ~14:45 UTC, through the CEO): plan price changes.** "Pricing subject to change without
notice, but we also publish pricing so only the current pricing is ever shown." It replaces the Terms' "[30] days"
notice (`#plans`, "Changes"). Kept, for automatic renewal: a price change applies to an existing plan only from its next
renewal, never mid-period, and the yearly plan's 7-day renewal reminder shows the new price. Before the release, the CFO
(4) confirms it against Arizona's and the FTC's automatic-renewal rules, cited. Draft: `handoffs/terms-refunds/draft.md`.

**Note (2026-12-02, ~15:05 UTC):** the ~14:45 plan-price note is refined by 0108's note of ~15:05: auto-renew is off by
default, and a changed plan or price charges at renewal only after the customer accepts the new terms (0142).

**Note (Jason, 2026-12-03, on the approval matrix's gaps G1–G14 (queue move 78, through the CEO): 'refunds and credits should always be authorized by a real person. Suggestions from agents will be accepted or denied. Approved plans/agent reach: if agents can create plans, the tiers should keep them from making changes to their own roles, so if this is the case, then plans approved can change agents reach. I am fine with everything else outlined.') Refunds and credits: a person authorizes each, Jason (move 79); no Undo (gaps G3, G4, G5).**
1. **Every refund and every credit is authorized by a real person.** Code or an agent may suggest one (the ~14:20 note's
   "a fix or a credit within the rules" is now a suggestion, never issued by itself); a person accepts or denies it, and
   the answer is recorded with who and why.
2. **Who (corrected; Jason, 2026-12-03, correcting G4 (queue move 79): 'A person with Finance access can authorize up to $50 per customer per month… not authorized, may request for authorization.'):** **Jason authorizes every refund and every credit**, recorded (Tier 5, within 24 hours as
   the ~14:20 note sets). A person with Finance access, or an agent, may only request authorization; no Finance role
   authorizes one at any amount, and no dollar limit applies. The ~14:20 note's Finance (19) and CFO (4) limit is
   therefore none: they investigate and request.
3. **Money never has Undo.** §3's "with Undo" on applying a credit is replaced: a mistaken credit or refund record is
   reversed by a cancelling entry (Cancel the record), as the 2026-11-23 note sets.
4. **Read-and-report records are not money handling** (Jason, 2026-12-03, queue move 71): the Bookkeeper's ledger that
   only reads and reports is documentation; the Accounting Manager (10) reviews its calculation changes (Tier 3). Money
   handling (moves, posts, refunds, credits) stays Tier 4 CFO with 0180 §4's human check, and refunds and credits Jason's.
`QuickBooksPay::guardReal()`, the connector guard (0180 §4.1) and R29 stand. The whole table: `handoffs/approval-matrix/matrix-2026-12-03.md` (approved, locked, changed only by a plan).
