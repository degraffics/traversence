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
   - Each way shows its own disclosure, in plain words, next to its box (our own wording from the carriers' templates; an
     attorney's review is advised, not required: Jason, 2027-01-02, 0141's note).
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

## 8. Laws the wording and the build must meet (an attorney's review advised, not required: Jason, 2027-01-02)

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

## 9. Checked in the live mirror (2027-01-02, `degraffics/traverse-3way-sync` `main`)

- **Email is built:** `sync-app/lib/SesMail.php`
  - two accounts, `personal` (send.traversence.com) and `bulk` (via.traversence.com);
  - one-click unsubscribe (RFC 8058: `unsubscribeUrl`, `unsubscribe`, `suppressed`);
  - the pause at a business's bounce and complaint rates (`checkPause`, `paused`, `liftPause`);
  - a monthly dollar cap (`SES_MONTHLY_CAP_USD`).
  - A business's per-plan email allowance (Core 500) wasn't found there; R3 checks and builds it if it's missing.
- **The acceptance log is built:** `sync-app/lib/Acceptance.php` (`record`, `forEntity`), with legal texts as versioned
  templates in `LegalTexts.php` (0142).
- **Linkers and their marketing settings:** `sync-app/lib/Marketing.php` (`subscribe`, `unsubscribe`, `mayAsk`,
  `linkers`, `counts`). It's keyed by account, so subscribers without an account need their own table.
- **GO Codes and short links:** `QrIssue.php` (5 free, `freeLeft`, guests), `ShortCodes.php`, `Qr.php`.
- **Customers:** `Customers.php` has an `owner` scope (0 = Traversence), ready for a listing's own.
- **Texts:** Twilio is in `OutsideServices.php`, but only for the claim page's Verify number: one Low Volume Mixed
  10DLC campaign, approved under about $5 a month (0163, note of 2026-12-03). **Marketing texts for businesses are a
  new use.** Each sending business needs its own registered brand and a marketing campaign, so the registry entry and
  the costs are updated in R4.
- **Privacy page** (`sync-storage/privacy.php`):
  - it says "We never sell your information" (line 33);
  - it lists what's shared with "A business, when you message it or send it a question: what you write, and the
    contact details you choose to give" (line 119).
  - It needs a line for a business's news signup and for exports. That's in R1 and R2.
- The Core email allowance: 0137 records 500 a month (Jason, 2026-11-01); 0136 proposed 2,500. 0137 is the later
  ruling.

## 10. Releases (each one session, one zip, under 200k context; R6)

Every release: its own support ticket; the design gate before anything people see (`DesignGate`: mockups at 1280 and
390, R7); FAQ entries for what changed (R16); migrations safe twice (R11, R34); PHP 8.0 (R37). A high-risk area
(personal data, consent) gets its Tier 4 review recorded (R5, R7).

### R1. Subscribers, topics and the signup page (every plan, Free included)

- **Data:**
  - `biz_subscribers`: listing, name, email, phone, postal address, each way's status (waiting, confirmed, stopped)
    with its time and time zone;
  - `biz_sub_topics`: the listing's topics, retired never reused;
  - `biz_sub_consent`: every consent event: way, topic, disclosure version, time, time zone, form key; never edited.
  - Migration, safe twice.
- **Topics editor** in the portal (Market 360° → Marketing → Subscribers → Topics), with starter sets by kind of
  business (theater: Movie Schedule, Special Events, Donation Info & Mission Programs, Special Offers).
- **The signup page:** a public page for each listing, with no session needed (like the Gallery's guest link, 0126).
  - The same form key and limits as the business's question form, for bots.
  - Four unticked ways, each with its disclosure; topics, unticked.
  - The wording is a versioned `LegalTexts` template; a later attorney's change is a new version (Jason, 2027-01-02, ruling A).
  - "Make a GO Code for this page" uses `QrIssue` (the listing's free codes) and the short link `ShortCodes`.
- **Email confirmation** (double opt-in) through `SesMail` `personal`, as free system mail (§7).
- **The settings link**, no account: change ways and topics, pause or stop; a stopped way is stopped at once.
- **The list in the portal:** ways, topics, status; counts by topic and way; the call list (Phone only, with
  "Stop calling"); mailing labels on screen (Mail only). There's no text sending yet: phone numbers wait as "waiting"
  for their YES.
- **Privacy page:** a line for a business's news signup (what's given and to whom). The Terms are unchanged.
- **Done when:**
  - a scan of a test listing's GO Code opens the signup page;
  - the email is confirmed by its link;
  - the person appears in the portal list and call list or mailing labels as ticked;
  - the settings link stops a way;
  - every consent event is recorded;
  - checked at 390 with no sideways scroll.

### R2. Export, the export agreement and the opt-out list (Basic and up)

- **The export agreement** as a `LegalTexts` template, accepted once per listing and recorded with
  `Acceptance::record` (kind `subscriber-export`). It's shown before the first export.
- **CSV export** of subscribers, each row with its consent record (ways, topics, signup and confirmation times,
  disclosure version). A printable mailing-label sheet for Mail only.
- **The opt-out list** (download), and a notice to the business's staff the moment a new opt-out arrives (an event,
  not a timer: R38).
- **The export log:** who, when, how many rows; shown on the page.
- **Deleting** a subscriber keeps only a suppression record (address and date).
- **Privacy page:** a line saying a business may export the contacts you gave it and must honor your opt-outs.
- **Plan gate:** Free sees it greyed, with "Basic and up" and what that gives (R14, R23).
- **Tier 4 review** (personal data leaving Traversence) recorded on the ticket before it ships.
- **Done when:**
  - Free is refused with the reason;
  - Basic accepts the agreement once (recorded) and exports with consent records;
  - a new opt-out reaches the opt-out list and notifies staff;
  - the log shows each export.

### R3. Email to subscribers by topic (Core and up)

- **A composer** in Marketing: topic (one), subject, body (spell check, R25), an audience count, a preview and a test
  to the sender; Send.
- **Sending** through `SesMail` `bulk`, with 0137's footer: "<Business>, via Traversence", why they got it, the
  postal address (a PO box required for hidden addresses, `ListingSafety`), one-click unsubscribe to the settings
  link. Only confirmed email subscribers who ticked that topic.
- **The business's monthly allowance** (Core 500, Strategic 10,000, Cornerstone 50,000; email top-ups in
  `Billing::ADDONS` as 0137 lists them), if `SesMail`'s meter doesn't already count per business.
- **Counts** afterwards: sent, opened where known, unsubscribed.
- **Done when:**
  - a Core test listing sends to its confirmed test subscribers only;
  - the footer and unsubscribe work;
  - the allowance counts down and stops at zero with the top-up offer;
  - a Basic listing sees it greyed with the reason.

### R4. Texts (Strategic and up; a text top-up on Core)

**Waits on:**
- the updated Twilio entry in `OutsideServices.php`, with each business's 10DLC brand and campaign costs covered by the
  plan or charged first (R36).
- **Not on an attorney** (Jason, 2027-01-02, ruling A: advised, not required; 0141's note). The wording is built from
  the carriers' published opt-in templates; a later attorney's change is a new version.

- **Per-business 10DLC registration** from the portal (the business's legal name and tax ID from Business
  Identification, 0141 §3; sample messages).
- **The YES confirmation:** sent when the business turns texts on, to every "waiting" number; nothing texted before YES.
- **STOP and HELP** handled by our system for every business; quiet hours in the person's time zone (8 a.m. to 9 p.m.,
  or a stricter state's rule); each text opens with the business's name.
- **The composer** gains Text (by topic), counted against the text allowance.
- **May split** into R4a (registration and consent) and R4b (sending), if it won't fit one session.
- **Done when:**
  - a test number gets the YES text, replies YES, gets a topic text, replies STOP and gets nothing more;
  - no text goes outside quiet hours;
  - a Core listing without a top-up is refused with the reason.

**Tickets** (support queue; parent `ses-41a0fe6eaa5d`): R1 `ses-4941993ad5c2`, R2 `ses-211d7511b649`, R3
`ses-4867a77692b2`, R4 `ses-944d2edee547`. In order: R2 and R3 need R1; R4 needs R1 and the Twilio cost entry.

### Later, not in these releases

- Subscribers shown in the business's Customers (0111 with the listing as `owner`) alongside linkers and buyers.
- Automations (a welcome message, an event reminder), Strategic and up, per the plan table.
