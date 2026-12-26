# Hand-off: #2528, support queue release 4 of 7: every action ends in a result

**Sent (PR #2984, merged 2026-12-26 03:58 UTC) as `support-action-result-2528.zip`, built on Sync 2026-12-26 03:42 UTC (mirror 067d58a).**
Its delivery record is `deliveries/support-action-result-2528.json`; the work is live once that record reads live and byte-checked.
Gates on zip sha256 `0d2650d1138d26efd4333b6525ff508d9ad9bbb39107b1f47384936e95b06325`: Planning (PM), design approve
(move 22526, citing #2487 22429), build Go (Release & QA, move 22971), Tier 4 Go (CTO, move 22970). The CTO's Tier IV Go for
*Suggest a change to 0184 §5: every page action carries a one-time key* is in move 22947; the ADR manager's update to 0184 can take it.

## What it does
| Part | Where |
|---|---|
| One pattern for every button: Sending… (TvAsk.busy), Done beside the same button after the reload, "Not done. Nothing changed." with Try again, signed out, offline, or after 20 s "We can't tell if it was done" with Look now | `website/js/tv-act.js` (`TvAct.send(button, body, opts)`) |
| A one-time key per press: a repeat returns the kept answer and runs nothing; Look now reads done, failed, running or "It isn't there" (then the same key once more); keys kept 7 days, pruned on write; a key keeps no typed words (`kept()`) | `app/lib/SupportAct.php`, table `support_action_keys` (class own in `staging-tables.php`) |
| The endpoint: the key hook after release 1's access check; `look`, `stamp`; Save refuses a field changed since the page loaded, with theirs, yours and who | `website/api/support.php` |
| The page's script in its own function, every send through TvAct, read in the real Response shape; Not saved yet; leaving asks; Keep theirs / Use mine; "This ticket changed at …, by …" on focus; Restart it on a late step (`standing()`'s `late_step`, the move act's `higher_tier_acted`) | `app/admin/support-ticket-console.php`: `tv_support_ticket_script` |
| FAQ | `app/ui/faq/180-work-queue/0130-support-action-results.md` (new), `0050` (the conflict); `0020`'s link was folded in by #2531 |

`TvAct.send` resolves `{state: done|failed|unknown|signedout|busy, json}`; opts: `done(json)`, `failed(json, button, body)` (true when the
caller showed it), `reload`, `after`, `quiet`, `wait`, `url`. Releases 5 (#2529) and 7 (#2531) were told this shape.

## Left for others
- **Restart it on the list's Escalated row**: release 2 owns the row (`support-console.php::tv_support_status_row`); once 2 is live, one button
  through `TvAct.send(btn, {act:'move', event:'higher_tier_acted', …})`. The FAQ says "coming" for the list.
- **maskCards on kept messages** (the CTO's note, move 22951): once #2543 1b is live, run `SupportAct::kept()`'s messages through it.
- Release 3b (#2527) rebases on `tv_support_ticket_script` and claims it for its `[data-st=sys]` listener.
- Not run: PHP 8.0, MySQL 5.7, the live site. `api.php` (5), `b2_verify` and `done_when_whole` (stop) and `ticket_true` (2 of 14) fail the same on live without this release.

## Tests
`tools/support-step5-tests/support-action-result-test.php` (the Done-when): `action_result.php` 31/0, then `action_result.mjs` 38/0 at 1280 and 390.
Changed beside it: `api.php`, `b1_actions.php` and `r4b.mjs` stand-ins answer in the real Response shape (top-level `message`), b1's stand-in has
`Auth::currentUserId` and reads `MYSQL_TEST_PASS`; `test_support_visibility.php` and `support-reply-drafts.php` copy `SupportAct.php`;
`one_line.mjs` leaves the page's `stamp` out of its count.

## What the system learned
- **A number goes out only after its command has printed it.** I sent a sha and a commit in the same batch as the command that made them, and both
  were wrong; the CTO caught it and held the gate (incident, move 22956). Read the output, then quote it.
- **The page read an answer shape the server never sends.** `Response::success` puts `message` at the top level; the page read `j.data.message`,
  and the test stand-ins faked `{data:{…}}`, so every test passed while live showed "It could not be sent". A stand-in must answer as the real
  class does, or a test can't see the bug.
- **A store of answers is a store of words.** Keeping each press's whole answer kept typed values (a conflict's theirs and yours). Keep only codes,
  messages and non-word fields (the CTO, move 22947).
- **One page, six builders: split by function, then rebase in the PM's order.** Moving the inline script into its own function let release 3b
  and others work beside it; each refused claim was settled by naming the exact lines and who rebases.
- **Claims lapse in 4 hours and a stale base is refused.** Expect to claim again and rebuild after each earlier release goes live; run
  `release_send.py preflight --mirror <a clean copy of live>` (the working mirror holds your own changes and misleads the map check).
- **A container restart stops MariaDB.** Start it again before reading a test's failure as the change's.
