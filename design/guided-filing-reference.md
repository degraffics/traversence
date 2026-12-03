# Reference: a guided filing, start to payment (Jason, 2026-12-03)

Jason, 2026-12-03, after forming TRVGO LLC on the Arizona Corporation Commission's business portal: "I have provided
you reference to two different processes I interfaced with today. Make your notes about each of them for use against
our future builds." This is the second; the first is `identity-verification-reference.md`. A reference, not a decision:
building from it is a Work-queue ticket, ADR-checked first (R3, R20). Screenshots aren't kept (they show his personal
details); every step is stated instead.

Where it maps to us: business claims and onboarding (0070), E-commerce setup and the Seller Agreement (0141, 0142),
the Shop's checkout (0169), the admin's guided flows (R23: "a process is a guided flow"), Pulse tasks (R22).

## 1. Every step, in order

**Account set-up (before the filing)**
1. **Register: account preferences.** How the sign-in code arrives (email or text); how important notices arrive
   (Only Email, Only Text, Email and Text), each option explained in a line under it.
2. **Identity verification** (its own reference). A security meter on the account page shows the level reached.

**The filing wizard.** A step list down the right (Business Name → Business Information → Business Address → Principal
Information → Statutory Agent Information → Upload Document → Organizer Information → Review), done steps marked, the
current one highlighted; a progress bar with a percentage over it (40% at the address step, 100% at Review); and a
summary box that stays in view: Business Type, Filing Type, Filing Fee ($50.00).

3. **Business Name:** the name, checked for availability.
4. **Business Information:**
   - **Business email** → a pop-up, "Acknowledgment": "By providing a business email address, the business consents to
     receiving official notices from the ACC to that email address." Cancel / I Agree.
   - Effective date and time (defaults to now), period of duration (Perpetual).
   - **Character of Business:** a type-ahead on NAICS codes. Typing a 6-digit code lists its 9-digit entries with plain
     names ("519290004-Portals, web search"); each choice is added to a table under the box with a delete icon; several
     allowed; an unmatched phrase offers "888888-Other".
5. **Business Address (principal, physical):** Attention; a **tip**, "Enter your Zip Code first to unlock faster and
   more accurate address suggestions"; Street 1 (type-ahead search), Street 2 ("Suite#, Floor, Unit#, Railroad
   crossing"), City, State (Arizona preset), Zip, Zip Ext., County, Country (United States preset). A checkbox: "Do you
   wish to enter a different mailing address than your Principal Address?" opens the mailing block.
6. **Principal Information:** Management Structure (Member Managed / Manager Managed) with an ⓘ; **+ Add Principal**
   opens a form; each principal shows in a table (Title, Principal Type, Name, Attention, Date Taking Office, Email,
   Address) with edit and delete.
7. **Statutory Agent Information:** "I (the submitter) will be the agent" or "Another person or business". Then
   **Select from Existing List** (search the register by name; results show name, email, physical and mailing address,
   status, and **Select**) or **Create New** (type, first/middle/last, suffix, email, physical address, mailing address).
   The saved agent shows as a summary card with **Edit** and **Change SA**. Continuing opens a consent pop-up with a
   checkbox: "I, [name] consent to being the Statutory Agent for TRVGO LLC." Cancel / Continue.
8. **Upload Document:** a table of expected documents (here "Agent Consent", with ⓘ), upload and delete per row,
   **+ Add Additional Document**; then **Custom Documents**: "I would prefer the office to generate the necessary filing
   documents" or "I would like to provide my own documents".
9. **Organizer Information:** **+ Add Organizer**, the same table pattern.
10. **Review:** every section read back in full (name, email, dates, each code, addresses, principals, agent,
    documents, organizer). Then **Signature & Affirmation:** Title, Type, Name (and By, when the type is Business),
    **Add**; the signature joins a table; a required affirmation checkbox ("under penalty of perjury… accurate… I have
    authority"); **Authorized Filers:** Opt In (only authorised filers can file for this business) or Opt Out, each with
    ⓘ.
11. **Processing speed** (a pop-up): "Filing is eligible for auto approval once the agent appointment is accepted and
    requires the automatic expedite fee of $35… To pay the base fee or choose another speed, upload an attachment."
    Expedite – $35.00 preselected. Cancel / Continue.
12. **Shopping cart:** one row per filing (type, business, created date and time, amount $85.00, edit and delete), the
    total, the payment method, and a **Payment Policy** (fees nonrefundable, citing the statutes; a fee can't move to
    another document; card payments carry a processing fee, ACH doesn't). A required checkbox to agree; **Proceed to
    Pay** stays grey until it's ticked, and a red line says why ("Please agree to the terms and conditions").
13. **Redirect warning** (a pop-up): "You are being redirected to the payment page. Do not close this tab or navigate
    back until your payment is complete." Cancel / Ok.
14. **The state's checkout page:** a notice that the billing address must match the card company's or bank's records;
    name, billing address, city, state, zip, email, phone; **Credit Card** or **Electronic Check**; a note that foreign
    cards aren't accepted, with the alternative.

## 2. What worked (copy these)

| Pattern | Our use |
|---|---|
| Step list + progress % + a summary box (type, fee) always in view | Claims, E-commerce setup, any multi-step admin flow (R23) |
| Each choice explained in a line under it | R25 ("choices that need explaining carry their meaning") |
| A consent stated at the moment the data is given (email → official notices; agent → consent) | 0142's acceptance log: one record per consent, at the point of entry |
| Code type-ahead with plain names, multi-select into a table with delete | Categories, taxonomy, any coded list |
| "Zip first" for address suggestions; state and country preset | Every address form (R28 places from sources) |
| A separate mailing address behind one checkbox | Business identity (0141 §3) |
| Add-to-table for repeated people (principals, organizers) with edit/delete | Team members, owners, contacts |
| Search the existing register before creating new | Claims: find the listing before creating one (0070); people and businesses de-duplicated |
| A full read-back before signing | Every submit that's hard to undo |
| An "authorised filers only" switch | Who may change a business's legal details (0037 team roles) |
| The fee and the faster option shown before the cart, preselected | Plans and add-ons in the Shop (0169), honestly priced |
| A disabled button that says why it's disabled | R23, R26 |
| A warning before handing off to an outside payment page | QuickBooks' hosted payment page (0098) |

## 3. What tripped us up (do better)

| What happened | Do instead |
|---|---|
| The browser's autofill put "Jason DeGraff" in the signature; the check then said only "Type, Name and Title must match" | Prefill from the record already on file, and say *which* field differs and what it must equal |
| "Business" was offered as a signer type, then refused: "A business cannot sign on behalf of itself" | Don't offer a choice the flow will refuse (R26: never offer what can't be used) |
| The address check dropped the unit (#11) while adding the zip extension | Never drop what the person typed; show the corrected address beside theirs to accept |
| The register search offered an old record (old address, older spelling) as if current | Show the record's age and differences; suggest updating it rather than reusing it |
| The signature's "By" came from the login profile's older name, not the filing | One source of truth for a person's legal name, updated everywhere when it changes |
| The verification failed on "DeGraff" vs "DE GRAFF" | Compare names normalised (spaces, capitals, punctuation) |
| An expected upload ("Agent Consent") showed as missing although consent was just given on screen | Mark a requirement met when it's met another way, and say so |
| The cheaper speed needed an unrelated upload to unlock it | Offer every speed as a plain choice with its price and time |

## 4. Facts recorded from the run (TRVGO LLC)

Filed 2026-12-03, effective that day, perpetual, member-managed; Jason Layne De Graff as member, organizer and
statutory agent; Character of Business 519290004, 516210033, 518210032, 541613002, 424990; Authorized Filers opt-in;
$50 filing + $35 expedite = $85 (the founder-paid expense register's first line). Follow-ups for Jason: the old
statutory-agent record (Phoenix address, "DeGraff") to update; the EIN; the business bank account.
