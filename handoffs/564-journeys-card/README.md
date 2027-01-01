# #564 sm-journeys-card-390: Journeys admin cards' counts on one line; Journeys::remove asks Access itself

Handover `releases/handover/journeys-card-564.zip` (built on Sync 2027-01-01 16:12 UTC, d92b391): `website/admin/journeys.php`, `app/lib/Journeys.php`.

- **Card (move 3433; 0058 §11, R17):** views, likes and comments were `tv_icon(…, 'tv-ei')` inline in the meta line; the site's `svg{display:block}` put each icon on its own line. Now one `.jm-c` row under the meta line: each a 30px round icon chip and its count, nowrap, with a screen-reader label and a title. Bench: cards 161 → 104 px at 1280, 223 → 165 px at 390; no sideways scroll.
- **remove() (move 3463, CTO advisory from Go 3460):** no `staffChecked` flag; it asks `canEdit` or, for a Traversence piece, `canMove('publish')` (Workflow::canMove → Access::can) itself. The admin's Delete keeps its page check and calls it bare; `/user/journeys/` already called it bare. A missing journey says "That journey is gone."
- **Tests:** `tools/identity-tests/journeys-remove-564-db.php` 10/10 (5 fail on live), `journeys-card-564-paths.py` 6/6 (0/6 live), #555's db 38/38, paths 17/17 (updated for the flag's removal), post 15/15 on the bench.
- **Renders:** `renders/` before/after, at 1280 and 390 (`tools/identity-tests/journeys-card-564-bench/render.js` on #555's bench).
- **FAQ:** none; staff page only, nothing a visitor sees changes (R16).

## What the system learned

- Tailwind's preflight `svg{display:block}` beats `tv-ei`'s inline `vertical-align` on any page that drops an icon into running text without a flex wrapper; `tv_icon(…, 'tv-ei')` sets no `display`. Suggest a change to app-shell's `tv-ei`: add `display:inline-block` to its inline style so every such line holds (not done here: out of scope).
