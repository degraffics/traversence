# P1: raw JSON from admin links (2026-12-04, session_01CXLi5hURHTdhUJJnGjGfgc)

Ticket: "Admin links that open staging or a file land on raw JSON when they fail (seen 2026-12-04 00:20 UTC on staging.trvgo.us)" (id pending; queue.py new, move 847).

## Cause (code evidence; staging's own log was not readable from here)
`website/admin/api.php` answers every failure with `Response::error` JSON. Four actions are opened by a browser following a link, not by a fetch: `config/releases?action=enter` (Open staging, `admin-releases.js` sets `location.href`), `config/releases?action=download`, `config/automation|preflight|control?action=report`, and #410's `config/identity?action=doc`. When any of them failed (`enterUrl` throws "Staging is being refreshed" / "Staging isn't set up"; a missing file; a PDO error in the doc path, which #410's catch only handled for RuntimeException), the browser showed `{"ok":false,"error":{"code":"error","message":...}}` (the `code` "error" is Response::error's default). #410's before-and-after logs show staging being rebuilt around 22:07-22:20 and the staff looks failing to sign in; a refresh in progress would explain both, but that is unproven (run artifacts and staging are refused from a build session).

## Fix (built, tested, NOT sent: the zip check blocked it)
`send.py` refused: `company-identity-2` (#410, on staging, unpublished, claimed by session_01CXLi5kGBAiRVN1Npcrx16u) carries the same `website/admin/api.php`. I used no override. The fix is in this folder as patches against #410's own copy (`nav-json-fix/api.php.patch`, from the `company-identity-2.zip` file) and the live `admin-releases.js` (`nav-json-fix/admin-releases.js.patch`); the test is `tools/release-tests/nav-fail.php` (`php tools/release-tests/nav-fail.php <api.php>`; 10/10 on the patched file).
- `ak_nav_fail()` / `ak_is_nav()`: a GET of enter/download/report/doc that fails shows a page: the reason, Try again, Back, Ask our team. POSTs and the page's own fetches keep JSON.
- Open staging (`admin-releases.js`) asks first (`&check=1`, JSON `{ok,url}`) and shows the reason as a TvAsk notice; it navigates only on success.
- #410's `doc` catch now goes through the same helper.
**Next step for whoever holds #410:** apply both patches onto the files for the next resend (company-identity-3, `--allow-pending` not needed), release.json "ticket": 218 plus this ticket named in its notes; then #410 and the fix go to staging together. Claims I held were returned.

## What the system learned
- Any action a browser reaches by a link needs a page answer, not Response::error; the check is `tools/release-tests/nav-fail.php`. A wider check (a path check that GETs every `href` into `/admin/api/` and fails on a JSON body) is not built: R5 says no new tooling before a gate, so it is logged here, not ticketed.
- The zip check correctly stops a second release on a file another release in flight carries; for a fix to a file that is in a staged-unpublished release, the fix has to ride that release's resend.
- A build session can't read staging, its logs or run artifacts (proxy refuses); the evidence for staging bugs has to come from release records and run logs.

## Update 2026-12-04 00:40 UTC: the two causes, and the sign-in
- **Raw JSON Jason saw:** staging.trvgo.us/admin/api.php, the review email's landing page for #410. `Releases::pages()` counted `website/admin/api.php` as a page. Fixed by release #285 (`releases-pages.zip`, test `tools/release-tests/pages-not-endpoints.php`). The `nav-json-fix` patches above remain a hardening for #410's resend.
- **Sign-in (from code, not logs):** staff test accounts sign in with a one-time code (`check-kit.mjs staffIn`); runs for different releases overlap on different runners (`.github/workflows/beforeafter.yml` groups by release; #410's runs overlapped #411's at 22:15-22:22) and spend each other's code. #410's verdict failed on the *before* looks' sign-ins (`beforeafter.mjs` counts a before failure too) while its after look did sign in (its screens exist). Unproven: no log of the reason existed. Code-side record: the verdict note now says what each failed sign-in said and in which look; staff sign-in retries 8 steps, not 5.
- Not changed: whether a before-look sign-in failure should make a look incomplete when the after look signed in (a Release & QA ruling; named here for #281's owner).
