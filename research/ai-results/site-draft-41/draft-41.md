PLAN:
- Item 2 (settings.php): the brief says remove the 'Default place' row only if nothing else in app/ or website/ reads DEFAULT_GEO_HUB_SLUG. I was given only these two files and cannot grep the rest of the codebase, so I cannot confirm that. I keep the row and give no change to settings.php. The row is a read-only display of the env value; removing it is safe only after the grep.
- Item 1 (notices.php): the brief says delete it through the sync's delete path. My output format can't express a deletion. The caller check (git grep for other references) is also something I cannot run. I make no change here either.
- Assumes: Notices::prefs, Notices::ready, Notices::delivery, Notices::setPref, Notices::setDelivery, Notices::emailOn and Notices::DELIVERY are not changed by this ticket. Whether any front-end JS calls /user/api/notices.php cannot be seen from these two files.
- The test under tools/ (notices.php gone, no file references it, no Default place row) is written by the applying session.
FILES:
CHANGES:
QUESTIONS:
- Does anything in app/ or website/ other than website/admin/settings.php read DEFAULT_GEO_HUB_SLUG? Only a grep can tell: if nothing does, the row can go in a follow-up draft; if something does, keep the row and record why.
- Is notices.php referenced anywhere (JS fetch of /user/api/notices.php, the nav, docs) besides itself? Only a grep can confirm. It must be deleted through the sync's delete path, which this draft format can't express.
