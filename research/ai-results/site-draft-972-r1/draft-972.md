PLAN:
Wording only. The ticket's text and the brief's line numbers (l.1708 role map, l.1728 TV_WQ_LANE_AREA, l.1741, l.1988) refer to a larger file than the excerpts carried, so what I could check is limited:
- control-console.php: the carried text has no 'IT Manager' label. TV_WQ_LANE_AREA maps 'it-manager' => 'engineering', whose area word is already "Engineering" and whose roles lead with 'Release & QA Engineering Lead'. In tv_cb_wq_tables the lane-name map hardcodes the label for the retired slug. The word "IT Manager" appears only in a code comment. I change that comment to name the two V12 roles and leave the slug handling alone.
- TeamRoster.php: LANE_NAMES maps 'it-manager' => 'IT Manager'. I change it to 'Release & QA Engineering Lead'. This is the label the roster map needs, and it replaces the label at l.217.
- TeamContent.php: the header comment and the out_scope strings for faq, guide and listing name "IT Manager". I replace them with Release & QA Engineering Lead (the Data & Trust Governance Lead where the text is about data and privacy).
- Not changed: AutoImport.php, HelpFind.php and Identity.php, because the files carry no "IT Manager" text in what I was given. Their comments the brief points at (l.609, l.130, l.296) fall in parts of those files I wasn't shown.
- Assumes: nothing outside these files reads TeamRoster::LANE_NAMES['it-manager'] expecting the old words. TeamRoster::laneName falls back to it only when the Team has no row.
- Left out: the faq mentions, and the test under tools/, which the applying session adds.

FILES:
app/admin/control-console.php @ a809fafd0ff64f16
app/lib/TeamContent.php @ e02a9afe4c61f1a5
app/lib/TeamRoster.php @ feda955a3a781817

CHANGES:
=== app/admin/control-console.php ===
<<<<<<< OLD
/** The lanes the Team routes by (TeamRoster::LANES) → their area. */
=======
/** The lanes the Team routes by (TeamRoster::LANES) → their area. The 'it-manager' slug stays (stored tickets use it); V12 retired that role to the Release & QA Engineering Lead (Data & Trust Governance Lead for data and privacy). */
>>>>>>> NEW

=== app/lib/TeamRoster.php ===
<<<<<<< OLD
        'it-manager' => 'IT Manager', 'editorial-director'
=======
        'it-manager' => 'Release & QA Engineering Lead', 'editorial-director'
>>>>>>> NEW

=== app/lib/TeamContent.php ===
<<<<<<< OLD
//     crawler, W-workflow and jurisdiction work stays in the IT Manager's lane; Data & Content builds that as Build & QA (21),
=======
//     crawler, W-workflow and jurisdiction work stays in the Release & QA Engineering Lead's and the Data & Trust Governance Lead's lanes; Data & Content builds that as Build & QA (21),
>>>>>>> NEW
<<<<<<< OLD
the guide pipeline\'s code, the W-workflows and the crawler (the IT Manager\'s lane); spend
=======
the guide pipeline\'s code, the W-workflows and the crawler (the Release & QA Engineering Lead\'s lane); spend
>>>>>>> NEW
<<<<<<< OLD
a data change: the IT Manager\'s lane and its Tier 4 review
=======
a data change: the Data & Trust Governance Lead\'s lane and its Tier 4 review
>>>>>>> NEW
