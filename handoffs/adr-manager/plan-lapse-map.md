# What stops, and what stays, when a plan lapses (for the Builder)

Ticket: "Plans: auto-renew off by default, one-click Renew, new terms accepted" (gate 5). Jason, 2026-12-02 ~15:10 UTC: "72
hour notice of payment required to continue using services. Cut services after notice expires." (0108's and 0169's notes.)
Each line cites the decision that already sets it; nothing is deleted (R26 and the rule below).

| Plan | Stops after 72 hours unpaid | Stays | Source |
|---|---|---|---|
| A listing's paid plan (Core and up) | Dynamic GO Codes stop changing; scans go to the listing page | The listing, on Free; its content; its codes still scan | 0094 ("When a plan ends, nothing printed breaks"); 0108 step 3 (ends on Free, listing stays up) |
| | The storefront shows "isn't open right now"; its team keeps the signed preview | The storefront's pages and setup, ready to reopen | 0139 (not showing when "its plan below Core") |
| | Storage above Free's allowance: new uploads refused with the upgrade sheet | Every stored file (nothing removed) | 0154 (`Gallery::roomFor`, "Nothing already stored is removed"); 0108 (per-plan GB) |
| | AI Assist credits and the paid tools pause | Credits already earned or bought stay on the account | 0108 (credits per plan); Terms `#plans` Trials ("the paid tools pause") |
| | Storage and AI Assist packs end with the plan | — | 0108 (packs billed on the plan's schedule) |
| The QR plan (a person) | Saved codes can't be changed | Each keeps its last destination and scans; renaming and recoloring stay | 0094 |
| A personal plan (Plus, Pro) | Storage back to 2 GB (uploads refused above it); Pro's longer videos and bigger uploads | Every file and post already stored | 0154 (§1, §2); 0108 (personal 2/25/50 GB) |
| Any account | — | Paid one-time GO Codes and static codes ("Yours to use"), Wi-Fi codes, all data, orders and receipts | Terms `#go-codes`; 0096 |
| A domain bought through us | Not a plan: its own renewal and auto-renew, set by its owner | — | 0169 (Domain Renewal product); 0139 |

**The notice** (email, push and a banner, through 0172): payment is required within 72 hours to keep the services, with
one-click Renew on the card on file. After 72 hours unpaid, the account says what stopped and that renewing restores it
(R26). **Restore:** renewing turns every line above back on; nothing needs rebuilding.

**For the CEO (not applied):** 0108's declined-renewal rule (retries after 3 and 7 days, the plan *past due* meanwhile)
and the Terms' "Declined payments" line run longer than 72 hours. Suggest a change to 0108: a declined renewal starts the
same 72-hour notice, with retries inside it.
