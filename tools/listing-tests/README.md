# tools/listing-tests/

The index of this folder, moved here from the root README to keep it a short map (CLAUDE.md "Keep this file lean"). Keep it current when files are added, moved or removed.

## Index (moved from the root README, 2026-11-28)

Business listings' tests: `claim-kinds.php` and `claim-kinds.cjs` (who might claim a listing: the short button by kind, the agency from its Nexus, the roles, the agency's own email first, Free for agencies and nonprofits; 11 + 33 checks); `handled-review.php` (a review item no longer waiting says what happened to it, who and when, and links its listing: never a dead end; needs a full copy of `app/` and `website/` as its root, and stops with the endpoint's own error when a file is missing, as a sparse checkout without `app/lib/CrawlerIngest.php` was, ticket handled-review-fails), `portal-hidden.php` (site-audit case #22: an owner or manager opens their own hidden listing in the portal, the public lookup still hides it, and the editor's notice says why only where the reason is theirs to know; on a real MySQL or MariaDB)
