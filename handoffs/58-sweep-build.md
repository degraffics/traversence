# Support #58 (Work #2372): the sweep release, cart-sweep-58 (build record)

Builder: session_01CXLi5hQzejAarYPsTXUcFZ, started by the session manager after the CTO's Tier 4 No-go on the switch-on (support move 534).
Built on Sync a3be618 (2026-12-29 23:17 UTC). CartHold::ON stays false, so nothing changes for buyers.

## What it builds (the CTO's two conditions from #2372 move 22613)
1. **A held order ends at its window.** A new Fast job, `cart_hold_tick` (every minute; Scheduler::JOBS, AUTO, CRITICAL, PACED; R38 OUTSIDE
   for Intuit; Dispatcher::CLASS_OF fast), runs `CartHold::sweep`. Before this, only pay_wait_tick (Routine, 15 minutes) swept, so a card could
   stay held about 12 minutes past window_max. pay_wait_tick still sweeps as the fail-safe. Dispatcher has no wake at a future time
   (wake() means the next Fast run), so the Fast job is the option that needs no new dispatcher feature.
2. **A void with no answer follows the CFO's 21603 backoff.** `CartHold::VOID_BACKOFF_MIN` [1, 2, 5, 15, 60], then hourly (`voidWait`).
   `void_tries` and `void_next_at` are on cart_holds (add-only migration `app/migrations/2026-12-30-cart-hold-void-next-at.sql`, which does
   nothing where the table isn't made yet; ensure() adds the same columns). Every caller holds the backoff: the sweep's query and stepLocked.
   The fifth try (over an hour) opens one ticket for the CFO.
3. FAQ 0160 gets one sentence on a page closed before the order finishes (R16).

Release: handoffs/58-sweep/build (zip releases/handover/cart-sweep-58.zip); map handoffs/58-sweep-map.json (map_check Go).
Tests: tools/cart-tests/test_cart_sweep.php (new, 29/0), tools/scheduler-tests/cart-hold-tick-schedule-test.php (new). Evidence is in release.json.
Way back: cart-sweep-58-back, which puts Scheduler.php, Dispatcher.php and CartHold.php back as live has them. The columns stay.

## Next: the switch-on on top (step d)
Once this is live and byte-checked, rebuild cart-switchon-58 from PR #3035's branch claude/58-switch-on, starting from the new live CartHold.php:
ON = true, the sweep's first line (it runs while cart_holds exists), FAQ 0140-0180 now (0160 keeps this release's sentence), and the way back.

## What the system learned
- The lay-over tree that the release check uses has no app/migrations/. A test of a migration has to find the build's own copy itself.
- QuickBooksPay::httpRetry sends each call twice, so count a void's sends by sweep, not by request.
- pay-wait-tick-schedule-test fails on live as it is, because pay_wait_tick isn't CRITICAL there. That is not this release's doing. It is noted for the queue.
