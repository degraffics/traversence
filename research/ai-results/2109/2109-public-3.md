| file | failure mode | today's route | proposed route | why |
|---|---|---|---|---|
| discovery/index.php | Database::connection() throws | NOBODY (try/catch, error_log 'discovery:') | ALARM (trip) | Page renders degraded for visitors: live harm |
| discovery/index.php | hubs query fails, fallback query also fails | NOBODY (nested catch, rethrows to outer catch) | TICKET | System fault that stays down |
| discovery/index.php | SearchIndex::ready/state throws | NOBODY (outer catch, error_log) | ALARM (trip) | Search is a listed live duty |
| discovery/index.php | PlaceScope::resolve returns null or bad place | NOBODY (place stays null, cold start) | NOBODY | Expected: unknown place |
| discovery/index.php | ?view= unknown or ?near malformed | NOBODY (defaults to overview) | NOBODY | Expected user input |
| discovery/index.php | dv_points query fails | NOBODY (catch, returns []) | TICKET | System fault, stays down |
| discovery/index.php | dv_guides query/Guides throws | NOBODY (catch, error_log) | TICKET | System fault |
| discovery/index.php | dv_outdoors / RecBulk throws | NOBODY (catch) | TICKET | System fault |
| discovery/index.php | dv_na_story / Stories throws | NOBODY (catch, falls back to built-in text) | TICKET | Content source down |
| discovery/index.php | dv_parks query fails | NOBODY (catch, returns []) | TICKET | System fault |
| discovery/index.php | dv_park_cards query fails | NOBODY (catch, error_log 'dv parks') | TICKET | System fault |
| discovery/index.php | dv_card_photos own/landmark/stock lookup fails | NOBODY (catch, error_log) | TICKET | Photos missing, stays down |
| discovery/index.php | dv_landmark_cards Landmarks query fails | NOBODY (catch, error_log, returns []) | TICKET | System fault |
| discovery/index.php | dv_hero_photos fails | NOBODY (catch, error_log, returns []) | TICKET | System fault |
| discovery/index.php | dv_park_states queries fail | NOBODY (catch, empty counts) | TICKET | System fault |
| discovery/index.php | dv_region_cards / journey counts fail | NOBODY (catch, no stats) | TICKET | System fault |
| discovery/index.php | Experiences::feed throws (not in try) | NOBODY (uncaught; 500 page) | ALARM (trip) | Experiences page broken for visitors |
| discovery/index.php | Journeys::feed/hero/topContributors throws (outside try) | NOBODY (uncaught; 500 page) | ALARM (trip) | Main page broken |
| discovery/index.php | /api/place.php fetch fails (location JS) | NOBODY (catch, silent) | TICKET | Place lookup down, stays down |
| discovery/index.php | /api/search.php fails (map/planner) | NOBODY (TvAsk message to visitor) | NOBODY | Visitor sees message; retry is theirs |
| email-revert.php | include auth-nav.php fails | NOBODY (uncaught; 500) | ALARM (trip) | Page down, members locked out of undo |
| email-revert.php | revert API returns wrong email / expired token | NOBODY (error message shown) | NOBODY | Expected user error |
| email-revert.php | revert fetch network error or 500 | NOBODY (catch, generic message) | TICKET | Undo path broken, stays down |
| email-revert.php | no token in URL | NOBODY (message shown) | NOBODY | Expected user error |
| email/stop.php | Database::connection() throws | NOBODY (uncaught) | ALARM (trip) | Stop-link broken: member harm |
| email/stop.php | invalid or unknown token | NOBODY (not-found message) | NOBODY | Expected user error |
| email/stop.php | Notify::fromStop or Notify::stop throws | NOBODY (uncaught) | TICKET | Opt-out not honoured, stays down |
| email/stop.php | notice type always sent (can = false) | NOBODY (info message) | NOBODY | Expected |
| email/unsubscribe.php | SesMail::ready false | NOBODY (shows "not valid") | TICKET | System fault, stays down |
| email/unsubscribe.php | SesMail::fromToken throws | NOBODY (uncaught) | ALARM (trip) | Unsubscribe broken: mail compliance |
| email/unsubscribe.php | SesMail::unsubscribe throws | NOBODY (uncaught) | ALARM (trip) | Opt-out not honoured |
| email/unsubscribe.php | invalid token or one-click with bad token | NOBODY (not-found text) | NOBODY | Expected user error |
| experiences/index.php | none (301 redirect only) | n/a | n/a | No failure path |
| experiences/view.php | Experiences::ready false or get() throws | NOBODY (shows 404 page) | TICKET | System fault shown as not found |
| experiences/view.php | experience not published, not owner/staff | NOBODY (404) | NOBODY | Expected |
| experiences/view.php | Links::resolve throws | NOBODY (catch, no link) | TICKET | System fault |
| experiences/view.php | listing, RecBulk, Journeys queries throw (outside try) | NOBODY (uncaught; 500) | ALARM (trip) | Public page broken |
| experiences/view.php | GuideLinks / engage UI throws | NOBODY (uncaught) | ALARM (trip) | Public page broken |
| faq.php | tv_faq_markdown empty or unreadable | NOBODY (empty FAQ shown) | TICKET | Content missing, stays down |
| faq.php | Switches::on throws | NOBODY (catch, switch off) | TICKET | System fault |
| faq.php | page shell (tv_page_start) fails | NOBODY (uncaught) | ALARM (trip) | Public page down |
| forgot-password.php | tv_google_session or Auth throws | NOBODY (uncaught) | ALARM (trip) | Members can't reset password |
| forgot-password.php | session.php fetch fails (CSRF token) | NOBODY (catch, generic message) | ALARM (trip) | Reset flow down for members |
| forgot-password.php | request-reset.php fetch fails | NOBODY (catch, generic message) | ALARM (trip) | Reset flow down |
| forgot-password.php | captcha rejected | NOBODY (message shown) | NOBODY | Expected user error |
| forgot-password.php | signed in already | NOBODY (redirect) | NOBODY | Expected |
| gallery/album.php | album not found, or viewer not allowed | NOBODY (404 page) | NOBODY | Expected for private/unlisted |
| gallery/album.php | Gallery::canView or album/items query throws | NOBODY (uncaught) | ALARM (trip) | Member albums down |
| gallery/album.php | MemberProfile / People lookup throws | NOBODY (uncaught) | TICKET | System fault |
| gallery/album.php | session CSRF token missing | NOBODY (empty string) | TICKET | Security fault, stays down |
| gallery/album.php | no cover photo | NOBODY (no cover shown) | NOBODY | Expected |
| gallery/api.php | fatal, memory or time limit (shutdown handler) | NOBODY (logged, JSON 500 to caller) | TICKET | Repeated stops are a system fault |
| gallery/api.php | Gallery::ensure or uncaught exception | NOBODY (shutdown JSON "stopped") | ALARM (trip) | Gallery writes down for members |
| gallery/api.php | not signed in, album not found, not allowed | NOBODY (JSON error) | NOBODY | Expected |
| gallery/api.php | InvalidArgumentException (validation) | NOBODY (422 message) | NOBODY | Expected user error |
| gallery/api.php | RuntimeException (409, storage or rule) | NOBODY (logged, message to caller) | TICKET | Storage or rule faults stay down |
| gallery/api.php | CSRF check fails or unknown action | NOBODY (error JSON) | NOBODY | Expected |
| gallery/drop.php | guest album not found or guest uploads off | NOBODY (404 page) | NOBODY | Expected, owner's choice |
| gallery/drop.php | daily guest limit reached | NOBODY (uploader refuses) | NOBODY | Expected |
| gallery/drop.php | MemberProfile::get throws | NOBODY (swallowed, owner name blank) | TICKET | System fault |
| gallery/drop.php | Gallery::guestAlbum throws | NOBODY (uncaught) | TICKET | Guest uploads down, stays down |
| gallery/drop.php | POST stopped (memory, time) | NOBODY (logged, JSON 500) | TICKET | System fault |
| gallery/drop.php | upload fails on guest's network | NOBODY (button re-enabled, no message) | NOBODY | Guest has no account; retry is theirs |
| gallery/index.php | not signed in | NOBODY (redirect) | NOBODY | Expected |
| gallery/index.php | business gallery not manageable | NOBODY (403 page) | NOBODY | Expected |
| gallery/index.php | Gallery::sync or items/catalog queries throw | NOBODY (uncaught) | ALARM (trip) | Member gallery down |
| gallery/index.php | GalleryCatalogs, RecordFiles, GalleryUses throws | NOBODY (uncaught) | ALARM (trip) | Gallery page down |
| gallery/index.php | docs_album fetch or upload fails | NOBODY (TvAsk message) | NOBODY | Member sees the message, retries |
| gallery/index.php | empty tabs or catalogs | NOBODY (empty-state copy) | NOBODY | Expected |
| gallery/join.php | not signed in | NOBODY (redirect) | NOBODY | Expected |
| gallery/join.php | invitation used, expired or invalid | NOBODY (message shown) | NOBODY | Expected user error |
| gallery/join.php | Gallery::join DB error (not InvalidArgument) | NOBODY (uncaught) | PULSE | Member needs owner to re-invite: their step |
| gallery/m.php | item not found, not ready, wrong kind | NOBODY (404 text) | NOBODY | Expected |
| gallery/m.php | canSee or canDownload denies | NOBODY (403 text) | NOBODY | Expected |
| gallery/m.php | file missing on disk and S3 off | NOBODY (404 text) | TICKET | Storage down, stays down |
| gallery/m.php | Store::on false or Store::key null for public photo | NOBODY (404 text) | ALARM (trip) | Public photos not showing: visitor harm |
| gallery/m.php | S3::presign throws | NOBODY (uncaught) | ALARM (trip) | Photos don't load for visitors |
| gallery/m.php | GalleryModes::watermarked fails | NOBODY (uncaught) | TICKET | System fault |
| gallery/m.php | GalleryModes::counted DB error | NOBODY (uncaught) | TICKET | Download counts lost, stays down |
| guide/how.php | HowGuides::get throws | NOBODY (uncaught) | ALARM (trip) | Public guide page down |
| guide/how.php | id missing or guide not published | NOBODY (404) | NOBODY | Expected |
| guide/how.php | situations query fails | NOBODY (catch, no help line) | TICKET | System fault |
| guide/how.php | engage bar or GuideLinks throws | NOBODY (uncaught) | ALARM (trip) | Public page broken |
| guide/personal.php | id missing or trip not published | NOBODY (trip.php decides) | NOBODY | Expected |
| guide/personal.php | require of trip.php fails | NOBODY (uncaught) | ALARM (trip) | Personal guides all down |
| guide/resources.php | ResourceGuides::ready false | NOBODY (shows "Guide not found") | TICKET | System fault shown as not found |
| guide/resources.php | guide()/guideByArea throws | NOBODY (uncaught) | ALARM (trip) | Public guide down |
| guide/resources.php | id or area unknown, or not live | NOBODY (404) | NOBODY | Expected |
| guide/resources.php | no verified entries | NOBODY (note shown) | NOBODY | Expected |
| guide/resources.php | tv_count_item fails | NOBODY (uncaught) | TICKET | Counts lost, stays down |
| hub/build.php | OnDemand not ready | NOBODY (message shown) | NOBODY | Expected: switch off |
| hub/build.php | townFor finds nothing | NOBODY (message shown) | NOBODY | Expected user input |
| hub/build.php | PDOException | NOBODY (logged, generic message) | TICKET | Database fault, stays down |
| hub/build.php | other Throwable in setup | NOBODY (logged, generic message) | TICKET | System fault |
| hub/build.php | Guides::place or Guides::get throws (outside try) | NOBODY (uncaught) | ALARM (trip) | Guide page broken |
| hub/build.php | Weather::stored throws | NOBODY (catch, no weather) | TICKET | System fault |
| hub/build.php | build step fails (status failed) | NOBODY (note shown, retry offered) | TICKET | Builds failing, stays down |
| hub/build.php | paused build (queued) | NOBODY (info shown) | NOBODY | Expected by design |
| hub/build.php | notify POST fails | NOBODY (TvAsk message) | TICKET | Visitor's request lost, stays down |
| hub/build.php | browser notification denied | NOBODY (silent) | NOBODY | Expected |
| hub/index.php | DB or Guides error in setup try | NOBODY (logged, "could not load" page) | ALARM (trip) | Place guides down for visitors |
| hub/index.php | place not found | NOBODY (404) | NOBODY | Expected |
| hub/index.php | no place params | NOBODY (redirect to discovery) | NOBODY | Expected |
| hub/index.php | Guides::essentials, picks, landmarks, next queries throw | NOBODY (uncaught) | ALARM (trip) | Page broken |
| hub/index.php | hub_profile / PlaceProfile throws | NOBODY (catch, error_log) | TICKET | System fault |
| hub/index.php | hub_support query throws | NOBODY (catch, error_log) | TICKET | System fault |
| hub/index.php | ResourceGuides::guideByArea throws (outside try) | NOBODY (uncaught) | ALARM (trip) | Who-to-call block breaks page |
| hub/index.php | RecBulk::near throws | NOBODY (catch, blank) | TICKET | System fault |
| hub/index.php | LiveEvents::forPlace throws (outside try) | NOBODY (uncaught) | ALARM (trip) | Page broken |
| hub/index.php | JourneyPlan::forPlace throws | NOBODY (catch, no journeys) | TICKET | System fault |
| hub/index.php | Community or GroupGrowth throws | NOBODY (catch, blank) | TICKET | System fault |
| hub/index.php | HelpFind::block throws | NOBODY (catch, error_log) | TICKET | System fault |
| hub/index.php | Weather::stored or forecast (guide-live) fails | NOBODY (placeholders removed) | TICKET | Forecast down, stays down |
| hub/index.php | weather alerts fetch fails | NOBODY (alerts hidden, silent) | ALARM (trip) | Safety alerts unseen by visitors |
| hub/index.php | road conditions fetch fails | NOBODY (roads hidden) | TICKET | System fault |
| hub/index.php | preview requested by non-staff | NOBODY (shows public guide) | NOBODY | Expected |