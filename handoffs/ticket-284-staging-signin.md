# #284: test accounts couldn't sign in on staging (Builder, 2026-12-10)

**Ticket:** #284 (P1, live harm), with #283 and #656 (the same failure). Started by the CEO session.

## Cause (verified; recorded on #284, queue move 1671)

All 165 verdicts in `site-audit/results/beforeafter/` and the runs of #469 and #472 were read. Since the one-time-code fix
(2026-11-28) every failed sign-in on staging is one request that didn't reach the site, never the site refusing:

| Release | Account | What it said | Outcome |
|---|---|---|---|
| #369 | viewer | `apiRequestContext.get: socket hang up` on `GET /api/auth/session.php` | withdrawn |
| #380 | ops-staff | `page.$: Execution context was destroyed` (staffIn read the page while it navigated) | withdrawn |
| #469 | ops-staff | `net::ERR_CONNECTION_REFUSED` on `/admin/login.php`, in the before look | held: 3 after looks, none could judge |
| #472 | contributor | `socket hang up` on `GET /api/auth/session.php` | withdrawn |

In each run every other account signed in and 44 to 62 views opened, so staging was up. The check turned one blip into a
withdrawal four ways: each sign-in request was tried once; staffIn's first `p.$('#code')` wasn't guarded; compare blocked
on any after failure; and a before look's failed sign-in was never taken again (the site re-asks only the after look, and
compare read only the first before look). Not the cause: StaffLogin's lock (never "Too many tries"), the bot check (no
409 in these), the staging guard (PHP; a refused connection is below it). Why Bluehost drops a connection now and then
isn't visible from our side.

## What changed

- `tools/page-audit/check-kit.mjs`: `transient()` and `reaching()`; memberIn and staffIn try a request that can't reach the
  site again (`BA_SIGNIN_TRIES`, `BA_SIGNIN_WAIT_S`; defaults 3 and 20 s), then fail with `unreachable: …`. The site's
  answer (4xx, 5xx, a code or password turned down) is never retried. staffIn reads the code box without throwing.
- `tools/page-audit/beforeafter.mjs`: a view that couldn't reach staging is tried once more, like a timeout; an account
  that signed in before and couldn't reach staging after is "couldn't judge" (a note; incomplete when it alone checks a
  kind of page the change names), never a block; a refusal still blocks; the second before look stands in for the first.
- `.github/workflows/beforeafter.yml`: the dispatch's `signin_tries` and `signin_wait_s` go to the looks; the before-done
  file lists `signins_failed` (accounts that failed in both before passes).
- Site (release `ba-signin-284.zip`): `BeforeAfter::step` asks the before look again for `signins_failed`, before the
  release goes on staging (Thresholds `ba_before_looks`, 2 in all), each known by its run; `ask()` sends the Thresholds
  `ba_signin_tries` and `ba_signin_wait_s`. Three Thresholds settings, each waiting on its Tier 4 verdict on #284.

## Gaps, as asked

1. A missing before look is retried as a before look: done (site and workflow).
2. A sign-in failure that also happens before, or that is staging's network after, is "couldn't judge", never "worse
   after": done (compare). A release that really breaks sign-in still blocks: the site's refusal or 5xx is an answer.

## What the system learned

- A check that compares before with after must tell the network from the site: an error that never reached PHP can't be
  the release's. `transient()` is that line; anything the site answers stays a real answer.
- Every retry on one side needs its twin on the other: the after look had three tries and the before look none, so one
  bad before pass could never be recovered.
- Sign-in reaches about half the code (reach.py: 470 of 987 files), so "the release touches sign-in" can't decide it; the
  kind of failure can.
