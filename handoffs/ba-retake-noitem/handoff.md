# Publish-on-pass, #426 (P1, the CEO, 2026-12-04 ~03:28 UTC): prepared, not sent

#426 (agents-live-r0-switch.zip) passed its after look at 03:08 (`site-audit/results/beforeafter/426.json`, after-done pass,
on main). At 03:46 it was still staged, its record had no "Before and after (advocates)" item, and the release ping answered
`{"ok":true,"lines":[]}`.

From the live code (Sync 02:57), not confirmed on live:
- The verdict is read only by `BeforeAfter::step`, and only while `ba:<id>` is waiting (`site_release_settings`).
- `advance()` returns `[]` with no line only when `GET_LOCK('tv_rel_ba', 0)` fails, i.e. another connection holds it: (a).
- Or `ba:426` was cleared without a decision, and `retake()` skips a release with no item at all (the CTO's fix 3 on #424): (b).
- #410 jammed before release 0 (#425) went live, so #425 isn't the cause.

To settle it, a live read of `site_release_settings` rows `ba:%` and `IS_USED_LOCK('tv_rel_ba')`. This session can't read
live-read's artifacts (their host is blocked here), and the job's logs give only lengths.

`build/app/lib/BeforeAfter.php` is the fix for (b). `retake()` also takes a staged release that has no item and no waiting entry,
with the check on and an after-done pass or block on main. It reverses the CTO's fix 3 on #424 for that narrow case, so it needs
its Tier 4 review before it's sent. `tools/piece3-tests/retake-410.php` line 59 asserts the old rule and moves with it. Not sent.
