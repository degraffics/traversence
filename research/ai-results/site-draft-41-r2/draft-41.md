PLAN:
- The ticket asks to delete website/user/api/notices.php via the sync's delete path. The edit format here can only change a file's text through OLD/NEW blocks; it has no delete operation, so a drop cannot be expressed in CHANGES.
- Per R3, a drop needs the Tier 4 Prior Ruling Check on the ticket citing decisions/0137 §6 first. Nothing given shows that check exists, so I cannot treat the drop as ruled.
- Per 0182 §2.1, a drop is not something this draft can apply, so I make no change to the file. The file is listed in FILES with its fingerprint, as the reviewer required, and the blocker goes under QUESTIONS.
- Assumes: Notices::prefs, Notices::setPref, Notices::delivery, Notices::setDelivery, Notices::emailOn, Notices::ready and Notices::DELIVERY stay in app/lib/Notices.php and need no change here (the ticket says only the lib stays).
- Assumes: the ticket's "git grep finds no caller" claim holds; I cannot run it from the files given.
- The tools/ test (file absent from the release zip's live set; no file in app/ or website/ referencing user/api/notices) is written by the applying session, not here.
- Not touched: website/admin/settings.php stays as is, per the ticket. The follow-ups (_moved_* drop, S3 purge and AWS key narrowing, merged-branch cleanup, unused-names list) have their own tickets.
FILES:
website/user/api/notices.php @ 3673060ba8267b0d
CHANGES:
QUESTIONS:
- Does the Tier 4 Prior Ruling Check citing decisions/0137 §6 exist on ticket #41, and does the apply session's delete path remove website/user/api/notices.php? Only a person can confirm this, and the OLD/NEW format cannot delete a file, so no change is given until it is.
