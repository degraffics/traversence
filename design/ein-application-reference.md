# Reference: business registration, part 2: the EIN (Jason, 2026-12-03)

Jason, 2026-12-03: "this is another process to document. Business Registration/EIN." Part 1, the state filing, is
`guided-filing-reference.md`; identity verification is `identity-verification-reference.md`. A reference, not a decision:
building from it is a Work-queue ticket, ADR-checked first (R3, R20). No screenshots or numbers are kept (an SSN and an
EIN were on screen); every step is stated instead.

Where it maps to us: business onboarding and identity (0141 §3), the sealed tax ID (0142's INFORM note), claims (0070),
the Shop's checkout (0169), and every form's field rules (R25, R26).

## 1. Every step, in order

A six-step bar across the top: **Legal Structure → Identity → Addresses → Additional Details → Review & Submit → EIN
Assignment**, each finished step ticked and linked back.

1. **Legal structure.** One choice from a list, each with a line of examples: Sole Proprietor, Partnerships,
   Corporations, Limited Liability Company (LLC), Estate, Trusts, Indian Tribal Governments/Enterprises, and "View
   Additional Types, Including Tax-Exempt and Governmental Organizations". A link to "all types of organizations and
   structures".
2. **Confirm the choice** (a blue panel): **What it is…** (how an LLC is formed, that its name is unique in the state,
   how it can be taxed, member counts) and **What it is not…** (not incorporated; no articles of incorporation). "If you
   need to change your type of structure, we recommend that you do so now, otherwise you will have to start over."
3. **How many members?** (a number box). The answer **changes the path**: one member brings a second panel, "Confirm
   your selection of Single Member LLC": classified by default as a **disregarded entity**; income and expenses go on the
   owner's Form 1040 (Schedule C, E or F); to choose otherwise, Form 8832 (corporate status) or Form 2553 (S
   corporation); single-member LLCs can't file a partnership return.
4. **Why the EIN?** One reason, each explained: Started a new business; Hired employee(s); Banking purposes; Changed
   type of organization; Purchased active business.
5. **Identity: the responsible party.** "Must match IRS records or this application cannot be processed." SSN/ITIN
   (masked, with **Show SSN/ITIN**), first, middle, last name, suffix; under each name box its allowed characters ("The
   only special characters allowed are '-' and '&'"). **Your role:** "I am one of the owners, members, or the managing
   member" or "I am a third party applying on behalf of this LLC".
6. **Refusal (first attempt):** a red panel, "We are unable to provide you with an EIN… based on the information
   provided we are unable to provide you with an EIN through this online assistant. You must submit a Form SS-4 by fax
   or mail." No reason given. (The cause was the name: "De Graff" and "L." against the Social Security record's
   "DeGraff"; a fresh application with that spelling passed.)
7. **Addresses.** "Where is the LLC physically located? Must be a U.S. address. Do not enter a P.O. box." Street and
   city ("only '-' and '/'"), state, a **5-digit** ZIP, a phone number ("only digits; do not enter extensions"). "Do you
   have an address different from the above where you want your mail to be sent?" Yes opens the mailing address.
8. **Additional details.** Legal name ("must match articles of organization, if filed"; may not end in Corp, Inc, PA;
   only '-' and '&'); trade name / doing business as ("only if different from legal name"; may not end in LLC, LC, PLLC,
   PA, Corp, Inc); county; state where located; state where the articles are filed; start month and year. Then five
   yes/no questions, each with ?: a highway vehicle of 55,000 lb or more; gambling or wagering; Form 720 excise tax;
   alcohol, tobacco or firearms; W-2 employees in the next 12 months.
9. **Business activity.** "Choose one category that best describes your business", each with examples
   (Accommodations, Construction, Finance, Food Service, Health Care, Insurance, Manufacturing, Real Estate, Rental &
   Leasing, Retail, Social Assistance, Transportation, Warehousing, Wholesale, Other). **Other** opens a second list
   (Consulting, Manufacturing, Organization, Rental, Repair, Sell goods, Service, Other), then a free-text product or
   service.
10. **Review & Submit.** "If any of the information below is incorrect, you will need to start a new application."
    **How to receive the confirmation letter:** digitally in the next step (view, print, save now; not mailed) or by
    mail (up to 4 weeks). A full summary, in capitals as stored (legal name, DBA, county, addresses, the responsible party
    as "NAME SOLE MBR" with the SSN masked to its last 4, activity, the five answers, the reason). **Submit EIN
    Request**: "It can take up to two minutes."
11. **EIN Assignment.** "Congratulations! Your EIN has been successfully assigned. Save and/or print this page and the
    confirmation letter." The EIN (masked on the summary), legal name, **name control** (the first 4 letters the IRS
    matches on), **Download EIN confirmation letter [PDF]**, the full summary again, then **When can you use your
    EIN?** (now: a bank account, business licences, a paper return; after up to 2 weeks: e-filing, e-payments, TIN
    matching), **Next steps for an LLC** (8832 / 2553 and when to hear back), and how to correct details later (in
    writing, by mail).

## 2. What worked (copy these)

| Pattern | Our use |
|---|---|
| A numbered step bar; finished steps ticked and linked back | Every guided flow (R23) |
| "What it is / What it is not" before committing to a choice | Plan and account-type choices; the Shop's plans (0169) |
| An answer that changes the path, explained when it does (one member → disregarded entity) | Business vs member accounts; claim types (0070) |
| Allowed characters stated under each field, before typing | Every form with strict fields (R25) |
| A masked number with **Show** | Our sealed tax IDs and one-time secrets (R30) |
| Choose how to receive the result: now (digital) or by mail | Receipts, certificates, verification results |
| A result page that says what you can do **now** and what must **wait**, with dates | Every confirmation (R23: "done… then the next step") |
| The matching key shown (name control) | Show what we'll match on (names normalised; see the verification reference) |
| A long-wait warning ("up to two minutes") | Busy states (TvAsk.busy, R24) |

## 3. What tripped us up (do better)

| What happened | Do instead |
|---|---|
| "Unable to provide you with an EIN" with no reason, and only fax or mail offered | Say which field failed and how to fix it; always offer a way forward online (R26) |
| The name had to match another agency's record exactly; the ID's spelling ("De Graff") failed, the Social Security spelling ("DeGraff") passed | Tell people *which* record the name must match, before they type; match normalised where we can |
| Each field allowed different characters ('-' and '&' for names, '-' and '/' for streets), so "#11" and "L." and "Traversence.com" were refused | Accept what people naturally type and clean it ourselves ("#11" → "Unit 11"), or explain the fix inline |
| ZIP limited to 5 digits after the state's form added the +4 | Accept 5 or 9 digits everywhere; store both |
| "If incorrect you will need to start a new application" | Let people edit from the review (the step bar already links back) |
| The letter, if chosen digitally, is never mailed | Keep the document on the record for them (R31: staff files belong to the record) |

## 4. Facts recorded from the run (TRVGO LLC)

EIN issued 2026-12-03 online (last 4 on the identity ticket only; the full number goes into the site's sealed field,
entered by Jason). Single-member LLC, disregarded entity (Schedule C). Legal name TRVGO LLC; DBA Traversence; name
control TRVG; the responsible party as the IRS records him: Jason Layne DeGraff (no space; the state filing and his ID use
"De Graff"). Activity: Service, "online directory and web platform services". No W-2 employees. Electronic use (e-file,
e-pay, TIN matching for QuickBooks, Stripe and Square) from about 2026-12-17.
