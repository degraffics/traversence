# Listing CRM: subscribers from a GO Code signup (2027-01-02)

**Status:** Settled with Jason on 2027-01-02. Nothing is built or changed on the site yet. The change to
decisions/0141 §2.6 (§6 below) was **approved by Jason** ("yes this works") and is now in 0141.

**Why (R5):** revenue goal. It makes paid plans worth buying: sending email starts at Core and texts at Strategic, and
a Free listing that builds a list through this has a reason to upgrade. It spends nothing beyond a paying plan's
allowance (R36).

**The case (Jason):** "Hometown theater wants to use a GO Code so anyone can sign up for the periodic marketing news
and event information. The list of signed up people could be texted or emailed."

## 1. What's already set (cited)

- **Prospect and customer (0141 §2.6):**
  - A *prospect* is someone who linked the business. The business gets a live view of their settings, never a copy,
    and **no export**.
  - A *customer* is someone who transacted with the business. The business keeps what the deal needs and can export
    its customers; marketing to a customer needs the opt-in at checkout.
  - Anonymous browsing shows as counts only.
- **Consent levels (0047 §3):**
  - Linking allows in-app direct messages only.
  - Email and text need that detail shared, with an explicit opt-in for each channel (CAN-SPAM, TCPA).
  - "Ask again in 1, 3 or 6 months, or Never"; preferences for each business and a master switch.
  - Nothing is implied by a visit, a message or a purchase.
- **Reach (0141 §2.4, 0007):** a business reaches only people who chose it; no paid reach; no cap on posts.
- **Scans (0094):** a scan starts no session and sets no cookie. Scans are counted by day and device, never by who
  scanned.
- **A business's own list (0136, invitations):** an uploaded list is "the business's (its CRM), never shared with
  another business or used by Traversence for anything else, and can be deleted by the business". Email to it is Core
  and up, counted against the allowance.
- **Bulk email (0137):**
  - the legal footer: "<Business>, via Traversence", why the person got it, a postal address (a PO box for hidden
    addresses), one-click unsubscribe;
  - the SES bulk account kept separate from order and ticket mail;
  - a business is paused at 3% bounces or 0.08% complaints;
  - allowance: Core 500 emails a month, Strategic 10,000, Cornerstone 50,000 pooled;
  - top-ups: +1,000 for $2.95, and from +10k for $19.95 up.
- **Texts (0141 §8):** "explicit written consent; attorney-reviewed wording". Only Strategic (500 texts a month) and
  Cornerstone (2,500) have text allowances (`commercial.md` §1.1).
- **Customers CRM (0111):** built for Traversence's own sales (tags, segments, notes); "the business's own customers"
  is its open next step. It's scoped per listing through `owner_id`.
- **Plan table (`business-portal-architecture.md`):**
  - Customers: Basic and up.
  - Tags and segments: Core and up.
  - Campaigns (email, text and push volume): Strategic and up.

**What was open:**
- No way for a person to say "send me news" to a business without linking or buying.
- No rules for business texts.
- How marketing reach maps to plans (0047 §3, "Open").

## 2. The new contact kind: a subscriber

A **subscriber** gave one business their contact details on purpose, to hear from it by the ways and on the topics they
ticked. A subscriber is neither a prospect (linked) nor a customer (bought). One person can be all three to the same
business, and each consent stands on its own.

## 3. Signing up (no account: Jason, 2027-01-02)

1. **The way in:** the theater's GO Code, QR or short link (0094) opens its signup page. The scan records no one.
2. **The form**, in the business's name:
   - **Name.** Then one **unticked** box for each way to be contacted, with its field:
     - Email (email address);
     - Text (mobile number);
     - Phone call (phone number);
     - Mail (postal address).
   - **Topics:** the business's own list, each unticked. We suggest a starter set by kind of business; a theater gets
     Movie Schedule, Special Events, Donation Info & Mission Programs, Special Offers. The business can rename, add or
     retire topics; a retired topic is never reused for something else.
   - Each way shows its own disclosure, in plain words, next to its box (wording reviewed by an attorney before
     launch, as 0141 §8 requires).
3. **Confirming, before anything is sent:**
   - **Email:** a confirmation link by email (double opt-in). No campaign mail until it's clicked.
   - **Text:** one confirmation text: "Reply YES to get texts from Hometown Theater. Msg & data rates may apply.
     Reply STOP to end, HELP for help." No texts until YES.
   - **Phone call and Mail:** the disclosure, its version, the time and the device's time zone are recorded (R27)
     with the signup. If an email was given too, the email confirmation covers these as well.
4. **After signing up:** "Also Link Hometown Theater on Traversence?" for anyone who wants in-app messages. It's
   optional, and it's a separate consent (0047).
5. **Managing it without an account:** every message carries a private link to "your settings with Hometown
   Theater": change ways or topics, pause, or stop everything. A stopped way is stopped at once.
6. **Bots:** the same form key and limits as the business's question form used without an account (`faq.md`,
   cookies), plus the confirmation steps above.

## 4. Who sends what

| Way | Who sends it | Rules enforced |
|---|---|---|
| **Email** | The listing writes and sends it; Traversence delivers it through SES bulk (0137) | 0137 footer, one-click unsubscribe, bounce and complaint pause, allowance |
| **Text** | The listing writes and sends it; Traversence delivers it from a Traversence number | Opens with the business's name; STOP and HELP handled by our system; quiet hours in the person's time zone (no texts before 8 a.m. or after 9 p.m.); the business's 10DLC brand and campaign registration |
| **Phone call** | The theater's own staff | Live calls only: no autodialer and no prerecorded messages, because those need stricter TCPA consent and this signup doesn't claim it; "Stop calling" is one tap for the staff |
| **Mail** | The theater prints and mails it | The mailing list holds only people who ticked Mail |

Each message is tagged with **one topic**, and only subscribers who ticked both that topic and that way get it.

## 5. What the business sees and takes out

- **In the portal**, under Market 360° → Marketing (next to Linked people):
  - the subscriber list, with ways, topics, signup date and the status of each way (confirmed, waiting, stopped);
  - counts by topic and way;
  - a **call list** (only people who ticked Phone);
  - **mailing labels** (only people who ticked Mail).
- **Export (Jason, 2027-01-02):** the business may export its subscribers, emails and phones included.
  - **Before the first export**, it accepts an export agreement, recorded in the acceptance log (0142): it honors every
    opt-out, uses each contact only for the ways and topics ticked, and never shares or sells the list.
  - **Each row** carries its consent record: ways, topics, signup and confirmation times, and the disclosure version.
  - **Opt-outs keep arriving** on our side, through the settings link. The business gets an **opt-out list** to
    download, and a notice when new opt-outs come in, so its own tools stay clean.
  - Every export is logged: who, when, how many rows.
  - Deleting a subscriber removes it from the list. An opt-out is kept only as a suppression record (the address
    and the date), so the person is never re-added by mistake.
- **Linkers stay as 0141 has them:** a live view, no export. A subscriber's export never includes anything learned
  from linking.

## 6. The change to decisions/0141 §2.6 (approved by Jason, 2027-01-02; applied)

A third kind after *prospect* and *customer*:

> - A **subscriber** signed up on the business's own signup page (a GO Code, QR or link) to hear from it by the
>   ways they ticked (email, text, phone call, mail) on the topics they ticked. Nothing is sent by email or text
>   until they confirm. The business sees them and, after accepting the export agreement (0142's log), can export
>   them with their consent records; opt-outs reach it as an opt-out list. Linking stays separate: prospects are
>   still never exported.

And in §8: the signup page and topics come before email campaigns in Phase E. Texts follow once the attorney-reviewed
wording and 10DLC registration are in place.

## 7. Plans (Jason, 2027-01-02: "gating looks right")

| Feature | Plan | Why |
|---|---|---|
| Signup page and GO Code, collecting subscribers, topics | **Every plan, Free included** | Costs us nothing; Free already has 5 free GO Codes (`commercial.md` §1.3) |
| See the list, call list, mailing labels | **Every plan** | No cost to us; the business calls and mails itself |
| Export with consent records, opt-out list | **Basic and up** | Matches "Customers: profiles" at Basic |
| Email sent through Traversence | **Core and up**: 500 a month, top-ups | 0136, 0137 |
| Texts sent through Traversence | **Strategic and up**: 500 a month; a text top-up on Core | Per-text cost and 10DLC registration fees, covered by the plan or charged before the first text (R36) |

**Confirmation emails: already set, free and not capped (Jason, 2027-01-02: "if it costs us nothing to send emails
then we should be generous, but I also think there has been previous decision").** The ADR check found two rulings:
- R36's full text (`handoffs/builder-playbook.md` §R36, Jason, 2026-11-09): "System emails the site sends itself
  (links, notices, work orders) cost nothing and aren't limited by this."
- 0137 (Allowance): the allowance counts invitations, campaigns and newsletters; "order confirmations and tickets
  don't count, and neither does anything Traversence sends."

A signup's confirmation link is a link the site sends on the person's own request, so it is system mail. It's free on
every plan, not counted against the business's allowance and not capped. It goes through the per-person SES account,
not the bulk one (0137), so a bad signup list can't pause a business's campaigns or anyone's receipts. What protects
it is the bot limits in §3.6, not a cap.

**Confirmation texts cost money**, so they follow R36: they count against the business's text allowance. On a plan
without texts, the Text box still collects numbers and their consent. The YES text goes out when the business turns
texts on, and nothing is texted to a number before its YES.

## 8. Laws to check with the attorney before launch

- **CAN-SPAM:** sender named, postal address, working unsubscribe honored within 10 business days (ours is at once).
- **TCPA:**
  - prior express written consent for marketing texts;
  - live calls only under this consent;
  - quiet hours;
  - STOP honored by any reasonable means.
- **Stricter state telemarketing laws:** for example, Florida's and Oklahoma's. Limit quiet hours and frequency to the
  strictest rule where the person's number or address places them.
- **State privacy laws:** for example, California's CCPA/CPRA and its peers. Say on the signup page what is collected
  and why, with links to the Privacy page. A person can ask for their data or its deletion from their settings link.
- **Carrier rules:** 10DLC registration; sample messages; opt-in wording shown at signup.
- **Nonprofits:** a theater's donation and mission topics still follow the same consent. No exemption is assumed.

## 9. Still to check (R20)

- The live Terms and Privacy pages (`degraffics/traverse-3way-sync`: `sync-storage/terms.php`, `privacy.php`) and
  `app/lib/OutsideServices.php` weren't read in this session:
  - confirm the Privacy page's wording on what businesses receive, and add the subscriber case;
  - confirm an SMS provider is in the outside-services registry, or add one there (a new outside service).
- The Core email allowance: 0137 records 500 a month (Jason, 2026-11-01); 0136 proposed 2,500. 0137 is the later
  ruling.

## 10. Build order (for the Project Manager to split into releases)

1. Subscribers and topics: the data, the signup page from a GO Code, email confirmation, the settings link, the list
   with the call list and mailing labels.
2. Export, with the export agreement in 0142's acceptance log, consent records, the opt-out list and its notices.
3. Email to subscribers by topic (the 0137 campaign path).
4. Texts: SMS provider, 10DLC registration, YES confirmation, STOP and HELP, quiet hours. Waits on the
   attorney-reviewed wording.
5. FAQ entries for each (R16): "How do I sign up for a business's news?", "How do I stop texts from a business?",
   "Can I export my subscribers?".
