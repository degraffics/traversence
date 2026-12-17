| file | failure mode | today's route | proposed route | why |
|---|---|---|---|---|
| directory/classic.php | Categories query fails (DB error) | NOBODY (catch Throwable, error_log, line 27) | TICKET | Page still works with "All Categories"; system fault that stays down |
| directory/classic.php | Missing/invalid auth or CSRF (not in file) | none found | NOBODY | No auth path in this file |
| directory/classic.php | Leaflet or markercluster CDN fails to load | NOBODY (loadAsset rejects, shown as map-note text) | TICKET | Outside service down; map only, search still works |
| directory/classic.php | OSM tile server down | NOBODY (no handler, browser shows blank tiles) | TICKET | Outside service down; map cosmetic |
| directory/classic.php | search_listings.php fetch fails or returns non-JSON | NOBODY (visible "We couldn't load results", console.error) | ALARM (trip) | Visitor's core search stops; live harm |
| directory/classic.php | Search returns success:false | NOBODY (thrown, shown to visitor) | ALARM (trip) | Same flow as above |
| directory/classic.php | fetchPins fails | NOBODY (setMapNote message) | TICKET | Map pins only; list still works |
| directory/classic.php | place.php?zip lookup fails or ZIP not found | NOBODY ("Lookup failed" / "could not find that ZIP") | NOBODY (lookup failure: TICKET) | Expected bad ZIP is NOBODY; a lookup outage is a system fault: TICKET |
| directory/classic.php | place.php narrow fails | NOBODY (getNarrowView catch sets view null, line ~ renderPlacesStrip) | TICKET | Secondary chips lost; system fault |
| directory/classic.php | place.php towns fails | NOBODY (catch, view null) | TICKET | Town list lost; system fault |
| directory/classic.php | place.php states fails | NOBODY (visible "States are unavailable") | TICKET | Landing state picker lost; system fault, ZIP still works |
| directory/classic.php | nearby_hubs.php fails | NOBODY ("Unable to load places right now") | TICKET | Radius town list lost; system fault |
| directory/classic.php | suggest.php fails | NOBODY (catch closes list, "fail quietly") | TICKET | Optional feature down; should surface when it stays down |
| directory/classic.php | Geolocation denied or unavailable | NOBODY (message shown) | NOBODY | Expected user choice |
| directory/classic.php | filemtime fails on cache-bust | NOBODY (@ suppression, returns 0) | NOBODY | Harmless; cache busting only |
| directory/classic.php | Uncaught JS error in page script | NOBODY (browser console only) | TICKET | Not seen by server; a page fault that stays down |
| directory/index.php | Auth::currentUser or IntakeStager throws | NOBODY (catch Throwable, sendCrawler=false, line ~17) | TICKET | Admin tool hidden silently; system fault that stays down |
| directory/index.php | random_bytes fails for csrf token | NOBODY (uncaught; no handler in file) | ALARM (trip) | Page fatal for everyone; live harm |
| directory/index.php | Bootstrap or app-shell fails before output | NOBODY (uncaught in this file; Database shutdown only if reached) | ALARM (trip) | Whole page down; live harm |
| directory/index.php | search_listings.php fetch fails or success:false | NOBODY (inline error text in list) | ALARM (trip) | Core search stops; live harm |
| directory/index.php | Facets or listing JSON parse error | NOBODY (caught, message shown) | ALARM (trip) | Same flow as search |
| directory/index.php | Leaflet CDN fails | NOBODY (pins catch, map-note text) | TICKET | Outside service; map only |
| directory/index.php | nearby_hubs or place lookups fail | NOBODY (message in container or ignored) | TICKET | Secondary features; system fault that stays down |
| directory/index.php | links.php or people.php fail (favorites) | NOBODY (j() swallows, returns {}) | NOBODY | Favorites fall back to none; low harm, signed-in state unknown |
| directory/index.php | send-crawler.php fails (admin) | NOBODY (TvAsk.say shows message) | NOBODY | Admin error returned to caller; expected |
| directory/index.php | Crawler sent without a town chosen | NOBODY (TvAsk validation) | NOBODY | Expected user error |
| directory/index.php | Geolocation denied or unavailable | NOBODY (message) | NOBODY | Expected user choice |
| directory/index.php | Suggestions or links lookup fail in list render | NOBODY (renders without it) | TICKET | Silent degradation that stays down |