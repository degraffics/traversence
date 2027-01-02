# trvgo-tests

The trvgo.us router's tests. `php claim-word.php <root>` (root holds app/ and trvgo/): trvgo.us/claim (ShortCodes::WORD_PAGES), staging unchanged, shop names (support ticket claim-onboarding, C1).

`ledger.php <root>` (MySQL, as word-codes.php): C2d's grant ledger (own_code_log, append-only), end dates and the job, comp memo, src=admin/test uncounted, test visits taken off, claim with the database down. `php own-codes.php <root>`: our own short codes (C2, C2b, C2c's Word and the page's words). `word-codes.php <root>` (needs
a MySQL test database: TV_TEST_DSN, TV_TEST_USER, TV_TEST_PASS): C2c's word codes, trvgo.us/claim made by the release,
scans and typed counted apart, and the router on PHP's own server. `claim-word.php` now checks claim as one of our codes.

`end-dates.php <root>` (MySQL, as ledger.php): C2d2's end dates on: own_codes_tick in Scheduler JOBS and AUTO with its script, Notify's code.grant, Assign's end date (tools.php's own get()/act()), the tick ending a grant, Undo of a return (OwnCodes::unexpire), every failure a SupportIntake ticket, FAQ 0136. Each test here takes `<root>` or `<root>/app` (donewhen.py passes the latter).

`go-codes-dynamic.php <root>` (MySQL, as ledger.php): support #649: every code but Wi-Fi dynamic (the migration, safe twice), page codes opened by their record (trvgo.us/596fw5 → listing 8807, through the router), staff Repoint and Undo (a page repoint moves its Share key), owners' edits only while the QR plan or Core and up is on, never Wi-Fi, a guest's, a paused or a refunded code; FAQ 0020, 0060, 0080.
