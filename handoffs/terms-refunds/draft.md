# Draft: the refund section in the standard industry format

Ticket: "Terms and FAQ refund section in the standard industry format" (gate 5; Jason, 2026-12-02 ~14:10 UTC, decisions/0178's
note). **The content is unchanged**: every sentence's substance comes from the live Terms (`/terms.php#fix-credit-refund`,
read from `handoffs/batch-jobs/inputs-numbered/page-terms.php.txt`, 2026-12-02) and `faq.md`; only the order and headings
change. Every existing anchor stays (`#fix-credit-refund`, `#what-is-a-fix`, `#shipping-delays`, `#client-orders`, and the
FAQ's `faq.php#what-if-something-s-wrong-with-my-order`). For the UI/UX manager's look, then the session manager; the
Builder ships it with the FAQ edit (R16).

**Open before it ships (not changed here):**
- **Credits last 12 months** (Jason, 2026-12-02 ~14:40 UTC: "12 months fine"; 0098's 2026-10-28 ruling,
  `Orders::CREDIT_MONTHS`): the published 90 days is corrected below, in the Terms and the FAQ (`faq.md`'s "What if
  something's wrong with my order?", for the Builder), and each credit shows its end date when it's issued.
- **The deposit's moment** (Jason, 2026-12-02 ~14:50 UTC: "this is referring to the vendor work order being scheduled
  for production"): "[confirm with counsel]" is replaced below by that moment.

---

## Terms: `<h2 id="fix-credit-refund">Refunds, credits and fixes</h2>`

### 1. Scope
This section covers everything you buy from Traversence: GO Codes, plans, storage, top-ups, design and video work, and
printed or made-to-order products. Purchases from a business on the Marketplace or its storefront are covered by that
business (§8).

### 2. All sales are final
All sales are final. When there's a genuine problem we didn't expect, in production or with files you approved, we fix
it first; if we can't, we credit you for our failure; a refund is the last resort (§5).

### 3. Eligibility and time limits
- Tell us within **14 days** of receiving your order.
- `id="shipping-delays"` If a carrier delays your package, the 14 days start when the carrier's tracking marks it
  delivered to your address.
- `id="what-is-a-fix"` **What counts as a fix.**
  - *Digital work* (designs, video, GO Codes, plans): something that doesn't work or differs from the proof you approved:
    a GO Code or QR code that won't scan, or goes to the wrong place, because of an error on our side; a file that won't
    open, has rendering glitches, or comes in a different resolution or format from the one agreed; a final file
    missing something that was on the approved proof. **Not a fix:** a change of mind after approval; a mistake that was
    on the proof when you initialled it; something outside what was ordered. We're glad to quote these as new work.
  - *Printed and made-to-order products*: damage in shipping; printing or manufacturing errors (a severe color shift
    beyond industry standards, bleeding text, cuts out of line with the approved proof); the wrong size, material or
    quantity. **Not a fix:** slight color differences between a screen (RGB) and ink (CMYK); damage after delivery.

### 4. How to ask
Email **support@traversence.com** with your order number and, for physical items, photos.

### 5. Remedies, in order
1. **We fix it first:** we correct, redo or replace what we got wrong.
2. **If it can't be fixed, a credit:** a full or partial credit on your account, toward anything we sell. Credits last
   **12 months** from the day they're given (the end date is shown on each credit) and aren't cash.
3. **A refund only if neither works,** for the part that can't be fixed or credited.

### 6. Refund method and timing
A refund goes back to the card or account you paid with, through QuickBooks, and we email you when it's made; your bank
may take a few days to show it.

### 7. Exceptions
- **Custom and made-to-order work is final once you approve the proof** (signs, banners, prints, apparel, merchandise,
  layouts; for a GO Code, as you make it): it isn't taken back or refunded for a change of mind or a mistake that was in
  what you approved. We always fix our own error.
- `id="client-orders"` **Orders we prepare for you:** approving the order and each proof by name is your approval as
  above. A deposit pays for work we start on your approval, so it isn't refunded if you cancel once the vendor's work order
  is scheduled for production; before that, cancelling refunds it in full.
- **Subscriptions** (plans, storage, monthly packs) can be cancelled any time and end at the close of the period you've
  paid for; periods already started aren't refunded.
- **Domain names** aren't refundable once registered.
- **Things outside anyone's control:** what happens after delivery (weather, wear, mounting, a code printed too small),
  and delays by carriers, suppliers or events beyond our control, aren't grounds for a refund; we keep you informed.

### 8. Marketplace purchases
A purchase from a business on the Marketplace or its storefront is between you and that business: the business makes
refunds from its own Stripe or Square account, or the way you paid it. Your order page links to contact them.

### 9. Chargebacks
Please contact us before disputing a charge with your card: we answer quickly. A disputed payment pauses the order, and
anything it paid for (codes, plans, credits) is suspended until the dispute is settled. If a GO Code's payment is
refunded, the code leaves your account and stops working; while a dispute is open, it's paused.

### 10. Contact
support@traversence.com, with your order number.

---

## FAQ: "What if something's wrong with my order?" (anchor unchanged)

All sales are final, but when something goes wrong that we didn't expect, we make it right.
- **Who and what:** anything you bought from Traversence. Marketplace purchases: ask the business (see "Who do I ask about
  a refund or a problem with an order?").
- **When:** within 14 days of receiving it (from tracking's delivered date if the carrier was late).
- **How:** email support@traversence.com with your order number, and photos for printed items.
- **What you get, in order:** a fix; if it can't be fixed, a full or partial credit good for 12 months;
  a refund only when neither works, to the card or account you paid with, through QuickBooks, with an email when it's made.
- **Not covered:** a change of mind after approving a proof, a mistake that was on the proof, slight screen-to-ink color
  differences, damage after delivery, started subscription periods, registered domain names.
- **Disputes:** contact us first; a disputed payment pauses what it paid for.
The details are in our [Terms](/terms.php#fix-credit-refund).

---

## Terms: `#plans`, the "Changes" item (Jason, 2026-12-02 ~14:45 UTC; replaces the "[30] days" notice)

Live today (`terms.php` line 96): "If we change a plan's price, we tell you at least [30] days before it applies to you,
and it starts at your next renewal after that."

Draft (with Jason's ~15:05 ruling; the live "Automatic renewal" and "Cancelling" items change with it):
> **Renewal is your choice.** Plans don't renew on their own unless you turn on **Auto-renew** on the Plans page; you can
> turn it off any time. We remind you 30, 7 and 1 day before your plan ends, each with a one-click **Renew** on your
> card on file. If you don't renew and auto-renew is off, nothing is charged and the plan ends at the end of the period
> you've paid for.
>
> **Changes.** Moving to a bigger plan starts at once and the difference for the rest of the period is charged then;
> moving to a smaller one starts at your next renewal. Pricing is subject to change without notice, but we publish our
> pricing, so only the current pricing is ever shown. If a plan or its price changes, it never renews on its own: we show
> you the new terms before your renewal, and it renews only once you accept them. Nothing changes in the middle of a
> period you've paid for.
>
> **If a plan ends unpaid.** We tell you by email, a notification and a notice on your account that payment is needed
> within 72 hours to keep your plan's services, with a one-click **Renew**. After 72 hours unpaid, the paid services stop
> (your listing, files, content and the codes you've bought stay; see what stops on the Plans page), and renewing turns
> them back on. Nothing is deleted.
>
> **Declined payments.** If auto-renew is on and your card is declined at renewal, we try it again after 3 and 7 days.
> Meanwhile your plan is past due, its services stay on, and you can update your card and pay in one click. If it's
> still unpaid after day 7, the paid services stop as above, and your listing stays up.

Before the release: the CFO (4) confirms this against Arizona's and the FTC's automatic-renewal rules, cited on the ticket.
The build is the ticket "Plans: auto-renew off by default, one-click Renew, new terms accepted" (0108's note of ~15:05).
