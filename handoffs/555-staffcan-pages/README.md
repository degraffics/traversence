# #555 sm-staffcan-pages: build record

Ticket: support #555 (key sm-staffcan-pages), move 3284, after #548 (release #957). Builder: session_01CXLi5ioW2p5F2Pf1FUpWKM (start
move 3366, decision 3404). Built on the mirror's Sync: 2027-01-01 10:47 UTC (e11a586; 10:23 3d59b5d first, none of the zip's files changed between). Zip: `releases/handover/staffcan-pages-555.zip`
(sha256 `58593cb833bf383bb06ccb8deecd5ab4bcab6724345bd77dc4eeecb050f2e139`). `build/` holds the zip's files; `renders/` the pages at
1280 and 390.

## Live today (numbers-only reads, kept one day, not deleted)
Runs 53126710064 (the test Executive) and 53126711981 (the test Founder): "Staff only" on /admin/landmarks.php and /admin/journeys.php
at 1280 and 390; /admin/nations.php opens (#548) but ?id=1 and ?id=2 show "Saving needs an Editor." Runs 53127410711 and 53127412913:
/admin/suggestion.php opens for both (its page gate is IntakeStager::canUseIntake, not staffCan); what :39 and :152 ask is the same
staffCan publish the nations read shows refused. All four are refused, so none is left out.

## What changed (no new permission name)
1. `Modules::pageAllowed($mod, $sec)`: #548's `Nations::pageAllowed` made general (canSection with a staff login; the section's tool's
   rule alone with none, so a member with no staff login is refused).
2. `Workflow::canMove($pdo, $wf, $move)`: a workflow move's own permission (`<wf>.move.<key>`, as `Workflow::move` and Permissions name
   it), its default the published version's `who`, else the built-in's. Reads only.
3. `website/admin/landmarks.php`: opens on Local → Landmarks; Approve (and an added place shown at once) is `landmark.move.approve`;
   Approve greyed with its reason; the refusal says who opens it and the way forward.
4. `website/admin/suggestion.php`: shown at once is `landmark.move.approve`.
5. `website/admin/journeys.php`: opens on Journeys & Exploration → Journeys; Publish, Unpublish, Hide, Restore are `journey.move.*`,
   checked on the server and greyed with why; Delete is `journey.move.publish` (passed to `Journeys::remove` for Traversence pieces
   only); Write and Edit open the member's composer (`/user/journeys/compose.php`, member side, not changed), so they keep
   `Journeys::staffCan('content')` and show greyed with that reason.
6. `app/lib/Journeys.php`: `setEditorial` also takes the Journey workflow's move (`Journeys::canMove`), so the pipeline's Publish works
   for staff logins; `remove()` takes the admin page's own check (optional, default off).
7. `website/admin/nations.php`: Save is `data.nations` (`Nations::UNDO_RULE`) through Access, as the Undo; greyed with why.
8. FAQ 3090 (Get Local): who opens Landmarks, Journeys and Nations, each step's permission.

## The map
`handoffs/555-map.json` places the release in Local (AOS workspace 3), the module of two of its three sections (Landmarks, Nations);
the map's rules take one module, so Journeys & Exploration → Journeys (explore/journeys) is named by its render step
(website/admin/journeys.php) and here, not as a second manifest step.

## Tests
MariaDB as in handoffs/489-nations-guard/handoff-r2.md; app = mirror sync-app with build/app over it. staffcan-pages-555-db 38/38 (the
live code stops at (1)); staffcan-pages-555-paths 17/17; nations-guard-537-db 38/38; 537-paths 23/23 (its (4) now pins Save to
data.nations); 510-db 37/37; 510-paths 28/28; 489-db 85/85; 489-paths 46/46 (#489's migration laid in).
Bench (the real bootstrap and StaffLogin, staff logins enforced, a session per account, php -S): build 200 on all four for the test
Executive and the test Founder; landmarks, journeys and nations 200 for an Editor in Content and Staff in Content (Save greyed with
data.nations' reason, journeys' steps greyed); 403 with why for Staff in Sales; the staff-login redirect for a member; suggestion?id=7
"Shown at once" for the test Executive. Live's code on the same bench: Staff only on landmarks and journeys for everyone, "Saving
needs an Editor" on nations, "once an Editor approves it" on suggestion. suggestion.php's own gate (IntakeStager: is_admin or
super_admin) refuses an Editor and Staff in Content on both, unchanged here.

## Rebuild after R&Q's build No-go (move 3438)
The first zip (sha256 bea1ffc0…) put `// #555: …` before `$done = 'Deleted.'; break;` on journeys.php's Delete line, so a delete
(which can't be undone) happened and then fell through to "Unknown action.". Fixed: the comment follows the `break`. The other cases of
that switch (and every changed line of the zip) have code before their comments. New: `tools/identity-tests/staffcan-pages-555-post.py`
POSTs every action through the real pages on the bench (`staffcan-pages-555-bench/`: setup.php, tables.sql) and reads the notice:
15/15 on this build, 14/15 on the first (its delete check fails), 1/15 on live's code. All the other tests pass again on the rebuild.

## What the system learned
- An edit that rewrites part of a line must check what follows it on the line: a comment put in the middle turns the rest into
  comment, and php -l and every static check pass. Only a test that runs the action through the page and reads its notice caught it.
- A page gate moved onto Access isn't done until the library it calls stops asking the member roles: `Journeys::setEditorial` refused
  the pipeline's and the page's Publish for every staff login; a page's action check and its library's must be the same permission.
- A link to a page that another gate decides (the member composer) keeps that gate's answer on the link, greyed with its reason, or
  the page offers what the next page refuses (R26).
- Still on the member roles (not admin pages, not changed): `/user/journeys/compose.php` (Write as Traversence), `Journeys::canEdit` and
  `isStaff`, `app/lib/Engage.php:319, 380`, `app/lib/Experiences.php:51`, `website/journeys/view.php`, `website/user/api/post-media.php`.
