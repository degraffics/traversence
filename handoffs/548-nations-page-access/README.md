# #548 sm-nations-page-access: build record

Ticket: support #548 (key sm-nations-page-access), move 3188, from #510's Verify (moves 3182, 3183: the test Executive and the test
Founder saw "Staff only"). Builder: session_01CXLi5iiRRss9jBEZYBL5uu (start move 3240). Built on the mirror's Sync: 2027-01-01 09:55 UTC
(0ada585). Zip: `releases/handover/nations-page-548.zip` (sha256 `1f9e0a6bb27cc51fcba603a45c5f41726b5fc1746918bc32aebfa7e07512aa55`). `build/` holds the zip's files; `renders/` the page at
1280 and 390 (the test Executive's held list and nations list, the test Founder's and an Editor's held list, Sales' refusal).

## What changed
1. `Nations::pageAllowed()` (with `Nations::PAGE_SECTION = ['local', 'nations']`, the manifest's Local → Nations): with a staff login,
   `Modules::canSection` (its department opens Local, or the section's tool's rule `local/nations.view`: Staff or above in Operations
   or Content, else what Permissions saved; Executives and the Founder everything); with none, `Modules::canTool` alone (Access::can),
   because `Workspaces::opens(null)` reads no staff login as every module. No new permission name.
2. `website/admin/nations.php` gates viewing on it, not `Journeys::staffCan($pdo, $uid, 'content')`. The refusal says why and the
   way forward (a staff login, or Staff logins). The Undo keeps data.nations (`Nations::undoAllowed`) and its greyed reasons; Save keeps
   its own permission (`Journeys::staffCan(..., 'publish')`, unchanged here).
3. FAQ 0500 says who opens the page.

## Other callers of Journeys::staffCan (not changed in this release)
Admin pages: `website/admin/landmarks.php:24` (content and publish: the same gate as nations.php had: the next one to move, Local →
Landmarks, tool local/places), `website/admin/suggestion.php:39, 152` (publish: whether a new place shows at once), `website/admin/journeys.php:21`
(every cap), and `website/admin/nations.php:24` itself (publish, for Save). Member side (not admin): `app/lib/Engage.php:319, 380`,
`app/lib/Experiences.php:51`, `website/journeys/view.php`, `website/user/api/post-media.php`, `website/user/journeys/compose.php`.

## Tests
MariaDB as in handoffs/489-nations-guard/handoff-r2.md; root = mirror with build/ over it. nations-guard-537-db 38/38 (new (4); live
stops at (4)); 537-paths 23/23 (17/23 on live); 510-paths 28/28 (27/28 on live); 510-db 37/37; 489-db 85/85; 489-paths 46/46.
Bench: the real bootstrap and StaffLogin (staff logins enforced) over a seeded MariaDB, a stub session per account (auto_prepend):
the build's page 200 for the test Executive, the test Founder and an Editor; 403 with why for Staff in Sales; the staff-login
redirect for a member. Live's page on the same bench: 403 "Staff only" for all three. Pre-flight (send.py's door, clean mirror at
0ada585): passed; waits for planning, design, the Guard's and the CTO's tier4, build.

## What the system learned
- `Modules::canSection` alone lets a session with no staff login through (`Workspaces::opens(null)` is every module): a legacy page
  moving onto Access with no staff login should ask the section's tool's rule (`canTool`), as `pageAllowed` does.
- A page gated on the member roles (Roles::can through Journeys::staffCan) is closed to staff logins that have no member admin role:
  the test accounts found it; landmarks.php has the same gate.
