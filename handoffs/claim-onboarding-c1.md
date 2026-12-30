# claim-onboarding, release C1: trvgo.us/claim

Ticket: support `claim-onboarding` (move 564; ADR Go move 569). Builder session_01CXLi5k56B8UeaRDcLAkS1m. Built on Sync: 2026-12-30 13:53 UTC (mirror d92272e).

- `app/lib/ShortCodes.php`: `RESERVED` = `['staging', 'claim']`; new `WORD_PAGES` (`'claim' => '/claim.php'`), a map for later card words; new `wordPage($path, $site, $query)`: the site page for a reserved word, the visitor's query kept (the router's own `c=` dropped), '' for a word with no page (staging) or a longer path.
- `trvgo/index.php`: before any code or shop lookup, a reserved word with a page is a 302 there (0094); others stay "not found".
- `app/lib/Storefront.php`: `nameProblem` refuses `ShortCodes::RESERVED` too (it had its own list only, which lacked claim).
- FAQ: `080-go-codes-and-short-links/0135-my-card-says-trvgo-us-claim-where-does-it-go.md` (new; links 0130's anchor).
- Test: `tools/trvgo-tests/claim-word.php <root>` (15 checks; passes with the zip over the mirror, fails on the live mirror).
- Map: `handoffs/claim-onboarding-map.json` (map_check: Go). Zip: `releases/handover/trvgo-claim-c1.zip`.

Not checked: whether a live shop already holds the slug `claim` (no live read from here). If one does, the router now sends trvgo.us/claim to the claim page, not that shop; the Verify step should read `storefronts` for `slug = 'claim'`.

## Blocked (machinery)
The ticket is a support ticket known only by its key: `ticket.py check` (used by `checkout.py claim`, `zipcheck.py`, `send.py`) accepts only an open Work-queue id or title, and `release_send.py` needs the handover's `"ticket"` as a number. So the claims couldn't be taken and the handover names `"ticket": 0` with `"key": "claim-onboarding"`. Once the ticket has a number (or a linked Work ticket), put it in the zip's `release.json` and the handover json (the zip's sha changes).

## What the system learned
- A support ticket with a key and no number can't pass `ticket.py` (claim, zip check, send): every key-only support ticket's release stalls at checkout. A check should accept a support key, or the support ticket should carry its number from `new`.
- `Storefront::RESERVED` and `ShortCodes::RESERVED` were two lists; the shop-name check now reads both, so a new trvgo.us word needs one line.
