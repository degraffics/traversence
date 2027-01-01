# sm-dirslash-hop: a folder's address without its slash no longer shows /website/ (2027-01-01)

Support ticket key `sm-dirslash-hop` (move 1337), opened by the CTO from #330 (move 1336). Builder session
session_01CXLi5hk9LVZ6iEgFGe1qSt.

## What was wrong (live, plain curl, 2027-01-01)

`https://traversence.com/claim` → `301 https://traversence.com/website/claim/` → `301 /claim/` → `301 /claim.php`.
The same for every folder under `website/` (`/experiences`, `/journeys`…). Cause: the root `.htaccess` rule 2 rewrites
`/claim` to `/website/claim`; then Apache's mod_dir (DirectorySlash) sees a folder with no slash and redirects to the
*rewritten* path, which shows the internal `/website/` folder. Rule 1 then sends it back to `/claim/`.

## The fix

One block, rule 1b, in the root `.htaccess` before rule 2: a traversence.com address (not under `/website/`) whose
`website/<path>` is a folder and that doesn't end in `/` gets a 301 to `/<path>/` on the public path, query kept.
Nothing else changes. With it, rule 7 (ticket `sm-htaccess-404-rule`, move 1855): `ErrorDocument 404
/website/_errors/404.php` restored word for word from `_htaccess-backups/20261023-111617Z` (decisions/0112), so a
missing page shows the site's own "We couldn't find that page" with status 404 (`website/_errors/404.php` is on the
live mirror and answers live today). One promotion carries both. The whole file is `handoffs/sm-dirslash-hop/_htaccess-staged.txt`: the canonical live copy
(`degraffics/traverse-3way-sync` `canonical/public_html-traversence.htaccess`, which the sync run of 2027-01-01 00:42
UTC confirmed matches live) plus rule 1b and rule 7. After it: `/claim` → `/claim/` → `/claim.php` (2 hops, none with /website/).

## Route: .htaccess staged promotion, not a release zip

The root `.htaccess` is a dotfile one level above `website/`: releases refuse dotfiles (`app/lib/Releases.php`: "delivered
by hand, never in a release"), and `_htaccess-staged.txt` must never be zipped to the server (it was removed from
there as readable, decisions/0096). The route is the sync's staged promotion (traverse-3way-sync README,
"`.htaccess` staged promotion"; `sync.py` rule 1a): the file's bytes go to OneDrive as `website/_htaccess-staged.txt`
(replacing the one there, which today equals live); the next sync run backs up live to
`sync-storage/_htaccess-backups/`, uploads it and updates `canonical/`. Undo: stage the backup's bytes the same way.
Placing that file is a live-site action: it waits for its owner's call (R7). No handover zip, so no preflight
(`release_send.py preflight`: "This branch hands nothing over").

Suggest a change to decisions/0069 §3: the root `.htaccess` adds a folder's slash on the public path (rule 1b), so
no address shows `/website/`.

## Tests

`tools/htaccess-tests/test_dirslash_hop.py` (local Apache 2.4 with the live layout, Host traversence.com): 10/10 pass.
The canonical file reproduces live's `/claim` → `/website/claim/`; the staged file adds the slash on the public path
for `/claim`, `/experiences`, `/guides/coast` and www, keeps the query, no hop shows `/website/` (≤2 hops), and `/`,
`/claim/`, `/claim.php`, 404s, `/app` 403 and `/website/claim.php` → `/claim.php` are unchanged; a missing page gets the site's 404 page with
status 404 (canonical: Apache's plain one) and existing pages keep their own body; the file differs from canonical only
by rule 1b and rule 7, which is the backup's word for word.

## What the system learned

- The live `.htaccess` has lost rule 7 (`ErrorDocument 404 /website/_errors/404.php`, decisions/0112): the newest
  backup (`_htaccess-backups/20261023-111617Z`) has it, canonical and live don't, and live's 404 is Apache's plain
  page. A promotion on 2026-10-23 replaced a hand edit with an older staged file. Ticketed as sm-htaccess-404-rule
  (move 1855) and folded into this staged file at the session manager's word.
- A staged file left in OneDrive after its promotion can silently undo a later cPanel hand edit on the next run
  (it differs from live, so it's promoted again). After a promotion, the staged file should be removed.
