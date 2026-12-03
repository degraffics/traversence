# #131 Legal texts: for Jason's review

Ticket #131 (launch plan F.7). Prepared by the CEO session, 2026-12-03, from decisions/0142, 0178, 0164 and the launch plan.
**Decision (nothing changes on the site yet).** Take your time; reply A, B or C (or your own mix) to the CEO when ready.

## 1. The question

The site can't take a real sale until buyers and sellers accept published legal texts (0142's acceptance log). Today the
texts are drafts written for an attorney (`legal-seed.php:5`; launch plan §2, "Taking real money"). Do they publish before
an attorney reviews them, and which ones?

Dates that bear on it: F.6–F.7 (tax and legal) sit in **Dec 15–21**; **code freeze Dec 22**; go/no-go **Dec 31**.

## 2. Two kinds of sale, two sets of texts

| | **Our Shop** | **Marketplace** |
|---|---|---|
| Who sells | Traversence: plans, GO Codes, apps, print, domains (0169) | Local businesses, their own goods and services |
| Who the buyer pays | Us (QuickBooks) | The business, through its own Stripe or Square; no cut to us (0135) |
| Who's liable for the sale | Traversence | The seller |
| Texts | **Platform Terms** + **Privacy Policy** | **Seller Agreement** (business ↔ Traversence) + the business's **store policies** (business ↔ buyer) + **checkout disclosures** |

## 3. Each text: who owns it, who accepts it (0142's table)

| Text | Owned by | Accepted by, when |
|---|---|---|
| Platform Terms (`/terms.php`) | Traversence | Everyone, at sign-up; again when a changed version matters |
| Privacy Policy (`/privacy.php`) | Traversence | Shown with the Terms |
| Seller Agreement | Traversence (filled with the business's identity) | The business, before its shop goes live; again on a new version |
| Store policies | The business, from our master template | The buyer, at checkout |
| Checkout disclosures | Traversence's master, per item kind | The buyer, at checkout |

**Locked clauses** in every store's policies (shown, not editable by the business): the seller is the business;
Traversence isn't a party to the sale; disputes go to the business first.

## 4. Why the Seller Agreement carries the risk

Your framework (Jason, 2026-11-03): Traversence keeps the duties the law and the processors put on a platform
(moderation, takedowns, INFORM Act data, the processors' restricted lists) and **passes product, service and licensing
responsibility to the seller by contract**. The Seller Agreement is that contract. Its shield clauses, drafted *for the
attorney*:

- **What you promise:** rights, licences and permits; safe, lawful, not recalled, as described; qualified for services.
- **Responsibility for your products and claims:** the seller defends, indemnifies and holds Traversence harmless,
  except for Traversence's own wrongdoing.
- **Our right to act:** on a report, notice, recall or processor's word: hide, pause, turn off card checkout, report to
  the processor. We never hold or freeze a business's money.
- **Records and verification:** the records as evidence; INFORM Act data from high-volume sellers within 10 days and
  yearly; contact shown past $20,000; the shop paused until given.

Limits already recorded in 0142 (why a lawyer matters here): no contract shifts everything (consumer law); Section 230
doesn't cover IP; the DMCA covers copyright only; payouts can't be frozen. Open questions only an attorney settles: whether
payments into a seller's own processor count as sales "through" the Marketplace for INFORM; the Arizona rules for the
regional texts (0164 R8).

## 5. Your own steps that sit with this (0142)

- [ ] The legal entity's formal name (until set, the Terms say "Traversence.com").
- [ ] Register a DMCA agent with the US Copyright Office.
- [ ] Choose the attorney and the review's scope (all texts, or the Seller Agreement first).
- [ ] `LEGAL_PHONE` in System Configuration → Settings (the number buyers use to report an item).

## 6. What's already decided elsewhere (not open here)

- Refunds and credits: 0178 (standard-format refund section drafted: `handoffs/terms-refunds/draft.md`); you authorise
  every refund and credit (approval matrix, 2026-12-03).
- Plans: auto-renew off by default; a changed plan or price never carries over without the customer accepting new terms
  (0169's note, 2026-12-02).
- Your pricing rework (#124, on hold) may change the plan wording in the Terms.

## 7. The options

**A. Publish all texts on Dec 21; attorney's review advised, not required.** (As 0164's note does for regions.)
- For: launch isn't held to an outside calendar; $0 now.
- Against: the Seller Agreement's shield clauses go live unreviewed; if they don't hold, product liability can fall
  back on Traversence.

**B. Publish nothing until an attorney signs off on all texts.**
- For: lowest legal risk.
- Against: launch (sign-up's Terms, every checkout) depends on the attorney's date; the attorney's fee before revenue
  (R36).

**C (the CEO's suggestion). Split by risk.** Publish the Platform Terms and Privacy Policy on Dec 21 (sign-ups and our
Shop). Marketplace sellers go live only once an attorney has reviewed the Seller Agreement and the store-policy master.
- For: our Shop launches on time; the high-risk contract gets its review; the attorney's scope (and fee) is smaller.
- Against: Marketplace selling may start after Jan 1. (It already waits on your payment keys, F.4.)

**If delayed past Dec 21:** checkout can't go live without published, accepted Terms (0142).

## 8. Your notes

> (write here, or reply to the CEO)
