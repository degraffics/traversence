| file | failure mode | today's route (ALARM/TICKET/PULSE/NOBODY, with the call or line) | proposed route | why |
|---|---|---|---|---|
| market/index.php | Database::connection() throws | NOBODY: uncaught, page 500s (line `$pdo = Database::connection();`) | ALARM | visitor-facing site page down; a trip stops nothing, so ALARM as a warning-then-trip |
| market/index.php | Market::ready false (migration not run) | NOBODY: shows "Coming" notice, no log | TICKET | system fault that stays down until migration runs |
| market/index.php | Market::place / placeCenter throws | NOBODY: caught and swallowed (`catch (Throwable) { $place = ''; }`) | NOBODY | degrades to unfiltered search; expected-ish, logged nowhere |
| market/index.php | Market::browse / MarketBiz::browse / count throws | NOBODY: uncaught, page 500 | ALARM | visitor's marketplace grid down |
| market/index.php | Market::setting / outCount throws (post button) | NOBODY: swallowed (`catch (Throwable) {}`) | TICKET | silent fault; button state wrong, no visitor harm |
| market/index.php | Saved-state query fails | NOBODY: uncaught, page 500 | ALARM | grid page fails for signed-in visitors |
| market/index.php | Bad ?near= / ?sort= / ?page= input | NOBODY: input clamped or ignored | NOBODY | expected user error |
| market/index.php | Places API fetch fails (browser JS) | NOBODY: `.catch(function () {})` | NOBODY | client-side suggestion only; no harm |
| market/item.php | Bad or missing id / not visible | NOBODY: 404 page | NOBODY | expected user error |
| market/item.php | MarketBiz::ready/get/browse throws | NOBODY: uncaught, 500 | ALARM | item page down for visitors |
| market/item.php | MarketCheckout::buyable/available throws | NOBODY: uncaught, 500 | ALARM | buy path breaks; money-adjacent |
| market/item.php | MarketOffers::forItem throws | NOBODY: uncaught, 500 | ALARM | offer flow down |
| market/item.php | Inform::disclosure throws | NOBODY: swallowed (`catch (Throwable) {}`) | TICKET | legal disclosure missing: system fault that must be fixed |
| market/item.php | tv_count_item fails | NOBODY: no catch, depends on helper | NOBODY | counts only |
| market/order.php | Order not found / not owner | NOBODY: 404 or redirect | NOBODY | expected user error |
| market/order.php | confirmAndMark (gateway return) throws | NOBODY: `error_log` only (`catch (Throwable $x)`) | ALARM | buyer paid but order may show unpaid; money harm |
| market/order.php | Subscription read via gateway fails | NOBODY: error_log, shows "Ask the business" | TICKET | gateway fault that stays down |
| market/order.php | KindCheckout tickets/downloads throws | NOBODY: uncaught, 500 | ALARM | buyer cannot reach tickets or downloads they paid for |
| market/order.php | Cancel / returned POST API error | NOBODY: JS shows error text only | NOBODY | expected refusal; the API logs |
| market/rules.php | MarketRules::check DB connection fails | NOBODY: returns null connection, check runs without DB | TICKET | check runs with degraded rules; system fault |
| market/rules.php | Blank or long q input | NOBODY: mb_substr clamp, empty result | NOBODY | expected user input |
| market/ticket.php | Ticket code not found | NOBODY: 404 page | NOBODY | expected user error |
| market/ticket.php | KindCheckout::ticket / MarketCheckout::get throws | NOBODY: uncaught, 500 | ALARM | ticket holder at the door cannot show a ticket |
| market/ticket.php | Qr::svg fails | NOBODY: uncaught, 500 | TICKET | renders no code; system fault that stays down |
| market/ticket.php | Check-in API refused (already used) | NOBODY: JS error text | NOBODY | expected refusal |
| market/view.php | Market::ready / get throws | NOBODY: uncaught, 500 | ALARM | post page down for visitors |
| market/view.php | Staff admin_access query fails | NOBODY: swallowed (`catch (Throwable) {}`) | TICKET | staff visibility silently lost |
| market/view.php | Market::photos / seller / moreFrom throws | NOBODY: uncaught, 500 | ALARM | post page fails |
| market/view.php | MarketOffers / trades / notesAbout throws | NOBODY: uncaught, 500 | ALARM | offer section breaks on live post |
| market/view.php | Post not visible / not found | NOBODY: 404 | NOBODY | expected user error |
| market/view.php | Note report API fails | NOBODY: TvAsk message only | NOBODY | expected or logged by API |
| media.php | Store::publicKey null or S3 off | NOBODY: 404 | NOBODY | expected for bad path |
| media.php | S3::presign throws | NOBODY: uncaught, 500 | ALARM | every public photo on the site fails |
| nexus.php | Nexus::ready / bySlug throws | NOBODY: uncaught, 500 | ALARM | organization page down |
| nexus.php | Unknown slug | NOBODY: 404 | NOBODY | expected user error |
| nexus.php | Nexus::members / all throws | NOBODY: uncaught, 500 | ALARM | organization locations unreachable |
| order.php | Order token invalid or draft | NOBODY: "link doesn't work" | NOBODY | expected user error |
| order.php | ClientOrders / Orders reads throw | NOBODY: uncaught, 500 | ALARM | client cannot see or pay their order |
| order.php | Proof decision / approve RuntimeException | NOBODY: flash message | NOBODY | expected user error |
| order.php | Non-Runtime exception in POST | NOBODY: error_log then "Something went wrong" flash | ALARM | client action failed on a paying order |
| order.php | ClientOrders::seen fails | NOBODY: swallowed and logged | NOBODY | analytics only |
| order.php | Reorder Collateral error | NOBODY: caught via generic catch, logged | TICKET | reorder path broken, staying down |
| order.php | Staff view / CSRF mismatch | NOBODY: flash error | NOBODY | expected user error |
| our-approach.php | page-shell fails | NOBODY: uncaught, 500 | ALARM | trust page down; site-wide shell failure |
| pages/form.php | Captcha fails | NOBODY: Response::error 400 | NOBODY | expected user error |
| pages/form.php | Form page not found | NOBODY: 404 | NOBODY | expected user error |
| pages/form.php | SitePages::submit throws (non-Invalid/Runtime) | NOBODY: uncaught, 500, visitor message lost | ALARM | a visitor's lead is lost |
| pages/form.php | Database unavailable | NOBODY: uncaught, 500 | ALARM | all forms lose messages |
| pages/sitemap.php | SitePages::all throws | NOBODY: uncaught, empty or 500 XML | TICKET | search indexing broken, system fault |
| pages/view.php | Page not found or draft | NOBODY: not-found page | NOBODY | expected |
| pages/view.php | IntakeStager / admin check throws | NOBODY: swallowed (`catch (Throwable) {}`) for admin query; IntakeStager uncaught | TICKET | staff preview silently denied |
| pages/view.php | Page render fails | NOBODY: uncaught, 500 | ALARM | a live public page down |
| pages/view.php | Captcha widget fails | NOBODY: uncaught | TICKET | forms lose their check |
| pages/view.php | Form submit JS network error | NOBODY: message shown to visitor | NOBODY | visitor retries; user-visible |
| place/landmark.php | Landmarks::story / get throws | NOBODY: uncaught, 500 | ALARM | landmark page down |
| place/landmark.php | Unknown id | NOBODY: 404 page | NOBODY | expected user error |
| place/landmark.php | Pairs / outing throws | NOBODY: caught, logged via error_log | TICKET | related-places section silently missing |
| place/landmark.php | PlaceFinder::wantAbout fails | NOBODY: uncaught, 500 | TICKET | description generation fault; page still wanted |
| place/landmark.php | Zip coordinates query fails | NOBODY: uncaught, 500 | ALARM | place page down |
| place/landmark.php | Nations lookup throws | NOBODY: uncaught, 500 | ALARM | tribal-land notice missing: legal risk, page down |
| place/recreation.php | RecBulk::get throws | NOBODY: uncaught, 500 | ALARM | place page down |
| place/recreation.php | Nearest-town query fails | NOBODY: swallowed (`catch (Throwable) { $near = null; }`) | TICKET | location context silently lost |
| place/recreation.php | Unknown id | NOBODY: 404 | NOBODY | expected user error |
| place/recreation.php | Featured-in / engage bar throws | NOBODY: uncaught, 500 | ALARM | place page down |
| plans.php | Billing::ready / allowance throws | NOBODY: uncaught, 500 | ALARM | owners cannot see or manage their plan |
| plans.php | Not logged in | NOBODY: redirect to login | NOBODY | expected |
| plans.php | Not allowed (canManage false) | NOBODY: shows explanation | NOBODY | expected user error |
| plans.php | Plans API error (Go.call) | NOBODY: `$('err')` shows message | NOBODY | refusal shown to user; API logs |
| plans.php | Card declined or past_due | NOBODY: page text only | PULSE | the person must update the card |
| plans.php | EarnedStorage::recount throws | NOBODY: error_log only | TICKET | daily count stuck; system fault |
| privacy.php | LegalTexts::live throws | NOBODY: error_log, falls back to draft text | TICKET | legal page serving draft text; must be fixed |
| promo.php | Promotions::byCode throws | NOBODY: uncaught, 500 | ALARM | offer page and codes down |
| promo.php | Unknown or ended code | NOBODY: friendly message | NOBODY | expected user error |
| promo.php | Biz lookup fails | NOBODY: uncaught, 500 | ALARM | claim/plan links down for a mail-out code |
| q-file.php | Bad t format | NOBODY: 404 | NOBODY | expected user error |
| q-file.php | BusinessData::open or BizQuotes throws | NOBODY: swallowed to $f = null, then 404 | ALARM | business customer cannot open proof; money/work blocked |
| q-file.php | File not owned by quote or not shared | NOBODY: 404 | NOBODY | expected |
| q-file.php | BizFiles::send fails | NOBODY: uncaught | TICKET | file transfer broken, system fault |