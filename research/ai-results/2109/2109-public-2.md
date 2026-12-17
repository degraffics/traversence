| file | failure mode | today's route (ALARM/TICKET/PULSE/NOBODY, with the call or line) | proposed route | why |
|---|---|---|---|---|
| directory/classic.php | Categories query throws (DB down) | NOBODY: catch, error_log('directory/index.php categories') | TICKET | System fault that stays down; the page degrades silently |
| directory/classic.php | `routes.php` tv_route fails or missing | NOBODY: uncaught, fatal to caller | TICKET | Fault in site code; not user input |
| directory/classic.php | `security-headers.php`, `brand.php`, `header.php`, `footer.php` include fails | NOBODY: uncaught, fatal | TICKET | System fault; page down, needs an owner |
| directory/classic.php | `filemtime` on CSS missing | NOBODY: `@` suppressed, returns 0 | NOBODY | Harmless; cache-buster only |
| directory/classic.php | Browser: `/api/place.php` or `search_listings.php` fails | NOBODY: client shows "Search unavailable" / "Lookup failed" | ALARM (trip if the search is down) | Visitor cannot find businesses: live harm to a visitor; the page's own error is only shown to them |
| directory/classic.php | Browser: Leaflet/tile CDN blocked | NOBODY: loadAsset rejects, map note shows message | NOBODY | Third-party outage; visitor sees the message, list still works |
| directory/classic.php | Browser: geolocation denied/timeout | NOBODY: message shown | NOBODY | Expected user choice |
| directory/classic.php | Bad ZIP typed | NOBODY: "Enter a 5-digit ZIP." | NOBODY | Expected user error |
| directory/classic.php | ZIP not found / lookup fails | NOBODY: message in msg span | NOBODY | Expected user error; the lookup failing is API-side |
| directory/classic.php | `/api/suggest.php` fails | NOBODY: `.catch` closes list quietly | NOBODY | Suggestions are optional; a visitor loses only type-ahead (consider TICKET if it stays down) |
| directory/classic.php | `/api/nearby_hubs.php` fails | NOBODY: "Unable to load places right now." | NOBODY | Optional panel; visitor sees the message |
| directory/classic.php | `/api/place.php?action=narrow` or `towns` fails | NOBODY: fetchNarrow throws / view=null, strip hidden | TICKET | Navigation chips vanish for every visitor while down |
| directory/classic.php | Saved search restore: bad sessionStorage JSON | NOBODY: caught, returns null | NOBODY | Harmless |
| directory/classic.php | Map pins fetch fails | NOBODY: setMapNote shows message | NOBODY | Visitor sees the note; cards still show |
| directory/classic.php | Listing fetch: non-JSON or HTTP error | NOBODY: thrown into catch, error card shown | ALARM | Core search down for visitors: live harm; the error card is the only signal |
| directory/classic.php | Claim URL route null | NOBODY: buttons omitted | NOBODY | Designed fallback |
| directory/index.php | Auth/Access/IntakeStager load fails | NOBODY: caught, `$sendCrawler = false` | TICKET | Admin tool silently disabled; system fault that stays down |
| directory/index.php | `tv_section_rail` or `tv_app_start` throws | NOBODY: uncaught, fatal | ALARM | Whole directory page down for visitors |
| directory/index.php | `$_SESSION` random_bytes failure | NOBODY: uncaught | NOBODY | Extremely rare; fatal to caller only (consider ALARM if it recurs) |
| directory/index.php | `/user/api/links.php` or `people.php` fails (favorites) | NOBODY: `j()` returns {}, favorites empty | NOBODY | Visitor sees "Sign in"/empty; optional feature |
| directory/index.php | `/api/search_listings.php` returns error or non-JSON | NOBODY: `.catch` sets results to message | ALARM | Visitors cannot search: live harm; trip if stays down |
| directory/index.php | Search API returns `needs_filter` | NOBODY: resets to browse | NOBODY | Expected flow |
| directory/index.php | Map JSON fetch fails (`view=map`) | NOBODY: `.catch` writes message to #dr-mapnote | NOBODY | Visitor sees note; list still works |
| directory/index.php | Leaflet CDN load fails | NOBODY: note shows error | NOBODY | Third-party; visitor informed |
| directory/index.php | Filter faceting `facets` missing | NOBODY: `facets` stays null | NOBODY | Degrades to empty Refine lists |
| directory/index.php | `/api/send-crawler.php` fails | NOBODY: TvAsk.say shows error to Jason | PULSE | Jason's step to retry or act on the crawler |
| directory/index.php | Crawler: town/region not chosen | NOBODY: TvAsk message | NOBODY | Expected user error |
| directory/index.php | `/user/api/...` favorites not signed in | NOBODY: message "Sign in" | NOBODY | Expected |
| directory/index.php | Nearby/area search with bad coordinates | NOBODY: not validated client-side; server returns error | NOBODY | Expected user error; server decides |
| directory/index.php | Geolocation refused | NOBODY: TvAsk.say message | NOBODY | Expected user choice |
| directory/index.php | `tv-pager.js` or `link-button.js` 404 | NOBODY: script fails silently | TICKET | Page loses paging or link buttons for all visitors |
| directory/index.php | Browser JS error in `search()` before fetch | NOBODY: uncaught in promise, page stays "Loading…" | TICKET | Systemic front-end fault; needs an owner |