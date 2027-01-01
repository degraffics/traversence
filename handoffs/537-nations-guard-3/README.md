# #537 sm-nations-guard-3: build record

Ticket: support #537 (key sm-nations-guard-3), move 3029, from the Privacy & 0066 Guard's advisories on #510 (move 3009 (a), (b),
(c)) and the CTO's (3026, 3062). Builder: session_01CXLi5i4zAFsSxBAYSy4Hta (start move 3132). Built on the mirror's Sync:
2027-01-01 09:24 UTC (84ac987). Zip: `releases/handover/nations-guard-537.zip` (its `release.json` says what and why). `build/`
holds the zip's files; `renders/` the admin page at 1280 and 390 (Undo open and greyed) and two pressed states at 1280.

## What changed
1. `CrawlerIngest::pointAndHold`: each write of a listing's point in `upsertEntity` (the insert; the unclaimed re-crawl's update) and
   its `Nations::guardEntity` commit or roll back together, in the caller's transaction or one of its own; the hold table is made
   before it opens (no DDL inside, R&Q 3037). The old second step (`guardNow` after the metadata) is gone.
2. `Nations::confirmers` / `confirmer`: the Undo's "Editor who confirmed it" is a choice of staff accounts data.nations allows
   (`Access::canAs` with its saved rule, else `UNDO_RULE`, the Founder too; no test, ended or Assistant logins), recorded on the row as
   "Name · Level · Department (TRV-nnnn)". From a page a typed name is refused; from the command line an account number resolves the
   same and a name still needs the Guard's recorded Go.
3. `Nations::rollbackTicket`: from a page, `undoSource` reads `support_tickets.category` first; only `Issue` or `Alert` (the
   `SupportQueue::CATEGORIES` that name an incident) may roll back. The page says "For an incident only".

## For the Guard and the ADR manager: my judgment, stated (principle 9)
"Incident ticket" has no category of its own: `SupportQueue::CATEGORIES` has none called Incident. I read it as `Issue` (something
wrong in the machine; the intake map turns a session's "bug", "fix" and "machinery" into it) and `Alert` (a failure the site found in
itself, 0184 §1). If the Guard means another set, it is one constant (`Nations::ROLLBACK_CATEGORIES`).

## Tests
MariaDB as in handoffs/489-nations-guard/handoff-r2.md (user tv/tv on 127.0.0.1, lv_main; drop it between files). app dir = mirror
sync-app with build/app over it; root = mirror (sync-app as app/, sync-storage as website/) with build/ over it (489-paths also needs
#489's migration laid in at app/migrations/, as live keeps none).
nations-guard-537-db 27/27 (live: fails at (1) twice, then stops at (2)); 537-paths 18/18 (2/18 on live); 510-db 37/37; 510-paths
27/27 ((3) now reads pointAndHold); 489-db 85/85 (its page Undo now picks an account); 489-paths 46/46 (same as live);
recrawl-point 17/17; variants-db 99/0; variants 90/0; place-resolver 45/0.
Renders: a scratch tree with a stub bootstrap (a fixed signed-in user; Access named by ?as=) over a seeded bench; Undo… opened, Undo the
hold pressed with an account (done, the account on the row), Roll back pressed on a Request ticket (refused, the reason shown).

## What the system learned
- The real bootstrap unwraps posted links (`Response::unwrap`, R32); a render stub without it shows the https source as missing.
- A guard after a write is not the write's guard unless both sit in one transaction: put the guard at the write (pointAndHold), never
  at the end of the function.
- There is no "incident" category; name the categories a rule reads, in code, and say so on the ticket.
