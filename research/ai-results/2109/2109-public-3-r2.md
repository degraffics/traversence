| file | failure mode | today's route (ALARM/TICKET/PULSE/NOBODY, with the call or line) | proposed route | why |
|---|---|---|---|---|
| discovery/index.php | DB connect fails | NOBODY (outer catch, `error_log('discovery: ')`) | ALARM | visitor page loses all data |
| discovery/index.php | hubs query fails, fallback also fails | NOBODY (outer catch) | ALARM | page renders empty |
| discovery/index.php | hubs `status` column missing | NOBODY (inner catch fallback query) | TICKET | schema drift hidden |
| discovery/index.php | PlaceScope/UniversalSearch throws | NOBODY (outer catch) | ALARM | place lost for visitor |
| discovery/index.php | Journeys::hero/feed/topContributors throws (overview) | NOBODY (uncaught, PHP fatal) | ALARM | overview page 500s |
| discovery/index.php | dv_guides throws | NOBODY (catch, `error_log('discovery guides')`) | TICKET | guides silently missing |
| discovery/index.php | dv_outdoors / dv_points throws | NOBODY (catch returns []) | TICKET | outdoors silently empty |
| discovery/index.php | dv_parks / dv_landmark_cards throws | NOBODY (catch, error_log or silent) | TICKET | parks silently empty |
| discovery/index.php | dv_card_photos query fails | NOBODY (`error_log('dv card photos …')`) | TICKET | photos missing |
| discovery/index.php | StockLibrary::forSlot throws | NOBODY (`error_log('dv card photos (stock)')`) | TICKET | stock photos missing |
| discovery/index.php | dv_hero_photos / dv_park_states throws | NOBODY (catch returns []) | TICKET | hero or state list empty |
| discovery/index.php | ?view, ?near, ?state, ?town invalid | NOBODY (ignored, defaults) | NOBODY | expected user input |
| discovery/index.php | /api/place.php fails (client) | NOBODY (`.catch(function(){})`) | TICKET | place adoption silently fails |
| discovery/index.php | "Load more" landmarks fetch fails | NOBODY (TvAsk.say to visitor) | NOBODY | visitor retries |
| discovery/index.php | Map open: TvMap missing | NOBODY (polls `setTimeout(open,200)` forever) | TICKET | map never opens |
| discovery/index.php | no place, no zip/geo permission | NOBODY (shows place picker) | NOBODY | expected |
| discovery/index.php | Trip planner save: not signed in | NOBODY (TvJoin) | NOBODY | expected |
| discovery/index.php | Trip planner save: API fails | NOBODY (TvAsk.say) | TICKET | save fails for member |
| email-revert.php | no token in URL | NOBODY (client message "No revert token") | NOBODY | expected |
| email-revert.php | wrong confirm email / bad or expired token | NOBODY (API error shown) | NOBODY | expected user error |
| email-revert.php | revert endpoint down or network error | NOBODY (catch, "Something went wrong") | ALARM | member's account-security recovery blocked |
| email-revert.php | auth-nav include fails | NOBODY (uncaught, PHP fatal) | ALARM | page 500s |
| email/stop.php | Database::connection() throws | NOBODY (uncaught) | ALARM | unsubscribe flow broken |
| email/stop.php | Notify::fromStop throws | NOBODY (uncaught) | ALARM | unsubscribe flow broken |
| email/stop.php | Notify::stop write fails on POST | NOBODY (uncaught) | ALARM | person's opt-out not saved |
| email/stop.php | invalid or missing token | NOBODY (shows "isn't valid") | NOBODY | expected user error |
| email/stop.php | always-sent message (can = false) | NOBODY (shows info) | NOBODY | by design |
| email/unsubscribe.php | SesMail::ready false | NOBODY (shows "isn't valid") | ALARM | opt-out silently broken |
| email/unsubscribe.php | SesMail::fromToken / unsubscribe throws | NOBODY (uncaught) | ALARM | opt-out not saved |
| email/unsubscribe.php | one-click POST without List-Unsubscribe field | NOBODY (falls to HTML page) | NOBODY | mail app ignores HTML |
| email/unsubscribe.php | invalid token | NOBODY (shows "isn't valid") | NOBODY | expected user error |
| experiences/index.php | none found | NOBODY | NOBODY | no failure path in this file |
| experiences/view.php | Experiences::ready/get throws | NOBODY (uncaught) | ALARM | page 500s |
| experiences/view.php | unknown id, unpublished, not owner | NOBODY (404 page) | NOBODY | expected |
| experiences/view.php | Links::resolve fails | NOBODY (catch, placeUrl '') | TICKET | place link silently lost |
| experiences/view.php | business listing query fails | NOBODY (uncaught) | ALARM | page 500s |
| experiences/view.php | RecBulk::get throws | NOBODY (uncaught) | ALARM | page 500s |
| experiences/view.php | Journeys::get/author/media throws | NOBODY (uncaught) | ALARM | page 500s |
| experiences/view.php | Journeys::media has no image | NOBODY (shows no image) | NOBODY | expected |
| experiences/view.php | GuideLinks::linkify or engage bar throws | NOBODY (uncaught) | ALARM | page 500s |
| experiences/view.php | Experiences::staffCan throws | NOBODY (uncaught) | ALARM | page 500s |
| faq.php | tv_faq_markdown empty or file unreadable | NOBODY (`@file_get_contents` suppresses) | TICKET | content gone silently |
| faq.php | faq_load parses malformed input | NOBODY (empty topics) | TICKET | content gone silently |
| faq.php | Switches::on throws | NOBODY (catch, switch off) | TICKET | switch fault hidden |
| faq.php | TV_SEARCH_LOCK constant missing | NOBODY (uncaught) | ALARM | page 500s |
| faq.php | search matches nothing | NOBODY (shows "No questions match") | NOBODY | expected |
| forgot-password.php | /api/auth/session.php fails | NOBODY (catch, "Something went wrong") | ALARM | member cannot reset password |
| forgot-password.php | request-reset.php network or 5xx | NOBODY (catch) | ALARM | member cannot reset password |
| forgot-password.php | API error with no message | NOBODY (shows "sent" text) | TICKET | error reads as success |
| forgot-password.php | captcha fails | NOBODY (shows captcha message) | NOBODY | expected user error |
| forgot-password.php | Captcha::widget throws | NOBODY (uncaught, before form) | ALARM | form gone |
| gallery/album.php | Gallery::album / canView throws | NOBODY (uncaught) | ALARM | album page 500s |
| gallery/album.php | album not visible or not found | NOBODY (404 text) | NOBODY | expected |
| gallery/album.php | GalleryModes::decorate, mark, albumItems throws | NOBODY (uncaught) | ALARM | album page 500s |
| gallery/album.php | MemberProfile::get throws | NOBODY (uncaught) | ALARM | page 500s |
| gallery/album.php | Gallery::cover returns none | NOBODY (no hero) | NOBODY | expected |
| gallery/album.php | Store::on() false (S3 not set) | NOBODY (local file path) | TICKET | storage misconfigured |
| gallery/album.php | $_SESSION csrf missing | NOBODY (empty token, later 403) | TICKET | owner's actions break |
| gallery/album.php | watermarkText throws (owner view) | NOBODY (uncaught) | ALARM | owner page 500s |
| gallery/api.php | Gallery::ensure throws (before try) | NOBODY (uncaught, shutdown JSON, logged) | ALARM | every gallery action breaks |
| gallery/api.php | Response::requireCsrf fails | NOBODY (403 JSON) | NOBODY | stale page, expected |
| gallery/api.php | not signed in | NOBODY (401 JSON) | NOBODY | expected |
| gallery/api.php | business gallery forbidden | NOBODY (403 JSON) | NOBODY | expected |
| gallery/api.php | InvalidArgumentException | NOBODY (422 JSON) | NOBODY | expected user input |
| gallery/api.php | RuntimeException (409) from DB or storage | NOBODY (`error_log('gallery: ')`) | TICKET | system fault hidden as user error |
| gallery/api.php | unexpected Throwable (PDOException) | NOBODY (shutdown JSON, error_log) | TICKET | repeated server stop |
| gallery/api.php | memory or time limit hit | NOBODY (shutdown JSON, error_log) | TICKET | repeated server stop |
| gallery/api.php | unknown action | NOBODY (422 JSON) | NOBODY | expected |
| gallery/drop.php | GUEST_HASH_KEY env missing | NOBODY (default secret used) | TICKET | weak guest key |
| gallery/drop.php | Database::connection or guestAlbum throws | NOBODY (uncaught) | ALARM | guest photos down for visitors |
| gallery/drop.php | guest key invalid or album off | NOBODY (404 page) | NOBODY | expected |
| gallery/drop.php | MemberProfile::get throws | NOBODY (catch, owner blank) | TICKET | owner name missing |
| gallery/drop.php | over 60 a day / file rejected | NOBODY (uploader message) | NOBODY | expected user error |
| gallery/drop.php | POST shutdown (memory, time) | NOBODY (shutdown JSON, error_log) | TICKET | repeated server stop |
| gallery/index.php | not signed in | NOBODY (redirect to login) | NOBODY | expected |
| gallery/index.php | business gallery forbidden | NOBODY (403 text) | NOBODY | expected |
| gallery/index.php | Gallery::sync or syncBusiness throws | NOBODY (uncaught) | ALARM | gallery page 500s |
| gallery/index.php | Gallery::items, mark, albums, sharedWith throws | NOBODY (uncaught) | ALARM | gallery page 500s |
| gallery/index.php | GalleryCatalogs::of or documents throws | NOBODY (uncaught) | ALARM | gallery page 500s |
| gallery/index.php | RecordFiles::clientArt throws | NOBODY (uncaught) | ALARM | gallery page 500s |
| gallery/index.php | GalleryUses::forItems throws | NOBODY (uncaught) | ALARM | gallery page 500s |
| gallery/index.php | tv_stock_gallery_tab throws | NOBODY (uncaught) | ALARM | tab 500s |
| gallery/index.php | docs_album API fails (client) | NOBODY (TvAsk.say) | TICKET | document upload broken |
| gallery/index.php | pick album not contributable, bad tab or cat | NOBODY (ignored) | NOBODY | expected |
| gallery/join.php | not signed in | NOBODY (redirect to login) | NOBODY | expected |
| gallery/join.php | invitation used, expired or bad | NOBODY (InvalidArgument message page) | NOBODY | expected user error |
| gallery/join.php | Gallery::join throws non-InvalidArgument | NOBODY (uncaught) | ALARM | invitation cannot be accepted |
| gallery/m.php | Gallery::item or canSee throws | NOBODY (uncaught, HTML 500) | ALARM | photos broken for visitors |
| gallery/m.php | item missing, not ready, wrong kind | NOBODY (404 text) | NOBODY | expected |
| gallery/m.php | canSee denies | NOBODY (403 text) | NOBODY | expected |
| gallery/m.php | canDownload denies | NOBODY (403 with reason) | NOBODY | expected |
| gallery/m.php | GalleryModes::counted throws | NOBODY (uncaught) | TICKET | download count lost |
| gallery/m.php | S3 unset and local file missing | NOBODY (404 text) | ALARM | visitors' photos missing |
| gallery/m.php | S3::presign throws (credentials) | NOBODY (uncaught) | ALARM | photos missing for visitors |
| gallery/m.php | GalleryModes::watermarked fails (GD) | NOBODY (uncaught) | TICKET | client photos missing |
| guide/how.php | guide id missing or unpublished | NOBODY (404 page) | NOBODY | expected |
| guide/how.php | HowGuides::get throws | NOBODY (uncaught) | ALARM | guide page 500s |
| guide/how.php | situations query fails | NOBODY (catch, help blank) | TICKET | help line silently lost |
| guide/how.php | GuideLinks::linkify throws | NOBODY (uncaught) | ALARM | guide page 500s |
| guide/how.php | engage bar or comments throws | NOBODY (uncaught) | ALARM | page 500s |
| guide/how.php | step source index missing | NOBODY (source link omitted) | NOBODY | expected |
| guide/personal.php | id invalid | NOBODY (trip.php shows not found) | NOBODY | expected |
| guide/personal.php | trip.php throws (delegated) | NOBODY (uncaught) | ALARM | guide page 500s |
| guide/resources.php | ResourceGuides::ready false | NOBODY (shows "Guide not found") | TICKET | guides vanish silently |
| guide/resources.php | guide or guideByArea throws | NOBODY (uncaught) | ALARM | resource page 500s |
| guide/resources.php | unknown id or area, draft | NOBODY (404 page) | NOBODY | expected |
| guide/resources.php | no entries verified yet | NOBODY (shows "Nothing checked") | NOBODY | expected |
| guide/resources.php | parse_url host missing | NOBODY (shows "its site") | NOBODY | cosmetic |
| guide/resources.php | engage bar or linkify throws | NOBODY (uncaught) | ALARM | page 500s |
| hub/build.php | OnDemand::ready false | NOBODY (RuntimeException shown) | TICKET | build feature down |
| hub/build.php | townFor PDOException | NOBODY (`error_log('hub/build')`, generic msg) | ALARM | visitors can't ask for a guide |
| hub/build.php | townFor no match | NOBODY (shows message) | NOBODY | expected user input |
| hub/build.php | Guides::place throws | NOBODY (uncaught) | ALARM | page 500s |
| hub/build.php | Weather::stored throws | NOBODY (catch, silent) | TICKET | weather silently missing |
| hub/build.php | automation paused | NOBODY (paused text shown) | NOBODY | by design |
| hub/build.php | start POST fails or build status failed | NOBODY (say text shown) | TICKET | build stuck for visitors |
| hub/build.php | status polling drops (40 retries) | NOBODY (stops silently) | TICKET | build never reports |
| hub/build.php | Notify me POST fails | NOBODY (TvAsk.say) | TICKET | ask lost |
| hub/build.php | signed-out notify without email | NOBODY (TvAsk prompt) | NOBODY | expected |
| hub/index.php | missing place params | NOBODY (redirect to /discovery/) | NOBODY | expected |
| hub/index.php | Guides::syncTowns or fromQuery throws | NOBODY (`error_log`, "could not load" page) | ALARM | place guide down for visitors |
| hub/index.php | place not found | NOBODY (404 page) | NOBODY | expected |
| hub/index.php | Guides::indexable throws (before page) | NOBODY (uncaught) | ALARM | page 500s |
| hub/index.php | hub_neighbours PDO throws | NOBODY (uncaught) | ALARM | page 500s |
| hub/index.php | hub_profile throws | NOBODY (catch, `error_log`, null) | TICKET | Living here missing |
| hub/index.php | hub_support throws | NOBODY (catch, []) | TICKET | support list missing |
| hub/index.php | hub_resources / ResourceGuides throws | NOBODY (uncaught) | ALARM | essentials 500 |
| hub/index.php | Guides::picks, landmarks, essentials, stripTowns throws | NOBODY (uncaught) | ALARM | page 500s |
| hub/index.php | Dossier::facts or Heritage::creditsFor throws | NOBODY (uncaught) | ALARM | page 500s |
| hub/index.php | Roads511::roadsIn throws | NOBODY (uncaught) | ALARM | page 500s |
| hub/index.php | Weather::stored throws (server) | NOBODY (catch, silent) | TICKET | weather silently missing |
| hub/index.php | RecBulk::near throws | NOBODY (catch, outdoors blank) | TICKET | outdoors silently missing |
| hub/index.php | Stories::published throws | NOBODY (catch, null) | TICKET | story silently missing |
| hub/index.php | LiveEvents::forPlace throws | NOBODY (uncaught) | ALARM | page 500s |
| hub/index.php | JourneyPlan::forPlace throws | NOBODY (catch, []) | TICKET | suggested journeys missing |
| hub/index.php | Community::directory or GroupGrowth::about throws | NOBODY (catch, []) | TICKET | groups silently missing |
| hub/index.php | HelpFind::block throws | NOBODY (catch, `error_log`) | TICKET | help block missing |
| hub/index.php | QuickBooksPay::staffHere throws (preview) | NOBODY (uncaught) | TICKET | preview only |
| hub/index.php | PageCache::remember inner query throws | NOBODY (uncaught) | ALARM | page 500s |
| hub/index.php | tv_explore_hero throws | NOBODY (uncaught) | ALARM | page 500s |
| hub/index.php | /api/guide-live.php fails: NWS alerts hidden | NOBODY (client `unwait`, alerts never drawn) | ALARM | severe-weather alerts not shown to visitors |
| hub/index.php | /api/guide-live.php: weather missing | NOBODY (link to NWS shown) | TICKET | weather service down |
| hub/index.php | roads (AZ 511) unavailable | NOBODY (roads block stays hidden) | TICKET | outside service down |
| hub/index.php | essentials entry with no phone | NOBODY (entry filtered) | NOBODY | expected |
| hub/index.php | invalid mode or cookie | NOBODY (